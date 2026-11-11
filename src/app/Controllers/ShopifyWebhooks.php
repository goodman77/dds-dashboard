<?php

declare(strict_types=1);

namespace App\Controllers;

use CodeIgniter\HTTP\ResponseInterface;

/**
 * Public Shopify webhook receiver (no login). Verified via HMAC.
 */
class ShopifyWebhooks extends BaseController
{
    public function orders(): ResponseInterface
    {
        $rawBody = $this->request->getBody() ?? '';
        $hmac    = (string) $this->request->getHeaderLine('X-Shopify-Hmac-Sha256');
        $topic   = trim((string) $this->request->getHeaderLine('X-Shopify-Topic'));
        $shop    = trim((string) $this->request->getHeaderLine('X-Shopify-Shop-Domain'));

        if (! $this->verifyHmac($rawBody, $hmac)) {
            log_message('warning', 'Shopify webhook HMAC failed for topic {topic} shop {shop}', [
                'topic' => $topic,
                'shop'  => $shop,
            ]);

            return $this->response->setStatusCode(401)->setJSON([
                'ok'      => false,
                'message' => 'Invalid webhook signature.',
            ]);
        }

        $payload = json_decode($rawBody, true);

        if (! is_array($payload)) {
            return $this->response->setStatusCode(400)->setJSON([
                'ok'      => false,
                'message' => 'Invalid JSON payload.',
            ]);
        }

        // Accept paid / create / updated-paid style topics; ignore others politely.
        $normalizedTopic = $topic !== '' ? $topic : 'orders/paid';

        if (! in_array($normalizedTopic, ['orders/paid', 'orders/create', 'orders/updated'], true)) {
            return $this->response->setJSON([
                'ok'      => true,
                'ignored' => true,
                'message' => 'Topic not handled: ' . $normalizedTopic,
            ]);
        }

        // For orders/updated, only process when financial status is paid.
        if ($normalizedTopic === 'orders/updated') {
            $financial = strtolower(trim((string) ($payload['financial_status'] ?? '')));

            if (! in_array($financial, ['paid', 'partially_paid'], true)) {
                return $this->response->setJSON([
                    'ok'      => true,
                    'ignored' => true,
                    'message' => 'Order not paid yet.',
                ]);
            }
        }

        // Treat create the same as paid only when already paid (some shops mark paid at create).
        if ($normalizedTopic === 'orders/create') {
            $financial = strtolower(trim((string) ($payload['financial_status'] ?? '')));

            if (! in_array($financial, ['paid', 'partially_paid'], true)) {
                return $this->response->setJSON([
                    'ok'      => true,
                    'ignored' => true,
                    'message' => 'Order create ignored until paid.',
                ]);
            }
        }

        // Normalize all paid-sale events to one topic so create+paid don't double-deduct.
        $result = service('inventoryShopifyOrderSync')->processPaidOrder($payload, 'orders/paid');

        return $this->response->setJSON([
            'ok'        => (bool) ($result['ok'] ?? false),
            'duplicate' => (bool) ($result['duplicate'] ?? false),
            'status'    => (string) ($result['status'] ?? ''),
            'message'   => (string) ($result['message'] ?? ''),
            'event_id'  => $result['event_id'] ?? null,
        ]);
    }

    private function verifyHmac(string $rawBody, string $hmacHeader): bool
    {
        $hmacHeader = trim($hmacHeader);

        if ($hmacHeader === '' || $rawBody === '') {
            return false;
        }

        $config = config('Shopify');
        $secret = trim((string) ($config->webhookSecret ?: $config->clientSecret));

        if ($secret === '') {
            log_message('error', 'Shopify webhook secret is not configured (shopify.webhookSecret / clientSecret).');

            return false;
        }

        $digest = base64_encode(hash_hmac('sha256', $rawBody, $secret, true));

        return hash_equals($digest, $hmacHeader);
    }
}
