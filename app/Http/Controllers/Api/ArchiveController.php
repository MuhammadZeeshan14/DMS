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
            'governance' => $this->archives->governanceSummary($request->user()),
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

    public function retentionReview(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasPermission('view_files'), 403);
        $files = $this->archives->retentionReviewFor($request->user(), (int) $request->integer('per_page', 20));

        return response()->json([
            'data' => collect($files->items())->map(fn (File $file) => $this->formatFile($file))->values(),
            'governance' => $this->archives->governanceSummary($request->user()),
            'meta' => [
                'total' => $files->total(),
                'current_page' => $files->currentPage(),
                'last_page' => $files->lastPage(),
            ],
        ]);
    }

    public function legalHold(Request $request, File $file): JsonResponse
    {
        $this->authorize('legalHold', $file);
        $validated = $request->validate(['reason' => 'nullable|string|max:1000']);

        return response()->json([
            'message' => 'Legal hold applied.',
            'data' => $this->formatFile($this->archives->setLegalHold($file, $request->user(), true, $validated['reason'] ?? null)),
        ]);
    }

    public function releaseLegalHold(Request $request, File $file): JsonResponse
    {
        $this->authorize('legalHold', $file);
        $validated = $request->validate(['reason' => 'nullable|string|max:1000']);

        return response()->json([
            'message' => 'Legal hold released.',
            'data' => $this->formatFile($this->archives->setLegalHold($file, $request->user(), false, $validated['reason'] ?? null)),
        ]);
    }

    public function autoArchive(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasPermission('delete_files'), 403);

        return response()->json([
            'message' => 'Retention auto-archive completed.',
            'data' => $this->archives->autoArchiveDue($request->user(), 'Auto-archived from retention API.'),
        ]);
    }

    public function permanentDelete(Request $request, File $file): JsonResponse
    {
        $this->authorize('permanentDelete', $file);
        $this->archives->permanentlyDelete($file, $request->user());

        return response()->json(['message' => 'Archived document permanently deleted.']);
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
            'expiry_date' => $metadata->get('expiry_date'),
            'retention_date' => $metadata->get('retention_date'),
            'legal_hold' => $metadata->get('legal_hold') === '1',
            'legal_hold_reason' => $metadata->get('legal_hold_reason'),
            'archived_at' => $metadata->get('archived_at'),
            'archive_reason' => $metadata->get('archive_reason'),
            'created_at' => $file->created_at?->toIso8601String(),
            'updated_at' => $file->updated_at?->toIso8601String(),
        ];
    }
    // UI-REDESIGN END
}
