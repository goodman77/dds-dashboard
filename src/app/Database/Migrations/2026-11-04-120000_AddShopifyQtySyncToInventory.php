<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddShopifyQtySyncToInventory extends Migration
{
    public function up()
    {
        if (! $this->db->tableExists('inventory')) {
            return;
        }

        $fields = [];

        if (! $this->db->fieldExists('shopify_last_pushed_qty', 'inventory')) {
            $fields['shopify_last_pushed_qty'] = [
                'type'       => 'INT',
                'constraint' => 11,
                'null'       => true,
                'after'      => 'shopify_checked_at',
            ];
        }

        if (! $this->db->fieldExists('shopify_qty_synced_at', 'inventory')) {
            $fields['shopify_qty_synced_at'] = [
                'type'  => 'DATETIME',
                'null'  => true,
                'after' => 'shopify_last_pushed_qty',
            ];
        }

        if ($fields === []) {
            return;
        }

        $this->forge->addColumn('inventory', $fields);

        if ($this->db->fieldExists('shopify_qty_synced_at', 'inventory')) {
            $this->forge->addKey('shopify_qty_synced_at');
        }
    }

    public function down()
    {
        if (! $this->db->tableExists('inventory')) {
            return;
        }

        $drop = [];

        foreach (['shopify_last_pushed_qty', 'shopify_qty_synced_at'] as $column) {
            if ($this->db->fieldExists($column, 'inventory')) {
                $drop[] = $column;
            }
        }

        if ($drop !== []) {
            $this->forge->dropColumn('inventory', $drop);
        }
    }
}
