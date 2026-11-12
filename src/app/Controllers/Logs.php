<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\ActivityLogModel;
use CodeIgniter\HTTP\ResponseInterface;

class Logs extends BaseController
{
    private const DEFAULT_PER_PAGE = 50;

    /** @var list<int> */
    private const PER_PAGE_OPTIONS = [25, 50, 100, 200];

    protected ActivityLogModel $logs;

    public function __construct()
    {
        $this->logs = model(ActivityLogModel::class);
    }

    public function index()
    {
        service('activityLog')->reconcileStaleImportLogs();
        service('activityLog')->reconcileStaleShipStationCheckLogs();
        service('inventoryImportJob')->reconcileStuckJobs();
        service('inventoryQtySyncJob')->reconcileStuckJobs();
        service('inventoryShipStationCheckJob')->reconcileStuckJobs();

        $actionFilter = trim((string) $this->request->getGet('action'));
        $statusFilter = strtolower(trim((string) $this->request->getGet('status')));
        $perPage      = $this->resolvePerPage();
        $group        = 'logs';
        $validActions = array_keys($this->logs->actionLabels());
        $validStatuses = $this->logs->statusOptions();

        if ($actionFilter !== '' && ! in_array($actionFilter, $validActions, true)) {
            $actionFilter = '';
        }

        if ($statusFilter !== '' && ! in_array($statusFilter, $validStatuses, true)) {
            $statusFilter = '';
        }

        $entries = $this->enrichLogEntries($this->logs->paginateLogs(
            $actionFilter !== '' ? $actionFilter : null,
            $perPage,
            $group,
            $statusFilter !== '' ? $statusFilter : null,
        ));

        $this->logs->pager->only(['action', 'status', 'per_page']);

        return view('logs/index', [
            'title'          => 'Logs',
            'entries'        => $entries,
            'actionFilter'   => $actionFilter,
            'statusFilter'   => $statusFilter,
            'statusOptions'  => $validStatuses,
            'actionLabels'   => $this->logs->actionLabels(),
            'perPage'        => $perPage,
            'perPageOptions' => self::PER_PAGE_OPTIONS,
            'defaultPerPage' => self::DEFAULT_PER_PAGE,
            'pager'          => $this->logs->pager,
            'pagerGroup'     => $group,
        ]);
    }

    public function cancelJob(): ResponseInterface
    {
        $action = trim((string) $this->request->getPost('action'));
        $jobId  = (int) $this->request->getPost('job_id');

        if ($jobId <= 0) {
            return $this->response
                ->setStatusCode(422)
                ->setJSON(['ok' => false, 'message' => 'Job ID is required.']);
        }

        $result = match ($action) {
            'inventory_import', 'inventory_reconcile' => service('inventoryImportJob')->requestCancel($jobId),
            'inventory_qty_sync' => service('inventoryQtySyncJob')->requestCancel($jobId),
            'inventory_shipstation_check' => service('inventoryShipStationCheckJob')->requestCancel($jobId),
            default => ['ok' => false, 'message' => 'This log entry cannot be cancelled.'],
        };

        if ($result['ok']) {
            service('inventoryImportJob')->reconcileStuckJobs();
            service('inventoryQtySyncJob')->reconcileStuckJobs();
            service('inventoryShipStationCheckJob')->reconcileStuckJobs();
        }

        return $this->response
            ->setStatusCode($result['ok'] ? 200 : 422)
            ->setJSON($result);
    }

    public function replayShopifySale(): ResponseInterface
    {
        $logId = (int) $this->request->getPost('log_id');

        if ($logId <= 0) {
            return $this->response
                ->setStatusCode(422)
                ->setJSON(['ok' => false, 'message' => 'Log ID is required.']);
        }

        try {
            $result = service('inventoryShopifyOrderSync')->replayFromActivityLog($logId);
        } catch (\Throwable $exception) {
            return $this->response
                ->setStatusCode(500)
                ->setJSON([
                    'ok'      => false,
                    'message' => 'Replay failed: ' . $exception->getMessage(),
                ]);
        }

        $ok = (bool) ($result['ok'] ?? false) && ($result['status'] ?? '') !== 'failed';

        return $this->response
            ->setStatusCode($ok ? 200 : 422)
            ->setJSON([
                'ok'      => $ok,
                'status'  => (string) ($result['status'] ?? ''),
                'message' => (string) ($result['message'] ?? ''),
                'log_id'  => $logId,
            ]);
    }

    public function downloadShopifyMatchReport(int $logId)
    {
        return $this->downloadCsvReport($logId);
    }

    public function downloadShopifyQtySyncReport(int $logId)
    {
        return $this->downloadCsvReport($logId);
    }

