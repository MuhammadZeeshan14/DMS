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

## SRS feature completion 4: OCR and content extraction

This increment completes OCR/content extraction only. It does not change stored file binaries, upload routes, database schema, approval workflow, notifications, reports, or backup behavior.

| File | Area | Change and compatibility notes | Review tag |
|---|---|---|---|
| `app/Services/DocumentTextExtractionService.php` | OCR/content extraction | Adds the shared extraction pipeline for plain text, CSV/log, DOCX XML, PDF text layers, scanned PDF first-page OCR when Poppler/Tesseract are available, and image OCR when Tesseract is available. Persists OCR status, engine/source, processed timestamp, word count, dimensions/page count where available, OCR text, failure details and refreshed search indexes. | complete OCR and content extraction service |
| `app/Services/FileUploadService.php` | Upload integration | Replaces duplicate upload-time extraction code with the shared OCR/content extraction service while preserving upload behavior and immediate searchability. | shared OCR extraction pipeline; upload uses the same OCR/content extraction pipeline as queued processing |
| `app/Jobs/MetadataExtractorJob.php` | Queue processing | Replaces shell-specific job internals with the shared extraction service and supports forced reprocessing. | queued OCR uses shared extraction service |
| `app/Jobs/VirusScanJob.php` | Post-scan processing | Resolves the shared extractor through the service container when the sync queue driver is used, preserving post-virus-scan extraction without manual job dependency issues. | sync queue still resolves the shared OCR extractor through the container |
| `app/Http/Controllers/Api/FileController.php` | OCR API | Adds `POST /api/v1/files/{file}/ocr/reprocess` for users authorized to update the file, records audit activity and returns refreshed metadata/custom-field payloads. | OCR retry endpoint |
| `routes/api.php` | OCR API route | Adds the reprocess route inside the existing `edit_files` permission group. | OCR retry endpoint preserves existing file permissions |
| `resources/views/documents/preview.blade.php` | OCR review UI | Adds an OCR panel showing extraction status, engine, word count, extracted text and a reprocess action. | OCR extraction review panel |
| `resources/js/dms.js` | OCR interaction | Adds a current-payload-compatible OCR loader, safe extracted-text rendering and manual reprocess interaction while preserving the existing global hook. | OCR panel supports current metadata payload and safe rendering |
| `resources/css/dms.css` | OCR presentation | Styles extracted text in a bounded, responsive, theme-aware monospace panel. | complete metadata management screens |
| `app/Models/BarcodeRoutingRule.php` | Barcode routing | Aligns model fillable/casts/relationship with the existing barcode routing migration. | align barcode rule model with routing schema |
| `app/Services/AutoClassifyService.php` | Barcode classification | Adds barcode-prefix based folder/type/tag auto-classification with longest-prefix matching and search reindexing. | barcode-driven metadata classification |
| `app/Jobs/BarcodeReaderJob.php` | Barcode extraction | Uses portable process execution for `zbarimg`, records barcode scan status/errors/count, applies routing rules and refreshes search indexing. | portable barcode extraction and routing |
| `tests/Feature/OcrAndExtractionTest.php` | Regression coverage | Covers upload-time text extraction, OCR metadata persistence, search indexing, manual reprocess, preview rendering and barcode routing classification. | OCR and extraction regression coverage |

## SRS feature completion 5: version control and check-in/check-out

This increment completes document version control only. It does not change database schema, folder sharing, approval workflow, notifications, reports, or backup behavior.

| File | Area | Change and compatibility notes | Review tag |
|---|---|---|---|
| `app/Models/File.php` | Version history | Updates version-chain traversal so version history returns the complete chain from any version, including child versions when viewing an older record. | complete version chain traversal |
| `app/Services/CheckInOutService.php` | Check-out, check-in and rollback | Enforces latest-version checkout rules, prevents locked-document conflicts, creates explicit next-version records during check-in, copies stable metadata/custom fields/permissions, extracts/indexes new file content, releases locks, and creates rollback as a new latest version from a historical binary. | controlled checkout lock rules; controlled check-in creates an explicit next version; rollback creates a fresh version from the selected historical binary |
| `app/Http/Controllers/Api/FileController.php` | Version API | Enriches version-history payloads with lock metadata and adds `POST /api/v1/files/{file}/rollback` for authorized editors. | version rollback endpoint |
| `routes/api.php` | Version API route | Adds rollback under the existing `edit_files` permission group. | version rollback endpoint preserves existing edit permissions |
| `resources/views/documents/preview.blade.php` | Version workflow UI | Adds a document preview version-control panel with checkout state, check-in upload form for the lock holder, full version history and rollback actions for historical versions. | version control workflow panel |
| `resources/js/dms.js` | Version interaction | Adds rollback confirmation, API call, toast feedback and redirect to the newly created latest version. | version rollback interaction |
| `resources/css/dms.css` | Version presentation | Adds responsive, theme-aware styles for version rows and the check-in form. | complete metadata management screens |
| `tests/Feature/VersionControlTest.php` | Regression coverage | Covers checkout locking, check-in version creation and lock release, complete chain history from older versions, rollback copy/version creation, metadata carry-forward and search indexing. | version control regression coverage |

## SRS feature completion 6: document sharing and permission management

This increment completes explicit document sharing only. It does not change routes, controller names, database schema, roles, folder sharing, approval workflow, notifications, reports, or backup behavior.

