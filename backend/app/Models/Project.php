<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Project extends Model
{
    public const STATUSES = ['pending', 'submitted', 'under_review', 'approved', 'rejected'];

    protected $fillable = ['course_id', 'title', 'description', 'github_url'];
    // owner_id, supervisor_id, status, completion are set by controllers, not mass-assigned

    public function course()          { return $this->belongsTo(Course::class); }
    public function owner()           { return $this->belongsTo(User::class, 'owner_id'); }
    public function supervisor()      { return $this->belongsTo(User::class, 'supervisor_id'); }
    public function submissions()     { return $this->hasMany(Submission::class)->latest('submitted_at'); }
    public function progressReports() { return $this->hasMany(ProgressReport::class)->latest('report_date'); }
    public function documentRequirements() { return $this->hasMany(ProjectDocumentRequirement::class)->oldest(); }
    public function evaluations()     { return $this->hasMany(Evaluation::class)->latest(); }
    public function deadlines()       { return $this->hasMany(Deadline::class); }
    public function statusHistory()   { return $this->hasMany(ProjectStatusHistory::class)->latest('created_at'); }
}
