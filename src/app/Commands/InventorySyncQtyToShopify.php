<?php

declare(strict_types=1);

namespace App\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

class InventorySyncQtyToShopify extends BaseCommand
{
    protected $group       = 'Inventory';
    protected $name        = 'inventory:sync-qty-to-shopify';
    protected $description = 'Push LV quantities to Shopify for matched inventory SKUs.';
    protected $usage       = 'inventory:sync-qty-to-shopify [--job-id n] [options]';
    protected $options     = [
        '--job-id' => 'Run a queued Shopify qty sync job by ID.',
        '--quiet'  => 'Only print the summary line.',
    ];

    public function run(array $params)
    {
        $jobId = CLI::getOption('job-id');

        if (is_string($jobId) && $jobId !== '') {
            try {
                service('inventoryShopifyQtySyncJob')->run((int) $jobId);
            } catch (\Throwable $exception) {
                CLI::error($exception->getMessage());
            }

            return;
        }

        $verbose = CLI::getOption('quiet') === null;

        try {
            $result = service('inventoryShopifyQtySync')->syncAll($verbose, null, 'cli-' . date('Ymd-His'));
            $status = ((int) ($result['failed'] ?? 0) > 0 && (int) ($result['updated'] ?? 0) === 0)
                ? 'failed'
                : 'completed';
            service('activityLog')->logInventoryShopifyQtySyncResult($result, $status);
        } catch (\Throwable $exception) {
            CLI::error($exception->getMessage());

            return;
        }

        CLI::write(sprintf(
            'Shopify qty sync complete: %d candidate SKU(s), updated %d, unchanged %d, no LV qty %d, failed %d.',
            $result['candidates'],
            $result['updated'],
            $result['unchanged'],
            $result['skipped_null_lv'],
            $result['failed'],
        ), ((int) $result['failed'] > 0) ? 'yellow' : 'green');
    }
}
