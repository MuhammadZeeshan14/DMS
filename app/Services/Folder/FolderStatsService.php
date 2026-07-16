<?php

namespace App\Services\Folder;

use App\Models\Folder;
use App\Models\Employee;
use App\Support\UserDataScope;
use Illuminate\Support\Carbon;

class FolderStatsService
{
    /**
     * Full analytics for a folder (direct + nested tree), scoped to the viewer.
     *
     * @return array<string, mixed>
     */
    public function build(Folder $folder, Employee $user): array
    {
        $descendantIds = array_merge([$folder->id], $folder->getAllDescendantIds());
        $nestedIds     = array_values(array_diff($descendantIds, [$folder->id]));

        $directFiles = UserDataScope::publishedFiles($user)
            ->where('folder_id', $folder->id);

        $treeFiles = UserDataScope::publishedFiles($user)
            ->whereIn('folder_id', $descendantIds);

        $directCount = (clone $directFiles)->count();
        $treeCount   = (clone $treeFiles)->count();
        $directBytes = (int) (clone $directFiles)->sum('file_size');
        $treeBytes   = (int) (clone $treeFiles)->sum('file_size');
        $nestedBytes = max(0, $treeBytes - $directBytes);
        $nestedCount = max(0, $treeCount - $directCount);

        $allStatuses = UserDataScope::files($user)
            ->whereIn('folder_id', $descendantIds);

        $byStatus = [
            'published'      => (clone $allStatuses)->where('approval_status', 'published')->count(),
            'pending_dept'   => (clone $allStatuses)->where('approval_status', 'pending_dept')->count(),
            'pending_system' => (clone $allStatuses)->where('approval_status', 'pending_system')->count(),
            'rejected'       => (clone $allStatuses)->where('approval_status', 'rejected')->count(),
        ];

        $byType = (clone $treeFiles)
            ->selectRaw('document_type, COUNT(*) as total, SUM(file_size) as bytes')
            ->groupBy('document_type')
            ->orderByDesc('total')
            ->get()
            ->groupBy(fn ($r) => ($r->document_type === null || $r->document_type === '') ? 'Other' : $r->document_type)
            ->map(function ($group, $label) {
                $bytes = (int) $group->sum('bytes');

                return [
                    'label' => $label,
                    'total' => (int) $group->sum('total'),
                    'bytes' => $bytes,
                    'human' => $this->formatBytes($bytes),
                ];
            })
            ->sortByDesc('total')
            ->take(8)
            ->values()
            ->all();

        $topUploaders = (clone $treeFiles)
            ->with('uploadedBy:id,name')
            ->selectRaw('uploaded_by, COUNT(*) as total, SUM(file_size) as bytes')
            ->groupBy('uploaded_by')
            ->orderByDesc('total')
            ->limit(5)
            ->get()
            ->map(fn ($r) => [
                'name'  => $r->uploadedBy?->name ?? 'Unknown',
                'total' => (int) $r->total,
                'human' => $this->formatBytes((int) $r->bytes),
            ])
            ->all();

        $lastUpload = (clone $treeFiles)->latest('created_at')->value('created_at');

        $directSubfolders = UserDataScope::folders($user)
            ->where('parent_id', $folder->id)
            ->count();

        $nestedSubfolders = max(0, count($nestedIds));

        // Per immediate sub-folder rollup (for table Size column)
        $subFolderStats = $this->subFolderRollups($folder, $user);

        $uploadTrend = $this->uploadTrend((clone $treeFiles), 14);

        return [
            'direct_files'        => $directCount,
            'nested_files'        => $nestedCount,
            'total_files'         => $treeCount,
            'direct_bytes'        => $directBytes,
            'nested_bytes'        => $nestedBytes,
            'total_bytes'         => $treeBytes,
            'direct_size'         => $this->formatBytes($directBytes),
            'nested_size'         => $this->formatBytes($nestedBytes),
            'total_size'          => $this->formatBytes($treeBytes),
            'direct_subfolders'   => $directSubfolders,
            'nested_subfolders'   => $nestedSubfolders,
            'by_status'           => $byStatus,
            'by_type'             => $byType,
            'top_uploaders'       => $topUploaders,
            'last_upload_at'      => $lastUpload ? Carbon::parse($lastUpload) : null,
            'last_upload_human'   => $lastUpload ? Carbon::parse($lastUpload)->diffForHumans() : '—',
            'upload_trend'        => $uploadTrend,
            'sub_folder_stats'    => $subFolderStats,
        ];
    }

    /**
     * @return array<int, array{files:int, bytes:int, size:string, nested_files:int, nested_size:string}>
     */
    public function subFolderRollups(Folder $parent, Employee $user): array
    {
        $subs = UserDataScope::folders($user)
            ->where('parent_id', $parent->id)
            ->get(['id', 'name']);

        $out = [];
        foreach ($subs as $sub) {
            $ids = array_merge([$sub->id], $sub->getAllDescendantIds());
            $q = UserDataScope::publishedFiles($user)->whereIn('folder_id', $ids);
            $directQ = UserDataScope::publishedFiles($user)->where('folder_id', $sub->id);

            $bytes = (int) (clone $q)->sum('file_size');
            $files = (clone $q)->count();
            $directFiles = (clone $directQ)->count();

            $out[$sub->id] = [
                'files'        => $files,
                'direct_files' => $directFiles,
                'bytes'        => $bytes,
                'size'         => $this->formatBytes($bytes),
            ];
        }

        return $out;
    }

    private function uploadTrend($treeFilesQuery, int $days): array
    {
        $from = now()->subDays($days - 1)->startOfDay();
        $rows = (clone $treeFilesQuery)
            ->where('created_at', '>=', $from)
            ->selectRaw('DATE(created_at) as day, COUNT(*) as total')
            ->groupByRaw('DATE(created_at)')
            ->orderBy('day')
            ->pluck('total', 'day');

        $labels = [];
        $data   = [];
        for ($i = 0; $i < $days; $i++) {
            $day = $from->copy()->addDays($i)->toDateString();
            $labels[] = Carbon::parse($day)->format('d M');
            $data[]   = (int) ($rows[$day] ?? 0);
        }

        return compact('labels', 'data');
    }

    public function formatBytes(int $bytes): string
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
