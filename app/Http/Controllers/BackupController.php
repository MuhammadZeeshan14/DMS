<?php

namespace App\Http\Controllers;

use App\Services\BackupManagementService;
use App\Support\UserDataScope;
use Illuminate\Http\Request;
use Throwable;

class BackupController extends Controller
{
    public function __construct(private BackupManagementService $backups) {}

    // UI-REDESIGN START: backup and restore web actions
    public function index(Request $request)
    {
        abort_unless($request->user()->isAdmin(), 403);

        $backups = $this->backups->list();
        $sidebarFolders = UserDataScope::rootFolders($request->user())
            ->select('id', 'name', 'color')
            ->limit(10)
            ->get();

        return view('admin.backups', compact('backups', 'sidebarFolders'));
    }

    public function store(Request $request)
    {
        abort_unless($request->user()->isAdmin(), 403);

        $backup = $this->backups->create($request->user());

        return back()->with('success', 'Backup created: ' . $backup['filename']);
    }

    public function download(Request $request, string $filename)
    {
        abort_unless($request->user()->isAdmin(), 403);

        return response()->download($this->backups->absolutePathFor($filename));
    }

    public function restore(Request $request)
    {
        abort_unless($request->user()->isAdmin(), 403);

        $data = $request->validate([
            'backup' => ['required', 'file'],
            'apply_restore' => ['nullable', 'boolean'],
            'confirmation' => ['nullable', 'string'],
        ]);
        $apply = (bool) ($data['apply_restore'] ?? false);
        if ($apply && ($data['confirmation'] ?? '') !== 'RESTORE DATA') {
            return back()->with('error', 'Type RESTORE DATA to apply a backup. Leave apply unchecked to validate only.');
        }

        try {
            $result = $this->backups->restoreFromUpload($request->file('backup'), $request->user(), $apply);
        } catch (Throwable $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with('success', $apply
            ? 'Backup restored. Tables: ' . $result['tables'] . ', files: ' . $result['storage_files'] . '.'
            : 'Backup verified. Tables: ' . $result['tables'] . ', files: ' . $result['storage_files'] . '.');
    }
    // UI-REDESIGN END
}
