<?php

declare(strict_types=1);

namespace App\Libraries\Net32\Resources;

use App\Libraries\Net32\Exceptions\Net32ApiException;
use App\Libraries\Net32\Net32Client;
use Config\Net32 as Net32Config;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Promise\PromiseInterface;

/**
 * Net32 product catalog helpers.
 *
 * @see https://portal.api.net32.com/products
 */
class ProductsResource
{
    public function __construct(
        private readonly Net32Client $client,
        private readonly Net32Config $config,
    ) {
    }

    /**
     * Returns vendor product offers. Net32 paginates results (typically 200 per page).
     *
     * @param array<string, scalar|null> $query
     *
     * @return array{items: list<array<string, mixed>>, totalResults: int, totalReturned: int}
     */
    public function getOffers(array $query = []): array
    {
        return $this->normalizeOffersResponse($this->client->get('products/offers', $query));
    }

    public function getOffersAsync(array $query = []): PromiseInterface
    {
        return $this->client->getAsync('products/offers', $query)->then(
            fn (?array $response): array => $this->normalizeOffersResponse($response),
            function ($reason) {
                if ($reason instanceof Net32ApiException && $reason->getStatusCode() === 404) {
                    return $this->normalizeOffersResponse(null);
                }

                throw $reason instanceof \Throwable
                    ? $reason
                    : new Net32ApiException((string) $reason);
            },
        );
    }

    /**
     * @param list<array<string, mixed>> $items
     *
     * @return array<string, int>
     */
    public function inventoryMapFromItems(array $items): array
    {
        $map = [];

        foreach ($items as $item) {
            $code = strtolower(trim((string) ($item['vpCode'] ?? '')));

            if ($code === '') {
                continue;
            }

            $map[$code] = max(0, (int) ($item['inventory'] ?? 0));
        }

        return $map;
    }

    /**
     * Check whether a vendor product code exists in Net32.
     */
    public function existsByVpCode(string $vpCode): bool
    {
        return $this->findOfferByVpCode($vpCode) !== null;
    }

    /**
     * Look up an offer by vendor product code.
     *
     * Net32's vpCode query is case-sensitive, while Google Sheets / inventory
     * often use mixed case (hb3116 vs HB3116). Tries common case variants.
     *
     * @return array<string, mixed>|null
     */
    public function findOfferByVpCode(string $vpCode): ?array
    {
        foreach ($this->vpCodeLookupVariants($vpCode) as $variant) {
            $offer = $this->findOfferByVpCodeExact($variant);

            if ($offer !== null) {
                return $offer;
            }
        }

        return null;
    }

    /**
     * Look up one SKU without blocking the caller. Use with Guzzle Promise\Utils::settle().
     */
    public function findOfferByVpCodeAsync(string $vpCode): PromiseInterface
    {
        $variants = $this->vpCodeLookupVariants($vpCode);

        if ($variants === []) {
            return Create::promiseFor(null);
        }

        $tryNext = null;
        $tryNext = function (int $index) use (&$tryNext, $variants): PromiseInterface {
            if (! isset($variants[$index])) {
                return Create::promiseFor(null);
            }

            return $this->findOfferByVpCodeExactAsync($variants[$index])->then(
                static function (?array $offer) use (&$tryNext, $index): PromiseInterface|array|null {
                    if ($offer !== null) {
                        return $offer;
                    }

                    return $tryNext($index + 1);
                },
            );
        };

        return $tryNext(0);
    }

    /**
     * Case variants to try against Net32's case-sensitive vpCode search.
     *
     * @return list<string>
     */
    private function vpCodeLookupVariants(string $vpCode): array
    {
        $vpCode = trim($vpCode);

        if ($vpCode === '') {
            return [];
        }

        // Prefer UPPER first — Net32 catalogs are typically uppercase, so mixed-case
        // sheet SKUs usually resolve in one request.
        $variants = [strtoupper($vpCode), $vpCode, strtolower($vpCode)];

        return array_values(array_unique($variants));
    }

