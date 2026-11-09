<?php

declare(strict_types=1);

namespace App\Services;

use App\Libraries\Shopify\Shopify;
use App\Models\InventoryModel;
use CodeIgniter\CLI\CLI;

class InventoryShopifyQtySyncService
{
    private const DB_UPDATE_CHUNK = 200;

    public function __construct(
        private readonly InventoryModel $inventory,
        private readonly Shopify $shopify,
    ) {
    }

    /**
     * Push LV qty to Shopify for matched inventory SKUs.
     * Manual one-off Shopify qty edits use pushSingleQuantity(), not this path.
     *
     * @param null|callable(int $percent, string $message, array<string, mixed> $counts): void $onProgress
     *
     * @return array{
     *     candidates: int,
     *     unique_skus: int,
     *     updated: int,
     *     unchanged: int,
     *     skipped_null_lv: int,
     *     failed: int,
     *     location_id: string,
     *     synced_at: string,
     *     errors: list<string>,
     *     report_file: string|null,
     *     report_filename: string|null
     * }
     */
    public function syncAll(
        bool $verbose = false,
        ?callable $onProgress = null,
        ?string $reportKey = null,
        bool $withReport = false,
    ): array {

        $this->reportProgress($onProgress, 2, 'Resolving Shopify location…', []);

        $locationId = $this->shopify->inventory()->resolveLocationId(
            $this->shopify->config()->locationId,
        );

        if ($verbose) {
            CLI::write('Shopify location: ' . $locationId, 'green');
            CLI::write('Loading matched inventory SKUs…', 'yellow');
        }

        $this->reportProgress($onProgress, 8, 'Loading matched inventory SKUs…', [
            'location_id' => $locationId,
        ]);

        $rows = $this->inventory->db->table($this->inventory->table)
            ->select('id, sku, qty_lv, shopify_inventory_item_id, shopify_last_pushed_qty')
            ->where('shopify_exists', 1)
            ->where('shopify_inventory_item_id IS NOT NULL', null, false)
            ->where('shopify_inventory_item_id !=', '')
            ->get()
            ->getResultArray();

        /** @var array<string, array{sku: string, inventory_item_id: string, qty_lv: int|null, push_qty: int|null, last_pushed: int|null, row_ids: list<int>}> $byItem */
        $byItem = [];

        foreach ($rows as $row) {
            $itemId = trim((string) ($row['shopify_inventory_item_id'] ?? ''));
            $id     = (int) ($row['id'] ?? 0);

            if ($itemId === '' || $id <= 0) {
                continue;
            }

            $qtyLv = $this->nullableInt($row['qty_lv'] ?? null);

            if (! isset($byItem[$itemId])) {
                $byItem[$itemId] = [
                    'sku'               => trim((string) ($row['sku'] ?? '')),
                    'inventory_item_id' => $itemId,
                    'qty_lv'            => $qtyLv,
                    'push_qty'          => $qtyLv,
                    'last_pushed'       => $this->nullableInt($row['shopify_last_pushed_qty'] ?? null),
                    'row_ids'           => [$id],
                ];

                continue;
            }

            $byItem[$itemId]['row_ids'][] = $id;

            if ($byItem[$itemId]['qty_lv'] === null && $qtyLv !== null) {
                $byItem[$itemId]['qty_lv'] = $qtyLv;
            } elseif ($qtyLv !== null && $byItem[$itemId]['qty_lv'] !== null) {
                // Multi-bin rows should share LV qty after Net32 sync; keep the max if they diverge.
                $byItem[$itemId]['qty_lv'] = max($byItem[$itemId]['qty_lv'], $qtyLv);
            }

            if ($byItem[$itemId]['sku'] === '' && trim((string) ($row['sku'] ?? '')) !== '') {
                $byItem[$itemId]['sku'] = trim((string) $row['sku']);
            }

            $byItem[$itemId]['push_qty'] = $byItem[$itemId]['qty_lv'];
        }

        $candidates  = count($byItem);
        $updated     = 0;
        $unchanged   = 0;
        $skippedNull = 0;
        $failed      = 0;
        $errors      = [];
        $syncedAt    = date('Y-m-d H:i:s');
        $toPush      = [];
        $reportRows  = [];

        foreach ($byItem as $item) {
            if ($item['push_qty'] === null) {
                $skippedNull++;
                $reportRows[] = [
                    'status'                    => 'skipped_null_qty',
                    'sku'                       => $item['sku'],
                    'lv_qty'                    => '',
                    'pushed_qty'                => '',
                    'inventory_row_count'       => (string) count($item['row_ids']),
                    'shopify_inventory_item_id' => $item['inventory_item_id'],
                    'notes'                     => 'LV qty is empty; skipped',
                ];

                continue;
            }

            if ($item['last_pushed'] !== null && $item['last_pushed'] === $item['push_qty']) {
                $unchanged++;
                $reportRows[] = [
                    'status'                    => 'unchanged',
                    'sku'                       => $item['sku'],
                    'lv_qty'                    => (string) $item['qty_lv'],
                    'pushed_qty'                => (string) $item['push_qty'],
                    'inventory_row_count'       => (string) count($item['row_ids']),
                    'shopify_inventory_item_id' => $item['inventory_item_id'],
                    'notes'                     => 'Already matches last pushed qty',
                ];

                continue;
            }

            $toPush[] = $item;
        }

        $this->reportProgress($onProgress, 15, sprintf('Pushing %d SKU(s) to Shopify…', count($toPush)), [
            'candidates'      => $candidates,
            'unique_skus'     => $candidates,
            'to_push'         => count($toPush),
            'unchanged'       => $unchanged,
            'skipped_null_lv' => $skippedNull,
            'location_id'     => $locationId,
        ]);

        if ($verbose) {
            CLI::write(sprintf(
                'Candidates: %d | To push: %d | Unchanged: %d | Null LV qty: %d',
                $candidates,
                count($toPush),
                $unchanged,
                $skippedNull,
            ), 'yellow');
        }

        $pushPayload = [];
        $pushMeta    = [];

        foreach ($toPush as $item) {
            $pushPayload[] = [
                'inventory_item_id' => $item['inventory_item_id'],
                'quantity'          => (int) $item['push_qty'],
            ];
            $pushMeta[$item['inventory_item_id']] = $item;
        }

        $apiResult = $pushPayload === []
            ? ['updated' => 0, 'failed' => 0, 'errors' => [], 'results' => []]
            : $this->shopify->inventory()->setAvailableQuantities($locationId, $pushPayload);

        $errors = array_merge($errors, $apiResult['errors'] ?? []);

        $successfulIds = [];
        $processed     = 0;
        $totalPush     = max(1, count($toPush));

        foreach ($apiResult['results'] as $resultRow) {
            $processed++;
            $itemId = (string) ($resultRow['inventory_item_id'] ?? '');
            $meta   = $pushMeta[$itemId] ?? null;

            if ($meta === null) {
                foreach ($pushMeta as $key => $candidate) {
                    if ($this->sameInventoryItemId($key, $itemId)) {
                        $meta   = $candidate;
                        $itemId = $key;
                        break;
                    }
                }
            }

            if ($meta === null) {
                continue;
            }

            $ok = ! empty($resultRow['ok']);

            if ($ok) {
                $updated++;
                $successfulIds[] = $itemId;
                $reportRows[] = [
                    'status'                    => 'updated',
                    'sku'                       => $meta['sku'],
                    'lv_qty'                    => $meta['qty_lv'] === null ? '' : (string) $meta['qty_lv'],
                    'pushed_qty'                => (string) $meta['push_qty'],
                    'inventory_row_count'       => (string) count($meta['row_ids']),
                    'shopify_inventory_item_id' => $meta['inventory_item_id'],
                    'notes'                     => 'Pushed LV qty to Shopify',
                ];
            } else {
                $failed++;
                $errorMsg = (string) ($resultRow['error'] ?? 'Unknown Shopify error');
                $errors[] = $meta['sku'] !== ''
                    ? sprintf('%s: %s', $meta['sku'], $errorMsg)
                    : $errorMsg;
                $reportRows[] = [
                    'status'                    => 'failed',
                    'sku'                       => $meta['sku'],
                    'lv_qty'                    => $meta['qty_lv'] === null ? '' : (string) $meta['qty_lv'],
                    'pushed_qty'                => '',
                    'inventory_row_count'       => (string) count($meta['row_ids']),
                    'shopify_inventory_item_id' => $meta['inventory_item_id'],
                    'notes'                     => $errorMsg,
                ];
            }

            if ($processed % 25 === 0 || $processed === count($apiResult['results'])) {
                $percent = 15 + (int) floor(($processed / $totalPush) * 70);
                $this->reportProgress(
                    $onProgress,
                    min(85, $percent),
                    sprintf('Pushed %d / %d SKU(s)…', $processed, count($toPush)),
                    [
                        'updated'   => $updated,
                        'failed'    => $failed,
                        'unchanged' => $unchanged,
                    ],
                );
            }
        }

        $this->reportProgress($onProgress, 88, 'Updating inventory rows…', [
            'updated' => $updated,
            'failed'  => $failed,
        ]);

        $this->markRowsSynced($byItem, $successfulIds, $syncedAt);

        $report = ['report_file' => null, 'report_filename' => null];

        if ($withReport) {
            $report = $this->writeReport($reportRows, $reportKey ?? ('sync-' . date('Ymd-His')));
        }

        $result = [
            'candidates'      => $candidates,
            'unique_skus'     => $candidates,
            'updated'         => $updated,
            'unchanged'       => $unchanged,
            'skipped_null_lv' => $skippedNull,
            'failed'          => $failed,
            'location_id'     => $locationId,
            'synced_at'       => $syncedAt,
            'errors'          => array_values(array_unique(array_slice($errors, 0, 50))),
            'with_report'     => $withReport,
            'report_file'     => $report['report_file'],
            'report_filename' => $report['report_filename'],
        ];

        if ($verbose) {
            CLI::write(sprintf(
                'Done. Updated: %d | Unchanged: %d | Null LV qty: %d | Failed: %d',
                $updated,
                $unchanged,
                $skippedNull,
                $failed,
            ), $failed > 0 ? 'yellow' : 'green');
        }

        $this->reportProgress($onProgress, 100, 'Shopify qty sync complete.', $result);

        return $result;
    }

