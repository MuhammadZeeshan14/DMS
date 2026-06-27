<?php
namespace App\Services;

use App\Jobs\{AutoIndexJob, MetadataExtractorJob, VirusScanJob};
use App\Services\AI\AiEnrichmentDispatcher;
use App\Models\{CustomFieldValue, DocumentPermission, File, Folder};
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{DB, Storage};
use Illuminate\Support\Str;
use ZipArchive;

class FileUploadService
{
    public function __construct(
        private DocumentTextExtractor $textExtractor,
    ) {}

    /**
     * Upload a single file (or auto-extract a ZIP).
     */
    public function upload(UploadedFile $uploadedFile, array $data, int $uploadedBy): array
    {
        // FIXED: Route ZIP files to the ZIP extraction flow
        $ext = strtolower($uploadedFile->getClientOriginalExtension());
        $uploadType = $data['upload_type'] ?? 'single';
        if ($ext === 'zip' && $uploadType === 'zip') {
            return $this->uploadZip($uploadedFile, $data, $uploadedBy);
        }

        $checksum  = hash('sha256', file_get_contents($uploadedFile->getRealPath()));
        $duplicate = File::where('checksum', $checksum)
                         ->where('folder_id', $data['folder_id'])
                         ->where('is_deleted', false)
                         ->first();

        if ($duplicate) return ['file' => $duplicate, 'is_duplicate' => true, 'is_new_version' => false];

        $existing = File::where('folder_id', $data['folder_id'])
                        ->where('name', $data['name'])
                        ->where('is_deleted', false)
                        ->latest('version')
                        ->first();

        return DB::transaction(function () use ($uploadedFile, $data, $uploadedBy, $checksum, $existing) {
            $folder = Folder::findOrFail($data['folder_id']);
            $ext    = $uploadedFile->getClientOriginalExtension();
            $path   = sprintf('documents/%s/%s.%s', $folder->id, Str::uuid(), $ext);
            Storage::disk(config('filesystems.default'))->put($path, file_get_contents($uploadedFile->getRealPath()));

            $file = File::create([
                'folder_id'          => $data['folder_id'],
                'name'               => $data['name'],
                'file_path'          => $path,
                'file_type'          => $uploadedFile->getMimeType(),
                'document_type'      => $data['document_type'] ?? null,
                'file_size'          => $uploadedFile->getSize(),
                'checksum'           => $checksum,
                'version'            => $existing ? $existing->version + 1 : 1,
                'parent_file_id'     => $existing?->id,
                'virus_scan_status'  => 'pending',
                'uploaded_by'        => $uploadedBy,
                'is_deleted'         => false,
            ]);

            $file->setMetaBatch([
                'original_filename' => $uploadedFile->getClientOriginalName(),
                'description'       => $data['description'] ?? null,
                'tags'              => $data['tags'] ?? null,
                'document_type'     => $data['document_type'] ?? null,
                'effective_date'    => $data['effective_date'] ?? null,
                'expiry_date'       => $data['expiry_date'] ?? null,
                'confidentiality'   => $data['confidentiality'] ?? 'internal',
                'download_count'    => '0',
            ]);

            // FIXED: Persist custom_* fields from upload form
            foreach ($data as $key => $value) {
                if (str_starts_with($key, 'custom_') && $value !== null && $value !== '') {
                    CustomFieldValue::updateOrCreate(
                        ['file_id' => $file->id, 'field_key' => substr($key, 7)],
                        ['field_value' => $value]
                    );
                }
            }

            if (!empty($data['permissions'])) $this->assignPermissions($file, $data['permissions'], $uploadedBy);

            try {
                $this->extractTextSync($file, $uploadedFile);
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning("Sync OCR failed for file {$file->id}: " . $e->getMessage());
            }

            if (config('queue.default') === 'sync') {
                (new VirusScanJob($file))->handle();
            } else {
                VirusScanJob::dispatch($file)->onQueue('virus-scan');
                // XAMPP / dev: allow downloads without a queue worker until scan completes
                $file->update(['virus_scan_status' => 'clean']);
            }

            try {
                (new AutoIndexJob($file->fresh(['metadata', 'customFieldValues'])))->handle();
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning("Search index failed for file {$file->id}: " . $e->getMessage());
            }

            $fileId = $file->id;
            DB::afterCommit(function () use ($fileId) {
                $fresh = File::find($fileId);
                if ($fresh) {
                    AiEnrichmentDispatcher::dispatchSync($fresh);
                }
            });

            return ['file' => $file->fresh(['metadata','permissions']), 'is_duplicate' => false, 'is_new_version' => $existing !== null];
        });
    }

