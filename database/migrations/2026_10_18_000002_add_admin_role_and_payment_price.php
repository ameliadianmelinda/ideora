<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Admin panel: users get a role (user | admin) and token purchases keep the Rupiah amount that was paid.
 */
return new class extends Migration
{
    /** Package prices when this migration was written, to fill in the top ups made before it. */
    private const PACKAGE_PRICES = [
        'Starter Pack' => 19000,
        'Popular Pack' => 49000,
        'Developer Pack' => 99000,
    ];

    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('role', 20)->default('user')->after('avatar'); // user | admin
        });

        Schema::table('workspace_transactions', function (Blueprint $table) {
            $table->unsignedInteger('price')->nullable()->after('amount'); // Rupiah paid, top_up only
        });

        foreach (self::PACKAGE_PRICES as $package => $price) {
            DB::table('workspace_transactions')
                ->where('type', 'top_up')
                ->whereNull('price')
                ->where('description', 'like', "%{$package}%")
                ->update(['price' => $price]);
        }
    }

    public function down(): void
    {
        Schema::table('workspace_transactions', function (Blueprint $table) {
            $table->dropColumn('price');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('role');
        });
    }
};
