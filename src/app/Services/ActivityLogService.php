<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\ActivityLogModel;

class ActivityLogService
{
    public function __construct(
        private readonly ActivityLogModel $logs,
    ) {
    }

    /**
     * @param array<string, mixed>|null $details
     */
    public function log(
        string $action,
        string $status,
        string $message,
        ?array $details = null,
        ?int $userId = null,
        ?int $referenceId = null,
    ): int {
        if ($userId === null && function_exists('auth') && auth()->loggedIn()) {
            $userId = (int) auth()->id();
        }

        return $this->logs->record($action, $status, $message, $details, $userId, $referenceId);
    }

    public function logSheetsSync(array $result, string $status = 'completed'): void
    {
        $this->logInventoryImport($result, $status);
    }

    public function logInventoryImport(array $result, string $status = 'completed'): void
    {
        $message = $this->buildInventoryImportMessage(
            $result,
            isset($result['sheet_name']) ? (string) $result['sheet_name'] : null,
        );

        if ($status === 'completed' && ($result['scanned'] ?? 0) === 0 && ($result['sheets'] ?? 0) === 0 && ($result['errors'] ?? []) !== []) {
            $status = 'failed';
        }

        $this->log('inventory_import', $status, $message, $result);
    }

    /**
     * @param array<string, mixed> $result
     */
    public function logInventoryReconcile(array $result, string $status = 'completed'): void
    {
        $message = $this->buildInventoryReconcileMessage($result);

        if ($status === 'completed' && ($result['scanned'] ?? 0) === 0 && ($result['sheets'] ?? 0) === 0 && ($result['errors'] ?? []) !== []) {
            $status = 'failed';
        }

        $this->log('inventory_reconcile', $status, $message, $result);
    }

    /**
     * @param array<string, mixed> $result
     */
    public function buildInventoryReconcileMessage(array $result): string
    {
        $scope = $this->formatImportSheetLabel(
            isset($result['sheet_name']) ? (string) $result['sheet_name'] : null,
        );

        $message = sprintf(
            '%s: Reconciled %d SKU(s) from Google Sheets. Added: %d, updated: %d, removed: %d, unchanged: %d, skipped (new, not in Net32): %d.',
            $scope,
            $result['scanned'] ?? 0,
            $result['added'] ?? 0,
            $result['updated'] ?? 0,
            $result['removed'] ?? 0,
            $result['unchanged'] ?? 0,
            $result['ignored'] ?? 0,
        );

        $errors = $result['errors'] ?? [];

        if ($errors !== []) {
            $message .= ' Warnings: ' . implode(' ', array_slice($errors, 0, 2));
        }

        if (! empty($result['report_file'])) {
            $message .= ' CSV report ready to download.';
        }

        return $message;
    }

    /**
     * @param array<string, mixed> $result
     */
    public function buildInventoryImportMessage(array $result, ?string $sheetName = null): string
    {
        $scope = $this->formatImportSheetLabel($sheetName ?? (isset($result['sheet_name']) ? (string) $result['sheet_name'] : null));

        $message = sprintf(
            '%s: Imported %d SKU row(s) from %d sheet(s). Scanned: %d, already in DB: %d, not in Net32: %d.',
            $scope,
            $result['imported'] ?? 0,
            $result['sheets'] ?? 0,
            $result['scanned'] ?? 0,
            $result['skipped'] ?? 0,
            $result['ignored'] ?? 0,
        );

        $errors = $result['errors'] ?? [];

        if ($errors !== []) {
            $message .= ' Warnings: ' . implode(' ', array_slice($errors, 0, 2));
        }

        return $message;
    }

    public function formatImportSheetLabel(?string $sheetName): string
    {
        $sheetName = trim((string) $sheetName);

        return ($sheetName !== '' && $sheetName !== '*') ? 'Sheet "' . $sheetName . '"' : 'All sheets';
    }

    public function logInventoryImportStarted(int $jobId, ?string $sheetName, ?int $userId = null): int
    {
        $message = sprintf(
            'Inventory import started (%s).',
            $this->formatImportSheetLabel($sheetName),
        );

        return $this->log(
            'inventory_import',
            'running',
            $message,
            [
                'job_id'      => $jobId,
                'sheet_name'  => $sheetName,
                'import_mode' => 'import',
            ],
            $userId,
            $jobId,
        );
    }

    public function logInventoryReconcileStarted(int $jobId, ?string $sheetName, ?int $userId = null): int
    {
        $message = sprintf(
            'Sheet reconcile started (%s).',
            $this->formatImportSheetLabel($sheetName),
        );

        return $this->log(
            'inventory_reconcile',
            'running',
            $message,
            [
                'job_id'      => $jobId,
                'sheet_name'  => $sheetName,
                'import_mode' => 'reconcile',
            ],
            $userId,
            $jobId,
        );
    }

    public function logInventoryQtySyncQueued(int $jobId, string $sheetName, ?int $userId = null): int
    {
        $sheetName = trim($sheetName);
        $message   = $sheetName === InventoryQuantitySyncService::ALL_SHEETS
            ? 'Net32 quantity sync queued for all sheets. It will start within about a minute.'
            : sprintf('Net32 quantity sync queued for sheet "%s". It will start within about a minute.', $sheetName);

        return $this->log(
            'inventory_qty_sync',
            'queued',
            $message,
            [
                'job_id'     => $jobId,
                'sheet_name' => $sheetName,
            ],
            $userId,
            $jobId,
        );
    }

