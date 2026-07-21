<?php

namespace Tests\Feature;

use App\Models\{Employee, File, Folder, Permission, SearchIndex};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{Hash, Storage};
use Illuminate\Support\Str;
use Tests\TestCase;

class VersionControlTest extends TestCase
{
    use RefreshDatabase;

    private Employee $admin;
    private Employee $editor;
    private Folder $folder;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed();

        $this->admin = Employee::where('email', 'admin@dms.local')->firstOrFail();
        $this->editor = Employee::create([
            'sub_department_id' => $this->admin->sub_department_id,
            'employee_code' => 'EMP-VERSION-QA',
            'name' => 'Version Editor',
            'email' => 'version.editor@dms.local',
            'password' => Hash::make('Password123!'),
            'employment_status' => 'active',
            'is_active' => true,
            'is_deleted' => false,
        ]);
        Permission::whereIn('permission_name', ['view_files', 'edit_files', 'download_files'])->get()
            ->each(fn (Permission $permission) => $this->editor->permissions()->attach($permission->id, ['data_scope' => 'all_org']));

        $this->folder = Folder::create([
            'name' => 'Version Tests',
            'visibility_scope' => 'all_org',
            'created_by' => $this->admin->id,
            'is_deleted' => false,
        ]);
    }

    // UI-REDESIGN START: version control regression coverage
    public function test_checkout_locks_latest_version_to_one_editor(): void
    {
        $file = $this->storedFile('Controlled Policy', 'v1 text', ['uploaded_by' => $this->editor->id]);

        $this->actingAs($this->editor, 'sanctum')
            ->postJson("/api/v1/files/{$file->id}/checkout")
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->actingAs($this->admin, 'sanctum')
            ->postJson("/api/v1/files/{$file->id}/checkout")
            ->assertStatus(409)
            ->assertJsonPath('success', false);

        $this->assertSame($this->editor->id, $file->fresh()->checked_out_by);
    }

    public function test_checkin_creates_next_version_and_releases_lock(): void
    {
        $file = $this->storedFile('Controlled Contract', 'v1 contract', ['uploaded_by' => $this->editor->id]);
        $file->setMeta('document_number', 'DOC-VERSION-001');

        $this->actingAs($this->editor, 'sanctum')
            ->postJson("/api/v1/files/{$file->id}/checkout")
            ->assertOk();

        $response = $this->actingAs($this->editor, 'sanctum')->post('/api/v1/files/'.$file->id.'/checkin', [
            'file' => UploadedFile::fake()->createWithContent('contract-v2.txt', 'v2 searchable contract text'),
            'checkin_notes' => 'Updated commercial terms',
        ], ['Accept' => 'application/json']);

        $response->assertOk()
            ->assertJsonPath('data.version', 2)
            ->assertJsonPath('data.metadata.checked_in_from', (string) $file->id)
            ->assertJsonPath('data.metadata.checkin_notes', 'Updated commercial terms');

        $newVersion = File::where('parent_file_id', $file->id)->firstOrFail();
        $this->assertNull($file->fresh()->checked_out_by);
        $this->assertDatabaseHas('files_metadata', [
            'file_id' => $newVersion->id,
            'meta_key' => 'document_number',
            'meta_value' => 'DOC-VERSION-001',
        ]);
        $this->assertStringContainsString('v2 searchable contract text', SearchIndex::where('file_id', $newVersion->id)->value('searchable_text'));
    }

    public function test_version_history_returns_the_complete_chain_from_any_version(): void
    {
        $v1 = $this->storedFile('Versioned Manual', 'manual v1');
        $v2 = $this->storedFile('Versioned Manual', 'manual v2', ['version' => 2, 'parent_file_id' => $v1->id]);
        $v3 = $this->storedFile('Versioned Manual', 'manual v3', ['version' => 3, 'parent_file_id' => $v2->id]);

        $this->actingAs($this->admin, 'sanctum')
            ->getJson("/api/v1/files/{$v1->id}/versions")
            ->assertOk()
            ->assertJsonPath('total_versions', 3)
            ->assertJsonPath('data.0.version', 1)
            ->assertJsonPath('data.2.version', 3);

        $this->assertTrue($v1->getVersionHistory()->pluck('id')->contains($v3->id));
    }

    public function test_rollback_creates_a_new_latest_version_from_history(): void
    {
        $v1 = $this->storedFile('Rollback Manual', 'rollback v1');
        $v1->setMeta('document_number', 'DOC-ROLLBACK-001');
        $v2 = $this->storedFile('Rollback Manual', 'rollback v2', ['version' => 2, 'parent_file_id' => $v1->id]);

        $response = $this->actingAs($this->admin, 'sanctum')
            ->postJson("/api/v1/files/{$v1->id}/rollback")
            ->assertCreated()
            ->assertJsonPath('data.version', 3);

        $rolledId = $response->json('data.id');
        $rolled = File::findOrFail($rolledId);
        $this->assertSame($v2->id, $rolled->parent_file_id);
        $this->assertNotSame($v1->file_path, $rolled->file_path);
        Storage::disk('local')->assertExists($rolled->file_path);
        $this->assertDatabaseHas('files_metadata', [
            'file_id' => $rolled->id,
            'meta_key' => 'rolled_back_from_version',
            'meta_value' => '1',
        ]);
        $this->assertDatabaseHas('files_metadata', [
            'file_id' => $rolled->id,
            'meta_key' => 'document_number',
            'meta_value' => 'DOC-ROLLBACK-001',
        ]);
    }
    // UI-REDESIGN END

    private function storedFile(string $name, string $contents, array $overrides = []): File
    {
        $version = $overrides['version'] ?? 1;
        $path = 'documents/version/'.Str::slug($name).'-v'.$version.'-'.uniqid().'.txt';
        Storage::disk('local')->put($path, $contents);

        return File::create(array_merge([
            'folder_id' => $this->folder->id,
            'name' => $name,
            'file_path' => $path,
            'file_type' => 'text/plain',
            'document_type' => 'Policy',
            'file_size' => strlen($contents),
            'checksum' => hash('sha256', $contents),
            'version' => $version,
            'parent_file_id' => null,
            'virus_scan_status' => 'clean',
            'uploaded_by' => $this->admin->id,
            'is_deleted' => false,
        ], $overrides));
    }
}
