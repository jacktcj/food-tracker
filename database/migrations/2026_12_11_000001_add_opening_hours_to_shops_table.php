<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A shop's opening hours, as people write them ("Daily 8am–10pm", or one
     * line per day as Google Maps lists them). Optional.
     */
    public function up(): void
    {
        Schema::table('shops', function (Blueprint $table) {
            $table->string('opening_hours', 500)->nullable()->after('description');
        });
    }

    public function down(): void
    {
        Schema::table('shops', function (Blueprint $table) {
            $table->dropColumn('opening_hours');
        });
    }
};