    public function logInventoryQtySyncStarted(int $jobId, string $sheetName, ?int $userId = null): int
    {
        $sheetName = trim($sheetName);
        $message   = $sheetName === InventoryQuantitySyncService::ALL_SHEETS
            ? 'Net32 quantity sync started for all sheets.'
            : sprintf('Net32 quantity sync started for sheet "%s".', $sheetName);

        return $this->log(
            'inventory_qty_sync',
            'running',
            $message,
            [
                'job_id'     => $jobId,
                'sheet_name' => $sheetName,
            ],
            $userId,
            $jobId,
        );
    }

    /**
     * @param array<string, mixed> $result
     */
    public function logInventoryQtySyncResult(array $result, string $status = 'completed'): void
    {
        $message = $this->buildInventoryQtySyncMessage($result);

        if ($status === 'completed' && ($result['total'] ?? 0) === 0 && ($result['errors'] ?? []) !== []) {
            $status = 'failed';
        }

        $this->log('inventory_qty_sync', $status, $message, $result);
    }

    /**
     * @param array<string, mixed> $result
     */
    public function logInventoryShipStationCheckResult(array $result, string $status = 'completed'): void
    {
        $message = $this->buildInventoryShipStationCheckMessage($result);

        if ($status === 'completed' && ($result['total'] ?? 0) === 0 && ($result['errors'] ?? []) !== []) {
            $status = 'failed';
        }

        $this->log('inventory_shipstation_check', $status, $message, $result);
    }

    /**
     * @param array<string, mixed> $result
     */
    public function logInventoryShopifyMatchResult(array $result, string $status = 'completed'): void
    {
        $this->log(
            'inventory_shopify_match',
            $status,
            $this->buildInventoryShopifyMatchMessage($result),
            $result,
        );
    }

    /**
     * @param array<string, mixed> $details
     */
    public function updateInventoryShopifyMatchLog(int $logId, string $status, string $message, array $details = []): void
    {
        $this->logs->updateEntry($logId, $status, $message, $details);
    }

    /**
     * @param array<string, mixed> $result
     */
    public function buildInventoryShopifyMatchMessage(array $result): string
    {
        $message = sprintf(
            'Active Shopify products: %d. Active Shopify SKUs: %d. Inventory rows in Shopify: %d (%d unique SKUs). Inventory rows not in Shopify: %d. Shopify SKUs not in inventory: %d. Match is case-insensitive.',
            (int) ($result['active_products'] ?? $result['shopify_skus'] ?? 0),
            (int) ($result['active_skus'] ?? $result['shopify_skus'] ?? 0),
            (int) ($result['matched'] ?? 0),
            (int) ($result['matched_unique_skus'] ?? 0),
            (int) ($result['missing'] ?? 0),
            (int) ($result['shopify_skus_not_in_inventory'] ?? 0),
        );

        if (! empty($result['report_file'])) {
            $message .= ' CSV report ready to download.';
        }

        return $message;
    }

    /**
     * @param array<string, mixed> $result
     */
    public function logInventoryShopifyQtySyncResult(array $result, string $status = 'completed'): void
    {
        $this->log(
            'inventory_shopify_qty_sync',
            $status,
            $this->buildInventoryShopifyQtySyncMessage($result),
            $result,
        );
    }

    /**
     * @param array<string, mixed> $details
     */
    public function updateInventoryShopifyQtySyncLog(int $logId, string $status, string $message, array $details = []): void
    {
        $this->logs->updateEntry($logId, $status, $message, $details);
    }

    /**
     * @param array<string, mixed> $details
     */
    public function logInventoryShopifySale(
        string $message,
        string $status = 'completed',
        array $details = [],
        ?int $referenceId = null,
    ): int {
        return $this->log(
            'inventory_shopify_sale',
            $status,
            $message,
            $details,
            null,
            $referenceId,
        );
    }

    /**
     * @param array<string, mixed> $details
     */
    public function updateInventoryShopifySaleLog(int $logId, string $status, string $message, array $details = []): void
    {
        $this->logs->updateEntry($logId, $status, $message, $details);
    }

    /**
     * Log a manual Shopify qty update (from Override chip).
     * $from / $to are the Shopify available qty before and after the push.
     *
     * @param array<string, mixed> $row
     */
    public function logInventoryShopifyOverride(
        array $row,
        ?int $from,
        ?int $to,
        int $updatedRows = 1,
        ?int $userId = null,
    ): void {
        $sku = trim((string) ($row['sku'] ?? ''));

        if ($to === null) {
            $message = sprintf(
                'Cleared Shopify override%s.',
                $sku !== '' ? ' for ' . $sku : '',
            );
        } elseif ($from === null) {
            $message = sprintf(
                'Updated Shopify qty%s to %d.',
                $sku !== '' ? ' for ' . $sku : '',
                $to,
            );
        } else {
            $message = sprintf(
                'Updated Shopify qty%s from %d to %d.',
                $sku !== '' ? ' for ' . $sku : '',
                $from,
                $to,
            );
        }

        if ($updatedRows > 1) {
            $message .= sprintf(' Applied to %d inventory row(s).', $updatedRows);
        }

        $this->log(
            'inventory_shopify_override',
            'completed',
            $message,
            [
                'inventory_id'         => (int) ($row['id'] ?? 0),
                'sku'                  => $sku,
                'sheet_name'           => $row['sheet_name'] ?? null,
                'rack'                 => $row['rack'] ?? null,
                'bin'                  => $row['bin'] ?? null,
                'from'                 => $from,
                'to'                   => $to,
                'updated_rows'         => $updatedRows,
                'shopify_inventory_item_id' => $row['shopify_inventory_item_id'] ?? null,
            ],
            $userId,
            isset($row['id']) ? (int) $row['id'] : null,
        );
    }

