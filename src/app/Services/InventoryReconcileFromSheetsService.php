<?php

declare(strict_types=1);

namespace App\Services;

use App\Libraries\GoogleSheets\Exceptions\GoogleSheetsException;
use App\Libraries\GoogleSheets\GoogleSheetsClient;
use App\Libraries\Net32\Exceptions\Net32ApiException;
use App\Libraries\Net32\Resources\ProductsResource;
use App\Models\InventoryModel;
use CodeIgniter\CLI\CLI;

class InventoryReconcileFromSheetsService
{
    public const ALL_SHEETS = '*';

    private const JOB_POLL_SKU_INTERVAL = 25;

    private const JOB_POLL_SECONDS = 1.0;

    private bool $showProgress = false;

    private int $lastJobPollScanned = 0;

    private float $lastJobPollAt = 0.0;

    private bool $withReport = false;

    /** @var list<list<string>> */
    private array $reportRows = [];

    /** @var array<string, int>|null lowercase vpCode => LV inventory */
    private ?array $lvOfferQtyBySku = null;

    private bool $lvOfferCatalogComplete = false;

    private bool $lvOfferCatalogAttempted = false;

    public function __construct(
        private readonly GoogleSheetsClient $sheets,
        private readonly InventoryModel $inventory,
        private readonly ProductsResource $products,
        private readonly InventorySheetParser $parser,
    ) {
    }

