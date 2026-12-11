<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const INDEXES = [
        'tickets' => [
            'tickets_created_id_idx' => ['created_at', 'ticket_id'],
            'tickets_assignee_created_id_idx' => ['assigned_to', 'created_at', 'ticket_id'],
            'tickets_status_updated_id_idx' => ['ticket_status', 'updated_at', 'ticket_id'],
        ],
        'notifications' => [
            'notifications_user_status_idx' => ['user_id', 'notification_status'],
            'notifications_user_created_id_idx' => ['user_id', 'created_at', 'notification_id'],
        ],
        'ticket_status_history' => [
            'ticket_history_ticket_status_id_idx' => ['ticket_id', 'new_status', 'history_id'],
        ],
        'admin_transactions' => [
            'admin_transactions_created_id_idx' => ['created_at', 'admin_transaction_id'],
        ],
    ];

    public function up(): void
    {
        foreach (self::INDEXES as $table => $indexes) {
            $existing = array_column(Schema::getIndexes($table), 'columns');
            foreach ($indexes as $name => $columns) {
                if (! in_array($columns, $existing, true)) {
                    Schema::table($table, fn (Blueprint $blueprint) => $blueprint->index($columns, $name));
                }
            }
        }
    }

    public function down(): void
    {
        foreach (self::INDEXES as $table => $indexes) {
            foreach (array_keys($indexes) as $name) {
                if (Schema::hasIndex($table, $name)) {
                    Schema::table($table, fn (Blueprint $blueprint) => $blueprint->dropIndex($name));
                }
            }
        }
    }
};
