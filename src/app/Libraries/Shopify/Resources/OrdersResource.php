<?php

declare(strict_types=1);

namespace App\Libraries\Shopify\Resources;

use App\Libraries\Shopify\Exceptions\ShopifyApiException;
use App\Libraries\Shopify\ShopifyClient;

/**
 * Fetch Shopify orders and normalize them to webhook-like payloads.
 */
class OrdersResource
{
    public function __construct(private readonly ShopifyClient $client)
    {
    }

    /**
     * @return array{id: int, name: string, line_items: list<array{sku: string, quantity: int}>}
     */
    public function fetchForReplay(string $orderRef): array
    {
        $orderRef = trim($orderRef);

        if ($orderRef === '') {
            throw new ShopifyApiException('Order reference is empty.', 400);
        }

        // Short numbers (e.g. 1484) are almost always the order name (#1484).
        // Long numeric ids are Shopify legacy resource ids.
        if (ctype_digit($orderRef) && strlen($orderRef) >= 10) {
            return $this->fetchByLegacyId((int) $orderRef);
        }

        try {
            return $this->fetchByName($orderRef);
        } catch (ShopifyApiException $exception) {
            if (ctype_digit($orderRef) && $exception->getCode() === 404) {
                return $this->fetchByLegacyId((int) $orderRef);
            }

            throw $exception;
        }
    }

    /**
     * @return array{id: int, name: string, line_items: list<array{sku: string, quantity: int}>}
     */
    public function fetchByLegacyId(int $orderId): array
    {
        if ($orderId <= 0) {
            throw new ShopifyApiException('Invalid Shopify order id.', 400);
        }

        $gid = 'gid://shopify/Order/' . $orderId;

        $data = $this->client->graphql(
            <<<'GRAPHQL'
            query OrderById($id: ID!) {
              order(id: $id) {
                id
                name
                legacyResourceId
                lineItems(first: 250) {
                  nodes {
                    sku
                    quantity
                  }
                }
              }
            }
            GRAPHQL,
            ['id' => $gid],
        );

        $order = $data['order'] ?? null;

        if (! is_array($order)) {
            throw new ShopifyApiException(
                sprintf('Shopify order id %d was not found.', $orderId),
                404,
            );
        }

        return $this->normalizeOrder($order);
    }

    /**
     * Accepts "#1484", "1484", or "Order 1484".
     *
     * @return array{id: int, name: string, line_items: list<array{sku: string, quantity: int}>}
     */
    public function fetchByName(string $name): array
    {
        $name = trim($name);
        $name = preg_replace('/^order\s+/i', '', $name) ?? $name;
        $name = ltrim($name, '#');
        $name = trim($name);

        if ($name === '') {
            throw new ShopifyApiException('Order name is empty.', 400);
        }

        // If they pass a pure number as name lookup (e.g. spark arg 1484),
        // try name:#1484 first; callers that want legacy id use fetchByLegacyId.
        $query = 'name:#' . $name;

        $data = $this->client->graphql(
            <<<'GRAPHQL'
            query OrderByName($query: String!) {
              orders(first: 5, query: $query) {
                nodes {
                  id
                  name
                  legacyResourceId
                  lineItems(first: 250) {
                    nodes {
                      sku
                      quantity
                    }
                  }
                }
              }
            }
            GRAPHQL,
            ['query' => $query],
        );

        $nodes = $data['orders']['nodes'] ?? null;

        if (! is_array($nodes) || $nodes === []) {
            throw new ShopifyApiException(
                sprintf('Shopify order #%s was not found.', $name),
                404,
            );
        }

        $exact = null;

        foreach ($nodes as $node) {
            if (! is_array($node)) {
                continue;
            }

            $nodeName = ltrim(trim((string) ($node['name'] ?? '')), '#');

            if (strcasecmp($nodeName, $name) === 0) {
                $exact = $node;
                break;
            }
        }

        if ($exact === null) {
            $first = $nodes[0];

            if (! is_array($first)) {
                throw new ShopifyApiException(
                    sprintf('Shopify order #%s was not found.', $name),
                    404,
                );
            }

            $exact = $first;
        }

        return $this->normalizeOrder($exact);
    }

    /**
     * @param array<string, mixed> $order
     *
     * @return array{id: int, name: string, line_items: list<array{sku: string, quantity: int}>}
     */
    private function normalizeOrder(array $order): array
    {
        $legacyId = (int) ($order['legacyResourceId'] ?? 0);

        if ($legacyId <= 0) {
            $gid = (string) ($order['id'] ?? '');

            if (preg_match('#/Order/(\d+)$#', $gid, $matches) === 1) {
                $legacyId = (int) $matches[1];
            }
        }

        if ($legacyId <= 0) {
            throw new ShopifyApiException('Shopify order response missing id.', 502, $order);
        }

        $name = trim((string) ($order['name'] ?? ''));

        if ($name === '') {
            $name = '#' . $legacyId;
        }

        $lineItems = [];
        $nodes     = $order['lineItems']['nodes'] ?? [];

        if (is_array($nodes)) {
            foreach ($nodes as $node) {
                if (! is_array($node)) {
                    continue;
                }

                $sku = trim((string) ($node['sku'] ?? ''));
                $qty = max(0, (int) ($node['quantity'] ?? 0));

                if ($sku === '' || $qty <= 0) {
                    continue;
                }

                $lineItems[] = [
                    'sku'      => $sku,
                    'quantity' => $qty,
                ];
            }
        }

        return [
            'id'         => $legacyId,
            'name'       => $name,
            'line_items' => $lineItems,
        ];
    }
}
