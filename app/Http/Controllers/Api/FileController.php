<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\{UploadBatchRequest, UploadFileRequest};
use App\Jobs\AutoIndexJob;
use App\Models\{ActivityLog, BulkUploadBatch, BulkUploadItem, CustomFieldValue, DocumentApproval, DocumentFavorite, DocumentPermission, File, Folder};
use App\Services\{CheckInOutService, DocumentApprovalService, DocumentSharingService, DocumentTextExtractionService, FileMetadataService, FileUploadService, NotificationService};
use App\Support\UserDataScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

class FileController extends Controller
{
    public function __construct(
        private FileUploadService $svc,
        private CheckInOutService $checkInOutSvc,
        private FileMetadataService $metadataService,
        private DocumentTextExtractionService $textExtractionService,
        private DocumentSharingService $sharingService,
        private DocumentApprovalService $approvalService,
        private NotificationService $notifications
    ) {}

    // UI-REDESIGN START: complete single, ZIP, multiple, and folder upload API
    public function upload(UploadFileRequest $request): JsonResponse
    {
        $this->authorize('create', File::class);

        $folder = Folder::findOrFail($request->folder_id);
        $this->authorize('view', $folder);

        $result = $this->svc->upload($request->file('file'), $request->all(), $request->user()->id);
        if (!$result['file']) {
            return response()->json([
                'message'     => $result['error'] ?? 'No supported files were found in the archive.',
                'zip_results' => $result['zip_results'] ?? null,
            ], 422);
        }

        ActivityLog::record('upload', $result['file'], [
            'is_duplicate'   => $result['is_duplicate'],
            'is_new_version' => $result['is_new_version'],
        ]);

        return response()->json([
            'data'           => $this->formatFile($result['file']),
            'is_duplicate'   => $result['is_duplicate'],
            'is_new_version' => $result['is_new_version'],
            'zip_results'    => $result['zip_results'] ?? null,
            'message'        => $result['is_duplicate'] ? 'Duplicate detected.' : ($result['is_new_version'] ? 'New version uploaded.' : 'File uploaded.'),
        ], $result['is_duplicate'] ? 200 : 201);
    }

    public function uploadBatch(UploadBatchRequest $request): JsonResponse
    {
        $this->authorize('create', File::class);

        $rootFolder = Folder::findOrFail($request->integer('folder_id'));
        $this->authorize('view', $rootFolder);
        $uploadedFiles = $request->file('files', []);
        $relativePaths = $request->input('relative_paths', []);

        $batch = BulkUploadBatch::create([
            'created_by'      => $request->user()->id,
            'folder_id'       => $rootFolder->id,
            'document_type'   => $request->string('document_type')->toString(),
            'total_files'     => count($uploadedFiles),
            'processed_files' => 0,
            'failed_files'    => 0,
            'status'          => 'processing',
        ]);

        foreach ($uploadedFiles as $index => $uploadedFile) {
            $relativePath = $relativePaths[$index] ?? $uploadedFile->getClientOriginalName();
            $item = $batch->items()->create([
                'original_filename' => $uploadedFile->getClientOriginalName(),
                'status'            => 'processing',
            ]);

            try {
                $targetFolder = $request->input('upload_type') === 'folder'
                    ? $this->resolveFolderUploadPath($rootFolder, $relativePath, $request->user()->id)
                    : $rootFolder;

                $payload = array_merge($request->except(['files', 'relative_paths']), [
                    'folder_id'   => $targetFolder->id,
                    'name'        => $uploadedFile->getClientOriginalName(),
                    'upload_type' => 'single',
                    'source_path' => $relativePath,
                ]);
                if ($request->filled('file_id')) {
                    $payload['file_id'] = sprintf('%s-%03d', $request->input('file_id'), $index + 1);
                }
                $result = $this->svc->upload($uploadedFile, $payload, $request->user()->id);

                $item->update(['file_id' => $result['file']->id, 'status' => 'success']);
                $batch->increment('processed_files');
                ActivityLog::record('upload', $result['file'], [
                    'batch_id'       => $batch->id,
                    'source_path'    => $relativePath,
                    'is_duplicate'   => $result['is_duplicate'],
                    'is_new_version' => $result['is_new_version'],
                ]);
            } catch (\Throwable $exception) {
                report($exception);
                $item->update([
                    'status'        => 'failed',
                    'error_message' => mb_substr($exception->getMessage(), 0, 2000),
                ]);
                $batch->increment('failed_files');
            }
        }

        $batch->refresh();
        $status = $batch->failed_files === 0
            ? 'completed'
            : ($batch->processed_files > 0 ? 'partial_failure' : 'failed');
        $batch->update(['status' => $status, 'completed_at' => now()]);

        return response()->json([
            'message' => $status === 'completed'
                ? "Uploaded {$batch->processed_files} files successfully."
                : "Uploaded {$batch->processed_files} files; {$batch->failed_files} failed.",
            'data' => $this->formatBatch($batch->fresh('items')),
        ], $status === 'partial_failure' ? 207 : ($status === 'failed' ? 422 : 201));
    }

