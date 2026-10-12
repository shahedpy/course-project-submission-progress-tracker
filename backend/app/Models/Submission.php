<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Submission extends Model
{
    protected $fillable = ['type', 'document_path', 'source_url', 'notes'];
    protected $casts = ['submitted_at' => 'datetime'];

    public function project()   { return $this->belongsTo(Project::class); }
    public function submitter() { return $this->belongsTo(User::class, 'submitted_by'); }
}
