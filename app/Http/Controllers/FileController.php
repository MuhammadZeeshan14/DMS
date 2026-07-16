<?php
namespace App\Http\Controllers;

use App\Http\Requests\UploadFileRequest;
use App\Http\Resources\FileResource;
use App\Models\File;
use App\Models\Folder;
use App\Services\CheckInOutService;
use App\Services\FileUploadService;
use App\Support\UploadedDocumentRules;
use App\Support\UserDataScope;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class FileController extends Controller
{
    public function __construct(
        private FileUploadService $uploadService,
        private CheckInOutService $checkInOutService
    ) {}

    public function create()
    {
        return redirect()->route('documents.index')->with('info', 'Use the Upload button to add files.');
    }

    public function show(File $file)
    {
        $this->authorize('view', $file);

        $file->load(['folder.parent', 'uploadedBy', 'metadata', 'permissions.employee', 'workflowEvents.actor', 'customFieldValues.definition']);
        $file->setMeta('last_accessed_at', now()->toIso8601String());
        \App\Models\ActivityLog::record('view', $file);

        $approvalService = app(\App\Services\Approval\DocumentApprovalService::class);
        $workflowSteps   = $approvalService->stepProgress($file);
        $canResubmit     = $approvalService->canResubmit($file, Auth::user());
        $canApproveDept  = $approvalService->canApproveDept($file, Auth::user());
        $canApproveSystem = $approvalService->canApproveSystem($file, Auth::user());

        $breadcrumbs = [];
        if ($file->folder) {
            $current = $file->folder;
            $chain   = [];
            while ($current) {
                $chain[] = ['id' => $current->id, 'name' => $current->name];
                $current = $current->parent_id ? Folder::find($current->parent_id) : null;
            }
            $breadcrumbs = array_reverse($chain);
        }

        $previewUrl = null;
        $previewKind = null; // 'image' | 'pdf'
        $ext = strtolower(pathinfo($file->name, PATHINFO_EXTENSION));
        if (in_array($ext, ['pdf', 'jpg', 'jpeg', 'png', 'gif', 'webp'], true) && $file->virusScanAllowsAccess()) {
            $previewUrl = \Illuminate\Support\Facades\URL::temporarySignedRoute(
                'files.stream',
                now()->addMinutes(30),
                ['file' => $file->id, 'inline' => 1]
            );
            $previewKind = $ext === 'pdf' ? 'pdf' : 'image';
        }

        $sidebarFolders = UserDataScope::rootFolders()
            ->select('id', 'name', 'color')
            ->limit(10)
            ->get();

        return view('documents.preview', compact(
            'file', 'breadcrumbs', 'sidebarFolders', 'previewUrl', 'previewKind',
            'workflowSteps', 'canResubmit', 'canApproveDept', 'canApproveSystem'
        ));
    }

    public function edit(File $file)
    {
        $this->authorize('update', $file);

        $file->load(['folder', 'metadata', 'customFieldValues.definition']);

        $customFields = \App\Models\CustomFieldDefinition::where('document_type', $file->document_type)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get();

        $sidebarFolders = UserDataScope::rootFolders()
            ->select('id', 'name', 'color')
            ->limit(10)
            ->get();

        return view('documents.edit', compact('file', 'customFields', 'sidebarFolders'));
    }

    public function update(Request $request, File $file)
    {
        $this->authorize('update', $file);

        $validated = $request->validate([
            'name'               => 'required|string|max:255',
            'document_type'      => 'nullable|string|max:100',
            'description'        => 'nullable|string|max:2000',
            'tags'               => 'nullable|string|max:500',
            'effective_date'     => 'nullable|date',
            'expiry_date'        => 'nullable|date',
            'confidentiality'    => 'nullable|in:public,internal,confidential',
            'barcode_value'      => 'nullable|string|max:255',
            'reference_number'   => 'nullable|string|max:255',
            'remarks'            => 'nullable|string|max:2000',
            'owner_name'         => 'nullable|string|max:255',
            'file_id'            => 'nullable|string|max:100',
            'custom_fields'      => 'nullable|array',
        ]);

        $file->update([
            'name'          => $validated['name'],
            'document_type' => $validated['document_type'] ?? $file->document_type,
        ]);

        foreach ([
            'description', 'tags', 'effective_date', 'expiry_date', 'confidentiality',
            'barcode_value', 'reference_number', 'remarks', 'owner_name', 'file_id',
        ] as $metaKey) {
            if (array_key_exists($metaKey, $validated)) {
                $file->setMeta($metaKey, (string) ($validated[$metaKey] ?? ''));
            }
        }

        if (!empty($validated['custom_fields'])) {
            foreach ($validated['custom_fields'] as $defId => $value) {
                if (is_array($value)) {
                    $value = end($value);
                }
                $file->customFieldValues()->updateOrCreate(
                    ['custom_field_definition_id' => $defId],
                    [
                        'value'       => $value,
                        'field_value' => $value,
                        'field_key'   => optional(
                            \App\Models\CustomFieldDefinition::find($defId)
                        )->field_name,
                    ]
                );
            }
        }

        \App\Models\ActivityLog::record('edit_metadata', $file);

        try {
            (new \App\Jobs\AutoIndexJob($file->fresh(['metadata', 'customFieldValues'])))->handle();
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning("Reindex after metadata edit failed for file {$file->id}: " . $e->getMessage());
        }

        return redirect()->route('files.show', $file->id)
            ->with('success', 'File details updated successfully.');
    }

    public function upload(UploadFileRequest $request)
    {
        $this->authorize('create', File::class);

        $folder = Folder::findOrFail($request->folder_id);
        $this->authorize('view', $folder);

        $result = $this->uploadService->upload(
            uploadedFile: $request->file('file'),
            data:         $request->validated(),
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
                'redirect'       => route('folder.show', $request->folder_id),
            ]);
        }

        return redirect()->route('folder.show', $request->folder_id)
            ->with('success', 'File uploaded successfully.');
    }

    public function download(File $file)
    {
        $this->authorize('download', $file);

        if (! $file->virusScanAllowsAccess()) {
            return back()->with('error', $file->virusScanBlockMessage());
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

        if (! Auth::check()) {
            abort(403, 'Authentication required.');
        }

        if ($file->is_deleted) {
            abort(404);
        }

        $this->authorize('download', $file);

        if (! $file->virusScanAllowsAccess()) {
            abort(403, $file->virusScanBlockMessage());
        }

        $disk = \Storage::disk(config('filesystems.default'));
        if (!$disk->exists($file->file_path)) {
            abort(404, 'File not found.');
        }

        $safeName = UploadedDocumentRules::safeFilename($file->getMeta('original_filename') ?? $file->name);
        $mime     = UploadedDocumentRules::trustedMimeForFile($file);

        if ($request->boolean('inline')) {
            return response()->file($disk->path($file->file_path), [
                'Content-Type'              => $mime,
                'Content-Disposition'       => 'inline; filename="' . $safeName . '"',
                'X-Content-Type-Options'    => 'nosniff',
            ]);
        }

        return $disk->download(
            $file->file_path,
            $file->getMeta('original_filename') ?? $file->name
        );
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
        $request->validate(['file' => UploadedDocumentRules::validationRule()]);

        $newFile = $this->checkInOutService->checkIn(
            $file,
            $request->file('file'),
            Auth::id(),
            $request->except('file')
        );

        return redirect()->route('files.show', $newFile->id)
            ->with('success', "Checked in as version {$newFile->version}.");
    }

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
