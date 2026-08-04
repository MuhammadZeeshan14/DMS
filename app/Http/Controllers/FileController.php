<?php
namespace App\Http\Controllers;

use App\Http\Requests\UploadFileRequest;
use App\Http\Resources\FileResource;
use App\Models\{DocumentApproval, DocumentFavorite, Employee, File};
use App\Models\Folder;
use App\Services\CheckInOutService;
use App\Services\DocumentApprovalService;
use App\Services\FileUploadService;
use App\Services\FileMetadataService;
use App\Support\UserDataScope;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class FileController extends Controller
{
    public function __construct(
        private FileUploadService $uploadService,
        private CheckInOutService $checkInOutService,
        private FileMetadataService $metadataService,
        private DocumentApprovalService $approvalService
    ) {}

    public function create()
    {
        return redirect()->route('documents.index')->with('info', 'Use the Upload button to add files.');
    }

    public function show(File $file)
    {
        $this->authorize('view', $file);

        $file->load(['folder.parent', 'uploadedBy', 'metadata', 'customFieldValues.definition', 'permissions.employee', 'approvals.requester', 'approvals.assignee', 'approvals.decisionMaker', 'comments.employee', 'externalLinks.creator']);
        $file->setMeta('last_accessed_at', now()->toIso8601String());

        $breadcrumbs = [];
        if ($file->folder?->parent) {
            $breadcrumbs[$file->folder->parent->name] = route('folder.show', $file->folder->parent->id);
        }
        if ($file->folder) {
            $breadcrumbs[$file->folder->name] = route('folder.show', $file->folder->id);
        }
        $breadcrumbs[$file->name] = '#';

        $sidebarFolders = UserDataScope::rootFolders()
            ->select('id', 'name', 'color')
            ->limit(10)
            ->get();
        // UI-REDESIGN START: document approval reviewer options
        $approvalReviewers = Employee::active()
            ->whereHas('permissions', fn ($permission) => $permission->where('permission_name', 'approve_files'))
            ->select('id', 'name', 'employee_code')
            ->orderBy('name')
            ->get();
        // UI-REDESIGN END

        return view('documents.preview', compact('file', 'breadcrumbs', 'sidebarFolders', 'approvalReviewers'));
    }

    // UI-REDESIGN START: inline document viewer stream
    public function previewStream(File $file)
    {
        $this->authorize('view', $file);

        if ($file->virus_scan_status === 'infected') {
            abort(403, 'File is not available.');
        }

        $disk = config('filesystems.default', 'local');
        abort_unless(\Storage::disk($disk)->exists($file->file_path), 404);

        return \Storage::disk($disk)->response($file->file_path, $file->name, [
            'Content-Disposition' => 'inline; filename="' . addslashes($file->name) . '"',
        ]);
    }
    // UI-REDESIGN END

    public function edit(File $file)
    {
        $this->authorize('update', $file);

        $file->load(['folder', 'metadata', 'customFieldValues.definition']);

        // UI-REDESIGN START: complete metadata editor data
        $metadataFields = FileMetadataService::FIELD_DEFINITIONS;
        $metadataValues = $file->metadataMap();
        $customFields = $this->metadataService->customFieldDefinitions($file->document_type);
        $customFieldValues = $file->customFieldValues
            ->filter(fn ($value) => $value->custom_field_definition_id)
            ->pluck('display_value', 'custom_field_definition_id');
        // UI-REDESIGN END

        $sidebarFolders = UserDataScope::rootFolders()
            ->select('id', 'name', 'color')
            ->limit(10)
            ->get();

        return view('documents.edit', compact('file', 'customFields', 'customFieldValues', 'metadataFields', 'metadataValues', 'sidebarFolders'));
    }

    public function update(Request $request, File $file)
    {
        $this->authorize('update', $file);

        $validated = $request->validate([
            'name'            => 'required|string|max:255',
            'document_type'   => 'nullable|string|max:100',
        ] + FileMetadataService::validationRules());

        $file->update([
            'name'          => $validated['name'],
            'document_type' => $validated['document_type'] ?? $file->document_type,
        ]);

        // UI-REDESIGN START: complete SRS metadata update workflow
        $this->metadataService->sync($file, $validated);
        // UI-REDESIGN END

        \App\Models\ActivityLog::record('edit_metadata', $file);

        return redirect()->route('files.show', $file->id)
            ->with('success', 'File details updated successfully.');
    }

    public function upload(UploadFileRequest $request)
    {
        $this->authorize('create', File::class);

        $folder = Folder::findOrFail($request->folder_id);
        $folder = \App\Support\UserDataScope::resolveUploadTargetFolder($request->user(), $folder);
        // UI-REDESIGN: upload target hierarchy guard
        abort_unless(\App\Support\UserDataScope::canUploadToFolder($request->user(), $folder), 403);

        $payload = $request->validated();
        $payload['folder_id'] = $folder->id;
        $result = $this->uploadService->upload(
            uploadedFile: $request->file('file'),
            data:         $payload,
            uploadedBy:   Auth::id()
        );

        \App\Models\ActivityLog::record('upload', $result['file'], [
            'is_duplicate'   => $result['is_duplicate'],
            'is_new_version' => $result['is_new_version'],
        ]);

        if ($request->expectsJson()) {
            return response()->json([
                'success'        => true,
                'is_duplicate'   => $result['is_duplicate'],
                'is_new_version' => $result['is_new_version'],
                'file'           => new FileResource($result['file']),
                'message'        => $result['is_duplicate']
                    ? 'Duplicate detected — returning existing file.'
                    : ($result['is_new_version'] ? 'New version uploaded.' : 'File uploaded successfully.'),
                'redirect'       => route('folder.show', $folder->id),
            ]);
        }

        return redirect()->route('folder.show', $folder->id)
            ->with('success', 'File uploaded successfully.');
    }

    public function download(File $file)
    {
        $this->authorize('download', $file);

        if ($file->virus_scan_status === 'infected') {
            return back()->with('error', 'File is not available — flagged by virus scan.');
        }

        $file->setMeta('download_count', (int) $file->getMeta('download_count', 0) + 1);
        $file->setMeta('last_accessed_at', now()->toIso8601String());

        \App\Models\ActivityLog::record('download', $file);

        try {
            $url = $this->uploadService->generateDownloadUrl($file);

            return redirect($url);
        } catch (\Exception $e) {
            $disk = config('filesystems.default', 'local');
            if (!\Storage::disk($disk)->exists($file->file_path)) {
                return back()->with('error', 'File not found on storage. Contact your administrator.');
            }

            return \Storage::disk($disk)->download(
                $file->file_path,
                $file->getMeta('original_filename') ?? $file->name
            );
        }
    }

    public function stream(Request $request, File $file)
    {
        if (!$request->hasValidSignature()) {
            abort(403, 'This download link has expired. Please request a new one.');
        }

        if ($file->virus_scan_status === 'infected') {
            abort(403, 'File is not available.');
        }

        return \Storage::disk(config('filesystems.default'))
            ->download($file->file_path, $file->name);
    }

    public function destroy(File $file)
    {
        $this->authorize('delete', $file);

        $folderId = $file->folder_id;
        $file->update(['is_deleted' => true]);
        $file->delete();

        \App\Models\ActivityLog::record('delete', $file, ['name' => $file->name]);

        return redirect()->route('folder.show', $folderId)
            ->with('success', "\"$file->name\" deleted.");
    }

    public function checkout(File $file)
    {
        $this->authorize('checkout', $file);

        $result = $this->checkInOutService->checkOut($file, Auth::id());

        return back()->with($result['success'] ? 'success' : 'error', $result['message']);
    }

    public function checkin(Request $request, File $file)
    {
        $this->authorize('checkin', $file);
        $request->validate(['file' => 'required|file|max:51200']);

        $newFile = $this->checkInOutService->checkIn(
            $file,
            $request->file('file'),
            Auth::id(),
            $request->except('file')
        );

        return redirect()->route('files.show', $newFile->id)
            ->with('success', "Checked in as version {$newFile->version}.");
    }

    // UI-REDESIGN START: web document approval workflow actions
    public function submitApproval(Request $request, File $file)
    {
        $this->authorize('submitApproval', $file);
        $validated = $request->validate([
            'assigned_to' => 'nullable|exists:employees,id',
            'comments' => 'nullable|string|max:2000',
            'due_at' => 'nullable|date',
        ]);

        $this->approvalService->submit($file, $request->user(), $validated['assigned_to'] ?? null, $validated['comments'] ?? null, $validated['due_at'] ?? null);

        return back()->with('success', 'Document submitted for approval.');
    }

    public function approve(DocumentApproval $approval, Request $request)
    {
        $approval->load('file');
        $this->authorize('approve', $approval->file);
        $validated = $request->validate(['decision_notes' => 'nullable|string|max:2000']);
        $this->approvalService->approve($approval, $request->user(), $validated['decision_notes'] ?? null);

        return back()->with('success', 'Document approved.');
    }

    public function reject(DocumentApproval $approval, Request $request)
    {
        $approval->load('file');
        $this->authorize('approve', $approval->file);
        $validated = $request->validate(['decision_notes' => 'nullable|string|max:2000']);
        $this->approvalService->reject($approval, $request->user(), $validated['decision_notes'] ?? null);

        return back()->with('success', 'Document rejected.');
    }

    public function requestRevision(DocumentApproval $approval, Request $request)
    {
        $approval->load('file');
        $this->authorize('approve', $approval->file);
        $validated = $request->validate(['decision_notes' => 'nullable|string|max:2000']);
        $this->approvalService->requestRevision($approval, $request->user(), $validated['decision_notes'] ?? null);

        return back()->with('success', 'Document revision requested.');
    }
    // UI-REDESIGN END

    // UI-REDESIGN START: document favorite web actions
    public function favorite(Request $request, File $file)
    {
        $this->authorize('view', $file);
        DocumentFavorite::firstOrCreate(['file_id' => $file->id, 'employee_id' => $request->user()->id]);
        \App\Models\ActivityLog::record('favorite_document', $file);

        return back()->with('success', 'Document added to favorites.');
    }

    public function unfavorite(Request $request, File $file)
    {
        $this->authorize('view', $file);
        DocumentFavorite::where('file_id', $file->id)->where('employee_id', $request->user()->id)->delete();
        \App\Models\ActivityLog::record('unfavorite_document', $file);

        return back()->with('success', 'Document removed from favorites.');
    }
    // UI-REDESIGN END

    public function checkId(Request $request)
    {
        $id        = $request->get('file_id');
        $excludeId = $request->get('exclude_file_id');
        $fileIds   = UserDataScope::files()->pluck('id');

        $exists = DB::table('files_metadata')
            ->where('meta_key', 'file_id')
            ->where('meta_value', $id)
            ->when($fileIds->isNotEmpty(), fn ($q) => $q->whereIn('file_id', $fileIds))
            ->when($fileIds->isEmpty(), fn ($q) => $q->whereRaw('1 = 0'))
            ->when($excludeId, fn ($q) => $q->where('file_id', '!=', $excludeId))
            ->exists();

        return response()->json([
            'available' => !$exists,
            'message'   => $exists ? 'This ID is already taken.' : 'ID is available.',
        ]);
    }

    public function generateId(Request $request)
    {
        $year    = now()->year;
        $fileIds = UserDataScope::files()->pluck('id');

        $lastSeq = DB::table('files_metadata')
            ->where('meta_key', 'file_id')
            ->where('meta_value', 'LIKE', "FILE-{$year}-%")
            ->when($fileIds->isNotEmpty(), fn ($q) => $q->whereIn('file_id', $fileIds))
            ->count();

        $newId = sprintf('FILE-%d-%05d', $year, $lastSeq + 1);

        return response()->json(['file_id' => $newId]);
    }
}
