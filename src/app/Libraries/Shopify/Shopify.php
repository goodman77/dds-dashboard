<?php

declare(strict_types=1);

namespace App\Libraries\Shopify;

use App\Libraries\Shopify\Resources\InventoryResource;
use App\Libraries\Shopify\Resources\ProductsResource;

/**
 * Shopify Admin API client facade.
 */
class Shopify
{
    private ?ProductsResource $products = null;

    private ?InventoryResource $inventory = null;

    public function __construct(
        private readonly ShopifyClient $client,
        private readonly \Config\Shopify $config,
    ) {
    }

    public function products(): ProductsResource
    {
        return $this->products ??= new ProductsResource($this->client);
    }

    public function inventory(): InventoryResource
    {
        return $this->inventory ??= new InventoryResource($this->client);
    }

    public function client(): ShopifyClient
    {
        return $this->client;
    }

    public function config(): \Config\Shopify
    {
        return $this->config;
    }
}
