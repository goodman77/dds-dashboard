<?php

declare(strict_types=1);

namespace App\Services;

use App\Libraries\Shopify\Shopify;
use App\Models\InventoryModel;
use CodeIgniter\CLI\CLI;

class InventoryShopifyMatchService
{
    public function __construct(
        private readonly InventoryModel $inventory,
        private readonly Shopify $shopify,
    ) {
    }

    /**
     * Check one inventory row against Shopify: match by SKU if needed, pull available qty.
     * Updates every inventory row with the same SKU (case-insensitive).
     *
     * @return array{
     *     ok: bool,
     *     message: string,
     *     id: int,
     *     sku: string,
     *     shopify_exists: bool,
     *     shopify_qty: int|null,
     *     shopify_inventory_item_id: string|null,
     *     updated_ids: list<int>
     * }
     */
    public function checkRow(int $id): array
    {
        $row = $this->inventory->find($id);

        if ($row === null) {
            return [
                'ok'                        => false,
                'message'                   => 'Inventory row not found.',
                'id'                        => $id,
                'sku'                       => '',
                'shopify_exists'            => false,
                'shopify_qty'               => null,
                'shopify_inventory_item_id' => null,
                'updated_ids'               => [],
            ];
        }

        $sku = trim((string) ($row['sku'] ?? ''));

        if ($sku === '') {
            return [
                'ok'                        => false,
                'message'                   => 'This row has no SKU to check in Shopify.',
                'id'                        => $id,
                'sku'                       => '',
                'shopify_exists'            => false,
                'shopify_qty'               => null,
                'shopify_inventory_item_id' => null,
                'updated_ids'               => [],
            ];
        }

        try {
            $match = $this->shopify->products()->findActiveVariantBySku($sku);
        } catch (\Throwable $exception) {
            return [
                'ok'                        => false,
                'message'                   => 'Shopify lookup failed: ' . $exception->getMessage(),
                'id'                        => $id,
                'sku'                       => $sku,
                'shopify_exists'            => ! empty($row['shopify_exists']),
                'shopify_qty'               => array_key_exists('shopify_qty', $row) && $row['shopify_qty'] !== null
                    ? (int) $row['shopify_qty']
                    : null,
                'shopify_inventory_item_id' => trim((string) ($row['shopify_inventory_item_id'] ?? '')) ?: null,
                'updated_ids'               => [],
            ];
        }

        $siblingIds = $this->inventory->db->table($this->inventory->table)
            ->select('id')
            ->where('LOWER(sku)', strtolower($sku))
            ->get()
            ->getResultArray();

        $updatedIds = array_values(array_filter(array_map(
            static fn (array $sibling): int => (int) ($sibling['id'] ?? 0),
            $siblingIds,
        ), static fn (int $siblingId): bool => $siblingId > 0));

        if ($updatedIds === []) {
            $updatedIds = [$id];
        }

        $checkedAt = date('Y-m-d H:i:s');

        if ($match === null) {
            foreach ($updatedIds as $siblingId) {
                $this->inventory->update($siblingId, [
                    'shopify_exists'            => 0,
                    'shopify_inventory_item_id' => null,
                    'shopify_qty'               => null,
                    'shopify_checked_at'        => $checkedAt,
                ]);
            }

            return [
                'ok'                        => true,
                'message'                   => sprintf('SKU %s is not in Shopify (active).', $sku),
                'id'                        => $id,
                'sku'                       => $sku,
                'shopify_exists'            => false,
                'shopify_qty'               => null,
                'shopify_inventory_item_id' => null,
                'updated_ids'               => $updatedIds,
            ];
        }

        $shopifyQty = $match['quantity'] === null ? null : (int) $match['quantity'];
        $itemId     = (string) $match['inventory_item_id'];

        foreach ($updatedIds as $siblingId) {
            $this->inventory->update($siblingId, [
                'shopify_exists'            => 1,
                'shopify_inventory_item_id' => $itemId,
                'shopify_qty'               => $shopifyQty,
                'shopify_checked_at'        => $checkedAt,
            ]);
        }

        $qtyLabel = $shopifyQty === null ? '—' : (string) $shopifyQty;

        return [
            'ok'                        => true,
            'message'                   => sprintf('SKU %s is in Shopify. Qty %s.', $sku, $qtyLabel),
            'id'                        => $id,
            'sku'                       => $sku,
            'shopify_exists'            => true,
            'shopify_qty'               => $shopifyQty,
            'shopify_inventory_item_id' => $itemId,
            'updated_ids'               => $updatedIds,
        ];
    }