| File | Area | Change and compatibility notes | Review tag |
|---|---|---|---|
| `app/Services/DocumentSharingService.php` | Document access | Adds a shared permission synchronizer for grant/sync modes, recipient deduplication, owner exclusion, highest-level conflict resolution and effective-access reporting. | explicit document sharing synchronization |
| `app/Services/FileUploadService.php` | Upload-time sharing | Routes upload-time document grants through the shared sharing service so upload and later sharing use the same normalization rules. | upload-time grants use the shared document permission service |
| `app/Http/Controllers/Api/FileController.php` | Sharing API | Completes the existing `POST /api/v1/files/{file}/permissions` endpoint with grant/sync behavior, refreshed file payloads, effective-access metadata and audit logging. | complete document sharing API |
| `app/Support/UserDataScope.php` | Visibility | Includes explicit document permissions in scoped file queries, allowing private files to become visible without broadening folder visibility. | include explicit document access grants |
| `app/Models/Employee.php` | Sharing relationships | Adds the employee-to-document-permission relationship used by sharing workflows and tests. | employee document sharing relationships |
| `resources/views/documents/preview.blade.php` | Preview actions | Adds the permission-aware Share action to the document preview header/action area. | document sharing action |
| `resources/js/dms.js` | Sharing interaction | Adds the enhanced sharing modal, current-recipient chips, recipient removal, employee loading, sync submission and routes share buttons through the enhanced modal export. Existing public hooks remain available. | complete document sharing modal; route share actions through the enhanced modal override |
| `resources/css/dms.css` | Sharing presentation | Adds themed, responsive chip/list styles for explicit document access recipients. | complete document sharing controls |
| `tests/Feature/DocumentSharingTest.php` | Regression coverage | Covers private-file visibility through explicit grants, download/edit permission levels, sync-mode revocation and preview share-action rendering. | document sharing regression coverage |

## SRS feature completion 7: approval workflow

This increment completes the document approval workflow only. It does not implement notifications, reports, backup/restore, archive management, or help/user-guide behavior.

| File | Area | Change and compatibility notes | Review tag |
|---|---|---|---|
| `database/migrations/2026_07_20_000003_create_document_approvals_table.php` | Workflow persistence | Adds document approval requests with requester, optional reviewer assignment, pending/approved/rejected/cancelled states, decision notes and timestamps; also seeds `approve_files` and grants it to existing Admin/Manager-role employees. | document approval workflow records |
| `app/Models/DocumentApproval.php` | Workflow domain | Adds the approval model and relationships to the document, requester, assignee and decision-maker. | document approval workflow model |
| `app/Models/File.php` | Workflow relationships | Adds approval history and pending-approval helpers without changing existing file columns. | document approval workflow relationships; document approval workflow helpers |
| `app/Models/Employee.php` | Workflow relationships | Adds requester and assignee approval relationships for inbox/history views. | employee document approval relationships |
| `app/Services/DocumentApprovalService.php` | Workflow rules | Centralizes pending-inbox scoping, submit, approve and reject decisions; keeps metadata `status` and search indexing synchronized. | document approval workflow service |
| `app/Policies/FilePolicy.php` | Authorization | Adds submit/approve abilities using existing edit, view and new `approve_files` permission checks. | document approval workflow abilities |
| `app/Http/Controllers/Api/FileController.php` | Workflow API | Adds approval inbox, submit, approve and reject JSON endpoints and includes latest approval state in file payloads. | complete document approval workflow API; include approval state in file API payload; document approval workflow formatter |
| `app/Http/Controllers/FileController.php` | Web workflow | Supplies reviewer options to preview and handles submit/approve/reject web form actions. | document approval reviewer options; web document approval workflow actions |
| `app/Http/Controllers/WorkflowController.php` | Workflow page | Adds the permission-aware workflow inbox page. | document approval inbox page |
| `routes/api.php` | Workflow API routes | Adds approval inbox, submit, approve and reject routes under existing auth/permission middleware. | document approval inbox endpoint; document approval submission endpoint preserves existing edit permissions; document approval decision endpoints |
| `routes/web.php` | Workflow web routes | Adds the workflow inbox and web form routes for submit/approve/reject. | document approval workflow routes; web document approval workflow routes |
| `database/seeders/DatabaseSeeder.php` | Permissions | Adds the `approve_files` permission for fresh installs. | document approval workflow permission |
| `database/migrations/2026_05_05_000001_seed_role_default_permissions.php` | Role defaults | Includes `approve_files` in Admin and Manager default permission descriptions. | document approval workflow permission |
| `app/Services/FileMetadataService.php` | Metadata compatibility | Adds workflow statuses to the existing status validation/options so approval decisions remain searchable and editable. | complete SRS metadata management service |
| `resources/views/layouts/app.blade.php` | Navigation | Adds permission-aware Workflow Inbox navigation. | document approval inbox navigation |
| `resources/views/documents/preview.blade.php` | Preview workflow | Adds approval status summary, submit form, approval/rejection controls and approval history. | document approval workflow state; document approval workflow status summary; document approval workflow panel |
| `resources/views/workflow/inbox.blade.php` | Workflow inbox | Adds the enterprise workflow inbox with pending approval cards and reviewer decision actions. | document approval inbox view |
| `resources/views/upload/modal.blade.php` | Upload metadata | Adds workflow status options while preserving existing status field names. | upload status options include workflow states |
| `resources/views/search/advanced.blade.php` | Search filters | Adds workflow status values to advanced search. | advanced search can filter workflow status values |
| `resources/css/dms.css` | Workflow presentation | Adds responsive, theme-aware approval panel and inbox card styling. | document approval workflow screens |
| `tests/Feature/DocumentApprovalWorkflowTest.php` | Regression coverage | Covers submission, scoped inbox visibility, approve/reject decisions, metadata status synchronization and web rendering. | document approval workflow regression coverage |

## SRS feature completion 8: notifications and notification center

This increment completes in-app notifications only. It does not implement outbound email/SMS/push delivery, reports, backup/restore, archive management, or help/user-guide behavior.

