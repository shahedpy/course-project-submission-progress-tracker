# Course Project Submission & Progress Tracker

CPSPT is a role-based workspace for course project proposals, submissions, progress reports, supervisor feedback, and deadlines.

## Stack

- **Frontend:** React, TypeScript, Vite, Tailwind CSS, shadcn/ui
- **Backend:** Laravel 13, PHP 8.3+, Sanctum bearer tokens
- **Database:** SQLite for local development; PostgreSQL is supported for deployment

## Local setup

### Backend

```bash
cd backend
composer install
cp .env.example .env
php artisan key:generate
```

Set `CPSPT_ADMIN_PASSWORD` in `backend/.env` to a unique password of at least 16 characters, then initialize the database and create the administrator:

```bash
php artisan migrate --seed
php artisan serve --host 127.0.0.1 --port 8000
```

The seeder creates the `CSE-474` sample course. It creates an administrator only when `CPSPT_ADMIN_PASSWORD` is configured; it does not create accounts with default passwords. For PostgreSQL, configure `DB_CONNECTION`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, and `DB_PASSWORD` in `.env` before migrating.

### Frontend

In a second terminal:

```bash
cd frontend
npm install
npm run dev
```

Vite proxies `/api` to `http://127.0.0.1:8000` by default. Set `VITE_BACKEND_URL` in `frontend/.env.local` to use another local backend address. For a separately hosted frontend, set `VITE_API_URL` to the backend API base URL when building.

## First use and roles

1. Sign in with the administrator account configured for the seeder.
2. Admins create student and supervisor accounts, create or edit courses, and assign course members.
3. Students sign in with the account supplied by the administrator. Student accounts include a unique student ID, department, section, and intake.
4. Students submit a document or source URL and add dated progress reports.
5. Assigned supervisors review submissions, record feedback and scores, and update project status.
6. Administrators and assigned supervisors can create course or project deadlines.

Public registration is disabled. Account creation and course assignments are restricted to administrators. Uploaded documents are stored on Laravel's private disk and downloads require project access.

## Checks

```bash
cd backend && php artisan test
cd frontend && npm run lint
cd frontend && npm run build
```
