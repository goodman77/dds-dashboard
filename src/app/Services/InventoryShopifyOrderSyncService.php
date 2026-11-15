<?php

declare(strict_types=1);

namespace App\Services;

use App\Libraries\Net32\Net32Stores;
use App\Libraries\Shopify\Shopify;
use App\Models\InventoryModel;
use App\Models\ShopifyOrderEventModel;

/**
 * Process Shopify order webhooks: deduct LV, push Net32 + Shopify, log.
 */
class InventoryShopifyOrderSyncService
{
    public function __construct(
        private readonly InventoryModel $inventory,
        private readonly ShopifyOrderEventModel $events,
        private readonly InventoryQuantityCheckService $quantityCheck,
        private readonly InventoryShopifyQtySyncService $shopifyQtySync,
        private readonly Shopify $shopify,
    ) {
    }

    /**
     * Fetch an order from Shopify API and re-run paid-order processing.
     *
     * @return array{
     *     ok: bool,
     *     duplicate: bool,
     *     status: string,
     *     message: string,
     *     event_id?: int,
     *     lines?: list<array<string, mixed>>,
     *     warnings?: list<string>
     * }
     */
    public function replayOrder(string $orderRef, bool $force = false, ?int $activityLogId = null): array
    {
        $order = $this->shopify->orders()->fetchForReplay($orderRef);
        $orderId = (int) ($order['id'] ?? 0);

        if (! $force && $orderId > 0) {
            $existing = $this->events->findByOrderAndTopic($orderId, 'orders/paid');
            $status   = is_array($existing) ? (string) ($existing['status'] ?? '') : '';

            if ($status === 'completed') {
                return [
                    'ok'        => true,
                    'duplicate' => true,
                    'status'    => 'completed',
                    'message'   => sprintf(
                        'Order %s already completed. Pass --force to deduct again (dangerous).',
                        (string) ($order['name'] ?? ('#' . $orderId)),
                    ),
                    'event_id'  => (int) ($existing['id'] ?? 0),
                ];
            }
        }

        if ($force && $orderId > 0) {
            $existing = $this->events->findByOrderAndTopic($orderId, 'orders/paid');

            if (is_array($existing) && (string) ($existing['status'] ?? '') === 'completed') {
                $this->events->update((int) $existing['id'], [
                    'status'        => 'failed',
                    'error_message' => 'Forced replay requested.',
                ]);
            }
        }

        return $this->processPaidOrder($order, 'orders/paid', $activityLogId);
    }

    /**
     * Replay from a failed Shopify Sale activity log (UI button).
     * Updates that same log entry on success/failure instead of creating a new one.
     *
     * @return array{
     *     ok: bool,
     *     duplicate: bool,
     *     status: string,
     *     message: string,
     *     event_id?: int,
     *     lines?: list<array<string, mixed>>,
     *     warnings?: list<string>,
     *     log_id?: int
     * }
     */
    public function replayFromActivityLog(int $logId): array
    {
        $entry = model(\App\Models\ActivityLogModel::class)->find($logId);

        if (! is_array($entry)) {
            return [
                'ok'        => false,
                'duplicate' => false,
                'status'    => 'failed',
                'message'   => 'Log entry not found.',
            ];
        }

        if ((string) ($entry['action'] ?? '') !== 'inventory_shopify_sale') {
            return [
                'ok'        => false,
                'duplicate' => false,
                'status'    => 'failed',
                'message'   => 'Only Shopify Sale logs can be replayed.',
            ];
        }

        if ((string) ($entry['status'] ?? '') !== 'failed') {
            return [
                'ok'        => false,
                'duplicate' => false,
                'status'    => (string) ($entry['status'] ?? ''),
                'message'   => 'Only failed Shopify Sale logs can be replayed.',
                'log_id'    => $logId,
            ];
        }

        $details = $entry['details'] ?? null;

        if (is_object($details)) {
            $details = json_decode(json_encode($details), true);
        }

        if (! is_array($details)) {
            $details = [];
        }

        $orderId   = (int) ($details['shopify_order_id'] ?? $entry['reference_id'] ?? 0);
        $orderName = trim((string) ($details['order_name'] ?? ''));
        $ref       = $orderId > 0 ? (string) $orderId : ltrim($orderName, '#');

        if ($ref === '' || $ref === '0') {
            return [
                'ok'        => false,
                'duplicate' => false,
                'status'    => 'failed',
                'message'   => 'This log has no Shopify order id to replay.',
                'log_id'    => $logId,
            ];
        }

        $result = $this->replayOrder($ref, false, $logId);
        $result['log_id'] = $logId;

        return $result;
    }