| File | Area | Change and compatibility notes | Review tag |
|---|---|---|---|
| `database/migrations/2026_07_20_000004_create_dms_notifications_table.php` | Notification persistence | Adds per-employee in-app notifications with type, title, body, action URL, structured data and read state. | in-app notification records |
| `app/Models/DmsNotification.php` | Notification domain | Adds the notification model and employee relationship target. | in-app notification model |
| `app/Models/Employee.php` | Notification relationships | Adds the employee-to-notifications relationship. | employee notification relationships |
| `app/Services/NotificationService.php` | Notification delivery | Centralizes notification creation, fan-out, unread counts, pagination and mark-read operations. | in-app notification delivery service |
| `app/Http/Controllers/NotificationController.php` | Web notification center | Adds notification center rendering and mark-read/all-read web actions. | notification center web actions |
| `app/Http/Controllers/Api/NotificationController.php` | Notification API | Adds notification list, unread count, mark-read and mark-all-read endpoints with scoped ownership checks. | notification center API |
| `routes/web.php` | Notification web routes | Adds `/notifications`, `/notifications/read-all` and per-notification read routes inside existing auth middleware. | notification center web routes |
| `routes/api.php` | Notification API routes | Adds `/api/v1/notifications`, unread count, mark-read and mark-all-read endpoints inside existing Sanctum/active employee middleware. | notification center endpoints |
| `resources/views/notifications/index.blade.php` | Notification center UI | Adds the enterprise notification center with unread state, action links, mark-read controls and pagination. | notification center view |
| `resources/views/layouts/app.blade.php` | Navigation and topbar | Adds notification navigation and a topbar unread badge without changing existing search/theme/upload controls. | notification center navigation; notification unread badge |
| `resources/js/dms.js` | Notification interaction | Fetches unread counts and updates sidebar/topbar notification badges. | notification unread badge |
| `resources/css/dms.css` | Notification presentation | Adds themed notification badge, center, list item, unread and responsive styles. | notification badge affordances; notification center screens |
| `app/Services/DocumentApprovalService.php` | Workflow notifications | Emits notifications to assigned/eligible reviewers when approval is requested and to requesters when approval is decided. | approval workflow notifications; approval decision notifications |
| `app/Http/Controllers/Api/FileController.php` | Sharing notifications | Emits recipient notifications when document permissions are granted/synced. | document sharing notifications |
| `tests/Feature/NotificationCenterTest.php` | Regression coverage | Covers approval-request notifications, decision notifications, sharing notifications, unread counts, mark-read/all-read and center rendering. | notification center regression coverage |

## SRS feature completion 9: reports and analytics

This increment completes Reports & Analytics only. It does not implement backup/restore, archive management, category administration, outbound notifications, or help/user-guide behavior.

| File | Area | Change and compatibility notes | Review tag |
|---|---|---|---|
| `app/Services/ReportAnalyticsService.php` | Analytics data | Adds scoped report aggregation for summary KPIs, document type/status/classification breakdowns, upload/activity trends, top contributors and CSV export rows. Uses existing `UserDataScope` so results remain permission-aware. | scoped reports and analytics service |
| `app/Http/Controllers/ReportController.php` | Web reports | Adds the reports dashboard and CSV export actions for users with `view_files`. | reports dashboard web actions |
| `app/Http/Controllers/Api/ReportController.php` | Reports API | Adds a JSON reports endpoint for the same scoped analytics payload. | reports dashboard API |
| `routes/web.php` | Reports routes | Adds `/reports` and `/reports/export` under existing authenticated web middleware. | reports and analytics web routes |
| `routes/api.php` | Reports API route | Adds `/api/v1/reports` under existing Sanctum/active employee middleware. | reports and analytics endpoint |
| `resources/views/layouts/app.blade.php` | Navigation | Adds permission-aware Reports navigation. | reports and analytics navigation |
| `resources/views/reports/index.blade.php` | Reports dashboard UI | Adds enterprise analytics panels, date filters, CSV export action, KPI cards, trend bars, breakdown bars and contributor table. | reports and analytics dashboard view |
| `resources/css/dms.css` | Reports presentation | Adds responsive, theme-aware report filter, KPI, chart, breakdown and table styling. | reports and analytics screens |
| `tests/Feature/ReportsAnalyticsTest.php` | Regression coverage | Covers scoped API analytics, admin/global visibility, web rendering and CSV export content filtering. | reports and analytics regression coverage |

## SRS feature completion 10: archive management

This increment completes Archive Management only. It does not implement backup/restore, category administration, outbound notifications, reports beyond the existing analytics module, or help/user-guide behavior.

| File | Area | Change and compatibility notes | Review tag |
|---|---|---|---|
| `app/Services/ArchiveManagementService.php` | Archive workflow | Adds reversible archive/restore behavior using existing metadata status values, preserving file binaries, versions, permissions and soft-delete state while refreshing search indexing. | reversible document archive service |
| `app/Policies/FilePolicy.php` | Authorization | Adds archive/restore abilities based on existing `delete_files` plus admin-level file access. | archive management abilities |
| `app/Http/Controllers/ArchiveController.php` | Web archive actions | Adds archive listing, archive, and restore web actions. | archive management web actions |
| `app/Http/Controllers/Api/ArchiveController.php` | Archive API | Adds archived document listing, archive, and restore JSON endpoints. | archive management API |
| `routes/web.php` | Archive web routes | Adds `/archive`, `/files/{file}/archive`, and `/files/{file}/restore-archive` under existing authenticated web middleware. | archive management web routes |
| `routes/api.php` | Archive API routes | Adds `/api/v1/archive`, archive, and restore endpoints under existing Sanctum/active employee middleware. | archive management endpoints |
| `resources/views/layouts/app.blade.php` | Navigation | Adds permission-aware Archive navigation. | archive management navigation |
| `resources/views/documents/preview.blade.php` | Document actions | Adds archive/restore actions to the document preview for authorized users. | document archive actions |
| `resources/views/archive/index.blade.php` | Archive UI | Adds an enterprise archive management page with archived metadata and restore controls. | archive management view |
| `resources/css/dms.css` | Archive presentation | Adds responsive, theme-aware archived document list styling. | archive management screens |
| `tests/Feature/ArchiveManagementTest.php` | Regression coverage | Covers archive/restore metadata behavior, non-destructive storage state, archive listing, activity logging and view rendering. | archive management regression coverage |

## SRS feature completion 11: category management

This increment completes Category Management only. It does not change document metadata categories, approval workflow, backup/restore, or help/user-guide behavior.

