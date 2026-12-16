<?php

declare(strict_types=1);

namespace App\Services;

use App\Libraries\Net32\Net32Stores;
use App\Models\InventoryModel;
use CodeIgniter\CLI\CLI;

class InventoryQuantitySyncService
{
    public const ALL_SHEETS = '*';

    private bool $showProgress = false;

    public function __construct(
        private readonly InventoryModel $inventory,
        private readonly InventoryQuantityCheckService $quantityCheck,
    ) {
    }

    /**
     * Pull Net32 quantities for every inventory row on a sheet tab.
     *
     * @return array{
     *     sheet_name: string,
     *     total: int,
     *     processed: int,
     *     updated: int,
     *     unchanged: int,
     *     missing: int,
     *     errors: list<string>,
     *     row_total?: int
     * }
     */
    public function syncSheetFromNet32(
        string $sheetName,
        ?float $delaySeconds = null,
        bool $verbose = true,
        ?int $jobId = null,
        ?int $logId = null,
        ?int $pipelineImportJobId = null,
        bool $withReport = false,
        ?array $preloadedCatalogDownload = null,
    ): array {
        $sheetName = trim($sheetName);
        $rows      = $this->inventory->findBySheetName($sheetName);

        return $this->syncRowsFromNet32(
            $rows,
            $sheetName,
            $delaySeconds,
            $verbose,
            $jobId,
            $logId,
            $pipelineImportJobId,
            $withReport,
            $preloadedCatalogDownload,
        );
    }

    /**
     * Pull Net32 quantities for every inventory row across all sheet tabs.
     *
     * @return array{
     *     sheet_name: string,
     *     total: int,
     *     processed: int,
     *     updated: int,
     *     unchanged: int,
     *     missing: int,
     *     errors: list<string>,
     *     row_total?: int
     * }
     */
    public function syncAllFromNet32(
        ?float $delaySeconds = null,
        bool $verbose = true,
        ?int $jobId = null,
        ?int $logId = null,
        ?int $pipelineImportJobId = null,
        bool $withReport = false,
        ?array $preloadedCatalogDownload = null,
    ): array {
        $rows = $this->inventory->findAllForQuantitySync();

        return $this->syncRowsFromNet32(
            $rows,
            self::ALL_SHEETS,
            $delaySeconds,
            $verbose,
            $jobId,
            $logId,
            $pipelineImportJobId,
            $withReport,
            $preloadedCatalogDownload,
        );
    }

