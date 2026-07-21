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
        $sidebarFolders = UserDataScope::rootFolders($request->user())
            ->select('id', 'name', 'color')
            ->limit(10)
            ->get();

        return view('archive.index', compact('files', 'sidebarFolders'));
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
    // UI-REDESIGN END
}
