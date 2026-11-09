<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\InventoryModel;
use App\Services\InventoryImportJobService;
use App\Services\InventoryQuantitySyncService;
use App\Services\InventoryShipStationCheckService;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\ResponseInterface;

class BinLocations extends BaseController
{
    private const DEFAULT_PER_PAGE = 500;

    /** @var list<int> */
    private const PER_PAGE_OPTIONS = [10, 25, 50, 100, 200, 500];

    protected InventoryModel $bins;

    public function __construct()
    {
        $this->bins = model(InventoryModel::class);
    }

    public function index()
    {
        $search       = trim((string) $this->request->getGet('q'));
        $sheetName    = trim((string) $this->request->getGet('sheet'));
        $net32Filter  = trim((string) $this->request->getGet('net32'));
        $quantityFilter = trim((string) $this->request->getGet('qty'));
        $shipStationFilter = trim((string) $this->request->getGet('shipstation'));
        $shopifyFilter = trim((string) $this->request->getGet('shopify'));
        $duplicatesFilter = trim((string) $this->request->getGet('duplicates'));
        $perPage      = $this->resolvePerPage();
        $group        = 'bins';
        $sheetNames   = $this->resolveSheetNameOptions();
        $importJobId  = (int) $this->request->getGet('import_job');
        $importJobId  = $importJobId > 0 ? $importJobId : null;
        $qtySyncJobId = (int) $this->request->getGet('qty_sync_job');
        $qtySyncJobId = $qtySyncJobId > 0 ? $qtySyncJobId : null;
        $shipStationCheckJobId = (int) $this->request->getGet('shipstation_check_job');
        $shipStationCheckJobId = $shipStationCheckJobId > 0 ? $shipStationCheckJobId : null;
        $shopifyMatchJobId = (int) $this->request->getGet('shopify_match_job');
        $shopifyMatchJobId = $shopifyMatchJobId > 0 ? $shopifyMatchJobId : null;
        $shopifyQtySyncJobId = (int) $this->request->getGet('shopify_qty_sync_job');
        $shopifyQtySyncJobId = $shopifyQtySyncJobId > 0 ? $shopifyQtySyncJobId : null;

        $results      = $this->bins->paginateSearch(
            $search !== '' ? $search : null,
            $sheetName !== '' ? $sheetName : null,
            $perPage,
            $group,
            $this->normalizeNet32Filter($net32Filter),
            $this->normalizeQuantityFilter($quantityFilter),
            $this->normalizeShipStationFilter($shipStationFilter),
            $this->normalizeShopifyFilter($shopifyFilter),
            $this->normalizeDuplicatesFilter($duplicatesFilter),
        );

        $this->bins->pager->only(['q', 'sheet', 'net32', 'qty', 'shipstation', 'shopify', 'duplicates', 'per_page']);

        return view('bin_locations/index', [
            'title'          => 'Inventory',
            'locations'      => $results,
            'locationGroups' => $this->groupLocationsForDisplay($results),
            'search'         => $search,
            'sheetFilter'    => $sheetName,
            'net32Filter'    => $net32Filter,
            'quantityFilter' => $quantityFilter,
            'shipStationFilter' => $shipStationFilter,
            'shopifyFilter'  => $shopifyFilter,
            'duplicatesFilter' => $duplicatesFilter,
            'lowStockThreshold' => service('appSettings')->lowStockThreshold(),
            'sheetNames'     => $sheetNames,
            'perPage'        => $perPage,
            'perPageOptions' => self::PER_PAGE_OPTIONS,
            'defaultPerPage' => self::DEFAULT_PER_PAGE,
            'lastNet32QtySyncAt' => $this->bins->getLastNet32CheckedAt(),
            'lastShipStationCheckAt' => $this->bins->getLastShipStationCheckedAt(),
            'lastShopifyCheckAt' => $this->bins->getLastShopifyCheckedAt(),
            'lastShopifyQtySyncAt' => $this->bins->getLastShopifyQtySyncedAt(),
            'spreadsheetUrl' => 'https://docs.google.com/spreadsheets/d/' . config('GoogleSheets')->spreadsheetId,
            'warehouseSpreadsheetUrl' => trim((string) config('GoogleSheets')->warehouseSpreadsheetId) !== ''
                ? 'https://docs.google.com/spreadsheets/d/' . config('GoogleSheets')->warehouseSpreadsheetId
                : null,
            'pager'          => $this->bins->pager,
            'pagerGroup'     => $group,
            'totalLocations' => $this->bins->countAllResults(),
            'importJobStatus' => service('inventoryImportJob')->getStatus($importJobId),
            'importJobId'     => $importJobId,
            'qtySyncJobStatus' => service('inventoryQtySyncJob')->getStatus($qtySyncJobId),
            'qtySyncJobId'     => $qtySyncJobId,
            'shipStationCheckJobStatus' => service('inventoryShipStationCheckJob')->getStatus($shipStationCheckJobId),
            'shipStationCheckJobId'     => $shipStationCheckJobId,
            'shopifyMatchJobStatus' => service('inventoryShopifyMatchJob')->getStatus($shopifyMatchJobId),
            'shopifyMatchJobId'     => $shopifyMatchJobId,
            'shopifyQtySyncJobStatus' => service('inventoryShopifyQtySyncJob')->getStatus($shopifyQtySyncJobId),
            'shopifyQtySyncJobId'     => $shopifyQtySyncJobId,
            'flashSuccess'   => session()->getFlashdata('success'),
            'flashError'     => session()->getFlashdata('error'),
        ]);
    }

