<?php

namespace App\Services;

use App\Jobs\AutoIndexJob;
use App\Models\{ActivityLog, DocumentApproval, Employee, File};
use App\Support\UserDataScope;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class DocumentApprovalService
{
    public function __construct(private NotificationService $notifications) {}

    // UI-REDESIGN START: document approval workflow service
    public function pendingFor(Employee $employee): Collection
    {
        $query = DocumentApproval::query()
            ->with(['file.folder', 'file.uploadedBy', 'requester', 'assignee'])
            ->where('status', 'pending')
            ->latest('requested_at');

        if (!$employee->isAdmin()) {
            $query->where(function ($inner) use ($employee) {
                $inner->where('assigned_to', $employee->id)
                    ->orWhereNull('assigned_to');
            })->whereIn('file_id', UserDataScope::files($employee)->select('files.id'));
        }

        return $query->get();
    }

    public function submit(File $file, Employee $requester, ?int $assignedTo = null, ?string $comments = null): DocumentApproval
    {
        return DB::transaction(function () use ($file, $requester, $assignedTo, $comments) {
            $file->approvals()->where('status', 'pending')->update([
                'status' => 'cancelled',
                'decided_by' => $requester->id,
                'decided_at' => now(),
                'decision_notes' => 'Superseded by a new approval request.',
            ]);

            $approval = $file->approvals()->create([
                'requested_by' => $requester->id,
                'assigned_to' => $assignedTo,
                'status' => 'pending',
                'comments' => $comments,
                'requested_at' => now(),
            ]);

            $file->setMeta('status', 'pending_approval');
            (new AutoIndexJob($file->fresh(['metadata', 'customFieldValues'])))->handle();
            ActivityLog::record('submit_approval', $file, [
                'approval_id' => $approval->id,
                'assigned_to' => $assignedTo,
            ]);

            // UI-REDESIGN START: approval workflow notifications
            $reviewers = $assignedTo
                ? Employee::whereKey($assignedTo)->get()
                : Employee::active()->whereHas('permissions', fn ($permission) => $permission->where('permission_name', 'approve_files'))->get();
            $this->notifications->createForMany(
                $reviewers,
                'approval_requested',
                'Document approval requested',
                "{$file->name} was submitted for review by {$requester->name}.",
                route('files.show', $file->id),
                ['file_id' => $file->id, 'approval_id' => $approval->id],
                $requester->id
            );
            // UI-REDESIGN END

            return $approval->load(['file.folder', 'file.uploadedBy', 'requester', 'assignee']);
        });
    }

    public function approve(DocumentApproval $approval, Employee $reviewer, ?string $notes = null): DocumentApproval
    {
        return $this->decide($approval, $reviewer, 'approved', $notes);
    }

    public function reject(DocumentApproval $approval, Employee $reviewer, ?string $notes = null): DocumentApproval
    {
        return $this->decide($approval, $reviewer, 'rejected', $notes);
    }

    private function decide(DocumentApproval $approval, Employee $reviewer, string $status, ?string $notes): DocumentApproval
    {
        if ($approval->status !== 'pending') {
            throw new \RuntimeException('This approval request has already been decided.');
        }

        return DB::transaction(function () use ($approval, $reviewer, $status, $notes) {
            $approval->update([
                'status' => $status,
                'decision_notes' => $notes,
                'decided_by' => $reviewer->id,
                'decided_at' => now(),
            ]);

            $file = $approval->file()->with(['metadata', 'customFieldValues'])->firstOrFail();
            $file->setMeta('status', $status);
            (new AutoIndexJob($file->fresh(['metadata', 'customFieldValues'])))->handle();
            ActivityLog::record($status === 'approved' ? 'approve_document' : 'reject_document', $file, [
                'approval_id' => $approval->id,
                'notes' => $notes,
            ]);

            // UI-REDESIGN START: approval decision notifications
            $this->notifications->createFor(
                $approval->requested_by,
                'approval_decided',
                $status === 'approved' ? 'Document approved' : 'Document rejected',
                "{$file->name} was {$status} by {$reviewer->name}.",
                route('files.show', $file->id),
                ['file_id' => $file->id, 'approval_id' => $approval->id, 'status' => $status]
            );
            // UI-REDESIGN END

            return $approval->fresh(['file.folder', 'file.uploadedBy', 'requester', 'assignee', 'decisionMaker']);
        });
    }
    // UI-REDESIGN END
}