    public function batchStatus(Request $request, BulkUploadBatch $batch): JsonResponse
    {
        abort_unless($request->user()->isAdmin() || $batch->created_by === $request->user()->id, 403);

        return response()->json(['data' => $this->formatBatch($batch->load('items'))]);
    }

    private function resolveFolderUploadPath(Folder $root, string $relativePath, int $createdBy): Folder
    {
        $normalized = str_replace('\\', '/', trim($relativePath));
        $segments = array_values(array_filter(explode('/', dirname($normalized)), fn ($segment) => $segment !== '' && $segment !== '.'));

        if (count($segments) > 20 || collect($segments)->contains(fn ($segment) => $segment === '..')) {
            throw new \InvalidArgumentException('The uploaded folder path is invalid or too deeply nested.');
        }

        $current = $root;
        foreach ($segments as $segment) {
            $safeName = trim(preg_replace('/[\x00-\x1F<>:"|?*]/u', '-', $segment));
            if ($safeName === '') {
                throw new \InvalidArgumentException('The uploaded folder path contains an invalid folder name.');
            }

            $current = Folder::firstOrCreate([
                'parent_id'  => $current->id,
                'name'       => mb_substr($safeName, 0, 255),
                'is_deleted' => false,
            ], [
                'visibility_scope' => $root->visibility_scope,
                'created_by'       => $createdBy,
            ]);
            // UI-REDESIGN: folder uploads inherit explicit access from their parent folder
            if ($current->wasRecentlyCreated) {
                $current->inheritPermissionsFrom($current->parent, $createdBy);
            }
        }

        return $current;
    }

    private function formatBatch(BulkUploadBatch $batch): array
    {
        return [
            'id'              => $batch->id,
            'status'          => $batch->status,
            'total_files'     => $batch->total_files,
            'processed_files' => $batch->processed_files,
            'failed_files'    => $batch->failed_files,
            'completed_at'    => $batch->completed_at?->toIso8601String(),
            'items'           => $batch->relationLoaded('items') ? $batch->items->map(fn (BulkUploadItem $item) => [
                'id'                => $item->id,
                'original_filename' => $item->original_filename,
                'status'            => $item->status,
                'file_id'           => $item->file_id,
                'error_message'      => $item->error_message,
            ])->values() : null,
        ];
    }
    // UI-REDESIGN END

    public function index(Request $request): JsonResponse
    {
        $q = UserDataScope::files($request->user())
            ->latestVersions()
            ->with(['folder', 'uploadedBy', 'metadata'])
            ->when($request->folder_id, fn ($q, $id) => $q->where('folder_id', $id))
            ->when($request->document_type, fn ($q, $t) => $q->where('document_type', $t))
            ->when($request->search, fn ($q, $s) => $q->where(fn ($inner) =>
                $inner->where('name', 'LIKE', "%$s%")
                      ->orWhereHas('metadata', fn ($m) => $m->where('meta_key', 'ocr_text')->where('meta_value', 'LIKE', "%$s%"))
            ));

        $files = $q->orderByDesc('created_at')->paginate(20);

        return response()->json([
            'data' => $files->items(),
            'meta' => [
                'total'        => $files->total(),
                'current_page' => $files->currentPage(),
                'last_page'    => $files->lastPage(),
            ],
        ]);
    }

