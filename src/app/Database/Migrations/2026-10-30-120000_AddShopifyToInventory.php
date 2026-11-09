<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddShopifyToInventory extends Migration
{
    public function up()
    {
        if (! $this->db->tableExists('inventory')) {
            return;
        }

        $fields = [];

        if (! $this->db->fieldExists('shopify_exists', 'inventory')) {
            $fields['shopify_exists'] = [
                'type'       => 'TINYINT',
                'constraint' => 1,
                'null'       => true,
                'after'      => 'shipstation_location_matches',
            ];
        }

        if (! $this->db->fieldExists('shopify_inventory_item_id', 'inventory')) {
            $fields['shopify_inventory_item_id'] = [
                'type'       => 'VARCHAR',
                'constraint' => 128,
                'null'       => true,
                'after'      => 'shopify_exists',
            ];
        }

        if (! $this->db->fieldExists('shopify_checked_at', 'inventory')) {
            $fields['shopify_checked_at'] = [
                'type'  => 'DATETIME',
                'null'  => true,
                'after' => 'shopify_inventory_item_id',
            ];
        }

        if ($fields === []) {
            return;
        }

        $this->forge->addColumn('inventory', $fields);

        if ($this->db->fieldExists('shopify_exists', 'inventory')) {
            $this->forge->addKey('shopify_exists');
        }

        if ($this->db->fieldExists('shopify_checked_at', 'inventory')) {
            $this->forge->addKey('shopify_checked_at');
        }
    }

    public function down()
    {
        if (! $this->db->tableExists('inventory')) {
            return;
        }

        $drop = [];

        foreach ([
            'shopify_exists',
            'shopify_inventory_item_id',
            'shopify_checked_at',
        ] as $column) {
            if ($this->db->fieldExists($column, 'inventory')) {
                $drop[] = $column;
            }
        }

        if ($drop !== []) {
            $this->forge->dropColumn('inventory', $drop);
        }
    }
}
