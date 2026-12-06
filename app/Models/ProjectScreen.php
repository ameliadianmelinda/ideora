<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProjectScreen extends Model
{
    protected $fillable = [
        'project_id',
        'slug',
        'name',
        'description',
        'sort_order',
        'status',
        'code',
        'error',
    ];

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }
}
