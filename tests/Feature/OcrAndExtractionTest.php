<?php

namespace Tests\Feature;

use App\Models\{BarcodeRoutingRule, Employee, File, Folder, Permission, SearchIndex};
use App\Services\AutoClassifyService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class OcrAndExtractionTest extends TestCase
{
    use RefreshDatabase;

    private Employee $admin;
    private Folder $folder;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed();

        $this->admin = Employee::where('email', 'admin@dms.local')->firstOrFail();
        $this->admin->permissions()->syncWithoutDetaching(
            Permission::whereIn('permission_name', ['upload_files', 'edit_files'])->get()
                ->mapWithKeys(fn ($permission) => [$permission->id => ['data_scope' => 'all_org']])
                ->all()
        );

        $this->folder = Folder::create([
            'name' => 'OCR Tests',
            'visibility_scope' => 'all_org',
            'created_by' => $this->admin->id,
            'is_deleted' => false,
        ]);
    }

    // UI-REDESIGN START: OCR and extraction regression coverage
    public function test_text_upload_extracts_content_and_indexes_it(): void
    {
        $response = $this->actingAs($this->admin, 'sanctum')->post('/api/v1/files', [
            'file' => UploadedFile::fake()->createWithContent('policy.txt', 'Searchable OCR alpha content'),
            'folder_id' => $this->folder->id,
            'name' => 'Text Policy',
            'document_type' => 'Policy',
        ], ['Accept' => 'application/json']);

        $response->assertCreated()
            ->assertJsonPath('data.metadata.ocr_status', 'completed');

        $file = File::latest('id')->firstOrFail();
        $this->assertDatabaseHas('files_metadata', [
            'file_id' => $file->id,
            'meta_key' => 'ocr_text',
            'meta_value' => 'Searchable OCR alpha content',
        ]);
        $this->assertStringContainsString('Searchable OCR alpha content', SearchIndex::where('file_id', $file->id)->value('searchable_text'));

        $this->actingAs($this->admin, 'sanctum')
            ->get(route('documents.index', ['ocr_text' => 'alpha']))
            ->assertOk()
            ->assertSee('Text Policy');
    }

    public function test_manual_ocr_reprocess_updates_existing_file_text(): void
    {
        Storage::disk('local')->put('documents/ocr/manual.txt', 'Manual retry searchable text');
        $file = File::create([
            'folder_id' => $this->folder->id,
            'name' => 'Manual Retry',
            'file_path' => 'documents/ocr/manual.txt',
            'file_type' => 'text/plain',
            'document_type' => 'Report',
            'file_size' => 28,
            'checksum' => hash('sha256', 'Manual retry searchable text'),
            'version' => 1,
            'virus_scan_status' => 'clean',
            'uploaded_by' => $this->admin->id,
            'is_deleted' => false,
        ]);

        $this->actingAs($this->admin, 'sanctum')
            ->postJson("/api/v1/files/{$file->id}/ocr/reprocess")
            ->assertOk()
            ->assertJsonPath('ocr.status', 'completed')
            ->assertJsonPath('data.metadata.ocr_text', 'Manual retry searchable text');

        $this->assertStringContainsString('Manual retry searchable text', SearchIndex::where('file_id', $file->id)->value('searchable_text'));
    }

    public function test_preview_renders_ocr_panel_and_existing_text(): void
    {
        $file = $this->storedTextFile('Preview OCR', 'Existing preview OCR text');
        $file->setMeta('ocr_text', 'Existing preview OCR text');
        $file->setMeta('ocr_status', 'completed');
        $file->setMeta('word_count', '4');

        $this->actingAs($this->admin, 'sanctum')
            ->get(route('files.show', $file->id))
            ->assertOk()
            ->assertSee('OCR and extracted text')
            ->assertSee('Existing preview OCR text')
            ->assertSee('data-action="reprocess-ocr"', false);
    }

    public function test_barcode_routing_rule_updates_metadata_folder_and_index(): void
    {
        $target = Folder::create([
            'name' => 'Barcode Routed',
            'visibility_scope' => 'all_org',
            'created_by' => $this->admin->id,
            'is_deleted' => false,
        ]);
        BarcodeRoutingRule::create([
            'barcode_prefix' => 'INV-',
            'target_folder_id' => $target->id,
            'document_type' => 'Invoice',
            'auto_tags' => ['invoice', 'barcode'],
            'is_active' => true,
        ]);
        $file = $this->storedTextFile('Barcode Source', 'Barcode routed source');

        app(AutoClassifyService::class)->applyRoutingRules($file, 'INV-2026-0001');

        $this->assertSame($target->id, $file->fresh()->folder_id);
        $this->assertSame('Invoice', $file->fresh()->document_type);
        $this->assertDatabaseHas('files_metadata', [
            'file_id' => $file->id,
            'meta_key' => 'tags',
            'meta_value' => 'invoice, barcode',
        ]);
        $this->assertStringContainsString('invoice', SearchIndex::where('file_id', $file->id)->value('searchable_text'));
    }
    // UI-REDESIGN END

    private function storedTextFile(string $name, string $contents): File
    {
        $path = 'documents/ocr/'.strtolower(str_replace(' ', '-', $name)).'.txt';
        Storage::disk('local')->put($path, $contents);

        return File::create([
            'folder_id' => $this->folder->id,
            'name' => $name,
            'file_path' => $path,
            'file_type' => 'text/plain',
            'document_type' => 'Report',
            'file_size' => strlen($contents),
            'checksum' => hash('sha256', $contents),
            'version' => 1,
            'virus_scan_status' => 'clean',
            'uploaded_by' => $this->admin->id,
            'is_deleted' => false,
        ]);
    }
}
