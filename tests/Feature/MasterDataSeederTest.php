<?php

namespace Tests\Feature;

use App\Models\{Company, Department, Employee, Office, Organization, Permission, Role, SubDepartment};
use Database\Seeders\MasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class MasterDataSeederTest extends TestCase
{
    use RefreshDatabase;

    // UI-REDESIGN START: master data seeder regression coverage
    public function test_master_data_seeder_creates_demo_enterprise_hierarchy_and_role_users(): void
    {
        $this->seed();

        $this->assertDatabaseHas('organizations', ['org_code' => 'DMS-DEMO', 'name' => 'DMS Pro Demo Group']);
        $this->assertDatabaseHas('companies', ['company_code' => 'NWD-001', 'name' => 'Northwind Documents Ltd']);
        $this->assertDatabaseHas('companies', ['company_code' => 'CON-001', 'name' => 'Contoso Records Pvt Ltd']);
        $this->assertGreaterThanOrEqual(4, Office::whereIn('name', ['Head Office', 'Regional Office'])->count());
        $this->assertGreaterThanOrEqual(24, Department::count());
        $this->assertGreaterThanOrEqual(48, SubDepartment::count());

        $expected = [
            'demo.admin@dms.local' => ['role' => 'Admin', 'scope' => 'all_org', 'permissions' => ['manage_roles', 'manage_organizations', 'approve_files']],
            'demo.manager@dms.local' => ['role' => 'Manager', 'scope' => 'own_dept', 'permissions' => ['manage_employees', 'approve_files', 'manage_permissions']],
            'demo.employer@dms.local' => ['role' => 'Employer', 'scope' => 'own_dept', 'permissions' => ['view_files', 'download_files', 'upload_files']],
            'demo.employee@dms.local' => ['role' => 'Employee', 'scope' => 'own_dept', 'permissions' => ['view_files', 'upload_files', 'manage_folders']],
            'demo.viewer@dms.local' => ['role' => 'Viewer', 'scope' => 'own_dept', 'permissions' => ['view_files', 'download_files']],
        ];

        foreach ($expected as $email => $profile) {
            $employee = Employee::where('email', $email)->firstOrFail();
            $this->assertTrue(Hash::check('Password123!', $employee->password));
            $this->assertTrue($employee->is_active);
            $this->assertSame('active', $employee->employment_status);
            $this->assertNotNull($employee->password_changed_at);
            $this->assertNull($employee->account_locked_at);
            $this->assertNull($employee->password_expires_at);
            $this->assertTrue($employee->roles()->where('role_name', $profile['role'])->exists());

            foreach ($profile['permissions'] as $permissionName) {
                $this->assertTrue(
                    $employee->permissions()
                        ->where('permission_name', $permissionName)
                        ->wherePivot('data_scope', $profile['scope'])
                        ->exists(),
                    "{$email} should have {$permissionName} with {$profile['scope']} scope."
                );
            }
        }

        $admin = Employee::where('email', 'admin@dms.local')->firstOrFail();
        $this->assertTrue(Hash::check('Admin@12345', $admin->password));
        $this->assertTrue($admin->permissions()->wherePivot('data_scope', 'all_org')->exists());
    }

    public function test_master_data_seeder_is_idempotent(): void
    {
        $this->seed();

        $counts = [
            'organizations' => Organization::count(),
            'companies' => Company::count(),
            'offices' => Office::count(),
            'departments' => Department::count(),
            'sub_departments' => SubDepartment::count(),
            'employees' => Employee::count(),
            'roles' => Role::count(),
            'permissions' => Permission::count(),
        ];

        $this->seed(MasterDataSeeder::class);
        $this->seed(MasterDataSeeder::class);

        $this->assertSame($counts['organizations'], Organization::count());
        $this->assertSame($counts['companies'], Company::count());
        $this->assertSame($counts['offices'], Office::count());
        $this->assertSame($counts['departments'], Department::count());
        $this->assertSame($counts['sub_departments'], SubDepartment::count());
        $this->assertSame($counts['employees'], Employee::count());
        $this->assertSame($counts['roles'], Role::count());
        $this->assertSame($counts['permissions'], Permission::count());
    }
    // UI-REDESIGN END
}
