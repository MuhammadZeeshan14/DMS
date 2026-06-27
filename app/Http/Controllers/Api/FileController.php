<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\{ActivityLog, CustomFieldValue, DocumentPermission, File, Folder};
use App\Services\{CheckInOutService, FileUploadService};
use App\Support\UserDataScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

class FileController extends Controller
{
    public function __construct(
        private FileUploadService $svc,
        private CheckInOutService $checkInOutSvc
    ) {}

    public function upload(Request $request): JsonResponse
    {
        $this->authorize('create', File::class);

        $request->validate([
            'file'          => ['required', 'file', 'max:51200', 'mimes:pdf,doc,docx,xls,xlsx,ppt,pptx,jpg,jpeg,png,gif,txt,csv,zip'],
            'folder_id'     => 'required|exists:folders,id',
            'name'          => 'required|string|max:255',
            'document_type' => 'required|string|max:100',
            'description'   => 'nullable|string|max:2000',
            'tags'          => 'nullable|string|max:500',
            'effective_date'=> 'nullable|date',
            'expiry_date'   => 'nullable|date',
            'confidentiality'=>'nullable|in:public,internal,confidential',
            'permissions'   => 'nullable|array',
            'permissions.*.employee_id'=>'required_with:permissions|exists:employees,id',
            'permissions.*.permission' =>'required_with:permissions|in:view,download,edit,admin',
        ]);

        $folder = Folder::findOrFail($request->folder_id);
        $this->authorize('view', $folder);

        $result = $this->svc->upload($request->file('file'), $request->all(), $request->user()->id);
        ActivityLog::record('upload', $result['file'], [
            'is_duplicate'   => $result['is_duplicate'],
            'is_new_version' => $result['is_new_version'],
        ]);

        return response()->json([
            'data'           => $this->formatFile($result['file']),
            'is_duplicate'   => $result['is_duplicate'],
            'is_new_version' => $result['is_new_version'],
            'message'        => $result['is_duplicate'] ? 'Duplicate detected.' : ($result['is_new_version'] ? 'New version uploaded.' : 'File uploaded.'),
        ], $result['is_duplicate'] ? 200 : 201);
    }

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
        $file->load(['folder', 'uploadedBy', 'metadata', 'permissions.employee']);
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
            'description'    => 'nullable|string|max:2000',
            'tags'           => 'nullable|string|max:500',
            'effective_date' => 'nullable|date',
            'expiry_date'    => 'nullable|date',
            'confidentiality'=> 'sometimes|in:public,internal,confidential',
        ]);

        if (isset($v['name'])) {
            $file->update(['name' => $v['name']]);
            unset($v['name']);
        }
        if (isset($v['document_type'])) {
            $file->update(['document_type' => $v['document_type']]);
            unset($v['document_type']);
        }

        $file->setMetaBatch($v);

        foreach ($request->all() as $key => $value) {
            if (str_starts_with($key, 'custom_') && $value !== null && $value !== '') {
                CustomFieldValue::updateOrCreate(
                    ['file_id' => $file->id, 'field_key' => substr($key, 7)],
                    ['field_value' => $value]
                );
            }
        }

        ActivityLog::record('edit_metadata', $file);

        return response()->json(['data' => $this->formatFile($file->fresh(['metadata']))]);
    }

    public function updatePermissions(Request $request, File $file): JsonResponse
    {
        $this->authorize('share', $file);
        $v = $request->validate([
            'permissions'               => 'required|array',
            'permissions.*.employee_id' => 'required|exists:employees,id',
            'permissions.*.permission'  => 'required|in:view,download,edit,admin',
        ]);
        $this->svc->assignPermissions($file, $v['permissions'], $request->user()->id);
        ActivityLog::record('share', $file);

        return response()->json(['data' => $this->formatFile($file->fresh(['permissions.employee']))]);
    }

    public function versions(File $file): JsonResponse
    {
        $this->authorize('view', $file);
        $h = $file->getVersionHistory();

        return response()->json([
            'data'             => $h->map(fn ($f) => $this->formatFile($f)),
            'current_version'  => $file->version,
            'total_versions'   => $h->count(),
        ]);
    }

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
            'checked_out_at'    => $f->checked_out_at?->toIso8601String(),
            'folder'            => $f->relationLoaded('folder') ? ['id' => $f->folder?->id, 'name' => $f->folder?->name] : null,
            'uploaded_by'       => $f->relationLoaded('uploadedBy') ? ['id' => $f->uploadedBy?->id, 'name' => $f->uploadedBy?->name] : null,
            'metadata'          => $f->relationLoaded('metadata') ? $this->formatMetadata($f) : null,
            'permissions'       => $f->relationLoaded('permissions') ? $f->permissions->map(fn ($p) => [
                'employee_id' => $p->employee_id,
                'name'        => $p->employee?->name,
                'permission'  => $p->permission,
                'granted_at'  => $p->granted_at,
            ]) : null,
            'created_at'        => $f->created_at?->toIso8601String(),
            'updated_at'        => $f->updated_at?->toIso8601String(),
        ];
    }

    private function formatMetadata(File $f): array
    {
        $meta = $f->metadata->pluck('meta_value', 'meta_key')->all();

        if (($meta['confidentiality'] ?? 'internal') === 'confidential' && config('ai.skip_confidential', true)) {
            unset($meta['ocr_text']);
        }

        return $meta;
    }
}
