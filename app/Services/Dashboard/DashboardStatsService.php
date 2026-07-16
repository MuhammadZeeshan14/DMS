<?php

namespace App\Services\Dashboard;

use App\Models\Employee;
use App\Models\SubDepartment;
use App\Support\UserContext;
use App\Support\UserDataScope;
use Illuminate\Support\Collection;

class DashboardStatsService
{
    public function build(UserContext $context): array
    {
        $employee = $context->employee;
        $files    = UserDataScope::files($employee);
        $folders  = UserDataScope::rootFolders($employee);

        $todayStart = now()->startOfDay();
        $todayEnd   = now()->endOfDay();

        $todaysQuery = (clone $files)->whereBetween('created_at', [$todayStart, $todayEnd]);
        $todaysCount = (clone $todaysQuery)->count();
        $todaysBytes = (int) (clone $todaysQuery)->sum('file_size');

        $storageBytes = (int) (clone $files)->sum('file_size');
        $quotaGb      = (float) config('dms.storage_quota_gb', 10);
        $quotaBytes   = $quotaGb > 0 ? (int) round($quotaGb * 1073741824) : 0;
        $storagePct   = $quotaBytes > 0
            ? min(100, round(($storageBytes / $quotaBytes) * 100, 1))
            : 0;

        $warnAt     = (int) config('dms.storage_warn_percent', 75);
        $criticalAt = (int) config('dms.storage_critical_percent', 90);
        $storageLevel = 'ok';
        if ($quotaBytes > 0) {
            if ($storagePct >= $criticalAt) {
                $storageLevel = 'critical';
            } elseif ($storagePct >= $warnAt) {
                $storageLevel = 'warn';
            }
        }

        $stats = [
            'root_folders'           => (clone $folders)->count(),
            'total_files'            => (clone $files)->count(),
            'unique_owners'          => (clone $files)->distinct('uploaded_by')->count('uploaded_by'),
            'file_types'             => (clone $files)->whereNotNull('file_type')->distinct('file_type')->count('file_type'),
            'pending_my_uploads'     => UserDataScope::files($employee)->where('uploaded_by', $employee->id)
                ->whereIn('approval_status', ['pending_dept', 'pending_system'])->count(),
            'pending_dept_approval'  => UserDataScope::pendingDeptApprovals($employee)->count(),
            'pending_system_approval'=> UserDataScope::pendingSystemApprovals($employee)->count(),
            'team_members'           => $this->teamMemberCount($context),
            'todays_uploads'         => $todaysCount,
            'todays_bytes'           => $todaysBytes,
            'todays_bytes_human'     => $this->formatBytes($todaysBytes),
            'storage_bytes'          => $storageBytes,
            'storage_human'          => $this->formatBytes($storageBytes),
            'storage_quota_bytes'    => $quotaBytes,
            'storage_quota_human'    => $quotaBytes > 0 ? $this->formatBytes($quotaBytes) : null,
            'storage_percent'        => $storagePct,
            'storage_level'          => $storageLevel,
            'storage_remaining_human'=> $quotaBytes > 0
                ? $this->formatBytes(max(0, $quotaBytes - $storageBytes))
                : null,
        ];

        $foldersList = (clone $folders)->get()->each(function ($folder) use ($employee) {
            $folder->sub_folder_count  = UserDataScope::folders($employee)
                ->where('parent_id', $folder->id)->count();
            $folder->direct_file_count = UserDataScope::files($employee)
                ->where('folder_id', $folder->id)->count();
            $folder->storage_bytes = (int) UserDataScope::files($employee)
                ->where('folder_id', $folder->id)
                ->sum('file_size');
            $folder->storage_human = $this->formatBytes($folder->storage_bytes);
        });

        return [
            'stats'           => $stats,
            'folders'         => $foldersList,
            'sub_departments' => $this->subDepartmentBreakdown($context),
            'recent_files'    => UserDataScope::files($employee)
                ->where('approval_status', 'published')
                ->with(['folder', 'uploadedBy'])
                ->latest()
                ->limit(8)
                ->get(),
            'todays_files'    => (clone $todaysQuery)
                ->with(['folder', 'uploadedBy'])
                ->latest()
                ->limit(8)
                ->get(),
            'team'            => $this->teamMembers($context),
        ];
    }

    private function teamMemberCount(UserContext $context): int
    {
        return $this->teamMembers($context)->count();
    }

    private function teamMembers(UserContext $context): Collection
    {
        $query = Employee::query()->where('is_active', true)->where('is_deleted', false);

        if ($context->isAdmin) {
            return $query->limit(10)->get(['id', 'name', 'email', 'sub_department_id']);
        }

        if ($context->dashboardType === UserContext::DASHBOARD_DEPT_ADMIN && $context->departmentId()) {
            return $query->whereHas('subDepartment', fn ($q) => $q->where('department_id', $context->departmentId()))
                ->limit(20)
                ->get(['id', 'name', 'email', 'sub_department_id']);
        }

        if ($context->subDepartmentId()) {
            return $query->where('sub_department_id', $context->subDepartmentId())
                ->where('id', '!=', $context->employee->id)
                ->whereDoesntHave('roles', fn ($r) => $r->where('role_name', 'Admin'))
                ->limit(10)
                ->get(['id', 'name', 'email', 'sub_department_id']);
        }

        return collect();
    }

    private function subDepartmentBreakdown(UserContext $context): Collection
    {
        if ($context->dashboardType !== UserContext::DASHBOARD_DEPT_ADMIN || !$context->departmentId()) {
            return collect();
        }

        return SubDepartment::where('department_id', $context->departmentId())
            ->where('is_deleted', false)
            ->get()
            ->map(function (SubDepartment $sub) use ($context) {
                $fileCount = UserDataScope::files($context->employee)
                    ->where('approval_status', 'published')
                    ->whereHas('uploadedBy', fn ($q) => $q->where('sub_department_id', $sub->id))
                    ->count();

                return [
                    'id'         => $sub->id,
                    'name'       => $sub->name,
                    'file_count' => $fileCount,
                    'user_count' => Employee::where('sub_department_id', $sub->id)->where('is_active', true)->count(),
                ];
            });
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
