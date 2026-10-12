<?php

namespace Database\Seeders;

use App\Models\Course;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $make = function (string $name, string $username, string $role, string $password = 'password') {
            $u = User::create([
                'name' => $name, 'username' => $username,
                'email' => "$username@cpspt.test", 'password' => $password,
            ]);
            $u->role = $role;   // role set explicitly, never via mass assignment
            $u->save();
            return $u;
        };

        $admin      = $make('System Admin', 'admin', User::ADMIN);
        $demo       = $make('BUBT Evaluator', 'bubt', User::ADMIN, 'Bubt123#'); // demo login from submission
        $supervisor = $make('Demo Supervisor', 'supervisor', User::SUPERVISOR);
        $student    = $make('Demo Student', 'student', User::STUDENT);

        $course = Course::create([
            'code' => 'CSE-474', 'title' => 'Web Database Programming Lab', 'section' => '03',
        ]);
        $course->users()->attach($supervisor->id, ['role' => 'supervisor']);
        $course->users()->attach($student->id,    ['role' => 'student']);
    }
}