| File | Area | Change and compatibility notes | Review tag |
|---|---|---|---|
| `app/Models/Category.php` | Category domain | Fixes the category-to-folder relationship to use `folders.category_id` and adds the owning organization relationship. | org-scoped category relationships |
| `app/Models/Folder.php` | Folder taxonomy | Allows optional `category_id` assignment and adds the folder-to-category relationship without changing folder route or permission contracts. | allow folder taxonomy assignment without changing existing folder contracts; folder category relationship |
| `database/migrations/2026_04_25_151515_create_categories_table.php` | Schema rollback | Drops the folder foreign key/column before dropping categories so rollback order is safe. | category rollback safety |
| `app/Http/Controllers/CategoryController.php` | Web category management | Adds permission-aware create, list, update and delete actions scoped to the signed-in user's organization. Prevents deleting categories still used by active folders. | category management web workflow |
| `app/Http/Controllers/Api/CategoryController.php` | Category API | Adds JSON list/create/update/delete endpoints with org scoping, validation, activity logging and in-use delete protection. | category management api workflow |
| `app/Http/Controllers/Api/FolderController.php` | Folder API integration | Loads category data in folder responses, validates optional `category_id` on create/update, and supplies categories to the folder editor. | expose folder category in list responses; folder category assignment validation; folder category editor data; folder category update validation; org-scoped folder category guard |
| `app/Http/Controllers/DocumentController.php` | Document library | Eager-loads folder categories so the document library can show category badges without N+1 lookups. | load folder categories for document library badges |
| `routes/web.php` | Category web routes | Adds `/categories` management routes under existing authenticated and `manage_folders` middleware. | category management web routes |
| `routes/api.php` | Category API routes/dropdowns | Adds `/api/v1/categories` CRUD endpoints and `/api/v1/dropdowns/categories` for folder forms. | category dropdown data; category management api endpoints |
| `resources/views/layouts/app.blade.php` | Navigation | Adds a permission-aware Categories navigation item for users who can manage folders. | category management navigation |
| `resources/views/categories/index.blade.php` | Category UI | Adds a management page with create form, category table, inline edit forms, folder counts, empty state and delete protection affordances. | category management page |
| `resources/views/documents/index.blade.php` | Document library UI | Adds category badges to the folder table while preserving existing folder actions. | folder category badge |
| `resources/views/documents/folder_edit.blade.php` | Folder editor UI | Adds category assignment to the folder editor and sends it through the existing folder update JavaScript flow. | folder category assignment field; persist folder category assignment from the editor |
| `resources/js/dms.js` | New folder modal | Adds optional category loading and submission to the existing vanilla-JS folder creation modal. | new folder category selector; populate folder category dropdown; include category assignment in folder creation payload |
| `tests/Feature/CategoryManagementTest.php` | Regression coverage | Covers category CRUD, folder assignment/update, in-use delete protection and web page rendering. | category management regression coverage |

## SRS feature completion 12: backup and restore management

This increment completes Backup & Restore Management as an admin-only workflow. Backup creation captures database rows, stored files and a manifest; restore uploads are validated by default, and destructive restore application requires an explicit confirmation phrase.

| File | Area | Change and compatibility notes | Review tag |
|---|---|---|---|
| `app/Services/BackupManagementService.php` | Backup/restore domain | Adds portable ZIP backup creation, backup listing metadata, secure filename download lookup, restore package validation, and confirmation-gated restore application for database/storage snapshots. | safe backup package creation; restore package verification and guarded application |
| `app/Http/Controllers/BackupController.php` | Web backup management | Adds admin-only backup list, create, download and validate/apply restore actions. | backup and restore web actions |
| `app/Http/Controllers/Api/BackupController.php` | Backup API | Adds JSON backup list/create/restore endpoints plus backup download under existing admin-level authorization. | backup and restore api workflow |
| `routes/web.php` | Backup web routes | Adds `/admin/backups`, create, download and restore routes inside the existing admin route group. | backup and restore web routes |
| `routes/api.php` | Backup API routes | Adds `/api/v1/backups` list/create/download/restore under existing `manage_organizations` middleware. | backup and restore api endpoints |
| `resources/views/layouts/app.blade.php` | Navigation | Adds an admin-only Backups navigation item. | backup and restore navigation |
| `resources/views/admin/backups.blade.php` | Backup UI | Adds an enterprise backup management page with create action, backup package table, download actions and restore validation/application form. | backup and restore management page |
| `tests/Feature/BackupManagementTest.php` | Regression coverage | Covers backup package creation/list/download, restore validation, confirmation-gated apply protection and admin page rendering. | backup and restore regression coverage |

## SRS feature completion 13: help center and user guide

This increment completes the in-app Help Center/User Guide only. It is read-only and does not change business workflow behavior, permissions, database schema, or existing document actions.

| File | Area | Change and compatibility notes | Review tag |
|---|---|---|---|
| `app/Http/Controllers/HelpController.php` | Help web page | Adds an authenticated help center page with workflow sections and role-aware available action flags. | role-aware help center web page |
| `app/Http/Controllers/Api/HelpController.php` | Help API | Adds a JSON help payload for future client-side help/search usage, including permission-aware available actions. | help center api payload |
| `routes/web.php` | Help web route | Adds `/help` under existing authenticated middleware. | help center web route |
| `routes/api.php` | Help API route | Adds `/api/v1/help` under existing Sanctum/active employee middleware. | help center api endpoint |
| `resources/views/layouts/app.blade.php` | Navigation | Adds Help Center to the authenticated sidebar for all signed-in users. | help center navigation |
| `resources/views/help/index.blade.php` | Help UI | Adds a responsive Help Center with quick shortcuts, role-aware action checklist and workflow guide cards. | help center page |
| `resources/css/dms.css` | Help presentation | Adds theme-aware responsive cards, role-action list, and guide layout styles. | help center screens |
| `tests/Feature/HelpCenterTest.php` | Regression coverage | Covers authenticated page rendering, role-aware API payload and guest redirect behavior. | help center regression coverage |

## SRS feature completion 14: document viewer tools and comments

This increment completes practical Document Viewer tools and document comments/highlights. It preserves existing download/edit/share/archive/version behavior and adds only viewer UI, inline preview streaming, and review-note persistence.

