<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A milestone of a project's work plan (Odoo Project style): a name, a target day and a goal.
 * Its tasks are rows of the roadmaps table.
 */
class Milestone extends Model
{
    protected $fillable = [
        'project_id',
        'code',
        'name',
        'deadline_day',
        'goal',
    ];

    protected $casts = [
        'deadline_day' => 'integer',
    ];

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(Roadmap::class)->orderBy('id');
    }
}