    public function buildInventoryShopifyQtySyncMessage(array $result): string
    {
        $message = sprintf(
            'Shopify qty sync: %d matched SKU(s). Updated: %d, unchanged: %d, skipped (no LV qty): %d, failed: %d.',
            (int) ($result['candidates'] ?? $result['unique_skus'] ?? 0),
            (int) ($result['updated'] ?? 0),
            (int) ($result['unchanged'] ?? 0),
            (int) ($result['skipped_null_lv'] ?? 0),
            (int) ($result['failed'] ?? 0),
        );

        if (! empty($result['report_file'])) {
            $message .= ' CSV report ready to download.';
        }

        $errors = $result['errors'] ?? [];

        if (is_array($errors) && $errors !== []) {
            $message .= ' Errors: ' . implode(' ', array_slice($errors, 0, 2));
        }

        return $message;
    }

    /**
     * @param array<string, mixed> $details
     */
    public function updateInventoryQtySyncLog(int $logId, string $status, string $message, array $details = []): void
    {
        $this->logs->updateEntry($logId, $status, $message, $details);
    }

    /**
     * @param array<string, mixed> $result
     */
    public function buildInventoryQtySyncMessage(array $result): string
    {
        $sheetName = trim((string) ($result['sheet_name'] ?? ''));
        $scope     = $sheetName === InventoryQuantitySyncService::ALL_SHEETS
            ? 'All sheets'
            : ($sheetName !== '' ? 'Sheet "' . $sheetName . '"' : 'Sheet');

        $message = sprintf(
            '%s: Checked %d SKU(s) in Net32. Updated: %d, unchanged: %d, not in Net32: %d.',
            $scope,
            $result['processed'] ?? 0,
            $result['updated'] ?? 0,
            $result['unchanged'] ?? 0,
            $result['missing'] ?? 0,
        );

        if (! empty($result['bulk'])) {
            $downloadSeconds = $result['download_seconds'] ?? null;
            $applySeconds    = $result['apply_seconds'] ?? null;
            $syncMode        = (string) ($result['sync_mode'] ?? 'catalog');
            $parts           = [];

            if ($downloadSeconds !== null) {
                $parts[] = sprintf('catalog %.1fs', (float) $downloadSeconds);
            }

            if ($applySeconds !== null) {
                $parts[] = sprintf(
                    '%s %.1fs',
                    $syncMode === 'per_sku' ? 'per-SKU' : 'apply',
                    (float) $applySeconds,
                );
            }

            if ($syncMode === 'per_sku') {
                // Single-sheet jobs choose per-SKU on purpose (no catalog download).
                // All-sheets may fall back after a partial catalog (download_seconds set).
                if ($downloadSeconds !== null) {
                    $message .= $parts !== []
                        ? ' Per-SKU fallback (' . implode(', ', $parts) . ').'
                        : ' Per-SKU fallback (Net32 catalog incomplete).';
                } elseif ($applySeconds !== null) {
                    $message .= sprintf(' Per-SKU sync (%.1fs).', (float) $applySeconds);
                } else {
                    $message .= ' Per-SKU sync.';
                }
            } elseif ($syncMode === 'hybrid') {
                $message .= $parts !== []
                    ? ' Hybrid sync (partial catalog + live lookups; ' . implode(', ', $parts) . ').'
                    : ' Hybrid sync (partial catalog + live lookups).';
            } elseif ($parts !== []) {
                $message .= ' Bulk sync (' . implode(', ', $parts) . ').';
            } else {
                $message .= ' Bulk catalog sync.';
            }
        }

        $errors = $result['errors'] ?? [];

        if ($errors !== []) {
            $message .= ' Errors: ' . implode(' ', array_slice($errors, 0, 2));
        }

        if (! empty($result['report_file'])) {
            $message .= ' CSV report ready to download.';
        }

        return $message;
    }

    public function logInventoryShipStationCheckQueued(int $jobId, string $sheetName, ?int $userId = null): int
    {
        $sheetName = trim($sheetName);
        $message   = $sheetName === InventoryShipStationCheckService::ALL_SHEETS
            ? 'ShipStation location sync queued for all sheets. It will start within about a minute.'
            : sprintf('ShipStation location sync queued for sheet "%s". It will start within about a minute.', $sheetName);

        return $this->log(
            'inventory_shipstation_check',
            'queued',
            $message,
            [
                'job_id'     => $jobId,
                'sheet_name' => $sheetName,
            ],
            $userId,
            $jobId,
        );
    }

    public function logInventoryShipStationCheckStarted(int $jobId, string $sheetName, ?int $userId = null): int
    {
        $sheetName = trim($sheetName);
        $message   = $sheetName === InventoryShipStationCheckService::ALL_SHEETS
            ? 'ShipStation location sync started for all sheets.'
            : sprintf('ShipStation location sync started for sheet "%s".', $sheetName);

        return $this->log(
            'inventory_shipstation_check',
            'running',
            $message,
            [
                'job_id'     => $jobId,
                'sheet_name' => $sheetName,
            ],
            $userId,
            $jobId,
        );
    }

    /**
     * @param array<string, mixed> $details
     */
    public function updateInventoryShipStationCheckLog(int $logId, string $status, string $message, array $details = []): void
    {
        $this->logs->updateEntry($logId, $status, $message, $details);
    }