    /**
     * Re-fetch and reprocess all failed webhook events.
     *
     * @return list<array{order: string, result: array<string, mixed>}>
     */
    public function replayFailed(int $limit = 50): array
    {
        $rows   = $this->events->findFailed($limit);
        $out    = [];

        foreach ($rows as $row) {
            $orderId   = (int) ($row['shopify_order_id'] ?? 0);
            $orderName = trim((string) ($row['order_name'] ?? ''));
            $label     = $orderName !== '' ? $orderName : ('#' . $orderId);
            $ref       = $orderId > 0 ? (string) $orderId : $orderName;

            if ($ref === '' || $ref === '0') {
                $out[] = [
                    'order'  => $label,
                    'result' => [
                        'ok'        => false,
                        'duplicate' => false,
                        'status'    => 'failed',
                        'message'   => 'Missing shopify_order_id on failed event.',
                    ],
                ];
                continue;
            }

            try {
                $result = $this->replayOrder($ref, false);
            } catch (\Throwable $exception) {
                $result = [
                    'ok'        => false,
                    'duplicate' => false,
                    'status'    => 'failed',
                    'message'   => $exception->getMessage(),
                ];
            }

            $out[] = [
                'order'  => $label,
                'result' => $result,
            ];
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $order
     *
     * @return array{
     *     ok: bool,
     *     duplicate: bool,
     *     status: string,
     *     message: string,
     *     event_id?: int,
     *     lines?: list<array<string, mixed>>,
     *     warnings?: list<string>
     * }
     */
    public function processPaidOrder(array $order, string $topic = 'orders/paid', ?int $activityLogId = null): array
    {
        $orderId = (int) ($order['id'] ?? 0);
        $topic   = trim($topic) !== '' ? trim($topic) : 'orders/paid';
        $reuseLogId = $activityLogId !== null && $activityLogId > 0 ? $activityLogId : null;

        if ($orderId <= 0) {
            return [
                'ok'        => false,
                'duplicate' => false,
                'status'    => 'ignored',
                'message'   => 'Shopify order payload missing id.',
            ];
        }

        $orderName = trim((string) ($order['name'] ?? ('#' . $orderId)));
        $existing  = $this->events->findByOrderAndTopic($orderId, $topic);

        if ($existing !== null) {
            $status = (string) ($existing['status'] ?? '');

            if (in_array($status, ['completed', 'processing'], true)) {
                if ($reuseLogId !== null && $status === 'completed') {
                    service('activityLog')->updateInventoryShopifySaleLog(
                        $reuseLogId,
                        'completed',
                        sprintf('Order %s already completed (no double deduct).', $orderName),
                        [
                            'shopify_order_id' => $orderId,
                            'order_name'       => $orderName,
                            'topic'            => $topic,
                            'replayed'         => true,
                            'duplicate'        => true,
                        ],
                    );
                }

                return [
                    'ok'        => true,
                    'duplicate' => true,
                    'status'    => $status,
                    'message'   => sprintf('Order %s already %s.', $orderName, $status),
                    'event_id'  => (int) $existing['id'],
                ];
            }
        }

        $eventId = $existing !== null
            ? (int) $existing['id']
            : (int) $this->events->insert([
                'shopify_order_id' => $orderId,
                'order_name'       => $orderName,
                'topic'            => $topic,
                'status'           => 'processing',
            ]);

        if ($existing !== null) {
            $this->events->update($eventId, [
                'status'        => 'processing',
                'error_message' => null,
                'order_name'    => $orderName,
            ]);
        }

        try {
            $lineQtyBySku = $this->aggregateLineQuantities($order);
            $lines        = [];
            $warnings     = [];

            if ($lineQtyBySku === []) {
                $message = sprintf('Shopify order %s had no SKU line items to sync.', $orderName);
                $details = [
                    'shopify_order_id' => $orderId,
                    'order_name'       => $orderName,
                    'topic'            => $topic,
                    'lines'            => [],
                    'replayed'         => $reuseLogId !== null,
                ];
                $logId = $this->writeSaleLog($reuseLogId, $message, 'ignored', $details, $orderId);

                $this->events->update($eventId, [
                    'status'          => 'ignored',
                    'activity_log_id' => $logId,
                    'result'          => ['lines' => []],
                    'processed_at'    => date('Y-m-d H:i:s'),
                ]);

                return [
                    'ok'        => true,
                    'duplicate' => false,
                    'status'    => 'ignored',
                    'message'   => $message,
                    'event_id'  => $eventId,
                    'lines'     => [],
                ];
            }

            foreach ($lineQtyBySku as $sku => $soldQty) {
                // PHP casts numeric string keys (e.g. "36519") to int in arrays.
                $lines[] = $this->processSkuSale((string) $sku, (int) $soldQty, $warnings);
            }

            $updated = count(array_filter($lines, static fn (array $line): bool => ($line['status'] ?? '') === 'updated'));
            $missing = count(array_filter($lines, static fn (array $line): bool => ($line['status'] ?? '') === 'missing'));
            $failed  = count(array_filter($lines, static fn (array $line): bool => ($line['status'] ?? '') === 'failed'));

            $status = $failed > 0 && $updated === 0
                ? 'failed'
                : ($updated > 0 || $missing > 0 ? 'completed' : 'ignored');

            $message = sprintf(
                'Shopify order %s: sold %d SKU line(s). Updated %d, not in inventory %d, failed %d.',
                $orderName,
                count($lines),
                $updated,
                $missing,
                $failed,
            );

            if ($warnings !== []) {
                $message .= ' ' . implode(' ', array_slice($warnings, 0, 3));
            }

            $details = [
                'shopify_order_id' => $orderId,
                'order_name'       => $orderName,
                'topic'            => $topic,
                'lines'            => $lines,
                'warnings'         => $warnings,
                'updated'          => $updated,
                'missing'          => $missing,
                'failed'           => $failed,
                'replayed'         => $reuseLogId !== null,
            ];

            $logId = $this->writeSaleLog(
                $reuseLogId,
                $message,
                $status === 'failed' ? 'failed' : 'completed',
                $details,
                $orderId,
            );

            $this->events->update($eventId, [
                'status'          => $status,
                'activity_log_id' => $logId,
                'result'          => [
                    'lines'    => $lines,
                    'warnings' => $warnings,
                    'updated'  => $updated,
                    'missing'  => $missing,
                    'failed'   => $failed,
                ],
                'error_message'   => $status === 'failed' ? mb_substr($message, 0, 500) : null,
                'processed_at'    => date('Y-m-d H:i:s'),
            ]);

            return [
                'ok'        => $status !== 'failed',
                'duplicate' => false,
                'status'    => $status,
                'message'   => $message,
                'event_id'  => $eventId,
                'lines'     => $lines,
                'warnings'  => $warnings,
            ];
        } catch (\Throwable $exception) {
            $message = sprintf('Shopify order %s failed: %s', $orderName, $exception->getMessage());
            $details = [
                'shopify_order_id' => $orderId,
                'order_name'       => $orderName,
                'topic'            => $topic,
                'error'            => $exception->getMessage(),
                'replayed'         => $reuseLogId !== null,
            ];

            $logId = $this->writeSaleLog($reuseLogId, $message, 'failed', $details, $orderId);

            $this->events->update($eventId, [
                'status'          => 'failed',
                'activity_log_id' => $logId,
                'error_message'   => mb_substr($exception->getMessage(), 0, 500),
                'processed_at'    => date('Y-m-d H:i:s'),
            ]);

            return [
                'ok'        => false,
                'duplicate' => false,
                'status'    => 'failed',
                'message'   => $message,
                'event_id'  => $eventId,
            ];
        }
    }

    /**
     * @param array<string, mixed> $details
     */
    private function writeSaleLog(
        ?int $reuseLogId,
        string $message,
        string $status,
        array $details,
        int $orderId,
    ): int {
        if ($reuseLogId !== null && $reuseLogId > 0) {
            service('activityLog')->updateInventoryShopifySaleLog($reuseLogId, $status, $message, $details);

            return $reuseLogId;
        }

        return service('activityLog')->logInventoryShopifySale(
            $message,
            $status,
            $details,
            $orderId,
        );
    }

    /**
     * @param array<string, mixed> $order
     *
     * @return array<string, int> sku => qty
     */
    private function aggregateLineQuantities(array $order): array
    {
        $items = $order['line_items'] ?? [];

        if (! is_array($items)) {
            return [];
        }

        /** @var array<string, array{sku: string, qty: int}> $bySku */
        $bySku = [];

        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }

            $sku = trim((string) ($item['sku'] ?? ''));
            $qty = max(0, (int) ($item['quantity'] ?? 0));

            if ($sku === '' || $qty <= 0) {
                continue;
            }

            $key = strtoupper($sku);

            if (! isset($bySku[$key])) {
                $bySku[$key] = ['sku' => $sku, 'qty' => 0];
            }

            $bySku[$key]['qty'] += $qty;
        }

        $out = [];

        foreach ($bySku as $entry) {
            $out[$entry['sku']] = $entry['qty'];
        }

        return $out;
    }