| File | Area | Change and compatibility notes | Review tag |
|---|---|---|---|
| `database/migrations/2026_07_21_000001_create_document_comments_table.php` | Viewer comments persistence | Adds document comments/highlights with author, type, optional page number, selected text, body, timestamps and soft deletes. | document viewer comments records |
| `app/Models/DocumentComment.php` | Viewer comments domain | Adds the comment model and relationships to files and employees. | document viewer comments model |
| `app/Models/File.php` | File relationships | Adds the file-to-comments relationship without changing existing file attributes or policies. | document viewer comments relationship |
| `app/Http/Controllers/DocumentCommentController.php` | Web comments | Adds permission-aware comment/highlight create and delete actions for document preview. | document viewer comment web actions |
| `app/Http/Controllers/Api/DocumentCommentController.php` | Comment API | Adds JSON list/create/delete endpoints for document viewer comments with owner/admin delete protection. | document viewer comment api actions |
| `app/Http/Controllers/FileController.php` | Viewer stream | Loads comments for preview and adds an authenticated inline preview stream for PDFs/images and browser-supported files. | inline document viewer stream |
| `routes/web.php` | Viewer web routes | Adds preview stream, comment create, and comment delete routes before the existing file show route. | document viewer stream and comments routes |
| `routes/api.php` | Viewer API routes | Adds comment list/create/delete routes before the existing file detail route. | document viewer comments api endpoints |
| `resources/views/documents/preview.blade.php` | Viewer UI | Adds zoom, rotate, print, PDF page jump, inline preview frame, fallback download state, comments form, highlight support, and review note list. | document viewer tools state; document viewer tools and comments |
| `resources/js/app.js` | Viewer controls | Adds vanilla-JS toolbar behavior for zoom, rotate, print and PDF page jumps. | document viewer toolbar controls |
| `resources/css/dms.css` | Viewer presentation | Adds responsive, theme-aware viewer frame, toolbar, fallback, comment and highlight styles. | document viewer tools and comments |
| `tests/Feature/DocumentViewerToolsTest.php` | Regression coverage | Covers preview rendering, comment lifecycle/activity logging, and inline preview stream access. | document viewer tools regression coverage |

## SRS feature completion 15: external document sharing links

This increment completes SRS external sharing basics: temporary public links, optional password protection, expiry, max-use limits, download restriction, public preview, and revocation. It preserves existing internal document sharing and permission behavior.

| File | Area | Change and compatibility notes | Review tag |
|---|---|---|---|
| `database/migrations/2026_07_21_000002_create_external_document_links_table.php` | External link persistence | Adds external link records with token hash, optional password hash, expiry, download flag, max uses, access counts, last access, and revocation timestamp. | external document sharing links records |
| `app/Models/ExternalDocumentLink.php` | External link domain | Adds link model, file/creator relationships, and usability/password helpers. | external document sharing link model |
| `app/Models/File.php` | File relationships | Adds file-to-external-links relationship without changing existing file payloads. | external document sharing links relationship |
| `app/Services/ExternalDocumentLinkService.php` | External link workflow | Creates random-token links, stores token hashes, generates one-time visible URLs, resolves tokens, tracks access, logs activity, and revokes links. | external document sharing link workflow |
| `app/Http/Controllers/ExternalDocumentLinkController.php` | Web/public links | Adds authenticated link creation/revocation/management plus public unlock, view, inline stream, and download actions. | external document sharing web workflow |
| `app/Http/Controllers/Api/ExternalDocumentLinkController.php` | External link API | Adds JSON list/create/revoke endpoints under existing sharing authorization. | external document sharing api workflow |
| `routes/web.php` | Web/public routes | Adds public `/external-share/{token}` routes and authenticated external-link management routes. | public external document sharing routes; external document sharing management routes |
| `routes/api.php` | API routes | Adds external-link list/create/revoke routes under the existing `manage_permissions` middleware. | external document sharing api endpoints |
| `resources/views/layouts/app.blade.php` | Navigation | Adds External Links navigation for users with `manage_permissions`. | external sharing navigation |
| `resources/views/documents/preview.blade.php` | Document preview | Adds external-link creation/revoke panel for authorized users. | external document sharing panel |
| `resources/views/external-links/unlock.blade.php` | Public unlock UI | Adds password entry screen for protected links using the guest layout. | password-protected external link unlock |
| `resources/views/external-links/show.blade.php` | Public share UI | Adds public shared-document view with inline preview and download restriction messaging. | external document sharing public view |
| `resources/views/external-links/manage.blade.php` | Link management UI | Adds a table of external links, usage, expiry, status, and revoke actions. | external document sharing management page |
| `resources/css/dms.css` | External sharing presentation | Adds theme-aware external-share forms, rows, public cards, and preview frame styles. | external document sharing screens |
| `tests/Feature/ExternalDocumentSharingTest.php` | Regression coverage | Covers API create/revoke, password-protected public unlock, view-only streaming, download blocking, preview panel rendering, and management page rendering. | external document sharing regression coverage |

## SRS feature completion 16: retention policy and legal hold governance

This increment completes the partial Archive/Retention Management SRS items that already had metadata fields but lacked operational workflows. It uses existing metadata storage and permissions; no route, payload, database schema, role, or permission names were removed.

| File | Area | Change and compatibility notes | Review tag |
|---|---|---|---|
| `app/Services/ArchiveManagementService.php` | Retention governance | Adds retention/expiry review queries, summary counts, legal hold apply/release, legal-hold-aware auto-archive, and guarded permanent delete for archived records only. File binaries are deleted only during explicit permanent delete. | retention policy and legal hold governance |
| `app/Policies/FilePolicy.php` | Authorization | Adds legal hold and permanent-delete abilities by reusing existing archive authorization and blocking permanent delete unless a document is archived and not on legal hold. | archive management abilities |
| `app/Http/Controllers/ArchiveController.php` | Web archive workflow | Supplies governance summary/retention queue data and adds web actions for legal hold, legal hold release, auto-archive and permanent delete. | archive management web actions |
| `app/Http/Controllers/Api/ArchiveController.php` | Archive API | Adds retention review, governance summary, legal hold, legal hold release, auto-archive and permanent-delete JSON actions while preserving existing archive/restore responses. | archive management API |
| `routes/web.php` | Archive web routes | Adds retention auto-archive, legal hold/release and permanent-delete routes under existing authenticated web middleware. | archive management web routes |
| `routes/api.php` | Archive API routes | Adds retention review, auto-archive, legal hold/release and permanent-delete API endpoints. | archive management endpoints |
| `resources/views/archive/index.blade.php` | Archive UI | Expands archive management into a retention workspace with KPI summary cards, a retention-review queue, legal hold controls, auto-archive action and guarded permanent-delete controls. | archive management view; retention governance summary; retention review queue |
| `resources/css/dms.css` | Archive presentation | Adds responsive layout support for governance cards, retention rows and archive action groups. | archive management screens |
| `tests/Feature/ArchiveManagementTest.php` | Regression coverage | Covers retention review API, legal-hold safeguards, auto-archive behavior, permanent delete guardrails, activity logging and storage deletion. | archive management regression coverage |

