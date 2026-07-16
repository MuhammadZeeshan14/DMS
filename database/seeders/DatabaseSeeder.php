<?php

namespace Database\Seeders;

use App\Models\{Company, Department, Employee, Office, Organization, Permission, Role, SubDepartment};
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([RolesPermissionsSeeder::class, DefaultSetupSeeder::class]);
    }
}

class RolesPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        $permissions = [
            ['permission_name'=>'view_files',           'description'=>'View file listings and metadata'],
            ['permission_name'=>'download_files',       'description'=>'Download files via signed URL'],
            ['permission_name'=>'upload_files',         'description'=>'Upload new documents'],
            ['permission_name'=>'edit_files',           'description'=>'Update file metadata'],
            ['permission_name'=>'delete_files',         'description'=>'Soft-delete files'],
            ['permission_name'=>'manage_permissions',   'description'=>'Assign document access to employees'],
            ['permission_name'=>'manage_folders',       'description'=>'Create, rename, and move folders'],
            ['permission_name'=>'manage_employees',     'description'=>'Create, update, and deactivate employees'],
            ['permission_name'=>'manage_roles',         'description'=>'Assign roles and permissions to employees'],
            ['permission_name'=>'manage_organizations', 'description'=>'Manage org hierarchy'],
        ];
        foreach ($permissions as $p) Permission::firstOrCreate(['permission_name'=>$p['permission_name']], $p);

        $roles = [
            ['role_name'=>'Admin',    'description'=>'Full system access — sees all documents'],
            ['role_name'=>'Manager',  'description'=>'Manage team documents and employees — department scope'],
            ['role_name'=>'Employer', 'description'=>'Upload and manage own documents — own documents only'],
            ['role_name'=>'Viewer',   'description'=>'Read-only document access — no upload — own department only'],
            ['role_name'=>'Employee', 'description'=>'Basic upload and view — own documents only'],
        ];
        foreach ($roles as $r) Role::firstOrCreate(['role_name'=>$r['role_name']], $r);

        $this->command->info('✓ Seeded '.count($permissions).' permissions and '.count($roles).' roles.');
    }
}

class DefaultSetupSeeder extends Seeder
{
    public function run(): void
    {
        $org = Organization::firstOrCreate(['org_code'=>'ORG-001'],['name'=>'Default Organization','is_active'=>true,'is_deleted'=>false]);
        $company = Company::firstOrCreate(['company_code'=>'COMP-001'],['organization_id'=>$org->id,'name'=>'Head Company','is_active'=>true,'is_deleted'=>false]);
        $office = Office::firstOrCreate(['company_id'=>$company->id,'name'=>'Main Office'],['location'=>'Karachi','is_active'=>true,'is_deleted'=>false]);
        $dept = Department::firstOrCreate(['office_id'=>$office->id,'name'=>'Administration'],['is_active'=>true,'is_deleted'=>false]);
        $sub = SubDepartment::firstOrCreate(['department_id'=>$dept->id,'name'=>'IT'],['is_active'=>true,'is_deleted'=>false]);

        if (!Employee::where('email','admin@dms.local')->exists()) {
            $password = env('SEED_ADMIN_PASSWORD');
            if (empty($password)) {
                if (app()->environment('local')) {
                    $password = 'Admin@12345';
                    $this->command->warn('  ⚠ Using local dev default password — set SEED_ADMIN_PASSWORD in .env for production seeding.');
                } else {
                    $this->command->error('SEED_ADMIN_PASSWORD is required when seeding outside local environment.');
                    return;
                }
            }

            $admin = Employee::create([
                'sub_department_id' => $sub->id,
                'employee_code'     => 'EMP-0001',
                'name'              => 'System Administrator',
                'email'             => 'admin@dms.local',
                'password'          => Hash::make($password),
                'designation'       => 'System Administrator',
                'employment_status' => 'active',
                'is_active'         => true,
                'is_deleted'        => false,
            ]);
            $adminRole = Role::where('role_name','Admin')->first();
            if ($adminRole) $admin->roles()->sync([$adminRole->id]);
            $allPerms = Permission::all();
            $rows = [];
            foreach ($allPerms as $p) $rows[$p->id] = ['data_scope'=>'all_org'];
            $admin->permissions()->sync($rows);
            $this->command->info('✓ Admin created: admin@dms.local');
            $this->command->warn('  ⚠ Change this password immediately after first login.');
        }
        $this->command->info('✓ Default org hierarchy created.');
    }
}