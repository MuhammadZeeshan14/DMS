<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\File;
use App\Services\ArchiveManagementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ArchiveController extends Controller
{
    public function __construct(private ArchiveManagementService $archives) {}

    // UI-REDESIGN START: archive management API
    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasPermission('view_files'), 403);
        $files = $this->archives->archivedFor($request->user(), (int) $request->integer('per_page', 20));

        return response()->json([
            'data' => collect($files->items())->map(fn (File $file) => $this->formatFile($file))->values(),
            'meta' => [
                'total' => $files->total(),
                'current_page' => $files->currentPage(),
                'last_page' => $files->lastPage(),
            ],
        ]);
    }

    public function archive(Request $request, File $file): JsonResponse
    {
        $this->authorize('archive', $file);
        $validated = $request->validate(['reason' => 'nullable|string|max:1000']);

        return response()->json([
            'message' => 'Document archived.',
            'data' => $this->formatFile($this->archives->archive($file, $request->user(), $validated['reason'] ?? null)),
        ]);
    }

    public function restore(Request $request, File $file): JsonResponse
    {
        $this->authorize('restoreArchive', $file);

        return response()->json([
            'message' => 'Document restored from archive.',
            'data' => $this->formatFile($this->archives->restore($file, $request->user())),
        ]);
    }

    private function formatFile(File $file): array
    {
        $metadata = $file->metadataMap();

        return [
            'id' => $file->id,
            'name' => $file->name,
            'document_type' => $file->document_type,
            'folder' => $file->folder?->only(['id', 'name']),
            'uploaded_by' => $file->uploadedBy?->only(['id', 'name']),
            'status' => $metadata->get('status'),
            'archived_at' => $metadata->get('archived_at'),
            'archive_reason' => $metadata->get('archive_reason'),
            'created_at' => $file->created_at?->toIso8601String(),
            'updated_at' => $file->updated_at?->toIso8601String(),
        ];
    }
    // UI-REDESIGN END
}
