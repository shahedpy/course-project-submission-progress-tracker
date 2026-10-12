<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProjectStatusHistory extends Model
{
    public const UPDATED_AT = null;
    protected $fillable = ['project_id', 'actor_id', 'old_status', 'new_status'];

    public function project() { return $this->belongsTo(Project::class); }
    public function actor()   { return $this->belongsTo(User::class, 'actor_id'); }
}
