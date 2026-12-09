<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('categories', 'service_id')) {
            Schema::table('categories', function (Blueprint $table) {
                $table->unsignedInteger('service_id')->nullable();
                $table->foreign('service_id')->references('service_id')->on('services');
            });
        }

        if (! Schema::hasTable('system_settings')) {
            Schema::create('system_settings', function (Blueprint $table) {
                $table->increments('setting_id');
                $table->string('system_name', 100)->default('City of Biringan EnchantaTech');
                $table->string('timezone', 50)->default('Asia/Manila');
                $table->string('date_format', 3)->default('mdy');
                $table->boolean('ticket_alerts')->default(true);
                $table->boolean('alert_sound')->default(false);
                $table->timestamps();
            });
        }

        // Extend legacy MySQL enums without removing any existing permitted values.
        if (DB::getDriverName() === 'mysql') {
            foreach (['action_type' => 'System Preferences Updated', 'entity_type' => 'System Settings'] as $column => $value) {
                $info = DB::selectOne('SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?', ['admin_transactions', $column]);
                if ($info && str_starts_with(strtolower($info->COLUMN_TYPE), 'enum(') && ! str_contains($info->COLUMN_TYPE, "'".$value."'")) {
                    $type = substr($info->COLUMN_TYPE, 0, -1).','.DB::getPdo()->quote($value).')';
                    DB::statement("ALTER TABLE `admin_transactions` MODIFY `$column` $type NOT NULL");
                }
            }
        }
    }

    public function down(): void
    {
        // Keep existing settings, relationships and audit history when rolling back.
    }
};
