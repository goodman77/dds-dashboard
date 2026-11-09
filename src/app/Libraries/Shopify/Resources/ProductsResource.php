<?php

declare(strict_types=1);

namespace App\Libraries\Shopify\Resources;

use App\Libraries\Shopify\ShopifyClient;

class ProductsResource
{
    public function __construct(private readonly ShopifyClient $client)
    {
    }

    /**
     * Look up one active Shopify variant by SKU (case-insensitive exact match).
     *
     * @return array{sku: string, inventory_item_id: string, variant_id: string, product_id: string, quantity: int|null}|null
     */
    public function findActiveVariantBySku(string $sku): ?array
    {
        $sku = trim($sku);

        if ($sku === '') {
            return null;
        }

        $query = sprintf(
            'sku:%s product_status:active',
            $this->quoteSearchValue($sku),
        );

        $data = $this->client->graphql(
            <<<'GRAPHQL'
            query VariantBySku($query: String!) {
              productVariants(first: 25, query: $query) {
                nodes {
                  id
                  sku
                  inventoryQuantity
                  product {
                    id
                  }
                  inventoryItem {
                    id
                    inventoryLevels(first: 50) {
                      nodes {
                        quantities(names: ["available"]) {
                          name
                          quantity
                        }
                      }
                    }
                  }
                }
              }
            }
            GRAPHQL,
            ['query' => $query],
        );

        $nodes = $data['productVariants']['nodes'] ?? null;

        if (! is_array($nodes)) {
            return null;
        }

        $needle = strtolower($sku);

        foreach ($nodes as $node) {
            if (! is_array($node)) {
                continue;
            }

            $nodeSku = trim((string) ($node['sku'] ?? ''));

            if ($nodeSku === '' || strtolower($nodeSku) !== $needle) {
                continue;
            }

            $inventoryItemId = '';
            $inventoryItem   = $node['inventoryItem'] ?? null;

            if (is_array($inventoryItem) && isset($inventoryItem['id']) && is_string($inventoryItem['id'])) {
                $inventoryItemId = trim($inventoryItem['id']);
            }

            if ($inventoryItemId === '') {
                continue;
            }

            $productId = '';
            $product   = $node['product'] ?? null;

            if (is_array($product) && isset($product['id']) && is_string($product['id'])) {
                $productId = trim($product['id']);
            }

            return [
                'sku'               => $nodeSku,
                'inventory_item_id' => $inventoryItemId,
                'variant_id'        => trim((string) ($node['id'] ?? '')),
                'product_id'        => $productId,
                'quantity'          => $this->resolveVariantQuantity($node),
            ];
        }

        return null;
    }

