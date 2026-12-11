<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CourseController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $courses = Course::query()
            ->withCount('projects')
            ->with([
                'supervisors:id,name,department,designation,avatar_path',
                'students:id,name,student_id,department,section,intake,designation,avatar_path',
            ])
            ->when(! $user->isAdmin(), fn (Builder $query) => $query->whereHas(
                'users',
                fn (Builder $users) => $users->whereKey($user->id),
            ))
            ->orderBy('code')
            ->get();

        return response()->json(['courses' => $courses]);
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        $course = Course::create($request->validate([
            'code' => ['required', 'string', 'max:20', 'unique:courses,code'],
            'title' => ['required', 'string', 'max:255'],
            'section' => ['nullable', 'string', 'max:10'],
            'description' => ['nullable', 'string'],
        ]));

        return response()->json(['course' => $course], 201);
    }

    public function update(Request $request, Course $course): JsonResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        $course->update($request->validate([
            'code' => ['sometimes', 'required', 'string', 'max:20', 'unique:courses,code,'.$course->id],
            'title' => ['sometimes', 'required', 'string', 'max:255'],
            'section' => ['sometimes', 'nullable', 'string', 'max:10'],
            'description' => ['sometimes', 'nullable', 'string'],
        ]));

        return response()->json(['course' => $course->fresh()]);
    }

    public function assign(Request $request, Course $course, User $user): JsonResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        $validated = $request->validate([
            'role' => ['required', 'in:student,supervisor'],
        ]);
        abort_unless($user->role === $validated['role'], 422, 'The selected user does not have that role.');

        $course->users()->syncWithoutDetaching([
            $user->id => ['role' => $validated['role']],
        ]);

        return response()->json(['message' => 'Course assignment saved.']);
    }
}