    /**
     * @param list<array<string, mixed>> $rows
     *
     * @return array{
     *     sheet_name: string,
     *     total: int,
     *     processed: int,
     *     updated: int,
     *     unchanged: int,
     *     missing: int,
     *     errors: list<string>,
     *     row_total: int
     * }
     */
    /**
     * @param array<string, mixed>|null $preloadedCatalogDownload from downloadConfiguredStoreCatalogs()
     */
    private function syncRowsFromNet32(
        array $rows,
        string $scope,
        ?float $delaySeconds = null,
        bool $verbose = true,
        ?int $jobId = null,
        ?int $logId = null,
        ?int $pipelineImportJobId = null,
        bool $withReport = false,
        ?array $preloadedCatalogDownload = null,
    ): array {
        $this->showProgress = $verbose && is_cli();
        $scopeLabel         = $this->formatScopeLabel($scope);
        $groups             = $this->groupRowsBySku($rows);
        $total              = count($groups);
        $rowTotal           = count($rows);
        $processed          = 0;
        $updated            = 0;
        $unchanged          = 0;
        $missing            = 0;
        $errors             = [];
        $reportRows         = [];
        $stores             = config('Net32')->configuredStoreIds();
        $applyStartedAt     = null;

        // Bulk jobs use catalog page delay from Net32 config (or explicit override).
        $catalogDelay = max(0.0, $delaySeconds ?? (float) config('Net32')->requestDelaySeconds);
        $storeLabel   = implode(', ', array_map(
            static fn (string $store): string => Net32Stores::label($store),
            $stores,
        ));

        // Single sheet (panel / one-tab reconcile): per-SKU lookups — faster than a full
        // catalog download for small scopes. All sheets / morning-night cron: catalog pages.
        if ($scope !== self::ALL_SHEETS && $preloadedCatalogDownload === null) {
            if ($this->showProgress) {
                CLI::write(sprintf(
                    '%s: per-SKU Net32 sync for %d unique SKU(s) / %d row(s) against %s...',
                    $scopeLabel,
                    $total,
                    $rowTotal,
                    $storeLabel !== '' ? $storeLabel : 'Net32',
                ), 'cyan');
            }

            return $this->syncRowsPerSkuFromNet32(
                $groups,
                $scope,
                $scopeLabel,
                $total,
                $rowTotal,
                $catalogDelay,
                $jobId,
                $logId,
                $pipelineImportJobId,
                $withReport,
                [],
                null,
                [],
            );
        }

        if ($this->showProgress) {
            CLI::write(sprintf(
                '%s: bulk Net32 catalog sync for %d unique SKU(s) / %d row(s) against %s...',
                $scopeLabel,
                $total,
                $rowTotal,
                $storeLabel !== '' ? $storeLabel : 'Net32',
            ), 'cyan');
        }

        if ($preloadedCatalogDownload !== null) {
            $catalogDownload = $preloadedCatalogDownload;
            $this->progressLine(
                sprintf(
                    'Reusing preloaded %s catalogs for %d unique SKU(s)...',
                    $storeLabel !== '' ? $storeLabel : 'Net32',
                    $total,
                ),
                'cyan',
            );
        } else {
            $this->reportProgress(
                $jobId,
                $logId,
                $pipelineImportJobId,
                0,
                max(1, $total),
                $scope,
                sprintf(
                    'Downloading %s catalogs for %d unique SKU(s) / %d row(s) (%s)...',
                    $storeLabel !== '' ? $storeLabel : 'Net32',
                    $total,
                    $rowTotal,
                    $scopeLabel,
                ),
            );

            $catalogDownload = $this->quantityCheck->downloadConfiguredStoreCatalogs(
                function (string $message, array $stats = []) use (
                    $jobId,
                    $logId,
                    $pipelineImportJobId,
                    $total,
                    $scope,
                    $rowTotal,
                ): void {
                    $downloadPercent = $this->estimateCatalogDownloadPercent($stats);
                    $this->progressLine($message, 'yellow');
                    $this->reportProgress(
                        $jobId,
                        $logId,
                        $pipelineImportJobId,
                        0,
                        max(1, $total),
                        $scope,
                        $message,
                        [
                            'processed'         => 0,
                            'updated'           => 0,
                            'unchanged'         => 0,
                            'missing'           => 0,
                            'row_total'         => $rowTotal,
                            'phase'             => 'download',
                            'download_percent'  => $downloadPercent,
                            'catalog'           => $stats,
                        ],
                    );
                },
                fn (): bool => $this->isSyncCancelled($jobId, $pipelineImportJobId),
                $catalogDelay,
            );
        }

        if (! empty($catalogDownload['cancelled'])) {
            return $this->cancelledResult($scope, $total, 0, 0, 0, 0, $catalogDownload['errors'] ?? []);
        }

        $catalogs   = is_array($catalogDownload['catalogs'] ?? null) ? $catalogDownload['catalogs'] : [];
        $downloaded = is_array($catalogDownload['downloaded'] ?? null) ? $catalogDownload['downloaded'] : [];
        $storeStats = is_array($catalogDownload['store_stats'] ?? null) ? $catalogDownload['store_stats'] : [];
        $errors     = array_values(array_filter(array_map(
            static fn ($error): string => is_string($error) ? trim($error) : '',
            $catalogDownload['errors'] ?? [],
        )));
        $catalogsComplete = ! empty($catalogDownload['catalogs_complete']);
        $downloadSeconds  = $catalogDownload['download_seconds'] ?? null;

        // Truncated catalogs must not drive "missing". Prefer hybrid: apply whatever the
        // partial maps safely cover, and only live-lookup the remaining SKUs.
        if (! $catalogsComplete) {
            $reason = $errors !== []
                ? 'Catalog download incomplete (' . implode(' ', array_slice($errors, 0, 2)) . ').'
                : 'Net32 offers catalog incomplete (empty page or truncated pagination).';

            $this->progressLine(
                $reason . ' Using partial catalogs where safe, live lookups for the rest…',
                'yellow',
            );

            return $this->syncRowsPerSkuFromNet32(
                $groups,
                $scope,
                $scopeLabel,
                $total,
                $rowTotal,
                $catalogDelay,
                $jobId,
                $logId,
                $pipelineImportJobId,
                $withReport,
                $storeStats,
                $downloadSeconds,
                $errors,
                $catalogs,
                $downloaded,
            );
        }

        $checkedAt      = date('Y-m-d H:i:s');
        $applyStartedAt = microtime(true);
        $pendingUpdates = [];
        $batchSize      = 100;

        $this->progressLine(sprintf(
            'Applying catalog quantities to %d unique SKU(s) (batched DB updates)...',
            $total,
        ), 'cyan');

        $this->reportProgress(
            $jobId,
            $logId,
            $pipelineImportJobId,
            0,
            max(1, $total),
            $scope,
            sprintf('Applying catalog quantities to %d unique SKU(s)...', $total),
            [
                'processed'        => 0,
                'updated'          => 0,
                'unchanged'        => 0,
                'missing'          => 0,
                'row_total'        => $rowTotal,
                'phase'            => 'apply',
                'download_percent' => 85,
            ],
        );

        $flushPendingUpdates = function () use (&$pendingUpdates, &$errors): bool {
            if ($pendingUpdates === []) {
                return true;
            }

            $ok = $this->quantityCheck->applyCatalogUpdatesBatch($pendingUpdates, 100);
            $pendingUpdates = [];

            if (! $ok) {
                $errors[] = 'Could not save Net32 quantity batch update.';
            }

            return $ok;
        };

        foreach ($groups as $group) {
            if ($this->isSyncCancelled($jobId, $pipelineImportJobId)) {
                $flushPendingUpdates();

                return $this->cancelledResult(
                    $scope,
                    $total,
                    $processed,
                    $updated,
                    $unchanged,
                    $missing,
                    $errors,
                );
            }

            $sku       = (string) $group['sku'];
            $groupRows = $group['rows'];
            $processed++;

            $skuLabel = count($groupRows) > 1
                ? sprintf('%s (%d rows)', $sku, count($groupRows))
                : $sku;

            $groupUpdated   = 0;
            $groupUnchanged = 0;
            $groupMissing   = 0;
            $groupErrors    = 0;
            $sampleResult   = null;

            foreach ($groupRows as $row) {
                $prepared     = $this->quantityCheck->buildCatalogRowUpdate($row, $catalogs, $downloaded, $checkedAt);
                $sampleResult ??= $prepared;
                $rowStatus    = 'unchanged';

                if (! ($prepared['ok'] ?? false) || ! isset($prepared['update'])) {
                    $groupErrors++;
                    $rowStatus = 'error';

                    if ($groupErrors === 1) {
                        $errors[] = sprintf('SKU %s: could not prepare Net32 quantities.', $sku);
                    }
                } else {
                    $pendingUpdates[] = $prepared['update'];

                    if (! empty($prepared['missing'])) {
                        $groupMissing++;
                        $missing++;
                        $rowStatus = 'missing';
                    } elseif (! empty($prepared['updated'])) {
                        $groupUpdated++;
                        $updated++;
                        $rowStatus = 'updated';
                    } else {
                        $groupUnchanged++;
                        $unchanged++;
                    }
                }

                if (count($pendingUpdates) >= $batchSize && ! $flushPendingUpdates()) {
                    $groupErrors++;
                    $rowStatus = 'error';
                }

                if ($withReport) {
                    $skuKey = strtolower(trim($sku));
                    $reportRows[] = [
                        $rowStatus,
                        $sku,
                        (string) ($row['sheet_name'] ?? $scope),
                        (string) ($row['rack'] ?? ''),
                        (string) ($row['bin'] ?? ''),
                        $this->catalogQtyForReport($catalogs, $downloaded, 'lv', $skuKey),
                        $this->catalogQtyForReport($catalogs, $downloaded, 'brook', $skuKey),
                        $this->catalogQtyForReport($catalogs, $downloaded, 'coral', $skuKey),
                        (string) ((int) ($prepared['previous_quantity'] ?? $row['quantity'] ?? 0)),
                        array_key_exists('quantity', $prepared) ? (string) ((int) $prepared['quantity']) : '',
                        $rowStatus === 'missing'
                            ? 'Not found in downloaded Net32 catalogs.'
                            : ($rowStatus === 'error' ? 'Could not save Net32 quantities.' : ''),
                    ];
                }
            }

            $this->emitSkuProgress(
                $processed,
                $total,
                $skuLabel,
                $groupUpdated,
                $groupUnchanged,
                $groupMissing,
                $groupErrors,
                $sampleResult,
                $updated,
                $unchanged,
                $missing,
            );

            // Catalog apply is fast — throttle DB progress writes on large runs.
            if ($this->shouldReportSkuProgress($processed, $total)) {
                $this->reportProgress(
                    $jobId,
                    $logId,
                    $pipelineImportJobId,
                    $processed,
                    $total,
                    $scope,
                    sprintf(
                        'Applied Net32 catalogs to %d of %d unique SKUs (%s) — updated %d, unchanged %d, not in Net32 %d.',
                        $processed,
                        $total,
                        $scopeLabel,
                        $updated,
                        $unchanged,
                        $missing,
                    ),
                    $this->withApplyProgressPercent([
                        'processed' => $processed,
                        'updated'   => $updated,
                        'unchanged' => $unchanged,
                        'missing'   => $missing,
                        'errors'    => $errors,
                        'row_total' => $rowTotal,
                    ], $processed, $total),
                );
            }
        }

        $flushPendingUpdates();

        $applySeconds = round(microtime(true) - $applyStartedAt, 2);
        $report       = $this->writeQtySyncReport(
            $withReport,
            $reportRows,
            $jobId,
            $pipelineImportJobId,
        );

        return [
            'sheet_name'       => $scope,
            'total'            => $total,
            'processed'        => $processed,
            'updated'          => $updated,
            'unchanged'        => $unchanged,
            'missing'          => $missing,
            'errors'           => $errors,
            'row_total'        => $rowTotal,
            'with_report'      => $withReport,
            'report_file'      => $report['report_file'],
            'report_filename'  => $report['report_filename'],
            'bulk'             => true,
            'sync_mode'        => 'catalog_batch',
            'store_stats'      => $storeStats,
            'download_seconds' => $downloadSeconds,
            'apply_seconds'    => $applySeconds,
        ];
    }