    public function show(Request $request, File $file): JsonResponse
    {
        $this->authorize('view', $file);
        $file->load(['folder', 'uploadedBy', 'metadata', 'customFieldValues.definition', 'permissions.employee', 'approvals.requester', 'approvals.assignee', 'approvals.decisionMaker']);
        $file->setMeta('last_accessed_at', now()->toIso8601String());
        ActivityLog::record('view', $file);

        return response()->json(['data' => $this->formatFile($file)]);
    }

    public function download(Request $request, File $file): JsonResponse
    {
        $this->authorize('download', $file);

        if ($file->virus_scan_status === 'infected') {
            return response()->json(['message' => 'File flagged by virus scan.'], 403);
        }

        $file->setMeta('download_count', (int) $file->getMeta('download_count', 0) + 1);
        ActivityLog::record('download', $file);

        $signedUrl = URL::temporarySignedRoute(
            'files.stream',
            now()->addMinutes(10),
            ['file' => $file->id]
        );

        return response()->json([
            'download_url' => $signedUrl,
            'file_name'    => $file->name,
            'file_size'    => $file->file_size,
            'message'      => 'Download link generated.',
        ]);
    }

    public function updateMetadata(Request $request, File $file): JsonResponse
    {
        $this->authorize('update', $file);
        $v = $request->validate([
            'name'           => 'sometimes|string|max:255',
            'document_type'  => 'sometimes|string|max:100',
        ] + FileMetadataService::validationRules('sometimes'));

        if (isset($v['name'])) {
            $file->update(['name' => $v['name']]);
            unset($v['name']);
        }
        if (isset($v['document_type'])) {
            $file->update(['document_type' => $v['document_type']]);
            unset($v['document_type']);
        }

        // UI-REDESIGN START: complete SRS metadata API update
        $dynamicCustomFields = [];
        foreach ($request->all() as $key => $value) {
            if (str_starts_with($key, 'custom_')) {
                $dynamicCustomFields[substr($key, 7)] = $value;
            }
        }

        $file = $this->metadataService->sync($file, $v);

        foreach ($dynamicCustomFields as $key => $value) {
            $value = trim((string) $value);
            if ($value === '') {
                $file->customFieldValues()->where('field_key', $key)->whereNull('custom_field_definition_id')->delete();
                continue;
            }

            CustomFieldValue::updateOrCreate(
                ['file_id' => $file->id, 'field_key' => $key],
                ['field_value' => $value, 'value' => $value]
            );
        }
        if ($dynamicCustomFields !== []) {
            (new AutoIndexJob($file->fresh(['metadata', 'customFieldValues'])))->handle();
        }
        // UI-REDESIGN END

        ActivityLog::record('edit_metadata', $file);

        return response()->json(['data' => $this->formatFile($file->fresh(['metadata', 'customFieldValues.definition']))]);
    }

