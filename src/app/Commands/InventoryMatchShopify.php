<?php

declare(strict_types=1);

namespace App\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

class InventoryMatchShopify extends BaseCommand
{
    protected $group       = 'Inventory';
    protected $name        = 'inventory:match-shopify';
    protected $description = 'Match inventory SKUs to active Shopify products (case-insensitive).';
    protected $usage       = 'inventory:match-shopify [--job-id n] [options]';
    protected $options     = [
        '--job-id' => 'Run a queued Shopify match job by ID.',
        '--quiet'  => 'Only print the summary line.',
    ];

    public function run(array $params)
    {
        $jobId = CLI::getOption('job-id');

        if (is_string($jobId) && $jobId !== '') {
            try {
                service('inventoryShopifyMatchJob')->run((int) $jobId);
            } catch (\Throwable $exception) {
                CLI::error($exception->getMessage());
            }

            return;
        }

        $verbose = CLI::getOption('quiet') === null;

        try {
            $result = service('inventoryShopifyMatch')->matchAll($verbose, null, 'cli-' . date('Ymd-His'));
            service('activityLog')->logInventoryShopifyMatchResult($result, 'completed');
        } catch (\Throwable $exception) {
            CLI::error($exception->getMessage());

            return;
        }

        CLI::write(sprintf(
            'Shopify match complete: %d active product(s), %d active SKU(s), %d inventory rows matched (%d unique), %d not in Shopify, %d Shopify SKUs missing from inventory.',
            $result['active_products'],
            $result['active_skus'],
            $result['matched'],
            $result['matched_unique_skus'],
            $result['missing'],
            $result['shopify_skus_not_in_inventory'],
        ), 'green');
    }
}
