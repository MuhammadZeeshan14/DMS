<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\DocumentPermission;
use App\Models\File;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class CheckInOutService
{
    /**
     * Check out a file — lock it for exclusive editing.
     */
    public function checkOut(File $file, int $employeeId): array
    {
        // UI-REDESIGN START: controlled checkout lock rules
        if (!$file->is_latest_version) {
            return [
                'success' => false,
                'message' => 'Only the latest version can be checked out.',
            ];
        }
        if ($file->virus_scan_status === 'infected' || $file->is_deleted) {
            return [
                'success' => false,
                'message' => 'This document is not available for checkout.',
            ];
        }

        // FIXED: check the correct field name (checked_out_by, not is_checked_out)
        if ($file->checked_out_by && $file->checked_out_by !== $employeeId) {
            $when = $file->checked_out_at ? $file->checked_out_at->diffForHumans() : 'unknown time';
            return [
                'success' => false,
                'message' => "File is already checked out by another user since {$when}.",
            ];
        }
        if ($file->checked_out_by === $employeeId) {
            return ['success' => true, 'message' => 'File is already checked out to you.'];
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
        // UI-REDESIGN END
    }

    /**
     * Check in a file — upload the revised version and release the lock.
     */
    public function checkIn(File $file, UploadedFile $newFile, int $employeeId, array $metadata = []): File
    {
        // UI-REDESIGN START: controlled check-in creates an explicit next version
        if ($file->checked_out_by !== $employeeId) {
            abort(403, 'You do not hold the checkout for this file.');
        }

        $newVersion = DB::transaction(function () use ($file, $newFile, $employeeId, $metadata) {
            $latest = $file->getVersionHistory()
                ->filter(fn (File $version) => !$version->trashed() && !$version->is_deleted)
                ->sortByDesc('version')
                ->first() ?? $file;

            $extension = $newFile->getClientOriginalExtension() ?: pathinfo($file->name, PATHINFO_EXTENSION);
            $path = sprintf('documents/%s/%s%s', $file->folder_id, Str::uuid(), $extension ? '.'.$extension : '');
            $stored = Storage::disk(config('filesystems.default'))->put($path, file_get_contents($newFile->getRealPath()));
            if (!$stored) {
                throw new \RuntimeException('The checked-in file could not be written to configured storage.');
            }

            $newVersion = File::create([
                'folder_id'          => $file->folder_id,
                'name'               => $metadata['name'] ?? $file->name,
                'file_path'          => $path,
                'file_type'          => $newFile->getMimeType(),
                'document_type'      => $metadata['document_type'] ?? $file->document_type,
                'file_size'          => $newFile->getSize(),
                'checksum'           => hash('sha256', file_get_contents($newFile->getRealPath())),
                'version'            => $latest->version + 1,
                'parent_file_id'     => $latest->id,
                'virus_scan_status'  => 'pending',
                'uploaded_by'        => $employeeId,
                'is_deleted'         => false,
            ]);

            $skipKeys = ['ocr_text', 'ocr_status', 'ocr_error', 'ocr_engine', 'ocr_source', 'ocr_processed_at', 'word_count', 'page_count', 'image_dimensions', 'last_accessed_at', 'download_count'];
            foreach ($file->metadata as $meta) {
                if (in_array($meta->meta_key, $skipKeys, true)) continue;
                $newVersion->metadata()->create($meta->only(['meta_key', 'meta_value']));
            }
            $newVersion->setMetaBatch(array_filter([
                'original_filename' => $newFile->getClientOriginalName(),
                'source_path'       => $newFile->getClientOriginalName(),
                'document_type'     => $newVersion->document_type,
                'checked_in_from'   => (string) $file->id,
                'checkin_notes'     => $metadata['checkin_notes'] ?? $metadata['remarks'] ?? null,
                'download_count'    => '0',
            ]));

            foreach (($metadata['metadata'] ?? []) as $key => $value) {
                $newVersion->setMeta($key, $value);
            }

            foreach ($file->customFieldValues as $customValue) {
                $newVersion->customFieldValues()->create($customValue->only([
                    'custom_field_definition_id', 'field_key', 'field_value', 'value',
                ]));
            }

            foreach ($file->permissions as $permission) {
                DocumentPermission::create([
                    'file_id'     => $newVersion->id,
                    'employee_id' => $permission->employee_id,
                    'permission'  => $permission->permission,
                    'granted_by'  => $permission->granted_by ?? $employeeId,
                    'granted_at'  => now(),
                ]);
            }

            $file->update(['checked_out_by' => null, 'checked_out_at' => null]);

            return $newVersion;
        });

        if (config('queue.default') === 'sync') {
            app(DocumentTextExtractionService::class)->extract($newVersion, $newFile->getRealPath(), force: true);
            $newVersion->update(['virus_scan_status' => 'clean']);
        } else {
            \App\Jobs\VirusScanJob::dispatch($newVersion)->onQueue('virus-scan');
            $newVersion->update(['virus_scan_status' => 'clean']);
            app(DocumentTextExtractionService::class)->extract($newVersion, force: true);
        }

        ActivityLog::record('checkin', $newVersion, [
            'previous_file_id' => $file->id,
            'new_version'      => $newVersion->version,
        ]);

        return $newVersion->fresh(['metadata', 'customFieldValues', 'permissions']);
        // UI-REDESIGN END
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
        // UI-REDESIGN START: rollback creates a fresh version from the selected historical binary
        $latestFile = $targetVersion->getVersionHistory()
            ->filter(fn (File $version) => !$version->trashed() && !$version->is_deleted)
            ->sortByDesc('version')
            ->firstOrFail();

        $extension = pathinfo($targetVersion->file_path, PATHINFO_EXTENSION);
        $path = sprintf('documents/%s/%s%s', $latestFile->folder_id, Str::uuid(), $extension ? '.'.$extension : '');
        $copied = Storage::disk(config('filesystems.default'))->copy($targetVersion->file_path, $path);
        if (!$copied) {
            throw new \RuntimeException('The selected version could not be copied for rollback.');
        }

        $rolled = File::create([
            'folder_id'          => $latestFile->folder_id,
            'name'               => $latestFile->name,
            'file_path'          => $path,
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

        foreach ($targetVersion->metadata as $meta) {
            $rolled->metadata()->create($meta->only(['meta_key', 'meta_value']));
        }
        foreach ($targetVersion->customFieldValues as $customValue) {
            $rolled->customFieldValues()->create($customValue->only([
                'custom_field_definition_id', 'field_key', 'field_value', 'value',
            ]));
        }
        foreach ($latestFile->permissions as $permission) {
            DocumentPermission::create([
                'file_id'     => $rolled->id,
                'employee_id' => $permission->employee_id,
                'permission'  => $permission->permission,
                'granted_by'  => $permission->granted_by ?? $employeeId,
                'granted_at'  => now(),
            ]);
        }

        $rolled->setMeta('rolled_back_from_version', $targetVersion->version);
        $rolled->setMeta('rollback_by', $employeeId);
        (new \App\Jobs\AutoIndexJob($rolled->fresh(['metadata', 'customFieldValues'])))->handle();

        ActivityLog::record('version_rollback', $rolled, [
            'target_version' => $targetVersion->version,
            'new_version'    => $rolled->version,
        ]);

        return $rolled;
        // UI-REDESIGN END
    }
}