    /**
     * Fetch active product variants that have a SKU.
     * Matching keys are lowercase SKUs (case-insensitive).
     * Draft and archived products are excluded.
     *
     * @param null|callable(int $fetchedVariants, ?string $message): void $onProgress
     *
     * @return array{
     *     by_sku: array<string, array{sku: string, inventory_item_id: string, variant_id: string, product_id: string, quantity: int|null}>,
     *     active_products: int,
     *     active_skus: int,
     *     variants_fetched: int
     * }
     */
    public function fetchSkuInventoryMap(?callable $onProgress = null): array
    {
        $map          = [];
        $productIds   = [];
        $cursor       = null;
        $variantsSeen = 0;

        do {
            $data = $this->client->graphql(
                <<<'GRAPHQL'
                query ProductVariants($cursor: String) {
                  productVariants(first: 250, after: $cursor, query: "product_status:active") {
                    pageInfo {
                      hasNextPage
                      endCursor
                    }
                    nodes {
                      id
                      sku
                      inventoryQuantity
                      product {
                        id
                      }
                      inventoryItem {
                        id
                        inventoryLevels(first: 50) {
                          nodes {
                            quantities(names: ["available"]) {
                              name
                              quantity
                            }
                          }
                        }
                      }
                    }
                  }
                }
                GRAPHQL,
                ['cursor' => $cursor],
            );

            $connection = $data['productVariants'] ?? null;

            if (! is_array($connection)) {
                break;
            }

            $nodes = $connection['nodes'] ?? [];

            if (is_array($nodes)) {
                foreach ($nodes as $node) {
                    if (! is_array($node)) {
                        continue;
                    }

                    $variantsSeen++;

                    $sku = trim((string) ($node['sku'] ?? ''));

                    if ($sku === '') {
                        continue;
                    }

                    $inventoryItemId = '';
                    $inventoryItem   = $node['inventoryItem'] ?? null;

                    if (is_array($inventoryItem) && isset($inventoryItem['id']) && is_string($inventoryItem['id'])) {
                        $inventoryItemId = trim($inventoryItem['id']);
                    }

                    if ($inventoryItemId === '') {
                        continue;
                    }

                    $productId = '';
                    $product   = $node['product'] ?? null;

                    if (is_array($product) && isset($product['id']) && is_string($product['id'])) {
                        $productId = trim($product['id']);
                    }

                    if ($productId !== '') {
                        $productIds[$productId] = true;
                    }

                    $key = strtolower($sku);
                    $map[$key] = [
                        'sku'               => $sku,
                        'inventory_item_id' => $inventoryItemId,
                        'variant_id'        => trim((string) ($node['id'] ?? '')),
                        'product_id'        => $productId,
                        'quantity'          => $this->resolveVariantQuantity($node),
                    ];
                }
            }

            if ($onProgress !== null) {
                $onProgress(
                    $variantsSeen,
                    sprintf('Fetching active Shopify variants… %d so far', $variantsSeen),
                );
            }

            $pageInfo    = is_array($connection['pageInfo'] ?? null) ? $connection['pageInfo'] : [];
            $hasNextPage = (bool) ($pageInfo['hasNextPage'] ?? false);
            $cursor      = $hasNextPage && isset($pageInfo['endCursor']) && is_string($pageInfo['endCursor'])
                ? $pageInfo['endCursor']
                : null;
        } while ($cursor !== null);

        return [
            'by_sku'            => $map,
            'active_products'   => count($productIds),
            'active_skus'       => count($map),
            'variants_fetched'  => $variantsSeen,
        ];
    }

    private function quoteSearchValue(string $value): string
    {
        // Shopify search: quote values so SKUs with spaces / special chars match.
        $escaped = str_replace(['\\', '"'], ['\\\\', '\\"'], $value);

        return '"' . $escaped . '"';
    }

    /**
     * Prefer summed "available" across inventory levels; fall back to inventoryQuantity.
     *
     * @param array<string, mixed> $node
     */
    private function resolveVariantQuantity(array $node): ?int
    {
        $inventoryItem = $node['inventoryItem'] ?? null;

        if (is_array($inventoryItem)) {
            $levels = $inventoryItem['inventoryLevels']['nodes'] ?? null;

            if (is_array($levels) && $levels !== []) {
                $total     = 0;
                $foundAny  = false;

                foreach ($levels as $level) {
                    if (! is_array($level)) {
                        continue;
                    }

                    $quantities = $level['quantities'] ?? null;

                    if (! is_array($quantities)) {
                        continue;
                    }

                    foreach ($quantities as $quantityRow) {
                        if (! is_array($quantityRow)) {
                            continue;
                        }

                        if (($quantityRow['name'] ?? '') !== 'available') {
                            continue;
                        }

                        if (! array_key_exists('quantity', $quantityRow) || $quantityRow['quantity'] === null) {
                            continue;
                        }

                        $total += (int) $quantityRow['quantity'];
                        $foundAny = true;
                    }
                }

                if ($foundAny) {
                    return $total;
                }
            }
        }

        if (array_key_exists('inventoryQuantity', $node) && $node['inventoryQuantity'] !== null) {
            return (int) $node['inventoryQuantity'];
        }

        return null;
    }
}