    /**
     * @param list<string> $warnings
     *
     * @return array<string, mixed>
     */
    private function processSkuSale(string $sku, int $soldQty, array &$warnings): array
    {
        $row = $this->inventory->findPreferredRowForSku($sku);

        if ($row === null) {
            $warnings[] = sprintf('SKU %s not found in inventory.', $sku);

            return [
                'sku'      => $sku,
                'sold_qty' => $soldQty,
                'status'   => 'missing',
                'message'  => 'Not found in inventory.',
            ];
        }

        $rowId     = (int) ($row['id'] ?? 0);
        $canonical = trim((string) ($row['sku'] ?? $sku));
        $currentLv = Net32Stores::qtyFromRow($row, Net32Stores::LV);
        $currentLv = $currentLv === null || $currentLv === '' ? 0 : max(0, (int) $currentLv);
        $newLv     = max(0, $currentLv - $soldQty);

        $line = [
            'sku'         => $canonical,
            'inventory_id'=> $rowId,
            'sold_qty'    => $soldQty,
            'lv_before'   => $currentLv,
            'lv_after'    => $newLv,
            'net32'       => null,
            'shopify'     => null,
            'status'      => 'updated',
            'message'     => '',
        ];

        if ($newLv === $currentLv && $soldQty > 0 && $currentLv === 0) {
            $line['message'] = 'LV already 0; nothing to deduct.';
            $line['status']  = 'updated';
            // Still try to align Shopify to 0.
        }

        $net32 = $this->quantityCheck->pushStoreQuantitiesToNet32($canonical, [
            Net32Stores::LV => $newLv,
        ]);

        if (! ($net32['ok'] ?? false)) {
            $line['status']  = 'failed';
            $line['net32']   = 'failed';
            $line['message'] = (string) ($net32['message'] ?? 'Net32 update failed.');
            $warnings[]      = sprintf('%s: %s', $canonical, $line['message']);

            return $line;
        }

        $line['net32'] = 'updated';

        $syncedAt = date('Y-m-d H:i:s');
        $this->inventory->update($rowId, [
            'quantity'         => $newLv,
            'qty_lv'           => $newLv,
            'net32_checked_at' => $syncedAt,
            'net32_exists_lv'  => 1,
        ]);

        $fresh = $this->inventory->find($rowId) ?? array_merge($row, [
            'quantity' => $newLv,
            'qty_lv'   => $newLv,
        ]);

        if (! empty($fresh['shopify_exists']) && trim((string) ($fresh['shopify_inventory_item_id'] ?? '')) !== '') {
            $shopify = $this->shopifyQtySync->pushLvFromInventoryRow($fresh);

            if (! ($shopify['ok'] ?? false)) {
                $line['shopify'] = 'failed';
                $line['status']  = 'failed';
                $line['message'] = trim(
                    'Net32/dashboard updated, but Shopify failed: '
                    . (string) ($shopify['message'] ?? 'unknown error'),
                );
                $warnings[] = sprintf('%s: %s', $canonical, $line['message']);

                return $line;
            }

            $line['shopify'] = ! empty($shopify['skipped']) ? 'unchanged' : 'updated';
        } else {
            $line['shopify'] = 'skipped_not_matched';
            $warnings[]      = sprintf('%s: not matched in Shopify (run Match Shopify).', $canonical);
        }

        $line['message'] = sprintf(
            'LV %d→%d (sold %d). Net32 %s. Shopify %s.',
            $currentLv,
            $newLv,
            $soldQty,
            (string) $line['net32'],
            (string) $line['shopify'],
        );

        return $line;
    }
}
