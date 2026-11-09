<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\InventoryShopifyMatchJobModel;

class InventoryShopifyMatchJobService
{
    private const STALE_RUNNING_MINUTES = 15;

    public function __construct(
        private readonly InventoryShopifyMatchJobModel $jobs,
        private readonly InventoryShopifyMatchService $match,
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
                    'A Shopify match is already %s (job #%d). Wait for it to finish.',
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
            'progress_message' => 'Shopify match queued…',
            'result'           => ['with_report' => $withReport],
        ]);

        $logId = service('activityLog')->log(
            'inventory_shopify_match',
            'queued',
            $withReport
                ? 'Shopify product match queued (with CSV report). Matching active SKUs case-insensitively.'
                : 'Shopify product match queued. Matching active SKUs case-insensitively.',
            ['job_id' => $jobId, 'with_report' => $withReport],
            $userId,
            $jobId,
        );

        $this->jobs->update($jobId, ['activity_log_id' => $logId]);

        $spawned = $this->spawnBackgroundJob($jobId);

        if (! $spawned) {
            // Fallback: run inline if background spawn is unavailable.
            try {
                $this->run($jobId);

                return [
                    'queued'  => true,
                    'spawned' => false,
                    'message' => 'Shopify match finished.',
                    'job_id'  => $jobId,
                ];
            } catch (\Throwable $exception) {
                return [
                    'queued'  => false,
                    'spawned' => false,
                    'message' => 'Shopify match failed: ' . $exception->getMessage(),
                    'job_id'  => $jobId,
                ];
            }
        }

        return [
            'queued'  => true,
            'spawned' => true,
            'message' => 'Shopify match started. Progress will appear below.',
            'job_id'  => $jobId,
        ];
    }

    /**
     * Cron entrypoint: run the next queued Shopify match job (shared hosting safe).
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
                'message'   => sprintf('Shopify match job %d is already running.', $running['id']),
            ];
        }

        $queued = $this->jobs->getOldestQueued();

        if ($queued === null) {
            return [
                'processed' => false,
                'action'    => 'idle',
                'message'   => 'No queued Shopify match jobs.',
            ];
        }

        $jobId = (int) $queued['id'];

        if ($this->spawnBackgroundJob($jobId)) {
            return [
                'processed' => true,
                'action'    => 'started',
                'job_id'    => $jobId,
                'message'   => sprintf('Shopify match job %d started in the background.', $jobId),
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
            'message'   => sprintf('Shopify match job %d finished.', $jobId),
        ];
    }

    public function run(int $jobId): void
    {
        $job = $this->jobs->find($jobId);

        if ($job === null) {
            throw new \InvalidArgumentException(sprintf('Shopify match job #%d was not found.', $jobId));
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
            'progress_message' => 'Starting Shopify match…',
        ]);

        if ($logId) {
            service('activityLog')->updateInventoryShopifyMatchLog(
                $logId,
                'running',
                'Shopify product match running…',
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
            $result = $this->match->matchAll(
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

            $message = service('activityLog')->buildInventoryShopifyMatchMessage($result);

            $this->jobs->update($jobId, [
                'status'           => 'completed',
                'progress_percent' => 100,
                'progress_message' => 'Shopify match complete.',
                'result'           => $result,
                'finished_at'      => date('Y-m-d H:i:s'),
            ]);

            if ($logId) {
                service('activityLog')->updateInventoryShopifyMatchLog($logId, 'completed', $message, $result);
            } else {
                service('activityLog')->logInventoryShopifyMatchResult($result, 'completed');
            }
        } catch (\Throwable $exception) {
            $errorMessage = 'Shopify product match failed: ' . $exception->getMessage();

            $this->jobs->update($jobId, [
                'status'           => 'failed',
                'progress_message' => mb_substr($errorMessage, 0, 255),
                'errors'           => [$exception->getMessage()],
                'finished_at'      => date('Y-m-d H:i:s'),
            ]);

            if ($logId) {
                service('activityLog')->updateInventoryShopifyMatchLog(
                    $logId,
                    'failed',
                    $errorMessage,
                    ['job_id' => $jobId, 'error' => $exception->getMessage()],
                );
            } else {
                service('activityLog')->log(
                    'inventory_shopify_match',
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

        $status  = (string) ($job['status'] ?? 'none');
        $result  = $this->normalizeResult($job['result'] ?? null);
        $percent = (int) ($job['progress_percent'] ?? 0);

        return [
            'job_id'           => (int) $job['id'],
            'status'           => $status,
            'is_active'        => in_array($status, ['queued', 'running'], true),
            'progress_percent' => $percent,
            'progress_message' => (string) ($job['progress_message'] ?? ''),
            'result'           => $result,
            'message'          => $status === 'completed'
                ? service('activityLog')->buildInventoryShopifyMatchMessage($result)
                : (string) ($job['progress_message'] ?? ''),
            'errors'           => is_array($job['errors'] ?? null) ? $job['errors'] : [],
            'last_shopify_check_at' => $result['checked_at'] ?? null,
            'last_shopify_check_at_display' => isset($result['checked_at'])
                ? format_log_datetime((string) $result['checked_at'])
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
        $logFile = WRITEPATH . 'logs/inventory-shopify-match.log';
        $cmd     = sprintf(
            'cd %s && nohup %s %s inventory:match-shopify --job-id %d >> %s 2>&1 &',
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
            $msg   = 'Shopify product match stopped or timed out.';

            $this->jobs->update($jobId, [
                'status'           => 'failed',
                'progress_message' => $msg,
                'finished_at'      => date('Y-m-d H:i:s'),
                'errors'           => ['stale'],
            ]);

            if ($logId) {
                service('activityLog')->updateInventoryShopifyMatchLog($logId, 'failed', $msg, [
                    'job_id' => $jobId,
                ]);
            }
        }
    }
}
