<?php
namespace App\Http\Controllers;

use App\Support\UserDataScope;
use Illuminate\Support\Facades\Auth;

class DashboardController extends Controller
{
    public function index()
    {
        $employee = Auth::user();
        $isAdmin  = UserDataScope::isAdmin($employee);

        if ($isAdmin) {
            $stats = [
                'root_folders'  => UserDataScope::rootFolders($employee)->count(),
                'total_files'   => UserDataScope::files($employee)->count(),
                'unique_owners' => UserDataScope::files($employee)->distinct('uploaded_by')->count('uploaded_by'),
                'file_types'    => UserDataScope::files($employee)->whereNotNull('file_type')->distinct('file_type')->count('file_type'),
            ];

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
            $stats = [
                'root_folders'  => UserDataScope::rootFolders($employee)->count(),
                'total_files'   => UserDataScope::files($employee)->count(),
                'unique_owners' => 1,
                'file_types'    => UserDataScope::files($employee)
                    ->whereNotNull('file_type')
                    ->distinct('file_type')
                    ->count('file_type'),
            ];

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

        return view('dashboard.index', compact('stats', 'folders', 'sidebarFolders', 'breadcrumbs', 'isAdmin'));
    }
}
