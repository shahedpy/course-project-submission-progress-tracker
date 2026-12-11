<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Deadline;
use App\Models\Project;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $user = $request->user();
        $projects = Project::query()
            ->with([
                'course:id,code,title',
                'owner:id,name',
                'supervisor:id,name',
                'documentRequirements.latestSubmission.submitter:id,name',
                'documentRequirements.latestSubmission.reviewer:id,name',
            ])
            ->when($user->isStudent(), fn (Builder $query) => $query->where('owner_id', $user->id))
            ->when($user->isSupervisor(), fn (Builder $query) => $query->where(function (Builder $query) use ($user): void {
                $query->where('supervisor_id', $user->id)
                    ->orWhereHas('course.supervisors', fn (Builder $supervisors) => $supervisors->whereKey($user->id));
            }));

        $projectRows = $projects->get();
        $deadlines = Deadline::query()
            ->with(['course:id,code,title', 'project:id,title'])
            ->where('due_at', '>=', now())
            ->where(function (Builder $query) use ($user): void {
                if ($user->isStudent()) {
                    $query->whereHas('course.users', fn (Builder $users) => $users
                        ->whereKey($user->id)
                        ->where('course_user.role', 'student'))
                        ->orWhereHas('project', fn (Builder $project) => $project->where('owner_id', $user->id));
                } elseif ($user->isSupervisor()) {
                    $query->whereHas('course.supervisors', fn (Builder $supervisors) => $supervisors->whereKey($user->id))
                        ->orWhereHas('project', fn (Builder $project) => $project->where('supervisor_id', $user->id));
                }
            })
            ->orderBy('due_at')
            ->limit(5)
            ->get();

        return response()->json([
            'summary' => [
                'projects' => $projectRows->count(),
                'pending' => $projectRows->where('status', 'pending')->count(),
                'submitted' => $projectRows->where('status', 'submitted')->count(),
                'under_review' => $projectRows->where('status', 'under_review')->count(),
                'approved' => $projectRows->where('status', 'approved')->count(),
                'rejected' => $projectRows->where('status', 'rejected')->count(),
                'average_completion' => (int) round($projectRows->avg('completion') ?? 0),
            ],
            'projects' => $projectRows->sortByDesc('updated_at')->take(6)->values(),
            'deadlines' => $deadlines->map(fn (Deadline $deadline): array => [
                'id' => $deadline->id,
                'title' => $deadline->title,
                'due_at' => $deadline->due_at,
                'course' => $deadline->course,
                'project' => $deadline->project,
            ]),
        ]);
    }
}