    /**
     * @return array{
     *     sheet_name: string|null,
     *     sheets: int,
     *     scanned: int,
     *     added: int,
     *     updated: int,
     *     removed: int,
     *     unchanged: int,
     *     ignored: int,
     *     errors: list<string>,
     *     discovered_sheets?: list<string>,
     *     sheet_names?: list<string>
     * }
     */
    public function reconcileFromGoogleSheets(
        ?string $onlySheet = null,
        ?float $delaySeconds = null,
        bool $dryRun = false,
        bool $verbose = true,
        bool $logActivity = true,
        ?int $jobId = null,
        bool $withReport = false,
    ): array {
        $delaySeconds ??= (float) config('Net32')->requestDelaySeconds;
        $this->showProgress = $verbose && is_cli();
        $this->withReport   = $withReport;
        $this->reportRows   = [];
        $syncedAt           = date('Y-m-d H:i:s');
        $this->lastJobPollScanned = 0;
        $this->lastJobPollAt      = 0.0;
        $this->lvOfferQtyBySku        = null;
        $this->lvOfferCatalogComplete = false;
        $this->lvOfferCatalogAttempted = false;

        $added      = 0;
        $updated    = 0;
        $removed    = 0;
        $unchanged  = 0;
        $ignored    = 0;
        $errors     = [];
        $sheetCount = 0;
        $scanned    = 0;
        $discoveredSheets = [];

        try {
            $discoveredSheets = $this->sheets->refreshSheetNamesFromGoogle();
            $sheetNames       = $this->resolveSheetNames($onlySheet);
        } catch (GoogleSheetsException $exception) {
            return $this->finish([
                'sheet_name' => $onlySheet,
                'sheets'     => 0,
                'scanned'    => 0,
                'added'      => 0,
                'updated'    => 0,
                'removed'    => 0,
                'unchanged'  => 0,
                'ignored'    => 0,
                'errors'     => [$exception->getMessage()],
            ], $dryRun, $logActivity);
        }

        if ($sheetNames === []) {
            return $this->finish([
                'sheet_name' => $onlySheet,
                'sheets'     => 0,
                'scanned'    => 0,
                'added'      => 0,
                'updated'    => 0,
                'removed'    => 0,
                'unchanged'  => 0,
                'ignored'    => 0,
                'errors'     => ['No worksheet tabs configured. Set googleSheets.sheetNames or googleSheets.apiKey in .env.'],
            ], $dryRun, $logActivity);
        }

        if ($this->showProgress) {
            $this->progressLine('Reading Google Sheets and building reconcile plan...', 'cyan');
        }

        /** @var array<string, array<string, array<string, mixed>>> $entriesBySheet location key => entry, keyed by sheet */
        $entriesBySheet = [];
        $globalSkuOwner = [];

        foreach ($sheetNames as $sheetName) {
            $sheetName = (string) $sheetName;

            try {
                $entries = $this->loadEntriesForSheet($sheetName);
                $this->sheets->rememberSheetName($sheetName);
                $sheetCount++;

                $sheetMap = [];

                foreach ($entries as $entry) {
                    $skuKey   = strtoupper($entry['sku']);
                    $entryKey = $this->locationKey(
                        (string) $entry['sheet_name'],
                        (string) $entry['rack'],
                        (string) $entry['bin'],
                        (string) $entry['sku'],
                    );

                    if (isset($sheetMap[$entryKey])) {
                        $errors[] = sprintf(
                            'Sheet "%s": SKU %s appears more than once in rack %s / bin %s (rows %d and %d).',
                            $sheetName,
                            $entry['sku'],
                            $entry['rack'],
                            $entry['bin'],
                            (int) $sheetMap[$entryKey]['sheet_row'],
                            (int) $entry['sheet_row'],
                        );

                        continue;
                    }

                    if (isset($globalSkuOwner[$skuKey]) && $globalSkuOwner[$skuKey] !== $sheetName) {
                        $errors[] = sprintf(
                            'SKU %s appears on sheet "%s" and "%s". Reconcile one sheet at a time or fix the sheet.',
                            $entry['sku'],
                            $globalSkuOwner[$skuKey],
                            $sheetName,
                        );

                        continue;
                    }

                    $sheetMap[$entryKey]       = $entry;
                    $globalSkuOwner[$skuKey]   = $sheetName;
                }

                $entriesBySheet[(string) $sheetName] = $sheetMap;
            } catch (GoogleSheetsException $exception) {
                $errors[] = sprintf('Sheet "%s": %s', $sheetName, $exception->getMessage());
            }
        }

        $grandTotal = array_sum(array_map('count', $entriesBySheet));

        if ($this->showProgress) {
            $this->progressLine(sprintf(
                'Found %d unique SKU(s) across %d sheet tab(s).',
                $grandTotal,
                count($entriesBySheet),
            ), 'cyan');
        }

        if ($jobId !== null) {
            service('inventoryImportJob')->updateProgress(
                $jobId,
                0,
                max($grandTotal, 1),
                null,
                sprintf('Reconciling %d SKU(s) across %d sheet tab(s)...', $grandTotal, count($entriesBySheet)),
                [
                    'added'     => 0,
                    'updated'   => 0,
                    'removed'   => 0,
                    'unchanged' => 0,
                    'ignored'   => 0,
                ],
            );
        }

        $inventoryByLocation = $this->indexInventoryByLocation();

        foreach ($entriesBySheet as $sheetName => $sheetEntries) {
            $sheetName = (string) $sheetName;

            foreach ($sheetEntries as $entry) {
                $cancelled = $this->pollReconcileJob(
                    $jobId,
                    $onlySheet,
                    $sheetCount,
                    $scanned,
                    $grandTotal,
                    $entry,
                    $added,
                    $updated,
                    $removed,
                    $unchanged,
                    $ignored,
                    $errors,
                    $discoveredSheets ?? [],
                    false,
                );

                if ($cancelled !== null) {
                    return $this->finish($cancelled, $dryRun, $logActivity);
                }

                $scanned++;
                $sku      = $entry['sku'];
                $entryKey = $this->locationKey(
                    (string) $entry['sheet_name'],
                    (string) $entry['rack'],
                    (string) $entry['bin'],
                    $sku,
                );
                $prefix   = $this->formatProgressPrefix($scanned, $grandTotal, $entry);
                $existing = $inventoryByLocation[$entryKey] ?? null;
                $forcePoll = false;

                if ($existing === null) {
                    $cancelled = $this->pollReconcileJob(
                        $jobId,
                        $onlySheet,
                        $sheetCount,
                        $scanned,
                        $grandTotal,
                        $entry,
                        $added,
                        $updated,
                        $removed,
                        $unchanged,
                        $ignored,
                        $errors,
                        $discoveredSheets ?? [],
                        true,
                    );

                    if ($cancelled !== null) {
                        return $this->finish($cancelled, $dryRun, $logActivity);
                    }

                    $template    = $this->findInventoryRowBySku($inventoryByLocation, $sku);
                    $addedResult = $template !== null
                        ? $this->addEntryFromExistingInventory($entry, $template, $syncedAt, $dryRun, $prefix, $errors)
                        : $this->addEntryFromSheet($entry, $syncedAt, $delaySeconds, $dryRun, $prefix, $errors);

                    if ($addedResult === 'added') {
                        $added++;
                        $this->appendReconcileReportRow('added', $entry, $sku);
                        $saved = $this->inventory->findByPosition(
                            (string) $entry['sheet_name'],
                            (string) $entry['rack'],
                            (string) $entry['bin'],
                            $sku,
                        );
                        $inventoryByLocation[$entryKey] = $saved ?? array_merge($entry, [
                            'sku'        => $sku,
                            'sheet_name' => $entry['sheet_name'],
                            'rack'       => $entry['rack'],
                            'bin'        => $entry['bin'],
                        ]);
                    } elseif ($addedResult === 'ignored') {
                        $ignored++;
                        $this->appendReconcileReportRow('skipped_not_in_net32', $entry, $sku, 'New on sheet; not sellable / not in Net32');
                    }

                    $forcePoll = true;
                } else {
                    // Match key is case-insensitive; sync sheet casing quietly so it
                    // does not keep counting as an "update" every reconcile.
                    $sheetSku = trim((string) $entry['sku']);
                    $dbSku    = trim((string) ($existing['sku'] ?? ''));
                    $skuCasingDiffers = $sheetSku !== ''
                        && strcasecmp($dbSku, $sheetSku) === 0
                        && $dbSku !== $sheetSku;

                    if ($skuCasingDiffers && ! $dryRun) {
                        $this->inventory->update((int) $existing['id'], ['sku' => $sheetSku]);
                        $existing['sku'] = $sheetSku;
                        $inventoryByLocation[$entryKey] = $existing;
                    }

                    $changes = $this->detectLocationChanges($existing, $entry);

                    if ($changes === []) {
                        $unchanged++;
                        $this->appendReconcileReportRow('unchanged', $entry, $sku);
                    } elseif ($dryRun) {
                        $updated++;
                        $this->appendReconcileReportRow('would_update', $entry, $sku, implode(', ', $changes));
                        $forcePoll = true;
                        $this->progressLine($prefix . 'would update location.', 'yellow');
                    } else {
                        $record = array_merge($existing, [
                            'sheet_name'  => $entry['sheet_name'],
                            'rack'        => $entry['rack'],
                            'bin'         => $entry['bin'],
                            'sku'         => $sheetSku !== '' ? $sheetSku : $dbSku,
                            'is_main_sku' => ! empty($entry['is_main_sku']) ? 1 : 0,
                        ]);

                        if ($this->inventory->update((int) $existing['id'], [
                            'sheet_name'  => $record['sheet_name'],
                            'rack'        => $record['rack'],
                            'bin'         => $record['bin'],
                            'sku'         => $record['sku'],
                            'is_main_sku' => $record['is_main_sku'],
                        ])) {
                            $updated++;
                            $this->appendReconcileReportRow('updated', $entry, $sku, implode(', ', $changes));
                            $inventoryByLocation[$entryKey] = $record;
                            $forcePoll = true;
                            service('activityLog')->logInventoryEdit(
                                $existing,
                                $record,
                                (int) $existing['id'],
                                $changes,
                            );
                            $this->progressLine($prefix . 'updated location.', 'green');
                        } else {
                            $errors[] = sprintf('Could not update SKU %s.', $sku);
                            $this->appendReconcileReportRow('error', $entry, $sku, 'Could not update');
                            $forcePoll = true;
                            $this->progressLine($prefix . 'failed to update.', 'red');
                        }
                    }
                }

                $cancelled = $this->pollReconcileJob(
                    $jobId,
                    $onlySheet,
                    $sheetCount,
                    $scanned,
                    $grandTotal,
                    $entry,
                    $added,
                    $updated,
                    $removed,
                    $unchanged,
                    $ignored,
                    $errors,
                    $discoveredSheets ?? [],
                    $forcePoll || $scanned >= $grandTotal,
                );

                if ($cancelled !== null) {
                    return $this->finish($cancelled, $dryRun, $logActivity);
                }
            }
        }

        foreach ($entriesBySheet as $sheetName => $sheetEntries) {
            $sheetName = (string) $sheetName;
            $entryForPoll = ['sheet_name' => $sheetName];

            $cancelled = $this->pollReconcileJob(
                $jobId,
                $onlySheet,
                $sheetCount,
                $scanned,
                $grandTotal,
                $entryForPoll,
                $added,
                $updated,
                $removed,
                $unchanged,
                $ignored,
                $errors,
                $discoveredSheets ?? [],
                true,
            );

            if ($cancelled !== null) {
                return $this->finish($cancelled, $dryRun, $logActivity);
            }

            if ($jobId !== null) {
                service('inventoryImportJob')->updateProgress(
                    $jobId,
                    $scanned,
                    max($grandTotal, 1),
                    $sheetName,
                    sprintf('Removing SKUs not on sheet "%s"...', $sheetName),
                    [
                        'added'     => $added,
                        'updated'   => $updated,
                        'removed'   => $removed,
                        'unchanged' => $unchanged,
                        'ignored'   => $ignored,
                    ],
                );
            }

            $keptLocationKeys = [];

            foreach ($this->inventory->findBySheetName($sheetName) as $row) {
                $locationKey = $this->locationKey(
                    (string) ($row['sheet_name'] ?? ''),
                    (string) ($row['rack'] ?? ''),
                    (string) ($row['bin'] ?? ''),
                    (string) ($row['sku'] ?? ''),
                );
                $onSheet    = isset($sheetEntries[$locationKey]);
                $isExtraCopy = $onSheet && isset($keptLocationKeys[$locationKey]);

                if ($onSheet && ! $isExtraCopy) {
                    $keptLocationKeys[$locationKey] = true;

                    continue;
                }

                $sku    = (string) $row['sku'];
                $rowId  = (int) ($row['id'] ?? 0);
                $reason = $isExtraCopy ? 'duplicate in the same bin' : 'not on sheet at this bin';
                $prefix = sprintf(
                    'Sheet "%s" | Rack %s / Bin %s | SKU %s → ',
                    $sheetName,
                    $row['rack'] ?? '',
                    $row['bin'] ?? '',
                    $sku,
                );

                if ($dryRun) {
                    $removed++;
                    $this->appendReconcileReportRow('would_remove', $row, $sku, $reason);
                    unset($inventoryByLocation[$locationKey]);
                    $this->progressLine($prefix . 'would remove (' . $reason . ').', 'yellow');

                    continue;
                }

                if ($rowId > 0 && $this->inventory->delete($rowId)) {
                    $removed++;
                    $this->appendReconcileReportRow('removed', $row, $sku, $reason);
                    unset($inventoryByLocation[$locationKey]);
                    $this->progressLine($prefix . 'removed (' . $reason . ').', 'yellow');
                } elseif ($rowId <= 0) {
                    $removed++;
                    $this->appendReconcileReportRow('removed', $row, $sku, $reason);
                    unset($inventoryByLocation[$locationKey]);
                } else {
                    $errors[] = sprintf('Could not remove SKU %s (id %d).', $sku, $rowId);
                    $this->appendReconcileReportRow('error', $row, $sku, 'Could not remove');
                    $this->progressLine($prefix . 'failed to remove.', 'red');
                }
            }
        }

        $report = ['report_file' => null, 'report_filename' => null];

        if ($this->withReport) {
            $report = (new \App\Libraries\InventoryCsvReportWriter())->write(
                'sheets-reconcile',
                'sheets-reconcile',
                'job-' . ($jobId ?? 'manual') . '-' . date('Ymd-His'),
                ['status', 'sku', 'sheet_name', 'rack', 'bin', 'notes'],
                $this->reportRows,
            );
        }

        return $this->finish([
            'sheet_name'        => $onlySheet,
            'sheets'            => $sheetCount,
            'scanned'           => $scanned,
            'added'             => $added,
            'updated'           => $updated,
            'removed'           => $removed,
            'unchanged'         => $unchanged,
            'ignored'           => $ignored,
            'errors'            => $errors,
            'discovered_sheets' => $discoveredSheets,
            'sheet_names'       => $this->sheets->getSheetNameOptions(),
            'with_report'       => $this->withReport,
            'report_file'       => $report['report_file'],
            'report_filename'   => $report['report_filename'],
        ], $dryRun, $logActivity);
    }

