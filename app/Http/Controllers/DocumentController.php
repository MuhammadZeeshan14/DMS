<?php
namespace App\Http\Controllers;

use App\Models\File;
use App\Models\Folder;
use App\Services\FolderManagementService;
use App\Support\UserDataScope;
use Illuminate\Support\Facades\Auth;

class DocumentController extends Controller
{
    // UI-REDESIGN: recursive folder management service
    public function __construct(private FolderManagementService $folderService) {}

    public function index()
    {
        $user = Auth::user();

        $folders = UserDataScope::rootFolders($user)
            // UI-REDESIGN: load folder categories for document library badges
            ->with('category')
            ->withCount(['children as sub_folder_count' => fn ($q) => $q->where('is_deleted', false)])
            ->get()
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

        $sidebarFolders = UserDataScope::rootFolders($user)
            ->select('id', 'name', 'color')
            ->limit(10)
            ->get();

        return view('documents.index', compact('folders', 'favoriteFolders', 'totals', 'sidebarFolders'));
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
