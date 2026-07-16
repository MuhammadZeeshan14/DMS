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
- [OCR Tools (Server Only)](#ocr-tools-server-only)
- [Barcode & QR Labels](#barcode--qr-labels)
- [Virus Scanning](#virus-scanning)
- [Metadata & Custom Fields](#metadata--custom-fields)
- [Local vs Production Checklist](#local-vs-production-checklist)
- [Security](#security)
- [Documentation](#documentation)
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
- **Sanctum session auth** — web session cookie for Blade UI; optional Bearer token for API clients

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

- PHP **8.2** or higher (with `ext-pdo`, `ext-mbstring`, `ext-fileinfo`; `ext-gd` optional — barcodes/QR use SVG and do not require GD)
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
| `APP_ENV` | `local` / `production` — affects virus-scan fail policy | `local` |
| `APP_URL` | Public URL of your app (used in QR deep links) | `http://localhost` |
| `DB_CONNECTION` | Database driver (`mysql` or `sqlite`) | `mysql` |
| `DB_DATABASE` | Database name | `dms` |
| `DB_USERNAME` / `DB_PASSWORD` | Database credentials | — |
| `FILESYSTEM_DISK` | Storage disk (`local` or `s3`) | `local` |
| `QUEUE_CONNECTION` | Queue driver (`database`, `redis`, `sync`) | `database` |
| `SESSION_DRIVER` | Session driver | `database` |
| `STORAGE_QUOTA_GB` | Dashboard storage quota | `10` |
| `VIRUS_SCAN_DRIVER` | `auto` \| `clamav` \| `defender` \| `skip` | `auto` |
| `VIRUS_SCAN_FAIL_OPEN` | Missing scanner → clean (`true`) or error (`false`). Unset = auto from `APP_ENV` | unset |
| `VIRUS_SCAN_REQUIRE_CLEAN` | Block download unless virus status is `clean`. Unset = true in production | unset |
| `CLAMAV_PATH` | Optional absolute path to `clamscan` | unset |
| `DEFENDER_MPCMDRUN` | Optional path to Windows `MpCmdRun.exe` | unset |
| `OCR_TESSERACT_PATH` / `OCR_PDFTOTEXT_PATH` / `OCR_PDFTOPPM_PATH` | Optional OCR binary overrides | unset |

> `.env` is **not committed** to version control. Never commit real credentials.

---

## Default Credentials

Created automatically by `php artisan migrate --seed`:

| Field | Value |
|-------|-------|
| Email | `admin@dms.local` |
| Password | Local dev default: `Admin@12345` — or set `SEED_ADMIN_PASSWORD` in `.env` before seeding |

**Change this password immediately after first login.** On staging/production, always set `SEED_ADMIN_PASSWORD` to a strong unique value before running seeders.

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

## OCR Tools (Server Only)

OCR and PDF text extraction run **on the application server**, not on user machines.

| Who | Needs Tesseract / pdftotext? |
|-----|------------------------------|
| End users (browser) | **No** — they only use the website |
| Local XAMPP (dev PC) | Optional — only if you want OCR working while developing |
| Production / live server | **Yes** — install once for the whole company |

Without these tools, upload, search by name/metadata, folders, approvals, and the rest of the app still work. You only lose text extraction from PDFs/images (and therefore OCR Search for those files) until the server tools are installed.

### Windows (XAMPP / Windows server)

**1. Tesseract OCR**
1. Download the installer.
2. Install to e.g. `C:\Program Files\Tesseract-OCR`.
3. Enable **Add to PATH** during setup (or add that folder to the system `PATH` manually).
4. Verify in PowerShell:
   ```powershell
   tesseract --version
   ```

**2. pdftotext (Poppler)**
1. Download a Windows Poppler build.
2. Install 
3. Add the folder that contains `pdftotext.exe` to `PATH` (often `C:\poppler\Library\bin` or `C:\poppler\bin`).
4. Verify:
   ```powershell
   pdftotext -v
   ```

**3. Restart Apache / XAMPP** (and any open terminals) so the updated `PATH` is picked up.

**4. Run the queue worker** so uploads are processed:
```powershell
cd D:\xampp\htdocs\DMS
php artisan queue:work
```
Keep this process running (or manage it with NSSM / Task Scheduler / Supervisor on Linux).

### Linux (typical production)

```bash
# Debian / Ubuntu
sudo apt-get update
sudo apt-get install -y tesseract-ocr poppler-utils

# Verify
tesseract --version
pdftotext -v

# Keep the queue worker running (example with Supervisor)
php artisan queue:work
```

### Notes

- **DOCX / TXT / CSV** text is extracted in PHP without Tesseract.
- **pdftotext** is used for normal text PDFs; **Tesseract** is used for images and scanned PDFs (often with `pdftoppm` from the same Poppler package).
- On production, install these packages **once on the server**. Multiple concurrent users do not each install OCR — they all share the server’s queue worker and tools.
- If tools are installed but PHP cannot find them (`where tesseract` / `which pdftotext` fails), set absolute paths in **that environment’s** `.env` only (do not hard-code in source):
  ```env
  OCR_TESSERACT_PATH=
  OCR_PDFTOTEXT_PATH=
  OCR_PDFTOPPM_PATH=
  ```
  Leave them empty when PATH works — production Linux packages (`apt install tesseract-ocr poppler-utils`) usually need no path overrides.
- After fixing tools, re-upload the file **or** open the document preview and click **Re-run OCR**, then confirm status/extracted text before searching.
- Admins can open **Admin → OCR Engine** (`/admin/ocr`) to see whether Tesseract / Poppler are detected.

---

## Barcode & QR Labels

The DMS generates **Code 128 barcodes** and **QR codes** (deep link to the document) as **SVG** — this works without PHP GD (default XAMPP often has GD disabled).

### Use in the UI

1. On upload/edit: type a barcode value, use **Generate**, or camera **Scan** (Chrome/Edge; ZXing fallback).
2. On document preview: barcode + QR preview images, **Print label**, **Download barcode/QR**.
3. **Generate barcode** creates a value if missing, then opens the printable label page.

### Local (XAMPP)

```bash
composer install   # needs endroid/qr-code + picqer/php-barcode-generator
php artisan serve
```

Optional: enable GD in `php.ini` (`extension=gd`) only if you later want PNG writers; SVG works without it.

Set a real `APP_URL` so QR links resolve correctly:

```env
APP_URL=http://127.0.0.1:8000
```

### Production

1. Keep `APP_URL=https://your-domain.example`.
2. Ensure Composer packages are installed on deploy (`composer install --no-dev --optimize-autoloader`).
3. No extra OS packages needed for barcode/QR (SVG generation is pure PHP).

### Routes

| Route | Purpose |
|-------|---------|
| `GET /files/{file}/barcode.png` | Barcode SVG (inline) |
| `GET /files/{file}/qr.png` | QR SVG (inline) |
| `GET /files/{file}/label` | Printable label |
| `POST /files/{file}/label/generate` | Create barcode value if missing |

---

## Virus Scanning

Uploads run `VirusScanJob`. Behaviour is environment-aware so local Windows works without ClamAV, while production stays strict.

| Driver | When to use |
|--------|-------------|
| `auto` | Try ClamAV, then Windows Defender (Windows only) |
| `clamav` | Linux production (recommended) |
| `defender` | Windows-only deployments |
| `skip` | Local demos only — **not for production** |

### Local Windows (no ClamAV)

```env
APP_ENV=local
VIRUS_SCAN_DRIVER=auto
# fail_open defaults to true outside production → missing scanner marks files clean
```

Microsoft Defender is used when `MpCmdRun.exe` is available. If neither scanner is found, files are marked **clean** so development is not blocked. Preview shows the engine used (`windows_defender`, `none`, `skipped`, …).

### Production Linux

```env
APP_ENV=production
VIRUS_SCAN_DRIVER=clamav
# Optional:
# CLAMAV_PATH=/usr/bin/clamscan
# VIRUS_SCAN_FAIL_OPEN=false
# VIRUS_SCAN_REQUIRE_CLEAN=true
```

Install ClamAV on the server:

```bash
# Debian / Ubuntu
sudo apt-get update
sudo apt-get install -y clamav clamav-daemon
sudo freshclam
clamscan --version
```

With `APP_ENV=production` and unset fail-open flags:

- Missing scanner → status **`error`** (not silently clean).
- Download/stream require status **`clean`** (infected / pending / error are blocked).

Always run a queue worker on production:

```bash
php artisan queue:work
# or Supervisor / systemd unit
```

After changing virus env vars:

```bash
php artisan config:clear
```

---

## Metadata & Custom Fields

Stored mostly in `files_metadata` (+ `custom_field_values` for typed fields).

| Field | Where |
|-------|--------|
| Barcode, Reference Number, Remarks, Owner, File ID | Upload / Edit / Preview / Search |
| Custom fields | **Admin → Custom Fields** (templates per document type), then Upload/Edit |

**Note:** Admin Custom Fields lists **field templates**, not uploaded documents. Filled values appear on each file’s preview.

```env
# No extra env needed for metadata. Use document type names consistently
# (e.g. Invoice) between admin definitions and the upload "File Type" dropdown.
```

---

## Local & Production Setup

### Local (XAMPP / `php artisan serve`)

| Step | Action |
|------|--------|
| 1 | `composer install` && `npm install && npm run build` (copy `resources/js/dms.js` → `public/js/dms.js` if you edit JS) |
| 2 | Copy `.env.example` → `.env`, set `APP_KEY`, MySQL DB |
| 3 | `APP_ENV=local`, `APP_URL=http://127.0.0.1:8000` |
| 4 | `VIRUS_SCAN_DRIVER=auto` (Defender / fail-open is fine) |
| 5 | Optional OCR tools on PATH; open **Admin → OCR Engine** to verify |
| 6 | `php artisan migrate --seed` |
| 7 | `php artisan serve` **and** `php artisan queue:work` (or `QUEUE_CONNECTION=sync`) |
| 8 | Soft-refresh browser (`Ctrl+F5`) after JS/CSS changes |

### Production deploy

| Step | Action |
|------|--------|
| 1 | `APP_ENV=production`, `APP_DEBUG=false`, real `APP_URL=https://…` |
| 2 | `composer install --no-dev --optimize-autoloader` |
| 3 | `php artisan migrate --force` |
| 4 | `VIRUS_SCAN_DRIVER=clamav` + install ClamAV; leave fail-open unset |
| 5 | Install `tesseract-ocr` + `poppler-utils`; verify **Admin → OCR Engine** |
| 6 | Configure Supervisor/systemd for `queue:work` (and `schedule:run` if used) |
| 7 | `php artisan config:cache` && `php artisan route:cache` && `php artisan view:cache` |
| 8 | Ensure `storage/` and `bootstrap/cache/` are writable by the web user |
| 9 | Do **not** use `VIRUS_SCAN_DRIVER=skip` on production |

---

## Security

- All routes under `/dashboard`, `/files`, `/folders`, and `/admin` require an authenticated, active, non-terminated session.
- File and folder access is enforced by Laravel Policies (`FilePolicy`, `FolderPolicy`) in addition to RBAC middleware.
- Admin routes are restricted to employees with the **Admin** role via `EnsureAdmin` middleware.
- Sanctum tokens are invalidated on logout.
- `.env`, `/vendor`, `/node_modules`, and `/storage/*.key` are excluded from version control via `.gitignore`.
- **Secrets live in `.env` only** — database credentials, `APP_KEY`, `OPENAI_API_KEY`, AWS keys, and mail passwords are read via `config/*.php` and must never be hardcoded in source.
- **Production:** set `APP_DEBUG=false`, use `SEED_ADMIN_PASSWORD` (strong, unique) when running seeders, and change the seeded admin password after first login.
- **Web auth:** AJAX calls use the **session cookie** (same-origin), not a token in browser storage.
- **Vite exposure:** only `VITE_APP_NAME` is defined in `.env.example`. Do not prefix sensitive values with `VITE_` — they would be bundled into frontend assets.

## License

Proprietary — internal use only.