    /**
     * @param array<string, mixed> $row
     */
    private function appendReconcileReportRow(string $status, array $row, string $sku, string $notes = ''): void
    {
        if (! $this->withReport) {
            return;
        }

        $this->reportRows[] = [
            $status,
            $sku,
            (string) ($row['sheet_name'] ?? ''),
            (string) ($row['rack'] ?? ''),
            (string) ($row['bin'] ?? ''),
            $notes,
        ];
    }

    /**
     * @param array<string, mixed> $entry
     *
     * @return 'added'|'ignored'|'failed'
     */
    private function addEntryFromSheet(
        array $entry,
        string $syncedAt,
        float $delaySeconds,
        bool $dryRun,
        string $prefix,
        array &$errors,
    ): string {
        $sku = $entry['sku'];

        $this->progressLine($prefix . 'checking Net32...', 'white');

        try {
            $offer = $this->resolveNewSkuOffer($sku, $delaySeconds, $prefix);
        } catch (Net32ApiException $exception) {
            $message = sprintf('SKU %s: %s', $sku, $exception->getMessage());
            $errors[] = $message;
            $this->progressLine($prefix . 'error: ' . $exception->getMessage(), 'red');

            return 'failed';
        }

        if ($offer === null) {
            $this->progressLine($prefix . 'not in Net32 (skipped).', 'light_gray');

            return 'ignored';
        }

        if ($dryRun) {
            $this->progressLine(sprintf('%swould add (qty %d).', $prefix, $offer['quantity']), 'green');

            return 'added';
        }

        $saved = $this->inventory->insertSkuRecord([
            'sheet_name'       => $entry['sheet_name'],
            'rack'             => $entry['rack'],
            'bin'              => $entry['bin'],
            'sku'              => $sku,
            'is_main_sku'      => ! empty($entry['is_main_sku']) ? 1 : 0,
            'name'             => $offer['name'],
            'description'      => $offer['description'],
            'quantity'         => $offer['quantity'],
            'qty_lv'           => $offer['quantity'],
            'sku_net32_exists' => 1,
            'net32_exists_lv'  => 1,
            'net32_checked_at' => $syncedAt,
            'synced_at'        => $syncedAt,
        ]);

        if ($saved) {
            $this->progressLine(sprintf('%sadded (qty %d).', $prefix, $offer['quantity']), 'green');

            return 'added';
        }

        $errors[] = sprintf('Could not save %s/%s/%s SKU %s.', $entry['sheet_name'], $entry['rack'], $entry['bin'], $sku);
        $this->progressLine($prefix . 'failed to save to database.', 'red');

        return 'failed';
    }

