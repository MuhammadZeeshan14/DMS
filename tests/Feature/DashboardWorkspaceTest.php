<?php

namespace Tests\Feature;

use App\Models\{DocumentApproval, Employee, File, Folder};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DashboardWorkspaceTest extends TestCase
{
    use RefreshDatabase;

    // UI-REDESIGN START: dashboard workspace regression coverage
    public function test_dashboard_renders_srs_workspace_metrics_and_panels(): void
    {
        Storage::fake('local');
        $this->seed();

        $admin = Employee::where('email', 'admin@dms.local')->firstOrFail();
        $folder = Folder::create([
            'name' => 'Dashboard Policies',
            'visibility_scope' => 'all_org',
            'created_by' => $admin->id,
            'is_deleted' => false,
        ]);
        $admin->folderFavorites()->create(['folder_id' => $folder->id]);

        Storage::disk('local')->put('documents/dashboard/policy.txt', 'dashboard policy text');
        $file = File::create([
            'folder_id' => $folder->id,
            'name' => 'Dashboard Policy',
            'file_path' => 'documents/dashboard/policy.txt',
            'file_type' => 'text/plain',
            'document_type' => 'Policy',
            'file_size' => 21,
            'checksum' => hash('sha256', 'dashboard policy text'),
            'version' => 1,
            'virus_scan_status' => 'clean',
            'uploaded_by' => $admin->id,
            'is_deleted' => false,
        ]);
        $file->setMeta('status', 'approved');
        $file->setMeta('expiry_date', now()->subDay()->toDateString());
        DocumentApproval::create([
            'file_id' => $file->id,
            'requested_by' => $admin->id,
            'assigned_to' => $admin->id,
            'status' => 'pending',
            'requested_at' => now(),
        ]);

        $this->actingAs($admin, 'sanctum')
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Today uploads')
            ->assertSee('Pending approvals')
            ->assertSee('Expired docs')
            ->assertSee('Storage usage')
            ->assertSee('Recent documents')
            ->assertSee('Favorite folders')
            ->assertSee('Workflow status')
            ->assertSee('Upload trend')
            ->assertSee('Dashboard Policy')
            ->assertSee('Dashboard Policies');
    }
    // UI-REDESIGN END
}
