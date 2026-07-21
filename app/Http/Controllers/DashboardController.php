<?php
namespace App\Http\Controllers;

use App\Models\{DocumentApproval, Folder};
use App\Support\UserDataScope;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function index()
    {
        $employee = Auth::user();
        $isAdmin  = UserDataScope::isAdmin($employee);

        if ($isAdmin) {
            // UI-REDESIGN START: complete SRS dashboard metrics
            $visibleFiles = UserDataScope::files($employee)->latestVersions();
            $stats = [
                'root_folders'  => UserDataScope::rootFolders($employee)->count(),
                'total_files'   => (clone $visibleFiles)->count(),
                'today_uploads' => (clone $visibleFiles)->whereDate('created_at', now()->toDateString())->count(),
                'pending_approvals' => DocumentApproval::where('status', 'pending')->whereIn('file_id', (clone $visibleFiles)->select('files.id'))->count(),
                'approved_docs' => $this->metadataCount((clone $visibleFiles), 'status', 'approved'),
                'expired_docs' => $this->dateMetadataDueCount((clone $visibleFiles), 'expiry_date'),
                'archived_docs' => $this->metadataCount((clone $visibleFiles), 'status', 'archived'),
                'storage_bytes' => (int) (clone $visibleFiles)->sum('file_size'),
                'unique_owners' => (clone $visibleFiles)->distinct('uploaded_by')->count('uploaded_by'),
                'file_types'    => (clone $visibleFiles)->whereNotNull('file_type')->distinct('file_type')->count('file_type'),
            ];
            // UI-REDESIGN END

            $folders = UserDataScope::rootFolders($employee)
                ->get()
                ->each(function ($folder) {
                    $folder->sub_folder_count  = $folder->children()->where('is_deleted', false)->count();
                    $folder->direct_file_count = $folder->files()->where('is_deleted', false)->count();
                });

            $sidebarFolders = UserDataScope::rootFolders($employee)
                ->select('id', 'name', 'color')
                ->limit(20)
                ->get();
        } else {
            // UI-REDESIGN START: complete SRS dashboard metrics
            $visibleFiles = UserDataScope::files($employee)->latestVersions();
            $stats = [
                'root_folders'  => UserDataScope::rootFolders($employee)->count(),
                'total_files'   => (clone $visibleFiles)->count(),
                'today_uploads' => (clone $visibleFiles)->whereDate('created_at', now()->toDateString())->count(),
                'pending_approvals' => DocumentApproval::where('status', 'pending')->whereIn('file_id', (clone $visibleFiles)->select('files.id'))->count(),
                'approved_docs' => $this->metadataCount((clone $visibleFiles), 'status', 'approved'),
                'expired_docs' => $this->dateMetadataDueCount((clone $visibleFiles), 'expiry_date'),
                'archived_docs' => $this->metadataCount((clone $visibleFiles), 'status', 'archived'),
                'storage_bytes' => (int) (clone $visibleFiles)->sum('file_size'),
                'unique_owners' => 1,
                'file_types'    => (clone $visibleFiles)
                    ->whereNotNull('file_type')
                    ->distinct('file_type')
                    ->count('file_type'),
            ];
            // UI-REDESIGN END

            $folders = UserDataScope::rootFolders($employee)
                ->get()
                ->each(function ($folder) use ($employee) {
                    $folder->sub_folder_count  = $folder->children()
                        ->where('is_deleted', false)
                        ->where('created_by', $employee->id)
                        ->count();
                    $folder->direct_file_count = $folder->files()
                        ->where('is_deleted', false)
                        ->where('uploaded_by', $employee->id)
                        ->count();
                });

            $sidebarFolders = UserDataScope::rootFolders($employee)
                ->select('id', 'name', 'color')
                ->limit(10)
                ->get();
        }

        $breadcrumbs = [
            ['label' => 'Dashboard', 'url' => route('dashboard')],
        ];

        // UI-REDESIGN START: dashboard workflow activity and chart data
        $recentFiles = UserDataScope::files($employee)
            ->latestVersions()
            ->with(['folder:id,name', 'uploadedBy:id,name', 'metadata'])
            ->latest()
            ->limit(6)
            ->get();
        $recentActivities = UserDataScope::activity($employee)
            ->with('employee:id,name,employee_code')
            ->latest()
            ->limit(6)
            ->get();
        $favoriteFolders = Folder::query()
            ->whereIn('id', UserDataScope::folders($employee)->select('folders.id'))
            ->whereHas('favorites', fn ($query) => $query->where('employee_id', $employee->id))
            ->withCount(['files', 'children'])
            ->limit(6)
            ->get();
        $favoriteDocuments = UserDataScope::files($employee)
            ->latestVersions()
            ->with(['folder:id,name', 'metadata'])
            ->whereHas('favorites', fn ($query) => $query->where('employee_id', $employee->id))
            ->latest('updated_at')
            ->limit(6)
            ->get();
        $workflowStatus = DB::table('files_metadata')
            ->where('meta_key', 'status')
            ->whereIn('file_id', UserDataScope::files($employee)->latestVersions()->select('files.id'))
            ->selectRaw("COALESCE(NULLIF(meta_value, ''), 'active') as label, COUNT(*) as count")
            ->groupBy('label')
            ->orderByDesc('count')
            ->limit(6)
            ->pluck('count', 'label');
        $uploadTrend = UserDataScope::files($employee)
            ->latestVersions()
            ->where('created_at', '>=', now()->subDays(6)->startOfDay())
            ->selectRaw('DATE(created_at) as day, COUNT(*) as count')
            ->groupBy('day')
            ->pluck('count', 'day');
        // UI-REDESIGN END

        return view('dashboard.index', compact('stats', 'folders', 'sidebarFolders', 'breadcrumbs', 'isAdmin', 'recentFiles', 'recentActivities', 'favoriteFolders', 'favoriteDocuments', 'workflowStatus', 'uploadTrend'));
    }

    // UI-REDESIGN START: dashboard metadata aggregation helpers
    private function metadataCount($fileQuery, string $key, string $value): int
    {
        return DB::table('files_metadata')
            ->where('meta_key', $key)
            ->where('meta_value', $value)
            ->whereIn('file_id', $fileQuery->select('files.id'))
            ->count();
    }

    private function dateMetadataDueCount($fileQuery, string $key): int
    {
        return DB::table('files_metadata')
            ->where('meta_key', $key)
            ->whereDate('meta_value', '<=', now()->toDateString())
            ->whereIn('file_id', $fileQuery->select('files.id'))
            ->count();
    }
    // UI-REDESIGN END
}