    /**
     * @param array<string, mixed> $result
     */
    public function buildInventoryShipStationCheckMessage(array $result): string
    {
        $sheetName = trim((string) ($result['sheet_name'] ?? ''));
        $scope     = $sheetName === InventoryShipStationCheckService::ALL_SHEETS
            ? 'All sheets'
            : ($sheetName !== '' ? 'Sheet "' . $sheetName . '"' : 'Sheet');

        $message = sprintf(
            '%s: Synced %d SKU(s) in ShipStation. Moved: %d, matched: %d, mismatched: %d, missing: %d, empty location: %d.',
            $scope,
            $result['processed'] ?? 0,
            $result['synced'] ?? 0,
            $result['matched'] ?? 0,
            $result['mismatched'] ?? 0,
            $result['missing'] ?? 0,
            $result['empty_location'] ?? 0,
        );

        $errors = $result['errors'] ?? [];

        if ($errors !== []) {
            $message .= ' Errors: ' . implode(' ', array_slice($errors, 0, 2));
        }

        if (! empty($result['report_file'])) {
            $message .= ' CSV report ready to download.';
        }

        return $message;
    }

    /**
     * Fix activity log rows left on running/queued when the linked ShipStation check job already finished.
     */
    public function reconcileStaleShipStationCheckLogs(): void
    {
        $db = \Config\Database::connect();

        $rows = $db->table('activity_logs al')
            ->select('al.id AS log_id, j.id AS job_id, j.status AS job_status, j.progress_message, j.result, j.errors, j.sheet_name')
            ->join(
                'inventory_shipstation_check_jobs j',
                'j.id = al.reference_id AND j.activity_log_id = al.id',
                'inner',
            )
            ->where('al.action', 'inventory_shipstation_check')
            ->whereIn('al.status', ['running', 'queued'])
            ->whereIn('j.status', ['completed', 'failed', 'cancelled'])
            ->get()
            ->getResultArray();

        foreach ($rows as $row) {
            $result = $this->decodeJsonField($row['result'] ?? null);
            $errors = $this->decodeJsonField($row['errors'] ?? null);

            $details = is_array($result) ? $result : [];
            $details['job_id']     = (int) $row['job_id'];
            $details['sheet_name'] = $row['sheet_name'] ?? null;

            if (is_array($errors) && $errors !== []) {
                $details['errors'] = array_values($errors);
            }

            $jobStatus = (string) $row['job_status'];
            $sheetName = isset($row['sheet_name']) ? (string) $row['sheet_name'] : null;

            if ($jobStatus === 'completed' && is_array($result)) {
                $message = $this->buildInventoryShipStationCheckMessage(
                    array_merge($result, ['sheet_name' => $sheetName]),
                );
            } else {
                $message = (string) ($row['progress_message'] ?? 'ShipStation location check finished.');
            }

            $this->updateInventoryShipStationCheckLog(
                (int) $row['log_id'],
                $jobStatus,
                $message,
                $details,
            );
        }
    }

    /**
     * @param array<string, mixed> $details
     */
    public function updateInventoryImportLog(int $logId, string $status, string $message, array $details = []): void
    {
        $this->safeUpdateLog($logId, $status, $message, $details);
    }

    /**
     * @param array<string, mixed> $details
     */
    public function updateInventoryReconcileLog(int $logId, string $status, string $message, array $details = []): void
    {
        $this->safeUpdateLog($logId, $status, $message, $details);
    }

    /**
     * @param array<string, mixed> $details
     */
    private function safeUpdateLog(int $logId, string $status, string $message, array $details = []): void
    {
        if ($logId <= 0) {
            return;
        }

        $attempts = [
            $this->slimLogDetails($details),
            [
                'job_id'      => $details['job_id'] ?? null,
                'sheet_name'  => $details['sheet_name'] ?? null,
                'import_mode' => $details['import_mode'] ?? null,
            ],
            null,
        ];

        foreach ($attempts as $payload) {
            try {
                if ($this->logs->updateEntry($logId, $status, $message, $payload)) {
                    return;
                }
            } catch (\Throwable) {
                continue;
            }
        }
    }

