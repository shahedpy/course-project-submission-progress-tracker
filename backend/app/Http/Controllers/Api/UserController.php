<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UserController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user()->isAdmin(), 403);
        $validated = $request->validate([
            'role' => ['sometimes', 'in:student,supervisor,admin'],
        ]);

        $users = User::query()
            ->select(['id', 'name', 'username', 'student_id', 'department', 'section', 'intake', 'designation', 'avatar_path', 'must_change_password', 'role'])
            ->when($validated['role'] ?? null, fn ($query, string $role) => $query->where('role', $role))
            ->orderBy('name')
            ->get();

        return response()->json(['users' => $users]);
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'username' => ['required', 'string', 'alpha_dash', 'max:50', 'unique:users,username'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'role' => ['required', 'in:student,supervisor'],
            'student_id' => ['required_if:role,student', 'nullable', 'string', 'max:20', 'unique:users,student_id'],
            'department' => ['required_if:role,student', 'nullable', 'string', 'max:100'],
            'section' => ['required_if:role,student', 'nullable', 'string', 'max:50'],
            'intake' => ['required_if:role,student', 'nullable', 'string', 'max:20'],
            'designation' => ['nullable', 'string', 'max:100'],
        ]);

        $user = User::create($validated);
        $user->role = $validated['role'];
        $user->save();

        return response()->json(['user' => $user->refresh()], 201);
    }
}
