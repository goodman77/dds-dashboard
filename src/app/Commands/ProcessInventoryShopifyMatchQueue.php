<?php

declare(strict_types=1);

namespace App\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

class ProcessInventoryShopifyMatchQueue extends BaseCommand
{
    protected $group       = 'Inventory';
    protected $name        = 'inventory:process-shopify-match-queue';
    protected $description = 'Process the next queued Shopify match job (for cron on shared hosting).';
    protected $usage       = 'inventory:process-shopify-match-queue [options]';
    protected $options     = [
        '--quiet' => 'Only print output when a job runs or fails.',
    ];

    public function run(array $params)
    {
        $result  = service('inventoryShopifyMatchJob')->processQueue();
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