    public function updatePermissions(Request $request, File $file): JsonResponse
    {
        $this->authorize('share', $file);
        // UI-REDESIGN START: complete document sharing API
        $v = $request->validate([
            'mode'                      => 'nullable|in:grant,sync',
            'permissions'               => 'present|array',
            'permissions.*.employee_id' => 'required_with:permissions|distinct|exists:employees,id',
            'permissions.*.permission'  => 'required_with:permissions|in:view,download,edit,admin',
        ]);
        $mode = $v['mode'] ?? 'grant';
        if ($mode === 'sync') {
            $this->sharingService->sync($file, $v['permissions'], $request->user()->id);
        } else {
            $this->sharingService->grant($file, $v['permissions'], $request->user()->id);
        }
        ActivityLog::record('share', $file, ['mode' => $mode, 'recipients' => count($v['permissions'])]);
        // UI-REDESIGN START: document sharing notifications
        $this->notifications->createForMany(
            collect($v['permissions'])->pluck('employee_id'),
            'document_shared',
            'Document shared with you',
            "{$file->name} is now available to you.",
            route('files.show', $file->id),
            ['file_id' => $file->id, 'mode' => $mode],
            $request->user()->id
        );
        // UI-REDESIGN END

        $file = $file->fresh(['folder', 'uploadedBy', 'metadata', 'permissions.employee']);
        return response()->json([
            'data' => $this->formatFile($file),
            'effective_access' => $this->sharingService->effectiveAccess($file),
            'message' => 'Document access updated.',
        ]);
        // UI-REDESIGN END
    }

    // UI-REDESIGN START: complete document approval workflow API
    public function approvalInbox(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasPermission('approve_files') || $request->user()->isAdmin(), 403);

