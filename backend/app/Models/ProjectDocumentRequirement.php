<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class ProjectDocumentRequirement extends Model
{
    protected $fillable = [
        'title',
        'description',
        'file_type',
        'example_file_path',
        'example_file_name',
    ];

    protected $hidden = ['example_file_path'];

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function submissions(): HasMany
    {
        return $this->hasMany(ProjectDocumentSubmission::class, 'requirement_id');
    }

    public function latestSubmission(): HasOne
    {
        return $this->hasOne(ProjectDocumentSubmission::class, 'requirement_id')->latestOfMany();
    }
}
