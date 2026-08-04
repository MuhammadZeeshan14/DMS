<?php

namespace Tests\Feature;

use App\Models\{Company, Department, Employee, File, Folder, Organization, SubDepartment};
use App\Support\UserDataScope;
use Database\Seeders\MasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class MasterDataSeederTest extends TestCase
{
    use RefreshDatabase;

    // UI-REDESIGN START: A Hamson hierarchy seeder regression coverage
    public function test_master_data_seeder_creates_ahamson_hierarchy_users_and_folders(): void
    {
        $this->seed();

        $organization = Organization::where('org_code', 'HAMSON')->firstOrFail();
        $company = Company::where('company_code', 'HAMSON-CO')->firstOrFail();
        $this->assertSame('A Hamson', $organization->name);
        $this->assertSame('A Hamson', $company->name);

        $expected = [
            'Finance' => ['Accounts', 'Taxation', 'Receivables', 'Treasury', 'Payables'],
            'Human Resources' => ['Recruitment', 'HR Operations'],
            'Marketing' => ['Marketing'],
        ];

        foreach ($expected as $departmentName => $subDepartmentNames) {
            $department = Department::where('name', $departmentName)->firstOrFail();
            $this->assertSame($subDepartmentNames, SubDepartment::where('department_id', $department->id)->orderBy('id')->pluck('name')->all());
        }

        $root = Folder::whereNull('parent_id')->where('name', 'A Hamson')->firstOrFail();
        foreach ($expected as $departmentName => $subDepartmentNames) {
            $departmentFolder = Folder::where('parent_id', $root->id)->where('name', $departmentName)->firstOrFail();
            foreach ($subDepartmentNames as $subDepartmentName) {
                Folder::where('parent_id', $departmentFolder->id)->where('name', $subDepartmentName)->firstOrFail();
            }
        }

        $employee = Employee::where('email', 'hamson.accounts.officer@dms.local')->firstOrFail();
        $accountsFolder = Folder::where('name', 'Accounts')->whereHas('parent', fn ($parent) => $parent->where('name', 'Finance'))->firstOrFail();
        Folder::where('parent_id', $accountsFolder->id)->where('name', $employee->name)->firstOrFail();
        $this->assertTrue(Hash::check('Password123!', $employee->password));
        $this->assertTrue($employee->roles()->where('role_name', 'Employee')->exists());
        $this->assertFalse($employee->hasPermission('manage_folders'));
        $this->assertTrue($employee->hasPermission('upload_files'));
    }

    public function test_master_data_seeder_is_idempotent(): void
    {
        $this->seed();

        $counts = [
            'organizations' => Organization::count(),
            'companies' => Company::count(),
            'departments' => Department::count(),
            'sub_departments' => SubDepartment::count(),
            'folders' => Folder::count(),
            'employees' => Employee::count(),
        ];

        $this->seed(MasterDataSeeder::class);
        $this->seed(MasterDataSeeder::class);

        foreach ($counts as $table => $count) {
            $this->assertSame($count, match ($table) {
                'organizations' => Organization::count(),
                'companies' => Company::count(),
                'departments' => Department::count(),
                'sub_departments' => SubDepartment::count(),
                'folders' => Folder::count(),
                'employees' => Employee::count(),
            });
        }
    }

    public function test_hierarchy_visibility_matches_access_diagram(): void
    {
        $this->seed();

        $root = Folder::whereNull('parent_id')->where('name', 'A Hamson')->firstOrFail();
        $financeFolder = Folder::where('parent_id', $root->id)->where('name', 'Finance')->firstOrFail();
        $marketingFolder = Folder::where('parent_id', $root->id)->where('name', 'Marketing')->firstOrFail();

        $admin = Employee::where('email', 'admin@dms.local')->firstOrFail();
        $companyManager = Employee::where('email', 'hamson.admin@dms.local')->firstOrFail();
        $financeManager = Employee::where('email', 'hamson.finance.manager@dms.local')->firstOrFail();
        $accountsOfficer = Employee::where('email', 'hamson.accounts.officer@dms.local')->firstOrFail();
        $marketingOfficer = Employee::where('email', 'hamson.marketing.officer@dms.local')->firstOrFail();

        $financeFile = $this->makeFile($financeFolder, $accountsOfficer, 'Finance Upload.pdf');
        $marketingFile = $this->makeFile($marketingFolder, $marketingOfficer, 'Marketing Upload.pdf');

        $this->assertTrue(UserDataScope::canAccessFile($admin, $marketingFile));
        $this->assertTrue(UserDataScope::canAccessFile($companyManager, $marketingFile));
        $this->assertTrue(UserDataScope::canAccessFile($financeManager, $financeFile));
        $this->assertFalse(UserDataScope::canAccessFile($financeManager, $marketingFile));
        $this->assertFalse(UserDataScope::canAccessFile($accountsOfficer, $marketingFile));
    }

    private function makeFile(Folder $folder, Employee $uploader, string $name): File
    {
        return File::create([
            'folder_id' => $folder->id,
            'name' => $name,
            'file_path' => 'documents/test/'.$name,
            'file_type' => 'application/pdf',
            'document_type' => 'PDF',
            'file_size' => 100,
            'checksum' => hash('sha256', $name),
            'version' => 1,
            'virus_scan_status' => 'clean',
            'uploaded_by' => $uploader->id,
            'is_deleted' => false,
        ]);
    }
    // UI-REDESIGN END
}