## SRS feature completion 17: approval workflow due dates, reminders, escalation and revisions

This increment completes the partial Workflow Management SRS items around review due dates, reminder/escalation tracking, and revision requests. It extends the existing approval workflow without changing approval permissions or the established submit/approve/reject behavior.

| File | Area | Change and compatibility notes | Review tag |
|---|---|---|---|
| `database/migrations/2026_07_21_000003_add_governance_fields_to_document_approvals_table.php` | Approval records | Adds nullable due date, reminder timestamp, escalation timestamp, revision request timestamp and revision notes to existing approval rows. Existing rows remain valid. | approval due dates reminders escalation and revisions; approval due dates reminders escalation and revisions rollback |
| `app/Models/DocumentApproval.php` | Approval model | Allows and casts the new workflow governance fields. | document approval workflow model |
| `app/Services/DocumentApprovalService.php` | Workflow domain | Accepts due dates on submission, orders pending approvals by due date, sends in-app due reminders, escalates overdue approvals, and records revision requests with requester notifications. | document approval workflow service; approval workflow notifications; approval decision notifications |
| `app/Http/Controllers/FileController.php` | Web workflow actions | Accepts approval due dates and adds a reviewer action for requesting revisions. | web document approval workflow actions |
| `app/Http/Controllers/Api/FileController.php` | Workflow API | Adds approval reminder/escalation processing, due-date submission, revision-request endpoint and response fields for due/reminder/escalation/revision state. | complete document approval workflow API; document approval workflow formatter |
| `app/Http/Controllers/WorkflowController.php` | Workflow inbox | Adds a permission-aware web action to run due reminder and escalation processing. | document approval inbox page |
| `routes/web.php` | Workflow web routes | Adds workflow reminder processing and approval revision-request routes. | document approval workflow routes; web document approval workflow routes |
| `routes/api.php` | Workflow API routes | Adds approval reminder/escalation and revision-request endpoints. | document approval inbox endpoint; document approval decision endpoints |
| `resources/views/documents/preview.blade.php` | Document approval UI | Adds due-date submission, pending due/overdue/escalated display, revision request action and revision notes in approval history. | document approval workflow status summary; approval workflow due date input; document approval workflow panel |
| `resources/views/workflow/inbox.blade.php` | Workflow inbox UI | Adds reminder run action, due/overdue/reminded/escalated badges and a revision shortcut. | document approval inbox view; approval due date and escalation state |
| `resources/css/dms.css` | Workflow presentation | Adds compact flag layout for due/reminder/escalation badges. | document approval workflow screens |
| `tests/Feature/DocumentApprovalWorkflowTest.php` | Regression coverage | Covers due-date submission, pending inbox data, reminder/escalation processing, notifications and revision-request behavior. | document approval workflow regression coverage |

## SRS feature completion 18: dashboard workspace intelligence

This increment completes the partial Dashboard SRS requirements using existing scoped document, metadata, approval, favorite-folder, activity and report data. It is read-only and does not change dashboard routes, permissions or backend mutations.

| File | Area | Change and compatibility notes | Review tag |
|---|---|---|---|
| `app/Http/Controllers/DashboardController.php` | Dashboard data | Adds scoped KPI data for today uploads, pending approvals, approved/expired/archived documents, storage usage, recent documents, recent activity, favorite folders, workflow status and seven-day upload trends. | complete SRS dashboard metrics; dashboard workflow activity and chart data; dashboard metadata aggregation helpers |
| `resources/views/dashboard/index.blade.php` | Dashboard UI | Adds completed KPI cards plus recent documents, recent activity, favorite folders, workflow status and upload-trend panels while retaining the existing welcome, quick actions and folder sections. | dashboard formatting helpers; complete SRS dashboard KPI cards; dashboard workflow clarity panels |
| `resources/css/dms.css` | Dashboard presentation | Adds responsive dashboard panel grids, list rows, icons and trend bars using semantic theme tokens. | complete SRS dashboard panels |
| `tests/Feature/DashboardWorkspaceTest.php` | Regression coverage | Covers dashboard rendering for SRS metrics, workflow panels, favorites, recent documents and scoped records. | dashboard workspace regression coverage |

## SRS feature completion 19: favorite documents

This increment completes the Favorite Documents SRS item that was still only covered by favorite folders. It adds per-user favorite documents without changing document visibility rules; only files the user can already view can be favorited or listed.

| File | Area | Change and compatibility notes | Review tag |
|---|---|---|---|
| `database/migrations/2026_07_21_000004_create_document_favorites_table.php` | Document favorites persistence | Adds a per-user document favorites table with unique file/user pairs and cascading cleanup. | per-user document favorites; document favorites rollback |
| `app/Models/DocumentFavorite.php` | Document favorites domain | Adds the favorite model and file/employee relationships. | per-user document favorite model |
| `app/Models/File.php` | File relationships | Adds favorites relationship and `isFavoriteFor()` helper for Blade/controllers. | per-user document favorites relationship; document favorite helper |
| `app/Models/Employee.php` | Employee relationships | Adds employee-to-document-favorites relationship. | employee document favorites relationship |
| `app/Http/Controllers/FileController.php` | Web favorite actions | Adds permission-aware favorite/unfavorite handlers for document preview forms. | document favorite web actions |
| `app/Http/Controllers/Api/FileController.php` | Favorite API | Adds list, favorite and unfavorite JSON endpoints using existing file visibility authorization. | document favorite api endpoints |
| `app/Http/Controllers/DashboardController.php` | Dashboard data | Supplies favorite documents to the dashboard alongside favorite folders. | dashboard workflow activity and chart data |
| `routes/web.php` | Web routes | Adds favorite/unfavorite document routes before the generic file preview route. | document favorite web routes |
| `routes/api.php` | API routes | Adds favorite document list/toggle endpoints before generic file detail routes. | document favorite api endpoints |
| `resources/views/documents/preview.blade.php` | Document preview | Adds a favorite/favorited action in the existing document action row. | document favorite action |
| `resources/views/dashboard/index.blade.php` | Dashboard UI | Adds Favorite Documents panel for pinned files. | dashboard workflow clarity panels |
| `tests/Feature/DocumentFavoriteTest.php` | Regression coverage | Covers API favorite/list/unfavorite, preview state, dashboard rendering and activity logging. | document favorite regression coverage |

