<?php

namespace Database\Seeders;

use App\Models\Course;
use App\Models\User;
use Illuminate\Database\Seeder;
use LogicException;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        Course::firstOrCreate(
            ['code' => 'CSE-474'],
            ['title' => 'Web Database Programming Lab', 'section' => '03'],
        );

        $adminConfig = config('cpspt.admin');
        $password = $adminConfig['password'];
        if ($password === null || $password === '') {
            return;
        }
        if (strlen($password) < 16) {
            throw new LogicException('CPSPT_ADMIN_PASSWORD must be at least 16 characters.');
        }

        $admin = User::updateOrCreate(
            ['username' => $adminConfig['username']],
            [
                'name' => $adminConfig['name'],
                'email' => $adminConfig['email'],
                'password' => $password,
            ],
        );
        $admin->role = User::ADMIN;
        $admin->save();
    }
}
