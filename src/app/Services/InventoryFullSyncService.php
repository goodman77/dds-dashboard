<?php

declare(strict_types=1);

namespace App\Services;

use CodeIgniter\CLI\CLI;

class InventoryFullSyncService
{
    public function __construct(
        private readonly InventoryReconcileFromSheetsService $reconcile,
        private readonly InventoryQuantitySyncService $qtySync,
        private readonly InventoryShipStationCheckService $shipStationCheck,
    ) {
    }

    /**
     * @return array{
     *     sheet_scope: string|null,
     *     reconcile: array<string, mixed>,
     *     net32?: array<string, mixed>,
     *     shipstation?: array<string, mixed>
     * }
     */
    public function syncFromGoogleSheets(
        ?string $onlySheet = null,
        ?float $net32DelaySeconds = null,
        ?float $shipStationDelaySeconds = null,
        bool $dryRun = false,
        bool $verbose = true,
        bool $runNet32 = false,
        bool $runShipStation = false,
    ): array {
        $showProgress = $verbose && is_cli();
        $onlySheet    = $onlySheet !== null && $onlySheet !== '' ? trim($onlySheet) : null;

        $scope     = $onlySheet ?? InventoryQuantitySyncService::ALL_SHEETS;
        $preloaded = null;

        // All-sheets + Net32: download catalogs first, reuse for reconcile + apply.
        if ($runNet32 && ! $dryRun && $scope === InventoryQuantitySyncService::ALL_SHEETS) {
            if ($showProgress) {
                CLI::newLine();
                CLI::write('=== Phase 1: Download Net32 catalogs ===', 'cyan');
                CLI::newLine();
            }

            $preloaded = service('inventoryQuantityCheck')->downloadConfiguredStoreCatalogs(
                static function (string $message) use ($showProgress): void {
                    if ($showProgress) {
                        CLI::write($message, 'yellow');
                    }
                },
                null,
                $net32DelaySeconds,
            );

            if (! empty($preloaded['cancelled'])) {
                return [
                    'sheet_scope' => $onlySheet,
                    'net32'       => $preloaded,
                ];
            }
        }

        if ($showProgress) {
            CLI::newLine();
            CLI::write(
                $preloaded !== null
                    ? '=== Phase 2: Google Sheets reconcile ==='
                    : '=== Phase 1: Google Sheets reconcile ===',
                'cyan',
            );
            CLI::newLine();
        }

        $reconcileResult = $this->reconcile->reconcileFromGoogleSheets(
            $onlySheet,
            $net32DelaySeconds,
            $dryRun,
            $verbose,
            true,
            null,
            false,
            is_array($preloaded['catalogs'] ?? null) ? $preloaded['catalogs'] : null,
            is_array($preloaded['downloaded'] ?? null) ? $preloaded['downloaded'] : null,
            is_array($preloaded['store_stats'] ?? null) ? $preloaded['store_stats'] : null,
        );

        $result = [
            'sheet_scope' => $onlySheet,
            'reconcile'   => $reconcileResult,
        ];

        if ($dryRun || (! $runNet32 && ! $runShipStation)) {
            return $result;
        }

        if ($runNet32) {
            if ($showProgress) {
                CLI::newLine();
                CLI::write(
                    $preloaded !== null
                        ? '=== Phase 3: Apply Net32 catalog quantities ==='
                        : '=== Phase 2: Net32 quantity sync ===',
                    'cyan',
                );
                CLI::newLine();
            }

            $net32Result = $scope === InventoryQuantitySyncService::ALL_SHEETS
                ? $this->qtySync->syncAllFromNet32($net32DelaySeconds, $verbose, null, null, null, false, $preloaded)
                : $this->qtySync->syncSheetFromNet32($scope, $net32DelaySeconds, $verbose);

            service('activityLog')->logInventoryQtySyncResult($net32Result);
            $result['net32'] = $net32Result;
        }

        if ($runShipStation) {
            if ($showProgress) {
                CLI::newLine();
                CLI::write(
                    $preloaded !== null
                        ? '=== Phase 4: ShipStation location check ==='
                        : '=== Phase 3: ShipStation location check ===',
                    'cyan',
                );
                CLI::newLine();
            }

            $shipStationResult = $scope === InventoryShipStationCheckService::ALL_SHEETS
                ? $this->shipStationCheck->checkAll($shipStationDelaySeconds, $verbose)
                : $this->shipStationCheck->checkSheet($scope, $shipStationDelaySeconds, $verbose);

            service('activityLog')->logInventoryShipStationCheckResult($shipStationResult);
            $result['shipstation'] = $shipStationResult;
        }

        return $result;
    }
}
