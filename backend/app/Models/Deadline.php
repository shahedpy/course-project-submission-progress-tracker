<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Deadline extends Model
{
    protected $fillable = ['course_id', 'project_id', 'title', 'due_at'];
    protected $casts = ['due_at' => 'datetime'];

    public function course()  { return $this->belongsTo(Course::class); }
    public function project() { return $this->belongsTo(Project::class); }
    public function creator() { return $this->belongsTo(User::class, 'created_by'); }

    public function isOverdue(): bool { return $this->due_at->isPast(); }
}