    /**
     * Per-SKU Net32 lookups (stores in parallel per SKU, delay between SKUs).
     * Used for single-sheet sync, or as hybrid fallback when bulk catalogs are incomplete.
     *
     * @param list<array{sku: string, rows: list<array<string, mixed>>}> $groups
     * @param list<string> $seedErrors
     * @param array<string, mixed> $storeStats
     * @param array<string, array<string, int>> $catalogs
     * @param array<string, bool> $downloaded
     *
     * @return array<string, mixed>
     */
    private function syncRowsPerSkuFromNet32(
        array $groups,
        string $scope,
        string $scopeLabel,
        int $total,
        int $rowTotal,
        float $delaySeconds,
        ?int $jobId,
        ?int $logId,
        ?int $pipelineImportJobId,
        bool $withReport,
        array $storeStats,
        mixed $downloadSeconds,
        array $seedErrors = [],
        array $catalogs = [],
        array $downloaded = [],
    ): array {
        $processed  = 0;
        $updated    = 0;
        $unchanged  = 0;
        $missing    = 0;
        $errors     = $seedErrors;
        $reportRows = [];
        $startedAt  = microtime(true);
        $hybrid     = $catalogs !== [] && $downloaded !== [];
        $fromCatalog = 0;
        $fromLive    = 0;
        $checkedAt   = date('Y-m-d H:i:s');

        $this->progressLine(sprintf(
            '%s Net32 sync for %d unique SKU(s) (%.1fs delay between live lookups)...',
            $hybrid ? 'Hybrid catalog/per-SKU' : 'Per-SKU',
            $total,
            $delaySeconds,
        ), 'cyan');

        $this->reportProgress(
            $jobId,
            $logId,
            $pipelineImportJobId,
            0,
            max(1, $total),
            $scope,
            sprintf(
                '%s Net32 sync for %d unique SKU(s) / %d row(s) (%s)...',
                $hybrid ? 'Hybrid' : 'Per-SKU',
                $total,
                $rowTotal,
                $scopeLabel,
            ),
        );

        foreach ($groups as $group) {
            if ($this->isSyncCancelled($jobId, $pipelineImportJobId)) {
                return $this->cancelledResult(
                    $scope,
                    $total,
                    $processed,
                    $updated,
                    $unchanged,
                    $missing,
                    $errors,
                );
            }

            $sku       = (string) $group['sku'];
            $groupRows = $group['rows'];
            $processed++;

            $skuLabel = count($groupRows) > 1
                ? sprintf('%s (%d rows)', $sku, count($groupRows))
                : $sku;

            $useCatalog = $hybrid && $this->quantityCheck->catalogCoversSku(
                $sku,
                $catalogs,
                $downloaded,
                $storeStats,
            );

            // Report before any live API call so the panel leaves 0% while waiting on 429 retries.
            $this->reportProgress(
                $jobId,
                $logId,
                $pipelineImportJobId,
                $processed,
                $total,
                $scope,
                sprintf(
                    '%s Net32 SKU %d of %d (%s): %s…',
                    $useCatalog ? 'Applying catalog for' : 'Checking',
                    $processed,
                    $total,
                    $scopeLabel,
                    $skuLabel,
                ),
                [
                    'processed' => $processed,
                    'updated'   => $updated,
                    'unchanged' => $unchanged,
                    'missing'   => $missing,
                    'errors'    => $errors,
                    'row_total' => $rowTotal,
                    'sync_mode' => $hybrid ? 'hybrid' : 'per_sku',
                ],
            );

            $lookup         = null;
            $groupUpdated   = 0;
            $groupUnchanged = 0;
            $groupMissing   = 0;
            $groupErrors    = 0;
            $sampleResult   = null;

            if ($useCatalog) {
                $fromCatalog++;
            } else {
                $fromLive++;
                $lookup = $this->quantityCheck->lookupSkuAcrossStores($sku);
            }

            foreach ($groupRows as $row) {
                $result = $useCatalog
                    ? $this->quantityCheck->applyCatalogToRow($row, $catalogs, $downloaded, $checkedAt)
                    : $this->quantityCheck->applyLookupToRowForSync($row, $lookup ?? []);
                $sampleResult ??= $result;
                $rowStatus    = 'unchanged';

                if (! ($result['ok'] ?? false)) {
                    $groupErrors++;
                    $rowStatus = 'error';

                    if ($groupErrors === 1) {
                        $errors[] = sprintf(
                            'SKU %s: %s',
                            $sku,
                            (string) ($result['message'] ?? 'could not save Net32 quantities.'),
                        );
                    }
                } elseif (! empty($result['missing'])) {
                    $groupMissing++;
                    $missing++;
                    $rowStatus = 'missing';
                } elseif (! empty($result['updated'])) {
                    $groupUpdated++;
                    $updated++;
                    $rowStatus = 'updated';
                } else {
                    $groupUnchanged++;
                    $unchanged++;
                }

                if ($withReport) {
                    $stores = is_array($lookup['stores'] ?? null) ? $lookup['stores'] : [];
                    $reportRows[] = [
                        $rowStatus,
                        $sku,
                        (string) ($row['sheet_name'] ?? $scope),
                        (string) ($row['rack'] ?? ''),
                        (string) ($row['bin'] ?? ''),
                        $useCatalog
                            ? $this->catalogQtyForReport($catalogs, $downloaded, 'lv', strtolower(trim($sku)))
                            : $this->liveQtyForReport($stores, 'lv'),
                        $useCatalog
                            ? $this->catalogQtyForReport($catalogs, $downloaded, 'brook', strtolower(trim($sku)))
                            : $this->liveQtyForReport($stores, 'brook'),
                        $useCatalog
                            ? $this->catalogQtyForReport($catalogs, $downloaded, 'coral', strtolower(trim($sku)))
                            : $this->liveQtyForReport($stores, 'coral'),
                        (string) ((int) ($result['previous_quantity'] ?? $row['quantity'] ?? 0)),
                        array_key_exists('quantity', $result) ? (string) ((int) $result['quantity']) : '',
                        $rowStatus === 'missing'
                            ? 'Not found in Net32.'
                            : ($rowStatus === 'error'
                                ? (string) ($result['message'] ?? 'Could not save Net32 quantities.')
                                : ($useCatalog ? 'Applied from partial catalog.' : '')),
                    ];
                }
            }

            $this->emitSkuProgress(
                $processed,
                $total,
                $skuLabel,
                $groupUpdated,
                $groupUnchanged,
                $groupMissing,
                $groupErrors,
                $sampleResult,
                $updated,
                $unchanged,
                $missing,
            );

            $this->reportProgress(
                $jobId,
                $logId,
                $pipelineImportJobId,
                $processed,
                $total,
                $scope,
                sprintf(
                    'Checked %d of %d unique SKUs in Net32 (%s) — updated %d, unchanged %d, not in Net32 %d%s.',
                    $processed,
                    $total,
                    $scopeLabel,
                    $updated,
                    $unchanged,
                    $missing,
                    $hybrid ? sprintf(' (catalog %d / live %d)', $fromCatalog, $fromLive) : '',
                ),
                [
                    'processed' => $processed,
                    'updated'   => $updated,
                    'unchanged' => $unchanged,
                    'missing'   => $missing,
                    'errors'    => $errors,
                    'row_total' => $rowTotal,
                    'sync_mode' => $hybrid ? 'hybrid' : 'per_sku',
                ],
            );

            // Only pace when we actually hit the live API for this SKU.
            if (! $useCatalog && $delaySeconds > 0 && $processed < $total) {
                usleep((int) round($delaySeconds * 1_000_000));
            }
        }

        $applySeconds = round(microtime(true) - $startedAt, 2);
        $report       = $this->writeQtySyncReport(
            $withReport,
            $reportRows,
            $jobId,
            $pipelineImportJobId,
        );

        return [
            'sheet_name'       => $scope,
            'total'            => $total,
            'processed'        => $processed,
            'updated'          => $updated,
            'unchanged'        => $unchanged,
            'missing'          => $missing,
            'errors'           => $errors,
            'row_total'        => $rowTotal,
            'with_report'      => $withReport,
            'report_file'      => $report['report_file'],
            'report_filename'  => $report['report_filename'],
            'bulk'             => true,
            'sync_mode'        => $hybrid ? 'hybrid' : 'per_sku',
            'catalog_hits'     => $fromCatalog,
            'live_lookups'     => $fromLive,
            'store_stats'      => $storeStats,
            'download_seconds' => $downloadSeconds,
            'apply_seconds'    => $applySeconds,
        ];
    }

