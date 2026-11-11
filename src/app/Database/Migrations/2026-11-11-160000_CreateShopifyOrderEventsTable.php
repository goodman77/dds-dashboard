<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateShopifyOrderEventsTable extends Migration
{
    public function up()
    {
        if ($this->db->tableExists('shopify_order_events')) {
            return;
        }

        $this->forge->addField([
            'id' => [
                'type'           => 'INT',
                'unsigned'       => true,
                'auto_increment' => true,
            ],
            'shopify_order_id' => [
                'type'       => 'BIGINT',
                'unsigned'   => true,
            ],
            'order_name' => [
                'type'       => 'VARCHAR',
                'constraint' => 64,
                'null'       => true,
            ],
            'topic' => [
                'type'       => 'VARCHAR',
                'constraint' => 64,
                'default'    => 'orders/paid',
            ],
            'status' => [
                'type'       => 'ENUM',
                'constraint' => ['processing', 'completed', 'failed', 'ignored'],
                'default'    => 'processing',
            ],
            'activity_log_id' => [
                'type'     => 'INT',
                'unsigned' => true,
                'null'     => true,
            ],
            'result' => [
                'type' => 'JSON',
                'null' => true,
            ],
            'error_message' => [
                'type'       => 'VARCHAR',
                'constraint' => 500,
                'null'       => true,
            ],
            'processed_at' => [
                'type' => 'DATETIME',
                'null' => true,
            ],
            'created_at' => [
                'type' => 'DATETIME',
                'null' => true,
            ],
            'updated_at' => [
                'type' => 'DATETIME',
                'null' => true,
            ],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['shopify_order_id', 'topic'], 'shopify_order_topic');
        $this->forge->addKey('status');
        $this->forge->createTable('shopify_order_events');
    }

    public function down()
    {
        $this->forge->dropTable('shopify_order_events', true);
    }
}
