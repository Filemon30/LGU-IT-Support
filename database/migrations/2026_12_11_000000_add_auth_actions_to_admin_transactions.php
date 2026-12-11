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

        $column = DB::selectOne(
            'SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            ['admin_transactions', 'action_type']
        );

        if (! $column || ! str_starts_with(strtolower($column->COLUMN_TYPE), 'enum(')) {
            return;
        }

        $type = $column->COLUMN_TYPE;
        foreach (['User Login', 'User Logout'] as $action) {
            $value = DB::getPdo()->quote($action);
            if (! str_contains($type, $value)) {
                $type = substr($type, 0, -1).','.$value.')';
            }
        }

        if ($type !== $column->COLUMN_TYPE) {
            DB::statement("ALTER TABLE `admin_transactions` MODIFY `action_type` $type NOT NULL");
        }
    }

    public function down(): void
    {
        // Keep both actions valid for existing audit records.
    }
};
