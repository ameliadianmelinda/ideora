<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One task of a project's work plan. Projects generated before milestones existed only fill
 * title, time, icon and description; the other columns stay empty for them.
 */
class Roadmap extends Model
{
    use HasFactory;

    protected $fillable = [
        'project_id',
        'milestone_id',
        'code',
        'title',
        'time',
        'icon',
        'priority',
        'allocated_hours',
        'assignee_role',
        'tags',
        'requirement_refs',
        'blocked_by',
        'sub_tasks',
        'description',
    ];

    protected $casts = [
        'priority' => 'integer',
        'allocated_hours' => 'float',
        'tags' => 'array',
        'requirement_refs' => 'array',
        'blocked_by' => 'array',
        'sub_tasks' => 'array',
    ];

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function milestone(): BelongsTo
    {
        return $this->belongsTo(Milestone::class);
    }
}