    /**
     * @param array<string, array{sku: string, inventory_item_id: string, qty_lv: int|null, push_qty: int|null, last_pushed: int|null, row_ids: list<int>}> $byItem
     * @param list<string> $successfulIds
     */
    private function markRowsSynced(array $byItem, array $successfulIds, string $syncedAt): void
    {
        if ($successfulIds === []) {
            return;
        }

        $successLookup = [];

        foreach ($successfulIds as $id) {
            $successLookup[$id] = true;
        }

        $rowUpdates = [];

        foreach ($byItem as $itemId => $item) {
            if (! isset($successLookup[$itemId])) {
                continue;
            }

            foreach ($item['row_ids'] as $rowId) {
                $rowUpdates[] = [
                    'id'                      => $rowId,
                    'shopify_qty'             => (int) $item['push_qty'],
                    'shopify_last_pushed_qty' => (int) $item['push_qty'],
                    'shopify_qty_synced_at'   => $syncedAt,
                ];
            }
        }

        foreach (array_chunk($rowUpdates, self::DB_UPDATE_CHUNK) as $chunk) {
            foreach ($chunk as $update) {
                $this->inventory->db->table($this->inventory->table)
                    ->where('id', $update['id'])
                    ->update([
                        'shopify_qty'             => $update['shopify_qty'],
                        'shopify_last_pushed_qty' => $update['shopify_last_pushed_qty'],
                        'shopify_qty_synced_at'   => $update['shopify_qty_synced_at'],
                    ]);
            }
        }
    }

