<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Project Studio: chat history with the AI and generated UI screens.
     */
    public function up(): void
    {
        Schema::create('project_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('role', 20); // user | assistant
            $table->text('content');
            $table->json('meta')->nullable(); // e.g. {"type":"ui_offer","recommended":"web"}
            $table->timestamps();
        });

        Schema::create('project_screens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('slug', 60);
            $table->string('name', 120);
            $table->text('description')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->string('status', 20)->default('pending'); // pending | ready | failed
            $table->longText('code')->nullable();
            $table->string('error', 500)->nullable();
            $table->timestamps();
        });

        Schema::table('projects', function (Blueprint $table) {
            $table->string('ui_platform', 20)->nullable()->after('first_deployment_cost');
            $table->string('ui_theme', 20)->nullable()->after('ui_platform');
            $table->unsignedInteger('ui_generation_count')->default(0)->after('ui_theme');
        });
    }

    public function down(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->dropColumn(['ui_platform', 'ui_theme', 'ui_generation_count']);
        });

        Schema::dropIfExists('project_screens');
        Schema::dropIfExists('project_messages');
    }
};