    private function findOfferByVpCodeExact(string $vpCode): ?array
    {
        try {
            $pageData = $this->getOffers(['vpCode' => $vpCode]);
        } catch (Net32ApiException $exception) {
            if ($exception->getStatusCode() === 404) {
                return null;
            }

            throw $exception;
        }

        return $this->firstOfferByVpCode($pageData['items'], $vpCode);
    }

    private function findOfferByVpCodeExactAsync(string $vpCode): PromiseInterface
    {
        return $this->client->getAsync('products/offers', ['vpCode' => $vpCode])->then(
            fn (?array $response): ?array => $this->firstOfferByVpCode(
                $this->normalizeOffersResponse($response)['items'],
                $vpCode,
            ),
            function ($reason) {
                if ($reason instanceof Net32ApiException && $reason->getStatusCode() === 404) {
                    return null;
                }

                throw $reason instanceof \Throwable
                    ? $reason
                    : new Net32ApiException((string) $reason);
            },
        );
    }

    /**
     * Fetch all offer pages using Net32 cursor pagination (limit + after_vpCode).
     *
     * @param null|callable(int $page, array{items: list<array<string, mixed>>, totalResults: int, totalReturned: int} $pageData, int $collected): bool $onPage
     *
     * @return array{items: list<array<string, mixed>>, totalResults: int, pagesFetched: int, cancelled: bool}
     */
    public function getAllOffers(int $pageSize = 200, ?callable $onPage = null, ?float $delaySeconds = null): array
    {
        $allItems     = [];
        $totalResults = 0;
        $page         = 0;
        $cancelled    = false;
        $afterVpCode  = null;
        $pageSize     = max(1, min(50, $pageSize));
        $delaySeconds = max(0.0, $delaySeconds ?? (float) $this->config->requestDelaySeconds);
        $maxPages     = 500;

        do {
            $query = ['limit' => $pageSize];

            if ($afterVpCode !== null && $afterVpCode !== '') {
                $query['after_vpCode'] = $afterVpCode;
            }

            $expectMore = $afterVpCode !== null
                && $allItems !== []
                && ($totalResults === 0 || count($allItems) < $totalResults);
            $pageData   = $this->getOffersPageWithEmptyRetry($query, $expectMore, $delaySeconds);
            $page++;

            if ($page === 1) {
                $totalResults = $pageData['totalResults'];
            }

            if ($pageData['items'] === []) {
                break;
            }

            $allItems = array_merge($allItems, $pageData['items']);

            if ($onPage !== null && $onPage($page, $pageData, count($allItems)) === false) {
                $cancelled = true;
                break;
            }

            $lastVpCode = trim((string) ($pageData['items'][count($pageData['items']) - 1]['vpCode'] ?? ''));

            if ($lastVpCode === '' || $lastVpCode === $afterVpCode) {
                break;
            }

            if (count($pageData['items']) < $pageSize) {
                break;
            }

            $afterVpCode = $lastVpCode;

            if ($delaySeconds > 0 && $page < $maxPages && ($totalResults === 0 || count($allItems) < $totalResults)) {
                usleep((int) round($delaySeconds * 1_000_000));
            }
        } while (! $cancelled && $page < $maxPages && ($totalResults === 0 || count($allItems) < $totalResults));

        return [
            'items'         => $allItems,
            'totalResults'  => $totalResults,
            'pagesFetched'  => $page,
            'cancelled'     => $cancelled,
        ];
    }

    /**
     * @param null|callable(int $page, int $totalResults, int $mappedCount, int $pageReturned): bool $onPage
     *
     * @return array{
     *     map: array<string, int>,
     *     pagesFetched: int,
     *     totalResults: int,
     *     cancelled: bool,
     *     complete: bool,
     *     pagination_supported: bool
     * }
     */
    public function inventoryByVpCode(int $pageSize = 200, ?callable $onPage = null, ?float $delaySeconds = null): array
    {
        // Stream pages into the map so shared hosting does not hold the full catalog twice.
        return $this->buildInventoryMap($pageSize, $onPage, $delaySeconds);
    }

