<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\File;
use Illuminate\Http\UploadedFile;

class CheckInOutService
{
    /**
     * Check out a file — lock it for exclusive editing.
     */
    public function checkOut(File $file, int $employeeId): array
    {
        // FIXED: check the correct field name (checked_out_by, not is_checked_out)
        if ($file->checked_out_by && $file->checked_out_by !== $employeeId) {
            $when = $file->checked_out_at ? $file->checked_out_at->diffForHumans() : 'unknown time';
            return [
                'success' => false,
                'message' => "File is already checked out by another user since {$when}.",
            ];
        }

        $file->update([
            'checked_out_by' => $employeeId,
            'checked_out_at' => now(),
        ]);

        ActivityLog::record('checkout', $file, [
            'file_name' => $file->name,
            'version'   => $file->version,
        ]);

        return ['success' => true, 'message' => 'File checked out. You have exclusive edit access.'];
    }

    /**
     * Check in a file — upload the revised version and release the lock.
     */
    public function checkIn(File $file, UploadedFile $newFile, int $employeeId, array $metadata = []): File
    {
        if ($file->checked_out_by !== $employeeId) {
            abort(403, 'You do not hold the checkout for this file.');
        }

        $uploadService = app(FileUploadService::class);
        $result        = $uploadService->upload(
            uploadedFile: $newFile,
            data: array_merge([
                'folder_id'     => $file->folder_id,
                'name'          => $file->name,
                'document_type' => $file->document_type,
            ], $metadata),
            uploadedBy: $employeeId
        );

        // Release the checkout lock on the OLD file
        $file->update([
            'checked_out_by' => null,
            'checked_out_at' => null,
        ]);

        ActivityLog::record('checkin', $result['file'], [
            'previous_file_id' => $file->id,
            'new_version'      => $result['file']->version,
        ]);

        return $result['file'];
    }

    /**
     * Force-unlock a checkout (admin only).
     */
    public function forceUnlock(File $file, int $adminId): void
    {
        $originalHolder = $file->checked_out_by;

        $file->update([
            'checked_out_by' => null,
            'checked_out_at' => null,
        ]);

        ActivityLog::record('force_unlock', $file, [
            'was_held_by' => $originalHolder,
        ]);
    }

    /**
     * Rollback to a previous version.
     */
    public function rollback(File $targetVersion, int $employeeId): File
    {
        $latestFile = File::where('folder_id', $targetVersion->folder_id)
            ->where('name', $targetVersion->name)
            ->latest('version')
            ->firstOrFail();

        $rolled = File::create([
            'folder_id'          => $latestFile->folder_id,
            'name'               => $latestFile->name,
            'file_path'          => $targetVersion->file_path,
            'file_type'          => $targetVersion->file_type,
            'document_type'      => $targetVersion->document_type,
            'file_size'          => $targetVersion->file_size,
            'checksum'           => $targetVersion->checksum,
            'version'            => $latestFile->version + 1,
            'parent_file_id'     => $latestFile->id,
            'virus_scan_status'  => 'clean',
            'uploaded_by'        => $employeeId,
            'is_deleted'         => false,
        ]);

        $rolled->setMeta('rolled_back_from_version', $targetVersion->version);
        $rolled->setMeta('rollback_by', $employeeId);

        ActivityLog::record('version_rollback', $rolled, [
            'target_version' => $targetVersion->version,
            'new_version'    => $rolled->version,
        ]);

        return $rolled;
    }

    /**
     * Compare two versions of the same document (metadata + OCR/text snippet).
     */
    public function compare(File $versionA, File $versionB): array
    {
        $versionA->loadMissing(['uploadedBy', 'metadata']);
        $versionB->loadMissing(['uploadedBy', 'metadata']);

        if ($versionA->name !== $versionB->name || (int) $versionA->folder_id !== (int) $versionB->folder_id) {
            abort(422, 'Versions must belong to the same document.');
        }

        $fields = [
            'version'       => [$versionA->version, $versionB->version],
            'file_size'     => [$versionA->file_size, $versionB->file_size],
            'checksum'      => [$versionA->checksum, $versionB->checksum],
            'document_type' => [$versionA->document_type, $versionB->document_type],
            'file_type'     => [$versionA->file_type, $versionB->file_type],
            'uploaded_by'   => [$versionA->uploadedBy?->name, $versionB->uploadedBy?->name],
            'created_at'    => [
                optional($versionA->created_at)->toDateTimeString(),
                optional($versionB->created_at)->toDateTimeString(),
            ],
        ];

        $metaKeys = ['description', 'tags', 'confidentiality', 'file_id', 'ocr_engine', 'word_count'];
        $metaDiff = [];
        foreach ($metaKeys as $key) {
            $a = $versionA->getMeta($key);
            $b = $versionB->getMeta($key);
            if ($a !== $b) {
                $metaDiff[$key] = [$a, $b];
            }
        }

        $ocrA = (string) ($versionA->getMeta('ocr_text') ?? '');
        $ocrB = (string) ($versionB->getMeta('ocr_text') ?? '');
        $textChanged = $ocrA !== $ocrB;

        return [
            'version_a' => [
                'id'      => $versionA->id,
                'version' => $versionA->version,
                'name'    => $versionA->name,
            ],
            'version_b' => [
                'id'      => $versionB->id,
                'version' => $versionB->version,
                'name'    => $versionB->name,
            ],
            'fields'        => $fields,
            'metadata_diff' => $metaDiff,
            'text'          => [
                'changed'     => $textChanged,
                'a_preview'   => mb_substr($ocrA, 0, 1500),
                'b_preview'   => mb_substr($ocrB, 0, 1500),
                'a_length'    => mb_strlen($ocrA),
                'b_length'    => mb_strlen($ocrB),
            ],
            'identical' => empty($metaDiff) && !$textChanged && $versionA->checksum === $versionB->checksum,
        ];
    }
}
