<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Design direction of a project's UI prototype (palette, typography, shape, density, imagery),
     * chosen by the AI when the screens are planned. See App\Services\UiDesignSystem.
     */
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->json('ui_style')->nullable()->after('ui_theme');
        });
    }

    public function down(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->dropColumn('ui_style');
        });
    }
};