    /**
     * Pull Shopify variants and mark each inventory row as in/out of Shopify.
     * SKU matching is case-insensitive (both sides lowercased).
     *
     * @param null|callable(int $percent, string $message, array<string, mixed> $counts): void $onProgress
     *
     * @return array{
     *     active_products: int,
     *     active_skus: int,
     *     shopify_skus: int,
     *     inventory_rows: int,
     *     matched: int,
     *     matched_unique_skus: int,
     *     missing: int,
     *     shopify_skus_not_in_inventory: int,
     *     shopify_skus_not_in_inventory_sample: list<string>,
     *     case_insensitive: bool,
     *     checked_at: string,
     *     report_file: string|null,
     *     report_filename: string|null
     * }
     */
    public function matchAll(
        bool $verbose = false,
        ?callable $onProgress = null,
        ?string $reportKey = null,
        bool $withReport = false,
    ): array {

        $this->reportProgress($onProgress, 5, 'Connecting to Shopify…', []);

        if ($verbose) {
            CLI::write('Fetching active Shopify product variants...', 'yellow');
        }

        $shopifyData = $this->shopify->products()->fetchSkuInventoryMap(
            static function (int $fetched) use ($onProgress): void {
                $percent = min(55, 5 + (int) floor($fetched / 20));
                if ($onProgress !== null) {
                    $onProgress($percent, sprintf('Fetching active Shopify variants… %d so far', $fetched), [
                        'variants_fetched' => $fetched,
                    ]);
                }
            },
        );

        $shopifyBySku   = $shopifyData['by_sku'];
        $activeProducts = $shopifyData['active_products'];
        $activeSkus     = $shopifyData['active_skus'];

        if ($verbose) {
            CLI::write(sprintf(
                'Found %d active Shopify product(s) / %d unique active SKU(s).',
                $activeProducts,
                $activeSkus,
            ), 'green');
            CLI::write('Matching inventory rows (case-insensitive SKUs)...', 'yellow');
        }

        $this->reportProgress($onProgress, 60, 'Matching inventory SKUs to Shopify…', [
            'active_products' => $activeProducts,
            'active_skus'     => $activeSkus,
        ]);

        $rows = $this->inventory->db->table($this->inventory->table)
            ->select('id, sku')
            ->get()
            ->getResultArray();

        $checkedAt             = date('Y-m-d H:i:s');
        $matched               = 0;
        $missing               = 0;
        $matchedShopifyKeys    = [];
        $inventoryMatchCounts = []; // key => count of inventory rows
        $inventoryOnlyBySku   = []; // key => ['sku' => string, 'count' => int]
        $updates              = [];
        $totalRows            = count($rows);

        foreach ($rows as $index => $row) {
            $id  = (int) ($row['id'] ?? 0);
            $sku = trim((string) ($row['sku'] ?? ''));
            $key = strtolower($sku);

            if ($id <= 0) {
                continue;
            }

            if ($key !== '' && isset($shopifyBySku[$key])) {
                $shopifyQty = $shopifyBySku[$key]['quantity'] ?? null;
                $updates[] = [
                    'id'                        => $id,
                    'shopify_exists'            => 1,
                    'shopify_inventory_item_id' => $shopifyBySku[$key]['inventory_item_id'],
                    'shopify_qty'               => $shopifyQty === null ? null : (int) $shopifyQty,
                    'shopify_checked_at'        => $checkedAt,
                ];
                $matched++;
                $matchedShopifyKeys[$key] = true;
                $inventoryMatchCounts[$key] = ($inventoryMatchCounts[$key] ?? 0) + 1;
            } else {
                $updates[] = [
                    'id'                        => $id,
                    'shopify_exists'            => 0,
                    'shopify_inventory_item_id' => null,
                    'shopify_qty'               => null,
                    'shopify_checked_at'        => $checkedAt,
                ];
                $missing++;

                if ($key !== '') {
                    if (! isset($inventoryOnlyBySku[$key])) {
                        $inventoryOnlyBySku[$key] = ['sku' => $sku, 'count' => 0];
                    }
                    $inventoryOnlyBySku[$key]['count']++;
                }
            }

            if ($onProgress !== null && ($index === 0 || ($index + 1) % 200 === 0 || ($index + 1) === $totalRows)) {
                $ratio   = $totalRows > 0 ? ($index + 1) / $totalRows : 1;
                $percent = 60 + (int) floor($ratio * 30);
                $onProgress($percent, sprintf('Matching inventory rows… %d / %d', $index + 1, $totalRows), [
                    'matched' => $matched,
                    'missing' => $missing,
                ]);
            }
        }

        $this->reportProgress($onProgress, 92, 'Saving match results…', [
            'matched' => $matched,
            'missing' => $missing,
        ]);

        foreach (array_chunk($updates, 200) as $chunk) {
            $this->inventory->db->table($this->inventory->table)->updateBatch($chunk, 'id');
        }

        $shopifyNotInInventory = [];

        foreach ($shopifyBySku as $key => $info) {
            if (! isset($matchedShopifyKeys[$key])) {
                $shopifyNotInInventory[] = $info['sku'];
            }
        }

        sort($shopifyNotInInventory, SORT_NATURAL | SORT_FLAG_CASE);
        $sample = array_slice($shopifyNotInInventory, 0, 25);

        $report = ['report_file' => null, 'report_filename' => null];

        if ($withReport) {
            $this->reportProgress($onProgress, 96, 'Building CSV report…', [
                'matched' => $matched,
                'missing' => $missing,
            ]);

            $report = $this->writeMatchReportCsv(
                $shopifyBySku,
                $matchedShopifyKeys,
                $inventoryMatchCounts,
                $inventoryOnlyBySku,
                $reportKey ?? ('manual-' . date('Ymd-His')),
            );
        }

        if ($verbose) {
            CLI::write(sprintf(
                'Done. Active products: %d | Active SKUs: %d | Inventory matched: %d | Inventory not in Shopify: %d | Shopify SKUs not in inventory: %d',
                $activeProducts,
                $activeSkus,
                $matched,
                $missing,
                count($shopifyNotInInventory),
            ), 'green');

            if (($report['report_file'] ?? null) !== null) {
                CLI::write('CSV report: ' . $report['report_file'], 'light_gray');
            }
        }

        $result = [
            'active_products'                      => $activeProducts,
            'active_skus'                          => $activeSkus,
            'shopify_skus'                         => $activeSkus,
            'inventory_rows'                       => $totalRows,
            'matched'                              => $matched,
            'matched_unique_skus'                  => count($matchedShopifyKeys),
            'missing'                              => $missing,
            'shopify_skus_not_in_inventory'        => count($shopifyNotInInventory),
            'shopify_skus_not_in_inventory_sample' => $sample,
            'case_insensitive'                     => true,
            'checked_at'                           => $checkedAt,
            'with_report'                          => $withReport,
            'report_file'                          => $report['report_file'],
            'report_filename'                      => $report['report_filename'],
        ];

        $this->reportProgress($onProgress, 100, 'Shopify match complete.', $result);

        return $result;
    }