        return response()->json([
            'data' => $this->approvalService->pendingFor($request->user())
                ->map(fn (DocumentApproval $approval) => $this->formatApproval($approval))
                ->values(),
        ]);
    }

    public function approvalReminders(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasPermission('approve_files') || $request->user()->isAdmin(), 403);

        return response()->json([
            'message' => 'Approval reminders and escalations processed.',
            'data' => $this->approvalService->sendDueRemindersAndEscalations($request->user()),
        ]);
    }

    public function favorites(Request $request): JsonResponse
    {
        $files = UserDataScope::files($request->user())
            ->latestVersions()
            ->with(['folder', 'uploadedBy', 'metadata'])
            ->whereHas('favorites', fn ($query) => $query->where('employee_id', $request->user()->id))
            ->latest('updated_at')
            ->get();

        return response()->json([
            'data' => $files->map(fn (File $file) => $this->formatFile($file))->values(),
        ]);
    }

    public function favorite(Request $request, File $file): JsonResponse
    {
        $this->authorize('view', $file);
        DocumentFavorite::firstOrCreate(['file_id' => $file->id, 'employee_id' => $request->user()->id]);
        ActivityLog::record('favorite_document', $file);

        return response()->json(['is_favorite' => true, 'message' => 'Document added to favorites.']);
    }

    public function unfavorite(Request $request, File $file): JsonResponse
    {
        $this->authorize('view', $file);
        DocumentFavorite::where('file_id', $file->id)->where('employee_id', $request->user()->id)->delete();
        ActivityLog::record('unfavorite_document', $file);

        return response()->json(['is_favorite' => false, 'message' => 'Document removed from favorites.']);
    }

    public function submitApproval(Request $request, File $file): JsonResponse
    {
        $this->authorize('submitApproval', $file);
        $validated = $request->validate([
            'assigned_to' => 'nullable|exists:employees,id',
            'comments' => 'nullable|string|max:2000',
            'due_at' => 'nullable|date',
        ]);

        $approval = $this->approvalService->submit($file, $request->user(), $validated['assigned_to'] ?? null, $validated['comments'] ?? null, $validated['due_at'] ?? null);

        return response()->json([
            'message' => 'Document submitted for approval.',
            'data' => $this->formatApproval($approval),
        ], 201);
    }

    public function approve(DocumentApproval $approval, Request $request): JsonResponse
    {
        $approval->load('file');
        $this->authorize('approve', $approval->file);
        $validated = $request->validate(['decision_notes' => 'nullable|string|max:2000']);

        return response()->json([
            'message' => 'Document approved.',
            'data' => $this->formatApproval($this->approvalService->approve($approval, $request->user(), $validated['decision_notes'] ?? null)),
        ]);
    }

    public function reject(DocumentApproval $approval, Request $request): JsonResponse
    {
        $approval->load('file');
        $this->authorize('approve', $approval->file);
        $validated = $request->validate(['decision_notes' => 'nullable|string|max:2000']);

        return response()->json([
            'message' => 'Document rejected.',
            'data' => $this->formatApproval($this->approvalService->reject($approval, $request->user(), $validated['decision_notes'] ?? null)),
        ]);
    }

    public function requestRevision(DocumentApproval $approval, Request $request): JsonResponse
    {
        $approval->load('file');
        $this->authorize('approve', $approval->file);
        $validated = $request->validate(['decision_notes' => 'nullable|string|max:2000']);

        return response()->json([
            'message' => 'Document revision requested.',
            'data' => $this->formatApproval($this->approvalService->requestRevision($approval, $request->user(), $validated['decision_notes'] ?? null)),
        ]);
    }
    // UI-REDESIGN END

    // UI-REDESIGN START: OCR retry endpoint
    public function reprocessOcr(Request $request, File $file): JsonResponse
    {
        $this->authorize('update', $file);
        $result = $this->textExtractionService->extract($file, force: true);
        ActivityLog::record('extract_ocr', $file, ['status' => $result['status']]);

        return response()->json([
            'message' => $result['status'] === 'completed'
                ? 'OCR text extracted and indexed.'
                : 'OCR processing finished without searchable text.',
            'data' => $this->formatFile($file->fresh(['folder', 'uploadedBy', 'metadata', 'customFieldValues.definition'])),
            'ocr' => $result,
        ]);
    }
    // UI-REDESIGN END

    public function versions(File $file): JsonResponse
    {
        $this->authorize('view', $file);
        $h = $file->getVersionHistory();
        $h->each->load(['uploadedBy', 'checkedOutBy', 'metadata']);

        return response()->json([
            'data'             => $h->map(fn ($f) => $this->formatFile($f)),
            'current_version'  => $file->version,
            'total_versions'   => $h->count(),
        ]);
    }

    // UI-REDESIGN START: version rollback endpoint
    public function rollback(Request $request, File $file): JsonResponse
    {
        $this->authorize('update', $file);
        $newVersion = $this->checkInOutSvc->rollback($file, $request->user()->id);

        return response()->json([
            'message' => "Rolled back version {$file->version} as version {$newVersion->version}.",
            'data' => $this->formatFile($newVersion->fresh(['folder', 'uploadedBy', 'metadata', 'customFieldValues.definition', 'permissions.employee'])),
        ], 201);
    }
    // UI-REDESIGN END

    public function destroy(Request $request, File $file): JsonResponse
    {
        $this->authorize('delete', $file);
        $file->update(['is_deleted' => true]);
        $file->delete();
        ActivityLog::record('delete', $file);

        return response()->json(['message' => 'File deleted.']);
    }

    public function checkout(Request $request, File $file): JsonResponse
    {
        $this->authorize('checkout', $file);
        $result = $this->checkInOutSvc->checkOut($file, $request->user()->id);
        $status = $result['success'] ? 200 : 409;

        return response()->json($result, $status);
    }

    public function checkin(Request $request, File $file): JsonResponse
    {
        $this->authorize('checkin', $file);

        if ($request->hasFile('file')) {
            $request->validate(['file' => 'required|file|max:51200']);
            $newFile = $this->checkInOutSvc->checkIn(
                $file,
                $request->file('file'),
                $request->user()->id,
                $request->except('file')
            );

            return response()->json([
                'message' => "Checked in as version {$newFile->version}.",
                'data'    => $this->formatFile($newFile),
            ]);
        }

        if ($file->checked_out_by !== $request->user()->id) {
            if (!$request->user()->isAdmin()) {
                return response()->json(['message' => 'You do not hold the checkout for this file.'], 403);
            }
            $this->checkInOutSvc->forceUnlock($file, $request->user()->id);
        } else {
            $file->update(['checked_out_by' => null, 'checked_out_at' => null]);
            ActivityLog::record('checkin', $file);
        }

        return response()->json(['message' => 'File checked in.']);
    }

    private function formatFile(File $f): array
    {
        return [
            'id'                => $f->id,
            'name'              => $f->name,
            'document_type'     => $f->document_type,
            'file_type'         => $f->file_type,
            'file_size'         => $f->file_size,
            'file_size_human'   => $f->file_size_formatted,
            'version'           => $f->version,
            'is_latest'         => $f->is_latest_version,
            'virus_scan_status' => $f->virus_scan_status,
            'is_deleted'        => $f->is_deleted,
            'is_checked_out'    => !empty($f->checked_out_by),
            'checked_out_by'    => $f->checked_out_by,
            'checked_out_by_name'=> $f->relationLoaded('checkedOutBy') ? $f->checkedOutBy?->name : null,
            'checked_out_at'    => $f->checked_out_at?->toIso8601String(),
            'folder'            => $f->relationLoaded('folder') ? ['id' => $f->folder?->id, 'name' => $f->folder?->name] : null,
            'uploaded_by'       => $f->relationLoaded('uploadedBy') ? ['id' => $f->uploadedBy?->id, 'name' => $f->uploadedBy?->name] : null,
            // UI-REDESIGN START: include custom metadata values in file API payload
            'metadata'          => $f->relationLoaded('metadata') ? $f->metadata->pluck('meta_value', 'meta_key') : null,
            'custom_fields'     => $f->relationLoaded('customFieldValues') ? $f->customFieldValues->map(fn ($value) => [
                'id'          => $value->custom_field_definition_id,
                'field_key'   => $value->field_key ?? $value->definition?->field_name,
                'label'       => $value->definition?->field_label ?? $value->field_key,
                'value'       => $value->display_value,
                'is_required' => (bool) ($value->definition?->is_required ?? false),
            ])->values() : null,
            // UI-REDESIGN END
            'permissions'       => $f->relationLoaded('permissions') ? $f->permissions->map(fn ($p) => [
                'employee_id' => $p->employee_id,
                'name'        => $p->employee?->name,
                'employee_code'=> $p->employee?->employee_code,
                'permission'  => $p->permission,
                'granted_at'  => $p->granted_at?->toIso8601String(),
            ]) : null,
            // UI-REDESIGN START: include approval state in file API payload
            'approval'          => $f->relationLoaded('approvals') ? $this->formatApproval($f->approvals->sortByDesc('requested_at')->first()) : null,
            // UI-REDESIGN END
            'created_at'        => $f->created_at?->toIso8601String(),
            'updated_at'        => $f->updated_at?->toIso8601String(),
        ];
    }

    // UI-REDESIGN START: document approval workflow formatter
    private function formatApproval(?DocumentApproval $approval): ?array
    {
        if (!$approval) {
            return null;
        }

        return [
            'id' => $approval->id,
            'status' => $approval->status,
            'comments' => $approval->comments,
            'decision_notes' => $approval->decision_notes,
            'due_at' => $approval->due_at?->toIso8601String(),
            'reminder_sent_at' => $approval->reminder_sent_at?->toIso8601String(),
            'escalated_at' => $approval->escalated_at?->toIso8601String(),
            'revision_requested_at' => $approval->revision_requested_at?->toIso8601String(),
            'revision_notes' => $approval->revision_notes,
            'requested_at' => $approval->requested_at?->toIso8601String(),
            'decided_at' => $approval->decided_at?->toIso8601String(),
            'file' => $approval->relationLoaded('file') && $approval->file ? [
                'id' => $approval->file->id,
                'name' => $approval->file->name,
                'document_type' => $approval->file->document_type,
                'folder' => $approval->file->folder?->name,
                'uploaded_by' => $approval->file->uploadedBy?->name,
            ] : null,
            'requested_by' => $approval->relationLoaded('requester') ? $approval->requester?->only(['id', 'name', 'employee_code']) : null,
            'assigned_to' => $approval->relationLoaded('assignee') ? $approval->assignee?->only(['id', 'name', 'employee_code']) : null,
            'decided_by' => $approval->relationLoaded('decisionMaker') ? $approval->decisionMaker?->only(['id', 'name', 'employee_code']) : null,
        ];
    }
    // UI-REDESIGN END
}
