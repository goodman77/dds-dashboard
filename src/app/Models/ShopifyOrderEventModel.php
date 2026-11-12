<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

class ShopifyOrderEventModel extends Model
{
    protected $table            = 'shopify_order_events';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = [
        'shopify_order_id',
        'order_name',
        'topic',
        'status',
        'activity_log_id',
        'result',
        'error_message',
        'processed_at',
    ];
    protected bool $allowEmptyInserts = false;
    protected bool $updateOnlyChanged = false;
    protected $useTimestamps          = true;
    protected array $casts            = [
        'result' => '?json-array',
    ];

    public function findByOrderAndTopic(int $orderId, string $topic): ?array
    {
        $this->builder = null;

        return $this->where('shopify_order_id', $orderId)
            ->where('topic', $topic)
            ->first();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function findFailed(int $limit = 50): array
    {
        $this->builder = null;

        $rows = $this->where('status', 'failed')
            ->orderBy('id', 'DESC')
            ->findAll(max(1, $limit));

        return is_array($rows) ? $rows : [];
    }
}