    /**
     * @param array<string, array{sku: string, inventory_item_id: string, variant_id: string, product_id: string, quantity: int|null}> $shopifyBySku
     * @param array<string, true> $matchedShopifyKeys
     * @param array<string, int> $inventoryMatchCounts
     * @param array<string, array{sku: string, count: int}> $inventoryOnlyBySku
     *
     * @return array{report_file: string|null, report_filename: string|null}
     */
    private function writeMatchReportCsv(
        array $shopifyBySku,
        array $matchedShopifyKeys,
        array $inventoryMatchCounts,
        array $inventoryOnlyBySku,
        string $reportKey,
    ): array {
        $dir = rtrim(WRITEPATH, '/\\') . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'shopify-match';

        if (! is_dir($dir) && ! @mkdir($dir, 0775, true) && ! is_dir($dir)) {
            log_message('error', 'Unable to create Shopify match report directory: {dir}', ['dir' => $dir]);

            return ['report_file' => null, 'report_filename' => null];
        }

        $safeKey  = preg_replace('/[^a-zA-Z0-9_-]+/', '-', $reportKey) ?: 'report';
        $filename = sprintf('shopify-match-%s-%s.csv', $safeKey, date('Ymd-His'));
        $path     = $dir . DIRECTORY_SEPARATOR . $filename;

        $handle = fopen($path, 'wb');

        if ($handle === false) {
            log_message('error', 'Unable to write Shopify match report: {path}', ['path' => $path]);

            return ['report_file' => null, 'report_filename' => null];
        }

        fwrite($handle, "\xEF\xBB\xBF"); // UTF-8 BOM for Excel
        fputcsv($handle, [
            'status',
            'sku',
            'shopify_qty',
            'inventory_row_count',
            'shopify_product_id',
            'shopify_variant_id',
            'shopify_inventory_item_id',
            'notes',
        ]);

        // 1) Shopify SKUs that matched inventory
        $matchedKeys = array_keys($matchedShopifyKeys);
        natcasesort($matchedKeys);

        foreach ($matchedKeys as $key) {
            $info = $shopifyBySku[$key] ?? null;

            if (! is_array($info)) {
                continue;
            }

            fputcsv($handle, [
                'matched',
                $info['sku'],
                $this->formatShopifyQty($info['quantity'] ?? null),
                (string) ($inventoryMatchCounts[$key] ?? 0),
                $info['product_id'] ?? '',
                $info['variant_id'] ?? '',
                $info['inventory_item_id'] ?? '',
                'Found in both Shopify and inventory',
            ]);
        }

        // 2) Shopify SKUs with no inventory row
        $unmatchedKeys = [];

        foreach ($shopifyBySku as $key => $info) {
            if (! isset($matchedShopifyKeys[$key])) {
                $unmatchedKeys[] = $key;
            }
        }

        natcasesort($unmatchedKeys);

        foreach ($unmatchedKeys as $key) {
            $info = $shopifyBySku[$key];

            fputcsv($handle, [
                'shopify_not_in_inventory',
                $info['sku'],
                $this->formatShopifyQty($info['quantity'] ?? null),
                '0',
                $info['product_id'] ?? '',
                $info['variant_id'] ?? '',
                $info['inventory_item_id'] ?? '',
                'In Shopify (active) but not found in inventory',
            ]);
        }

        // 3) Inventory SKUs with no Shopify match
        $inventoryOnlyKeys = array_keys($inventoryOnlyBySku);
        natcasesort($inventoryOnlyKeys);

        foreach ($inventoryOnlyKeys as $key) {
            $info = $inventoryOnlyBySku[$key];

            fputcsv($handle, [
                'inventory_not_in_shopify',
                $info['sku'],
                '',
                (string) $info['count'],
                '',
                '',
                '',
                'In inventory but not found in active Shopify SKUs',
            ]);
        }

        fclose($handle);

        return [
            'report_file'     => 'uploads/shopify-match/' . $filename,
            'report_filename' => $filename,
        ];
    }

    private function formatShopifyQty(mixed $quantity): string
    {
        if ($quantity === null || $quantity === '') {
            return '';
        }

        return (string) (int) $quantity;
    }

    /**
     * Resolve an absolute path for a stored report relative path.
     */
    public function resolveReportPath(?string $relativePath): ?string
    {
        $relativePath = str_replace('\\', '/', trim((string) $relativePath));

        if ($relativePath === '' || str_contains($relativePath, '..')) {
            return null;
        }

        if (! str_starts_with($relativePath, 'uploads/shopify-match/')) {
            return null;
        }

        $absolute = rtrim(WRITEPATH, '/\\') . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativePath);

        if (! is_file($absolute)) {
            return null;
        }

        return $absolute;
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
}
