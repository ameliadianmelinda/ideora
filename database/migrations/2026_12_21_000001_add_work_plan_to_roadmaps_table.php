<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Work plan in the style of Odoo Project: milestones plus richer tasks (the roadmaps table).
 * Every new roadmap column is nullable, so projects generated before this keep working as a plain list.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('milestones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('code', 20)->nullable();
            $table->string('name');
            $table->unsignedSmallInteger('deadline_day')->nullable();
            $table->text('goal')->nullable();
            $table->timestamps();
        });

        Schema::table('roadmaps', function (Blueprint $table) {
            $table->foreignId('milestone_id')->nullable()->after('project_id')->constrained()->nullOnDelete();
            $table->string('code', 20)->nullable()->after('milestone_id');
            $table->unsignedTinyInteger('priority')->default(0)->after('icon');
            $table->decimal('allocated_hours', 6, 1)->nullable()->after('priority');
            $table->string('assignee_role', 100)->nullable()->after('allocated_hours');
            $table->json('tags')->nullable()->after('assignee_role');
            $table->json('requirement_refs')->nullable()->after('tags');
            $table->json('blocked_by')->nullable()->after('requirement_refs');
            $table->json('sub_tasks')->nullable()->after('blocked_by');
        });
    }

    public function down(): void
    {
        Schema::table('roadmaps', function (Blueprint $table) {
            $table->dropConstrainedForeignId('milestone_id');
            $table->dropColumn(['code', 'priority', 'allocated_hours', 'assignee_role', 'tags', 'requirement_refs', 'blocked_by', 'sub_tasks']);
        });

        Schema::dropIfExists('milestones');
    }
};
