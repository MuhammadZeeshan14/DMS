<?php

namespace App\Http\Controllers;

use App\Models\{DocumentApproval, Employee, File};
use App\Services\DocumentApprovalService;
use App\Support\UserDataScope;
use Illuminate\Http\Request;

class WorkflowController extends Controller
{
    public function __construct(private DocumentApprovalService $approvalService) {}

    // UI-REDESIGN START: document approval inbox page
    public function inbox(Request $request)
    {
        abort_unless($request->user()->hasPermission('approve_files') || $request->user()->isAdmin(), 403);

        $approvals = $this->approvalService->pendingFor($request->user());
        $sidebarFolders = UserDataScope::rootFolders($request->user())
            ->select('id', 'name', 'color')
            ->limit(10)
            ->get();

        return view('workflow.inbox', compact('approvals', 'sidebarFolders'));
    }
    // UI-REDESIGN END
}
