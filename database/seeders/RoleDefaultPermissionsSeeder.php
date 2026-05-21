<?php

namespace Database\Seeders;

use App\Models\{Employee, Permission, Role};
use Illuminate\Database\Seeder;

/**
 * RoleDefaultPermissionsSeeder
 *
 * Run this once to repair any existing employee accounts that have
 * incorrect permissions (e.g. Viewers who somehow got upload_files,
 * or Employers who lost upload_files).
 *
 * Usage: php artisan db:seed --class=RoleDefaultPermissionsSeeder
 *
 * Role permission matrix (canonical):
 * ┌──────────┬───────────┬─────────────────────────────────────────────────────────────────┐
 * │ Role     │ Scope     │ Permissions                                                       │
 * ├──────────┼───────────┼─────────────────────────────────────────────────────────────────┤
 * │ Admin    │ all_org   │ ALL                                                               │
 * │ Manager  │ own_dept  │ view, download, upload, edit, delete, manage_permissions,         │
 * │          │           │ manage_folders, manage_employees                                  │
 * │ Employer │ own_dept  │ view, download, UPLOAD  ← has upload                             │
 * │ Employee │ own_dept  │ view, UPLOAD            ← has upload                             │
 * │ Viewer   │ own_dept  │ view, download          ← NO upload                              │
 * └──────────┴───────────┴─────────────────────────────────────────────────────────────────┘
 *
 * When an employee has multiple roles, the highest-priority role wins.
 */
class RoleDefaultPermissionsSeeder extends Seeder
{
    /** Priority: higher number = higher privilege */
    private const PRIORITY = [
        'Admin'    => 5,
        'Manager'  => 4,
        'Employer' => 3,
        'Employee' => 2,
        'Viewer'   => 1,
    ];

    private const ROLE_PERMS = [
        'Admin'    => ['scope'=>'all_org',  'perms'=>['view_files','download_files','upload_files','edit_files','delete_files','manage_permissions','manage_folders','manage_employees','manage_roles','manage_organizations']],
        'Manager'  => ['scope'=>'own_dept', 'perms'=>['view_files','download_files','upload_files','edit_files','delete_files','manage_permissions','manage_folders','manage_employees']],
        'Employer' => ['scope'=>'own_dept', 'perms'=>['view_files','download_files','upload_files']],
        'Employee' => ['scope'=>'own_dept', 'perms'=>['view_files','upload_files']],
        'Viewer'   => ['scope'=>'own_dept', 'perms'=>['view_files','download_files']],
    ];

    public function run(): void
    {
        // Pre-load all permission ids
        $allPerms = Permission::all()->keyBy('permission_name');

        $employees = Employee::with('roles')->get();
        $fixed = 0;

        foreach ($employees as $employee) {
            $roleNames = $employee->roles->pluck('role_name')->toArray();
            if (empty($roleNames)) {
                $this->command->line("  ⚠ {$employee->name} has no roles — skipping.");
                continue;
            }

            // Pick the highest-priority role
            usort($roleNames, fn($a, $b) => (self::PRIORITY[$b] ?? 0) <=> (self::PRIORITY[$a] ?? 0));
            $topRole = $roleNames[0];

            if (!isset(self::ROLE_PERMS[$topRole])) {
                $this->command->line("  ⚠ Unknown role '{$topRole}' for {$employee->name} — skipping.");
                continue;
            }

            $def   = self::ROLE_PERMS[$topRole];
            $scope = $def['scope'];
            $rows  = [];

            foreach ($def['perms'] as $permName) {
                if (isset($allPerms[$permName])) {
                    $rows[$allPerms[$permName]->id] = ['data_scope' => $scope];
                }
            }

            $employee->permissions()->sync($rows);
            $fixed++;
            $this->command->line("  ✓ {$employee->name} → {$topRole} ({$scope}) [" . implode(', ', $def['perms']) . "]");
        }

        $this->command->info("Done. Fixed permissions for {$fixed} / {$employees->count()} employees.");
    }
}