    /**
     * @param array<string, array{ok?: bool, found?: bool, quantity?: int|null}> $stores
     */
    private function liveQtyForReport(array $stores, string $store): string
    {
        $result = $stores[$store] ?? null;

        if (! is_array($result) || empty($result['ok']) || empty($result['found'])) {
            return '';
        }

        return (string) ((int) ($result['quantity'] ?? 0));
    }

    /**
     * @param array{previous_quantity?: int, quantity?: int}|null $sampleResult
     */
    private function emitSkuProgress(
        int $processed,
        int $total,
        string $skuLabel,
        int $groupUpdated,
        int $groupUnchanged,
        int $groupMissing,
        int $groupErrors,
        ?array $sampleResult,
        int $updated,
        int $unchanged,
        int $missing,
    ): void {
        if ($groupMissing > 0 && $groupUpdated === 0 && $groupUnchanged === 0 && $groupErrors === 0) {
            $this->progressLine(sprintf(
                '[%d/%d] %s — not found in Net32',
                $processed,
                $total,
                $skuLabel,
            ), 'yellow');

            return;
        }

        if ($groupErrors > 0 && $groupUpdated === 0 && $groupUnchanged === 0 && $groupMissing === 0) {
            $this->progressLine(sprintf(
                '[%d/%d] %s — error saving quantities',
                $processed,
                $total,
                $skuLabel,
            ), 'red');

            return;
        }

        if ($groupUpdated > 0) {
            $this->progressLine(sprintf(
                '[%d/%d] %s — updated %d row(s)%s',
                $processed,
                $total,
                $skuLabel,
                $groupUpdated,
                $sampleResult !== null
                    ? sprintf(
                        ' (%s → %s)',
                        number_format((int) ($sampleResult['previous_quantity'] ?? 0)),
                        number_format((int) ($sampleResult['quantity'] ?? 0)),
                    )
                    : '',
            ), 'green');

            return;
        }

        if ($this->showProgress && ($processed % 100 === 0 || $processed === $total)) {
            $this->progressLine(sprintf(
                '[%d/%d] applied… (updated %d, unchanged %d, missing %d)',
                $processed,
                $total,
                $updated,
                $unchanged,
                $missing,
            ), 'light_gray');
        }
    }

