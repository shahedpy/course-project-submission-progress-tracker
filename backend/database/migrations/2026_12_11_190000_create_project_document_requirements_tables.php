<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_document_requirements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('file_type', 10);
            $table->string('example_file_path')->nullable();
            $table->string('example_file_name')->nullable();
            $table->timestamps();
        });

        Schema::create('project_document_submissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('requirement_id')->constrained('project_document_requirements')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('document_path');
            $table->string('file_name');
            $table->string('status', 30)->default('submitted')->index();
            $table->text('feedback')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_document_submissions');
        Schema::dropIfExists('project_document_requirements');
    }
};