    /**
     * Resolve a brand-new sheet SKU against Net32.
     * Prefers one LV catalog download (limit + after_vpCode) so hundreds of
     * "not in Net32" skips do not each pay a live API call + delay.
     *
     * @return array{vpCode: string, name: string, description: string, quantity: int}|null
     */
    private function resolveNewSkuOffer(string $sku, float $delaySeconds, string $prefix): ?array
    {
        $sku = trim($sku);
        $key = strtolower($sku);

        if ($key === '') {
            return null;
        }

        if (! $this->lvOfferCatalogAttempted) {
            $this->loadLvOfferCatalog($delaySeconds, $prefix);
        }

        if ($this->lvOfferQtyBySku !== null && array_key_exists($key, $this->lvOfferQtyBySku)) {
            return [
                'vpCode'      => $sku,
                'name'        => $sku,
                'description' => '',
                'quantity'    => max(0, (int) $this->lvOfferQtyBySku[$key]),
            ];
        }

        // Complete catalog + miss => definitely not sellable on LV.
        if ($this->lvOfferCatalogComplete) {
            return null;
        }

        // Incomplete catalog: fall back to live per-SKU lookup.
        $this->sleepBetweenRequests($delaySeconds);

        return $this->products->findOfferByVpCode($sku);
    }

