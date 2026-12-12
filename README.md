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

To import BUBT accounts, set `CPSPT_BUBT_DATA_PATH` in `backend/.env` to the local scraping-data directory. To import the separate student CSV roster, securely place `students_1.csv` and `students.csv` outside the web root, then set `CPSPT_BUBT_STUDENT_CSV_PATH` and `CPSPT_BUBT_STUDENT_DEPARTMENT` in `backend/.env`. CSV imports preserve the supplied section and use only student ID, name, email, intake, and section; other CSV fields are ignored. See the [backend import guide](backend/README.md#optional-bubt-account-import) for server commands and details.

Each newly imported account receives a unique temporary password. The seeder writes the credentials to a private, permission-restricted CSV under `backend/storage/app/private/bubt-import-credentials/`; share it securely with account holders and delete it after distribution. Imported users must change their password before accessing the workspace. Run `php artisan storage:link` to serve imported profile photos.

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
2. Admins create student and supervisor accounts, create or edit courses, and assign multiple course members from a searchable checkbox list.
3. Students sign in with the account supplied by the administrator. Student accounts include a unique student ID, department, section, and intake.
4. Students submit a document or source URL and add dated progress reports.
5. Assigned supervisors review submissions, record feedback and scores, and update project status.
6. Administrators and assigned supervisors can create course or project deadlines.
7. After a project is approved, its administrator or assigned supervisor can define required papers, choose each paper's file type, and optionally attach a format example. Students upload each requested paper; supervisors can approve it or request a revision without changing the project's approved status.

Public registration is disabled. Account creation and course assignments are restricted to administrators. Uploaded documents and paper examples are stored on Laravel's private disk and downloads require project access. Paper uploads accept PDF, DOC, DOCX, ZIP, or TXT files up to 10 MB, with each required paper's selected format enforced.

## Checks

```bash
cd backend && php artisan test
cd frontend && npm run lint
cd frontend && npm run build
```

## Release and production deployment

The production layout used for this project is:

- `192.168.88.88`: application server at `/opt/CPSPT` (Linux paths are case-sensitive), serving the built frontend and Laravel API.
- `192.168.88.161`: public Nginx reverse proxy forwarding `cpsp.hridoy.com.bd` to the application server.
- Public DNS points `cpsp.hridoy.com.bd` to `27.147.227.252`; the network/router forwards HTTP and HTTPS to the proxy. Keep the application server and PostgreSQL private.

### Prepare and publish a release

Run the checks from the repository root before releasing:

```bash
cd backend && php artisan test
cd ../frontend && npm run lint && npm run build
```

Commit the finished changes on the development branch. To release changes from `main` through the `release` branch:

```bash
git switch release
git pull --ff-only origin release
git merge --ff-only main
git push origin release
```

If Git cannot fast-forward, stop and resolve the branch history rather than force-pushing. Deploy only commits that have been pushed to `origin/release`.

### Deploy on the application server

SSH to `192.168.88.88`. Confirm the working tree is clean before updating; preserve and investigate any local server changes instead of overwriting them:

```bash
ssh shahed@192.168.88.88
cd /opt/CPSPT
git status --short
git fetch origin
git switch release
git pull --ff-only origin release
```

Keep the server's `.env`, uploaded files, and other runtime data out of Git. Configure `backend/.env` for production (`APP_ENV=production`, `APP_DEBUG=false`, the public `APP_URL`, and the PostgreSQL connection). Preserve the existing `APP_KEY`; never generate a new key during a routine release.

Before deploying database changes, take a database backup and back up `backend/storage` if it contains uploads:

```bash
pg_dump -Fc -h 127.0.0.1 -U cpspt_user -d cpsp_db \
  -f "/tmp/cpspt-before-deploy-$(date +%F-%H%M%S).dump"
```

Use the actual database name from `.env`. The dump contains account data and password hashes; keep it private and remove temporary copies securely when no longer needed. Do not put database dumps, `.env`, or uploaded files in the public web root.

The committed lock file currently resolves Symfony 8 packages which require **PHP 8.4.1 or newer**. Ensure both CLI PHP and PHP-FPM meet that version and have the required Laravel extensions before installing dependencies. Then update the backend:

```bash
cd /opt/CPSPT/backend
composer install --no-dev --optimize-autoloader
php artisan migrate --force
php artisan optimize:clear
php artisan optimize
```

`migrate --force` applies pending migrations while preserving existing data. Never use `migrate:fresh` on production, and do not run `db:seed` during a routine deploy. `composer update` belongs in development when intentionally changing dependencies; deploy the resulting `composer.lock` and use `composer install` on the server.

Build the frontend with the same-origin API path:

```bash
cd /opt/CPSPT/frontend
npm ci
VITE_API_URL=/api npm run build
```

The application-server Nginx site should use `/opt/CPSPT/frontend/dist` as its root, route `/api/` through PHP-FPM to `/opt/CPSPT/backend/public/index.php`, and serve `/storage/` from `/opt/CPSPT/backend/storage/app/public/`. Check the PHP-FPM socket against its pool's `listen` setting. Test configuration and reload services:

```bash
sudo nginx -t
sudo systemctl reload nginx
sudo systemctl reload php-fpm
curl -I -H 'Host: cpsp.hridoy.com.bd' http://127.0.0.1/
```

The Laravel PHP-FPM pool runs as `apache` on the current CentOS host. It must be able to write to `backend/storage` and `backend/bootstrap/cache`; keep private uploads private and do not use world-writable permissions such as `777`. When SELinux is enforcing, assign persistent `httpd_sys_rw_content_t` contexts to Laravel's writable storage/cache paths and apply them with `restorecon`. Public profile images are served from `backend/storage/app/public`; copy that directory to the app server when moving existing user records because database dumps do not include image files.

### Verify the public reverse proxy

The Nginx site on `192.168.88.161` should proxy the domain to `http://192.168.88.88`, preserve the `Host` header, and forward the client IP and original protocol. TLS is configured at the public edge/proxy. After a release, from the proxy server run:

```bash
sudo nginx -t
sudo systemctl reload nginx
curl -I -H 'Host: cpsp.hridoy.com.bd' http://192.168.88.88/
curl -I -H 'Host: cpsp.hridoy.com.bd' http://127.0.0.1/
curl -I https://cpsp.hridoy.com.bd/
```

Expect successful `200` responses for the frontend. Then hard-refresh the browser, sign in, and verify an authenticated API action and any feature changed by the release. For document workflows, test an authorized upload and download; files are stored on Laravel's private disk and require persistent backups. The current application does not dispatch background jobs, so a queue worker is not needed. Keep Nginx, PHP-FPM, and PostgreSQL enabled on the application host; only the public proxy needs public HTTP/HTTPS access.

If verification fails, inspect Laravel logs (`backend/storage/logs`), `journalctl -u php-fpm`, and Nginx error logs on the host that returned the error. Do not roll back by deleting uploaded files or running destructive migrations. Restore a database backup only with a deliberate recovery plan; prefer fixing forward with a tested release.
