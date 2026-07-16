<?php
namespace App\Services;

use App\Jobs\{AutoIndexJob, MetadataExtractorJob, VirusScanJob};
use App\Services\AI\AiEnrichmentDispatcher;
use App\Services\Approval\DocumentApprovalService;
use App\Services\OCR\OcrService;
use App\Models\{CustomFieldValue, DocumentPermission, Employee, File, Folder};
use App\Support\UploadedDocumentRules;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{DB, Storage};
use Illuminate\Support\Str;
use ZipArchive;

class FileUploadService
{
    public function __construct(
        private DocumentApprovalService $approvalService,
        private OcrService $ocrService,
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
        $duplicate = File::notDeleted()
                         ->where('checksum', $checksum)
                         ->where('folder_id', $data['folder_id'])
                         ->first();

        if ($duplicate) return ['file' => $duplicate, 'is_duplicate' => true, 'is_new_version' => false];

        $existing = File::notDeleted()
                        ->where('folder_id', $data['folder_id'])
                        ->where('name', $data['name'])
                        ->latest('version')
                        ->first();

        return DB::transaction(function () use ($uploadedFile, $data, $uploadedBy, $checksum, $existing) {
            $folder = Folder::findOrFail($data['folder_id']);
            [$ext, $mime] = UploadedDocumentRules::resolveStoredType($uploadedFile);
            $path   = sprintf('documents/%s/%s.%s', $folder->id, Str::uuid(), $ext);
            Storage::disk(config('filesystems.default'))->put($path, file_get_contents($uploadedFile->getRealPath()));

            $file = File::create([
                'folder_id'          => $data['folder_id'],
                'name'               => $data['name'],
                'file_path'          => $path,
                'file_type'          => $mime,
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
                'owner_name'        => $data['owner_name'] ?? null,
                'file_id'           => $data['file_id'] ?? null,
                'file_date'         => $data['file_date'] ?? null,
                'barcode_value'     => $data['barcode_value'] ?? null,
                'reference_number'  => $data['reference_number'] ?? null,
                'remarks'           => $data['remarks'] ?? null,
            ]);

            // Persist custom_* fields (link to definitions when present)
            $docType = $data['document_type'] ?? null;
            foreach ($data as $key => $value) {
                if (!str_starts_with((string) $key, 'custom_') || $value === null || $value === '') {
                    continue;
                }
                $fieldKey = substr($key, 7);
                $def = $docType
                    ? \App\Models\CustomFieldDefinition::query()
                        ->where('document_type', $docType)
                        ->where('field_name', $fieldKey)
                        ->where('is_active', true)
                        ->first()
                    : null;

                CustomFieldValue::updateOrCreate(
                    $def
                        ? ['file_id' => $file->id, 'custom_field_definition_id' => $def->id]
                        : ['file_id' => $file->id, 'field_key' => $fieldKey],
                    [
                        'field_key'                  => $fieldKey,
                        'field_value'                => $value,
                        'value'                      => $value,
                        'custom_field_definition_id' => $def?->id,
                    ]
                );
            }

            if (!empty($data['permissions'])) {
                $grantor = Employee::find($uploadedBy);
                $this->assignPermissions($file, $data['permissions'], $uploadedBy, $grantor);
            }

            $uploader = Employee::find($uploadedBy);
            $status   = $this->approvalService->initialStatus($uploader, $data);
            $file->update(['approval_status' => $status]);
            if ($uploader) {
                $this->approvalService->recordSubmission($file->fresh(), $uploader);
            }

            try {
                $this->extractTextSync($file, $uploadedFile);
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning("Sync OCR failed for file {$file->id}: " . $e->getMessage());
            }

            if (config('queue.default') === 'sync') {
                (new VirusScanJob($file))->handle();
            } else {
                // Keep pending until the worker finishes — do not optimistically mark clean.
                VirusScanJob::dispatch($file)->onQueue('virus-scan');
            }

            if ($status === 'published') {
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
            }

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
            $this->assertSafeZipEntries($zip, $tmpDir);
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

    public function assignPermissions(File $file, array $permissions, int $grantedBy, ?Employee $grantedByEmployee = null): void
    {
        if ($grantedByEmployee) {
            $ids = array_map(fn ($p) => (int) ($p['employee_id'] ?? 0), $permissions);
            \App\Support\EmployeeScope::assertShareableEmployeeIds($grantedByEmployee, $ids);
        }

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
        $this->ocrService->process($file, $uploadedFile->getRealPath());
    }

    private function assertSafeZipEntries(ZipArchive $zip, string $tmpDir): void
    {
        $tmpReal = realpath($tmpDir);
        if ($tmpReal === false) {
            throw new \RuntimeException('Could not prepare ZIP extraction directory.');
        }

        $maxEntries = 500;
        if ($zip->numFiles > $maxEntries) {
            throw new \RuntimeException("ZIP contains too many files (max {$maxEntries}).");
        }

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entry = $zip->getNameIndex($i);
            if ($entry === false) {
                continue;
            }

            if (str_contains($entry, '..') || str_starts_with($entry, '/') || str_starts_with($entry, '\\')) {
                throw new \RuntimeException('ZIP contains unsafe paths.');
            }

            $dest = $tmpReal . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $entry);
            $parent = realpath(dirname($dest));
            if ($parent === false || ! str_starts_with($parent, $tmpReal)) {
                throw new \RuntimeException('ZIP path traversal detected.');
            }
        }
    }

}
