<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Email + password sign-up adds email verification. Every account that exists before it was created
     * through Google or GitHub (which verified the address) or by the seeders, so mark them verified;
     * otherwise they would lose access to invites and be treated as unverified on their next Google sign-in.
     */
    public function up(): void
    {
        DB::table('users')
            ->whereNull('email_verified_at')
            ->update(['email_verified_at' => DB::raw('COALESCE(created_at, CURRENT_TIMESTAMP)')]);
    }

    public function down(): void
    {
        // Data backfill: nothing to undo
    }
};