    /**
     * @param list<array<string, string>> $reportRows
     *
     * @return array{report_file: string|null, report_filename: string|null}
     */
    private function writeReport(array $reportRows, string $reportKey): array
    {
        $dir = rtrim(WRITEPATH, '/\\') . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'shopify-qty-sync';

        if (! is_dir($dir) && ! @mkdir($dir, 0775, true) && ! is_dir($dir)) {
            log_message('error', 'Unable to create Shopify qty sync report directory: {dir}', ['dir' => $dir]);

            return ['report_file' => null, 'report_filename' => null];
        }

        $safeKey  = preg_replace('/[^a-zA-Z0-9_-]+/', '-', $reportKey) ?: 'report';
        $filename = sprintf('shopify-qty-sync-%s-%s.csv', $safeKey, date('Ymd-His'));
        $path     = $dir . DIRECTORY_SEPARATOR . $filename;
        $handle   = fopen($path, 'wb');

        if ($handle === false) {
            log_message('error', 'Unable to write Shopify qty sync report: {path}', ['path' => $path]);

            return ['report_file' => null, 'report_filename' => null];
        }

        fwrite($handle, "\xEF\xBB\xBF");
        fputcsv($handle, [
            'status',
            'sku',
            'lv_qty',
            'pushed_qty',
            'inventory_row_count',
            'shopify_inventory_item_id',
            'notes',
        ]);

        usort($reportRows, static function (array $a, array $b): int {
            return strnatcasecmp((string) ($a['sku'] ?? ''), (string) ($b['sku'] ?? ''));
        });

        foreach ($reportRows as $row) {
            fputcsv($handle, [
                $row['status'] ?? '',
                $row['sku'] ?? '',
                $row['lv_qty'] ?? '',
                $row['pushed_qty'] ?? '',
                $row['inventory_row_count'] ?? '',
                $row['shopify_inventory_item_id'] ?? '',
                $row['notes'] ?? '',
            ]);
        }

        fclose($handle);

        return [
            'report_file'     => 'uploads/shopify-qty-sync/' . $filename,
            'report_filename' => $filename,
        ];
    }

