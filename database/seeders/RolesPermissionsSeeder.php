<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

class RolesPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        // ── Permissions ───────────────────────────────────────────────────────
        $permissions = [
            // File permissions
            ['permission_name' => 'view_files',          'description' => 'Can view file listings and metadata'],
            ['permission_name' => 'download_files',      'description' => 'Can download files via signed URL'],
            ['permission_name' => 'upload_files',        'description' => 'Can upload new documents'],
            ['permission_name' => 'edit_files',          'description' => 'Can update file metadata'],
            ['permission_name' => 'delete_files',        'description' => 'Can soft-delete files'],
            ['permission_name' => 'manage_permissions',  'description' => 'Can assign document access to employees'],

            // Folder permissions
            ['permission_name' => 'manage_folders',      'description' => 'Can create, rename, and move folders'],

            // Employee management
            ['permission_name' => 'manage_employees',    'description' => 'Can create and update employees'],
            ['permission_name' => 'manage_roles',        'description' => 'Can assign roles to employees'],

            // Org hierarchy
            ['permission_name' => 'manage_organizations','description' => 'Can manage org hierarchy (companies, offices, depts)'],
        ];

        foreach ($permissions as $perm) {
            Permission::firstOrCreate(['permission_name' => $perm['permission_name']], $perm);
        }

        // ── Roles ─────────────────────────────────────────────────────────────
        $roles = [
            'Admin'    => 'Full system access — sees ALL documents across org',
            'Manager'  => 'Manage team documents — department scope',
            'Employer' => 'Upload and manage own documents — CAN upload',
            'Employee' => 'Basic contributor — CAN upload, sees own docs',
            'Viewer'   => 'Read-only access — CANNOT upload, sees own department docs',
        ];

        foreach ($roles as $name => $desc) {
            Role::firstOrCreate(['role_name' => $name], ['description' => $desc]);
        }

        // ── Default permission sets per role ──────────────────────────────────
        $this->command->info('Seeded ' . count($permissions) . ' permissions and ' . count($roles) . ' roles.');
        $this->command->table(
            ['Role', 'Data Scope', 'Permissions', 'Can Upload?'],
            [
                ['Admin',    'all_org',  'All permissions',                                                                          'YES'],
                ['Manager',  'own_dept', 'view, download, upload, edit, delete, manage_permissions, manage_folders, manage_employees', 'YES'],
                ['Employer', 'own_dept', 'view, download, upload',                                                                   'YES'],
                ['Employee', 'own_dept', 'view, upload',                                                                             'YES'],
                ['Viewer',   'own_dept', 'view, download — NO upload_files permission',                                              'NO'],
            ]
        );
        $this->command->warn('Run: php artisan db:seed --class=RoleDefaultPermissionsSeeder  to apply defaults to existing employees.');
    }
}
