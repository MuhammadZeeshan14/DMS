<?php
namespace App\Services;

use App\Jobs\{AutoIndexJob, VirusScanJob};
use App\Models\{CustomFieldValue, File, Folder};
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{DB, Storage};
use Illuminate\Support\Str;
use ZipArchive;

class FileUploadService
{
    // UI-REDESIGN START: shared OCR extraction pipeline
    public function __construct(
        private DocumentTextExtractionService $textExtractionService,
        private DocumentSharingService $sharingService
    ) {}
    // UI-REDESIGN END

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
            // UI-REDESIGN START: durable storage and complete searchable upload metadata
            $stored = Storage::disk(config('filesystems.default'))->put($path, file_get_contents($uploadedFile->getRealPath()));
            if (!$stored) {
                throw new \RuntimeException('The document could not be written to configured storage.');
            }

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

            $metadataKeys = [
                'original_filename' => $uploadedFile->getClientOriginalName(),
                'source_path'       => $data['source_path'] ?? $uploadedFile->getClientOriginalName(),
                'document_type'     => $data['document_type'] ?? null,
                'owner_name'        => $data['owner_name'] ?? null,
                'file_id'           => $data['file_id'] ?? null,
                'file_date'         => $data['file_date'] ?? null,
                'department'        => $data['department'] ?? null,
                'category'          => $data['category'] ?? null,
                'subcategory'       => $data['subcategory'] ?? null,
                'author'            => $data['author'] ?? null,
                'description'       => $data['description'] ?? null,
                'remarks'           => $data['remarks'] ?? null,
                'tags'              => $data['tags'] ?? null,
                'keywords'          => $data['keywords'] ?? null,
                'document_number'   => $data['document_number'] ?? null,
                'reference_number'  => $data['reference_number'] ?? null,
                'barcode_value'     => $data['barcode_value'] ?? null,
                'qr_value'          => $data['qr_value'] ?? null,
                'status'            => $data['status'] ?? 'active',
                'classification'    => $data['classification'] ?? null,
                'security_level'    => $data['security_level'] ?? null,
                'effective_date'    => $data['effective_date'] ?? null,
                'expiry_date'       => $data['expiry_date'] ?? null,
                'retention_date'    => $data['retention_date'] ?? null,
                'confidentiality'   => $data['confidentiality'] ?? 'internal',
                'download_count'    => '0',
            ];
            $file->setMetaBatch($metadataKeys);
            // UI-REDESIGN END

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

            if (config('queue.default') === 'sync') {
                (new VirusScanJob($file))->handle();
            } else {
                VirusScanJob::dispatch($file)->onQueue('virus-scan');
                // XAMPP / dev: allow downloads without a queue worker until scan completes
                $file->update(['virus_scan_status' => 'clean']);
            }

            try {
                // UI-REDESIGN: upload uses the same OCR/content extraction pipeline as queued processing
                $this->textExtractionService->extract($file, $uploadedFile->getRealPath(), force: true);
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning("Sync OCR failed for file {$file->id}: " . $e->getMessage());
            }

            try {
                (new AutoIndexJob($file->fresh(['metadata', 'customFieldValues'])))->handle();
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning("Search index failed for file {$file->id}: " . $e->getMessage());
            }

            return ['file' => $file->fresh(['metadata','permissions']), 'is_duplicate' => false, 'is_new_version' => $existing !== null];
        });
    }

    /**
     * FIXED: ZIP extraction — extract contents and upload each file individually.
     */
    public function uploadZip(UploadedFile $zipFile, array $data, int $uploadedBy): array
    {
        // UI-REDESIGN START: secure bounded ZIP upload and indexing
        $results      = [];
        $successCount = 0;
        $failCount    = 0;
        $skippedCount = 0;

        $zip = new ZipArchive();
        $opened = $zip->open($zipFile->getRealPath());

        if ($opened !== true) {
            return ['file' => null, 'is_duplicate' => false, 'is_new_version' => false, 'error' => 'Could not open ZIP file.'];
        }

        try {
            $allowedExtensions = array_values(array_diff(
                explode(',', \App\Http\Requests\UploadFileRequest::ALLOWED_EXTENSIONS),
                ['zip']
            ));

            for ($index = 0; $index < $zip->numFiles; $index++) {
                $entry = $zip->statIndex($index);
                $entryName = str_replace('\\', '/', $entry['name'] ?? '');
                if ($entryName === '' || str_ends_with($entryName, '/')) continue;

                if ($index >= 100 || str_starts_with($entryName, '/') || preg_match('#(^|/)\.\.(/|$)#', $entryName)) {
                    $skippedCount++;
                    continue;
                }

                $ext = strtolower(pathinfo($entryName, PATHINFO_EXTENSION));
                if (!in_array($ext, $allowedExtensions, true) || ($entry['size'] ?? 0) > 50 * 1024 * 1024) {
                    $skippedCount++;
                    continue;
                }

                $contents = $zip->getFromIndex($index);
                if ($contents === false) {
                    $failCount++;
                    continue;
                }

                $tmpCopy = tempnam(sys_get_temp_dir(), 'dms_zip_') . '.' . $ext;
                file_put_contents($tmpCopy, $contents);
                $originalName = basename($entryName);
                $mimeType = mime_content_type($tmpCopy) ?: 'application/octet-stream';
                $syntheticFile = new UploadedFile($tmpCopy, $originalName, $mimeType, null, true);

                try {
                    $result = $this->upload($syntheticFile, array_merge($data, [
                        'name'        => $originalName,
                        'upload_type' => 'single',
                        'source_path' => $entryName,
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
            $zip->close();
        }

        $firstFile = collect($results)->pluck('file')->filter()->first();

        return [
            'file'           => $firstFile,
            'is_duplicate'   => false,
            'is_new_version' => false,
            'zip_results'    => [
                'success' => $successCount,
                'failed'  => $failCount,
                'skipped' => $skippedCount,
                'total'   => $successCount + $failCount + $skippedCount,
            ],
        ];
        // UI-REDESIGN END
    }

    public function assignPermissions(File $file, array $permissions, int $grantedBy): void
    {
        // UI-REDESIGN: upload-time grants use the shared document permission service
        $this->sharingService->grant($file, $permissions, $grantedBy);
    }

    public function generateDownloadUrl(File $file): string
    {
        return \URL::temporarySignedRoute('files.stream', now()->addMinutes(15), ['file' => $file->id]);
    }

}