    private function loadLvOfferCatalog(float $delaySeconds, string $prefix): void
    {
        $this->lvOfferCatalogAttempted = true;
        $this->lvOfferQtyBySku         = [];
        $this->lvOfferCatalogComplete  = false;

        $this->progressLine(
            $prefix . 'downloading LV Net32 catalog for new-SKU checks…',
            'yellow',
        );

        try {
            // limit=50 avoids Net32 result:null failures seen with limit=200 at some cursors.
            $result = $this->products->buildInventoryMap(
                50,
                function (int $page, int $totalResults, int $mappedCount, int $_pageReturned) use ($prefix): bool {
                    $this->progressLine(sprintf(
                        '%sLV catalog page %d — %d offers mapped (of %d)…',
                        $prefix,
                        $page,
                        $mappedCount,
                        $totalResults,
                    ), 'yellow');

                    return true;
                },
                $delaySeconds,
            );
        } catch (Net32ApiException $exception) {
            $this->progressLine(
                $prefix . 'LV catalog download failed; falling back to per-SKU Net32 checks: ' . $exception->getMessage(),
                'yellow',
            );
            $this->lvOfferQtyBySku        = null;
            $this->lvOfferCatalogComplete = false;

            return;
        }

        $this->lvOfferQtyBySku        = is_array($result['map'] ?? null) ? $result['map'] : [];
        $this->lvOfferCatalogComplete = ! empty($result['complete']);

        if ($this->lvOfferCatalogComplete) {
            $this->progressLine(sprintf(
                '%sLV catalog ready: %d offer(s). New SKUs will be checked locally.',
                $prefix,
                count($this->lvOfferQtyBySku),
            ), 'green');

            return;
        }

        $this->progressLine(sprintf(
            '%sLV catalog incomplete (%d of %d). New SKUs will use per-SKU Net32 lookups.',
            $prefix,
            count($this->lvOfferQtyBySku),
            (int) ($result['totalResults'] ?? 0),
        ), 'yellow');
    }

