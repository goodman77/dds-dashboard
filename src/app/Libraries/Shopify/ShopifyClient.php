<?php

declare(strict_types=1);

namespace App\Libraries\Shopify;

use App\Libraries\Shopify\Exceptions\ShopifyApiException;
use Config\Shopify as ShopifyConfig;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Exception\RequestException;
use Psr\Http\Message\ResponseInterface;

class ShopifyClient
{
    private const TOKEN_CACHE_KEY = 'shopify_access_token_v1';

    private ?Client $http = null;

    public function __construct(private readonly ShopifyConfig $config)
    {
    }

    /**
     * Run a GraphQL Admin API query/mutation.
     *
     * @param array<string, mixed> $variables
     *
     * @return array<string, mixed>
     */
    public function graphql(string $query, array $variables = []): array
    {
        $payload = ['query' => $query];

        if ($variables !== []) {
            $payload['variables'] = $variables;
        }

        $decoded = $this->request('POST', $this->graphqlPath(), [
            'json' => $payload,
        ]);

        if (! is_array($decoded)) {
            throw new ShopifyApiException('Shopify GraphQL returned an empty response.', 502);
        }

        if (! empty($decoded['errors']) && is_array($decoded['errors'])) {
            $messages = [];

            foreach ($decoded['errors'] as $error) {
                if (is_array($error) && isset($error['message']) && is_string($error['message'])) {
                    $messages[] = $error['message'];
                }
            }

            throw new ShopifyApiException(
                $messages !== [] ? implode(' ', $messages) : 'Shopify GraphQL returned errors.',
                502,
                $decoded,
            );
        }

        $data = $decoded['data'] ?? null;

        if (! is_array($data)) {
            throw new ShopifyApiException('Shopify GraphQL response missing data.', 502, $decoded);
        }

        return $data;
    }

    /**
     * @param array<string, mixed> $options
     *
     * @return array<string, mixed>|list<mixed>|null
     */
    public function request(string $method, string $uri, array $options = []): array|null
    {
        $this->assertConfigured();

        $options['headers'] = array_merge(
            [
                'Accept'                 => 'application/json',
                'Content-Type'           => 'application/json',
                'X-Shopify-Access-Token' => $this->resolveAccessToken(),
            ],
            $options['headers'] ?? [],
        );

        try {
            $response = $this->http()->request($method, ltrim($uri, '/'), $options);

            return $this->decodeResponse($response);
        } catch (RequestException $exception) {
            throw $this->buildException($exception);
        } catch (GuzzleException $exception) {
            throw new ShopifyApiException($exception->getMessage(), 0, null, $exception);
        }
    }

    public function shopHost(): string
    {
        $shop = strtolower(trim($this->config->shop));
        $shop = preg_replace('#^https?://#', '', $shop) ?? $shop;
        $shop = rtrim($shop, '/');

        if ($shop === '') {
            throw new ShopifyApiException(
                'Shopify shop is not configured. Set shopify.shop in your .env file.',
                500,
            );
        }

        if (! str_contains($shop, '.')) {
            $shop .= '.myshopify.com';
        }

        return $shop;
    }

    private function graphqlPath(): string
    {
        $version = trim($this->config->apiVersion);

        if ($version === '') {
            $version = '2025-10';
        }

        return 'admin/api/' . $version . '/graphql.json';
    }

    private function resolveAccessToken(): string
    {
        $static = trim($this->config->accessToken);

        if ($static !== '') {
            return $static;
        }

        $cached = cache()->get(self::TOKEN_CACHE_KEY);

        if (is_array($cached) && isset($cached['token']) && is_string($cached['token']) && $cached['token'] !== '') {
            return $cached['token'];
        }

        return $this->fetchClientCredentialsToken();
    }