## SRS feature completion 20: account lockout and password expiry

This increment completes the partial security/account-control SRS items for failed-login lockout and password expiry. It uses the existing `failed_login_count` and `account_locked_at` fields, adds nullable password timestamp fields, and preserves the current active/terminated account checks.

| File | Area | Change and compatibility notes | Review tag |
|---|---|---|---|
| `database/migrations/2026_07_21_000005_add_password_expiry_to_employees_table.php` | Account security schema | Adds nullable password changed/expiry timestamps without changing existing employees. | account lock and password expiry fields; password expiry fields rollback |
| `app/Models/Employee.php` | Employee account model | Allows/casts failed-login, lockout, login IP and password lifecycle fields. | account security fields; employee document favorites relationship |
| `app/Http/Controllers/Api/AuthController.php` | API authentication | Enforces 5 failed attempts, 15-minute lockout, expired-password blocking, failed-login audit events and success counter reset. | account lock and password expiry enforcement |
| `routes/web.php` | Web authentication | Mirrors lockout/expiry enforcement in the existing web login route and records last login IP. | account lock and password expiry enforcement |
| `app/Http/Controllers/RegisterController.php` | Registration | Records initial password timestamp for newly registered accounts. | account security records initial password timestamp |
| `app/Http/Controllers/AdminController.php` | Admin user management | Records admin-created password timestamp and clears lockout/expiry state on admin password reset. | account security records admin-created password timestamp; account security clears lockout on admin password reset |
| `app/Http/Controllers/ProfileController.php` | Profile password change | Records self-service password change timestamp and clears lockout/expiry state. | account security records self-service password change |
| `routes/api.php` | API password change | Records API password changes and clears stale lockout/expiry state. | account security records API password change |
| `tests/Feature/AccountSecurityTest.php` | Regression coverage | Covers repeated failed-login lockout, lock-window success reset and expired-password blocking. | account lock and password expiry regression coverage |

## SRS feature completion 21: demo enterprise master data seeding

This increment adds idempotent master data for realistic local/demo testing of organization hierarchy, role-based users and scoped permissions. It preserves the existing `admin@dms.local / Admin@12345` account and does not embed production/private employee data.

| File | Area | Change and compatibility notes | Review tag |
|---|---|---|---|
| `database/seeders/DatabaseSeeder.php` | Seeder orchestration | Calls the dedicated master-data seeder after canonical roles/permissions and the existing default setup. | existing seeder call plus `MasterDataSeeder` |
| `database/seeders/MasterDataSeeder.php` | Master data | Adds a reusable demo hierarchy for `DMS Pro Demo Group`, two companies, offices, departments, sub-departments, one demo employee per role, predictable demo credentials, and role permission scopes. Seeder uses stable natural keys so reruns do not duplicate records. | idempotent demo-enterprise master data seeder |
| `tests/Feature/MasterDataSeederTest.php` | Regression coverage | Verifies hierarchy records, demo employee credentials/status, role permissions/scopes, preserved admin password and idempotent reruns. | master data seeder regression coverage |

## Verification coverage

- `tests/Feature/UiRenderingTest.php` verifies the themed guest shell on sign-in and password-recovery routes (`guest shell rendering regression coverage`).
- Production Vite build verified with generated CSS/JS manifest entries.
- Blade compilation and route registration verified.
- Login inspected in light and dark themes at desktop width and at 375px; the mobile page has no horizontal overflow.

## DMS UI and hierarchy access update

This increment aligns the app with the requested document-management hierarchy image while preserving routes, controllers, schema, and existing upload/search contracts.

| File | Area | Change and compatibility notes | Review tag |
|---|---|---|---|
| `resources/views/layouts/app.blade.php` | App shell/navigation | Replaces the crowded sidebar with Dashboard, Notifications, My Documents, Recent Files, My Activity, Reports, and Archieve; keeps Employees/Organizations/Roles visible only for Admin; moves account/profile/sign out controls to the top-right topbar; removes topbar Upload/New Folder. | requested DMS hierarchy application shell; requested sidebar navigation; account controls moved to topbar |
| `resources/views/dashboard/index.blade.php` | Dashboard UI | Removes Dashboard upload/search/new-folder entry points and points users to My Documents for document operations. | dashboard upload/search moved to My Documents; dashboard search/upload entry points moved to My Documents |
| `resources/views/documents/index.blade.php` | My Documents UI | Renames the workspace to My Documents, adds Upload in the page header, and adds inline scoped document search. Employee users do not see folder creation controls. | My Documents upload and search workspace heading; My Documents scoped search results; employee folder creation UI restriction |
| `database/seeders/MasterDataSeeder.php` | Master data | Replaces the broad demo-enterprise seed with the A Hamson organization/company/office/department/sub-department hierarchy, 12 scoped users, predictable credentials, and folder-tree grants. | A Hamson hierarchy master data seeder |
| `app/Support/UserDataScope.php` | Access model | Centralizes Admin/Manager/Employee file and folder visibility, upload target resolution, upload placement, and folder-management restrictions according to the hierarchy image. | hierarchy global administrator check; hierarchy file visibility; hierarchy folder visibility; upload hierarchy guard; hierarchy upload target resolver; employee folder creation restriction |
| `app/Policies/FolderPolicy.php` | Folder authorization | Routes folder creation/update/delete/copy through hierarchy-aware guards so Employee-role users cannot create/manage folders. | employee folder creation restriction; hierarchy folder management guard |
| `app/Http/Requests/UploadFileRequest.php` and `app/Http/Requests/UploadBatchRequest.php` | Upload validation | Validates the resolved hierarchy upload target and blocks folder-upload creation where the user cannot create folders. | upload target hierarchy guard; folder upload creation hierarchy guard |
| `app/Http/Controllers/Api/FileController.php` and `app/Http/Controllers/FileController.php` | Upload handling | Resolves the final hierarchy folder before saving, so employee uploads land in their own sub-department folder. | upload target hierarchy guard |
| `app/Http/Controllers/Api/FolderController.php` | Folder API | Rejects folder creation when the user's hierarchy level does not permit it. | employee folder creation restriction |
| `app/Http/Controllers/DocumentController.php` | My Documents search | Adds scoped inline search over visible files only, matching title/type/folder/metadata. | My Documents inline scoped search |
| `tests/Feature/MasterDataSeederTest.php`, `tests/Feature/FolderManagementTest.php`, `tests/Feature/UploadAndIndexingTest.php`, `tests/Feature/DocumentsPageSearchTest.php` | Regression coverage | Covers A Hamson seed/idempotency, hierarchy visibility, Employee folder-create rejection, upload placement, and scoped My Documents search. | A Hamson hierarchy seeder regression coverage; My Documents scoped search regression coverage |

