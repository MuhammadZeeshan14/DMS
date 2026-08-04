<?php

namespace Tests\Feature;

use App\Models\{Employee, File, Folder, Permission, SearchIndex};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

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
    public function test_batch_upload_endpoint_is_removed_from_active_api(): void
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

        $response->assertStatus(405);
        $this->assertDatabaseCount('files', 0);
    }

    public function test_folder_upload_endpoint_is_removed_from_active_api(): void
    {
        $response = $this->actingAs($this->employee, 'sanctum')->post('/api/v1/files/batch', [
            'files' => [UploadedFile::fake()->createWithContent('policy.txt', 'folder upload content')],
            'relative_paths' => ['Handbook/HR/policy.txt'],
            'folder_id' => $this->folder->id,
            'document_type' => 'Policy',
            'upload_type' => 'folder',
        ], ['Accept' => 'application/json']);

        $response->assertStatus(405);
        $this->assertDatabaseMissing('folders', ['parent_id' => $this->folder->id, 'name' => 'Handbook']);
    }

    public function test_prepare_upload_extracts_text_before_final_save_and_commit_stores_edits(): void
    {
        $prepare = $this->actingAs($this->employee, 'sanctum')->post('/api/v1/files/prepare', [
            'file' => UploadedFile::fake()->createWithContent('prepared.txt', 'prepared OCR text'),
            'folder_id' => $this->folder->id,
        ], ['Accept' => 'application/json']);

        $prepare->assertOk()
            ->assertJsonPath('ocr.status', 'completed')
            ->assertJsonPath('ocr.text', 'prepared OCR text');
        $this->assertDatabaseCount('files', 0);

        $commit = $this->actingAs($this->employee, 'sanctum')->post('/api/v1/files/commit', [
            'temp_upload_id' => $prepare->json('temp_upload_id'),
            'folder_id' => $this->folder->id,
            'name' => 'Prepared Final Document',
            'description' => 'Prepared description',
            'tags' => 'prepared,ocr',
            'document_number' => 'DOC-PREP-001',
            'classification' => 'internal',
            'status' => 'active',
            'remarks' => 'Reviewed before save',
            'ocr_text' => 'edited searchable OCR text',
        ], ['Accept' => 'application/json']);

        $commit->assertCreated()
            ->assertJsonPath('data.name', 'Prepared Final Document');

        $file = File::latest('id')->firstOrFail();
        $this->assertDatabaseHas('files_metadata', ['file_id' => $file->id, 'meta_key' => 'ocr_text', 'meta_value' => 'edited searchable OCR text']);
        $this->assertDatabaseHas('files_metadata', ['file_id' => $file->id, 'meta_key' => 'document_number', 'meta_value' => 'DOC-PREP-001']);
        $this->assertStringContainsString('edited searchable OCR text', SearchIndex::where('file_id', $file->id)->value('searchable_text'));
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

    public function test_employee_upload_is_saved_to_own_employee_folder(): void
    {
        $root = Folder::whereNull('parent_id')->where('name', 'A Hamson')->firstOrFail();
        $financeFolder = Folder::where('parent_id', $root->id)->where('name', 'Finance')->firstOrFail();
        $accountsFolder = Folder::where('parent_id', $financeFolder->id)->where('name', 'Accounts')->firstOrFail();
        $accountsOfficer = Employee::where('email', 'hamson.accounts.officer@dms.local')->firstOrFail();
        $employeeFolder = Folder::where('parent_id', $accountsFolder->id)->where('name', $accountsOfficer->name)->firstOrFail();

        $response = $this->actingAs($accountsOfficer, 'sanctum')->post('/api/v1/files', [
            'file' => UploadedFile::fake()->createWithContent('accounts-note.txt', 'accounts private content'),
            'folder_id' => $financeFolder->id,
            'name' => 'Accounts Note',
            'document_type' => 'Text',
        ], ['Accept' => 'application/json']);

        $response->assertCreated();
        $file = File::findOrFail($response->json('data.id'));
        $this->assertSame($employeeFolder->id, $file->folder_id);
    }

    public function test_zip_upload_is_no_longer_accepted_by_prepare_flow(): void
    {
        $this->actingAs($this->employee, 'sanctum')->post('/api/v1/files/prepare', [
            'file' => UploadedFile::fake()->createWithContent('documents.zip', 'not a real zip'),
            'folder_id' => $this->folder->id,
        ], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('file');
    }
    // UI-REDESIGN END
}
