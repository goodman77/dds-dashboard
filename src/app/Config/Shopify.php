<?php

declare(strict_types=1);

namespace Config;

use CodeIgniter\Config\BaseConfig;

class Shopify extends BaseConfig
{
    /**
     * Shop hostname, e.g. your-store.myshopify.com (no https://).
     */
    public string $shop = '';

    /**
     * Custom app Client ID (used with client credentials grant).
     */
    public string $clientId = '';

    /**
     * Custom app Client Secret (used with client credentials grant).
     */
    public string $clientSecret = '';

    /**
     * Optional static Admin API access token. When set, client credentials are skipped.
     */
    public string $accessToken = '';

    /**
     * Admin API version segment, e.g. 2025-10.
     */
    public string $apiVersion = '2025-10';

    /**
     * Shopify Location GID or numeric ID used when setting inventory quantities.
     * Example: gid://shopify/Location/123456789 or 123456789.
     * When empty, the first active location is used automatically.
     */
    public string $locationId = '';

    /**
     * Request timeout in seconds.
     */
    public int $timeout = 30;

    /**
     * Shopify webhook HMAC secret. Defaults to clientSecret when empty
     * (custom apps often use the same shared secret for webhooks).
     */
    public string $webhookSecret = '';
}
