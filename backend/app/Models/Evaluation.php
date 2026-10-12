<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Evaluation extends Model
{
    protected $fillable = ['submission_id', 'comments', 'score', 'result'];

    public function project()    { return $this->belongsTo(Project::class); }
    public function submission() { return $this->belongsTo(Submission::class); }
    public function reviewer()   { return $this->belongsTo(User::class, 'reviewer_id'); }
}
