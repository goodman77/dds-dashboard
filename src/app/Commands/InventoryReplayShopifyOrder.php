<?php

declare(strict_types=1);

namespace App\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

/**
 * Re-fetch a Shopify order via API and re-run inventory sale processing.
 *
 * Use after a failed webhook (Shopify admin webhooks cannot be resent).
 */
class InventoryReplayShopifyOrder extends BaseCommand
{
    protected $group       = 'Inventory';
    protected $name        = 'inventory:replay-shopify-order';
    protected $description = 'Reprocess a Shopify paid order (or all failed events) after a webhook failure.';
    protected $usage       = 'inventory:replay-shopify-order [order] [--failed] [--force] [--limit n]';
    protected $arguments   = [
        'order' => 'Order name/number (1484 or #1484) or long Shopify order id.',
    ];
    protected $options     = [
        '--failed' => 'Replay all failed shopify_order_events (newest first).',
        '--force'  => 'Allow replaying an already-completed order (will deduct again).',
        '--limit'  => 'Max failed events to replay with --failed (default 50).',
    ];

    public function run(array $params)
    {
        $failed = CLI::getOption('failed') !== null;
        $force  = CLI::getOption('force') !== null;
        $limit  = CLI::getOption('limit');
        $limitN = is_string($limit) && ctype_digit($limit) ? (int) $limit : 50;

        $orderArg = $params[0] ?? CLI::getOption('order');
        $orderArg = is_string($orderArg) ? trim($orderArg) : '';

        if (! $failed && $orderArg === '') {
            CLI::error('Pass an order (e.g. 1484) or use --failed.');
            CLI::write('Examples:', 'yellow');
            CLI::write('  php spark inventory:replay-shopify-order 1484');
            CLI::write('  php spark inventory:replay-shopify-order --failed');

            return;
        }

        $service = service('inventoryShopifyOrderSync');

        if ($failed) {
            CLI::write(sprintf('Replaying up to %d failed Shopify order event(s)…', $limitN), 'yellow');

            try {
                $results = $service->replayFailed($limitN);
            } catch (\Throwable $exception) {
                CLI::error($exception->getMessage());

                return;
            }

            if ($results === []) {
                CLI::write('No failed Shopify order events found.', 'green');

                return;
            }

            $ok = 0;
            $bad = 0;

            foreach ($results as $entry) {
                $result  = $entry['result'];
                $success = (bool) ($result['ok'] ?? false) && ($result['status'] ?? '') !== 'failed';
                $color   = $success ? 'green' : 'red';

                if ($success) {
                    $ok++;
                } else {
                    $bad++;
                }

                CLI::write(sprintf(
                    '%s → %s: %s',
                    (string) $entry['order'],
                    (string) ($result['status'] ?? 'unknown'),
                    (string) ($result['message'] ?? ''),
                ), $color);
            }

            CLI::write(sprintf('Done. Succeeded: %d, failed: %d.', $ok, $bad), $bad > 0 ? 'yellow' : 'green');

            return;
        }

        CLI::write(sprintf('Replaying Shopify order %s…', $orderArg), 'yellow');

        try {
            $result = $service->replayOrder($orderArg, $force);
        } catch (\Throwable $exception) {
            CLI::error($exception->getMessage());

            return;
        }

        $success = (bool) ($result['ok'] ?? false) && ($result['status'] ?? '') !== 'failed';
        CLI::write(sprintf(
            '%s: %s',
            (string) ($result['status'] ?? 'unknown'),
            (string) ($result['message'] ?? ''),
        ), $success ? 'green' : 'red');

        if (! empty($result['warnings']) && is_array($result['warnings'])) {
            foreach ($result['warnings'] as $warning) {
                CLI::write('  - ' . (string) $warning, 'yellow');
            }
        }
    }
}