    public function importStatus(): ResponseInterface
    {
        $jobId = $this->request->getGet('job_id');

        $status = service('inventoryImportJob')->getStatus($jobId !== null ? (int) $jobId : null) ?? ['status' => 'none'];

        if (is_array($status)) {
            $status['sheet_names'] = $this->resolveSheetNameOptions();
        }

        return $this->response->setJSON($status);
    }

    public function qtySyncStatus(): ResponseInterface
    {
        $jobId = $this->request->getGet('job_id');

        $status = service('inventoryQtySyncJob')->getStatus($jobId !== null ? (int) $jobId : null)
            ?? ['status' => 'none'];

        if (is_array($status)) {
            $lastChecked = $this->bins->getLastNet32CheckedAt();
            $status['last_net32_qty_sync_at'] = $lastChecked;
            $status['last_net32_qty_sync_at_display'] = $lastChecked !== null
                ? format_log_datetime($lastChecked)
                : null;
        }

        return $this->response->setJSON($status);
    }

    public function shipStationCheckStatus(): ResponseInterface
    {
        $jobId = $this->request->getGet('job_id');

        $status = service('inventoryShipStationCheckJob')->getStatus($jobId !== null ? (int) $jobId : null)
            ?? ['status' => 'none'];

        if (is_array($status)) {
            $lastChecked = $this->bins->getLastShipStationCheckedAt();
            $status['last_shipstation_check_at'] = $lastChecked;
            $status['last_shipstation_check_at_display'] = $lastChecked !== null
                ? format_log_datetime($lastChecked)
                : null;
        }

        return $this->response->setJSON($status);
    }

    public function cancelImport(): ResponseInterface
    {
        $jobId = (int) $this->request->getPost('job_id');

        if ($jobId <= 0) {
            return $this->response
                ->setStatusCode(422)
                ->setJSON(['ok' => false, 'message' => 'Import job ID is required.']);
        }

        $result = service('inventoryImportJob')->requestCancel($jobId);

        return $this->response
            ->setStatusCode($result['ok'] ? 200 : 422)
            ->setJSON($result);
    }

    public function cancelQtySync(): ResponseInterface
    {
        $jobId = (int) $this->request->getPost('job_id');

        if ($jobId <= 0) {
            return $this->response
                ->setStatusCode(422)
                ->setJSON(['ok' => false, 'message' => 'Quantity sync job ID is required.']);
        }

        $result = service('inventoryQtySyncJob')->requestCancel($jobId);

        if ($result['ok']) {
            service('inventoryQtySyncJob')->reconcileStuckJobs();
        }

        return $this->response
            ->setStatusCode($result['ok'] ? 200 : 422)
            ->setJSON($result);
    }

    public function cancelShipStationCheck(): ResponseInterface
    {
        $jobId = (int) $this->request->getPost('job_id');

        if ($jobId <= 0) {
            return $this->response
                ->setStatusCode(422)
                ->setJSON(['ok' => false, 'message' => 'ShipStation check job ID is required.']);
        }

        $result = service('inventoryShipStationCheckJob')->requestCancel($jobId);

        if ($result['ok']) {
            service('inventoryShipStationCheckJob')->reconcileStuckJobs();
        }

        return $this->response
            ->setStatusCode($result['ok'] ? 200 : 422)
            ->setJSON($result);
    }

