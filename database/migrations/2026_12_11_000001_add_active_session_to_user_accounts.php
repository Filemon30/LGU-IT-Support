<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('user_accounts', function (Blueprint $table) {
            $table->char('active_session_hash', 64)->nullable();
            $table->unsignedBigInteger('active_session_last_activity')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('user_accounts', function (Blueprint $table) {
            $table->dropColumn(['active_session_hash', 'active_session_last_activity']);
        });
    }
};
