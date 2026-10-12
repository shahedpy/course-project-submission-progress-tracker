<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('submissions', function (Blueprint $table) {      // FR-04
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('submitted_by')->constrained('users')->restrictOnDelete();
            $table->enum('type', ['proposal', 'final', 'other'])->default('other');
            $table->string('document_path')->nullable();
            $table->string('source_url')->nullable();
            $table->text('notes')->nullable();
            $table->timestamp('submitted_at')->useCurrent();
            $table->timestamps();
        });

        Schema::create('progress_reports', function (Blueprint $table) { // FR-05
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->unsignedTinyInteger('percentage');
            $table->text('notes');
            $table->date('report_date');
            $table->timestamps();
        });
        DB::statement('ALTER TABLE progress_reports ADD CONSTRAINT progress_pct_range CHECK (percentage BETWEEN 0 AND 100)');

        Schema::create('deadlines', function (Blueprint $table) {         // FR-09
            $table->id();
            $table->foreignId('course_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->string('title');
            $table->timestamp('due_at')->index();
            $table->timestamps();
        });
        DB::statement('ALTER TABLE deadlines ADD CONSTRAINT deadline_target CHECK (course_id IS NOT NULL OR project_id IS NOT NULL)');

        Schema::create('evaluations', function (Blueprint $table) {       // FR-10
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('submission_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('reviewer_id')->constrained('users')->restrictOnDelete();
            $table->text('comments');
            $table->decimal('score', 5, 2)->nullable();
            $table->enum('result', ['approved', 'rejected', 'needs_revision'])->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('evaluations');
        Schema::dropIfExists('deadlines');
        Schema::dropIfExists('progress_reports');
        Schema::dropIfExists('submissions');
    }
};
