<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('projects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_id')->constrained()->restrictOnDelete();
            $table->foreignId('owner_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('supervisor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title');
            $table->text('description');
            $table->string('github_url')->nullable();               // FR-11
            $table->unsignedTinyInteger('completion')->default(0);  // FR-05
            $table->enum('status', ['pending', 'submitted', 'under_review', 'approved', 'rejected'])
                ->default('pending')->index();                     // FR-07
            $table->timestamps();
        });
        if (DB::getDriverName() === 'sqlite') {
            DB::unprepared("CREATE TRIGGER projects_completion_range_insert BEFORE INSERT ON projects WHEN NEW.completion < 0 OR NEW.completion > 100 BEGIN SELECT RAISE(ABORT, 'projects_completion_range'); END");
            DB::unprepared("CREATE TRIGGER projects_completion_range_update BEFORE UPDATE OF completion ON projects WHEN NEW.completion < 0 OR NEW.completion > 100 BEGIN SELECT RAISE(ABORT, 'projects_completion_range'); END");
        } else {
            DB::statement('ALTER TABLE projects ADD CONSTRAINT projects_completion_range CHECK (completion BETWEEN 0 AND 100)');
        }

        Schema::create('project_status_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->string('old_status', 20)->nullable();
            $table->string('new_status', 20);
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_status_histories');
        Schema::dropIfExists('projects');
    }
};
