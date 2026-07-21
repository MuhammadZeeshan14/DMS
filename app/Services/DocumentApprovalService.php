<?php

namespace App\Services;

use App\Jobs\AutoIndexJob;
use App\Models\{ActivityLog, DocumentApproval, Employee, File};
use App\Support\UserDataScope;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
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
            ->orderByRaw('due_at IS NULL, due_at ASC')
            ->latest('requested_at');

        if (!$employee->isAdmin()) {
            $query->where(function ($inner) use ($employee) {
                $inner->where('assigned_to', $employee->id)
                    ->orWhereNull('assigned_to');
            })->whereIn('file_id', UserDataScope::files($employee)->select('files.id'));
        }

        return $query->get();
    }

    public function submit(File $file, Employee $requester, ?int $assignedTo = null, ?string $comments = null, mixed $dueAt = null): DocumentApproval
    {
        return DB::transaction(function () use ($file, $requester, $assignedTo, $comments, $dueAt) {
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
                'due_at' => $dueAt ? Carbon::parse($dueAt) : null,
            ]);

            $file->setMeta('status', 'pending_approval');
            (new AutoIndexJob($file->fresh(['metadata', 'customFieldValues'])))->handle();
            ActivityLog::record('submit_approval', $file, [
                'approval_id' => $approval->id,
                'assigned_to' => $assignedTo,
            ]);

            // UI-REDESIGN START: approval workflow notifications
            $reviewers = $this->reviewersFor($assignedTo);
            $this->notifications->createForMany(
                $reviewers,
                'approval_requested',
                'Document approval requested',
                "{$file->name} was submitted for review by {$requester->name}." . ($approval->due_at ? " Due {$approval->due_at->format('d M Y')}." : ''),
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

    public function requestRevision(DocumentApproval $approval, Employee $reviewer, ?string $notes = null): DocumentApproval
    {
        if ($approval->status !== 'pending') {
            throw new \RuntimeException('This approval request has already been decided.');
        }

        return DB::transaction(function () use ($approval, $reviewer, $notes) {
            $approval->update([
                'status' => 'rejected',
                'decision_notes' => $notes,
                'revision_notes' => $notes,
                'revision_requested_at' => now(),
                'decided_by' => $reviewer->id,
                'decided_at' => now(),
            ]);

            $file = $approval->file()->with(['metadata', 'customFieldValues'])->firstOrFail();
            $file->setMeta('status', 'rejected');
            $file->setMeta('revision_requested_at', now()->toIso8601String());
            if ($notes) {
                $file->setMeta('revision_notes', $notes);
            }
            (new AutoIndexJob($file->fresh(['metadata', 'customFieldValues'])))->handle();

            ActivityLog::record('request_revision', $file, [
                'approval_id' => $approval->id,
                'notes' => $notes,
            ]);

            $this->notifications->createFor(
                $approval->requested_by,
                'approval_revision_requested',
                'Document revision requested',
                "{$file->name} needs revisions before approval.",
                route('files.show', $file->id),
                ['file_id' => $file->id, 'approval_id' => $approval->id]
            );

            return $approval->fresh(['file.folder', 'file.uploadedBy', 'requester', 'assignee', 'decisionMaker']);
        });
    }

    public function sendDueRemindersAndEscalations(Employee $actor): array
    {
        $pending = DocumentApproval::query()
            ->with(['file', 'requester', 'assignee'])
            ->where('status', 'pending')
            ->whereNotNull('due_at')
            ->get();

        $reminded = 0;
        $escalated = 0;

        foreach ($pending as $approval) {
            $fileName = $approval->file?->name ?? 'A document';
            $fileUrl = $approval->file ? route('files.show', $approval->file->id) : null;

            if ($approval->due_at->lessThanOrEqualTo(now()->addDay()) && !$approval->reminder_sent_at) {
                $this->notifications->createForMany(
                    $this->reviewersFor($approval->assigned_to),
                    'approval_due_reminder',
                    'Approval due soon',
                    "{$fileName} is due for approval by {$approval->due_at->format('d M Y H:i')}.",
                    $fileUrl,
                    ['approval_id' => $approval->id, 'file_id' => $approval->file_id]
                );
                $approval->update(['reminder_sent_at' => now()]);
                $reminded++;
            }

            if ($approval->due_at->isPast() && !$approval->escalated_at) {
                $this->notifications->createForMany(
                    Employee::active()->whereHas('permissions', fn ($permission) => $permission->where('permission_name', 'approve_files'))->get(),
                    'approval_escalated',
                    'Approval overdue',
                    "{$fileName} has passed its approval due date.",
                    $fileUrl,
                    ['approval_id' => $approval->id, 'file_id' => $approval->file_id],
                    $approval->assigned_to
                );
                $approval->update(['escalated_at' => now()]);
                $escalated++;
            }
        }

        ActivityLog::record('approval_reminder_escalation_run', $actor, [
            'reminded' => $reminded,
            'escalated' => $escalated,
        ]);

        return ['reminded' => $reminded, 'escalated' => $escalated];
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

    private function reviewersFor(?int $assignedTo): Collection
    {
        return $assignedTo
            ? Employee::whereKey($assignedTo)->get()
            : Employee::active()->whereHas('permissions', fn ($permission) => $permission->where('permission_name', 'approve_files'))->get();
    }
    // UI-REDESIGN END
}
