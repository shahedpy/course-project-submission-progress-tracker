<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Course extends Model
{
    protected $fillable = ['code', 'title', 'section', 'description'];

    public function users()       { return $this->belongsToMany(User::class)->withPivot('role')->withTimestamps(); }
    public function students()    { return $this->users()->wherePivot('role', 'student'); }
    public function supervisors() { return $this->users()->wherePivot('role', 'supervisor'); }
    public function projects()    { return $this->hasMany(Project::class); }
    public function deadlines()   { return $this->hasMany(Deadline::class); }
}
