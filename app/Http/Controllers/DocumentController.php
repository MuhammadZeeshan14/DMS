<?php
namespace App\Http\Controllers;

use App\Models\Folder;
use App\Services\Folder\FolderStatsService;
use App\Support\UserDataScope;
use Illuminate\Support\Facades\Auth;

class DocumentController extends Controller
{
    public function __construct(
        private FolderStatsService $folderStats,
    ) {}

    public function index()
    {
        $user = Auth::user();

        $folders = UserDataScope::rootFolders($user)
            ->withCount(['children as sub_folder_count' => fn ($q) => $q->where('is_deleted', false)])
            ->get()
            ->map(function ($folder) use ($user) {
                $descendantIds = array_merge([$folder->id], $folder->getAllDescendantIds());
                $folder->total_files = UserDataScope::publishedFiles($user)
                    ->whereIn('folder_id', $descendantIds)
                    ->count();
                $folder->total_bytes = (int) UserDataScope::publishedFiles($user)
                    ->whereIn('folder_id', $descendantIds)
                    ->sum('file_size');
                $folder->total_size = $this->folderStats->formatBytes($folder->total_bytes);
                return $folder;
            });

        $totals = [
            'folders' => $folders->count(),
            'files'   => UserDataScope::files($user)->count(),
        ];

        $sidebarFolders = UserDataScope::rootFolders($user)
            ->select('id', 'name', 'color')
            ->limit(10)
            ->get();

        return view('documents.index', compact('folders', 'totals', 'sidebarFolders'));
    }

    public function show(Folder $folder)
    {
        $this->authorize('view', $folder);

        $user = Auth::user();

        $folderAnalytics = $this->folderStats->build($folder, $user);
        $subRollups      = $folderAnalytics['sub_folder_stats'];

        $subFolders = UserDataScope::folders($user)
            ->where('parent_id', $folder->id)
            ->withCount([
                'files as file_count' => fn ($q) => $q->where('is_deleted', false),
                'children as sub_folder_count' => fn ($q) => $q->where('is_deleted', false),
            ])
            ->orderBy('name')
            ->get()
            ->each(function ($sub) use ($subRollups) {
                $roll = $subRollups[$sub->id] ?? null;
                $sub->tree_file_count = $roll['files'] ?? ($sub->file_count ?? 0);
                $sub->tree_size       = $roll['size'] ?? '0 B';
            });

        $files = UserDataScope::publishedFiles($user)
            ->where('folder_id', $folder->id)
            ->with('uploadedBy')
            ->orderByDesc('created_at')
            ->get();

        $stats = [
            'sub_folders'  => $folderAnalytics['direct_subfolders'],
            'direct_files' => $folderAnalytics['direct_files'],
            'total_files'  => $folderAnalytics['total_files'],
            'total_size'   => $folderAnalytics['total_size'],
            'direct_size'  => $folderAnalytics['direct_size'],
            'nested_size'  => $folderAnalytics['nested_size'],
            'nested_files' => $folderAnalytics['nested_files'],
        ];

        $breadcrumbs    = $this->buildBreadcrumbs($folder);
        $sidebarFolders = UserDataScope::rootFolders($user)->select('id', 'name', 'color')->limit(10)->get();

        return view('documents.folder', compact(
            'folder', 'subFolders', 'files', 'stats', 'folderAnalytics',
            'breadcrumbs', 'sidebarFolders'
        ));
    }

    public function subfolder(Folder $folder)
    {
        return $this->show($folder);
    }

    public function recent(\Illuminate\Http\Request $request)
    {
        $user = Auth::user();

        $period = $request->query('period', '30d');
        $query  = UserDataScope::files($user)->with(['uploadedBy', 'folder'])->orderByDesc('created_at');

        if ($period === 'today') {
            $query->whereBetween('created_at', [now()->startOfDay(), now()->endOfDay()]);
        } else {
            $query->where('approval_status', 'published')
                  ->where('created_at', '>=', now()->subDays(30));
        }

        $files = $query->paginate(20)->withQueryString();

        $sidebarFolders = UserDataScope::rootFolders($user)->select('id', 'name', 'color')->limit(10)->get();
        $periodLabel = $period === 'today' ? "Today's Uploads" : 'Recent Files';

        return view('documents.recent', compact('files', 'sidebarFolders', 'period', 'periodLabel'));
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
}
