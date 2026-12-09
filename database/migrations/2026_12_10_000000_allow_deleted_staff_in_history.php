<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Keep historical records when a staff account is permanently removed.
        $references = [
            'tickets' => ['assigned_to'],
            'ticket_assignments' => ['assigned_to', 'assigned_by'],
            'ticket_status_history' => ['changed_by'],
            'ticket_comments' => ['user_id'],
            'ticket_attachments' => ['uploaded_by'],
            'admin_transactions' => ['handled_by'],
            'knowledge_base' => ['created_by', 'updated_by'],
        ];

        foreach ($references as $tableName => $columns) {
            $definitions = collect(Schema::getColumns($tableName))->keyBy('name');
            $changes = array_filter($columns, fn ($column) => ! $definitions[$column]['nullable']);

            if ($changes === []) {
                continue;
            }

            $foreignKeys = array_filter(
                Schema::getForeignKeys($tableName),
                fn ($foreign) => $foreign['foreign_table'] === 'users'
                    && array_intersect($foreign['columns'], $changes) !== []
            );

            Schema::table($tableName, function (Blueprint $table) use ($changes, $definitions, $foreignKeys) {
                foreach ($foreignKeys as $foreign) {
                    $table->dropForeign(DB::getDriverName() === 'sqlite' ? $foreign['columns'] : $foreign['name']);
                }

                foreach ($changes as $column) {
                    // Legacy knowledge-base installations use BIGINT instead of INT.
                    $definition = $definitions[$column];
                    $type = str_contains(strtolower($definition['type_name']), 'bigint') ? 'bigInteger' : 'integer';
                    $field = $table->{$type}($column)->nullable();

                    if (str_contains(strtolower($definition['type']), 'unsigned')) {
                        $field->unsigned();
                    }

                    $field->change();
                }

                foreach ($foreignKeys as $foreign) {
                    $table->foreign($foreign['columns'], $foreign['name'])
                        ->references($foreign['foreign_columns'])
                        ->on($foreign['foreign_table'])
                        ->onUpdate($foreign['on_update'])
                        ->nullOnDelete();
                }
            });
        }
    }

    public function down(): void
    {
        // Historical rows can now have NULL actors; never discard them on rollback.
    }
};