    public function show(int $id): ResponseInterface
    {
        $location = $this->bins->find($id);

        if ($location === null) {
            return $this->response->setStatusCode(404)->setJSON([
                'ok'      => false,
                'message' => 'Inventory row not found.',
            ]);
        }

        return $this->response->setJSON([
            'ok'          => true,
            'id'          => (int) $location['id'],
            'sheet_name'  => (string) $location['sheet_name'],
            'rack'        => (string) $location['rack'],
            'bin'         => (string) $location['bin'],
            'sku'         => (string) ($location['sku'] ?? ''),
            'is_main_sku' => ! empty($location['is_main_sku']),
            'name'        => (string) ($location['name'] ?? ''),
            'description' => (string) ($location['description'] ?? ''),
            'quantity'    => (int) ($location['quantity'] ?? 0),
            'qty_lv'         => $this->nullableInt($location['qty_lv'] ?? $location['quantity'] ?? null),
            'qty_brook'      => $this->nullableInt($location['qty_brook'] ?? null),
            'qty_coral'      => $this->nullableInt($location['qty_coral'] ?? null),
            'shopify_exists' => array_key_exists('shopify_exists', $location) && $location['shopify_exists'] !== null
                ? (bool) $location['shopify_exists']
                : null,
            'shopify_qty'    => $this->nullableInt($location['shopify_qty'] ?? null),
        ]);
    }

    public function validateSave(): ResponseInterface
    {
        $id = $this->request->getPost('id');
        $id = is_numeric($id) ? (int) $id : null;

        $result = $this->bins->previewManualSave($this->request->getPost(), $id);

        return $this->response
            ->setStatusCode($result['ok'] ? 200 : 422)
            ->setJSON($result);
    }

    public function store(): ResponseInterface|RedirectResponse
    {
        $result = $this->bins->saveFromInput($this->request->getPost());

        return $this->respondFromSaveResult($result);
    }

    public function update(int $id): ResponseInterface|RedirectResponse
    {
        $result = $this->bins->saveFromInput($this->request->getPost(), $id);

        return $this->respondFromSaveResult($result);
    }

    public function checkQuantity(int $id): ResponseInterface
    {
        $result = service('inventoryQuantityCheck')->checkRow($id);

        return $this->response
            ->setStatusCode($result['ok'] ? 200 : 422)
            ->setJSON($result);
    }

    public function checkShopify(int $id): ResponseInterface
    {
        $result = service('inventoryShopifyMatch')->checkRow($id);

        return $this->response
            ->setStatusCode($result['ok'] ? 200 : 422)
            ->setJSON($result);
    }

    public function updateQuantity(int $id): ResponseInterface
    {
        $result = $this->bins->updateQuantitiesInline($id, $this->request->getPost());

        return $this->response
            ->setStatusCode($result['ok'] ? 200 : 422)
            ->setJSON($result);
    }

    public function updateShopifyOverride(int $id): ResponseInterface
    {
        $result = $this->bins->updateShopifyQtyOverride($id, $this->request->getPost());

        return $this->response
            ->setStatusCode($result['ok'] ? 200 : 422)
            ->setJSON($result);
    }

    public function checkShipStationLocation(int $id): ResponseInterface
    {
        $result = service('shipStationLocationCheck')->checkRow($id);

        return $this->response
            ->setStatusCode($result['ok'] ? 200 : 422)
            ->setJSON($result);
    }

    public function syncShipStationLocation(int $id): ResponseInterface
    {
        // Same sync logic used by the sheet popup background job (ShipStationLocationSyncService::syncManyRows).
        $result = service('shipStationLocationSync')->syncRow($id);

        return $this->response
            ->setStatusCode($result['ok'] ? 200 : 422)
            ->setJSON($result);
    }

