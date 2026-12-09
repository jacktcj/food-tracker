<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A link for the shop (e.g. the Google Maps link it was filled in from),
     * shown on the dashboard and the map.
     */
    public function up(): void
    {
        Schema::table('shops', function (Blueprint $table) {
            $table->string('link', 2048)->nullable()->after('area');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('shops', function (Blueprint $table) {
            $table->dropColumn('link');
        });
    }
};
