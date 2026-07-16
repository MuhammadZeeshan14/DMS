<?php

namespace App\Services\Approval;

use App\Jobs\AutoIndexJob;
use App\Models\ActivityLog;
use App\Models\Employee;
use App\Models\File;
use App\Models\WorkflowEvent;
use App\Services\AI\AiEnrichmentDispatcher;
use App\Support\UserDataScope;

class DocumentApprovalService
{
    public function initialStatus(Employee $uploader, array $uploadData): string
    {
        if (UserDataScope::isAdmin($uploader)) {
            return 'published';
        }

        $confidentiality = $uploadData['confidentiality'] ?? 'internal';
        $documentType    = $uploadData['document_type'] ?? null;

        if ($this->isSensitive($confidentiality, $documentType)) {
            return 'pending_dept';
        }

        if (UserDataScope::isManagerPlus($uploader)) {
            return 'published';
        }

        return 'pending_dept';
    }

    public function isSensitive(?string $confidentiality, ?string $documentType): bool
    {
        if ($confidentiality === 'confidential') {
            return true;
        }

        if (!$documentType) {
            return false;
        }

        $legalTypes = config('approval.legal_document_types', []);

        return in_array($documentType, $legalTypes, true)
            || in_array(ucfirst(strtolower($documentType)), $legalTypes, true);
    }

    public function requiresSystemApproval(File $file): bool
    {
        if (!config('approval.require_system_for_sensitive', true)) {
            return false;
        }

        return $this->isSensitive(
            $file->getMeta('confidentiality', 'internal'),
            $file->document_type ?? $file->getMeta('document_type')
        );
    }

    /**
     * Record the first workflow event after upload status is assigned.
     */
    public function recordSubmission(File $file, Employee $uploader): void
    {
        $to = $file->approval_status ?? 'published';

        if ($to === 'published') {
            $this->recordEvent($file, $uploader, 'published', null, 'published', 'Auto-published on upload');
            return;
        }

        $this->recordEvent($file, $uploader, 'submitted', null, $to, null);
    }

    public function approveDept(File $file, Employee $approver, ?string $comment = null): File
    {
        if ($file->approval_status !== 'pending_dept') {
            throw new \InvalidArgumentException('File is not awaiting department approval.');
        }

        $from = $file->approval_status;
        $file->dept_approved_by = $approver->id;
        $file->dept_approved_at = now();

        if ($this->requiresSystemApproval($file)) {
            $file->approval_status = 'pending_system';
            $file->save();

            $this->recordEvent($file, $approver, 'dept_approved', $from, 'pending_system', $comment);
            ActivityLog::record('document_dept_approved', $file, [
                'approver_id' => $approver->id,
                'comment'     => $comment,
            ]);
        } else {
            $file->approval_status = 'published';
            $file->save();

            $this->recordEvent($file, $approver, 'dept_approved', $from, 'published', $comment);
            $this->recordEvent($file, $approver, 'published', 'pending_dept', 'published', $comment);
            $this->onPublished($file);

            ActivityLog::record('document_dept_approved', $file, [
                'approver_id' => $approver->id,
                'comment'     => $comment,
            ]);
        }

        return $file->fresh(['metadata', 'folder', 'uploadedBy', 'workflowEvents.actor']);
    }

    public function approveSystem(File $file, Employee $approver, ?string $comment = null): File
    {
        if ($file->approval_status !== 'pending_system') {
            throw new \InvalidArgumentException('File is not awaiting system approval.');
        }

        $from = $file->approval_status;
        $file->approval_status    = 'published';
        $file->system_approved_by = $approver->id;
        $file->system_approved_at = now();
        $file->save();

        $this->recordEvent($file, $approver, 'system_approved', $from, 'published', $comment);
        $this->recordEvent($file, $approver, 'published', $from, 'published', $comment);
        $this->onPublished($file);

        ActivityLog::record('document_system_approved', $file, [
            'approver_id' => $approver->id,
            'comment'     => $comment,
        ]);

        return $file->fresh(['metadata', 'folder', 'uploadedBy', 'workflowEvents.actor']);
    }

    public function reject(File $file, Employee $approver, string $reason): File
    {
        if (!in_array($file->approval_status, ['pending_dept', 'pending_system'], true)) {
            throw new \InvalidArgumentException('File is not awaiting approval.');
        }

        $from = $file->approval_status;
        $file->approval_status  = 'rejected';
        $file->rejection_reason = $reason;
        $file->save();

        $this->recordEvent($file, $approver, 'rejected', $from, 'rejected', $reason);

        ActivityLog::record('document_rejected', $file, [
            'approver_id' => $approver->id,
            'reason'      => $reason,
        ]);

        return $file->fresh(['metadata', 'folder', 'uploadedBy', 'workflowEvents.actor']);
    }

