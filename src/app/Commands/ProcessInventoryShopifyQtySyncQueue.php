<?php

declare(strict_types=1);

namespace App\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

class ProcessInventoryShopifyQtySyncQueue extends BaseCommand
{
    protected $group       = 'Inventory';
    protected $name        = 'inventory:process-shopify-qty-sync-queue';
    protected $description = 'Process the next queued Shopify qty sync job (for cron on shared hosting).';
    protected $usage       = 'inventory:process-shopify-qty-sync-queue [options]';
    protected $options     = [
        '--quiet' => 'Only print output when a job runs or fails.',
    ];

    public function run(array $params)
    {
        $result  = service('inventoryShopifyQtySyncJob')->processQueue();
        $verbose = CLI::getOption('quiet') === null;

        if (! $verbose && in_array($result['action'], ['idle', 'busy'], true)) {
            return;
        }

        $color = match ($result['action']) {
            'completed', 'started' => 'green',
            'failed'               => 'red',
            'busy'                 => 'yellow',
            default                => 'white',
        };

        CLI::write($result['message'], $color);
    }
}
