<?php

namespace App\Services;

use App\Jobs\AutoIndexJob;
use App\Models\{ActivityLog, Employee, File};
use App\Support\UserDataScope;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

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
}