    public function resubmit(File $file, Employee $actor, ?string $comment = null): File
    {
        if (!config('approval.allow_resubmit', true)) {
            throw new \InvalidArgumentException('Resubmit is disabled.');
        }

        if ($file->approval_status !== 'rejected') {
            throw new \InvalidArgumentException('Only rejected documents can be resubmitted.');
        }

        if (!$this->canResubmit($file, $actor)) {
            throw new \InvalidArgumentException('You cannot resubmit this document.');
        }

        $from = 'rejected';
        $file->approval_status     = 'pending_dept';
        $file->rejection_reason    = null;
        $file->dept_approved_by    = null;
        $file->dept_approved_at    = null;
        $file->system_approved_by  = null;
        $file->system_approved_at  = null;
        $file->save();

        $this->recordEvent($file, $actor, 'resubmitted', $from, 'pending_dept', $comment);

        ActivityLog::record('document_resubmitted', $file, [
            'actor_id' => $actor->id,
            'comment'  => $comment,
        ]);

        return $file->fresh(['metadata', 'folder', 'uploadedBy', 'workflowEvents.actor']);
    }

    public function onPublished(File $file): void
    {
        try {
            (new AutoIndexJob($file->fresh(['metadata', 'customFieldValues'])))->handle();
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning("AutoIndex after publish failed for file {$file->id}: " . $e->getMessage());
        }

        try {
            AiEnrichmentDispatcher::dispatchSync($file->fresh(['metadata']));
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning("AI enrichment after publish failed for file {$file->id}: " . $e->getMessage());
        }
    }

    public function canApproveDept(File $file, Employee $user): bool
    {
        if ($file->approval_status !== 'pending_dept') {
            return false;
        }

        if (UserDataScope::isAdmin($user)) {
            return true;
        }

        if (!UserDataScope::isDeptAdmin($user)) {
            return false;
        }

        $user->loadMissing('subDepartment');
        $file->loadMissing('uploadedBy.subDepartment');

        $deptId         = $user->subDepartment?->department_id;
        $uploaderDeptId = $file->uploadedBy?->subDepartment?->department_id;

        return $deptId && $uploaderDeptId && (int) $deptId === (int) $uploaderDeptId;
    }

    public function canApproveSystem(File $file, Employee $user): bool
    {
        return $file->approval_status === 'pending_system' && UserDataScope::isAdmin($user);
    }

    public function canResubmit(File $file, Employee $user): bool
    {
        if (!config('approval.allow_resubmit', true)) {
            return false;
        }

        if ($file->approval_status !== 'rejected') {
            return false;
        }

        return (int) $file->uploaded_by === (int) $user->id || UserDataScope::isAdmin($user);
    }

    /**
     * Step indicator for UI: submitted → dept → system (if needed) → published.
     *
     * @return list<array{key: string, label: string, state: string}>
     */
    public function stepProgress(File $file): array
    {
        $status = $file->approval_status ?? 'published';
        $needsSystem = $this->requiresSystemApproval($file)
            || $status === 'pending_system'
            || (bool) $file->system_approved_at;

        $steps = [
            ['key' => 'submitted', 'label' => 'Submitted', 'state' => 'todo'],
            ['key' => 'pending_dept', 'label' => 'Department', 'state' => 'todo'],
        ];
        if ($needsSystem) {
            $steps[] = ['key' => 'pending_system', 'label' => 'System', 'state' => 'todo'];
        }
        $steps[] = ['key' => 'published', 'label' => 'Published', 'state' => 'todo'];

        if ($status === 'rejected') {
            $steps[0]['state'] = 'done';
            $steps[1]['state'] = 'rejected';
            return $steps;
        }

        $doneThrough = match ($status) {
            'pending_dept' => 0,          // submitted done; dept current
            'pending_system' => 1,         // submitted + dept done; system current
            'published' => count($steps) - 1,
            default => 0,
        };

        foreach ($steps as $i => &$step) {
            if ($status === 'published') {
                $step['state'] = 'done';
            } elseif ($i < $doneThrough) {
                $step['state'] = 'done';
            } elseif ($i === $doneThrough) {
                // For pending_dept, index 0 is submitted (done) and 1 is current — handled below
                $step['state'] = 'done';
            } elseif ($i === $doneThrough + 1) {
                $step['state'] = 'current';
            } else {
                $step['state'] = 'todo';
            }
        }
        unset($step);

        if ($status === 'pending_dept') {
            $steps[0]['state'] = 'done';
            $steps[1]['state'] = 'current';
            for ($i = 2; $i < count($steps); $i++) {
                $steps[$i]['state'] = 'todo';
            }
        } elseif ($status === 'pending_system') {
            $steps[0]['state'] = 'done';
            $steps[1]['state'] = 'done';
            $steps[2]['state'] = 'current';
            if (isset($steps[3])) {
                $steps[3]['state'] = 'todo';
            }
        }

        return $steps;
    }

    private function recordEvent(
        File $file,
        ?Employee $actor,
        string $event,
        ?string $from,
        ?string $to,
        ?string $comment,
    ): void {
        WorkflowEvent::create([
            'file_id'     => $file->id,
            'actor_id'    => $actor?->id,
            'event'       => $event,
            'from_status' => $from,
            'to_status'   => $to,
            'comment'     => $comment ? substr($comment, 0, 1000) : null,
            'created_at'  => now(),
        ]);
    }
}
