<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddShopifyQtyToInventory extends Migration
{
    public function up()
    {
        if (! $this->db->tableExists('inventory')) {
            return;
        }

        if ($this->db->fieldExists('shopify_qty', 'inventory')) {
            return;
        }

        $this->forge->addColumn('inventory', [
            'shopify_qty' => [
                'type'       => 'INT',
                'constraint' => 11,
                'null'       => true,
                'after'      => 'shopify_inventory_item_id',
            ],
        ]);
    }

    public function down()
    {
        if (! $this->db->tableExists('inventory')) {
            return;
        }

        if (! $this->db->fieldExists('shopify_qty', 'inventory')) {
            return;
        }

        $this->forge->dropColumn('inventory', 'shopify_qty');
    }
}