    /**
     * @param list<list<string>> $reportRows
     *
     * @return array{report_file: string|null, report_filename: string|null}
     */
    private function writeQtySyncReport(
        bool $withReport,
        array $reportRows,
        ?int $jobId,
        ?int $pipelineImportJobId,
    ): array {
        if (! $withReport) {
            return ['report_file' => null, 'report_filename' => null];
        }

        return (new \App\Libraries\InventoryCsvReportWriter())->write(
            'net32-qty-sync',
            'net32-qty-sync',
            'job-' . ($jobId ?? $pipelineImportJobId ?? 'manual') . '-' . date('Ymd-His'),
            [
                'status',
                'sku',
                'sheet_name',
                'rack',
                'bin',
                'qty_lv',
                'qty_brook',
                'qty_coral',
                'previous_qty',
                'new_qty',
                'notes',
            ],
            $reportRows,
        );
    }

    /**
     * @param array<string, array<string, int>> $catalogs
     * @param array<string, bool> $downloaded
     */
    private function catalogQtyForReport(
        array $catalogs,
        array $downloaded,
        string $store,
        string $skuKey,
    ): string {
        if (empty($downloaded[$store])) {
            return '';
        }

        if (! array_key_exists($skuKey, $catalogs[$store] ?? [])) {
            return '';
        }

        return (string) ((int) $catalogs[$store][$skuKey]);
    }