    /**
     * @param array<string, mixed> $details
     *
     * @return array<string, mixed>
     */
    public function slimLogDetails(array $details): array
    {
        return $this->trimErrorLists($details, 5);
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    private function trimErrorLists(array $data, int $limit): array
    {
        if (isset($data['errors']) && is_array($data['errors'])) {
            $errors = array_values($data['errors']);
            $data['error_count'] = count($errors);
            $data['errors']      = array_slice($errors, 0, $limit);
        }

        foreach (['net32', 'shipstation'] as $key) {
            if (! isset($data[$key]) || ! is_array($data[$key])) {
                continue;
            }

            $data[$key] = $this->trimErrorLists($data[$key], $limit);
        }

        return $data;
    }

    /**
     * @param array<string, mixed> $existing
     * @param array<string, mixed> $record
     *
     * @return array<string, array{label: string, from: mixed, to: mixed}>
     */
    public function detectInventoryChanges(array $existing, array $record): array
    {
        $fields = [
            'sheet_name'  => 'Sheet',
            'rack'        => 'Rack',
            'bin'         => 'Bin',
            'sku'         => 'SKU',
            'name'        => 'Name',
            'description' => 'Description',
            'quantity'    => 'Quantity',
            'qty_lv'      => 'LV qty',
            'qty_brook'   => 'Brook qty',
            'qty_coral'   => 'Coral qty',
            'is_main_sku' => 'Main SKU',
        ];

        if (
            array_key_exists('qty_lv', $record)
            || array_key_exists('qty_brook', $record)
            || array_key_exists('qty_coral', $record)
        ) {
            unset($fields['quantity']);
        }

        $changes = [];

        foreach ($fields as $key => $label) {
            if (! array_key_exists($key, $record)) {
                continue;
            }

            $from = $existing[$key] ?? null;
            $to   = $record[$key] ?? null;

            if ($key === 'is_main_sku') {
                $from = ! empty($from) ? 1 : 0;
                $to   = ! empty($to) ? 1 : 0;
            } elseif (in_array($key, ['quantity', 'qty_lv', 'qty_brook', 'qty_coral'], true)) {
                $from = $from === null || $from === '' ? null : (int) $from;
                $to   = $to === null || $to === '' ? null : (int) $to;
            } elseif (in_array($key, ['name', 'description'], true)) {
                $from = trim((string) ($from ?? '')) !== '' ? trim((string) $from) : null;
                $to   = trim((string) ($to ?? '')) !== '' ? trim((string) $to) : null;
            } else {
                $from = trim((string) ($from ?? ''));
                $to   = trim((string) ($to ?? ''));
            }

            if ($from !== $to) {
                $changes[$key] = [
                    'label' => $label,
                    'from'  => $from,
                    'to'    => $to,
                ];
            }
        }

        return $changes;
    }

    /**
     * @param array<string, mixed> $row
     */
    public function logInventoryDelete(array $row, ?int $userId = null): void
    {
        $sku = trim((string) ($row['sku'] ?? ''));
        $message = sprintf(
            'Deleted inventory row%s (%s / %s / %s). Google Sheet unchanged.',
            $sku !== '' ? ' ' . $sku : '',
            (string) ($row['sheet_name'] ?? ''),
            (string) ($row['rack'] ?? ''),
            (string) ($row['bin'] ?? ''),
        );

        $this->log(
            'inventory_delete',
            'completed',
            $message,
            [
                'inventory_id' => (int) ($row['id'] ?? 0),
                'sku'          => $sku,
                'sheet_name'   => $row['sheet_name'] ?? null,
                'rack'         => $row['rack'] ?? null,
                'bin'          => $row['bin'] ?? null,
            ],
            $userId,
            isset($row['id']) ? (int) $row['id'] : null,
        );
    }

    /**
     * @param array<string, mixed> $existing
     * @param array<string, mixed> $record
     * @param array<string, array{label: string, from: mixed, to: mixed}> $changes
     */
    public function logInventoryEdit(
        array $existing,
        array $record,
        int $id,
        array $changes,
        string $status = 'completed',
        ?string $errorMessage = null,
    ): void {
        if ($changes === []) {
            return;
        }

        $sku = trim((string) ($record['sku'] ?? $existing['sku'] ?? ''));

        if ($status === 'failed') {
            $fieldSummary = $this->summarizeChangedFields($changes);
            $baseMessage  = $errorMessage ?? sprintf(
                'Could not update inventory row%s.',
                $sku !== '' ? ' for SKU ' . $sku : '',
            );

            $message = $fieldSummary !== ''
                ? sprintf('%s Changed: %s.', rtrim($baseMessage, '.'), $fieldSummary)
                : $baseMessage;
        } else {
            $message = sprintf(
                'Updated inventory row%s: %s.',
                $sku !== '' ? ' ' . $sku : '',
                $this->summarizeChangedFields($changes),
            );
        }

        $details = [
            'inventory_id' => $id,
            'sku'          => $sku,
            'changes'      => $changes,
        ];

        foreach (['sheet_name', 'rack', 'bin'] as $field) {
            $details[$field] = $record[$field] ?? $existing[$field] ?? null;
        }

        $this->log(
            'edit_qty',
            $status,
            $message,
            $details,
            null,
            $id,
        );
    }

    /**
     * @param array<string, array{label: string, from: mixed, to: mixed}> $changes
     */
    private function summarizeChangedFields(array $changes): string
    {
        $parts = [];

        foreach ($changes as $key => $change) {
            $parts[] = $this->summarizeInventoryChange($key, $change);
        }

        return implode(', ', $parts);
    }

    /**
     * @param array{label: string, from: mixed, to: mixed} $change
     */
    private function summarizeInventoryChange(string $key, array $change): string
    {
        if (in_array($key, ['name', 'description'], true)) {
            return $change['label'];
        }

        if (in_array($key, ['quantity', 'qty_lv', 'qty_brook', 'qty_coral'], true)) {
            return sprintf(
                '%s %s → %s',
                $change['label'],
                $change['from'] === null ? '—' : number_format((int) $change['from']),
                $change['to'] === null ? '—' : number_format((int) $change['to']),
            );
        }

        $from = $this->formatInventoryValue($key, $change['from']);
        $to   = $this->formatInventoryValue($key, $change['to']);
        $part = sprintf('%s %s → %s', $change['label'], $from, $to);

        if (mb_strlen($part) > 60) {
            return $change['label'];
        }

        return $part;
    }

    private function formatInventoryValue(string $field, mixed $value): string
    {
        if ($field === 'is_main_sku') {
            return ! empty($value) ? 'Yes' : 'No';
        }

        if (in_array($field, ['quantity', 'qty_lv', 'qty_brook', 'qty_coral'], true)) {
            return $value === null || $value === '' ? '—' : number_format((int) $value);
        }

        if ($value === null || $value === '') {
            return '(empty)';
        }

        if (in_array($field, ['name', 'description', 'sheet_name'], true)) {
            return '"' . (string) $value . '"';
        }

        return (string) $value;
    }

    /**
     * Fix activity log rows left on running/queued when the linked import/reconcile job already finished.
     */
    public function reconcileStaleImportLogs(): void
    {
        $db = \Config\Database::connect();

        $rows = $db->table('activity_logs al')
            ->select('al.id AS log_id, al.action, j.id AS job_id, j.status AS job_status, j.progress_message, j.result, j.errors, j.sheet_name')
            ->join('inventory_import_jobs j', 'j.id = al.reference_id', 'inner')
            ->whereIn('al.action', ['inventory_import', 'inventory_reconcile'])
            ->whereIn('al.status', ['running', 'queued'])
            ->whereIn('j.status', ['completed', 'failed', 'cancelled'])
            ->get()
            ->getResultArray();

        foreach ($rows as $row) {
            $result = $this->decodeJsonField($row['result'] ?? null);
            $errors = $this->decodeJsonField($row['errors'] ?? null);

            $details = is_array($result) ? $result : [];
            $details['job_id']     = (int) $row['job_id'];
            $details['sheet_name'] = $row['sheet_name'] ?? null;

            if (is_array($errors) && $errors !== []) {
                $details['errors'] = array_values($errors);
            }

            $jobStatus = (string) $row['job_status'];
            $sheetName = isset($row['sheet_name']) ? (string) $row['sheet_name'] : null;
            $action    = (string) ($row['action'] ?? 'inventory_import');
            $isReconcile = $action === 'inventory_reconcile';

            if ($jobStatus === 'completed' && is_array($result)) {
                $payload = array_merge($result, ['sheet_name' => $sheetName]);
                $message = $isReconcile
                    ? $this->buildInventoryReconcileMessage($payload)
                    : $this->buildInventoryImportMessage($payload, $sheetName);

                if ($isReconcile && ! empty($result['net32']) && is_array($result['net32'])) {
                    $message .= ' ' . $this->buildInventoryQtySyncMessage($result['net32']);
                }

                if ($isReconcile && ! empty($result['shipstation']) && is_array($result['shipstation'])) {
                    $message .= ' ' . $this->buildInventoryShipStationCheckMessage($result['shipstation']);
                }
            } else {
                $message = (string) ($row['progress_message'] ?? ($isReconcile
                    ? 'Sheet reconcile finished.'
                    : 'Import finished.'));
            }

            if ($isReconcile) {
                $this->updateInventoryReconcileLog((int) $row['log_id'], $jobStatus, $message, $details);
            } else {
                $this->updateInventoryImportLog((int) $row['log_id'], $jobStatus, $message, $details);
            }
        }
    }

    /**
     * Build a scannable summary + expandable detail payload for the Logs UI.
     *
     * @param array<string, mixed> $entry
     *
     * @return array{
     *     chips: list<array{label: string, value: string, tone: string}>,
     *     scope: string|null,
     *     summary_text: string,
     *     detail_message: string,
     *     errors: list<string>,
     *     meta: list<array{label: string, value: string}>,
     *     has_details: bool
     * }
     */
    public function presentLogEntry(array $entry): array
    {
        $action  = (string) ($entry['action'] ?? '');
        $status  = (string) ($entry['status'] ?? '');
        $message = trim((string) ($entry['message'] ?? ''));
        $details = $this->normalizeDetails($entry['details'] ?? null);

        $chips = [];
        $scope = null;
        $meta  = [];
        $errors = $this->extractErrorList($details);

        if ($action === 'inventory_shopify_sale' && isset($details['warnings']) && is_array($details['warnings'])) {
            foreach ($details['warnings'] as $warning) {
                if (is_string($warning) && trim($warning) !== '') {
                    $errors[] = trim($warning);
                }
            }
            $errors = array_values(array_unique($errors));
        }

        if ($details !== []) {
            $sheetName = trim((string) ($details['sheet_name'] ?? ''));

            if ($sheetName !== '') {
                $scope = $this->formatImportSheetLabel($sheetName);
            }

            if (isset($details['job_id']) && (int) $details['job_id'] > 0) {
                $meta[] = ['label' => 'Job ID', 'value' => (string) (int) $details['job_id']];
            }

            if ($sheetName !== '' && $scope !== null) {
                $meta[] = ['label' => 'Scope', 'value' => $scope];
            }

            if (! empty($details['sku'])) {
                $meta[] = ['label' => 'SKU', 'value' => (string) $details['sku']];
            }

            foreach (['rack' => 'Rack', 'bin' => 'Bin'] as $key => $label) {
                if (! empty($details[$key])) {
                    $meta[] = ['label' => $label, 'value' => (string) $details[$key]];
                }
            }

            if (! empty($details['report_filename'])) {
                $meta[] = ['label' => 'CSV', 'value' => (string) $details['report_filename']];
            }
        }

        if (in_array($status, ['completed', 'failed', 'cancelled'], true) && $details !== []) {
            $chips = match ($action) {
                'inventory_shopify_match' => $this->shopifyMatchChips($details),
                'inventory_shopify_qty_sync' => $this->shopifyQtySyncChips($details),
                'inventory_shopify_override' => $this->shopifyOverrideChips($details),
                'inventory_shopify_sale' => $this->shopifySaleChips($details),
                'inventory_qty_sync' => $this->qtySyncChips($details),
                'inventory_shipstation_check' => $this->shipStationChips($details),
                'inventory_import' => $this->importChips($details),
                'inventory_reconcile' => $this->reconcileChips($details),
                'edit_qty' => $this->editChips($details),
                'inventory_delete' => $this->deleteChips($details),
                default => [],
            };
        }

        $summaryText = $message;

        if ($chips !== [] && $scope !== null) {
            $summaryText = $scope;
        } elseif ($chips !== []) {
            $summaryText = '';
        } elseif (mb_strlen($summaryText) > 160) {
            $summaryText = mb_substr($summaryText, 0, 160) . '…';
        }

        if ($action === 'inventory_shopify_sale') {
            if (! empty($details['order_name'])) {
                $meta[] = ['label' => 'Order', 'value' => (string) $details['order_name']];
            }

            if (! empty($details['shopify_order_id'])) {
                $meta[] = ['label' => 'Shopify order ID', 'value' => (string) $details['shopify_order_id']];
            }

            $lines = $details['lines'] ?? null;

            if (is_array($lines)) {
                foreach ($lines as $line) {
                    if (! is_array($line)) {
                        continue;
                    }

                    $sku = trim((string) ($line['sku'] ?? ''));

                    if ($sku === '') {
                        continue;
                    }

                    $sold   = (int) ($line['sold_qty'] ?? 0);
                    $before = $line['lv_before'] ?? null;
                    $after  = $line['lv_after'] ?? null;
                    $lineStatus = (string) ($line['status'] ?? '');

                    if ($before !== null && $after !== null) {
                        $value = sprintf(
                            'LV %s → %s (sold %d)%s',
                            $this->stringifyDetailValue($before),
                            $this->stringifyDetailValue($after),
                            $sold,
                            $lineStatus !== '' && $lineStatus !== 'updated' ? ' [' . $lineStatus . ']' : '',
                        );
                    } else {
                        $value = trim((string) ($line['message'] ?? $lineStatus));
                        if ($value === '') {
                            $value = 'sold ' . $sold;
                        }
                    }

                    $meta[] = ['label' => $sku, 'value' => $value];
                }
            }
        }

        $hasDetails = $message !== ''
            || $errors !== []
            || $meta !== []
            || (isset($details['changes']) && is_array($details['changes']) && $details['changes'] !== []);

        if (isset($details['changes']) && is_array($details['changes']) && $details['changes'] !== []) {
            foreach ($details['changes'] as $change) {
                if (! is_array($change)) {
                    continue;
                }

                $label = (string) ($change['label'] ?? 'Field');
                $from  = $this->stringifyDetailValue($change['from'] ?? null);
                $to    = $this->stringifyDetailValue($change['to'] ?? null);
                $meta[] = ['label' => $label, 'value' => $from . ' → ' . $to];
            }
        }

        return [
            'chips'          => $chips,
            'scope'          => $scope,
            'summary_text'   => $summaryText,
            'detail_message' => $message,
            'errors'         => $errors,
            'meta'           => $meta,
            'has_details'    => $hasDetails,
        ];
    }

    /**
     * @param array<string, mixed> $details
     *
     * @return list<array{label: string, value: string, tone: string}>
     */
    private function shopifyMatchChips(array $details): array
    {
        return array_values(array_filter([
            $this->chip('In Shopify', $details['matched'] ?? null, 'success'),
            $this->chip('Unique SKUs', $details['matched_unique_skus'] ?? null, 'info'),
            $this->chip('Not in Shopify', $details['missing'] ?? null, 'danger'),
            $this->chip('Shopify-only', $details['shopify_skus_not_in_inventory'] ?? null, 'warning'),
            $this->chip('Active products', $details['active_products'] ?? $details['shopify_skus'] ?? null, 'secondary'),
        ]));
    }

    /**
     * @param array<string, mixed> $details
     *
     * @return list<array{label: string, value: string, tone: string}>
     */
    private function shopifyOverrideChips(array $details): array
    {
        $from = array_key_exists('from', $details) && $details['from'] !== null
            ? (string) $details['from']
            : '—';
        $to = array_key_exists('to', $details) && $details['to'] !== null
            ? (string) $details['to']
            : '—';

        return array_values(array_filter([
            $this->chip('Was', $from, 'secondary'),
            $this->chip('Now', $to, $details['to'] === null ? 'warning' : 'info'),
            $this->chip('Rows', $details['updated_rows'] ?? null, 'secondary'),
        ]));
    }

    private function shopifySaleChips(array $details): array
    {
        return array_values(array_filter([
            $this->chip('Order', $details['order_name'] ?? null, 'secondary'),
            $this->chip('Updated', $details['updated'] ?? null, 'success'),
            $this->chip('Missing', $details['missing'] ?? null, 'warning'),
            $this->chip('Failed', $details['failed'] ?? null, 'danger'),
        ]));
    }

    private function shopifyQtySyncChips(array $details): array
    {
        $chips = array_values(array_filter([
            $this->chip('SKUs', $details['candidates'] ?? $details['unique_skus'] ?? null, 'secondary'),
            $this->chip('Updated', $details['updated'] ?? null, 'success'),
            $this->chip('Unchanged', $details['unchanged'] ?? null, 'info'),
            $this->chip('No LV qty', $details['skipped_null_lv'] ?? null, 'warning'),
            $this->chip('Failed', $details['failed'] ?? null, 'danger'),
        ]));

        $errorCount = count($this->extractErrorList($details));

        if ($errorCount > 0 && (int) ($details['failed'] ?? 0) === 0) {
            $chips[] = $this->chip('Errors', $errorCount, 'danger');
        }

        return $chips;
    }

    /**
     * @param array<string, mixed> $details
     *
     * @return list<array{label: string, value: string, tone: string}>
     */
    private function qtySyncChips(array $details): array
    {
        $chips = array_values(array_filter([
            $this->chip('Checked', $details['processed'] ?? null, 'secondary'),
            $this->chip('Updated', $details['updated'] ?? null, 'success'),
            $this->chip('Unchanged', $details['unchanged'] ?? null, 'info'),
            $this->chip('Not in Net32', $details['missing'] ?? null, 'warning'),
        ]));

        $errorCount = count($this->extractErrorList($details));

        if ($errorCount > 0) {
            $chips[] = $this->chip('Errors', $errorCount, 'danger');
        }

        return $chips;
    }

    /**
     * @param array<string, mixed> $details
     *
     * @return list<array{label: string, value: string, tone: string}>
     */
    private function shipStationChips(array $details): array
    {
        $chips = array_values(array_filter([
            $this->chip('Checked', $details['processed'] ?? null, 'secondary'),
            $this->chip('Moved', $details['synced'] ?? null, 'success'),
            $this->chip('Matched', $details['matched'] ?? null, 'info'),
            $this->chip('Mismatch', $details['mismatched'] ?? null, 'warning'),
            $this->chip('Missing', $details['missing'] ?? null, 'danger'),
            $this->chip('Empty loc', $details['empty_location'] ?? null, 'secondary'),
        ]));

        $errorCount = count($this->extractErrorList($details));

        if ($errorCount > 0) {
            $chips[] = $this->chip('Errors', $errorCount, 'danger');
        }

        return $chips;
    }

    /**
     * @param array<string, mixed> $details
     *
     * @return list<array{label: string, value: string, tone: string}>
     */
    private function importChips(array $details): array
    {
        $chips = array_values(array_filter([
            $this->chip('Imported', $details['imported'] ?? null, 'success'),
            $this->chip('Scanned', $details['scanned'] ?? null, 'secondary'),
            $this->chip('Already in DB', $details['skipped'] ?? null, 'info'),
            $this->chip('Not in Net32', $details['ignored'] ?? null, 'warning'),
            $this->chip('Sheets', $details['sheets'] ?? null, 'secondary'),
        ]));

        $errorCount = count($this->extractErrorList($details));

        if ($errorCount > 0) {
            $chips[] = $this->chip('Warnings', $errorCount, 'danger');
        }

        return $chips;
    }

    /**
     * @param array<string, mixed> $details
     *
     * @return list<array{label: string, value: string, tone: string}>
     */
    private function reconcileChips(array $details): array
    {
        $chips = array_values(array_filter([
            $this->chip('Scanned', $details['scanned'] ?? null, 'secondary'),
            $this->chip('Added', $details['added'] ?? null, 'success'),
            $this->chip('Updated', $details['updated'] ?? null, 'info'),
            $this->chip('Removed', $details['removed'] ?? null, 'danger'),
            $this->chip('Unchanged', $details['unchanged'] ?? null, 'secondary'),
            $this->chip('Skipped', $details['ignored'] ?? null, 'warning'),
        ]));

        $errorCount = count($this->extractErrorList($details));

        if ($errorCount > 0) {
            $chips[] = $this->chip('Warnings', $errorCount, 'danger');
        }

        return $chips;
    }

    /**
     * @param array<string, mixed> $details
     *
     * @return list<array{label: string, value: string, tone: string}>
     */
    private function editChips(array $details): array
    {
        $chips = [];

        if (! empty($details['sku'])) {
            $chips[] = $this->chip('SKU', (string) $details['sku'], 'primary');
        }

        $changeCount = isset($details['changes']) && is_array($details['changes'])
            ? count($details['changes'])
            : 0;

        if ($changeCount > 0) {
            $chips[] = $this->chip('Fields', $changeCount, 'info');
        }

        return $chips;
    }

    /**
     * @param array<string, mixed> $details
     *
     * @return list<array{label: string, value: string, tone: string}>
     */
    private function deleteChips(array $details): array
    {
        $chips = [];

        if (! empty($details['sku'])) {
            $chips[] = $this->chip('SKU', (string) $details['sku'], 'danger');
        }

        $location = trim(implode(' / ', array_filter([
            (string) ($details['sheet_name'] ?? ''),
            (string) ($details['rack'] ?? ''),
            (string) ($details['bin'] ?? ''),
        ], static fn (string $part): bool => $part !== '')));

        if ($location !== '') {
            $chips[] = $this->chip('Location', $location, 'secondary');
        }

        return $chips;
    }

    /**
     * @return array{label: string, value: string, tone: string}|null
     */
    private function chip(string $label, mixed $value, string $tone): ?array
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_bool($value)) {
            $display = $value ? 'yes' : 'no';
        } elseif (is_int($value) || (is_string($value) && ctype_digit($value))) {
            $display = number_format((int) $value);
        } else {
            $display = (string) $value;
        }