    /**
     * Page through products/offers and build a lowercase vpCode => inventory map
     * without retaining every offer payload in memory.
     *
     * Net32 documents cursor pagination via limit + after_vpCode (not page/pageSize).
     * If the cursor fails to advance we set complete=false so callers can fall back
     * to per-SKU lookups.
     *
     * @param null|callable(int $page, int $totalResults, int $mappedCount, int $pageReturned): bool $onPage
     *        Return false to cancel.
     *
     * @return array{
     *     map: array<string, int>,
     *     pagesFetched: int,
     *     totalResults: int,
     *     cancelled: bool,
     *     complete: bool,
     *     pagination_supported: bool
     * }
     */
    public function buildInventoryMap(int $pageSize = 50, ?callable $onPage = null, ?float $delaySeconds = null): array
    {
        $map          = [];
        $totalResults = 0;
        $itemsSeen    = 0;
        $page         = 0;
        $cancelled    = false;
        $paginationSupported = true;
        $afterVpCode  = null;
        // Cap at 50: Net32 returns result:null for larger limits at some after_vpCode cursors.
        $pageSize     = max(1, min(50, $pageSize));
        $activeLimit  = $pageSize;
        $delaySeconds = max(0.0, $delaySeconds ?? (float) $this->config->requestDelaySeconds);
        $maxPages     = 500;

        do {
            $query = ['limit' => $activeLimit];

            if ($afterVpCode !== null && $afterVpCode !== '') {
                $query['after_vpCode'] = $afterVpCode;
            }

            // Net32 sometimes returns HTTP 200 with result:null for large limits at certain
            // cursors (limit=200 fails, limit<=50 works). Also empty bodies after 429 storms.
            $expectMore = $afterVpCode !== null
                && $itemsSeen > 0
                && ($totalResults === 0 || $itemsSeen < $totalResults);
            try {
                $pageData = $this->getOffers($query);
            } catch (Net32ApiException $exception) {
                // Transient APIM blips (401/5xx) mid-catalog — cool down and retry once.
                if (is_cli()) {
                    \CodeIgniter\CLI\CLI::write(sprintf(
                        'Net32 catalog page error (%s). Cooling down 10s then retrying…',
                        $exception->getMessage(),
                    ), 'yellow');
                }

                usleep(10_000_000);
                $pageData = $this->getOffers($query);
            }

            $page++;

            if ($page === 1) {
                $totalResults = max($totalResults, $pageData['totalResults']);
            }

            $items = $pageData['items'];

            // Prefer shrinking the page size before long cool-downs — this is the common failure.
            if ($items === [] && $expectMore) {
                $reduced = $this->fetchOffersWithReducedLimit($afterVpCode, $activeLimit, $delaySeconds);

                if ($reduced !== null) {
                    $pageData    = $reduced['page'];
                    $items       = $pageData['items'];
                    $activeLimit = $reduced['limit'];

                    if (is_cli()) {
                        \CodeIgniter\CLI\CLI::write(sprintf(
                            'Net32 catalog limit reduced to %d after empty page (cursor %s).',
                            $activeLimit,
                            (string) $afterVpCode,
                        ), 'yellow');
                    }
                }
            }

            if ($items === [] && $expectMore) {
                $pageData = $this->getOffersPageWithEmptyRetry($query, true, $delaySeconds);
                $items    = $pageData['items'];
            }

            if ($items === [] && $expectMore && $afterVpCode !== null) {
                $recovered = $this->recoverOffersAfterStuckCursor($afterVpCode, $activeLimit, $delaySeconds);

                if ($recovered !== null) {
                    $pageData    = $recovered['page'];
                    $items       = $pageData['items'];
                    $afterVpCode = $recovered['after_vpCode'];
                }
            }

            if ($items === []) {
                // Still empty after retries + limit reduction + recovery — mark incomplete.
                if ($expectMore) {
                    $paginationSupported = false;
                }

                break;
            }

            $pageFirstVp = trim((string) ($items[0]['vpCode'] ?? ''));

            // Cursor did not advance — stop and treat catalog as incomplete.
            if ($page > 1 && $afterVpCode !== null && $pageFirstVp !== '' && strcasecmp($pageFirstVp, $afterVpCode) === 0) {
                $paginationSupported = false;
                break;
            }

            $pageCount  = 0;
            $lastVpCode = '';

            foreach ($items as $item) {
                if (! is_array($item)) {
                    continue;
                }

                $pageCount++;
                $code = strtolower(trim((string) ($item['vpCode'] ?? '')));
                $raw  = trim((string) ($item['vpCode'] ?? ''));

                if ($raw !== '') {
                    $lastVpCode = $raw;
                }

                if ($code === '') {
                    continue;
                }

                $map[$code] = max(0, (int) ($item['inventory'] ?? 0));
            }

            $itemsSeen += $pageCount;
            unset($items);

            if ($onPage !== null && $onPage($page, $totalResults, count($map), $pageData['totalReturned']) === false) {
                $cancelled = true;
                break;
            }

            // Prefer item count over totalReturned — Net32 can report mismatched totals under load.
            if ($pageCount < $activeLimit || $lastVpCode === '') {
                break;
            }

            if ($afterVpCode !== null && strcasecmp($lastVpCode, $afterVpCode) === 0) {
                $paginationSupported = false;
                break;
            }

            $afterVpCode = $lastVpCode;

            if ($delaySeconds > 0 && $page < $maxPages && ($totalResults === 0 || $itemsSeen < $totalResults)) {
                usleep((int) round($delaySeconds * 1_000_000));
            }
        } while (! $cancelled && $page < $maxPages && ($totalResults === 0 || $itemsSeen < $totalResults));

        // Never treat an empty download as complete (e.g. page-1 empty body).
        $complete = ! $cancelled
            && $paginationSupported
            && $itemsSeen > 0
            && ($totalResults === 0 || count($map) >= (int) floor($totalResults * 0.95));

        if (! $paginationSupported || ($totalResults > count($map) && $page <= 1)) {
            $complete = false;
        }

        return [
            'map'                  => $map,
            'pagesFetched'         => $page,
            'totalResults'         => $totalResults,
            'cancelled'            => $cancelled,
            'complete'             => $complete,
            'pagination_supported' => $paginationSupported,
        ];
    }