    /**
     * @param list<array<string, mixed>> $rows
     *
     * @return list<array{sku: string, rows: list<array<string, mixed>>}>
     */
    private function groupRowsBySku(array $rows): array
    {
        /** @var array<string, array{sku: string, rows: list<array<string, mixed>>}> $groups */
        $groups = [];

        foreach ($rows as $row) {
            $rowId = (int) ($row['id'] ?? 0);
            $sku   = trim((string) ($row['sku'] ?? ''));

            if ($rowId <= 0 || $sku === '') {
                continue;
            }

            $key = strtolower($sku);

            if (! isset($groups[$key])) {
                $groups[$key] = [
                    'sku'  => $sku,
                    'rows' => [],
                ];
            }

            $groups[$key]['rows'][] = $row;
        }

        return array_values($groups);
    }

    /**
     * @param list<string> $errors
     *
     * @return array{
     *     sheet_name: string,
     *     total: int,
     *     processed: int,
     *     updated: int,
     *     unchanged: int,
     *     missing: int,
     *     errors: list<string>,
     *     cancelled: true
     * }
     */
    private function cancelledResult(
        string $scope,
        int $total,
        int $processed,
        int $updated,
        int $unchanged,
        int $missing,
        array $errors,
    ): array {
        return [
            'sheet_name' => $scope,
            'total'      => $total,
            'processed'  => $processed,
            'updated'    => $updated,
            'unchanged'  => $unchanged,
            'missing'    => $missing,
            'errors'     => $errors,
            'cancelled'  => true,
        ];
    }

