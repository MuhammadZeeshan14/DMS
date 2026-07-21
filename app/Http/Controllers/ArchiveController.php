<?php

namespace App\Http\Controllers;

use App\Models\File;
use App\Services\ArchiveManagementService;
use App\Support\UserDataScope;
use Illuminate\Http\Request;

class ArchiveController extends Controller
{
    public function __construct(private ArchiveManagementService $archives) {}

    // UI-REDESIGN START: archive management web actions
    public function index(Request $request)
    {
        abort_unless($request->user()->hasPermission('view_files'), 403);

        $files = $this->archives->archivedFor($request->user())->appends($request->query());
        $retentionFiles = $this->archives->retentionReviewFor($request->user())->appends($request->query());
        $summary = $this->archives->governanceSummary($request->user());
        $sidebarFolders = UserDataScope::rootFolders($request->user())
            ->select('id', 'name', 'color')
            ->limit(10)
            ->get();

        return view('archive.index', compact('files', 'retentionFiles', 'summary', 'sidebarFolders'));
    }

    public function archive(Request $request, File $file)
    {
        $this->authorize('archive', $file);
        $validated = $request->validate(['reason' => 'nullable|string|max:1000']);
        $this->archives->archive($file, $request->user(), $validated['reason'] ?? null);

        return back()->with('success', 'Document archived.');
    }

    public function restore(Request $request, File $file)
    {
        $this->authorize('restoreArchive', $file);
        $this->archives->restore($file, $request->user());

        return back()->with('success', 'Document restored from archive.');
    }

    public function legalHold(Request $request, File $file)
    {
        $this->authorize('legalHold', $file);
        $validated = $request->validate(['reason' => 'nullable|string|max:1000']);
        $this->archives->setLegalHold($file, $request->user(), true, $validated['reason'] ?? null);

        return back()->with('success', 'Legal hold applied.');
    }

    public function releaseLegalHold(Request $request, File $file)
    {
        $this->authorize('legalHold', $file);
        $validated = $request->validate(['reason' => 'nullable|string|max:1000']);
        $this->archives->setLegalHold($file, $request->user(), false, $validated['reason'] ?? null);

        return back()->with('success', 'Legal hold released.');
    }

    public function autoArchive(Request $request)
    {
        abort_unless($request->user()->hasPermission('delete_files'), 403);
        $result = $this->archives->autoArchiveDue($request->user(), 'Auto-archived from retention review.');

        return back()->with('success', "{$result['archived']} document(s) archived; {$result['skipped_legal_hold']} skipped for legal hold.");
    }

    public function permanentDelete(Request $request, File $file)
    {
        $this->authorize('permanentDelete', $file);
        $this->archives->permanentlyDelete($file, $request->user());

        return redirect()->route('archive.index')->with('success', 'Archived document permanently deleted.');
    }
    // UI-REDESIGN END
}