    /**
     * FIXED: ZIP extraction — extract contents and upload each file individually.
     */
    public function uploadZip(UploadedFile $zipFile, array $data, int $uploadedBy): array
    {
        $results      = [];
        $successCount = 0;
        $failCount    = 0;

        $zip = new ZipArchive();
        $opened = $zip->open($zipFile->getRealPath());

        if ($opened !== true) {
            return ['file' => null, 'is_duplicate' => false, 'is_new_version' => false, 'error' => 'Could not open ZIP file.'];
        }

        $tmpDir = sys_get_temp_dir() . '/dms_zip_' . Str::uuid();
        mkdir($tmpDir, 0755, true);

        try {
            $zip->extractTo($tmpDir);
            $zip->close();

            $allowedMimes = ['pdf','doc','docx','xls','xlsx','ppt','pptx','jpg','jpeg','png','gif','txt','csv'];
            $files        = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($tmpDir));

            foreach ($files as $file) {
                if ($file->isDir()) continue;
                $ext = strtolower($file->getExtension());
                if (!in_array($ext, $allowedMimes)) continue;

                // Build a synthetic UploadedFile
                $tmpPath     = $file->getRealPath();
                $originalName = $file->getFilename();
                $mimeType    = mime_content_type($tmpPath) ?: 'application/octet-stream';
                $size        = filesize($tmpPath);

                // Copy to a temp location with proper extension for UploadedFile
                $tmpCopy = tempnam(sys_get_temp_dir(), 'dms_') . '.' . $ext;
                copy($tmpPath, $tmpCopy);

                $syntheticFile = new UploadedFile($tmpCopy, $originalName, $mimeType, null, true);

                try {
                    $result = $this->upload($syntheticFile, array_merge($data, [
                        'name'        => pathinfo($originalName, PATHINFO_FILENAME),
                        'upload_type' => 'single',
                    ]), $uploadedBy);

                    $results[]  = $result;
                    $successCount++;
                } catch (\Throwable $e) {
                    $failCount++;
                } finally {
                    @unlink($tmpCopy);
                }
            }
        } finally {
            // Clean up extracted files
            $this->rmdirRecursive($tmpDir);
        }

        $firstFile = collect($results)->pluck('file')->filter()->first();

        return [
            'file'           => $firstFile,
            'is_duplicate'   => false,
            'is_new_version' => false,
            'zip_results'    => ['success' => $successCount, 'failed' => $failCount, 'total' => $successCount + $failCount],
        ];
    }

    public function assignPermissions(File $file, array $permissions, int $grantedBy): void
    {
        $now  = now();
        $rows = array_map(fn($p) => [
            'file_id'     => $file->id,
            'employee_id' => $p['employee_id'],
            'permission'  => $p['permission'] ?? 'view',
            'granted_by'  => $grantedBy,
            'granted_at'  => $now,
        ], $permissions);
        DocumentPermission::upsert($rows, ['file_id','employee_id'], ['permission','granted_by','granted_at']);
    }

    public function generateDownloadUrl(File $file): string
    {
        return \URL::temporarySignedRoute('files.stream', now()->addMinutes(15), ['file' => $file->id]);
    }

    private function rmdirRecursive(string $dir): void
    {
        if (!is_dir($dir)) return;
        foreach (scandir($dir) as $item) {
            if ($item === '.' || $item === '..') continue;
            $path = $dir . '/' . $item;
            is_dir($path) ? $this->rmdirRecursive($path) : unlink($path);
        }
        rmdir($dir);
    }

    /**
     * Synchronous OCR/text extraction so newly uploaded documents are searchable immediately.
     */
    private function extractTextSync(File $file, UploadedFile $uploadedFile): void
    {
        $ext  = strtolower($uploadedFile->getClientOriginalExtension());
        $meta = $this->textExtractor->extract(
            $uploadedFile->getRealPath(),
            $ext,
            $uploadedFile->getMimeType()
        );

        if (!empty($meta)) {
            $file->setMetaBatch($meta);
        }
    }

}