    public function destroy(int $id): ResponseInterface
    {
        $location = $this->bins->find($id);

        if ($location === null) {
            return $this->response->setStatusCode(404)->setJSON([
                'ok'      => false,
                'message' => 'Inventory row not found.',
            ]);
        }

        $deleteCheck = $this->bins->canManuallyDeleteRow($location);

        if (! $deleteCheck['ok']) {
            return $this->response->setStatusCode(422)->setJSON([
                'ok'      => false,
                'message' => $deleteCheck['message'] ?? 'This inventory row cannot be deleted.',
            ]);
        }

        if (! $this->bins->delete($id)) {
            return $this->response->setStatusCode(422)->setJSON([
                'ok'      => false,
                'message' => 'Could not delete this inventory row.',
            ]);
        }

        service('activityLog')->logInventoryDelete(
            $location,
            auth()->loggedIn() ? (int) auth()->id() : null,
        );

        $sku = trim((string) ($location['sku'] ?? ''));

        return $this->response->setJSON([
            'ok'      => true,
            'message' => $sku !== ''
                ? sprintf('Removed SKU %s from inventory. Google Sheet unchanged.', $sku)
                : 'Removed inventory row. Google Sheet unchanged.',
        ]);
    }

    public function sync(): RedirectResponse
    {
        $sheetName = trim((string) $this->request->getPost('sheet_name'));
        $mode      = trim((string) $this->request->getPost('import_mode'));
        $isReconcile = $mode !== InventoryImportJobService::MODE_IMPORT;
        $withNet32 = $isReconcile && $this->request->getPost('with_net32') !== null;
        $withShopify = $isReconcile && $withNet32 && $this->request->getPost('with_shopify') !== null;
        $withShipStation = $isReconcile && $this->request->getPost('with_shipstation') !== null;
        $withReport = $this->request->getPost('with_report') !== null;

        if ($sheetName === '') {
            return redirect()->to($this->inventoryUrl())->with(
                'error',
                'Choose a sheet tab or all sheets to sync.',
            );
        }

        $dispatch = service('inventoryImportJob')->dispatch(
            $sheetName,
            auth()->loggedIn() ? (int) auth()->id() : null,
            $isReconcile
                ? InventoryImportJobService::MODE_RECONCILE
                : InventoryImportJobService::MODE_IMPORT,
            $withNet32,
            $withShipStation,
            $withShopify,
            $withReport,
        );

        $redirectQuery = [];

        if ($dispatch['started'] && isset($dispatch['job_id'])) {
            $redirectQuery['import_job'] = (int) $dispatch['job_id'];
        }

        return redirect()->to($this->inventoryUrl($redirectQuery))->with(
            $dispatch['started'] ? 'success' : 'error',
            $dispatch['message'],
        );
    }

    public function qtySync(): RedirectResponse
    {
        $sheetName = trim((string) $this->request->getPost('sheet_name'));

        if ($sheetName === '') {
            return redirect()->to($this->inventoryUrl())->with(
                'error',
                'Choose a sheet tab or all sheets for Net32 quantity sync.',
            );
        }

        $userId = auth()->loggedIn() ? (int) auth()->id() : null;
        $withReport = $this->request->getPost('with_report') !== null;
        $dispatch = $sheetName === InventoryQuantitySyncService::ALL_SHEETS
            ? service('inventoryQtySyncJob')->enqueueForAll($userId, $withReport)
            : service('inventoryQtySyncJob')->enqueueForSheet($sheetName, $userId, $withReport);

        $redirectQuery = [];

        if ($dispatch['queued'] && isset($dispatch['job_id'])) {
            $redirectQuery['qty_sync_job'] = (int) $dispatch['job_id'];
        }

        return redirect()->to($this->inventoryUrl($redirectQuery))->with(
            $dispatch['queued'] ? 'success' : 'error',
            $dispatch['message'],
        );
    }

    public function shipStationCheck(): RedirectResponse
    {
        $sheetName = trim((string) $this->request->getPost('sheet_name'));

        if ($sheetName === '') {
            return redirect()->to($this->inventoryUrl())->with(
                'error',
                'Choose a sheet tab or all sheets for ShipStation location sync.',
            );
        }

        $userId = auth()->loggedIn() ? (int) auth()->id() : null;
        $withReport = $this->request->getPost('with_report') !== null;
        $dispatch = $sheetName === InventoryShipStationCheckService::ALL_SHEETS
            ? service('inventoryShipStationCheckJob')->enqueueForAll($userId, $withReport)
            : service('inventoryShipStationCheckJob')->enqueueForSheet($sheetName, $userId, $withReport);

        $redirectQuery = [];

        if ($dispatch['queued'] && isset($dispatch['job_id'])) {
            $redirectQuery['shipstation_check_job'] = (int) $dispatch['job_id'];
        }

        return redirect()->to($this->inventoryUrl($redirectQuery))->with(
            $dispatch['queued'] ? 'success' : 'error',
            $dispatch['message'],
        );
    }

