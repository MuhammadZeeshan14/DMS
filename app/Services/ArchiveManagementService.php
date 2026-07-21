<?php

namespace App\Services;

use App\Jobs\AutoIndexJob;
use App\Models\{ActivityLog, Employee, File};
use App\Support\UserDataScope;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class ArchiveManagementService
{
    // UI-REDESIGN START: reversible document archive service
    public function archivedFor(Employee $employee, int $perPage = 20): LengthAwarePaginator
    {
        return UserDataScope::files($employee)
            ->latestVersions()
            ->with(['folder', 'uploadedBy', 'metadata'])
            ->whereHas('metadata', fn ($metadata) =>
                $metadata->where('meta_key', 'status')->where('meta_value', 'archived')
            )
            ->orderByDesc('updated_at')
            ->paginate($perPage);
    }

    public function archive(File $file, Employee $employee, ?string $reason = null): File
    {
        $previousStatus = $file->getMeta('status', 'active');
        if ($previousStatus !== 'archived') {
            $file->setMeta('previous_status', $previousStatus);
        }
        $file->setMeta('status', 'archived');
        $file->setMeta('archived_at', now()->toIso8601String());
        $file->setMeta('archived_by', (string) $employee->id);
        if ($reason) {
            $file->setMeta('archive_reason', $reason);
        }

        (new AutoIndexJob($file->fresh(['metadata', 'customFieldValues'])))->handle();
        ActivityLog::record('archive_document', $file, ['reason' => $reason]);

        return $file->fresh(['folder', 'uploadedBy', 'metadata']);
    }

    public function restore(File $file, Employee $employee): File
    {
        $restoredStatus = $file->getMeta('previous_status', 'active');
        if (!$restoredStatus || $restoredStatus === 'archived') {
            $restoredStatus = 'active';
        }

        $file->setMeta('status', $restoredStatus);
        $file->metadata()->whereIn('meta_key', ['archived_at', 'archived_by', 'archive_reason', 'previous_status'])->delete();

        (new AutoIndexJob($file->fresh(['metadata', 'customFieldValues'])))->handle();
        ActivityLog::record('restore_archived_document', $file, ['status' => $restoredStatus]);

        return $file->fresh(['folder', 'uploadedBy', 'metadata']);
    }
    // UI-REDESIGN END

    // UI-REDESIGN START: retention policy and legal hold governance
    public function retentionReviewFor(Employee $employee, int $perPage = 12): LengthAwarePaginator
    {
        return UserDataScope::files($employee)
            ->latestVersions()
            ->with(['folder', 'uploadedBy', 'metadata'])
            ->where(function ($query) {
                $query->whereHas('metadata', fn ($metadata) =>
                    $metadata->where('meta_key', 'retention_date')->whereDate('meta_value', '<=', now()->toDateString())
                )->orWhereHas('metadata', fn ($metadata) =>
                    $metadata->where('meta_key', 'expiry_date')->whereDate('meta_value', '<=', now()->toDateString())
                );
            })
            ->whereDoesntHave('metadata', fn ($metadata) =>
                $metadata->where('meta_key', 'status')->where('meta_value', 'archived')
            )
            ->orderBy('updated_at')
            ->paginate($perPage);
    }

    public function governanceSummary(Employee $employee): array
    {
        $base = UserDataScope::files($employee)->latestVersions();

        return [
            'archived' => (clone $base)->whereHas('metadata', fn ($metadata) =>
                $metadata->where('meta_key', 'status')->where('meta_value', 'archived')
            )->count(),
            'retention_due' => (clone $base)->whereHas('metadata', fn ($metadata) =>
                $metadata->where('meta_key', 'retention_date')->whereDate('meta_value', '<=', now()->toDateString())
            )->count(),
            'expired' => (clone $base)->whereHas('metadata', fn ($metadata) =>
                $metadata->where('meta_key', 'expiry_date')->whereDate('meta_value', '<=', now()->toDateString())
            )->count(),
            'legal_hold' => (clone $base)->whereHas('metadata', fn ($metadata) =>
                $metadata->where('meta_key', 'legal_hold')->where('meta_value', '1')
            )->count(),
        ];
    }

    public function setLegalHold(File $file, Employee $employee, bool $enabled, ?string $reason = null): File
    {
        if ($enabled) {
            $file->setMeta('legal_hold', '1');
            $file->setMeta('legal_hold_at', now()->toIso8601String());
            $file->setMeta('legal_hold_by', (string) $employee->id);
            if ($reason) {
                $file->setMeta('legal_hold_reason', $reason);
            }
            ActivityLog::record('apply_legal_hold', $file, ['reason' => $reason]);
        } else {
            $file->metadata()->whereIn('meta_key', ['legal_hold', 'legal_hold_at', 'legal_hold_by', 'legal_hold_reason'])->delete();
            ActivityLog::record('release_legal_hold', $file, ['reason' => $reason]);
        }

        (new AutoIndexJob($file->fresh(['metadata', 'customFieldValues'])))->handle();

        return $file->fresh(['folder', 'uploadedBy', 'metadata']);
    }

    public function autoArchiveDue(Employee $employee, ?string $reason = null): array
    {
        $files = UserDataScope::files($employee)
            ->latestVersions()
            ->with('metadata')
            ->where(function ($query) {
                $query->whereHas('metadata', fn ($metadata) =>
                    $metadata->where('meta_key', 'retention_date')->whereDate('meta_value', '<=', now()->toDateString())
                )->orWhereHas('metadata', fn ($metadata) =>
                    $metadata->where('meta_key', 'expiry_date')->whereDate('meta_value', '<=', now()->toDateString())
                );
            })
            ->whereDoesntHave('metadata', fn ($metadata) =>
                $metadata->where('meta_key', 'status')->where('meta_value', 'archived')
            )
            ->get();

        $archived = 0;
        $skippedLegalHold = 0;

        foreach ($files as $file) {
            if ($file->getMeta('legal_hold') === '1') {
                $skippedLegalHold++;
                continue;
            }

            $this->archive($file, $employee, $reason ?: 'Auto-archived by retention policy.');
            $archived++;
        }

        ActivityLog::record('auto_archive_retention_due', $employee, [
            'archived' => $archived,
            'skipped_legal_hold' => $skippedLegalHold,
        ]);

        return ['archived' => $archived, 'skipped_legal_hold' => $skippedLegalHold];
    }

    public function permanentlyDelete(File $file, Employee $employee): void
    {
        if ($file->getMeta('legal_hold') === '1') {
            throw new RuntimeException('This document is under legal hold and cannot be permanently deleted.');
        }

        if ($file->getMeta('status') !== 'archived') {
            throw new RuntimeException('Only archived documents can be permanently deleted.');
        }

        $name = $file->name;
        $path = $file->file_path;
        $disk = config('filesystems.default', 'local');

        ActivityLog::record('permanent_delete_document', $file, ['name' => $name]);

        if ($path && Storage::disk($disk)->exists($path)) {
            Storage::disk($disk)->delete($path);
        }

        $file->forceDelete();
    }

    public function isPastDate(?string $value): bool
    {
        if (!$value) {
            return false;
        }

        try {
            return now()->startOfDay()->greaterThanOrEqualTo(\Carbon\Carbon::parse($value)->startOfDay());
        } catch (\Throwable) {
            return false;
        }
    }
    // UI-REDESIGN END
}
