<?php

namespace Tests\Feature;

use App\Models\{Employee, File, Folder, Permission};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Hash, Storage};
use Tests\TestCase;

class FolderManagementTest extends TestCase
{
    use RefreshDatabase;

    private Employee $admin;
    private Employee $viewer;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed();

        $this->admin = Employee::where('email', 'admin@dms.local')->firstOrFail();
        $this->viewer = Employee::create([
            'sub_department_id' => $this->admin->sub_department_id,
            'employee_code' => 'EMP-FOLDER-QA',
            'name' => 'Folder Viewer',
            'email' => 'folder.viewer@dms.local',
            'password' => Hash::make('Password123!'),
            'employment_status' => 'active',
            'is_active' => true,
            'is_deleted' => false,
        ]);
        $viewPermission = Permission::where('permission_name', 'view_files')->firstOrFail();
        $this->viewer->permissions()->attach($viewPermission->id, ['data_scope' => 'own_dept']);
    }

    // UI-REDESIGN START: folder management regression coverage
    public function test_folder_cannot_be_moved_into_its_descendant(): void
    {
        $root = $this->folder('Root');
        $child = $this->folder('Child', $root->id);

        $this->actingAs($this->admin, 'sanctum')
            ->patchJson("/api/v1/folders/{$root->id}/move", ['parent_id' => $child->id])
            ->assertUnprocessable();

        $this->assertNull($root->fresh()->parent_id);
    }

    public function test_favorites_are_private_to_each_employee(): void
    {
        $folder = $this->folder('Shared Favorite', null, 'all_org');

        $this->actingAs($this->admin, 'sanctum')
            ->postJson("/api/v1/folders/{$folder->id}/favorite")
            ->assertOk()
            ->assertJsonPath('is_favorite', true);

        $this->actingAs($this->viewer, 'sanctum')
            ->getJson('/api/v1/folders/favorites')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_explicit_access_is_applied_to_existing_subfolders(): void
    {
        $root = $this->folder('Private Root');
        $child = $this->folder('Private Child', $root->id);
        $file = File::create([
            'folder_id' => $child->id,
            'name' => 'shared.txt',
            'file_path' => 'documents/shared.txt',
            'file_type' => 'text/plain',
            'document_type' => 'Report',
            'file_size' => 6,
            'checksum' => hash('sha256', 'shared'),
            'version' => 1,
            'virus_scan_status' => 'clean',
            'uploaded_by' => $this->admin->id,
            'is_deleted' => false,
        ]);

        $this->actingAs($this->admin, 'sanctum')->putJson("/api/v1/folders/{$root->id}/permissions", [
            'permissions' => [['employee_id' => $this->viewer->id, 'permission' => 'view']],
        ])->assertOk();

        $this->actingAs($this->viewer, 'sanctum')->getJson("/api/v1/folders/{$root->id}")->assertOk();
        $this->actingAs($this->viewer, 'sanctum')->getJson("/api/v1/folders/{$child->id}")->assertOk();
        $this->actingAs($this->viewer, 'sanctum')->getJson("/api/v1/files/{$file->id}")->assertOk();
        $this->assertDatabaseHas('folder_permissions', ['folder_id' => $child->id, 'employee_id' => $this->viewer->id]);
    }

    public function test_copy_duplicates_nested_structure_and_accessible_files(): void
    {
        $root = $this->folder('Projects');
        $child = $this->folder('Contracts', $root->id);
        Storage::disk('local')->put('documents/source.txt', 'copy me');
        File::create([
            'folder_id' => $child->id,
            'name' => 'contract.txt',
            'file_path' => 'documents/source.txt',
            'file_type' => 'text/plain',
            'document_type' => 'Contract',
            'file_size' => 7,
            'checksum' => hash('sha256', 'copy me'),
            'version' => 1,
            'virus_scan_status' => 'clean',
            'uploaded_by' => $this->admin->id,
            'is_deleted' => false,
        ]);

        $response = $this->actingAs($this->admin, 'sanctum')->postJson("/api/v1/folders/{$root->id}/copy", [
            'name' => 'Projects Copy',
            'parent_id' => null,
        ])->assertCreated();

        $copyId = $response->json('data.id');
        $childCopy = Folder::where('parent_id', $copyId)->where('name', 'Contracts')->firstOrFail();
        $fileCopy = File::where('folder_id', $childCopy->id)->where('name', 'contract.txt')->firstOrFail();
        Storage::disk('local')->assertExists($fileCopy->file_path);
        $this->assertNotSame('documents/source.txt', $fileCopy->file_path);
    }

    public function test_statistics_include_the_complete_folder_tree(): void
    {
        $root = $this->folder('Statistics');
        $child = $this->folder('Nested', $root->id);
        File::create([
            'folder_id' => $child->id,
            'name' => 'nested.txt',
            'file_path' => 'documents/nested.txt',
            'file_type' => 'text/plain',
            'document_type' => 'Report',
            'file_size' => 2048,
            'checksum' => hash('sha256', 'nested'),
            'version' => 1,
            'virus_scan_status' => 'clean',
            'uploaded_by' => $this->admin->id,
            'is_deleted' => false,
        ]);

        $this->actingAs($this->admin, 'sanctum')
            ->getJson("/api/v1/folders/{$root->id}/statistics")
            ->assertOk()
            ->assertJsonPath('data.total_subfolders', 1)
            ->assertJsonPath('data.total_files', 1)
            ->assertJsonPath('data.total_size', 2048);
    }

    public function test_tree_endpoint_returns_all_nested_levels(): void
    {
        $levelOne = $this->folder('Level 1');
        $levelTwo = $this->folder('Level 2', $levelOne->id);
        $levelThree = $this->folder('Level 3', $levelTwo->id);
        $this->folder('Level 4', $levelThree->id);

        // UI-REDESIGN START: seeded hierarchy can exist before this test-created tree
        $response = $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/v1/folders/tree')
            ->assertOk();

        $levelOneNode = collect($response->json('data'))->firstWhere('name', 'Level 1');
        $this->assertSame('Level 4', data_get($levelOneNode, 'children.0.children.0.children.0.name'));
        // UI-REDESIGN END
    }

    public function test_employee_cannot_create_folders_through_api(): void
    {
        // UI-REDESIGN START: employee folder creation restriction
        $employee = Employee::where('email', 'hamson.accounts.officer@dms.local')->firstOrFail();
        $root = Folder::whereNull('parent_id')->where('name', 'A Hamson')->firstOrFail();

        $this->actingAs($employee, 'sanctum')
            ->postJson('/api/v1/folders', [
                'parent_id' => $root->id,
                'name' => 'Employee Created Folder',
                'visibility_scope' => 'dept',
            ])
            ->assertForbidden();
        // UI-REDESIGN END
    }
    // UI-REDESIGN END

    private function folder(string $name, ?int $parentId = null, string $visibility = 'private'): Folder
    {
        return Folder::create([
            'parent_id' => $parentId,
            'name' => $name,
            'visibility_scope' => $visibility,
            'created_by' => $this->admin->id,
            'is_deleted' => false,
        ]);
    }
}
