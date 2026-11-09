<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\InventoryShopifyQtySyncJobModel;

class InventoryShopifyQtySyncJobService
{
    private const STALE_RUNNING_MINUTES = 20;

    public function __construct(
        private readonly InventoryShopifyQtySyncJobModel $jobs,
        private readonly InventoryShopifyQtySyncService $sync,
    ) {
    }

    /**
     * @return array{queued: bool, spawned: bool, message: string, job_id?: int}
     */
    public function enqueue(?int $userId = null, bool $withReport = false): array
    {
        $this->recoverStaleRunningJobs();

        $active = $this->jobs->findLatestActive();

        if ($active !== null) {
            return [
                'queued'  => false,
                'spawned' => false,
                'message' => sprintf(
                    'A Shopify qty sync is already %s (job #%d). Wait for it to finish.',
                    (string) ($active['status'] ?? 'running'),
                    (int) $active['id'],
                ),
                'job_id'  => (int) $active['id'],
            ];
        }

        $jobId = (int) $this->jobs->insert([
            'user_id'          => $userId,
            'status'           => 'queued',
            'progress_percent' => 0,
            'progress_message' => 'Shopify qty sync queued…',
            'result'           => ['with_report' => $withReport],
        ]);

        $logId = service('activityLog')->log(
            'inventory_shopify_qty_sync',
            'queued',
            $withReport
                ? 'Shopify qty sync queued (with CSV report). Will push LV qty for matched SKUs.'
                : 'Shopify qty sync queued. Will push LV qty for matched SKUs.',
            ['job_id' => $jobId, 'with_report' => $withReport],
            $userId,
            $jobId,
        );

        $this->jobs->update($jobId, ['activity_log_id' => $logId]);

        $spawned = $this->spawnBackgroundJob($jobId);

        if (! $spawned) {
            try {
                $this->run($jobId);

                return [
                    'queued'  => true,
                    'spawned' => false,
                    'message' => 'Shopify qty sync finished.',
                    'job_id'  => $jobId,
                ];
            } catch (\Throwable $exception) {
                return [
                    'queued'  => false,
                    'spawned' => false,
                    'message' => 'Shopify qty sync failed: ' . $exception->getMessage(),
                    'job_id'  => $jobId,
                ];
            }
        }

        return [
            'queued'  => true,
            'spawned' => true,
            'message' => 'Shopify qty sync started. Progress will appear below.',
            'job_id'  => $jobId,
        ];
    }

    /**
     * Cron entrypoint: run the next queued Shopify qty sync job (shared hosting safe).
     *
     * @return array{processed: bool, action: string, job_id?: int, message: string}
     */
    public function processQueue(): array
    {
        $this->recoverStaleRunningJobs();

        $running = $this->jobs->getRunning();

        if ($running !== null) {
            return [
                'processed' => false,
                'action'    => 'busy',
                'job_id'    => (int) $running['id'],
                'message'   => sprintf('Shopify qty sync job %d is already running.', $running['id']),
            ];
        }

        $queued = $this->jobs->getOldestQueued();

        if ($queued === null) {
            return [
                'processed' => false,
                'action'    => 'idle',
                'message'   => 'No queued Shopify qty sync jobs.',
            ];
        }

        $jobId = (int) $queued['id'];

        if ($this->spawnBackgroundJob($jobId)) {
            return [
                'processed' => true,
                'action'    => 'started',
                'job_id'    => $jobId,
                'message'   => sprintf('Shopify qty sync job %d started in the background.', $jobId),
            ];
        }

        try {
            $this->run($jobId);
        } catch (\Throwable $exception) {
            return [
                'processed' => true,
                'action'    => 'failed',
                'job_id'    => $jobId,
                'message'   => $exception->getMessage(),
            ];
        }

        return [
            'processed' => true,
            'action'    => 'completed',
            'job_id'    => $jobId,
            'message'   => sprintf('Shopify qty sync job %d finished.', $jobId),
        ];
    }