        return [
            'label' => $label,
            'value' => $display,
            'tone'  => $tone,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function normalizeDetails(mixed $details): array
    {
        if (is_object($details)) {
            $details = json_decode(json_encode($details), true);
        }

        return is_array($details) ? $details : [];
    }

    /**
     * @param array<string, mixed> $details
     *
     * @return list<string>
     */
    private function extractErrorList(array $details): array
    {
        $out = [];

        if (isset($details['error']) && is_scalar($details['error'])) {
            $single = trim((string) $details['error']);

            if ($single !== '') {
                $out[] = $single;
            }
        }

        $errors = $details['errors'] ?? [];

        if (! is_array($errors)) {
            return $out;
        }

        foreach ($errors as $error) {
            if (is_string($error) && trim($error) !== '') {
                $out[] = trim($error);
            } elseif (is_scalar($error)) {
                $out[] = (string) $error;
            }
        }

        return array_values(array_unique($out));
    }

    private function stringifyDetailValue(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '—';
        }

        if (is_bool($value)) {
            return $value ? 'yes' : 'no';
        }

        if (is_scalar($value)) {
            return (string) $value;
        }

        return json_encode($value) ?: '—';
    }

    /**
     * @return array<string, mixed>|null
     */
    private function decodeJsonField(mixed $value): ?array
    {
        if (is_array($value)) {
            return $value;
        }

        if ($value instanceof \stdClass) {
            return (array) $value;
        }

        if (! is_string($value) || $value === '') {
            return null;
        }

        $decoded = json_decode($value, true);

        return is_array($decoded) ? $decoded : null;
    }

    public function logSheetsSyncQueued(): void
    {
        $this->log(
            'sheets_sync',
            'queued',
            'Google Sheets inventory sync started in the background.',
        );
    }
}