    /**
     * Add a SKU at another bin using name/qty already stored for that SKU (no Net32 call).
     *
     * @param array<string, mixed> $entry
     * @param array<string, mixed> $source
     *
     * @return 'added'|'failed'
     */
    private function addEntryFromExistingInventory(
        array $entry,
        array $source,
        string $syncedAt,
        bool $dryRun,
        string $prefix,
        array &$errors,
    ): string {
        $sku = $entry['sku'];

        if ($dryRun) {
            $this->progressLine($prefix . 'would add (already in inventory at another bin).', 'green');

            return 'added';
        }

        $saved = $this->inventory->insertSkuRecord([
            'sheet_name'       => $entry['sheet_name'],
            'rack'             => $entry['rack'],
            'bin'              => $entry['bin'],
            'sku'              => $sku,
            'is_main_sku'      => ! empty($entry['is_main_sku']) ? 1 : 0,
            'name'             => $source['name'] ?? null,
            'description'      => $source['description'] ?? null,
            'quantity'         => (int) ($source['quantity'] ?? 0),
            'qty_lv'           => $source['qty_lv'] ?? ($source['quantity'] ?? 0),
            'qty_brook'        => $source['qty_brook'] ?? null,
            'qty_coral'        => $source['qty_coral'] ?? null,
            'sku_net32_exists'    => $source['sku_net32_exists'] ?? 1,
            'net32_exists_lv'     => $source['net32_exists_lv'] ?? ($source['sku_net32_exists'] ?? 1),
            'net32_exists_brook'  => $source['net32_exists_brook'] ?? null,
            'net32_exists_coral'  => $source['net32_exists_coral'] ?? null,
            'net32_checked_at'    => $source['net32_checked_at'] ?? $syncedAt,
            'synced_at'        => $syncedAt,
        ]);

        if ($saved) {
            $this->progressLine($prefix . 'added (copied from existing inventory row).', 'green');

            return 'added';
        }

        $errors[] = sprintf('Could not save %s/%s/%s SKU %s.', $entry['sheet_name'], $entry['rack'], $entry['bin'], $sku);
        $this->progressLine($prefix . 'failed to save to database.', 'red');

        return 'failed';
    }

    /**
     * @param array<string, mixed> $existing
     * @param array<string, mixed> $entry
     *
     * @return array<string, array{label: string, from: mixed, to: mixed}>
     */
    private function detectLocationChanges(array $existing, array $entry): array
    {
        // SKU identity is matched case-insensitively; do not treat casing-only
        // differences as location updates (those are synced separately).
        $record = [
            'sheet_name'  => $entry['sheet_name'],
            'rack'        => $entry['rack'],
            'bin'         => $entry['bin'],
            'is_main_sku' => ! empty($entry['is_main_sku']) ? 1 : 0,
            'name'        => $existing['name'] ?? null,
            'description' => $existing['description'] ?? null,
            'quantity'    => $existing['quantity'] ?? 0,
        ];

        return service('activityLog')->detectInventoryChanges($existing, $record);
    }

