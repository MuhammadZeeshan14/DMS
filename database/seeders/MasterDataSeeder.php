<?php

namespace Database\Seeders;

use App\Models\{Company, Department, Employee, Office, Organization, Permission, Role, SubDepartment};
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class MasterDataSeeder extends Seeder
{
    // UI-REDESIGN START: idempotent demo-enterprise master data seeder
    private const PASSWORD = 'Password123!';

    private array $rolePermissions = [
        'Admin' => ['scope' => 'all_org', 'permissions' => ['view_files','download_files','upload_files','edit_files','delete_files','approve_files','manage_permissions','manage_folders','manage_employees','manage_roles','manage_organizations']],
        'Manager' => ['scope' => 'own_dept', 'permissions' => ['view_files','download_files','upload_files','edit_files','delete_files','approve_files','manage_permissions','manage_folders','manage_employees']],
        'Employer' => ['scope' => 'own_dept', 'permissions' => ['view_files','download_files','upload_files']],
        'Employee' => ['scope' => 'own_dept', 'permissions' => ['view_files','upload_files','manage_folders']],
        'Viewer' => ['scope' => 'own_dept', 'permissions' => ['view_files','download_files']],
    ];

    public function run(): void
    {
        $org = Organization::updateOrCreate(
            ['org_code' => 'DMS-DEMO'],
            [
                'name' => 'DMS Pro Demo Group',
                'description' => 'Demo enterprise group for validating DMS Pro workflows.',
                'country' => 'Pakistan',
                'industry' => 'Document Management',
                'is_active' => true,
                'is_deleted' => false,
            ]
        );

        $subDepartments = $this->seedHierarchy($org);

        $this->syncAdminUser($subDepartments['Northwind Documents Ltd']['Head Office']['Administration']['Records']);
        $this->seedEmployees($subDepartments);

        $this->command->info('Demo enterprise master data seeded.');
    }

    private function seedHierarchy(Organization $org): array
    {
        $companies = [
            'Northwind Documents Ltd' => [
                'code' => 'NWD-001',
                'address' => 'Shahrah-e-Faisal, Karachi',
                'email' => 'records@northwind-demo.local',
                'phone' => '+92-21-111-100-100',
                'offices' => ['Head Office' => 'Karachi', 'Regional Office' => 'Lahore'],
            ],
            'Contoso Records Pvt Ltd' => [
                'code' => 'CON-001',
                'address' => 'Blue Area, Islamabad',
                'email' => 'records@contoso-demo.local',
                'phone' => '+92-51-111-200-200',
                'offices' => ['Head Office' => 'Islamabad', 'Regional Office' => 'Peshawar'],
            ],
        ];

        $departments = [
            'Administration' => ['Records', 'Executive Support'],
            'Finance' => ['Accounts Payable', 'Treasury'],
            'HR' => ['Recruitment', 'Employee Relations'],
            'Legal' => ['Contracts', 'Compliance'],
            'Operations' => ['Logistics', 'Quality Assurance'],
            'IT' => ['Infrastructure', 'Application Support'],
        ];

        $subDepartments = [];
        foreach ($companies as $companyName => $companyData) {
            $company = Company::updateOrCreate(
                ['company_code' => $companyData['code']],
                [
                    'organization_id' => $org->id,
                    'name' => $companyName,
                    'address' => $companyData['address'],
                    'email' => $companyData['email'],
                    'phone' => $companyData['phone'],
                    'is_active' => true,
                    'is_deleted' => false,
                ]
            );

            foreach ($companyData['offices'] as $officeName => $location) {
                $office = Office::firstOrCreate(
                    ['company_id' => $company->id, 'name' => $officeName],
                    ['location' => $location, 'is_active' => true, 'is_deleted' => false]
                );
                $office->update(['location' => $location, 'is_active' => true, 'is_deleted' => false]);

                foreach ($departments as $departmentName => $subDepartmentNames) {
                    $department = Department::firstOrCreate(
                        ['office_id' => $office->id, 'name' => $departmentName],
                        ['is_active' => true, 'is_deleted' => false]
                    );
                    $department->update(['is_active' => true, 'is_deleted' => false]);

                    foreach ($subDepartmentNames as $subDepartmentName) {
                        $subDepartment = SubDepartment::firstOrCreate(
                            ['department_id' => $department->id, 'name' => $subDepartmentName],
                            ['is_active' => true, 'is_deleted' => false]
                        );
                        $subDepartment->update(['is_active' => true, 'is_deleted' => false]);

                        $subDepartments[$companyName][$officeName][$departmentName][$subDepartmentName] = $subDepartment;
                    }
                }
            }
        }

        return $subDepartments;
    }

    private function syncAdminUser(SubDepartment $subDepartment): void
    {
        $admin = Employee::where('email', 'admin@dms.local')->first();
        if (!$admin) {
            return;
        }

        $admin->update([
            'sub_department_id' => $admin->sub_department_id ?: $subDepartment->id,
            'employment_status' => 'active',
            'is_active' => true,
            'is_deleted' => false,
            'failed_login_count' => 0,
            'account_locked_at' => null,
            'password_expires_at' => null,
        ]);

        $this->assignRoleAndPermissions($admin, 'Admin');
    }

    private function seedEmployees(array $subDepartments): void
    {
        $employees = [
            [
                'employee_code' => 'EMP-DEMO-ADM',
                'name' => 'Ayesha Khan',
                'email' => 'demo.admin@dms.local',
                'designation' => 'Enterprise Administrator',
                'role' => 'Admin',
                'sub_department' => $subDepartments['Northwind Documents Ltd']['Head Office']['Administration']['Records'],
            ],
            [
                'employee_code' => 'EMP-DEMO-MGR',
                'name' => 'Bilal Ahmed',
                'email' => 'demo.manager@dms.local',
                'designation' => 'Records Manager',
                'role' => 'Manager',
                'sub_department' => $subDepartments['Northwind Documents Ltd']['Head Office']['Legal']['Compliance'],
            ],
            [
                'employee_code' => 'EMP-DEMO-EMPLOYER',
                'name' => 'Sara Malik',
                'email' => 'demo.employer@dms.local',
                'designation' => 'Department Coordinator',
                'role' => 'Employer',
                'sub_department' => $subDepartments['Contoso Records Pvt Ltd']['Head Office']['Operations']['Logistics'],
            ],
            [
                'employee_code' => 'EMP-DEMO-EMP',
                'name' => 'Hamza Rafiq',
                'email' => 'demo.employee@dms.local',
                'designation' => 'Document Associate',
                'role' => 'Employee',
                'sub_department' => $subDepartments['Contoso Records Pvt Ltd']['Regional Office']['Finance']['Accounts Payable'],
            ],
            [
                'employee_code' => 'EMP-DEMO-VIEW',
                'name' => 'Noor Fatima',
                'email' => 'demo.viewer@dms.local',
                'designation' => 'Read Only Auditor',
                'role' => 'Viewer',
                'sub_department' => $subDepartments['Northwind Documents Ltd']['Regional Office']['HR']['Recruitment'],
            ],
        ];

        foreach ($employees as $seed) {
            $employee = Employee::updateOrCreate(
                ['email' => $seed['email']],
                [
                    'sub_department_id' => $seed['sub_department']->id,
                    'employee_code' => $seed['employee_code'],
                    'name' => $seed['name'],
                    'password' => Hash::make(self::PASSWORD),
                    'designation' => $seed['designation'],
                    'employment_status' => 'active',
                    'is_active' => true,
                    'is_deleted' => false,
                    'password_changed_at' => now(),
                    'password_expires_at' => null,
                    'failed_login_count' => 0,
                    'account_locked_at' => null,
                ]
            );

            $this->assignRoleAndPermissions($employee, $seed['role']);
        }
    }

    private function assignRoleAndPermissions(Employee $employee, string $roleName): void
    {
        $role = Role::where('role_name', $roleName)->firstOrFail();
        $defaults = $this->rolePermissions[$roleName];
        $employee->roles()->sync([$role->id]);

        $permissionRows = [];
        Permission::whereIn('permission_name', $defaults['permissions'])->get()
            ->each(function (Permission $permission) use (&$permissionRows, $defaults) {
                $permissionRows[$permission->id] = ['data_scope' => $defaults['scope']];
            });

        $employee->permissions()->sync($permissionRows);
    }
    // UI-REDESIGN END
}
