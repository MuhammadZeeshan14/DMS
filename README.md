# DMS Pro — Document Management System

A Laravel-based Document Management System with role-based access control, a full organisational hierarchy, folder permissions, full-text search, and an admin panel for managing employees and organisations.

---

## Table of Contents

- [Features](#features)
- [Tech Stack](#tech-stack)
- [Requirements](#requirements)
- [Installation](#installation)
- [Environment Variables](#environment-variables)
- [Default Credentials](#default-credentials)
- [Roles & Permissions](#roles--permissions)
- [Organisational Hierarchy](#organisational-hierarchy)
- [Admin Panel](#admin-panel)
- [API](#api)
- [Project Structure](#project-structure)
- [Development Notes](#development-notes)
- [Security](#security)
- [License](#license)

---

## Features

- **Document upload & management** — single and bulk upload with drag-and-drop
- **Role-based access control (RBAC)** — five built-in roles with fine-grained permissions
- **Org hierarchy scoping** — users only see data within their department/org scope
- **Folder management** — create, edit, and permission-scope folders
- **File versioning** — upload new versions; browse full version history
- **Check-in / Check-out** — prevent concurrent edits by locking files
- **Full-text search** — basic and advanced search with saved searches and autocomplete
- **OCR & metadata extraction** — auto-indexing via background jobs
- **Virus scanning** — pluggable virus-scan job per upload
- **Activity log** — full audit trail of all user actions
- **Admin panel** — employee management, org tree, role assignment, document permissions
- **Sanctum token auth** — web session + API token issued on login so `dms.js` API calls work seamlessly

---

## Tech Stack

| Layer | Technology |
|-------|-----------|
| Backend | Laravel 11 (PHP 8.2+) |
| Frontend | Blade templates, vanilla JS (`dms.js`), Bootstrap Icons |
| Auth | Laravel Sanctum (session + token) |
| Database | MySQL / MariaDB (SQLite for local dev) |
| Queue | Database queue (jobs for OCR, virus scan, bulk upload, auto-index) |
| Storage | Local disk (configurable to S3 via `FILESYSTEM_DISK`) |
| Build | Vite + npm |

---

## Requirements

- PHP **8.2** or higher (with `ext-pdo`, `ext-mbstring`, `ext-fileinfo`)
- Composer
- Node.js & npm
- MySQL 8 / MariaDB 10.6+ (or SQLite for quick local dev)

---

## Installation

```bash
# 1. Clone the repository
git clone https://github.com/your-org/dms.git
cd dms

# 2. Install PHP dependencies
composer install

# 3. Install and build front-end assets
npm install && npm run build

# 4. Create your environment file
cp .env.example .env
php artisan key:generate

# 5. Configure your database in .env, then run migrations and seed
php artisan migrate --seed

# 6. Create the storage symlink (serves uploaded files)
php artisan storage:link

# 7. Start the development server
php artisan serve
```

Open [http://127.0.0.1:8000](http://127.0.0.1:8000) and sign in with the default admin credentials below.

> **Queue worker** — background jobs (OCR, virus scan, bulk upload) require a running worker:
> ```bash
> php artisan queue:work
> ```

---

## Environment Variables

Key variables in `.env` (see `.env.example` for the full list):

| Variable | Description | Default |
|----------|-------------|---------|
| `APP_URL` | Public URL of your app | `http://localhost` |
| `DB_CONNECTION` | Database driver (`mysql` or `sqlite`) | `mysql` |
| `DB_DATABASE` | Database name | `dms` |
| `DB_USERNAME` / `DB_PASSWORD` | Database credentials | — |
| `FILESYSTEM_DISK` | Storage disk (`local` or `s3`) | `local` |
| `QUEUE_CONNECTION` | Queue driver (`database`, `redis`, `sync`) | `database` |
| `SESSION_DRIVER` | Session driver | `database` |

> `.env` is **not committed** to version control. Never commit real credentials.

---

## Default Credentials

Created automatically by `php artisan migrate --seed`:

| Field | Value |
|-------|-------|
| Email | `admin@dms.local` |
| Password | `Admin@12345` |

**Change this password immediately after first login.**

### Seeded org hierarchy

```
Default Organization
  └── Head Company
        └── Main Office (Karachi)
              └── Administration
                    └── IT
```

Use **Admin → Organizations** to extend the tree, or assign employees via **Admin → Employees → Add Employee**.

---

## Roles & Permissions

| Role | Data scope | Upload | Manage folders | Admin panel |
|------|-----------|--------|----------------|-------------|
| **Admin** | Entire organisation | Yes | Yes (any folder) | Yes |
| **Manager** | Own department | Yes | Yes (own folders) | No |
| **Employer** | Own department | Yes | No | No |
| **Employee** | Own department | Yes | Yes (own folders) | No |
| **Viewer** | Own department | No | No | No |

Non-admin users only see documents and folders permitted by their role, department scope, and any explicit `DocumentPermission` grants configured by an admin.

---

## Organisational Hierarchy

```
Organization
  └── Company
        └── Office
              └── Department
                    └── Sub-Department
                          └── Employee
```

Each employee belongs to one sub-department. Visibility rules walk upward through the tree: sub-department → department → office → company → organisation.

---

## Admin Panel

Accessible only to users with the **Admin** role (`/admin/*`):

- **Employees** — list, filter, approve pending registrations, assign roles, reset passwords, manage per-employee document permissions
- **Add Employee** — create active accounts with cascade org-hierarchy dropdowns
- **Organizations** — manage the full org tree (org → company → office → department → sub-department)
- **Roles** — view system roles
- **Activity Log** — full audit trail of logins, uploads, downloads, edits, and deletions

---

## API

The front-end (`dms.js`) communicates with a JSON API under `/api/v1/`. All authenticated endpoints require a Sanctum Bearer token (stored in `localStorage` as `dms_token`, issued automatically on web login).

**Public endpoints** (no token required):

| Method | Endpoint | Description |
|--------|----------|-------------|
| GET | `/api/v1/public/organizations` | List organisations (for registration dropdowns) |
| GET | `/api/v1/public/companies` | List companies |
| GET | `/api/v1/public/offices` | List offices |
| GET | `/api/v1/public/departments` | List departments |
| GET | `/api/v1/public/sub-departments` | List sub-departments |

**Authenticated endpoints (examples):**

| Method | Endpoint | Description |
|--------|----------|-------------|
| GET | `/api/v1/files/{id}/download` | Get a signed download URL |
| GET | `/api/v1/files/{id}` | File detail + metadata |
| PATCH | `/api/v1/files/{id}/metadata` | Update file metadata |
| DELETE | `/api/v1/files/{id}` | Delete a file |
| GET | `/api/v1/folders` | List folders (scoped by role) |
| POST | `/api/v1/folders` | Create a folder |

---

## Project Structure

```
app/
  Http/
    Controllers/        # Web + API controllers
    Middleware/         # RBAC, active-employee checks
    Requests/           # Form request validation
  Jobs/                 # Queue jobs (OCR, virus scan, bulk upload, auto-index)
  Models/               # Eloquent models
  Policies/             # File & folder authorization policies
  Services/             # FileUploadService, FileNamingService, CheckInOutService
  Support/              # UserDataScope (role-based query scoping)
resources/
  js/
    dms.js              # Main front-end JS (upload, download, search, modals)
  views/
    layouts/            # app.blade.php (main shell)
    documents/          # folder, subfolder, preview, edit views
    admin/              # Admin panel views
    upload/             # Upload modal
public/
  js/dms.js             # Compiled/served copy of resources/js/dms.js
  css/dms.css           # Compiled styles
routes/
  web.php               # Web routes (auth, dashboard, files, admin)
  api.php               # API routes (/api/v1/*)
```

---

## Development Notes

- **Styles:** `resources/css/dms.css` → copied to `public/css/dms.css`. Loaded via `asset('css/dms.css')`.
- **JS build:** After editing `resources/js/dms.js`, run `npm run build` to update `public/build/` assets, **and** manually copy to `public/js/dms.js` which is the file referenced directly by `app.blade.php`.
- **Authentication:** Web login (`POST /login`) creates both a Laravel session and a Sanctum token. The token is stored in `localStorage` as `dms_token` for subsequent API calls from `dms.js`.
- **Cascade dropdowns:** Registration and Add Employee forms use the `/api/v1/public/*` endpoints — no auth token required.
- **Queue:** Set `QUEUE_CONNECTION=database` and run `php artisan queue:work` for OCR, virus scanning, and bulk-upload jobs.

---

## Security

- All routes under `/dashboard`, `/files`, `/folders`, and `/admin` require an authenticated, active, non-terminated session.
- File and folder access is enforced by Laravel Policies (`FilePolicy`, `FolderPolicy`) in addition to RBAC middleware.
- Admin routes are restricted to employees with the **Admin** role via `EnsureAdmin` middleware.
- Sanctum tokens are invalidated on logout.
- `.env`, `/vendor`, `/node_modules`, and `/storage/*.key` are excluded from version control via `.gitignore`.

---

## License

Proprietary — internal use only.
