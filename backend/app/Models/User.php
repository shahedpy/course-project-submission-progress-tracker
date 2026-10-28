<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    public const STUDENT = 'student';

    public const SUPERVISOR = 'supervisor';

    public const ADMIN = 'admin';

    protected $fillable = [
        'name',
        'username',
        'email',
        'password',
        'student_id',
        'department',
        'section',
        'intake',
    ];
    // Role is assigned explicitly by trusted account-management workflows.

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return ['email_verified_at' => 'datetime', 'password' => 'hashed'];
    }

    public function isAdmin(): bool
    {
        return $this->role === self::ADMIN;
    }

    public function isSupervisor(): bool
    {
        return $this->role === self::SUPERVISOR;
    }

    public function isStudent(): bool
    {
        return $this->role === self::STUDENT;
    }

    public function courses()
    {
        return $this->belongsToMany(Course::class)->withPivot('role')->withTimestamps();
    }

    public function ownedProjects()
    {
        return $this->hasMany(Project::class, 'owner_id');
    }

    public function supervisedProjects()
    {
        return $this->hasMany(Project::class, 'supervisor_id');
    }
}