    /**
     * Push inventory quantity for a vendor product offer.
     *
     * @return array<string, mixed>
     */
    public function updateInventoryByVpCode(string $vpCode, int $quantity): array
    {
        $vpCode = trim($vpCode);
        $quantity = max(0, $quantity);

        if ($vpCode === '') {
            throw new \InvalidArgumentException('vpCode is required.');
        }

        // Prefer the canonical casing Net32 stores (lookup is case-insensitive).
        $offer = $this->findOfferByVpCode($vpCode);
        $canonical = is_array($offer) && trim((string) ($offer['vpCode'] ?? '')) !== ''
            ? trim((string) $offer['vpCode'])
            : strtoupper($vpCode);

        $response = $this->client->request('POST', 'products/offers/update', [
            'json' => [
                'vpCode'    => $canonical,
                'inventory' => $quantity,
            ],
        ]);

        if ($response === null) {
            throw new \App\Libraries\Net32\Exceptions\Net32ApiException('Empty response from Net32.', 502);
        }

        $payload = $response['payload'] ?? $response;

        return is_array($payload) ? $payload : [];
    }

    /**
     * @return array<string, mixed>|list<mixed>|null
     */
    public function request(string $method, string $uri, array $options = []): array|null
    {
        return $this->client->request($method, $uri, $options);
    }

