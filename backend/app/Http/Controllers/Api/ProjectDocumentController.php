<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Models\ProjectDocumentRequirement;
use App\Models\ProjectDocumentSubmission;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProjectDocumentController extends Controller
{
    public function storeRequirement(Request $request, Project $project): JsonResponse
    {
        $user = $request->user();
        $this->authorizeManage($user, $project);
        $this->ensureApproved($project);

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'file_type' => ['required', 'in:pdf,doc,docx,zip,txt'],
        ]);

        $exampleFile = $request->validate([
            'example_file' => [
                'nullable',
                'file',
                'mimes:'.$validated['file_type'],
                'extensions:'.$validated['file_type'],
                'max:10240',
            ],
        ])['example_file'] ?? null;
        $examplePath = $exampleFile?->store('project-documents/examples', 'local');
        abort_if($exampleFile && ! $examplePath, 500, 'The example file could not be stored.');

        $requirement = new ProjectDocumentRequirement([
            'title' => $validated['title'],
            'description' => $validated['description'] ?? null,
            'file_type' => $validated['file_type'],
            'example_file_path' => $examplePath,
            'example_file_name' => $exampleFile?->getClientOriginalName(),
        ]);
        $requirement->project()->associate($project);
        $requirement->creator()->associate($user);
        $requirement->save();

        return response()->json(['requirement' => $requirement->load('latestSubmission')], 201);
    }

    public function submit(Request $request, ProjectDocumentRequirement $requirement): JsonResponse
    {
        $user = $request->user();
        $project = $requirement->project;
        abort_unless($user->isStudent() && $project->owner_id === $user->id, 404);
        $this->ensureApproved($project);

        $latestSubmission = $requirement->latestSubmission;
        abort_if(
            $latestSubmission && $latestSubmission->status !== 'revision_requested',
            422,
            'This paper cannot be submitted again unless a revision was requested.',
        );

        $validated = $request->validate([
            'document' => [
                'required',
                'file',
                'mimes:'.$requirement->file_type,
                'extensions:'.$requirement->file_type,
                'max:10240',
            ],
        ]);
        $file = $validated['document'];
        $path = $file->store('project-documents/submissions', 'local');
        abort_unless($path, 500, 'The paper could not be stored.');

        $submission = new ProjectDocumentSubmission([
            'document_path' => $path,
            'file_name' => $file->getClientOriginalName(),
            'status' => 'submitted',
        ]);
        $submission->submitter()->associate($user);
        $requirement->submissions()->save($submission);

        return response()->json(['submission' => $submission->load('submitter:id,name')], 201);
    }

    public function review(Request $request, ProjectDocumentSubmission $submission): JsonResponse
    {
        $user = $request->user();
        $project = $submission->requirement->project;
        $this->authorizeManage($user, $project);
        $this->ensureApproved($project);
        abort_unless($submission->status === 'submitted', 422, 'Only submitted papers can be reviewed.');

        $validated = $request->validate([
            'status' => ['required', 'in:approved,revision_requested'],
            'feedback' => ['required_if:status,revision_requested', 'nullable', 'string', 'max:5000'],
        ]);

        $submission->status = $validated['status'];
        $submission->feedback = $validated['feedback'] ?? null;
        $submission->reviewed_by = $user->id;
        $submission->reviewed_at = now();
        $submission->save();

        return response()->json(['submission' => $submission->fresh(['submitter:id,name', 'reviewer:id,name'])]);
    }

    public function downloadExample(Request $request, ProjectDocumentRequirement $requirement): StreamedResponse
    {
        $this->authorizeView($request->user(), $requirement->project);
        abort_unless($requirement->example_file_path, 404);

        return Storage::disk('local')->download(
            $requirement->example_file_path,
            $requirement->example_file_name,
        );
    }

    public function downloadSubmission(Request $request, ProjectDocumentSubmission $submission): StreamedResponse
    {
        $this->authorizeView($request->user(), $submission->requirement->project);

        return Storage::disk('local')->download($submission->document_path, $submission->file_name);
    }

    private function authorizeManage(User $user, Project $project): void
    {
        abort_unless($user->isAdmin() || $this->isAssignedSupervisor($user, $project), 403);
    }

    private function authorizeView(User $user, Project $project): void
    {
        if ($user->isAdmin()) {
            return;
        }

        if ($user->isStudent()) {
            abort_unless($project->owner_id === $user->id, 404);

            return;
        }

        abort_unless($this->isAssignedSupervisor($user, $project), 404);
    }

    private function ensureApproved(Project $project): void
    {
        abort_unless($project->status === 'approved', 422, 'Additional papers are available after the project is approved.');
    }

    private function isAssignedSupervisor(User $user, Project $project): bool
    {
        return $user->isSupervisor() && (
            $project->supervisor_id === $user->id
            || $project->course()->whereHas('supervisors', fn (Builder $query) => $query->whereKey($user->id))->exists()
        );
    }
}