    public function resolveReportPath(?string $relativePath): ?string
    {
        if ($relativePath === null || $relativePath === '') {
            return null;
        }

        if (! str_starts_with($relativePath, 'uploads/shopify-qty-sync/')) {
            return null;
        }

        $absolute = rtrim(WRITEPATH, '/\\') . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $relativePath);

        return is_file($absolute) ? $absolute : null;
    }

    /**
     * Push LV qty to Shopify for a matched inventory row (and sibling rows sharing the item).
     *
     * @param array<string, mixed> $row
     *
     * @return array{
     *     ok: bool,
     *     skipped?: bool,
     *     message: string,
     *     shopify_qty?: int|null,
     *     updated_ids?: list<int>
     * }
     */
    public function pushLvFromInventoryRow(array $row): array
    {
        if (empty($row['shopify_exists'])) {
            return [
                'ok'      => true,
                'skipped' => true,
                'message' => 'Not in Shopify.',
            ];
        }

        $inventoryItemId = trim((string) ($row['shopify_inventory_item_id'] ?? ''));

        if ($inventoryItemId === '') {
            return [
                'ok'      => false,
                'message' => 'Missing Shopify inventory item ID. Run Match Shopify Products first.',
            ];
        }

        $qtyLv = $this->nullableInt($row['qty_lv'] ?? ($row['quantity'] ?? null));

        if ($qtyLv === null) {
            return [
                'ok'      => true,
                'skipped' => true,
                'message' => 'No LV qty to push to Shopify.',
            ];
        }

        $qtyLv = max(0, $qtyLv);
        $currentShopifyQty = $this->nullableInt($row['shopify_qty'] ?? null);
        $lastPushed        = $this->nullableInt($row['shopify_last_pushed_qty'] ?? null);

        if ($currentShopifyQty === $qtyLv && $lastPushed === $qtyLv) {
            return [
                'ok'          => true,
                'skipped'     => true,
                'message'     => sprintf('Shopify qty already %d.', $qtyLv),
                'shopify_qty' => $qtyLv,
                'updated_ids' => [],
            ];
        }

        $push = $this->pushSingleQuantity($inventoryItemId, $qtyLv);

        if (! ($push['ok'] ?? false)) {
            return [
                'ok'      => false,
                'message' => (string) ($push['message'] ?? 'Could not update Shopify qty.'),
            ];
        }

        $syncedAt = date('Y-m-d H:i:s');
        $ids      = $this->siblingIdsForShopifyItem($row);

        if ($ids === []) {
            $id = (int) ($row['id'] ?? 0);
            $ids = $id > 0 ? [$id] : [];
        }

        if ($ids !== []) {
            $this->inventory->db->table($this->inventory->table)
                ->whereIn('id', $ids)
                ->update([
                    'shopify_qty'             => $qtyLv,
                    'shopify_last_pushed_qty' => $qtyLv,
                    'shopify_qty_synced_at'   => $syncedAt,
                    'shopify_qty_override'    => null,
                ]);
        }

        $sku = trim((string) ($row['sku'] ?? ''));

        return [
            'ok'          => true,
            'message'     => sprintf(
                'Shopify qty%s updated to %d from LV.',
                $sku !== '' ? ' for ' . $sku : '',
                $qtyLv,
            ),
            'shopify_qty' => $qtyLv,
            'updated_ids' => $ids,
        ];
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return list<int>
     */
    private function siblingIdsForShopifyItem(array $row): array
    {
        $itemId = trim((string) ($row['shopify_inventory_item_id'] ?? ''));
        $sku    = trim((string) ($row['sku'] ?? ''));
        $id     = (int) ($row['id'] ?? 0);

        $builder = $this->inventory->db->table($this->inventory->table)
            ->select('id')
            ->where('shopify_exists', 1);

        if ($itemId !== '') {
            $builder->where('shopify_inventory_item_id', $itemId);
        } elseif ($sku !== '') {
            $builder->where('LOWER(sku)', strtolower($sku));
        } elseif ($id > 0) {
            return [$id];
        } else {
            return [];
        }

        $ids = [];

        foreach ($builder->get()->getResultArray() as $sibling) {
            $siblingId = (int) ($sibling['id'] ?? 0);

            if ($siblingId > 0) {
                $ids[] = $siblingId;
            }
        }

        if ($id > 0 && ! in_array($id, $ids, true)) {
            $ids[] = $id;
        }

        return $ids;
    }

    /**
     * Push one inventory item's available qty to Shopify immediately (manual Qty edit).
     *
     * @return array{ok: bool, message: string, quantity?: int}
     */
    public function pushSingleQuantity(string $inventoryItemId, int $quantity): array
    {
        $inventoryItemId = trim($inventoryItemId);
        $quantity        = max(0, $quantity);

        if ($inventoryItemId === '') {
            return ['ok' => false, 'message' => 'Missing Shopify inventory item ID.'];
        }

        try {
            $locationId = $this->shopify->inventory()->resolveLocationId(
                $this->shopify->config()->locationId,
            );

            $apiResult = $this->shopify->inventory()->setAvailableQuantities($locationId, [[
                'inventory_item_id' => $inventoryItemId,
                'quantity'          => $quantity,
            ]]);
        } catch (\Throwable $exception) {
            return [
                'ok'      => false,
                'message' => 'Could not update Shopify qty: ' . $exception->getMessage(),
            ];
        }

        $resultRow = $apiResult['results'][0] ?? null;

        if (! is_array($resultRow) || empty($resultRow['ok'])) {
            $error = is_array($resultRow)
                ? trim((string) ($resultRow['error'] ?? ''))
                : '';

            if ($error === '' && ! empty($apiResult['errors'][0])) {
                $error = (string) $apiResult['errors'][0];
            }

            return [
                'ok'      => false,
                'message' => $error !== ''
                    ? 'Could not update Shopify qty: ' . $error
                    : 'Could not update Shopify qty.',
            ];
        }

        return [
            'ok'       => true,
            'message'  => sprintf('Shopify qty updated to %d.', $quantity),
            'quantity' => $quantity,
        ];
    }

    /**
     * @param null|callable(int $percent, string $message, array<string, mixed> $counts): void $onProgress
     * @param array<string, mixed> $counts
     */
    private function reportProgress(?callable $onProgress, int $percent, string $message, array $counts): void
    {
        if ($onProgress !== null) {
            $onProgress($percent, $message, $counts);
        }
    }

    private function nullableInt(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        return (int) $value;
    }

    private function sameInventoryItemId(string $a, string $b): bool
    {
        $normalize = static function (string $value): string {
            $value = trim($value);

            if (str_starts_with($value, 'gid://shopify/InventoryItem/')) {
                return substr($value, strlen('gid://shopify/InventoryItem/'));
            }

            return $value;
        };

        return $normalize($a) === $normalize($b);
    }
}
