<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * State and area group the shop list on the dashboard. Nullable because shops
     * saved before this have none yet: `php artisan shops:fill-locations` fills them.
     */
    public function up(): void
    {
        Schema::table('shops', function (Blueprint $table) {
            $table->string('state', 50)->nullable()->index()->after('address');
            $table->string('area', 100)->nullable()->after('state');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('shops', function (Blueprint $table) {
            $table->dropIndex(['state']);
            $table->dropColumn(['state', 'area']);
        });
    }
};
