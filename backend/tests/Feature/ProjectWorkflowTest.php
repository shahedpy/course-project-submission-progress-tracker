<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\Project;
use App\Models\ProjectDocumentRequirement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ProjectWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_administrators_can_create_accounts_and_students_need_profile_details(): void
    {
        $this->postJson('/api/auth/register', [])->assertNotFound();

        $admin = $this->makeUserWithRole(User::ADMIN);
        $student = $this->makeUserWithRole(User::STUDENT);
        Sanctum::actingAs($student);
        $this->postJson('/api/users', [])->assertForbidden();

        Sanctum::actingAs($admin);
        $this->postJson('/api/users', [
            'name' => 'Incomplete Student',
            'username' => 'incomplete-student',
            'email' => 'incomplete@example.test',
            'password' => 'correct-horse-battery',
            'password_confirmation' => 'correct-horse-battery',
            'role' => User::STUDENT,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['student_id', 'department', 'section', 'intake']);

        $response = $this->postJson('/api/users', [
            'name' => 'New Student',
            'username' => 'new-student',
            'email' => 'student@example.test',
            'student_id' => '20230000001',
            'department' => 'Computer Science and Engineering',
            'section' => '03',
            'intake' => '45',
            'password' => 'correct-horse-battery',
            'password_confirmation' => 'correct-horse-battery',
            'role' => User::STUDENT,
        ]);

        $response->assertCreated()
            ->assertJsonPath('user.role', User::STUDENT)
            ->assertJsonPath('user.student_id', '20230000001')
            ->assertJsonPath('user.department', 'Computer Science and Engineering')
            ->assertJsonPath('user.section', '03')
            ->assertJsonPath('user.intake', '45')
            ->assertJsonStructure(['user' => ['id', 'name', 'username', 'email', 'student_id', 'department', 'section', 'intake', 'role']]);
        $this->assertDatabaseHas('users', [
            'username' => 'new-student',
            'student_id' => '20230000001',
            'department' => 'Computer Science and Engineering',
            'section' => '03',
            'intake' => '45',
            'role' => User::STUDENT,
        ]);

        $this->postJson('/api/users', [
            'name' => 'New Supervisor',
            'username' => 'new-supervisor',
            'email' => 'supervisor@example.test',
            'password' => 'correct-horse-battery',
            'password_confirmation' => 'correct-horse-battery',
            'role' => User::SUPERVISOR,
        ])->assertCreated()->assertJsonPath('user.role', User::SUPERVISOR);

    }

    public function test_login_returns_the_student_profile_and_protected_identity(): void
    {
        $student = User::factory()->create([
            'student_id' => '20230000001',
            'department' => 'Computer Science and Engineering',
            'section' => '03',
            'intake' => '45',
        ]);

        $login = $this->postJson('/api/auth/login', [
            'login' => $student->username,
            'password' => 'password',
        ])->assertOk();

        $this->withToken($login->json('token'))
            ->getJson('/api/auth/me')
            ->assertOk()
            ->assertJsonPath('user.student_id', '20230000001')
            ->assertJsonPath('user.intake', '45');
    }

    public function test_temporary_password_accounts_must_change_password_before_using_the_workspace(): void
    {
        $user = User::factory()->create([
            'role' => User::STUDENT,
            'must_change_password' => true,
        ]);
        Sanctum::actingAs($user);

        $this->getJson('/api/dashboard')
            ->assertForbidden()
            ->assertJsonPath('message', 'Change your temporary password before continuing.');
        $this->getJson('/api/auth/me')
            ->assertOk()
            ->assertJsonPath('user.must_change_password', true);

        $this->postJson('/api/auth/change-password', [
            'current_password' => 'password',
            'password' => 'newpass8',
            'password_confirmation' => 'newpass8',
        ])->assertOk()
            ->assertJsonPath('user.must_change_password', false);

        $this->assertTrue(Hash::check('newpass8', $user->fresh()->password));
        $this->getJson('/api/dashboard')->assertOk();
    }

    public function test_temporary_password_change_requires_at_least_eight_characters(): void
    {
        $user = User::factory()->create(['must_change_password' => true]);
        Sanctum::actingAs($user);

        $this->postJson('/api/auth/change-password', [
            'current_password' => 'password',
            'password' => 'pass123',
            'password_confirmation' => 'pass123',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['password']);
    }

    public function test_temporary_password_change_rejects_an_incorrect_current_password(): void
    {
        $user = User::factory()->create(['must_change_password' => true]);
        Sanctum::actingAs($user);

        $this->postJson('/api/auth/change-password', [
            'current_password' => 'incorrect-current-password',
            'password' => 'replacement-password-2026',
            'password_confirmation' => 'replacement-password-2026',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['current_password']);
    }

    public function test_admin_can_reset_another_users_password_and_revoke_their_tokens(): void
    {
        $admin = $this->makeUserWithRole(User::ADMIN);
        $student = $this->makeUserWithRole(User::STUDENT);
        $student->createToken('existing-session');
        Sanctum::actingAs($admin);

        $response = $this->postJson('/api/users/'.$student->id.'/reset-password')
            ->assertOk()
            ->assertJsonStructure(['temporary_password']);
        $temporaryPassword = $response->json('temporary_password');

        $this->assertIsString($temporaryPassword);
        $this->assertGreaterThanOrEqual(8, strlen($temporaryPassword));
        $this->assertTrue(Hash::check($temporaryPassword, $student->fresh()->password));
        $this->assertTrue($student->fresh()->must_change_password);
        $this->assertDatabaseMissing('personal_access_tokens', ['tokenable_id' => $student->id]);

        $login = $this->postJson('/api/auth/login', [
            'login' => $student->username,
            'password' => $temporaryPassword,
        ])->assertOk()->json('token');

        $this->assertIsString($login);
        Sanctum::actingAs($student->fresh());
        $this->getJson('/api/dashboard')
            ->assertForbidden()
            ->assertJsonPath('message', 'Change your temporary password before continuing.');
    }

    public function test_only_admins_can_reset_other_users_passwords_and_cannot_reset_themselves(): void
    {
        $admin = $this->makeUserWithRole(User::ADMIN);
        $student = $this->makeUserWithRole(User::STUDENT);

        Sanctum::actingAs($student);
        $this->postJson('/api/users/'.$student->id.'/reset-password')->assertForbidden();

        Sanctum::actingAs($admin);
        $this->postJson('/api/users/'.$admin->id.'/reset-password')->assertUnprocessable();
        $this->assertFalse($admin->fresh()->must_change_password);
    }

    public function test_admin_can_assign_multiple_course_members_without_detaching_existing_members(): void
    {
        $admin = $this->makeUserWithRole(User::ADMIN);
        $existingStudent = $this->makeUserWithRole(User::STUDENT);
        $student = $this->makeUserWithRole(User::STUDENT);
        $supervisor = $this->makeUserWithRole(User::SUPERVISOR);
        $course = Course::create(['code' => 'CSE-474', 'title' => 'Web Database Programming']);
        $course->users()->attach($existingStudent->id, ['role' => User::STUDENT]);
        Sanctum::actingAs($admin);

        $this->putJson('/api/courses/'.$course->id.'/members', [
            'user_ids' => [$student->id, $supervisor->id],
        ])->assertOk()
            ->assertJsonPath('assigned_count', 2);

        $this->assertDatabaseHas('course_user', [
            'course_id' => $course->id,
            'user_id' => $existingStudent->id,
            'role' => User::STUDENT,
        ]);
        $this->assertDatabaseHas('course_user', [
            'course_id' => $course->id,
            'user_id' => $student->id,
            'role' => User::STUDENT,
        ]);
        $this->assertDatabaseHas('course_user', [
            'course_id' => $course->id,
            'user_id' => $supervisor->id,
            'role' => User::SUPERVISOR,
        ]);
    }

    public function test_bulk_course_assignment_rejects_admins_without_partially_assigning_members(): void
    {
        $admin = $this->makeUserWithRole(User::ADMIN);
        $student = $this->makeUserWithRole(User::STUDENT);
        $course = Course::create(['code' => 'CSE-474', 'title' => 'Web Database Programming']);
        Sanctum::actingAs($admin);

        $this->putJson('/api/courses/'.$course->id.'/members', [
            'user_ids' => [$student->id, $admin->id],
        ])->assertUnprocessable();

        $this->assertDatabaseMissing('course_user', [
            'course_id' => $course->id,
            'user_id' => $student->id,
        ]);
    }

    public function test_students_can_only_view_their_own_projects(): void
    {
        $owner = $this->makeUserWithRole(User::STUDENT);
        $otherStudent = $this->makeUserWithRole(User::STUDENT);
        $course = Course::create(['code' => 'CSE-474', 'title' => 'Web Database Programming']);
        $course->users()->attach([$owner->id => ['role' => User::STUDENT], $otherStudent->id => ['role' => User::STUDENT]]);
        $project = $this->makeProject($course, $otherStudent, 'Private project');

        Sanctum::actingAs($owner);

        $this->getJson('/api/projects/'.$project->id)->assertNotFound();
        $this->getJson('/api/projects')->assertOk()->assertJsonCount(0, 'projects');
    }

    public function test_dashboard_counts_only_projects_visible_to_the_student(): void
    {
        $student = $this->makeUserWithRole(User::STUDENT);
        $otherStudent = $this->makeUserWithRole(User::STUDENT);
        $course = Course::create(['code' => 'CSE-474', 'title' => 'Web Database Programming']);
        $course->users()->attach([
            $student->id => ['role' => User::STUDENT],
            $otherStudent->id => ['role' => User::STUDENT],
        ]);
        $this->makeProject($course, $student, 'Visible project');
        $this->makeProject($course, $otherStudent, 'Hidden project');
        Sanctum::actingAs($student);

        $this->getJson('/api/dashboard')
            ->assertOk()
            ->assertJsonPath('summary.projects', 1)
            ->assertJsonCount(1, 'projects')
            ->assertJsonPath('projects.0.title', 'Visible project');
    }

    public function test_enrolled_students_can_create_projects_with_pending_history(): void
    {
        $student = $this->makeUserWithRole(User::STUDENT);
        $course = Course::create(['code' => 'CSE-474', 'title' => 'Web Database Programming']);
        $course->users()->attach($student->id, ['role' => User::STUDENT]);
        Sanctum::actingAs($student);

        $response = $this->postJson('/api/projects', [
            'course_id' => $course->id,
            'title' => 'Course tracker',
            'description' => 'A project tracking submissions.',
            'github_url' => 'https://github.com/student/course-tracker',
        ]);

        $response->assertCreated()->assertJsonPath('project.status', 'pending');
        $this->assertDatabaseHas('project_status_histories', [
            'project_id' => $response->json('project.id'),
            'actor_id' => $student->id,
            'old_status' => null,
            'new_status' => 'pending',
        ]);
    }

    public function test_student_submission_and_supervisor_review_are_recorded(): void
    {
        $student = $this->makeUserWithRole(User::STUDENT);
        $supervisor = $this->makeUserWithRole(User::SUPERVISOR);
        $course = Course::create(['code' => 'CSE-474', 'title' => 'Web Database Programming']);
        $course->users()->attach([
            $student->id => ['role' => User::STUDENT],
            $supervisor->id => ['role' => User::SUPERVISOR],
        ]);
        $project = $this->makeProject($course, $student, 'Tracker');

        Sanctum::actingAs($student);
        $submissionResponse = $this->postJson('/api/projects/'.$project->id.'/submissions', [
            'type' => 'proposal',
            'source_url' => 'https://github.com/student/tracker',
        ])->assertCreated();
        $this->assertDatabaseHas('projects', ['id' => $project->id, 'status' => 'submitted']);

        Sanctum::actingAs($supervisor);
        $this->postJson('/api/projects/'.$project->id.'/review', [
            'status' => 'under_review',
            'comments' => 'Proposal reviewed.',
        ])->assertOk()->assertJsonPath('project.status', 'under_review');
        $this->postJson('/api/projects/'.$project->id.'/review', [
            'status' => 'approved',
            'comments' => 'Approved.',
            'score' => 92,
        ])->assertOk()->assertJsonPath('project.status', 'approved');

        $this->assertDatabaseHas('project_status_histories', [
            'project_id' => $project->id,
            'actor_id' => $supervisor->id,
            'new_status' => 'approved',
        ]);
        $this->assertDatabaseHas('evaluations', [
            'project_id' => $project->id,
            'submission_id' => $submissionResponse->json('submission.id'),
            'reviewer_id' => $supervisor->id,
            'score' => 92,
        ]);
    }

    public function test_submission_files_are_downloadable_only_by_project_members(): void
    {
        Storage::fake('local');
        $student = $this->makeUserWithRole(User::STUDENT);
        $otherStudent = $this->makeUserWithRole(User::STUDENT);
        $course = Course::create(['code' => 'CSE-474', 'title' => 'Web Database Programming']);
        $course->users()->attach([
            $student->id => ['role' => User::STUDENT],
            $otherStudent->id => ['role' => User::STUDENT],
        ]);
        $project = $this->makeProject($course, $student, 'Private upload');
        Sanctum::actingAs($student);

        $submission = $this->post('/api/projects/'.$project->id.'/submissions', [
            'type' => 'proposal',
            'document' => UploadedFile::fake()->create('proposal.pdf', 20, 'application/pdf'),
        ])->assertCreated()->json('submission');
        Storage::disk('local')->assertExists($submission['document_path']);
        $this->get('/api/submissions/'.$submission['id'].'/file')->assertOk();

        Sanctum::actingAs($otherStudent);
        $this->getJson('/api/submissions/'.$submission['id'].'/file')->assertNotFound();
    }

    public function test_approved_projects_support_required_paper_uploads_and_supervisor_review(): void
    {
        Storage::fake('local');
        $admin = $this->makeUserWithRole(User::ADMIN);
        $student = $this->makeUserWithRole(User::STUDENT);
        $supervisor = $this->makeUserWithRole(User::SUPERVISOR);
        $course = Course::create(['code' => 'CSE-474', 'title' => 'Web Database Programming']);
        $course->users()->attach([
            $student->id => ['role' => User::STUDENT],
            $supervisor->id => ['role' => User::SUPERVISOR],
        ]);
        $project = $this->makeProject($course, $student, 'Approved Tracker');
        $project->supervisor_id = $supervisor->id;
        $project->status = 'approved';
        $project->save();

        Sanctum::actingAs($admin);
        $requirementResponse = $this->postJson('/api/projects/'.$project->id.'/document-requirements', [
            'title' => 'Final report',
            'description' => 'Submit the signed final report.',
            'file_type' => 'pdf',
            'example_file' => UploadedFile::fake()->create('report-format.pdf', 20, 'application/pdf'),
        ])->assertCreated()
            ->assertJsonPath('requirement.title', 'Final report')
            ->assertJsonPath('requirement.example_file_name', 'report-format.pdf');
        $requirementId = $requirementResponse->json('requirement.id');
        $this->assertDatabaseHas('project_document_requirements', [
            'id' => $requirementId,
            'project_id' => $project->id,
        ]);
        Storage::disk('local')->assertExists(
            ProjectDocumentRequirement::query()->findOrFail($requirementId)->example_file_path,
        );

        Sanctum::actingAs($student);
        $submissionResponse = $this->postJson('/api/project-document-requirements/'.$requirementId.'/submissions', [
            'document' => UploadedFile::fake()->create('final-report.pdf', 40, 'application/pdf'),
        ])->assertCreated()->assertJsonPath('submission.status', 'submitted');
        $submissionId = $submissionResponse->json('submission.id');

        $this->postJson('/api/project-document-requirements/'.$requirementId.'/submissions', [
            'document' => UploadedFile::fake()->create('duplicate.pdf', 40, 'application/pdf'),
        ])->assertUnprocessable();

        Sanctum::actingAs($supervisor);
        $this->postJson('/api/project-document-submissions/'.$submissionId.'/review', [
            'status' => 'revision_requested',
            'feedback' => 'Please add the supervisor signature.',
        ])->assertOk()->assertJsonPath('submission.status', 'revision_requested');

        Sanctum::actingAs($student);
        $this->postJson('/api/project-document-requirements/'.$requirementId.'/submissions', [
            'document' => UploadedFile::fake()->create('wrong-format.docx', 40, 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'),
        ])->assertUnprocessable()->assertJsonValidationErrors('document');

        $revisionResponse = $this->postJson('/api/project-document-requirements/'.$requirementId.'/submissions', [
            'document' => UploadedFile::fake()->create('final-report-revised.pdf', 45, 'application/pdf'),
        ])->assertCreated()->assertJsonPath('submission.status', 'submitted');
        $this->assertNotSame($submissionId, $revisionResponse->json('submission.id'));

        Sanctum::actingAs($supervisor);
        $this->postJson('/api/project-document-submissions/'.$revisionResponse->json('submission.id').'/review', [
            'status' => 'approved',
        ])->assertOk()->assertJsonPath('submission.status', 'approved');
        $this->assertDatabaseHas('projects', ['id' => $project->id, 'status' => 'approved']);
        $this->getJson('/api/project-document-requirements/'.$requirementId.'/example')->assertOk();
        $this->getJson('/api/project-document-submissions/'.$revisionResponse->json('submission.id').'/file')->assertOk();

        Sanctum::actingAs($student);
        $this->getJson('/api/projects')
            ->assertOk()
            ->assertJsonPath('projects.0.document_requirements.0.latest_submission.status', 'approved');
        $this->getJson('/api/dashboard')
            ->assertOk()
            ->assertJsonPath('projects.0.document_requirements.0.latest_submission.status', 'approved');

        $otherStudent = $this->makeUserWithRole(User::STUDENT);
        Sanctum::actingAs($otherStudent);
        $this->getJson('/api/project-document-requirements/'.$requirementId.'/example')->assertNotFound();
        $this->getJson('/api/project-document-submissions/'.$revisionResponse->json('submission.id').'/file')->assertNotFound();
    }

    public function test_only_assigned_supervisors_or_admins_can_create_papers_for_approved_projects(): void
    {
        $student = $this->makeUserWithRole(User::STUDENT);
        $supervisor = $this->makeUserWithRole(User::SUPERVISOR);
        $otherSupervisor = $this->makeUserWithRole(User::SUPERVISOR);
        $course = Course::create(['code' => 'CSE-474', 'title' => 'Web Database Programming']);
        $course->users()->attach([
            $student->id => ['role' => User::STUDENT],
            $supervisor->id => ['role' => User::SUPERVISOR],
        ]);
        $project = $this->makeProject($course, $student, 'Tracker');
        $project->status = 'approved';
        $project->save();

        Sanctum::actingAs($otherSupervisor);
        $this->postJson('/api/projects/'.$project->id.'/document-requirements', [
            'title' => 'Final report',
            'file_type' => 'pdf',
        ])->assertForbidden();

        Sanctum::actingAs($supervisor);
        $this->postJson('/api/projects/'.$project->id.'/document-requirements', [
            'title' => 'Final report',
            'file_type' => 'pdf',
        ])->assertCreated();

        $project->status = 'pending';
        $project->save();
        $this->postJson('/api/projects/'.$project->id.'/document-requirements', [
            'title' => 'Another paper',
            'file_type' => 'pdf',
        ])->assertUnprocessable();
    }

    public function test_progress_report_rejects_out_of_range_completion(): void
    {
        $student = $this->makeUserWithRole(User::STUDENT);
        $course = Course::create(['code' => 'CSE-474', 'title' => 'Web Database Programming']);
        $course->users()->attach($student->id, ['role' => User::STUDENT]);
        $project = $this->makeProject($course, $student, 'Tracker');
        Sanctum::actingAs($student);

        $this->postJson('/api/projects/'.$project->id.'/reports', [
            'percentage' => 101,
            'notes' => 'Invalid completion.',
            'report_date' => now()->toDateString(),
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('percentage');
        $this->assertDatabaseMissing('progress_reports', ['project_id' => $project->id]);
    }

    public function test_only_assigned_supervisors_can_manage_course_deadlines(): void
    {
        $supervisor = $this->makeUserWithRole(User::SUPERVISOR);
        $otherSupervisor = $this->makeUserWithRole(User::SUPERVISOR);
        $course = Course::create(['code' => 'CSE-474', 'title' => 'Web Database Programming']);
        $course->users()->attach($supervisor->id, ['role' => User::SUPERVISOR]);
        Sanctum::actingAs($supervisor);

        $this->postJson('/api/deadlines', [
            'title' => 'Proposal due',
            'course_id' => $course->id,
            'due_at' => now()->addWeek()->toDateTimeString(),
        ])->assertCreated();

        Sanctum::actingAs($otherSupervisor);
        $this->postJson('/api/deadlines', [
            'title' => 'Unauthorized deadline',
            'course_id' => $course->id,
            'due_at' => now()->addWeek()->toDateTimeString(),
        ])->assertForbidden();
    }

    public function test_student_progress_updates_the_project_completion_value(): void
    {
        $student = $this->makeUserWithRole(User::STUDENT);
        $course = Course::create(['code' => 'CSE-474', 'title' => 'Web Database Programming']);
        $course->users()->attach($student->id, ['role' => User::STUDENT]);
        $project = $this->makeProject($course, $student, 'Tracker');
        Sanctum::actingAs($student);

        $this->postJson('/api/projects/'.$project->id.'/reports', [
            'percentage' => 45,
            'notes' => 'Core workflow is in place.',
            'report_date' => now()->toDateString(),
        ])->assertCreated()->assertJsonPath('report.percentage', 45);

        $this->assertDatabaseHas('projects', ['id' => $project->id, 'completion' => 45]);
        $this->assertDatabaseHas('progress_reports', ['project_id' => $project->id, 'percentage' => 45]);
    }

    public function test_student_progress_cannot_decrease_but_can_increase(): void
    {
        $student = $this->makeUserWithRole(User::STUDENT);
        $course = Course::create(['code' => 'CSE-474', 'title' => 'Web Database Programming']);
        $course->users()->attach($student->id, ['role' => User::STUDENT]);
        $project = $this->makeProject($course, $student, 'Tracker');
        Sanctum::actingAs($student);
        $reportDate = now()->toDateString();

        $this->postJson('/api/projects/'.$project->id.'/reports', [
            'percentage' => 45,
            'notes' => 'Core workflow is in place.',
            'report_date' => $reportDate,
        ])->assertCreated();

        $this->postJson('/api/projects/'.$project->id.'/reports', [
            'percentage' => 44,
            'notes' => 'Attempt to report lower progress.',
            'report_date' => $reportDate,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('percentage');

        $this->assertDatabaseHas('projects', ['id' => $project->id, 'completion' => 45]);
        $this->assertDatabaseCount('progress_reports', 1);

        $this->postJson('/api/projects/'.$project->id.'/reports', [
            'percentage' => 46,
            'notes' => 'More work is complete.',
            'report_date' => $reportDate,
        ])->assertCreated()->assertJsonPath('report.percentage', 46);

        $this->assertDatabaseHas('projects', ['id' => $project->id, 'completion' => 46]);
        $this->assertDatabaseCount('progress_reports', 2);
    }

    private function makeUserWithRole(string $role): User
    {
        $user = User::factory()->create();
        $user->role = $role;
        $user->save();

        return $user;
    }

    private function makeProject(Course $course, User $owner, string $title): Project
    {
        $project = new Project([
            'course_id' => $course->id,
            'title' => $title,
            'description' => 'Course project details',
        ]);
        $project->owner()->associate($owner);
        $project->save();

        return $project;
    }
}
