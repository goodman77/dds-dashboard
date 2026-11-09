<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddShopifyQtyOverrideToInventory extends Migration
{
    public function up()
    {
        if (! $this->db->tableExists('inventory')) {
            return;
        }

        if ($this->db->fieldExists('shopify_qty_override', 'inventory')) {
            return;
        }

        $this->forge->addColumn('inventory', [
            'shopify_qty_override' => [
                'type'       => 'INT',
                'constraint' => 11,
                'null'       => true,
                'after'      => 'shopify_inventory_item_id',
            ],
        ]);

        $this->forge->addKey('shopify_qty_override');
    }

    public function down()
    {
        if (! $this->db->tableExists('inventory')) {
            return;
        }

        if (! $this->db->fieldExists('shopify_qty_override', 'inventory')) {
            return;
        }

        $this->forge->dropColumn('inventory', 'shopify_qty_override');
    }
}
