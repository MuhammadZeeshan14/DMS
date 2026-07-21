<?php

namespace Tests\Feature;

use App\Models\{Employee, File, Folder, Permission};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Hash, Storage};
use Tests\TestCase;

class DocumentSharingTest extends TestCase
{
    use RefreshDatabase;

    private Employee $admin;
    private Employee $viewer;
    private Folder $privateFolder;
    private File $file;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed();

        $this->admin = Employee::where('email', 'admin@dms.local')->firstOrFail();
        $this->viewer = Employee::create([
            'sub_department_id' => $this->admin->sub_department_id,
            'employee_code' => 'EMP-SHARE-QA',
            'name' => 'Share Viewer',
            'email' => 'share.viewer@dms.local',
            'password' => Hash::make('Password123!'),
            'employment_status' => 'active',
            'is_active' => true,
            'is_deleted' => false,
        ]);

        Permission::whereIn('permission_name', ['view_files', 'download_files', 'edit_files'])->get()
            ->each(fn (Permission $permission) => $this->viewer->permissions()->attach($permission->id, ['data_scope' => 'own_dept']));

        $this->privateFolder = Folder::create([
            'name' => 'Private Sharing',
            'visibility_scope' => 'private',
            'created_by' => $this->admin->id,
            'is_deleted' => false,
        ]);
        Storage::disk('local')->put('documents/share/source.txt', 'shared source');
        $this->file = File::create([
            'folder_id' => $this->privateFolder->id,
            'name' => 'Shared Contract',
            'file_path' => 'documents/share/source.txt',
            'file_type' => 'text/plain',
            'document_type' => 'Contract',
            'file_size' => 13,
            'checksum' => hash('sha256', 'shared source'),
            'version' => 1,
            'virus_scan_status' => 'clean',
            'uploaded_by' => $this->admin->id,
            'is_deleted' => false,
        ]);
    }

    // UI-REDESIGN START: document sharing regression coverage
    public function test_explicit_document_grant_makes_private_file_visible_without_folder_access(): void
    {
        $this->actingAs($this->viewer, 'sanctum')
            ->getJson("/api/v1/files/{$this->file->id}")
            ->assertForbidden();

        $this->actingAs($this->admin, 'sanctum')
            ->postJson("/api/v1/files/{$this->file->id}/permissions", [
                'mode' => 'sync',
                'permissions' => [['employee_id' => $this->viewer->id, 'permission' => 'view']],
            ])
            ->assertOk()
            ->assertJsonPath('data.permissions.0.employee_id', $this->viewer->id)
            ->assertJsonPath('data.permissions.0.permission', 'view');

        $this->actingAs($this->viewer, 'sanctum')
            ->getJson("/api/v1/files/{$this->file->id}")
            ->assertOk()
            ->assertJsonPath('data.name', 'Shared Contract');

        $this->actingAs($this->viewer, 'sanctum')
            ->getJson('/api/v1/files')
            ->assertOk()
            ->assertJsonPath('data.0.name', 'Shared Contract');
    }

    public function test_permission_levels_control_download_and_edit_actions(): void
    {
        $this->actingAs($this->admin, 'sanctum')
            ->postJson("/api/v1/files/{$this->file->id}/permissions", [
                'mode' => 'sync',
                'permissions' => [['employee_id' => $this->viewer->id, 'permission' => 'view']],
            ])
            ->assertOk();

        $this->actingAs($this->viewer, 'sanctum')
            ->getJson("/api/v1/files/{$this->file->id}/download")
            ->assertForbidden();

        $this->actingAs($this->admin, 'sanctum')
            ->postJson("/api/v1/files/{$this->file->id}/permissions", [
                'mode' => 'sync',
                'permissions' => [['employee_id' => $this->viewer->id, 'permission' => 'edit']],
            ])
            ->assertOk();

        $this->actingAs($this->viewer, 'sanctum')
            ->patchJson("/api/v1/files/{$this->file->id}/metadata", ['remarks' => 'Shared edit'])
            ->assertOk();
    }

    public function test_sync_mode_revokes_removed_document_permissions(): void
    {
        $this->actingAs($this->admin, 'sanctum')
            ->postJson("/api/v1/files/{$this->file->id}/permissions", [
                'mode' => 'sync',
                'permissions' => [['employee_id' => $this->viewer->id, 'permission' => 'download']],
            ])
            ->assertOk();

        $this->assertDatabaseHas('document_permission', [
            'file_id' => $this->file->id,
            'employee_id' => $this->viewer->id,
        ]);

        $this->actingAs($this->admin, 'sanctum')
            ->postJson("/api/v1/files/{$this->file->id}/permissions", [
                'mode' => 'sync',
                'permissions' => [],
            ])
            ->assertOk()
            ->assertJsonCount(0, 'data.permissions');

        $this->assertDatabaseMissing('document_permission', [
            'file_id' => $this->file->id,
            'employee_id' => $this->viewer->id,
        ]);
        $this->actingAs($this->viewer, 'sanctum')
            ->getJson("/api/v1/files/{$this->file->id}")
            ->assertForbidden();
    }

    public function test_share_preview_action_renders_for_authorized_admin(): void
    {
        $this->actingAs($this->admin, 'sanctum')
            ->get(route('files.show', $this->file->id))
            ->assertOk()
            ->assertSee('data-action="share"', false)
            ->assertSee('Share');
    }
    // UI-REDESIGN END
}