    public function run(int $jobId): void
    {
        $job = $this->jobs->find($jobId);

        if ($job === null) {
            throw new \InvalidArgumentException(sprintf('Shopify qty sync job #%d was not found.', $jobId));
        }

        $status = (string) ($job['status'] ?? '');

        if (! in_array($status, ['queued', 'running'], true)) {
            return;
        }

        $logId = isset($job['activity_log_id']) ? (int) $job['activity_log_id'] : null;

        $this->jobs->update($jobId, [
            'status'           => 'running',
            'started_at'       => $job['started_at'] ?? date('Y-m-d H:i:s'),
            'progress_percent' => 1,
            'progress_message' => 'Starting Shopify qty sync…',
        ]);

        if ($logId) {
            service('activityLog')->updateInventoryShopifyQtySyncLog(
                $logId,
                'running',
                'Shopify qty sync running…',
                ['job_id' => $jobId],
            );
        }

        $jobMeta = is_array($job['result'] ?? null) ? $job['result'] : [];
        if (is_string($job['result'] ?? null)) {
            $decoded = json_decode((string) $job['result'], true);
            $jobMeta = is_array($decoded) ? $decoded : [];
        }
        $withReport = ! empty($jobMeta['with_report']);

        try {
            $result = $this->sync->syncAll(
                false,
                function (int $percent, string $message, array $counts) use ($jobId, $withReport): void {
                    $payload = $counts !== [] ? $counts : [];
                    $payload['with_report'] = $withReport;
                    $this->jobs->update($jobId, [
                        'progress_percent' => max(0, min(100, $percent)),
                        'progress_message' => mb_substr($message, 0, 255),
                        'result'           => $payload,
                    ]);
                },
                'job-' . $jobId,
                $withReport,
            );

            $message = service('activityLog')->buildInventoryShopifyQtySyncMessage($result);
            $status  = ((int) ($result['failed'] ?? 0) > 0 && (int) ($result['updated'] ?? 0) === 0)
                ? 'failed'
                : 'completed';

            $this->jobs->update($jobId, [
                'status'           => $status,
                'progress_percent' => 100,
                'progress_message' => $status === 'completed' ? 'Shopify qty sync complete.' : 'Shopify qty sync finished with errors.',
                'result'           => $result,
                'errors'           => $result['errors'] ?? [],
                'finished_at'      => date('Y-m-d H:i:s'),
            ]);

            if ($logId) {
                service('activityLog')->updateInventoryShopifyQtySyncLog($logId, $status, $message, $result);
            } else {
                service('activityLog')->logInventoryShopifyQtySyncResult($result, $status);
            }
        } catch (\Throwable $exception) {
            $errorMessage = 'Shopify qty sync failed: ' . $exception->getMessage();

            $this->jobs->update($jobId, [
                'status'           => 'failed',
                'progress_message' => mb_substr($errorMessage, 0, 255),
                'errors'           => [$exception->getMessage()],
                'finished_at'      => date('Y-m-d H:i:s'),
            ]);

            if ($logId) {
                service('activityLog')->updateInventoryShopifyQtySyncLog(
                    $logId,
                    'failed',
                    $errorMessage,
                    ['job_id' => $jobId, 'error' => $exception->getMessage()],
                );
            } else {
                service('activityLog')->log(
                    'inventory_shopify_qty_sync',
                    'failed',
                    $errorMessage,
                    ['error' => $exception->getMessage()],
                );
            }

            throw $exception;
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getStatus(?int $jobId = null): ?array
    {
        $this->recoverStaleRunningJobs();

        $job = null;

        if ($jobId !== null && $jobId > 0) {
            $job = $this->jobs->find($jobId);
        }

        if ($job === null) {
            $job = $this->jobs->findLatestActive();
        }

        if ($job === null && $jobId !== null && $jobId > 0) {
            return null;
        }

        if ($job === null) {
            return ['status' => 'none', 'is_active' => false];
        }

        $status = (string) ($job['status'] ?? 'none');
        $result = $this->normalizeResult($job['result'] ?? null);

        return [
            'job_id'           => (int) $job['id'],
            'status'           => $status,
            'is_active'        => in_array($status, ['queued', 'running'], true),
            'progress_percent' => (int) ($job['progress_percent'] ?? 0),
            'progress_message' => (string) ($job['progress_message'] ?? ''),
            'result'           => $result,
            'message'          => in_array($status, ['completed', 'failed'], true)
                ? service('activityLog')->buildInventoryShopifyQtySyncMessage($result)
                : (string) ($job['progress_message'] ?? ''),
            'errors'           => is_array($job['errors'] ?? null) ? $job['errors'] : [],
            'last_shopify_qty_sync_at' => $result['synced_at'] ?? null,
            'last_shopify_qty_sync_at_display' => isset($result['synced_at'])
                ? format_log_datetime((string) $result['synced_at'])
                : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function normalizeResult(mixed $result): array
    {
        if (is_array($result)) {
            return $result;
        }

        if (is_object($result)) {
            $decoded = json_decode(json_encode($result), true);

            return is_array($decoded) ? $decoded : [];
        }

        if (is_string($result) && $result !== '') {
            $decoded = json_decode($result, true);

            return is_array($decoded) ? $decoded : [];
        }

        return [];
    }

    private function spawnBackgroundJob(int $jobId): bool
    {
        if (! function_exists('exec')) {
            return false;
        }

        $php     = PHP_BINARY ?: 'php';
        $spark   = ROOTPATH . 'spark';
        $logFile = WRITEPATH . 'logs/inventory-shopify-qty-sync.log';
        $cmd     = sprintf(
            'cd %s && nohup %s %s inventory:sync-qty-to-shopify --job-id %d >> %s 2>&1 &',
            escapeshellarg(ROOTPATH),
            escapeshellarg($php),
            escapeshellarg($spark),
            $jobId,
            escapeshellarg($logFile),
        );

        exec($cmd, $output, $code);

        return $code === 0;
    }

    private function recoverStaleRunningJobs(): void
    {
        $cutoff = date('Y-m-d H:i:s', time() - (self::STALE_RUNNING_MINUTES * 60));

        foreach ($this->jobs->findStaleRunning($cutoff) as $job) {
            $jobId = (int) $job['id'];
            $logId = isset($job['activity_log_id']) ? (int) $job['activity_log_id'] : null;
            $msg   = 'Shopify qty sync stopped or timed out.';

            $this->jobs->update($jobId, [
                'status'           => 'failed',
                'progress_message' => $msg,
                'finished_at'      => date('Y-m-d H:i:s'),
                'errors'           => ['stale'],
            ]);

            if ($logId) {
                service('activityLog')->updateInventoryShopifyQtySyncLog($logId, 'failed', $msg, [
                    'job_id' => $jobId,
                ]);
            }
        }
    }
}
