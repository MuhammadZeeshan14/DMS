<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\File;
use App\Models\Folder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

class BackupManagementTest extends TestCase
{
    use RefreshDatabase;

    private Employee $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed();
        $this->admin = Employee::where('email', 'admin@dms.local')->firstOrFail();
    }

    // UI-REDESIGN START: backup and restore regression coverage
    public function test_admin_can_create_list_and_download_backup_package(): void
    {
        $folder = Folder::create([
            'name' => 'Backup Source',
            'visibility_scope' => 'all_org',
            'created_by' => $this->admin->id,
            'is_deleted' => false,
        ]);
        Storage::disk('local')->put('documents/backups/source.txt', 'backup contents');
        File::create([
            'folder_id' => $folder->id,
            'name' => 'source.txt',
            'file_path' => 'documents/backups/source.txt',
            'file_type' => 'text/plain',
            'document_type' => 'Report',
            'file_size' => 15,
            'checksum' => hash('sha256', 'backup contents'),
            'version' => 1,
            'virus_scan_status' => 'clean',
            'uploaded_by' => $this->admin->id,
            'is_deleted' => false,
        ]);

        $created = $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/v1/backups')
            ->assertCreated()
            ->assertJsonPath('message', 'Backup created.')
            ->json('data');

        Storage::disk('local')->assertExists('backups/' . $created['filename']);

        $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/v1/backups')
            ->assertOk()
            ->assertJsonFragment(['filename' => $created['filename']]);

        $this->actingAs($this->admin, 'sanctum')
            ->get("/api/v1/backups/{$created['filename']}/download")
            ->assertOk();

        $this->assertDatabaseHas('activity_logs', ['action' => 'backup_create']);
    }

    public function test_restore_endpoint_validates_backup_package_without_applying_by_default(): void
    {
        $created = $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/v1/backups')
            ->assertCreated()
            ->json('data');

        $path = Storage::disk('local')->path('backups/' . $created['filename']);
        $upload = new UploadedFile($path, $created['filename'], 'application/zip', null, true);

        $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/v1/backups/restore', ['backup' => $upload])
            ->assertOk()
            ->assertJsonPath('message', 'Backup verified.')
            ->assertJsonPath('data.valid', true)
            ->assertJsonPath('data.applied', false);

        $this->assertDatabaseHas('activity_logs', ['action' => 'backup_restore_verify']);
    }

    public function test_restore_apply_requires_confirmation_phrase(): void
    {
        $zipPath = sys_get_temp_dir() . '/dms_invalid_confirm_' . uniqid() . '.zip';
        $zip = new ZipArchive();
        $zip->open($zipPath, ZipArchive::CREATE);
        $zip->addFromString('manifest.json', json_encode(['format' => 'dms-backup-v1']));
        $zip->addFromString('database.json', json_encode(['tables' => []]));
        $zip->close();

        try {
            $upload = new UploadedFile($zipPath, 'backup.zip', 'application/zip', null, true);

            $this->actingAs($this->admin, 'sanctum')
                ->postJson('/api/v1/backups/restore', [
                    'backup' => $upload,
                    'apply_restore' => true,
                    'confirmation' => 'wrong',
                ])
                ->assertUnprocessable()
                ->assertJsonPath('message', 'Type RESTORE DATA to apply a backup.');
        } finally {
            @unlink($zipPath);
        }
    }

    public function test_backup_management_page_renders_for_admins(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.backups.index'))
            ->assertOk()
            ->assertSee('Backup &amp; restore', false)
            ->assertSee('Create backup package');
    }
    // UI-REDESIGN END
}
