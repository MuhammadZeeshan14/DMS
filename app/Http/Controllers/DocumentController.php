<?php
namespace App\Http\Controllers;

use App\Models\File;
use App\Models\Folder;
use App\Services\FolderManagementService;
use App\Support\UserDataScope;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class DocumentController extends Controller
{
    // UI-REDESIGN: recursive folder management service
    public function __construct(private FolderManagementService $folderService) {}

    public function index(Request $request)
    {
        $user = Auth::user();

        // UI-REDESIGN START: employee-accessible folder entry points
        $visibleFolderEntries = UserDataScope::folders($user)
            // UI-REDESIGN: load folder categories for document library badges
            ->with('category')
            ->withCount(['children as sub_folder_count' => fn ($q) => $q->where('is_deleted', false)])
            ->orderBy('name')
            ->get();

        $visibleFolderIds = $visibleFolderEntries->modelKeys();
        $folders = $visibleFolderEntries
            ->filter(fn ($folder) => ! $folder->parent_id || ! in_array($folder->parent_id, $visibleFolderIds, true))
            ->values()
            ->map(function ($folder) use ($user) {
                // UI-REDESIGN START: recursive root folder summary
                $descendantIds = array_merge([$folder->id], $folder->getAllDescendantIds());
                $folder->total_files = UserDataScope::files($user)
                    ->whereIn('folder_id', $descendantIds)
                    ->count();
                $folder->total_size = (int) UserDataScope::files($user)->whereIn('folder_id', $descendantIds)->sum('file_size');
                $folder->is_favorite = $folder->isFavoriteFor($user->id);
                // UI-REDESIGN END
                return $folder;
            });
        // UI-REDESIGN END

        // UI-REDESIGN START: favorite folder workspace summary
        $favoriteFolders = UserDataScope::folders($user)
            ->whereHas('favorites', fn ($query) => $query->where('employee_id', $user->id))
            ->withCount(['files', 'children'])
            ->orderBy('name')
            ->get();
        // UI-REDESIGN END

        $totals = [
            'folders' => $folders->count(),
            'files'   => UserDataScope::files($user)->count(),
        ];

        // UI-REDESIGN START: My Documents metadata and OCR scoped search
        $documentSearchFilters = $request->only([
            'title',
            'keywords',
            'document_number',
            'description',
            'classification',
            'status',
            'remarks',
            'ocr_text',
            'date_from',
            'date_to',
        ]);
        $documentSearchFilters = array_filter($documentSearchFilters, fn ($value) => trim((string) $value) !== '');
        $documentSearchTerm = trim(implode(' ', array_values(array_intersect_key($documentSearchFilters, array_flip(['title', 'keywords', 'document_number'])))));
        $documentSearchResults = null;
        if ($documentSearchFilters !== []) {
            $documentSearchResults = UserDataScope::files($user)
                ->with(['folder', 'uploadedBy', 'metadata'])
                ->when($request->filled('title'), fn ($query) => $query->where('name', 'like', '%'.$request->query('title').'%'))
                ->when($request->filled('keywords'), function ($query) use ($request) {
                    $term = $request->query('keywords');
                    $query->whereHas('metadata', fn ($metadata) =>
                        $metadata->whereIn('meta_key', ['tags', 'keywords'])
                            ->where('meta_value', 'like', "%{$term}%")
                    );
                })
                ->when($request->filled('document_number'), fn ($query) => $query->whereHas('metadata', fn ($metadata) =>
                    $metadata->where('meta_key', 'document_number')->where('meta_value', 'like', '%'.$request->query('document_number').'%')
                ))
                ->when($request->filled('description'), fn ($query) => $query->whereHas('metadata', fn ($metadata) =>
                    $metadata->where('meta_key', 'description')->where('meta_value', 'like', '%'.$request->query('description').'%')
                ))
                ->when($request->filled('classification'), fn ($query) => $query->whereHas('metadata', fn ($metadata) =>
                    $metadata->where('meta_key', 'classification')->where('meta_value', $request->query('classification'))
                ))
                ->when($request->filled('status'), fn ($query) => $query->whereHas('metadata', fn ($metadata) =>
                    $metadata->where('meta_key', 'status')->where('meta_value', $request->query('status'))
                ))
                ->when($request->filled('remarks'), fn ($query) => $query->whereHas('metadata', fn ($metadata) =>
                    $metadata->where('meta_key', 'remarks')->where('meta_value', 'like', '%'.$request->query('remarks').'%')
                ))
                ->when($request->filled('ocr_text'), fn ($query) => $query->whereHas('metadata', fn ($metadata) =>
                    $metadata->where('meta_key', 'ocr_text')->where('meta_value', 'like', '%'.$request->query('ocr_text').'%')
                ))
                ->when($request->filled('date_from'), fn ($query) => $query->whereDate('created_at', '>=', $request->query('date_from')))
                ->when($request->filled('date_to'), fn ($query) => $query->whereDate('created_at', '<=', $request->query('date_to')))
                ->orderByDesc('created_at')
                ->paginate(10, ['*'], 'documents_page')
                ->withQueryString();
        }
        // UI-REDESIGN END

        $sidebarFolders = UserDataScope::rootFolders($user)
            ->select('id', 'name', 'color')
            ->limit(10)
            ->get();

        return view('documents.index', compact('folders', 'favoriteFolders', 'totals', 'sidebarFolders', 'documentSearchTerm', 'documentSearchResults', 'documentSearchFilters'));
    }

    public function show(Folder $folder)
    {
        $this->authorize('view', $folder);

        $user = Auth::user();

        $subFolders = UserDataScope::folders($user)
            ->where('parent_id', $folder->id)
            ->withCount(['files as file_count' => fn ($q) => $q->where('is_deleted', false)])
            ->get();

        $files = UserDataScope::files($user)
            ->where('folder_id', $folder->id)
            ->with('uploadedBy')
            ->orderByDesc('created_at')
            ->get();

        // UI-REDESIGN START: recursive folder statistics in the workspace
        $recursiveStats = $this->folderService->statistics($folder);
        $stats = array_merge($recursiveStats, [
            'sub_folders' => $recursiveStats['direct_subfolders'],
            'total_size'  => $this->formatBytes($recursiveStats['total_size']),
            'is_favorite' => $folder->isFavoriteFor($user->id),
        ]);
        // UI-REDESIGN END

        $breadcrumbs    = $this->buildBreadcrumbs($folder);
        $sidebarFolders = UserDataScope::rootFolders($user)->select('id', 'name', 'color')->limit(10)->get();

        return view('documents.folder', compact('folder', 'subFolders', 'files', 'stats', 'breadcrumbs', 'sidebarFolders'));
    }

    public function subfolder(Folder $folder)
    {
        $this->authorize('view', $folder);

        $user = Auth::user();
        $folder->load(['parent']);

        $files = UserDataScope::files($user)
            ->where('folder_id', $folder->id)
            ->with(['uploadedBy'])
            ->orderByDesc('created_at')
            ->paginate(20);

        $typeBreakdown = UserDataScope::files($user)
            ->where('folder_id', $folder->id)
            ->selectRaw('document_type, COUNT(*) as count')
            ->groupBy('document_type')
            ->pluck('count', 'document_type');

        $recursiveStats = $this->folderService->statistics($folder);
        $typeBreakdown = $recursiveStats['file_types'];
        $stats = [
            'total_files' => $recursiveStats['total_files'],
            'file_types'  => $recursiveStats['file_types']->count(),
            'owners'      => $recursiveStats['owners'],
            'total_size'  => $this->formatBytes($recursiveStats['total_size']),
            'last_upload' => $recursiveStats['last_upload'],
            'is_favorite' => $folder->isFavoriteFor($user->id),
        ];

        $breadcrumbs    = $this->buildBreadcrumbs($folder);
        $sidebarFolders = UserDataScope::rootFolders($user)->select('id', 'name', 'color')->limit(10)->get();

        return view('documents.subfolder', compact('folder', 'files', 'typeBreakdown', 'stats', 'breadcrumbs', 'sidebarFolders'));
    }

    public function recent()
    {
        $user = Auth::user();

        $files = UserDataScope::files($user)
            ->where('created_at', '>=', now()->subDays(30))
            ->with(['uploadedBy', 'folder'])
            ->orderByDesc('created_at')
            ->paginate(20);

        $sidebarFolders = UserDataScope::rootFolders($user)->select('id', 'name', 'color')->limit(10)->get();

        return view('documents.recent', compact('files', 'sidebarFolders'));
    }

    public function createFolder()
    {
        $user = Auth::user();

        return view('documents.index', [
            'createFolder'   => true,
            'folders'        => UserDataScope::rootFolders($user)->get(),
            'totals'         => ['folders' => 0, 'files' => 0],
            'sidebarFolders' => UserDataScope::rootFolders($user)->select('id', 'name', 'color')->limit(10)->get(),
        ]);
    }

    public function buildBreadcrumbs(Folder $folder): array
    {
        $crumbs  = [];
        $current = $folder;
        while ($current) {
            $crumbs[] = [
                'id'    => $current->id,
                'name'  => $current->name,
                'label' => $current->name,
                'url'   => route('folder.show', $current->id),
            ];
            $current = $current->parent_id ? Folder::find($current->parent_id) : null;
        }

        return array_reverse($crumbs);
    }

    private function formatBytes(int $bytes): string
    {
        if ($bytes < 1024) {
            return $bytes . ' B';
        }
        if ($bytes < 1048576) {
            return round($bytes / 1024, 1) . ' KB';
        }
        if ($bytes < 1073741824) {
            return round($bytes / 1048576, 1) . ' MB';
        }

        return round($bytes / 1073741824, 2) . ' GB';
    }
}
