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

## SRS feature completion 2: folder management

This increment completes folder management only. Metadata administration and the remaining partial/missing SRS modules have not been started.

| File | Area | Change and compatibility notes | Review tag |
|---|---|---|---|
| `database/migrations/2026_07_20_000001_create_folder_permissions_table.php` | Folder access | Adds explicit per-employee view/edit/admin grants with unique recipients and indexed lookups. | explicit folder access grants |
| `database/migrations/2026_07_20_000002_create_folder_favorites_table.php` | Favorites | Adds per-user folder favorites without changing folder records. | per-user folder favorites |
| `app/Models/FolderPermission.php` | Folder access | Adds the folder, employee and grantor relationships for explicit access. | explicit folder permission model |
| `app/Models/FolderFavorite.php` | Favorites | Adds the per-user favorite relationship model. | per-user folder favorite model |
| `app/Models/Folder.php` | Folder domain | Adds permission/favorite relationships, access-level checks and permission inheritance for nested folders. | folder access and favorite relationships |
| `app/Models/Employee.php` | Employee relationships | Adds folder permission and favorite relationships. | employee folder access relationships |
| `app/Services/FolderManagementService.php` | Copy, statistics and access | Deep-copies accessible folder trees and stored files with storage cleanup, calculates recursive statistics, and synchronizes grants across existing descendants. | recursive folder copy with storage rollback; recursive folder statistics; recursive explicit folder permission synchronization |
| `app/Http/Controllers/Api/FolderController.php` | Folder API | Adds safe copy, favorites, statistics and access endpoints; rejects hierarchy cycles and duplicate destination names; supplies move/share editor data. Existing create/update/delete routes remain compatible. | complete folder listing state and statistics; hierarchy-safe folder move; folder copy, favorite, sharing, and statistics endpoints |
| `app/Http/Controllers/DocumentController.php` | Folder workspace | Supplies favorite collections and recursive counts, sizes, owner totals, file types and last-upload data to Blade views. | favorite folder workspace summary; recursive folder statistics in the workspace |
| `app/Support/UserDataScope.php` | Visibility | Includes explicitly shared folders and their documents in scoped queries and honors inherited access. | include explicit folder access grants; explicit permissions inherit through the ancestor chain; visible folders expose their contained documents; folder permission levels govern contained file actions |
| `app/Policies/FolderPolicy.php` | Authorization | Adds separate copy, favorite and sharing abilities, and requires edit/admin folder grants for mutation/destructive actions. | folder copy, sharing, and favorite abilities |
| `app/Policies/FilePolicy.php` | Contained documents | Uses the folder-grant level when viewing, downloading, editing, deleting or sharing files contained by an accessible folder. | governed by the corresponding `UserDataScope` review tags |
| `app/Http/Controllers/Api/FileController.php` | Folder upload integration | Newly created directory-upload folders inherit the parent folder’s explicit access grants. | folder uploads inherit explicit access from their parent folder |
| `routes/api.php` | Folder API routes | Adds favorites, statistics, copy and permission endpoints before the generic folder route. | complete folder management endpoints |
| `resources/views/documents/index.blade.php` | Folder library | Adds favorite-folder quick access and favorite/copy actions to folder rows. | favorite folder quick access; folder favorite and copy actions |
| `resources/views/documents/folder.blade.php` | Folder workspace | Adds favorite, copy and settings actions plus recursive folder/file/owner/size statistics. | folder workspace actions; recursive folder statistics display |
| `resources/views/documents/subfolder.blade.php` | Nested workspace | Adds favorite/copy/settings actions and fixes structured breadcrumb rendering. | subfolder favorite and management actions; consistent structured breadcrumbs |
| `resources/views/documents/folder_edit.blade.php` | Folder settings | Adds safe destination selection, copy action and scoped per-employee access-level editing. | hierarchy-safe folder destination editor; explicit folder access editor; explicit folder access submission |
| `resources/js/dms.js` | Folder interactions | Adds optimistic favorite toggling and an accessible copy dialog with destination selection and server validation. | folder favorites and copy workflow |
| `resources/css/dms.css` | Folder presentation | Adds responsive, themed access-recipient controls. | complete folder management controls |
| `tests/Feature/FolderManagementTest.php` | Regression coverage | Covers cycle prevention, private favorites, descendant access propagation, deep copy/storage, contained-file visibility and recursive statistics. | folder management regression coverage |

