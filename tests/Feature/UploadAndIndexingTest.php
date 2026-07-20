<?php

namespace Tests\Feature;

use App\Models\{Employee, File, Folder, Permission, SearchIndex};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

class UploadAndIndexingTest extends TestCase
{
    use RefreshDatabase;

    private Employee $employee;
    private Folder $folder;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed();

        $this->employee = Employee::where('email', 'admin@dms.local')->firstOrFail();
        $uploadPermission = Permission::where('permission_name', 'upload_files')->firstOrFail();
        $this->employee->permissions()->syncWithoutDetaching([
            $uploadPermission->id => ['data_scope' => 'all_org'],
        ]);
        $this->folder = Folder::create([
            'name'             => 'Upload Tests',
            'visibility_scope' => 'all_org',
            'created_by'       => $this->employee->id,
            'is_deleted'       => false,
        ]);
    }

    // UI-REDESIGN START: upload and indexing regression coverage
    public function test_multiple_upload_creates_a_completed_tracked_batch(): void
    {
        $response = $this->actingAs($this->employee, 'sanctum')->post('/api/v1/files/batch', [
            'files' => [
                UploadedFile::fake()->createWithContent('one.txt', 'alpha searchable content'),
                UploadedFile::fake()->createWithContent('two.txt', 'beta searchable content'),
            ],
            'relative_paths' => ['one.txt', 'two.txt'],
            'folder_id' => $this->folder->id,
            'document_type' => 'Report',
            'upload_type' => 'multiple',
            'reference_number' => 'REF-BATCH-001',
        ], ['Accept' => 'application/json']);

        $response->assertCreated()
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.processed_files', 2)
            ->assertJsonPath('data.failed_files', 0);

        $this->assertDatabaseCount('files', 2);
        $this->assertDatabaseHas('bulk_upload_batches', ['status' => 'completed', 'total_files' => 2]);
        $this->assertDatabaseCount('bulk_upload_items', 2);
        $this->assertDatabaseHas('files_metadata', ['meta_key' => 'reference_number', 'meta_value' => 'REF-BATCH-001']);
        $this->assertDatabaseCount('search_index', 2);
    }

    public function test_folder_upload_preserves_the_relative_folder_hierarchy(): void
    {
        $response = $this->actingAs($this->employee, 'sanctum')->post('/api/v1/files/batch', [
            'files' => [UploadedFile::fake()->createWithContent('policy.txt', 'folder upload content')],
            'relative_paths' => ['Handbook/HR/policy.txt'],
            'folder_id' => $this->folder->id,
            'document_type' => 'Policy',
            'upload_type' => 'folder',
        ], ['Accept' => 'application/json']);

        $response->assertCreated()->assertJsonPath('data.processed_files', 1);

        $handbook = Folder::where('parent_id', $this->folder->id)->where('name', 'Handbook')->firstOrFail();
        $hr = Folder::where('parent_id', $handbook->id)->where('name', 'HR')->firstOrFail();
        $this->assertDatabaseHas('files', ['folder_id' => $hr->id, 'name' => 'policy.txt']);
    }

    public function test_single_upload_indexes_extended_srs_metadata(): void
    {
        $response = $this->actingAs($this->employee, 'sanctum')->post('/api/v1/files', [
            'file' => UploadedFile::fake()->createWithContent('contract.txt', 'contract body'),
            'folder_id' => $this->folder->id,
            'name' => 'Supplier Contract',
            'document_type' => 'Contract',
            'document_number' => 'DOC-2026-009',
            'barcode_value' => 'BAR-998877',
            'classification' => 'confidential',
        ], ['Accept' => 'application/json']);

        $response->assertCreated();
        $file = File::latest('id')->firstOrFail();
        $this->assertDatabaseHas('files_metadata', [
            'file_id' => $file->id,
            'meta_key' => 'document_number',
            'meta_value' => 'DOC-2026-009',
        ]);
        $this->assertStringContainsString(
            'BAR-998877',
            SearchIndex::where('file_id', $file->id)->value('searchable_text')
        );
    }

    public function test_single_upload_rejects_a_duplicate_document_identifier(): void
    {
        $payload = [
            'folder_id' => $this->folder->id,
            'name' => 'Controlled Document',
            'document_type' => 'Policy',
            'file_id' => 'FILE-2026-00001',
        ];

        $this->actingAs($this->employee, 'sanctum')->post('/api/v1/files', array_merge($payload, [
            'file' => UploadedFile::fake()->createWithContent('first.txt', 'first'),
        ]), ['Accept' => 'application/json'])->assertCreated();

        $this->actingAs($this->employee, 'sanctum')->post('/api/v1/files', array_merge($payload, [
            'file' => UploadedFile::fake()->createWithContent('second.txt', 'second'),
        ]), ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('file_id');
    }

    public function test_zip_upload_processes_supported_entries_and_skips_unsafe_paths(): void
    {
        $zipPath = sys_get_temp_dir().'/dms_test_zip_'.uniqid().'.zip';
        $archive = new ZipArchive();
        $archive->open($zipPath, ZipArchive::CREATE);
        $archive->addFromString('documents/inside.txt', 'indexed archive content');
        $archive->addFromString('../escape.txt', 'must not escape');
        $archive->close();

        try {
            $response = $this->actingAs($this->employee, 'sanctum')->post('/api/v1/files', [
                'file' => new UploadedFile($zipPath, 'documents.zip', 'application/zip', null, true),
                'folder_id' => $this->folder->id,
                'name' => 'Document Archive',
                'document_type' => 'Other',
                'upload_type' => 'zip',
            ], ['Accept' => 'application/json']);

            $response->assertCreated()
                ->assertJsonPath('zip_results.success', 1)
                ->assertJsonPath('zip_results.skipped', 1);
            $this->assertDatabaseCount('files', 1);
            $this->assertDatabaseHas('files_metadata', ['meta_key' => 'source_path', 'meta_value' => 'documents/inside.txt']);
        } finally {
            @unlink($zipPath);
        }
    }
    // UI-REDESIGN END
}
