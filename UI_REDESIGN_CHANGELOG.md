# DMS Pro UI Redesign — Review Guide

Every implementation section is searchable with `UI-REDESIGN`. Blade, CSS, and JavaScript blocks use `START`/`END` markers; isolated configuration changes use a single marker.

## Foundation and assets

| File | Area | Change and compatibility notes | Review tag |
|---|---|---|---|
| `vite.config.js` | Build | Reduced Vite to the canonical `app.css` and `app.js` entries. | canonical application asset entry points |
| `resources/css/app.css` | Build | Imports the DMS design system through Vite. | single Vite CSS entry point |
| `resources/css/dms.css` | Design system | Added semantic light/dark tokens, shell and component styling, responsive behavior, reduced motion, guest styling, and compatibility rules for legacy view classes. Existing class names remain supported. | enterprise design tokens; legacy view contract bridge; shared guest experience |
| `resources/js/app.js` | Theme | Added persistent `dms_theme` behavior, toggle state, and dismissible success messages. | persistent light/dark theme controller |
| `resources/js/dms.js` | Modals | Added focus return, initial focus, Escape handling, ARIA state, and body scroll state while retaining public modal functions. | accessible modal focus and keyboard management |

## Shared layouts and components

| File | Area | Change and compatibility notes | Review tag |
|---|---|---|---|
| `resources/views/layouts/app.blade.php` | Authenticated shell | Uses Vite, applies theme before paint, reorganizes sidebar groups, adds the theme toggle, improves mobile navigation semantics, and replaces inline logout styling. Existing IDs and permission checks are preserved. | themed application document shell; workflow-oriented sidebar navigation; persistent theme switcher; accessible shell interactions |
| `resources/views/layouts/guest.blade.php` | Guest shell | New shared authentication shell with Vite assets, Bootstrap compatibility, and theme support. | shared guest layout with theme support |
| `resources/views/components/ui/page-header.blade.php` | UI primitive | Reusable page heading with optional kicker, description, icon, and action slot. | reusable enterprise page heading |
| `resources/views/components/ui/panel.blade.php` | UI primitive | Reusable content panel with header and action slot. | reusable content panel |
| `resources/views/components/ui/empty-state.blade.php` | UI primitive | Accessible empty-state component with optional action slot. | reusable accessible empty state |
| `resources/views/components/ui/status-badge.blade.php` | UI primitive | Semantic badge primitive supporting tone and icon. | reusable semantic status badge |

## Authentication

| File | Area | Change and compatibility notes | Review tag |
|---|---|---|---|
| `resources/views/auth/login.blade.php` | Sign in | Rebuilt as an enterprise split-panel login while preserving `/login`, token storage, Enter-to-submit, IDs, and error behavior. | enterprise sign-in experience; accessible login interaction |
| `resources/views/auth/register.blade.php` | Registration | Joined the shared themed guest styling while preserving every hierarchy dropdown, field name, validation hook, and submission function. | registration page joins the shared themed guest experience |
| `resources/views/auth/forgot-password.blade.php` | Recovery | Rebuilt as a consistent administrator-assisted recovery screen. | consistent password recovery information page |
| `resources/views/auth/forgot_password.blade.php` | Legacy recovery alias | Delegates to the canonical recovery view. | legacy view name aligned |

## Workspace views

The following views received standardized, descriptive page headings without changes to their routes, controller data, forms, or action hooks:

- `resources/views/dashboard/index.blade.php` — dashboard welcome and primary actions (`focused dashboard welcome`).
- `resources/views/documents/index.blade.php` — library overview (`standardized document workspace heading`).
- `resources/views/documents/folder.blade.php` — folder workspace (`standardized folder heading`).
- `resources/views/documents/subfolder.blade.php` — nested folder workspace (`standardized sub-folder heading`).
- `resources/views/documents/recent.blade.php` — recent documents (`standardized recent documents heading`).
- `resources/views/documents/edit.blade.php` — metadata editing (`standardized metadata editor heading`).
- `resources/views/documents/folder_edit.blade.php` — folder settings (`standardized folder editor heading`).
- `resources/views/documents/preview.blade.php` — document preview (`standardized document preview heading`).
- `resources/views/search/basic.blade.php` — search (`standardized search heading`).
- `resources/views/search/advanced.blade.php` — filter search (`standardized advanced-search heading`).
- `resources/views/search/saved.blade.php` — saved searches (`standardized saved-search heading`).
- `resources/views/activity/index.blade.php` — personal/global audit history (`standardized activity heading`).
- `resources/views/profile/index.blade.php` — account settings (`standardized profile heading`).
- `resources/views/upload/modal.blade.php` — semantic dialog labeling and close control (`accessible enterprise upload workflow shell`).

## Administration views

The following views received standardized administration headings while retaining existing management operations:

- `resources/views/admin/employees.blade.php` — employee management.
- `resources/views/admin/create-employee.blade.php` — employee creation.
- `resources/views/admin/employee-permissions.blade.php` — role and permission assignment.
- `resources/views/admin/pending.blade.php` — account approvals.
- `resources/views/admin/organizations.blade.php` — organization hierarchy.
- `resources/views/admin/roles.blade.php` — role/permission reference.
- `resources/views/admin/activity.blade.php` — system audit activity.

