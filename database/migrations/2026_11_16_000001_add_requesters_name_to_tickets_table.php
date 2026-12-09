<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('tickets') && ! Schema::hasColumn('tickets', 'requesters_name')) {
            Schema::table('tickets', function (Blueprint $table) {
                $table->string('requesters_name', 250)->nullable();
            });
        }
    }

    public function down(): void
    {
        // Preserve names and any column that existed before this migration.
    }
};