    /**
     * @param array<string, mixed> $counts
     */
    private function reportProgress(
        ?int $jobId,
        ?int $logId,
        ?int $pipelineImportJobId,
        int $processed,
        int $total,
        string $scope,
        string $message,
        array $counts = [],
    ): void {
        if ($pipelineImportJobId !== null) {
            $extra = $counts === []
                ? []
                : [
                    'net32_processed'  => $counts['processed'] ?? $processed,
                    'net32_updated'    => $counts['updated'] ?? 0,
                    'net32_unchanged'  => $counts['unchanged'] ?? 0,
                    'net32_missing'    => $counts['missing'] ?? 0,
                    'phase'            => $counts['phase'] ?? null,
                    'download_percent' => $counts['download_percent'] ?? null,
                    'catalog'          => $counts['catalog'] ?? null,
                ];

            // During catalog download, drive pipeline counters from download percent
            // so the reconcile UI bar moves before SKU apply starts.
            $pipelineProcessed = $processed;
            $pipelineTotal     = $total;

            if (($counts['phase'] ?? '') === 'download' && isset($counts['download_percent'])) {
                $pipelineProcessed = max(1, (int) $counts['download_percent']);
                $pipelineTotal     = 100;
            }

            service('inventoryImportJob')->updatePipelineProgress(
                $pipelineImportJobId,
                'net32',
                $pipelineProcessed,
                $pipelineTotal,
                $message,
                $extra,
            );

            return;
        }

        if ($jobId === null) {
            return;
        }

        service('inventoryQtySyncJob')->updateProgress(
            $jobId,
            $processed,
            $total,
            $scope,
            $message,
            $logId,
            $counts,
        );
    }

