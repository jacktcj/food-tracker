<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Each "Add shop" form carries a one-time token. The unique index makes the
     * database refuse a second shop from the same form (double-clicks, resends).
     */
    public function up(): void
    {
        Schema::table('shops', function (Blueprint $table) {
            $table->uuid('form_token')->nullable()->unique()->after('user_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('shops', function (Blueprint $table) {
            $table->dropUnique(['form_token']);
            $table->dropColumn('form_token');
        });
    }
};
