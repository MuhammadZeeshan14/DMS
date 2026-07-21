<?php

namespace Tests\Feature;

use App\Models\{Employee, File, Folder, Permission};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Hash, Storage};
use Tests\TestCase;

class ArchiveManagementTest extends TestCase
{
    use RefreshDatabase;

    private Employee $admin;
    private Employee $manager;
    private File $file;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed();

        $this->admin = Employee::where('email', 'admin@dms.local')->firstOrFail();
        $this->manager = Employee::create([
            'sub_department_id' => $this->admin->sub_department_id,
            'employee_code' => 'EMP-ARCHIVE',
            'name' => 'Archive Manager',
            'email' => 'archive.manager@dms.local',
            'password' => Hash::make('Password123!'),
            'employment_status' => 'active',
            'is_active' => true,
            'is_deleted' => false,
        ]);
        Permission::whereIn('permission_name', ['view_files', 'edit_files', 'delete_files'])->get()
            ->each(fn (Permission $permission) => $this->manager->permissions()->attach($permission->id, ['data_scope' => 'own_dept']));

        $folder = Folder::create([
            'name' => 'Archive Documents',
            'visibility_scope' => 'dept',
            'created_by' => $this->manager->id,
            'is_deleted' => false,
        ]);
        Storage::disk('local')->put('documents/archive/source.txt', 'archive text');
        $this->file = File::create([
            'folder_id' => $folder->id,
            'name' => 'Archive Policy',
            'file_path' => 'documents/archive/source.txt',
            'file_type' => 'text/plain',
            'document_type' => 'Policy',
            'file_size' => 12,
            'checksum' => hash('sha256', 'archive text'),
            'version' => 1,
            'virus_scan_status' => 'clean',
            'uploaded_by' => $this->manager->id,
            'is_deleted' => false,
        ]);
        $this->file->setMeta('status', 'approved');
    }

    // UI-REDESIGN START: archive management regression coverage
    public function test_document_can_be_archived_listed_and_restored_without_soft_delete(): void
    {
        $this->actingAs($this->manager, 'sanctum')
            ->postJson("/api/v1/files/{$this->file->id}/archive", ['reason' => 'Retention review'])
            ->assertOk()
            ->assertJsonPath('data.status', 'archived')
            ->assertJsonPath('data.archive_reason', 'Retention review');

        $this->assertFalse((bool) $this->file->fresh()->is_deleted);
        $this->assertSame('archived', $this->file->fresh()->getMeta('status'));
        $this->assertDatabaseHas('activity_logs', ['action' => 'archive_document']);

        $this->actingAs($this->manager, 'sanctum')
            ->getJson('/api/v1/archive')
            ->assertOk()
            ->assertJsonPath('data.0.name', 'Archive Policy');

        $this->actingAs($this->manager, 'sanctum')
            ->postJson("/api/v1/files/{$this->file->id}/restore-archive")
            ->assertOk()
            ->assertJsonPath('data.status', 'approved');

        $this->assertSame('approved', $this->file->fresh()->getMeta('status'));
        $this->assertNull($this->file->fresh()->getMeta('archived_at'));
    }

    public function test_archive_page_and_preview_actions_render_for_authorized_user(): void
    {
        $this->file->setMeta('status', 'archived');
        $this->file->setMeta('archived_at', now()->toIso8601String());

        $this->actingAs($this->manager, 'sanctum')
            ->get(route('archive.index'))
            ->assertOk()
            ->assertSee('Archive management')
            ->assertSee('Archive Policy')
            ->assertSee('Restore');

        $this->actingAs($this->manager, 'sanctum')
            ->get(route('files.show', $this->file->id))
            ->assertOk()
            ->assertSee('Restore');
    }

    public function test_retention_review_auto_archive_and_legal_hold_safeguards(): void
    {
        $this->file->setMeta('retention_date', now()->subDay()->toDateString());

        $this->actingAs($this->manager, 'sanctum')
            ->getJson('/api/v1/archive/retention-review')
            ->assertOk()
            ->assertJsonPath('data.0.name', 'Archive Policy')
            ->assertJsonPath('governance.retention_due', 1);

        $this->actingAs($this->manager, 'sanctum')
            ->postJson("/api/v1/files/{$this->file->id}/legal-hold", ['reason' => 'Litigation hold'])
            ->assertOk()
            ->assertJsonPath('data.legal_hold', true);

        $this->actingAs($this->manager, 'sanctum')
            ->postJson('/api/v1/archive/auto-archive')
            ->assertOk()
            ->assertJsonPath('data.archived', 0)
            ->assertJsonPath('data.skipped_legal_hold', 1);

        $this->assertNotSame('archived', $this->file->fresh()->getMeta('status'));
        $this->assertDatabaseHas('activity_logs', ['action' => 'apply_legal_hold']);

        $this->actingAs($this->manager, 'sanctum')
            ->postJson("/api/v1/files/{$this->file->id}/release-legal-hold")
            ->assertOk()
            ->assertJsonPath('data.legal_hold', false);

        $this->actingAs($this->manager, 'sanctum')
            ->postJson('/api/v1/archive/auto-archive')
            ->assertOk()
            ->assertJsonPath('data.archived', 1);

        $this->assertSame('archived', $this->file->fresh()->getMeta('status'));
    }

    public function test_permanent_delete_requires_archived_document_without_legal_hold(): void
    {
        $this->file->setMeta('status', 'archived');
        $this->file->setMeta('legal_hold', '1');

        $this->actingAs($this->manager, 'sanctum')
            ->deleteJson("/api/v1/files/{$this->file->id}/permanent-delete")
            ->assertForbidden();

        $this->file->metadata()->where('meta_key', 'legal_hold')->delete();

        $this->actingAs($this->manager, 'sanctum')
            ->deleteJson("/api/v1/files/{$this->file->id}/permanent-delete")
            ->assertOk()
            ->assertJsonPath('message', 'Archived document permanently deleted.');

        Storage::disk('local')->assertMissing('documents/archive/source.txt');
        $this->assertNull(File::withTrashed()->find($this->file->id));
        $this->assertDatabaseHas('activity_logs', ['action' => 'permanent_delete_document']);
    }
    // UI-REDESIGN END
}