    public function matchShopify(): RedirectResponse
    {
        $userId   = auth()->loggedIn() ? (int) auth()->id() : null;
        $withReport = $this->request->getPost('with_report') !== null;
        $dispatch = service('inventoryShopifyMatchJob')->enqueue($userId, $withReport);

        $redirectQuery = [];

        if (($dispatch['queued'] ?? false) && isset($dispatch['job_id'])) {
            $redirectQuery['shopify_match_job'] = (int) $dispatch['job_id'];
        }

        return redirect()->to($this->inventoryUrl($redirectQuery))->with(
            ($dispatch['queued'] ?? false) ? 'success' : 'error',
            $dispatch['message'],
        );
    }

    public function shopifyMatchStatus(): ResponseInterface
    {
        $jobId = $this->request->getGet('job_id');

        $status = service('inventoryShopifyMatchJob')->getStatus($jobId !== null ? (int) $jobId : null)
            ?? ['status' => 'none'];

        return $this->response->setJSON($status);
    }

    public function shopifyQtySync(): RedirectResponse
    {
        $userId   = auth()->loggedIn() ? (int) auth()->id() : null;
        $withReport = $this->request->getPost('with_report') !== null;
        $dispatch = service('inventoryShopifyQtySyncJob')->enqueue($userId, $withReport);

        $redirectQuery = [];

        if (($dispatch['queued'] ?? false) && isset($dispatch['job_id'])) {
            $redirectQuery['shopify_qty_sync_job'] = (int) $dispatch['job_id'];
        }

        return redirect()->to($this->inventoryUrl($redirectQuery))->with(
            ($dispatch['queued'] ?? false) ? 'success' : 'error',
            $dispatch['message'],
        );
    }

    public function shopifyQtySyncStatus(): ResponseInterface
    {
        $jobId = $this->request->getGet('job_id');

        $status = service('inventoryShopifyQtySyncJob')->getStatus($jobId !== null ? (int) $jobId : null)
            ?? ['status' => 'none'];

        return $this->response->setJSON($status);
    }

    /**
     * @return list<string>
     */
    private function resolveSheetNameOptions(): array
    {
        $sheets = service('googleSheets')->getSheetNameOptions();
        $existing = $this->bins->getSheetNames();

        return \App\Libraries\GoogleSheets\GoogleSheetsClient::sortNamesAscending(
            array_merge($sheets, $existing),
        );
    }

    /**
     * @param array<string, int|string> $query
     */
    private function inventoryUrl(array $query = []): string
    {
        if ($query === []) {
            $query = array_filter([
                'q'           => trim((string) $this->request->getGet('q')),
                'sheet'       => trim((string) $this->request->getGet('sheet')),
                'net32'       => trim((string) $this->request->getGet('net32')),
                'qty'         => trim((string) $this->request->getGet('qty')),
                'shipstation' => trim((string) $this->request->getGet('shipstation')),
                'shopify'     => trim((string) $this->request->getGet('shopify')),
                'duplicates'  => trim((string) $this->request->getGet('duplicates')),
                'per_page'    => (int) $this->request->getGet('per_page'),
                'page'        => (int) $this->request->getGet('page'),
                'import_job'   => (int) $this->request->getGet('import_job'),
                'qty_sync_job' => (int) $this->request->getGet('qty_sync_job'),
                'shipstation_check_job' => (int) $this->request->getGet('shipstation_check_job'),
                'shopify_match_job' => (int) $this->request->getGet('shopify_match_job'),
                'shopify_qty_sync_job' => (int) $this->request->getGet('shopify_qty_sync_job'),
            ], static fn ($value): bool => $value !== '' && $value !== 0);
        }

        return site_url('inventory' . ($query !== [] ? '?' . http_build_query($query) : ''));
    }

    private function resolvePerPage(): int
    {
        $perPage = (int) $this->request->getGet('per_page');

        return in_array($perPage, self::PER_PAGE_OPTIONS, true) ? $perPage : self::DEFAULT_PER_PAGE;
    }

    private function normalizeNet32Filter(string $filter): ?string
    {
        return in_array($filter, ['missing', 'ok', 'unchecked'], true) ? $filter : null;
    }

    private function normalizeQuantityFilter(string $filter): ?string
    {
        return in_array($filter, ['zero', 'low'], true) ? $filter : null;
    }

