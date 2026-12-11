<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Folder names were kept unique with the name column's collation, which on
     * TiDB/MySQL (utf8mb4_unicode_ci) also treats different emoji and accents
     * as the same: "Must try 🍜" clashed with "Must try 🍰", "Cafe" with "Café".
     * Compare a lower-cased copy of the name exactly instead.
     */
    public function up(): void
    {
        // Nullable: while a deploy starts, the previous version (which doesn't
        // know this column) may still add folders; theirs simply stay NULL.
        Schema::table('wishlists', function (Blueprint $table) {
            $key = $table->string('name_key', 50)->nullable()->after('name');
            if (Schema::getConnection()->getDriverName() === 'mysql') {
                $key->collation('utf8mb4_bin'); // exact comparison
            }
        });

        DB::table('wishlists')->orderBy('id')->select('id', 'name')->each(function ($folder) {
            DB::table('wishlists')->where('id', $folder->id)->update(['name_key' => mb_strtolower($folder->name)]);
        });

        // Add the new index before dropping the old one.
        Schema::table('wishlists', function (Blueprint $table) {
            $table->unique(['user_id', 'name_key']);
        });
        Schema::table('wishlists', function (Blueprint $table) {
            $table->dropUnique(['user_id', 'name']);
        });
    }

    public function down(): void
    {
        Schema::table('wishlists', function (Blueprint $table) {
            $table->unique(['user_id', 'name']);
        });
        Schema::table('wishlists', function (Blueprint $table) {
            $table->dropUnique(['user_id', 'name_key']);
            $table->dropColumn('name_key');
        });
    }
};
