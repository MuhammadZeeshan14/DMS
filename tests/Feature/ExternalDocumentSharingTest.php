<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\ExternalDocumentLink;
use App\Models\File;
use App\Models\Folder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ExternalDocumentSharingTest extends TestCase
{
    use RefreshDatabase;

    private Employee $admin;
    private File $file;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed();
        $this->admin = Employee::where('email', 'admin@dms.local')->firstOrFail();

        $folder = Folder::create([
            'name' => 'External Share',
            'visibility_scope' => 'all_org',
            'created_by' => $this->admin->id,
            'is_deleted' => false,
        ]);
        Storage::disk('local')->put('documents/external/share.pdf', '%PDF-1.4 external share');
        $this->file = File::create([
            'folder_id' => $folder->id,
            'name' => 'external.pdf',
            'file_path' => 'documents/external/share.pdf',
            'file_type' => 'application/pdf',
            'document_type' => 'Report',
            'file_size' => 23,
            'checksum' => hash('sha256', '%PDF-1.4 external share'),
            'version' => 1,
            'virus_scan_status' => 'clean',
            'uploaded_by' => $this->admin->id,
            'is_deleted' => false,
        ]);
    }

    // UI-REDESIGN START: external document sharing regression coverage
    public function test_authorized_user_can_create_and_revoke_external_link_via_api(): void
    {
        $created = $this->actingAs($this->admin, 'sanctum')
            ->postJson("/api/v1/files/{$this->file->id}/external-links", [
                'password' => 'Secret123',
                'expires_at' => now()->addDay()->toIso8601String(),
                'allow_download' => true,
                'max_uses' => 3,
            ])
            ->assertCreated()
            ->assertJsonPath('message', 'External link created.')
            ->assertJsonPath('data.allow_download', true)
            ->json('data');

        $this->assertStringContainsString('/external-share/', $created['url']);
        $link = ExternalDocumentLink::firstOrFail();
        $this->assertNotNull($link->password_hash);

        $this->actingAs($this->admin, 'sanctum')
            ->deleteJson("/api/v1/external-links/{$link->id}")
            ->assertOk();

        $this->assertNotNull($link->fresh()->revoked_at);
        $this->assertDatabaseHas('activity_logs', ['action' => 'external_link_create']);
        $this->assertDatabaseHas('activity_logs', ['action' => 'external_link_revoke']);
    }

    public function test_password_protected_public_link_requires_unlock_then_streams(): void
    {
        $created = $this->actingAs($this->admin, 'sanctum')
            ->postJson("/api/v1/files/{$this->file->id}/external-links", [
                'password' => 'Secret123',
                'expires_at' => now()->addDay()->toIso8601String(),
                'allow_download' => false,
                'max_uses' => 1,
            ])
            ->assertCreated()
            ->json('data');
        $token = basename($created['url']);

        $this->get(route('external-links.show', $token))
            ->assertOk()
            ->assertSee('Protected document');

        $this->post(route('external-links.unlock', $token), ['password' => 'Secret123'])
            ->assertRedirect(route('external-links.show', $token));

        $this->get(route('external-links.show', $token))
            ->assertOk()
            ->assertSee('View only');

        $this->get(route('external-links.stream', $token))->assertOk();
        $this->assertSame(1, ExternalDocumentLink::firstOrFail()->access_count);
        $this->get(route('external-links.download', $token))->assertNotFound();
    }

    public function test_preview_page_renders_external_share_panel_for_authorized_users(): void
    {
        $this->actingAs($this->admin)
            ->get(route('files.show', $this->file))
            ->assertOk()
            ->assertSee('External sharing')
            ->assertSee('Create external link');
    }

    public function test_external_links_management_page_renders(): void
    {
        $this->actingAs($this->admin, 'sanctum')
            ->postJson("/api/v1/files/{$this->file->id}/external-links", [
                'expires_at' => now()->addDay()->toIso8601String(),
            ])
            ->assertCreated();

        $this->actingAs($this->admin)
            ->get(route('external-links.manage'))
            ->assertOk()
            ->assertSee('External links')
            ->assertSee('external.pdf');
    }
    // UI-REDESIGN END
}
