<?php

namespace App\Http\Controllers;

use App\Models\File;
use App\Services\Approval\DocumentApprovalService;
use App\Support\UserContext;
use App\Support\UserDataScope;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class DocumentApprovalController extends Controller
{
    public function index(DocumentApprovalService $service)
    {
        $user    = Auth::user();
        $context = UserContext::from($user);

        $deptPending   = UserDataScope::pendingDeptApprovals($user)->latest()->paginate(15, ['*'], 'dept_page');
        $systemPending = UserDataScope::pendingSystemApprovals($user)->latest()->paginate(15, ['*'], 'system_page');

        $myPending = UserDataScope::files($user)
            ->where('uploaded_by', $user->id)
            ->whereIn('approval_status', ['pending_dept', 'pending_system', 'rejected'])
            ->latest()
            ->get();

        $requireSystem = config('approval.require_system_for_sensitive', true);
        $allowResubmit = config('approval.allow_resubmit', true);

        return view('approvals.index', compact(
            'context', 'deptPending', 'systemPending', 'myPending',
            'requireSystem', 'allowResubmit', 'service'
        ));
    }

    public function approveDept(Request $request, File $file, DocumentApprovalService $service)
    {
        $user = Auth::user();
        $this->authorize('view', $file);
        abort_unless($service->canApproveDept($file, $user), 403);

        $request->validate(['comment' => 'nullable|string|max:1000']);
        $service->approveDept($file, $user, $request->input('comment'));

        return back()->with('success', "“{$file->name}” approved at department level.");
    }

    public function approveSystem(Request $request, File $file, DocumentApprovalService $service)
    {
        $user = Auth::user();
        $this->authorize('view', $file);
        abort_unless($service->canApproveSystem($file, $user), 403);

        $request->validate(['comment' => 'nullable|string|max:1000']);
        $service->approveSystem($file, $user, $request->input('comment'));

        return back()->with('success', "“{$file->name}” published after system approval.");
    }

    public function reject(Request $request, File $file, DocumentApprovalService $service)
    {
        $user = Auth::user();
        $this->authorize('view', $file);
        $request->validate(['reason' => 'required|string|max:500']);

        $canReject = $service->canApproveDept($file, $user) || $service->canApproveSystem($file, $user);
        abort_unless($canReject, 403);

        $service->reject($file, $user, $request->reason);

        return back()->with('success', "“{$file->name}” rejected.");
    }

    public function resubmit(Request $request, File $file, DocumentApprovalService $service)
    {
        $user = Auth::user();
        $this->authorize('view', $file);
        abort_unless($service->canResubmit($file, $user), 403);

        $request->validate(['comment' => 'nullable|string|max:1000']);
        $service->resubmit($file, $user, $request->input('comment'));

        return back()->with('success', "“{$file->name}” resubmitted for department approval.");
    }
}
