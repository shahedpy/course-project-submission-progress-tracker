<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            return;
        }

        DB::unprepared("CREATE TRIGGER IF NOT EXISTS projects_completion_range_insert BEFORE INSERT ON projects WHEN NEW.completion < 0 OR NEW.completion > 100 BEGIN SELECT RAISE(ABORT, 'projects_completion_range'); END");
        DB::unprepared("CREATE TRIGGER IF NOT EXISTS projects_completion_range_update BEFORE UPDATE OF completion ON projects WHEN NEW.completion < 0 OR NEW.completion > 100 BEGIN SELECT RAISE(ABORT, 'projects_completion_range'); END");
        DB::unprepared("CREATE TRIGGER IF NOT EXISTS progress_pct_range_insert BEFORE INSERT ON progress_reports WHEN NEW.percentage < 0 OR NEW.percentage > 100 BEGIN SELECT RAISE(ABORT, 'progress_pct_range'); END");
        DB::unprepared("CREATE TRIGGER IF NOT EXISTS progress_pct_range_update BEFORE UPDATE OF percentage ON progress_reports WHEN NEW.percentage < 0 OR NEW.percentage > 100 BEGIN SELECT RAISE(ABORT, 'progress_pct_range'); END");
        DB::unprepared("CREATE TRIGGER IF NOT EXISTS deadline_target_insert BEFORE INSERT ON deadlines WHEN NEW.course_id IS NULL AND NEW.project_id IS NULL BEGIN SELECT RAISE(ABORT, 'deadline_target'); END");
        DB::unprepared("CREATE TRIGGER IF NOT EXISTS deadline_target_update BEFORE UPDATE OF course_id, project_id ON deadlines WHEN NEW.course_id IS NULL AND NEW.project_id IS NULL BEGIN SELECT RAISE(ABORT, 'deadline_target'); END");
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            return;
        }

        DB::unprepared('DROP TRIGGER IF EXISTS projects_completion_range_insert');
        DB::unprepared('DROP TRIGGER IF EXISTS projects_completion_range_update');
        DB::unprepared('DROP TRIGGER IF EXISTS progress_pct_range_insert');
        DB::unprepared('DROP TRIGGER IF EXISTS progress_pct_range_update');
        DB::unprepared('DROP TRIGGER IF EXISTS deadline_target_insert');
        DB::unprepared('DROP TRIGGER IF EXISTS deadline_target_update');
    }
};
