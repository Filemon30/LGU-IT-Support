<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        foreach ([['tickets', 'ticket_status'], ['ticket_status_history', 'old_status'], ['ticket_status_history', 'new_status']] as [$table, $column]) {
            $info = DB::selectOne('SELECT COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?', [$table, $column]);
            if (! $info || ! str_starts_with(strtolower($info->COLUMN_TYPE), 'enum(') || str_contains($info->COLUMN_TYPE, "'On Hold'")) {
                continue;
            }

            $type = substr($info->COLUMN_TYPE, 0, -1).",'On Hold')";
            $nullable = $info->IS_NULLABLE === 'YES' ? 'NULL' : 'NOT NULL';
            $defaultValue = $info->COLUMN_DEFAULT;
            if ($defaultValue === null || strtoupper($defaultValue) === 'NULL') {
                $default = $info->IS_NULLABLE === 'YES' ? ' DEFAULT NULL' : '';
            } else {
                $default = ' DEFAULT '.(str_starts_with($defaultValue, "'") ? $defaultValue : DB::getPdo()->quote($defaultValue));
            }
            DB::statement("ALTER TABLE `$table` MODIFY `$column` $type $nullable$default");
        }
    }

    public function down(): void
    {
        // Preserve existing On Hold tickets and their history.
    }
};