Each uses a `standardized ... heading` review tag.

## Suggested review commands

```powershell
git diff --stat
git diff -- resources/css resources/js
git diff -- resources/views/layouts resources/views/components
git diff -- resources/views/auth
git diff -- resources/views/documents resources/views/search
git diff -- resources/views/admin
Get-ChildItem resources -Recurse -File | Select-String -Pattern 'UI-REDESIGN'
```

The review tags are intentionally retained until approval.

## SRS feature completion 1: upload and indexing

This increment completes only the first approved partial feature. No folder-management, sharing, workflow, reporting, notification, or backup feature work is included.

| File | Area | Change and compatibility notes | Review tag |
|---|---|---|---|
| `app/Http/Requests/UploadFileRequest.php` | Single/ZIP validation | Centralizes the supported formats, 50 MB limit, dates, classification, identifiers, barcode/QR, retention, and searchable metadata validation. Existing field names remain valid. | unified upload validation contract |
| `app/Http/Requests/UploadBatchRequest.php` | Multiple/folder validation | Adds bounded 100-file batch validation, one relative path per file, folder authorization, and shared metadata validation. | validated multiple and folder upload request |
| `app/Http/Controllers/Api/FileController.php` | Upload API | Adds tracked multiple/folder uploads, relative hierarchy creation, partial-failure reporting, batch status, and safe ZIP response handling. Existing `/api/v1/files` behavior remains compatible. | complete single, ZIP, multiple, and folder upload API |
| `routes/api.php` | Upload API routes | Adds `POST /api/v1/files/batch` and owner/admin-only `GET /api/v1/files/batches/{batch}` before generic file routes. | multiple and folder upload endpoints |
| `app/Services/FileUploadService.php` | Storage, ZIP and extraction | Checks storage writes, persists the full SRS metadata set, indexes source paths, bounds ZIP entries/size, blocks traversal entries, and runs OCR tools through cross-platform executable discovery. | durable storage and complete searchable upload metadata; secure bounded ZIP upload and indexing; cross-platform OCR command execution |
| `app/Jobs/AutoIndexJob.php` | Search indexing | Includes every persisted metadata value and searchable custom field in the combined index. | index every persisted metadata value |
| `app/Jobs/VirusScanJob.php` | Upload safety | Invokes ClamAV through cross-platform executable discovery without shell-specific redirection. The existing development fallback is preserved when ClamAV is unavailable. | cross-platform virus scanner invocation; executable discovery works on Windows and Unix hosts |
| `app/Jobs/BulkUploadJob.php` | Queue compatibility | Aligns the job class name with its PSR-4 filename. | align the queued job class with its PSR-4 filename |
| `app/Models/BulkUploadBatch.php` | Batch persistence | Corrects the table and columns to match the existing migration. | align bulk upload model with migration schema |
| `app/Models/BulkUploadItem.php` | Batch items | Corrects fillable columns to match the existing migration. | align bulk upload item model with migration schema |
| `app/Models/SearchIndex.php` | Search persistence | Corrects the searchable text column and disables nonexistent timestamps, fixing index creation. | align search index model with its persisted schema |
| `database/migrations/2026_04_25_151920_create_bulk_upload_tracking.php` | Rollback safety | Corrects the batch table name used by `down()`. | match the table created by up() so rollbacks remain safe |
| `database/migrations/2026_04_25_152032_create_search_index.php` | Test/database compatibility | Creates MySQL FULLTEXT only on MySQL, allowing the same schema to run under SQLite tests. | portable search-index migration for automated upload tests |
| `resources/views/upload/modal.blade.php` | Upload workflow | Adds folder mode, a directory picker, visible batch list, local PDF/image preview, SRS classification/indexing fields, expiry/retention, barcode/QR and OCR expectations while retaining modal IDs and hooks. | folder upload mode; directory picker preserves relative paths for folder uploads; safe local preview for selected PDF and image uploads; SRS upload metadata fields; visible indexing expectation for OCR-capable files |
| `resources/js/dms.js` | Upload interaction | Replaces the broken per-file `/file` call with one tracked `/files/batch` request, preserves folder-relative paths, adds safe batch rendering and previews, validates document IDs against the server, and supports all four modes. | unified single, multiple, folder, and ZIP picker behavior; local upload preview lifecycle; server-coordinated document identifier; reviewable batch file list with relative paths; atomic batch and folder upload submission |
| `resources/css/dms.css` | Upload presentation | Styles batch lists, metadata disclosure and processing hints with semantic theme tokens. | complete upload and indexing workflow |
| `tests/Feature/UploadAndIndexingTest.php` | Regression coverage | Covers tracked multiple upload, preserved folder hierarchy, extended metadata persistence and search indexing. | upload and indexing regression coverage |

## Verification coverage

- `tests/Feature/UiRenderingTest.php` verifies the themed guest shell on sign-in and password-recovery routes (`guest shell rendering regression coverage`).
- Production Vite build verified with generated CSS/JS manifest entries.
- Blade compilation and route registration verified.
- Login inspected in light and dark themes at desktop width and at 375px; the mobile page has no horizontal overflow.