    private function fetchClientCredentialsToken(): string
    {
        $clientId     = trim($this->config->clientId);
        $clientSecret = trim($this->config->clientSecret);

        if ($clientId === '' || $clientSecret === '') {
            throw new ShopifyApiException(
                'Shopify credentials are not configured. Set shopify.clientId and shopify.clientSecret (or shopify.accessToken) in .env.',
                500,
            );
        }

        $tokenClient = new Client([
            'base_uri' => 'https://' . $this->shopHost() . '/',
            'timeout'  => $this->config->timeout,
        ]);

        try {
            $response = $tokenClient->request('POST', 'admin/oauth/access_token', [
                'headers' => [
                    'Accept'       => 'application/json',
                    'Content-Type' => 'application/x-www-form-urlencoded',
                ],
                'form_params' => [
                    'grant_type'    => 'client_credentials',
                    'client_id'     => $clientId,
                    'client_secret' => $clientSecret,
                ],
            ]);
        } catch (RequestException $exception) {
            throw $this->buildException($exception);
        } catch (GuzzleException $exception) {
            throw new ShopifyApiException($exception->getMessage(), 0, null, $exception);
        }

        $decoded = $this->decodeResponse($response);
        $token   = is_array($decoded) && isset($decoded['access_token']) && is_string($decoded['access_token'])
            ? trim($decoded['access_token'])
            : '';

        if ($token === '') {
            throw new ShopifyApiException(
                'Shopify client credentials response did not include an access token.',
                502,
                is_array($decoded) ? $decoded : null,
            );
        }

        $expiresIn = is_array($decoded) && isset($decoded['expires_in'])
            ? (int) $decoded['expires_in']
            : 86399;
        $ttl = max(60, $expiresIn - 300);

        cache()->save(self::TOKEN_CACHE_KEY, ['token' => $token], $ttl);

        // Rebuild HTTP client so a later call can pick up a refreshed token cleanly.
        $this->http = null;

        return $token;
    }

    private function http(): Client
    {
        return $this->http ??= new Client([
            'base_uri' => 'https://' . $this->shopHost() . '/',
            'timeout'  => $this->config->timeout,
        ]);
    }

    private function assertConfigured(): void
    {
        $this->shopHost();

        if (trim($this->config->accessToken) === ''
            && (trim($this->config->clientId) === '' || trim($this->config->clientSecret) === '')
        ) {
            throw new ShopifyApiException(
                'Shopify credentials are not configured. Set shopify.clientId and shopify.clientSecret (or shopify.accessToken) in .env.',
                500,
            );
        }
    }

    /**
     * @return array<string, mixed>|list<mixed>|null
     */
    private function decodeResponse(ResponseInterface $response): array|null
    {
        $body = (string) $response->getBody();

        if ($body === '') {
            return null;
        }

        $decoded = json_decode($body, true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new ShopifyApiException(
                'Shopify API returned invalid JSON.',
                $response->getStatusCode(),
            );
        }

        return $decoded;
    }

    private function buildException(RequestException $exception): ShopifyApiException
    {
        $response   = $exception->getResponse();
        $statusCode = $response?->getStatusCode() ?? 0;
        $body       = null;
        $message    = $exception->getMessage();

        if ($response !== null) {
            $decoded = json_decode((string) $response->getBody(), true);

            if (is_array($decoded)) {
                $body = $decoded;

                if (isset($decoded['error_description']) && is_string($decoded['error_description'])) {
                    $message = $decoded['error_description'];
                } elseif (isset($decoded['error']) && is_string($decoded['error'])) {
                    $message = $decoded['error'];
                } elseif (isset($decoded['errors']) && is_array($decoded['errors'])) {
                    $messages = [];

                    foreach ($decoded['errors'] as $error) {
                        if (is_string($error)) {
                            $messages[] = $error;
                        } elseif (is_array($error) && isset($error['message']) && is_string($error['message'])) {
                            $messages[] = $error['message'];
                        }
                    }

                    if ($messages !== []) {
                        $message = implode(' ', $messages);
                    }
                }
            }
        }

        return new ShopifyApiException($message, $statusCode, $body, $exception);
    }
}