    private function normalizeShipStationFilter(string $filter): ?string
    {
        return in_array($filter, ['missing', 'ok', 'mismatch', 'wrong_warehouse', 'unchecked'], true) ? $filter : null;
    }

    private function normalizeShopifyFilter(string $filter): ?string
    {
        return in_array($filter, ['missing', 'ok', 'unchecked'], true) ? $filter : null;
    }

    private function normalizeDuplicatesFilter(string $filter): ?string
    {
        return $filter === 'multi' ? 'multi' : null;
    }

    /**
     * @param list<array<string, mixed>> $locations
     *
     * @return list<array{
     *     main: array<string, mixed>|null,
     *     alternates: list<array<string, mixed>>,
     *     sheet_name: string,
     *     rack: string,
     *     bin: string
     * }>
     */
    private function groupLocationsForDisplay(array $locations): array
    {
        /** @var array<string, array{main: array<string, mixed>|null, alternates: list<array<string, mixed>>, sheet_name: string, rack: string, bin: string}> $groups */
        $groups = [];
        $order = [];

        foreach ($locations as $location) {
            $key = implode('|', [
                (string) $location['sheet_name'],
                (string) $location['rack'],
                (string) $location['bin'],
            ]);

            if (! isset($groups[$key])) {
                $groups[$key] = [
                    'main'       => null,
                    'alternates' => [],
                    'sheet_name' => (string) $location['sheet_name'],
                    'rack'       => (string) $location['rack'],
                    'bin'        => (string) $location['bin'],
                ];
                $order[] = $key;
            }

            $skuKey = strtoupper(trim((string) ($location['sku'] ?? '')));
            $alreadyInGroup = false;

            if ($skuKey !== '' && $groups[$key]['main'] !== null
                && strtoupper(trim((string) ($groups[$key]['main']['sku'] ?? ''))) === $skuKey
            ) {
                $alreadyInGroup = true;
            }

            if (! $alreadyInGroup && $skuKey !== '') {
                foreach ($groups[$key]['alternates'] as $existingAlt) {
                    if (strtoupper(trim((string) ($existingAlt['sku'] ?? ''))) === $skuKey) {
                        $alreadyInGroup = true;

                        break;
                    }
                }
            }

            // Same SKU must not appear as both main and sub in one bin.
            if ($alreadyInGroup) {
                continue;
            }

            if (! empty($location['is_main_sku'])) {
                if ($groups[$key]['main'] === null) {
                    $groups[$key]['main'] = $location;
                } else {
                    // Same bin can have two "main" SKUs (e.g. House Brand + Valdent).
                    $groups[$key]['alternates'][] = $location;
                }

                continue;
            }

            $groups[$key]['alternates'][] = $location;
        }

        $result = [];

        foreach ($order as $key) {
            $group = $groups[$key];

            if ($group['main'] === null && $group['alternates'] === []) {
                continue;
            }

            $result[] = $group;
        }

        return $result;
    }

    /**
     * @param array{
     *     ok: bool,
     *     message: string,
     *     needs_confirm?: bool,
     *     warnings?: list<string>
     * } $result
     */
    private function respondFromSaveResult(array $result): ResponseInterface|RedirectResponse
    {
        if ($this->request->isAJAX()) {
            if (! empty($result['needs_confirm'])) {
                return $this->response->setJSON([
                    'ok'            => true,
                    'needs_confirm' => true,
                    'warnings'      => $result['warnings'] ?? [],
                ]);
            }

            if ($result['ok']) {
                session()->setFlashdata('success', $result['message']);

                return $this->response->setJSON([
                    'ok'      => true,
                    'message' => $result['message'],
                ]);
            }

            return $this->response
                ->setStatusCode(422)
                ->setJSON([
                    'ok'      => false,
                    'message' => $result['message'],
                ]);
        }

        return $this->redirectFromSaveResult($result);
    }

    /**
     * @param array{ok: bool, message: string, needs_confirm?: bool, warnings?: list<string>} $result
     */
    private function redirectFromSaveResult(array $result): RedirectResponse
    {
        if (! empty($result['needs_confirm'])) {
            return redirect()->to($this->inventoryUrl())->with(
                'error',
                $result['message'] ?? 'Please confirm the warnings before saving.',
            );
        }

        $redirect = redirect()->to($this->inventoryUrl());

        if ($result['ok']) {
            return $redirect->with('success', $result['message']);
        }

        return $redirect->with('error', $result['message']);
    }

    private function nullableInt(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        return (int) $value;
    }
}
