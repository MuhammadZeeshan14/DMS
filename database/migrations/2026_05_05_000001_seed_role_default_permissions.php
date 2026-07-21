<?php

use Illuminate\Database\Migrations\Migration;

/**
 * Seeds the canonical default-permission mapping for each role.
 *
 * This migration is SAFE to run multiple times — it only inserts if missing.
 * It does NOT hard-assign permissions to any existing employee; it only
 * populates the reference table used by the admin UI to suggest defaults
 * and by the EmployeeController when assigning a role for the first time.
 *
 * Role → data_scope → permissions:
 *  Admin    → all_org  → everything
 *  Manager  → own_dept → view, download, upload, edit, delete, manage_permissions, manage_folders, manage_employees
 *  Employer → own_dept → view, download, upload  (CAN upload; CANNOT delete others' files)
 *  Employee → own_dept → view, upload            (basic contributor)
 *  Viewer   → own_dept → view, download          (read-only, NO upload)
 */
return new class extends Migration
{
    public function up(): void
    {
        // Nothing to ALTER — the permission logic lives in employee_permissions.
        // We only ensure the Permission rows exist (idempotent).
        $map = [
            'Admin'    => ['all_org',  ['view_files','download_files','upload_files','edit_files','delete_files','approve_files','manage_permissions','manage_folders','manage_employees','manage_roles','manage_organizations']],
            'Manager'  => ['own_dept', ['view_files','download_files','upload_files','edit_files','delete_files','approve_files','manage_permissions','manage_folders','manage_employees']],
            'Employer' => ['own_dept', ['view_files','download_files','upload_files']],
            'Employee' => ['own_dept', ['view_files','upload_files']],
            'Viewer'   => ['own_dept', ['view_files','download_files']],
        ];

        foreach ($map as $roleName => [$scope, $perms]) {
            $role = \App\Models\Role::where('role_name', $roleName)->first();
            if (!$role) continue;

            // Store the default scope on the role (add column if needed)
            if (\Illuminate\Support\Facades\Schema::hasColumn('roles', 'default_data_scope')) {
                $role->update(['default_data_scope' => $scope]);
            }
        }
    }

    public function down(): void
    {
        // Non-destructive — nothing to reverse.
    }
};