## SRS feature completion 3: metadata management

This increment completes document metadata management only. It does not introduce new database tables, routes, approval workflow, notifications, reports, or backup behavior.

| File | Area | Change and compatibility notes | Review tag |
|---|---|---|---|
| `app/Models/File.php` | Metadata access | Adds an approved SRS metadata-key bridge so existing Blade/API code can safely read metadata-backed values such as document number, classification, category, tags and dates from `files_metadata`. Existing file columns and relationships remain unchanged. | SRS metadata bridge |
| `app/Services/FileMetadataService.php` | Metadata workflow | Centralizes SRS field definitions, validation-compatible rules, blank-value deletion, tag/keyword normalization, DB-defined custom field syncing, and automatic search reindexing after updates. | complete SRS metadata management service |
| `app/Models/CustomFieldDefinition.php` | Custom fields | Aligns the model fillable/casts/accessors with the existing custom field migration columns used by the controllers and views. | align custom field model with SRS metadata schema |
| `app/Models/CustomFieldValue.php` | Custom fields | Adds a display-value accessor that supports both legacy dynamic values and DB-defined custom field values. | custom metadata value display helper |
| `app/Http/Controllers/FileController.php` | Web metadata editing | Supplies complete metadata field definitions, metadata values, custom field definitions, and custom field values to the editor; updates all SRS metadata through the shared service and reindexes search. | complete metadata editor data; complete SRS metadata update workflow |
| `app/Http/Controllers/Api/FileController.php` | Metadata API | Expands `PATCH /api/v1/files/{file}/metadata` to accept complete SRS metadata, blank clearing, custom fields, dynamic `custom_*` values, custom field response data, and immediate reindexing. Existing endpoint and payload compatibility are preserved. | complete SRS metadata API update; include custom metadata values in file API payload |
| `app/Http/Controllers/SearchController.php` | Metadata search | Makes basic and advanced search metadata-aware across the complete SRS metadata set, adds structured filters for category, department, classification and status, and fixes the advanced-search input contract. | complete metadata-aware advanced search inputs; search across complete SRS metadata fields; keywords search includes all descriptive SRS metadata; structured SRS metadata filters |
| `resources/views/documents/edit.blade.php` | Metadata editor | Replaces the partial metadata form with grouped sections for identifiers, taxonomy, lifecycle, descriptors, remarks and DB-defined custom fields while preserving the existing `PUT /files/{file}` route and field names. | complete SRS metadata editor |
| `resources/views/documents/preview.blade.php` | Metadata preview | Displays complete saved SRS metadata, custom fields, workflow state and document actions in a review-friendly preview layout. | complete SRS metadata preview |
| `resources/views/search/advanced.blade.php` | Metadata search UI | Aligns the form with controller field names and adds filters for document ID, descriptors, category, department, classification, confidentiality, status, dates, size, owner and OCR inclusion. | metadata-aware advanced search form |
| `resources/css/dms.css` | Metadata presentation | Adds responsive, theme-aware styles for metadata edit, preview, definition-list and search panels. | complete metadata management screens |
| `tests/Feature/MetadataManagementTest.php` | Regression coverage | Covers complete web metadata updates, custom fields, metadata rendering, API blank clearing, dynamic custom fields, search reindexing and structured metadata search. | metadata management regression coverage |

## Verification coverage

- `tests/Feature/UiRenderingTest.php` verifies the themed guest shell on sign-in and password-recovery routes (`guest shell rendering regression coverage`).
- Production Vite build verified with generated CSS/JS manifest entries.
- Blade compilation and route registration verified.
- Login inspected in light and dark themes at desktop width and at 375px; the mobile page has no horizontal overflow.
