<?php

namespace Database\Seeders;

use App\Models\{Company, Department, Employee, Folder, FolderPermission, Office, Organization, Permission, Role, SubDepartment};
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class MasterDataSeeder extends Seeder
{
    // UI-REDESIGN START: A Hamson hierarchy master data seeder
    private const PASSWORD = 'Password123!';

    private array $rolePermissions = [
        'Admin' => ['role' => 'Admin', 'scope' => 'all_org', 'permissions' => ['view_files','download_files','upload_files','edit_files','delete_files','approve_files','manage_permissions','manage_folders','manage_employees','manage_roles','manage_organizations']],
        'Company Manager' => ['role' => 'Manager', 'scope' => 'company', 'permissions' => ['view_files','download_files','upload_files','edit_files','delete_files','approve_files','manage_permissions','manage_folders','manage_employees']],
        'Department Manager' => ['role' => 'Manager', 'scope' => 'own_dept', 'permissions' => ['view_files','download_files','upload_files','edit_files','delete_files','approve_files','manage_permissions','manage_folders','manage_employees']],
        'Employee' => ['role' => 'Employee', 'scope' => 'own_dept', 'permissions' => ['view_files','download_files','upload_files']],
    ];

    public function run(): void
    {
        $hamson = $this->seedHamsonHierarchy();
        $users = $this->seedHamsonUsers($hamson['sub_departments']);
        $this->seedHamsonFolders($hamson['departments'], $hamson['sub_departments'], $users);
        $this->syncDefaultAdmin($hamson['sub_departments']['Finance']['Accounts']);

        $this->command->info('A Hamson hierarchy, folders, and scoped users seeded.');
    }

    private function seedHamsonHierarchy(): array
    {
        $organization = $this->activeRecord(Organization::class, ['org_code' => 'HAMSON'], [
            'name' => 'A Hamson',
            'description' => 'Single-organization document hierarchy for DMS Pro.',
            'country' => 'Pakistan',
            'industry' => 'Document Management',
            'is_active' => true,
            'is_deleted' => false,
        ]);

        $company = $this->activeRecord(Company::class, ['company_code' => 'HAMSON-CO'], [
            'organization_id' => $organization->id,
            'name' => 'A Hamson',
            'address' => 'Main Office',
            'email' => 'records@ahamson-demo.local',
            'phone' => '+92-21-111-426-766',
            'is_active' => true,
            'is_deleted' => false,
        ]);

        $office = $this->activeRecord(Office::class, ['company_id' => $company->id, 'name' => 'Main Office'], [
            'location' => 'Main Office',
            'is_active' => true,
            'is_deleted' => false,
        ]);

        $departmentMap = [
            'Finance' => ['Accounts', 'Taxation', 'Receivables', 'Treasury', 'Payables'],
            'Human Resources' => ['Recruitment', 'HR Operations'],
            'Marketing' => ['Marketing'],
        ];

        $departments = [];
        $subDepartments = [];
        foreach ($departmentMap as $departmentName => $subDepartmentNames) {
            $department = $this->activeRecord(Department::class, ['office_id' => $office->id, 'name' => $departmentName], [
                'is_active' => true,
                'is_deleted' => false,
            ]);
            $departments[$departmentName] = $department;

            foreach ($subDepartmentNames as $subDepartmentName) {
                $subDepartments[$departmentName][$subDepartmentName] = $this->activeRecord(
                    SubDepartment::class,
                    ['department_id' => $department->id, 'name' => $subDepartmentName],
                    ['is_active' => true, 'is_deleted' => false]
                );
            }
        }

        return compact('organization', 'company', 'office', 'departments', 'subDepartments') + ['sub_departments' => $subDepartments];
    }

    private function seedHamsonUsers(array $subDepartments): array
    {
        $seeds = [
            ['email' => 'hamson.admin@dms.local', 'code' => 'HAM-ADM-001', 'name' => 'A Hamson Company Manager', 'designation' => 'Company Records Manager', 'profile' => 'Company Manager', 'sub_department' => $subDepartments['Finance']['Accounts']],
            ['email' => 'hamson.finance.manager@dms.local', 'code' => 'HAM-MGR-FIN', 'name' => 'Finance Department Manager', 'designation' => 'Finance Department Manager', 'profile' => 'Department Manager', 'sub_department' => $subDepartments['Finance']['Accounts']],
            ['email' => 'hamson.hr.manager@dms.local', 'code' => 'HAM-MGR-HR', 'name' => 'Human Resources Department Manager', 'designation' => 'Human Resources Department Manager', 'profile' => 'Department Manager', 'sub_department' => $subDepartments['Human Resources']['Recruitment']],
            ['email' => 'hamson.marketing.manager@dms.local', 'code' => 'HAM-MGR-MKT', 'name' => 'Marketing Department Manager', 'designation' => 'Marketing Department Manager', 'profile' => 'Department Manager', 'sub_department' => $subDepartments['Marketing']['Marketing']],
            ['email' => 'hamson.accounts.officer@dms.local', 'code' => 'HAM-OFF-ACC', 'name' => 'Accounts Officer', 'designation' => 'Accounts Officer', 'profile' => 'Employee', 'sub_department' => $subDepartments['Finance']['Accounts']],
            ['email' => 'hamson.taxation.officer@dms.local', 'code' => 'HAM-OFF-TAX', 'name' => 'Taxation Officer', 'designation' => 'Taxation Officer', 'profile' => 'Employee', 'sub_department' => $subDepartments['Finance']['Taxation']],
            ['email' => 'hamson.receivables.officer@dms.local', 'code' => 'HAM-OFF-REC', 'name' => 'Receivables Officer', 'designation' => 'Receivables Officer', 'profile' => 'Employee', 'sub_department' => $subDepartments['Finance']['Receivables']],
            ['email' => 'hamson.treasury.officer@dms.local', 'code' => 'HAM-OFF-TRS', 'name' => 'Treasury Officer', 'designation' => 'Treasury Officer', 'profile' => 'Employee', 'sub_department' => $subDepartments['Finance']['Treasury']],
            ['email' => 'hamson.payables.officer@dms.local', 'code' => 'HAM-OFF-PAY', 'name' => 'Payables Officer', 'designation' => 'Payables Officer', 'profile' => 'Employee', 'sub_department' => $subDepartments['Finance']['Payables']],
            ['email' => 'hamson.recruitment.officer@dms.local', 'code' => 'HAM-OFF-RCT', 'name' => 'Recruitment Officer', 'designation' => 'Recruitment Officer', 'profile' => 'Employee', 'sub_department' => $subDepartments['Human Resources']['Recruitment']],
            ['email' => 'hamson.hr-operations.officer@dms.local', 'code' => 'HAM-OFF-HRO', 'name' => 'HR Operations Officer', 'designation' => 'HR Operations Officer', 'profile' => 'Employee', 'sub_department' => $subDepartments['Human Resources']['HR Operations']],
            ['email' => 'hamson.marketing.officer@dms.local', 'code' => 'HAM-OFF-MKT', 'name' => 'Marketing Officer', 'designation' => 'Marketing Officer', 'profile' => 'Employee', 'sub_department' => $subDepartments['Marketing']['Marketing']],
        ];

        $users = [];
        foreach ($seeds as $seed) {
            $employee = Employee::withTrashed()->updateOrCreate(
                ['email' => $seed['email']],
                [
                    'sub_department_id' => $seed['sub_department']->id,
                    'employee_code' => $seed['code'],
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
            $employee->restore();
            $this->assignPermissionProfile($employee, $seed['profile']);
            $users[$seed['email']] = $employee;
        }

        return $users;
    }

    private function seedHamsonFolders(array $departments, array $subDepartments, array $users): void
    {
        $companyManager = $users['hamson.admin@dms.local'];
        $root = $this->activeRecord(Folder::class, ['parent_id' => null, 'name' => 'A Hamson'], [
            'visibility_scope' => 'company',
            'created_by' => $companyManager->id,
            'is_deleted' => false,
        ]);
        $this->grantFolderAccess($root, $companyManager, 'admin', $companyManager);

        $managers = [
            'Finance' => $users['hamson.finance.manager@dms.local'],
            'Human Resources' => $users['hamson.hr.manager@dms.local'],
            'Marketing' => $users['hamson.marketing.manager@dms.local'],
        ];

        foreach (array_keys($departments) as $departmentName) {
            $departmentFolder = $this->activeRecord(Folder::class, ['parent_id' => $root->id, 'name' => $departmentName], [
                'visibility_scope' => 'dept',
                'created_by' => $managers[$departmentName]->id,
                'is_deleted' => false,
            ]);

            $this->grantFolderAccess($departmentFolder, $companyManager, 'admin', $companyManager);
            $this->grantFolderAccess($departmentFolder, $managers[$departmentName], 'admin', $companyManager);

            foreach (array_keys($subDepartments[$departmentName]) as $subDepartmentName) {
                $subDepartmentFolder = $this->activeRecord(Folder::class, ['parent_id' => $departmentFolder->id, 'name' => $subDepartmentName], [
                    'visibility_scope' => 'dept',
                    'created_by' => $managers[$departmentName]->id,
                    'is_deleted' => false,
                ]);

                $this->grantFolderAccess($subDepartmentFolder, $companyManager, 'admin', $companyManager);
                $this->grantFolderAccess($subDepartmentFolder, $managers[$departmentName], 'admin', $companyManager);

                // UI-REDESIGN START: employee-name folders under sub-departments
                collect($users)
                    ->filter(fn (Employee $employee) => (int) $employee->sub_department_id === (int) $subDepartments[$departmentName][$subDepartmentName]->id)
                    ->each(function (Employee $employee) use ($subDepartmentFolder, $companyManager, $managers, $departmentName) {
                        $employeeFolder = $this->activeRecord(Folder::class, ['parent_id' => $subDepartmentFolder->id, 'name' => $employee->name], [
                            'visibility_scope' => 'private',
                            'created_by' => $employee->id,
                            'is_deleted' => false,
                        ]);

                        $this->grantFolderAccess($employeeFolder, $companyManager, 'admin', $companyManager);
                        $this->grantFolderAccess($employeeFolder, $managers[$departmentName], 'admin', $companyManager);
                        $this->grantFolderAccess($employeeFolder, $employee, 'admin', $companyManager);
                    });
                // UI-REDESIGN END
            }
        }
    }

    private function syncDefaultAdmin(SubDepartment $subDepartment): void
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

        $this->assignPermissionProfile($admin, 'Admin');
    }

    private function assignPermissionProfile(Employee $employee, string $profile): void
    {
        $defaults = $this->rolePermissions[$profile];
        $role = Role::where('role_name', $defaults['role'])->firstOrFail();
        $employee->roles()->sync([$role->id]);

        $permissionRows = [];
        Permission::whereIn('permission_name', $defaults['permissions'])->get()
            ->each(function (Permission $permission) use (&$permissionRows, $defaults) {
                $permissionRows[$permission->id] = ['data_scope' => $defaults['scope']];
            });

        $employee->permissions()->sync($permissionRows);
    }

    private function grantFolderAccess(Folder $folder, Employee $employee, string $permission, Employee $grantedBy): void
    {
        FolderPermission::updateOrCreate(
            ['folder_id' => $folder->id, 'employee_id' => $employee->id],
            ['permission' => $permission, 'granted_by' => $grantedBy->id]
        );
    }

    private function activeRecord(string $modelClass, array $keys, array $values): Model
    {
        /** @var Model $record */
        $record = $modelClass::withTrashed()->updateOrCreate($keys, $values);
        if (method_exists($record, 'restore')) {
            $record->restore();
        }

        return $record;
    }
    // UI-REDESIGN END
}