    public function downloadCsvReport(int $logId)
    {
        $entry = $this->logs->find($logId);

        if ($entry === null) {
            return redirect()->to(site_url('logs'))->with('error', 'Log entry not found.');
        }

        $action = (string) ($entry['action'] ?? '');
        $prefix = $this->reportPrefixForAction($action);

        if ($prefix === null) {
            return redirect()->to(site_url('logs'))->with('error', 'This log type has no CSV report.');
        }

        $details = $entry['details'] ?? null;

        if (is_object($details)) {
            $details = json_decode(json_encode($details), true);
        }

        if (! is_array($details)) {
            $details = [];
        }

        $relative = $details['report_file'] ?? null;
        $absolute = (new \App\Libraries\InventoryCsvReportWriter())->resolve(
            is_string($relative) ? $relative : null,
            $prefix,
        );

        if ($absolute === null) {
            return redirect()->to(site_url('logs'))->with('error', 'CSV report file is not available for this log.');
        }

        $downloadName = is_string($details['report_filename'] ?? null) && $details['report_filename'] !== ''
            ? $details['report_filename']
            : basename($absolute);

        return $this->response->download($absolute, null)->setFileName($downloadName);
    }

    private function reportPrefixForAction(string $action): ?string
    {
        return match ($action) {
            'inventory_shopify_match' => 'uploads/shopify-match',
            'inventory_shopify_qty_sync' => 'uploads/shopify-qty-sync',
            'inventory_qty_sync' => 'uploads/net32-qty-sync',
            'inventory_shipstation_check' => 'uploads/shipstation-sync',
            'inventory_reconcile', 'inventory_import' => 'uploads/sheets-reconcile',
            default => null,
        };
    }

    /**
     * @param list<array<string, mixed>> $entries
     *
     * @return list<array<string, mixed>>
     */
    private function enrichLogEntries(array $entries): array
    {
        $activityLog = service('activityLog');

        foreach ($entries as &$entry) {
            $entry['can_cancel']             = false;
            $entry['cancel_requested']       = false;
            $entry['is_active']              = false;
            $entry['job_id']                 = null;
            $entry['csv_report_url']         = null;
            $entry['can_replay_shopify_sale'] = false;

            $action = (string) ($entry['action'] ?? '');
            $status = (string) ($entry['status'] ?? '');
            $prefix = $this->reportPrefixForAction($action);

            if ($action === 'inventory_shopify_sale' && $status === 'failed') {
                $entry['can_replay_shopify_sale'] = true;
            }

            if ($prefix !== null && in_array($status, ['completed', 'failed', 'cancelled'], true)) {
                $details = $entry['details'] ?? null;

                if (is_object($details)) {
                    $details = json_decode(json_encode($details), true);
                }

                if (is_array($details) && ! empty($details['report_file'])) {
                    $absolute = (new \App\Libraries\InventoryCsvReportWriter())->resolve(
                        (string) $details['report_file'],
                        $prefix,
                    );

                    if ($absolute !== null) {
                        $entry['csv_report_url'] = site_url('logs/' . (int) $entry['id'] . '/csv-report');
                    }
                }
            }

            if (in_array($status, ['queued', 'running'], true)
                && in_array($action, ['inventory_import', 'inventory_reconcile', 'inventory_qty_sync', 'inventory_shipstation_check'], true)
            ) {
                $jobId = (int) ($entry['reference_id'] ?? 0);

                if ($jobId > 0) {
                    $jobStatus = match ($action) {
                        'inventory_import', 'inventory_reconcile' => service('inventoryImportJob')->getStatus($jobId),
                        'inventory_qty_sync' => service('inventoryQtySyncJob')->getStatus($jobId),
                        'inventory_shipstation_check' => service('inventoryShipStationCheckJob')->getStatus($jobId),
                        default => null,
                    };

                    if ($jobStatus !== null) {
                        $entry['job_id']           = $jobId;
                        $entry['is_active']        = (bool) ($jobStatus['is_active'] ?? false);
                        $entry['can_cancel']       = (bool) ($jobStatus['can_cancel'] ?? false);
                        $entry['cancel_requested'] = (bool) ($jobStatus['cancel_requested'] ?? false);

                        $jobState = (string) ($jobStatus['status'] ?? '');

                        if (in_array($jobState, ['completed', 'failed', 'cancelled'], true)) {
                            $entry['status']     = $jobState;
                            $entry['is_active']  = false;
                            $entry['can_cancel'] = false;

                            $jobMessage = trim((string) ($jobStatus['progress_message'] ?? ''));

                            if ($jobMessage !== '') {
                                $entry['message'] = $jobMessage;
                            }
                        }
                    }
                }
            }

            $entry['presentation'] = $activityLog->presentLogEntry($entry);
        }

        unset($entry);

        return $entries;
    }

    private function resolvePerPage(): int
    {
        $perPage = (int) $this->request->getGet('per_page');

        return in_array($perPage, self::PER_PAGE_OPTIONS, true) ? $perPage : self::DEFAULT_PER_PAGE;
    }
}
