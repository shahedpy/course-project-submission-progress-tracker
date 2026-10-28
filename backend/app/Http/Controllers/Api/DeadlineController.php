<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\Deadline;
use App\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DeadlineController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $deadlines = Deadline::query()
            ->with(['course:id,code,title', 'project:id,title'])
            ->when(! $user->isAdmin(), function (Builder $query) use ($user): void {
                $query->where(function (Builder $query) use ($user): void {
                    if ($user->isStudent()) {
                        $query->whereHas('course.users', fn (Builder $users) => $users
                            ->whereKey($user->id)
                            ->where('course_user.role', 'student'))
                            ->orWhereHas('project', fn (Builder $project) => $project->where('owner_id', $user->id));
                    } elseif ($user->isSupervisor()) {
                        $query->whereHas('course.supervisors', fn (Builder $supervisors) => $supervisors->whereKey($user->id))
                            ->orWhereHas('project', fn (Builder $project) => $project->where('supervisor_id', $user->id));
                    } else {
                        $query->whereRaw('1 = 0');
                    }
                });
            })
            ->orderBy('due_at')
            ->get()
            ->map(fn (Deadline $deadline): array => [
                'id' => $deadline->id,
                'title' => $deadline->title,
                'due_at' => $deadline->due_at,
                'overdue' => $deadline->isOverdue(),
                'course' => $deadline->course,
                'project' => $deadline->project,
            ]);

        return response()->json(['deadlines' => $deadlines]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->isAdmin() || $user->isSupervisor(), 403);

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'due_at' => ['required', 'date'],
            'course_id' => ['nullable', 'required_without:project_id', 'prohibits:project_id', 'integer', 'exists:courses,id'],
            'project_id' => ['nullable', 'required_without:course_id', 'prohibits:course_id', 'integer', 'exists:projects,id'],
        ]);

        if ($user->isSupervisor()) {
            $assigned = isset($validated['course_id'])
                ? $this->isAssignedToCourse($user, (int) $validated['course_id'])
                : $this->isAssignedToProject($user, (int) $validated['project_id']);
            abort_unless($assigned, 403);
        }

        $deadline = new Deadline([
            'title' => $validated['title'],
            'due_at' => $validated['due_at'],
            'course_id' => $validated['course_id'] ?? null,
            'project_id' => $validated['project_id'] ?? null,
        ]);
        $deadline->creator()->associate($user);
        $deadline->save();

        return response()->json(['deadline' => $deadline->load(['course', 'project'])], 201);
    }

    public function update(Request $request, Deadline $deadline): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->isAdmin() || $user->isSupervisor(), 403);

        $validated = $request->validate([
            'title' => ['sometimes', 'required', 'string', 'max:255'],
            'due_at' => ['sometimes', 'required', 'date'],
            'course_id' => ['sometimes', 'nullable', 'prohibits:project_id', 'integer', 'exists:courses,id'],
            'project_id' => ['sometimes', 'nullable', 'prohibits:course_id', 'integer', 'exists:projects,id'],
        ]);
        $courseId = array_key_exists('course_id', $validated) ? $validated['course_id'] : $deadline->course_id;
        $projectId = array_key_exists('project_id', $validated) ? $validated['project_id'] : $deadline->project_id;
        abort_if($courseId === null && $projectId === null, 422, 'A deadline must apply to a course or project.');
        abort_if($courseId !== null && $projectId !== null, 422, 'A deadline can target a course or project, not both.');

        if ($user->isSupervisor()) {
            $assigned = $courseId !== null
                ? $this->isAssignedToCourse($user, (int) $courseId)
                : $this->isAssignedToProject($user, (int) $projectId);
            abort_unless($assigned, 403);
        }

        $deadline->fill([
            'title' => $validated['title'] ?? $deadline->title,
            'due_at' => $validated['due_at'] ?? $deadline->due_at,
            'course_id' => $courseId,
            'project_id' => $projectId,
        ]);
        $deadline->save();

        return response()->json(['deadline' => $deadline->fresh(['course', 'project'])]);
    }

    private function isAssignedToCourse(User $user, int $courseId): bool
    {
        return Course::query()
            ->whereKey($courseId)
            ->whereHas('supervisors', fn (Builder $query) => $query->whereKey($user->id))
            ->exists();
    }

    private function isAssignedToProject(User $user, int $projectId): bool
    {
        return Project::query()
            ->whereKey($projectId)
            ->where(function (Builder $query) use ($user): void {
                $query->where('supervisor_id', $user->id)
                    ->orWhereHas('course.supervisors', fn (Builder $supervisors) => $supervisors->whereKey($user->id));
            })
            ->exists();
    }
}
