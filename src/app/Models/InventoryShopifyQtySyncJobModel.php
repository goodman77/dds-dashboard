<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

class InventoryShopifyQtySyncJobModel extends Model
{
    protected $table            = 'inventory_shopify_qty_sync_jobs';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = [
        'user_id',
        'activity_log_id',
        'status',
        'progress_percent',
        'progress_message',
        'result',
        'errors',
        'started_at',
        'finished_at',
    ];
    protected bool $allowEmptyInserts = false;
    protected bool $updateOnlyChanged = false;
    protected $useTimestamps         = true;
    protected array $casts            = [
        'result' => '?json-array',
        'errors' => '?json-array',
    ];

    public function findLatestActive(): ?array
    {
        $this->builder = null;

        return $this->whereIn('status', ['queued', 'running'])
            ->orderBy('id', 'DESC')
            ->first();
    }

    public function getRunning(): ?array
    {
        $this->builder = null;

        return $this->where('status', 'running')
            ->orderBy('id', 'ASC')
            ->first();
    }

    public function getOldestQueued(): ?array
    {
        $this->builder = null;

        return $this->where('status', 'queued')
            ->orderBy('id', 'ASC')
            ->first();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function findStaleRunning(string $cutoff): array
    {
        $this->builder = null;

        return $this->where('status', 'running')
            ->groupStart()
                ->where('updated_at <', $cutoff)
                ->orWhere('updated_at', null)
            ->groupEnd()
            ->findAll();
    }
}
