<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

class ActivityLogModel extends Model
{
    protected $table            = 'activity_logs';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = [
        'user_id',
        'action',
        'status',
        'message',
        'details',
        'reference_id',
        'created_at',
        'updated_at',
    ];
    protected bool $allowEmptyInserts = false;
    protected bool $updateOnlyChanged = false;
    protected $useTimestamps         = true;
    protected $createdField          = 'created_at';
    protected $updatedField          = 'updated_at';
    protected array $casts            = [
        'details' => '?json-array',
    ];

    /**
     * @param array<string, mixed>|null $details
     */
    public function record(
        string $action,
        string $status,
        string $message,
        ?array $details = null,
        ?int $userId = null,
        ?int $referenceId = null,
    ): int {
        $now  = date('Y-m-d H:i:s');
        $data = [
            'user_id'      => $userId,
            'action'       => $action,
            'status'       => $status,
            'message'      => mb_substr($message, 0, 500),
            'details'      => $details,
            'reference_id' => $referenceId,
        ];

        if ($this->isTerminalStatus($status)) {
            $data['updated_at'] = $now;
        }

        $this->insert($data);

        return (int) $this->getInsertID();
    }

    public function updateEntry(int $id, string $status, string $message, ?array $details = null): bool
    {
        return $this->update($id, [
            'status'  => $status,
            'message' => mb_substr($message, 0, 500),
            'details' => $details,
        ]);
    }

    private function isTerminalStatus(string $status): bool
    {
        return in_array($status, ['completed', 'failed', 'cancelled'], true);
    }

    /**
     * @return list<string>
     */
    public function statusOptions(): array
    {
        return ['completed', 'failed', 'cancelled', 'running', 'queued'];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function paginateLogs(
        ?string $action,
        int $perPage = 50,
        string $group = 'logs',
        ?string $status = null,
    ): array {
        $this->builder = null;

        if ($action !== null && $action !== '') {
            $this->where('action', $action);
        } else {
            $this->whereIn('action', array_keys($this->actionLabels()));
        }

        if ($status !== null && $status !== '') {
            $this->where('status', $status);
        }

        return $this->orderBy('created_at', 'DESC')
            ->orderBy('id', 'DESC')
            ->paginate($perPage, $group);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function getRecent(int $limit = 5): array
    {
        $this->builder = null;

        return $this->whereIn('action', array_keys($this->actionLabels()))
            ->orderBy('created_at', 'DESC')
            ->orderBy('id', 'DESC')
            ->limit($limit)
            ->findAll();
    }

    /**
     * @return array<string, string>
     */
    public function actionLabels(): array
    {
        return [
            'inventory_import'            => 'Inventory Import',
            'inventory_reconcile'         => 'Sheet Reconcile',
            'inventory_qty_sync'          => 'Net32 Qty Sync',
            'inventory_shipstation_check' => 'ShipStation Location Sync',
            'inventory_shopify_match'     => 'Shopify Product Match',
            'inventory_shopify_qty_sync'  => 'Shopify Qty Sync',
            'inventory_shopify_override'  => 'Shopify Qty Update',
            'inventory_shopify_sale'      => 'Shopify Sale',
            'edit_qty'                    => 'Edit',
            'inventory_delete'            => 'Delete',
        ];
    }
}
