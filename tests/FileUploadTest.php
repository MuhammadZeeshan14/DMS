<?php

namespace Tests\Feature;

use App\Jobs\MetadataExtractorJob;
use App\Jobs\VirusScanJob;
use App\Models\Employee;
use App\Models\File;
use App\Models\Folder;
use App\Models\Permission;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class FileUploadTest extends TestCase
{
    use RefreshDatabase;

    private Employee $employee;
    private Folder $folder;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Queue::fake();

        // Create base hierarchy
        $this->employee = Employee::factory()
            ->withPermissions(['upload_files', 'view_files', 'download_files'])
            ->create();

        $this->folder = Folder::factory()->create([
            'created_by' => $this->employee->id,
        ]);
    }

    /** @test */
    public function employee_can_upload_a_file(): void
    {
        $file = UploadedFile::fake()->create('report.pdf', 1024, 'application/pdf');

        $response = $this->actingAs($this->employee, 'sanctum')
            ->postJson('/api/v1/files', [
                'file'          => $file,
                'folder_id'     => $this->folder->id,
                'name'          => 'Q3 Report',
                'document_type' => 'Report',
                'permissions'   => [
                    ['employee_id' => $this->employee->id, 'permission' => 'admin'],
                ],
            ]);

        $response->assertStatus(201)
                 ->assertJsonStructure(['data' => ['id', 'name', 'version', 'virus_scan_status']])
                 ->assertJsonPath('data.version', 1)
                 ->assertJsonPath('data.virus_scan_status', 'pending')
                 ->assertJsonPath('is_duplicate', false);

        // file_path must NEVER appear in response
        $response->assertJsonMissing(['file_path']);

        // File stored on disk
        Storage::disk('local')->assertExists(
            File::latest()->first()->file_path  // accessed via model, not API
        );

        // Both jobs dispatched
        Queue::assertPushed(VirusScanJob::class);
        Queue::assertNotPushed(MetadataExtractorJob::class); // dispatched by VirusScanJob after scan
    }

    /** @test */
    public function duplicate_file_returns_existing_record(): void
    {
        $file = UploadedFile::fake()->createWithContent('doc.pdf', 'same-content-always');

        $payload = [
            'file'          => $file,
            'folder_id'     => $this->folder->id,
            'name'          => 'My Doc',
            'document_type' => 'Policy',
        ];

        // First upload
        $this->actingAs($this->employee, 'sanctum')->postJson('/api/v1/files', $payload);
        $firstId = File::latest()->first()->id;

        // Second upload — same content
        $file2    = UploadedFile::fake()->createWithContent('doc.pdf', 'same-content-always');
        $response = $this->actingAs($this->employee, 'sanctum')
            ->postJson('/api/v1/files', array_merge($payload, ['file' => $file2]));

        $response->assertStatus(200)
                 ->assertJsonPath('is_duplicate', true)
                 ->assertJsonPath('data.id', $firstId);

        // Still only one file record
        $this->assertDatabaseCount('files', 1);
    }

    /** @test */
    public function uploading_same_filename_creates_new_version(): void
    {
        $payload = [
            'folder_id'     => $this->folder->id,
            'name'          => 'Policy.pdf',
            'document_type' => 'Policy',
        ];

        // Version 1
        $this->actingAs($this->employee, 'sanctum')
            ->postJson('/api/v1/files', array_merge($payload, [
                'file' => UploadedFile::fake()->createWithContent('Policy.pdf', 'v1-content'),
            ]));

        $v1 = File::latest()->first();

        // Version 2 — different content, same name
        $response = $this->actingAs($this->employee, 'sanctum')
            ->postJson('/api/v1/files', array_merge($payload, [
                'file' => UploadedFile::fake()->createWithContent('Policy.pdf', 'v2-content-different'),
            ]));

        $response->assertStatus(201)
                 ->assertJsonPath('is_new_version', true)
                 ->assertJsonPath('data.version', 2);

        $v2 = File::latest()->first();
        $this->assertEquals($v1->id, $v2->parent_file_id);
        $this->assertDatabaseCount('files', 2);
    }

    /** @test */
    public function employee_without_permission_cannot_upload(): void
    {
        $noPermEmployee = Employee::factory()->create(); // no permissions

        $response = $this->actingAs($noPermEmployee, 'sanctum')
            ->postJson('/api/v1/files', [
                'file'          => UploadedFile::fake()->create('test.pdf'),
                'folder_id'     => $this->folder->id,
                'name'          => 'Test',
                'document_type' => 'Policy',
            ]);

        $response->assertStatus(403);
    }

    /** @test */
    public function file_path_is_never_exposed_in_api(): void
    {
        $file = UploadedFile::fake()->create('secret.pdf');

        $response = $this->actingAs($this->employee, 'sanctum')
            ->postJson('/api/v1/files', [
                'file'          => $file,
                'folder_id'     => $this->folder->id,
                'name'          => 'Secret Doc',
                'document_type' => 'Contract',
            ]);

        $response->assertStatus(201);

        // file_path must not appear anywhere in the response
        $this->assertStringNotContainsString('file_path', $response->content());
        $this->assertStringNotContainsString('documents/', $response->content());
    }

    /** @test */
    public function metadata_is_written_after_upload(): void
    {
        $this->actingAs($this->employee, 'sanctum')
            ->postJson('/api/v1/files', [
                'file'            => UploadedFile::fake()->create('doc.pdf'),
                'folder_id'       => $this->folder->id,
                'name'            => 'Doc',
                'document_type'   => 'Contract',
                'description'     => 'NDA agreement',
                'tags'            => 'legal,nda,2024',
                'confidentiality' => 'confidential',
            ]);

        $fileId = File::latest()->first()->id;

        $this->assertDatabaseHas('files_metadata', ['file_id' => $fileId, 'meta_key' => 'description',     'meta_value' => 'NDA agreement']);
        $this->assertDatabaseHas('files_metadata', ['file_id' => $fileId, 'meta_key' => 'tags',            'meta_value' => 'legal,nda,2024']);
        $this->assertDatabaseHas('files_metadata', ['file_id' => $fileId, 'meta_key' => 'confidentiality', 'meta_value' => 'confidential']);
        $this->assertDatabaseHas('files_metadata', ['file_id' => $fileId, 'meta_key' => 'original_filename']);
    }

    /** @test */
    public function download_returns_signed_url_not_file_path(): void
    {
        $file = File::factory()->create([
            'folder_id'         => $this->folder->id,
            'uploaded_by'       => $this->employee->id,
            'virus_scan_status' => 'clean',
        ]);

        \App\Models\DocumentPermission::create([
            'file_id'     => $file->id,
            'employee_id' => $this->employee->id,
            'permission'  => 'download',
            'granted_by'  => $this->employee->id,
            'granted_at'  => now(),
        ]);

        $response = $this->actingAs($this->employee, 'sanctum')
            ->getJson("/api/v1/files/{$file->id}/download");

        $response->assertStatus(200)
                 ->assertJsonStructure(['download_url', 'expires_in'])
                 ->assertJsonPath('expires_in', '15 minutes');

        // download_url must be a signed route, never a raw path
        $this->assertStringContainsString('signature=', $response->json('download_url'));
        $this->assertStringNotContainsString($file->file_path, $response->json('download_url'));
    }
}
