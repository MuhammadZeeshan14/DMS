<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\BackupManagementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

class BackupController extends Controller
{
    public function __construct(private BackupManagementService $backups) {}

    // UI-REDESIGN START: backup and restore api workflow
    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        return response()->json(['data' => $this->backups->list()]);
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        return response()->json([
            'message' => 'Backup created.',
            'data' => $this->backups->create($request->user()),
        ], 201);
    }

    public function download(Request $request, string $filename)
    {
        abort_unless($request->user()->isAdmin(), 403);

        return response()->download($this->backups->absolutePathFor($filename));
    }

    public function restore(Request $request): JsonResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        $data = $request->validate([
            'backup' => ['required', 'file'],
            'apply_restore' => ['nullable', 'boolean'],
            'confirmation' => ['nullable', 'string'],
        ]);
        $apply = (bool) ($data['apply_restore'] ?? false);
        if ($apply && ($data['confirmation'] ?? '') !== 'RESTORE DATA') {
            return response()->json(['message' => 'Type RESTORE DATA to apply a backup.'], 422);
        }

        try {
            $result = $this->backups->restoreFromUpload($request->file('backup'), $request->user(), $apply);
        } catch (Throwable $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        return response()->json([
            'message' => $apply ? 'Backup restored.' : 'Backup verified.',
            'data' => $result,
        ]);
    }
    // UI-REDESIGN END
}
