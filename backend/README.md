# CPSPT API

The Laravel API powers authentication, role-scoped dashboards, courses and assignments, project submissions, progress reports, reviews, and deadlines.

See the repository [setup guide](../README.md) for environment configuration and local development. Run the backend checks from this directory with:

```bash
php artisan test
```

### Optional BUBT account import

For the scraping-data import, set `CPSPT_BUBT_DATA_PATH` in `.env` to the scraping-data directory. It reads the faculty list, the available student verification record(s), and matching local faculty photos.

For a student CSV roster, securely place both `students_1.csv` and `students.csv` in a directory outside the web root, then set:

```dotenv
CPSPT_BUBT_STUDENT_CSV_PATH=/secure/path/student-roster
CPSPT_BUBT_STUDENT_DEPARTMENT="Computer Science Engineering"
```

The CSV importer uses only `student_id`, `name`, `email`, `intake`, and `section`. It assigns the configured department, preserves the section values, skips duplicate student IDs, and ignores phone, CGPA, credits, and project-group fields. When both data sources are configured, their student records are combined; duplicate IDs are imported once. The department setting is required for CSV imports.

Run the CSV-only importer on a server with:

```bash
php artisan config:clear
php artisan migrate --force
php artisan db:seed --class=BubtAccountSeeder --force
```

To run the regular database seeder, use `php artisan db:seed --force`; it also runs the BUBT importer when either BUBT data path is configured. Run `php artisan storage:link` when importing faculty photos.

Newly imported accounts receive unique temporary passwords. The importer writes a one-time credentials report under `storage/app/private/bubt-import-credentials/`; keep it private, deliver credentials securely, and delete it after distribution. Imported users must change their password before using the workspace. For records without a section, sections are assigned by roll order in department/intake groups, 45 per section.
