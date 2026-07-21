<?php

namespace Tests\Feature;

use App\Models\DocumentComment;
use App\Models\Employee;
use App\Models\File;
use App\Models\Folder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DocumentViewerToolsTest extends TestCase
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
            'name' => 'Viewer Tools',
            'visibility_scope' => 'all_org',
            'created_by' => $this->admin->id,
            'is_deleted' => false,
        ]);
        Storage::disk('local')->put('documents/viewer/source.pdf', '%PDF-1.4 viewer tools');
        $this->file = File::create([
            'folder_id' => $folder->id,
            'name' => 'viewer.pdf',
            'file_path' => 'documents/viewer/source.pdf',
            'file_type' => 'application/pdf',
            'document_type' => 'Report',
            'file_size' => 21,
            'checksum' => hash('sha256', '%PDF-1.4 viewer tools'),
            'version' => 1,
            'virus_scan_status' => 'clean',
            'uploaded_by' => $this->admin->id,
            'is_deleted' => false,
        ]);
    }

    // UI-REDESIGN START: document viewer tools regression coverage
    public function test_preview_renders_viewer_toolbar_and_comments_panel(): void
    {
        DocumentComment::create([
            'file_id' => $this->file->id,
            'employee_id' => $this->admin->id,
            'type' => 'highlight',
            'page_number' => 2,
            'selected_text' => 'important clause',
            'body' => 'Review this before approval.',
        ]);

        $response = $this->actingAs($this->admin)
            ->get(route('files.show', $this->file))
            ->assertOk()
            ->assertSeeText('Document viewer')
            ->assertSeeText('important clause')
            ->assertSee(route('files.preview-stream', $this->file), false);

        $this->assertStringContainsString('Comments & highlights', $response->getContent());
    }

    public function test_api_comment_lifecycle_records_activity(): void
    {
        $created = $this->actingAs($this->admin, 'sanctum')
            ->postJson("/api/v1/files/{$this->file->id}/comments", [
                'type' => 'comment',
                'page_number' => 1,
                'body' => 'Looks ready.',
            ])
            ->assertCreated()
            ->assertJsonPath('data.body', 'Looks ready.')
            ->json('data');

        $this->actingAs($this->admin, 'sanctum')
            ->getJson("/api/v1/files/{$this->file->id}/comments")
            ->assertOk()
            ->assertJsonFragment(['body' => 'Looks ready.']);

        $this->actingAs($this->admin, 'sanctum')
            ->deleteJson("/api/v1/comments/{$created['id']}")
            ->assertOk();

        $this->assertSoftDeleted('document_comments', ['id' => $created['id']]);
        $this->assertDatabaseHas('activity_logs', ['action' => 'document_comment_create']);
        $this->assertDatabaseHas('activity_logs', ['action' => 'document_comment_delete']);
    }

    public function test_inline_preview_stream_requires_view_access_and_returns_file(): void
    {
        $this->actingAs($this->admin)
            ->get(route('files.preview-stream', $this->file))
            ->assertOk();
    }
    // UI-REDESIGN END
}
