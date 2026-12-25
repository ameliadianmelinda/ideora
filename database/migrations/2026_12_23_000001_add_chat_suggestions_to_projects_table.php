<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Up to 3 change ideas for the studio chat, written by the AI for this project together with the spec
     * (new project and every chat change). Null for older projects: the studio then shows general ideas.
     */
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->json('chat_suggestions')->nullable()->after('ui_style');
        });
    }

    public function down(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->dropColumn('chat_suggestions');
        });
    }
};
