<?php

namespace Tests\Feature;

use App\Models\{ActivityLog, Employee, File, Folder, Permission};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Hash, Storage};
use Tests\TestCase;

class ReportsAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    private Employee $admin;
    private Employee $employee;
    private File $visibleFile;
    private File $hiddenFile;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed();

        $this->admin = Employee::where('email', 'admin@dms.local')->firstOrFail();
        $this->employee = Employee::create([
            'sub_department_id' => $this->admin->sub_department_id,
            'employee_code' => 'EMP-REPORT',
            'name' => 'Report Employee',
            'email' => 'report.employee@dms.local',
            'password' => Hash::make('Password123!'),
            'employment_status' => 'active',
            'is_active' => true,
            'is_deleted' => false,
        ]);
        Permission::where('permission_name', 'view_files')->get()
            ->each(fn (Permission $permission) => $this->employee->permissions()->attach($permission->id, ['data_scope' => 'own_dept']));

        $visibleFolder = Folder::create([
            'name' => 'Report Visible',
            'visibility_scope' => 'dept',
            'created_by' => $this->employee->id,
            'is_deleted' => false,
        ]);
        $hiddenFolder = Folder::create([
            'name' => 'Report Hidden',
            'visibility_scope' => 'private',
            'created_by' => $this->admin->id,
            'is_deleted' => false,
        ]);

        $this->visibleFile = $this->file($visibleFolder, $this->employee, 'Visible Report', 'Policy', 2048);
        $this->visibleFile->setMeta('status', 'approved');
        $this->visibleFile->setMeta('classification', 'internal');
        $this->hiddenFile = $this->file($hiddenFolder, $this->admin, 'Hidden Report', 'Contract', 4096);
        $this->hiddenFile->setMeta('status', 'draft');

        ActivityLog::record($this->employee->id, 'download', File::class, $this->visibleFile->id);
        ActivityLog::record($this->admin->id, 'download', File::class, $this->hiddenFile->id);
    }

    // UI-REDESIGN START: reports and analytics regression coverage
    public function test_api_reports_are_scoped_to_visible_documents(): void
    {
        $this->actingAs($this->employee, 'sanctum')
            ->getJson('/api/v1/reports')
            ->assertOk()
            ->assertJsonPath('data.summary.visible_documents', 1)
            ->assertJsonPath('data.summary.downloads', 1)
            ->assertJsonPath('data.document_types.Policy', 1)
            ->assertJsonMissingPath('data.document_types.Contract');

        $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/v1/reports')
            ->assertOk()
            ->assertJsonPath('data.summary.visible_documents', 2)
            ->assertJsonPath('data.document_types.Contract', 1);
    }

    public function test_reports_page_renders_and_csv_export_contains_visible_rows(): void
    {
        $this->actingAs($this->employee, 'sanctum')
            ->get(route('reports.index'))
            ->assertOk()
            ->assertSee('Reports and analytics')
            ->assertSee('Uploaded in range')
            ->assertSee('Workflow status');

        $response = $this->actingAs($this->employee, 'sanctum')->get(route('reports.export'));
        $response->assertOk()
            ->assertHeader('Content-Type', 'text/csv; charset=UTF-8');

        $csv = $response->getContent();
        $this->assertStringContainsString('Visible Report', $csv);
        $this->assertStringNotContainsString('Hidden Report', $csv);
    }
    // UI-REDESIGN END

    private function file(Folder $folder, Employee $owner, string $name, string $type, int $size): File
    {
        $path = 'documents/reports/'.str($name)->slug().'.txt';
        Storage::disk('local')->put($path, $name);

        return File::create([
            'folder_id' => $folder->id,
            'name' => $name,
            'file_path' => $path,
            'file_type' => 'text/plain',
            'document_type' => $type,
            'file_size' => $size,
            'checksum' => hash('sha256', $name),
            'version' => 1,
            'virus_scan_status' => 'clean',
            'uploaded_by' => $owner->id,
            'is_deleted' => false,
        ]);
    }
}
