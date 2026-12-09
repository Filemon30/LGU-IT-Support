<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('requesters') && ! Schema::hasColumn('requesters', 'requesters_name')) {
            Schema::table('requesters', function (Blueprint $table) {
                $table->string('requesters_name', 250)->nullable();
            });
        }
    }

    public function down(): void
    {
        // The column may have existed before this migration; preserve its data.
    }
};