    private function isSyncCancelled(?int $jobId, ?int $pipelineImportJobId): bool
    {
        if ($pipelineImportJobId !== null && service('inventoryImportJob')->isCancelRequested($pipelineImportJobId)) {
            return true;
        }

        return $jobId !== null && service('inventoryQtySyncJob')->isCancelRequested($jobId);
    }

    private function formatScopeLabel(string $scope): string
    {
        return $scope === self::ALL_SHEETS ? 'All sheets' : 'Sheet "' . $scope . '"';
    }

    /**
     * Map multi-store catalog download into 1–85% so the UI bar moves during paging.
     * Apply phase uses the remaining 15%.
     *
     * @param array<string, mixed> $stats
     */
    /**
     * @param array<string, mixed> $stats
     */
    public function estimateCatalogDownloadPercent(array $stats): int
    {
        $storeCount = max(1, (int) ($stats['store_count'] ?? 1));
        $storeIndex = max(0, min($storeCount - 1, (int) ($stats['store_index'] ?? 0)));
        $phase      = (string) ($stats['phase'] ?? '');
        $mapped     = max(0, (int) ($stats['mapped'] ?? ($stats['offers'] ?? 0)));
        $totalResults = max(0, (int) ($stats['total_results'] ?? 0));
        $page       = max(0, (int) ($stats['page'] ?? 0));
        $totalPages = max(0, (int) ($stats['total_pages'] ?? 0));

        $fraction = 0.0;

        if ($phase === 'download_done') {
            $fraction = 1.0;
        } elseif ($phase === 'download_start') {
            $fraction = 0.0;
        } elseif ($totalResults > 0) {
            $fraction = min(1.0, $mapped / $totalResults);
        } elseif ($totalPages > 0 && $page > 0) {
            $fraction = min(0.99, $page / $totalPages);
        } elseif ($page > 0) {
            $fraction = min(0.99, $page / 165);
        }

        $overall = (($storeIndex + $fraction) / $storeCount) * 85.0;

        return max(1, min(85, (int) floor($overall)));
    }

    /**
     * @param array<string, mixed> $counts
     *
     * @return array<string, mixed>
     */
    private function withApplyProgressPercent(array $counts, int $processed, int $total): array
    {
        $skuFraction = $total > 0 ? min(1.0, $processed / $total) : 0.0;
        $counts['phase'] = 'apply';
        $counts['download_percent'] = max(85, min(99, (int) floor(85 + ($skuFraction * 15))));

        return $counts;
    }

    /**
     * How often to push progress during fast catalog apply (per-SKU reports every SKU).
     */
    private function shouldReportSkuProgress(int $processed, int $total): bool
    {
        if ($processed === $total || $processed <= 1) {
            return true;
        }

        if ($total <= 50) {
            return true;
        }

        return $processed % 10 === 0;
    }

    private function progressLine(string $message, string $color = 'white'): void
    {
        if (! $this->showProgress) {
            return;
        }

        CLI::write($message, $color);
    }
}
