<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Evaluation;
use App\Models\ProgressReport;
use App\Models\Project;
use App\Models\ProjectStatusHistory;
use App\Models\Submission;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProjectController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $projects = $this->visibleProjects($request->user())
            ->with([
                'course:id,code,title',
                'owner:id,name',
                'supervisor:id,name',
                'submissions',
                'progressReports',
                'documentRequirements.latestSubmission.submitter:id,name',
                'documentRequirements.latestSubmission.reviewer:id,name',
                'evaluations',
                'deadlines',
            ])
            ->latest('updated_at')
            ->get();

        return response()->json(['projects' => $projects]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->isStudent(), 403);

        $validated = $request->validate([
            'course_id' => ['required', 'integer', 'exists:courses,id'],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string', 'max:10000'],
            'github_url' => ['nullable', 'regex:/^https:\/\/(www\.)?github\.com\/[\w.-]+\/[\w.-]+(?:\/.*)?$/i'],
        ]);
        abort_unless(
            $user->courses()->where('courses.id', $validated['course_id'])->wherePivot('role', 'student')->exists(),
            403,
            'You must be enrolled in the selected course.',
        );

        $project = DB::transaction(function () use ($validated, $user): Project {
            $project = new Project($validated);
            $project->owner()->associate($user);
            $project->save();
            $this->recordStatus($project, null, 'pending', $user);

            return $project;
        });

        return response()->json(['project' => $project->refresh()->load(['course', 'owner'])], 201);
    }

    public function show(Request $request, Project $project): JsonResponse
    {
        $this->authorizeView($request->user(), $project);

        return response()->json([
            'project' => $project->load([
                'course:id,code,title',
                'owner:id,name',
                'supervisor:id,name',
                'submissions.submitter:id,name',
                'progressReports.user:id,name',
                'documentRequirements.latestSubmission.submitter:id,name',
                'documentRequirements.latestSubmission.reviewer:id,name',
                'evaluations.reviewer:id,name',
                'deadlines',
                'statusHistory.actor:id,name',
            ]),
        ]);
    }

    public function update(Request $request, Project $project): JsonResponse
    {
        $user = $request->user();
        abort_unless($project->owner_id === $user->id && in_array($project->status, ['pending', 'rejected'], true), 403);

        $project->update($request->validate([
            'title' => ['sometimes', 'required', 'string', 'max:255'],
            'description' => ['sometimes', 'required', 'string', 'max:10000'],
            'github_url' => ['sometimes', 'nullable', 'regex:/^https:\/\/(www\.)?github\.com\/[\w.-]+\/[\w.-]+(?:\/.*)?$/i'],
        ]));

        return response()->json(['project' => $project->fresh()]);
    }

    public function submit(Request $request, Project $project): JsonResponse
    {
        $user = $request->user();
        abort_unless($project->owner_id === $user->id, 403);
        abort_unless(in_array($project->status, ['pending', 'rejected'], true), 422, 'This project cannot be submitted in its current status.');

        $validated = $request->validate([
            'type' => ['required', 'in:proposal,final,other'],
            'document' => ['nullable', 'file', 'mimes:pdf,doc,docx,zip,txt', 'max:10240', 'required_without:source_url'],
            'source_url' => ['nullable', 'url', 'max:2048', 'required_without:document'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ]);

        $path = null;
        if ($request->hasFile('document')) {
            $path = $request->file('document')->store('submissions', 'local');
            abort_unless($path, 500, 'The uploaded file could not be stored.');
        }

        $submission = DB::transaction(function () use ($project, $user, $validated, $path): Submission {
            $submission = new Submission([
                'type' => $validated['type'],
                'document_path' => $path,
                'source_url' => $validated['source_url'] ?? null,
                'notes' => $validated['notes'] ?? null,
            ]);
            $submission->submitter()->associate($user);
            $project->submissions()->save($submission);

            $this->changeStatus($project, 'submitted', $user);

            return $submission;
        });

        return response()->json(['submission' => $submission], 201);
    }

    public function report(Request $request, Project $project): JsonResponse
    {
        $user = $request->user();
        abort_unless($project->owner_id === $user->id, 403);

        $validated = $request->validate([
            'percentage' => ['required', 'integer', 'between:0,100'],
            'notes' => ['required', 'string', 'max:5000'],
            'report_date' => ['required', 'date', 'before_or_equal:today'],
        ]);

        $report = DB::transaction(function () use ($project, $user, $validated): ProgressReport {
            $lockedProject = Project::query()->lockForUpdate()->findOrFail($project->id);
            $percentage = (int) $validated['percentage'];

            if ($percentage < $lockedProject->completion) {
                throw ValidationException::withMessages([
                    'percentage' => ["Progress cannot be lower than the current completion ({$lockedProject->completion}%)."],
                ]);
            }

            $report = $lockedProject->progressReports()->make($validated);
            $report->user()->associate($user);
            $report->save();
            $lockedProject->completion = $percentage;
            $lockedProject->save();

            return $report;
        });

        return response()->json(['report' => $report], 201);
    }

    public function review(Request $request, Project $project): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->isAdmin() || $this->isAssignedSupervisor($user, $project), 403);
        abort_unless(in_array($project->status, ['submitted', 'under_review'], true), 422, 'This project is not ready for review.');

        $validated = $request->validate([
            'status' => ['required', 'in:under_review,approved,rejected'],
            'comments' => ['nullable', 'string', 'max:10000'],
            'score' => ['nullable', 'numeric', 'between:0,100'],
            'result' => ['nullable', 'in:approved,rejected,needs_revision'],
        ]);

        $result = DB::transaction(function () use ($project, $user, $validated): array {
            $this->changeStatus($project, $validated['status'], $user);
            if (isset($validated['comments']) || isset($validated['score']) || isset($validated['result'])) {
                $evaluation = new Evaluation([
                    'submission_id' => $project->submissions()->latest('submitted_at')->value('id'),
                    'comments' => $validated['comments'] ?? '',
                    'score' => $validated['score'] ?? null,
                    'result' => $validated['result'] ?? match ($validated['status']) {
                        'approved' => 'approved',
                        'rejected' => 'rejected',
                        default => null,
                    },
                ]);
                $evaluation->reviewer()->associate($user);
                $project->evaluations()->save($evaluation);
            }

            return ['project' => $project->fresh(), 'evaluation' => $evaluation ?? null];
        });

        return response()->json($result);
    }

    public function download(Request $request, Submission $submission): StreamedResponse
    {
        abort_unless($submission->document_path, 404);
        $this->authorizeView($request->user(), $submission->project);

        return Storage::disk('local')->download($submission->document_path);
    }

    private function visibleProjects(User $user): Builder
    {
        return Project::query()
            ->when($user->isStudent(), fn (Builder $query) => $query->where('owner_id', $user->id))
            ->when($user->isSupervisor(), fn (Builder $query) => $query->where(function (Builder $query) use ($user): void {
                $query->where('supervisor_id', $user->id)
                    ->orWhereHas('course.supervisors', fn (Builder $supervisors) => $supervisors->whereKey($user->id));
            }));
    }

    private function authorizeView(User $user, Project $project): void
    {
        abort_unless($this->visibleProjects($user)->whereKey($project->id)->exists(), 404);
    }

    private function isAssignedSupervisor(User $user, Project $project): bool
    {
        return $user->isSupervisor() && (
            $project->supervisor_id === $user->id
            || $project->course()->whereHas('supervisors', fn (Builder $query) => $query->whereKey($user->id))->exists()
        );
    }

    private function changeStatus(Project $project, string $status, User $actor): void
    {
        if ($project->status !== $status) {
            $oldStatus = $project->status;
            $project->status = $status;
            $project->save();
            $this->recordStatus($project, $oldStatus, $status, $actor);
        }
    }

    private function recordStatus(Project $project, ?string $oldStatus, string $newStatus, User $actor): void
    {
        $history = new ProjectStatusHistory([
            'old_status' => $oldStatus,
            'new_status' => $newStatus,
        ]);
        $history->actor()->associate($actor);
        $project->statusHistory()->save($history);
    }
}