    /**
     * Fetch one offers page, retrying empty payloads when more results are expected.
     *
     * Net32 occasionally answers with an empty body (or empty result set) after rate-limit
     * storms even though the cursor is still valid. Blindly treating that as end-of-list
     * truncates catalogs and forces a multi-hour per-SKU fallback.
     *
     * @param array<string, scalar|null> $query
     *
     * @return array{items: list<array<string, mixed>>, totalResults: int, totalReturned: int}
     */
    private function getOffersPageWithEmptyRetry(
        array $query,
        bool $expectMore,
        float $delaySeconds,
        int $maxEmptyRetries = 4,
    ): array {
        $pageData = $this->getOffers($query);

        if (! $expectMore || $pageData['items'] !== []) {
            return $pageData;
        }

        $maxEmptyRetries = max(1, $maxEmptyRetries);
        $baseDelay       = $delaySeconds > 0 ? $delaySeconds : (float) $this->config->requestDelaySeconds;
        // Empty 200s are usually a soft rate-limit window — wait, don't hammer.
        $waitSeconds     = max(8.0, $baseDelay * 3.0);

        for ($attempt = 1; $attempt <= $maxEmptyRetries; $attempt++) {
            log_message(
                'warning',
                'Net32 empty offers page for after_vpCode={cursor}; retrying ({attempt}/{max}) in {seconds}s.',
                [
                    'cursor'  => (string) ($query['after_vpCode'] ?? ''),
                    'attempt' => $attempt,
                    'max'     => $maxEmptyRetries,
                    'seconds' => $waitSeconds,
                ],
            );

            if (is_cli()) {
                \CodeIgniter\CLI\CLI::write(sprintf(
                    'Empty Net32 catalog page (after_vpCode=%s). Cooling down %.1fs (%d/%d)...',
                    (string) ($query['after_vpCode'] ?? ''),
                    $waitSeconds,
                    $attempt,
                    $maxEmptyRetries,
                ), 'yellow');
            }

            usleep((int) round($waitSeconds * 1_000_000));
            $pageData = $this->getOffers($query);

            if ($pageData['items'] !== []) {
                return $pageData;
            }

            $waitSeconds = min(45.0, $waitSeconds + 5.0);
        }

        return $pageData;
    }

    /**
     * Net32 may return result:null for larger limits at some cursors. Retry with smaller limits.
     *
     * @return null|array{
     *     page: array{items: list<array<string, mixed>>, totalResults: int, totalReturned: int},
     *     limit: int
     * }
     */
    private function fetchOffersWithReducedLimit(
        ?string $afterVpCode,
        int $currentLimit,
        float $delaySeconds,
    ): ?array {
        // Some Net32 cursors only succeed at limit=1 (result:null for 5+).
        foreach ([50, 25, 10, 5, 1] as $limit) {
            if ($limit >= $currentLimit) {
                continue;
            }

            if ($delaySeconds > 0) {
                usleep((int) round($delaySeconds * 1_000_000));
            }

            $query = ['limit' => $limit];

            if ($afterVpCode !== null && $afterVpCode !== '') {
                $query['after_vpCode'] = $afterVpCode;
            }

            $pageData = $this->getOffers($query);

            if ($pageData['items'] !== []) {
                return [
                    'page'  => $pageData,
                    'limit' => $limit,
                ];
            }
        }

        return null;
    }