    /**
     * @param array<string, mixed> $entry
     */
    private function formatProgressPrefix(int $current, int $total, array $entry): string
    {
        $skuType = ! empty($entry['is_main_sku']) ? 'main' : 'alternate';

        return sprintf(
            '[%d/%d] Sheet "%s" row %d | Rack %s / Bin %s | SKU %s (%s) → ',
            $current,
            $total,
            $entry['sheet_name'],
            (int) ($entry['sheet_row'] ?? 0),
            $entry['rack'],
            $entry['bin'],
            $entry['sku'],
            $skuType,
        );
    }

    /**
     * @return list<string>
     */
    private function resolveSheetNames(?string $onlySheet): array
    {
        if ($onlySheet !== null && $onlySheet !== '' && $onlySheet !== self::ALL_SHEETS) {
            return [$onlySheet];
        }

        return $this->sheets->listSheetNamesAscending();
    }

    /**
     * @return list<array{sheet_name: string, rack: string, bin: string, sku: string, is_main_sku: bool, sheet_row: int}>
     */
    private function loadEntriesForSheet(string $sheetName): array
    {
        if ($this->sheets->isWarehouseLogicalSheet($sheetName)) {
            $entries = [];
            $logical = $this->sheets->warehouseLogicalSheetName();

            foreach ($this->sheets->listWarehouseTabNames() as $tabName) {
                $rows = $this->sheets->fetchWarehouseTabRows($tabName);
                $entries = array_merge(
                    $entries,
                    $this->parser->parseWarehouseSkuEntries($logical, $rows),
                );
            }

            return $entries;
        }

        $rows = $this->sheets->fetchSheetRows($sheetName);

        return $this->parser->parseSkuEntries($sheetName, $rows);
    }