## Employee-name folder hierarchy refinement

This increment updates the storage hierarchy to `company → department → sub-department → employee name → files uploaded by the employee`.

| File | Area | Change and compatibility notes | Review tag |
|---|---|---|---|
| `database/seeders/MasterDataSeeder.php` | Folder hierarchy | Creates employee-name folders under each employee's sub-department folder and grants access to the employee, department manager, and company manager. | employee-name folders under sub-departments |
| `app/Support/UserDataScope.php` | Upload placement | Resolves employee uploads to the uploader's employee-name folder, falling back to sub-department only if the employee folder does not exist. | employee upload resolves to employee-name folder |
| `tests/Feature/MasterDataSeederTest.php` and `tests/Feature/UploadAndIndexingTest.php` | Regression coverage | Verifies employee-name folders exist and employee uploads are saved to the uploader's folder. | A Hamson hierarchy seeder regression coverage; upload and indexing regression coverage |

## Employee My Documents folder entry visibility

This increment fixes the My Documents landing page for employee/officer users whose assigned folder is nested below company, department, and sub-department folders. The page now shows the first folder the user can access instead of only root-level folders, so employees can enter their own employee-name folder without broadening their access to other folders.

| File | Area | Change and compatibility notes | Review tag |
|---|---|---|---|
| `app/Http/Controllers/DocumentController.php` | My Documents folder listing | Uses visible folder entry points for the landing page: Admin/Manager users still see the top hierarchy folder, while Employee users see their assigned employee-name folder directly. | employee-accessible folder entry points |
| `resources/views/documents/index.blade.php` | My Documents empty state | Makes the empty-state guidance role-aware so employee users are not told to create folders. | role-aware empty folder guidance |
| `tests/Feature/DocumentsPageSearchTest.php` | Regression coverage | Verifies the Marketing Officer sees their assigned folder on My Documents and does not see folder-creation actions. | My Documents scoped search regression coverage |

## Upload and Documents search simplification

This increment removes standalone search pages/routes from the active product flow, makes My Documents the only user-facing search surface, and replaces the upload modal with a single-file prepare/OCR-review/save workflow. The final document record is not created until the user clicks Save File.

| File | Area | Change and compatibility notes | Review tag |
|---|---|---|---|
| `routes/web.php` and `routes/api.php` | Search/upload routes | Removes standalone search routes and active batch/folder upload API routes; adds single-file prepare, commit, and cancel endpoints. | single-file prepare, OCR review, and final save endpoints |
| `app/Http/Controllers/Api/FileController.php` | Upload API | Adds temporary upload storage, OCR extraction before final save, editable OCR commit, and temporary cleanup while preserving hierarchy upload validation. | prepare OCR before final save; prepared upload helpers |
| `app/Services/DocumentTextExtractionService.php` | OCR/indexing | Adds temporary file extraction for PDF, DOCX, TXT/CSV, images, and clear unsupported/skipped statuses. | temporary upload OCR extraction |
| `app/Http/Controllers/DocumentController.php` | Documents search | Replaces generic `q` search with scoped metadata/OCR filters for title, keywords, document number, description, access level, status, remarks, OCR text, and dates. | My Documents metadata and OCR scoped search |
| `resources/views/documents/index.blade.php` | Documents UI | Adds basic three-field search and inline advanced search panel. | inline basic and advanced metadata search |
| `resources/views/upload/modal.blade.php` | Upload UI | Replaces multi-mode upload UI with compact single-file upload and OCR review/save modals. | compact single-file prepare upload modal; compact OCR review and final save modal |
| `resources/js/dms.js` | Upload/search behavior | Routes Browse to the file picker, hides the browse box after selection, prepares temporary upload, opens Save File OCR review, commits final save, and disables standalone search JS. | single-file prepare upload and OCR review workflow; standalone search autocomplete removed |
| `resources/css/dms.css` | Upload/search styling | Adds compact modal grid, sticky modal footer, and OCR summary card styling to keep the upload button visible. | compact single-file upload and OCR review modals |
| `resources/views/help/index.blade.php` and `resources/views/dashboard/index.blade.php` | Navigation cleanup | Removes active links to old standalone search pages and points users to My Documents instead. | dashboard search/upload entry points moved to My Documents |
| `resources/views/search/*.blade.php` | Removed search pages | Deletes obsolete standalone basic, advanced, and saved search views. | standalone search route removal regression coverage |
| `tests/Feature/UploadAndIndexingTest.php`, `tests/Feature/DocumentsPageSearchTest.php`, `tests/Feature/SearchRouteRemovalTest.php`, `tests/Feature/OcrAndExtractionTest.php`, `tests/Feature/MetadataManagementTest.php` | Regression coverage | Covers prepare/commit upload, removed batch/folder/ZIP active API paths, route removal, scoped metadata/OCR search, and existing OCR/indexing behavior. | standalone search route removal regression coverage; My Documents scoped search regression coverage |

## OCR tool installation and discovery

This increment installs/configures the server OCR utilities needed for scanned PDF fallback extraction.

| File | Area | Change and compatibility notes | Review tag |
|---|---|---|---|
| `tools/poppler/` | Local OCR utility | Adds Poppler for Windows so `pdftoppm` can rasterize scanned PDFs before OCR. | local OCR tool discovery for XAMPP |
| `C:\Program Files\Tesseract-OCR\` | Server OCR utility | Installs Tesseract OCR 5.4 with English OCR support. This is outside the repo but used by the app runtime. | local OCR tool discovery for XAMPP |
| `app/Services/DocumentTextExtractionService.php` | OCR service | Checks project-local Poppler and common Windows Tesseract install paths before falling back to system PATH, making XAMPP OCR more reliable. | local OCR tool discovery for XAMPP |