    /**
     * Recover from a stuck empty cursor with a long cool-down, then a single numeric bump.
     * Avoids spamming skip candidates (that worsens Net32 soft rate limits).
     *
     * @return null|array{
     *     page: array{items: list<array<string, mixed>>, totalResults: int, totalReturned: int},
     *     after_vpCode: string
     * }
     */
    private function recoverOffersAfterStuckCursor(
        string $stuckCursor,
        int $pageSize,
        float $delaySeconds,
    ): ?array {
        $stuckCursor = trim($stuckCursor);

        if ($stuckCursor === '') {
            return null;
        }

        $cooldown = 45.0;

        if (is_cli()) {
            \CodeIgniter\CLI\CLI::write(sprintf(
                'Stuck Net32 catalog cursor %s — cooling down %.0fs then retrying…',
                $stuckCursor,
                $cooldown,
            ), 'yellow');
        }

        usleep((int) round($cooldown * 1_000_000));

        // Retry the original cursor a few times after the cool-down.
        $pageData = $this->getOffersPageWithEmptyRetry(
            ['limit' => $pageSize, 'after_vpCode' => $stuckCursor],
            true,
            max(8.0, $delaySeconds),
            4,
        );

        if ($pageData['items'] !== []) {
            return [
                'page'         => $pageData,
                'after_vpCode' => $stuckCursor,
            ];
        }

        $bumped = $this->bumpTrailingNumber($stuckCursor);

        if ($bumped === null) {
            return null;
        }

        if (is_cli()) {
            \CodeIgniter\CLI\CLI::write(sprintf(
                'Stuck Net32 catalog cursor %s — trying bumped after_vpCode=%s…',
                $stuckCursor,
                $bumped,
            ), 'yellow');
        }

        usleep((int) round(15.0 * 1_000_000));

        $pageData = $this->getOffersPageWithEmptyRetry(
            ['limit' => $pageSize, 'after_vpCode' => $bumped],
            true,
            max(8.0, $delaySeconds),
            3,
        );

        if ($pageData['items'] === []) {
            return null;
        }

        $first = trim((string) ($pageData['items'][0]['vpCode'] ?? ''));

        if ($first === '' || strcasecmp($first, $stuckCursor) <= 0) {
            return null;
        }

        log_message(
            'warning',
            'Net32 catalog recovered by skipping cursor {stuck} -> {candidate} (first={first}).',
            [
                'stuck'     => $stuckCursor,
                'candidate' => $bumped,
                'first'     => $first,
            ],
        );

        return [
            'page'         => $pageData,
            'after_vpCode' => $bumped,
        ];
    }

    private function bumpTrailingNumber(string $cursor): ?string
    {
        if (preg_match('/^(.*?)(\d+)([^\d]*)$/', $cursor, $m) !== 1) {
            return null;
        }

        $bumped = $m[1] . ((string) ((int) $m[2] + 1)) . $m[3];

        return $bumped !== $cursor ? $bumped : null;
    }

    /**
     * @param array<string, mixed>|list<mixed>|null $response
     *
     * @return array{items: list<array<string, mixed>>, totalResults: int, totalReturned: int}
     */
    private function normalizeOffersResponse(?array $response): array
    {
        if ($response === null) {
            return [
                'items'         => [],
                'totalResults'  => 0,
                'totalReturned' => 0,
            ];
        }

        $payload = $response['payload'] ?? $response;
        $items   = is_array($payload)
            ? ($payload['result'] ?? $payload['results'] ?? $payload['offers'] ?? [])
            : [];

        if (! is_array($items)) {
            $items = [];
        }

        /** @var list<array<string, mixed>> $items */
        return [
            'items'         => $items,
            'totalResults'  => (int) (is_array($payload) ? ($payload['totalResults'] ?? count($items)) : count($items)),
            'totalReturned' => (int) (is_array($payload) ? ($payload['totalReturned'] ?? count($items)) : count($items)),
        ];
    }

    /**
     * @param list<array<string, mixed>> $items
     *
     * @return array<string, mixed>|null
     */
    private function firstOfferByVpCode(array $items, string $vpCode): ?array
    {
        foreach ($items as $item) {
            if (strcasecmp((string) ($item['vpCode'] ?? ''), $vpCode) !== 0) {
                continue;
            }

            $description = trim((string) ($item['description'] ?? ''));
            $brandName   = trim((string) ($item['brandName'] ?? ''));

            return [
                'vpCode'      => (string) ($item['vpCode'] ?? $vpCode),
                'name'        => $brandName !== '' ? $brandName : ($description !== '' ? $description : $vpCode),
                'description' => $description,
                'quantity'    => max(0, (int) ($item['inventory'] ?? 0)),
            ];
        }

        return null;
    }
}
