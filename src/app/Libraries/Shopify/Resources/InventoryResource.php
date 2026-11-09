<?php

declare(strict_types=1);

namespace App\Libraries\Shopify\Resources;

use App\Libraries\Shopify\Exceptions\ShopifyApiException;
use App\Libraries\Shopify\ShopifyClient;

class InventoryResource
{
    private const SET_BATCH_SIZE = 50;

    public function __construct(private readonly ShopifyClient $client)
    {
    }

    /**
     * Resolve the location GID used for inventory quantity writes.
     * Prefers an explicit config value; otherwise uses the first active location.
     */
    public function resolveLocationId(?string $configuredLocationId = null): string
    {
        $configured = trim((string) $configuredLocationId);

        if ($configured !== '') {
            return $this->normalizeLocationGid($configured);
        }

        $data = $this->client->graphql(
            <<<'GRAPHQL'
            query ActiveLocations {
              locations(first: 25, includeInactive: false) {
                nodes {
                  id
                  name
                  isActive
                }
              }
            }
            GRAPHQL,
        );

        $nodes = $data['locations']['nodes'] ?? null;

        if (! is_array($nodes) || $nodes === []) {
            throw new ShopifyApiException('No active Shopify locations were found to set inventory quantities.');
        }

        foreach ($nodes as $node) {
            if (! is_array($node)) {
                continue;
            }

            $id = trim((string) ($node['id'] ?? ''));

            if ($id !== '' && ($node['isActive'] ?? true)) {
                return $id;
            }
        }

        throw new ShopifyApiException('No active Shopify locations were found to set inventory quantities.');
    }

    /**
     * Set available on-hand quantities for inventory items at one location.
     *
     * @param list<array{inventory_item_id: string, quantity: int}> $items
     *
     * @return array{
     *     updated: int,
     *     failed: int,
     *     errors: list<string>,
     *     results: list<array{inventory_item_id: string, quantity: int, ok: bool, error: string|null}>
     * }
     */
    public function setAvailableQuantities(string $locationId, array $items): array
    {
        $locationId = $this->normalizeLocationGid($locationId);
        $updated    = 0;
        $failed     = 0;
        $errors     = [];
        $results    = [];

        $chunks = array_chunk(array_values($items), self::SET_BATCH_SIZE);

        foreach ($chunks as $chunk) {
            $quantities = [];

            foreach ($chunk as $item) {
                $inventoryItemId = $this->normalizeInventoryItemGid((string) ($item['inventory_item_id'] ?? ''));
                $quantity        = max(0, (int) ($item['quantity'] ?? 0));

                if ($inventoryItemId === '') {
                    $failed++;
                    $results[] = [
                        'inventory_item_id' => (string) ($item['inventory_item_id'] ?? ''),
                        'quantity'          => $quantity,
                        'ok'                => false,
                        'error'             => 'Missing Shopify inventory item ID',
                    ];

                    continue;
                }

                $quantities[] = [
                    'inventoryItemId' => $inventoryItemId,
                    'locationId'      => $locationId,
                    'quantity'        => $quantity,
                ];
            }

            if ($quantities === []) {
                continue;
            }

            try {
                $data = $this->client->graphql(
                    <<<'GRAPHQL'
                    mutation InventorySetQuantities($input: InventorySetQuantitiesInput!) {
                      inventorySetQuantities(input: $input) {
                        userErrors {
                          field
                          message
                          code
                        }
                        inventoryAdjustmentGroup {
                          createdAt
                        }
                      }
                    }
                    GRAPHQL,
                    [
                        'input' => [
                            'name'                  => 'available',
                            'reason'                => 'correction',
                            'ignoreCompareQuantity' => true,
                            'quantities'            => $quantities,
                        ],
                    ],
                );
            } catch (ShopifyApiException $exception) {
                foreach ($quantities as $quantityRow) {
                    $failed++;
                    $message  = $exception->getMessage();
                    $errors[] = $message;
                    $results[] = [
                        'inventory_item_id' => (string) $quantityRow['inventoryItemId'],
                        'quantity'          => (int) $quantityRow['quantity'],
                        'ok'                => false,
                        'error'             => $message,
                    ];
                }

                continue;
            }

            $payload    = is_array($data['inventorySetQuantities'] ?? null) ? $data['inventorySetQuantities'] : [];
            $userErrors = is_array($payload['userErrors'] ?? null) ? $payload['userErrors'] : [];

            if ($userErrors !== []) {
                $batchMessage = $this->formatUserErrors($userErrors);
                $errors[]     = $batchMessage;

                foreach ($quantities as $quantityRow) {
                    $failed++;
                    $results[] = [
                        'inventory_item_id' => (string) $quantityRow['inventoryItemId'],
                        'quantity'          => (int) $quantityRow['quantity'],
                        'ok'                => false,
                        'error'             => $batchMessage,
                    ];
                }

                continue;
            }

            foreach ($quantities as $quantityRow) {
                $updated++;
                $results[] = [
                    'inventory_item_id' => (string) $quantityRow['inventoryItemId'],
                    'quantity'          => (int) $quantityRow['quantity'],
                    'ok'                => true,
                    'error'             => null,
                ];
            }
        }

        return [
            'updated' => $updated,
            'failed'  => $failed,
            'errors'  => array_values(array_unique($errors)),
            'results' => $results,
        ];
    }

    private function normalizeLocationGid(string $value): string
    {
        $value = trim($value);

        if ($value === '') {
            return '';
        }

        if (str_starts_with($value, 'gid://shopify/Location/')) {
            return $value;
        }

        if (ctype_digit($value)) {
            return 'gid://shopify/Location/' . $value;
        }

        return $value;
    }

    private function normalizeInventoryItemGid(string $value): string
    {
        $value = trim($value);

        if ($value === '') {
            return '';
        }

        if (str_starts_with($value, 'gid://shopify/InventoryItem/')) {
            return $value;
        }

        if (ctype_digit($value)) {
            return 'gid://shopify/InventoryItem/' . $value;
        }

        return $value;
    }

    /**
     * @param list<mixed> $userErrors
     */
    private function formatUserErrors(array $userErrors): string
    {
        $messages = [];

        foreach ($userErrors as $error) {
            if (! is_array($error)) {
                continue;
            }

            $message = trim((string) ($error['message'] ?? ''));

            if ($message !== '') {
                $messages[] = $message;
            }
        }

        return $messages !== []
            ? implode(' ', $messages)
            : 'Shopify inventorySetQuantities returned user errors.';
    }
}