    /**
     * @param array{
     *     sheet_name: string|null,
     *     sheets: int,
     *     scanned: int,
     *     added: int,
     *     updated: int,
     *     removed: int,
     *     unchanged: int,
     *     ignored: int,
     *     errors: list<string>
     * } $result
     *
     * @return array{
     *     sheet_name: string|null,
     *     sheets: int,
     *     scanned: int,
     *     added: int,
     *     updated: int,
     *     removed: int,
     *     unchanged: int,
     *     ignored: int,
     *     errors: list<string>
     * }
     */
    private function finish(array $result, bool $dryRun, bool $logActivity): array
    {
        if ($this->withReport && empty($result['report_file']) && $this->reportRows !== []) {
            $report = (new \App\Libraries\InventoryCsvReportWriter())->write(
                'sheets-reconcile',
                'sheets-reconcile',
                'partial-' . date('Ymd-His'),
                ['status', 'sku', 'sheet_name', 'rack', 'bin', 'notes'],
                $this->reportRows,
            );
            $result['with_report']     = true;
            $result['report_file']     = $report['report_file'];
            $result['report_filename'] = $report['report_filename'];
        } elseif ($this->withReport) {
            $result['with_report']     = true;
            $result['report_file']     ??= null;
            $result['report_filename'] ??= null;
        }

        if (! $dryRun && $logActivity) {
            service('activityLog')->logInventoryReconcile($result);
        }

        return $result;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function indexInventoryByLocation(): array
    {
        $index = [];

        foreach ($this->inventory->findAllForQuantitySync() as $row) {
            $key = $this->locationKey(
                (string) ($row['sheet_name'] ?? ''),
                (string) ($row['rack'] ?? ''),
                (string) ($row['bin'] ?? ''),
                (string) ($row['sku'] ?? ''),
            );

            if ($key === '|||' || isset($index[$key])) {
                continue;
            }

            $index[$key] = $row;
        }

        return $index;
    }

    /**
     * @param array<string, array<string, mixed>> $inventoryByLocation
     *
     * @return array<string, mixed>|null
     */
    private function findInventoryRowBySku(array $inventoryByLocation, string $sku): ?array
    {
        $skuKey = strtoupper(trim($sku));

        if ($skuKey === '') {
            return null;
        }

        foreach ($inventoryByLocation as $row) {
            if (strtoupper(trim((string) ($row['sku'] ?? ''))) === $skuKey) {
                return $row;
            }
        }

        return null;
    }

    private function locationKey(string $sheetName, string $rack, string $bin, string $sku): string
    {
        return strtoupper(trim($sheetName))
            . '|' . strtoupper(trim($rack))
            . '|' . strtoupper(trim($bin))
            . '|' . strtoupper(trim($sku));
    }

    /**
     * Check cancel and write job progress at most every 25 SKUs or once per second,
     * unless $force is true (adds, updates, Net32 lookups, last SKU).
     *
     * @param array<string, mixed> $entry
     * @param list<string> $errors
     * @param list<string> $discoveredSheets
     *
     * @return array<string, mixed>|null
     */
    private function pollReconcileJob(
        ?int $jobId,
        ?string $onlySheet,
        int $sheetCount,
        int $scanned,
        int $grandTotal,
        array $entry,
        int $added,
        int $updated,
        int $removed,
        int $unchanged,
        int $ignored,
        array $errors,
        array $discoveredSheets,
        bool $force,
    ): ?array {
        if ($jobId === null) {
            return null;
        }

        $now = microtime(true);
        $due = $force
            || ($scanned - $this->lastJobPollScanned) >= self::JOB_POLL_SKU_INTERVAL
            || ($now - $this->lastJobPollAt) >= self::JOB_POLL_SECONDS;

        if (! $due) {
            return null;
        }

        $this->lastJobPollScanned = $scanned;
        $this->lastJobPollAt      = $now;

        $cancelled = $this->buildCancelledReconcileResult(
            $jobId,
            $onlySheet,
            $sheetCount,
            $scanned,
            $added,
            $updated,
            $removed,
            $unchanged,
            $ignored,
            $errors,
            $discoveredSheets,
        );

        if ($cancelled !== null) {
            return $cancelled;
        }

        $this->tickReconcileProgress(
            $jobId,
            $scanned,
            $grandTotal,
            $entry,
            $added,
            $updated,
            $removed,
            $unchanged,
            $ignored,
        );

        return null;
    }

    /**
     * @param array<string, mixed> $entry
     */
    private function tickReconcileProgress(
        ?int $jobId,
        int $scanned,
        int $grandTotal,
        array $entry,
        int $added,
        int $updated,
        int $removed,
        int $unchanged,
        int $ignored,
    ): void {
        if ($jobId === null) {
            return;
        }

        service('inventoryImportJob')->updateProgress(
            $jobId,
            $scanned,
            max($grandTotal, 1),
            (string) $entry['sheet_name'],
            sprintf(
                'Reconciled %d of %d — added %d, updated %d, removed %d, unchanged %d, skipped (new, not in Net32) %d.',
                $scanned,
                $grandTotal,
                $added,
                $updated,
                $removed,
                $unchanged,
                $ignored,
            ),
            [
                'added'     => $added,
                'updated'   => $updated,
                'removed'   => $removed,
                'unchanged' => $unchanged,
                'ignored'   => $ignored,
            ],
        );
    }

    /**
     * @param list<string> $errors
     * @param list<string> $discoveredSheets
     *
     * @return array<string, mixed>|null
     */
    private function buildCancelledReconcileResult(
        ?int $jobId,
        ?string $onlySheet,
        int $sheetCount,
        int $scanned,
        int $added,
        int $updated,
        int $removed,
        int $unchanged,
        int $ignored,
        array $errors,
        array $discoveredSheets,
    ): ?array {
        if ($jobId === null || ! service('inventoryImportJob')->isCancelRequested($jobId)) {
            return null;
        }

        return [
            'sheet_name'        => $onlySheet,
            'sheets'            => $sheetCount,
            'scanned'           => $scanned,
            'added'             => $added,
            'updated'           => $updated,
            'removed'           => $removed,
            'unchanged'         => $unchanged,
            'ignored'           => $ignored,
            'errors'            => $errors,
            'discovered_sheets' => $discoveredSheets,
            'sheet_names'       => $this->sheets->getSheetNameOptions(),
            'cancelled'         => true,
            'total'             => max($scanned, 0),
        ];
    }

    private function progressLine(string $message, string $color = 'white'): void
    {
        if (! $this->showProgress) {
            return;
        }

        CLI::write($message, $color);
    }

    private function sleepBetweenRequests(float $delaySeconds): void
    {
        if ($delaySeconds <= 0) {
            return;
        }

        usleep((int) round($delaySeconds * 1_000_000));
    }
}
