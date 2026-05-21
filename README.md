# DMS Pro — Document Management System (v9 — RBAC Fixed)

## What was fixed in this version

### Security & Data Isolation
| Area | Problem | Fix Applied |
|------|---------|-------------|
| **Dashboard** | Showed global stats to all users | Non-admins now see only their own file/folder counts |
| **Dashboard folders** | Listed ALL root folders | Now scoped: admins see all, users see only folders they created |
| **All Documents page** | Listed all folders regardless of owner | `visibleFoldersQuery()` enforces visibility_scope rules |
| **Recent Files** | Showed every user's uploads | Scoped to uploader (non-admins) |
| **Search results** | Returned files from all users | `applyDataScope()` filters by `uploaded_by` for non-admins |
| **Search folder dropdown** | Listed all folders | Now scoped to user's accessible folders |
| **Sidebar folders** | Showed all folders | Scoped to user-visible folders in every controller |
| **File policy `view()`** | Any user with `view_files` could see any file | Now requires either ownership (`uploaded_by`) or explicit `DocumentPermission` grant |
| **Folder policy `view()`** | Allowed by permission alone | Now checks `visibility_scope` against user's dept/company |
| **API FolderController** | `tree()` and `index()` unscoped | Now use `visibleQuery()` helper |
| **Admin sidebar section** | Visible to everyone | Hidden behind `@if($isAdmin)` using `Employee::isAdmin()` helper |
| **Folder create/edit/delete** | Anyone with manage_folders could touch any folder | Now also requires `created_by === $user->id` for non-admins |

### New Additions
- `Employee::isAdmin()` — convenience method replacing repeated `hasAnyPermission(...)` calls everywhere
- `Employee::createdFolders()` HasMany relationship
- Migration `2026_05_20_000001_add_rbac_indexes.php` — adds DB indexes on `folders.created_by`, `folders.visibility_scope`, `files.uploaded_by` for query performance
- Dashboard blade now shows contextual labels ("My Folders" vs "All Root Folders") based on role
- Sidebar label changes based on role ("My Documents" for users, "All Documents" for admins)
- Admin quick actions (Manage Employees, Organizations, Activity Log) only appear on dashboard for admins

---

## Setup

```bash
# 1. Install dependencies
composer install
npm install && npm run build

# 2. Environment
cp .env.example .env
php artisan key:generate

# 3. Database
php artisan migrate --seed

# 4. Storage link
php artisan storage:link

# 5. Start
php artisan serve
```

### Default credentials
| Role  | Email             | Password    |
|-------|-------------------|-------------|
| Admin | admin@dms.local   | Admin@12345 |

> **Change the admin password immediately after first login.**

---

## Role / Permission Matrix

| Role     | Data Scope | Can Upload | Can Manage Folders | Admin Panel |
|----------|-----------|------------|-------------------|-------------|
| Admin    | all_org   | ✅         | ✅ (any folder)   | ✅          |
| Manager  | own_dept  | ✅         | ✅ (own folders)  | ❌          |
| Employer | own_dept  | ✅         | ❌                | ❌          |
| Employee | own_dept  | ✅         | ✅ (own folders)  | ❌          |
| Viewer   | own_dept  | ❌         | ❌                | ❌          |

---

## Org Hierarchy

```
Organization
  └── Company
        └── Office (branch/location)
              └── Department
                    └── Sub-Department
                          └── Employee
```

Each `Employee` belongs to exactly one `SubDepartment`. When computing
visibility the system walks up: `SubDepartment → Department → Office → Company`.
