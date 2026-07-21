<?php

namespace App\Services;

use App\Models\{ActivityLog, Employee, File};
use App\Support\UserDataScope;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ReportAnalyticsService
{
    // UI-REDESIGN START: scoped reports and analytics service
    public function dashboard(Employee $employee, ?string $from = null, ?string $to = null): array
    {
        [$start, $end] = $this->dateRange($from, $to);
        $files = UserDataScope::files($employee)->whereBetween('created_at', [$start, $end]);
        $allVisibleFiles = UserDataScope::files($employee);
        $activity = UserDataScope::activity($employee)->whereBetween('created_at', [$start, $end]);

        return [
            'range' => ['from' => $start->toDateString(), 'to' => $end->toDateString()],
            'summary' => [
                'documents_uploaded' => (clone $files)->count(),
                'storage_bytes' => (int) (clone $files)->sum('file_size'),
                'downloads' => (clone $activity)->where('action', 'download')->count(),
                'active_users' => (clone $activity)->distinct('employee_id')->count('employee_id'),
                'visible_documents' => (clone $allVisibleFiles)->count(),
                'pending_approvals' => DB::table('document_approvals')->where('status', 'pending')
                    ->whereIn('file_id', (clone $allVisibleFiles)->select('files.id'))
                    ->count(),
            ],
            'document_types' => $this->documentTypes((clone $files)),
            'statuses' => $this->metadataBreakdown((clone $allVisibleFiles), 'status'),
            'classifications' => $this->metadataBreakdown((clone $allVisibleFiles), 'classification'),
            'upload_trend' => $this->trend((clone $files), 'created_at', $start, $end),
            'activity_trend' => $this->activityTrend((clone $activity), $start, $end),
            'top_contributors' => $this->topContributors((clone $allVisibleFiles), $start, $end),
            'recent_activity' => (clone $activity)->with('employee:id,name,employee_code')->limit(12)->get(),
        ];
    }

    public function exportRows(Employee $employee, ?string $from = null, ?string $to = null): Collection
    {
        [$start, $end] = $this->dateRange($from, $to);

        return UserDataScope::files($employee)
            ->with(['folder:id,name', 'uploadedBy:id,name,employee_code', 'metadata'])
            ->whereBetween('created_at', [$start, $end])
            ->orderByDesc('created_at')
            ->get()
            ->map(function (File $file) {
                $meta = $file->metadataMap();

                return [
                    'document_id' => $meta->get('file_id') ?? $file->id,
                    'name' => $file->name,
                    'document_type' => $file->document_type,
                    'status' => $meta->get('status', 'active'),
                    'classification' => $meta->get('classification'),
                    'folder' => $file->folder?->name,
                    'uploaded_by' => $file->uploadedBy?->name,
                    'file_size' => $file->file_size,
                    'version' => $file->version,
                    'created_at' => $file->created_at?->toIso8601String(),
                ];
            });
    }

    public function csv(Employee $employee, ?string $from = null, ?string $to = null): string
    {
        $rows = $this->exportRows($employee, $from, $to);
        $handle = fopen('php://temp', 'r+');
        fputcsv($handle, ['Document ID', 'Name', 'Type', 'Status', 'Classification', 'Folder', 'Uploaded By', 'Size Bytes', 'Version', 'Uploaded At']);
        foreach ($rows as $row) {
            fputcsv($handle, array_values($row));
        }
        rewind($handle);
        $csv = stream_get_contents($handle);
        fclose($handle);

        return $csv ?: '';
    }

    private function dateRange(?string $from, ?string $to): array
    {
        $end = $to ? Carbon::parse($to)->endOfDay() : now()->endOfDay();
        $start = $from ? Carbon::parse($from)->startOfDay() : $end->copy()->subDays(29)->startOfDay();

        if ($start->greaterThan($end)) {
            [$start, $end] = [$end->copy()->startOfDay(), $start->copy()->endOfDay()];
        }

        return [$start, $end];
    }

    private function documentTypes($query): Collection
    {
        return $query->selectRaw("COALESCE(document_type, file_type, 'Unclassified') as label, COUNT(*) as count")
            ->groupBy('label')
            ->orderByDesc('count')
            ->limit(8)
            ->pluck('count', 'label');
    }

    private function metadataBreakdown($fileQuery, string $key): Collection
    {
        return DB::table('files_metadata')
            ->where('meta_key', $key)
            ->whereIn('file_id', $fileQuery->select('files.id'))
            ->selectRaw("COALESCE(NULLIF(meta_value, ''), 'Not set') as label, COUNT(*) as count")
            ->groupBy('label')
            ->orderByDesc('count')
            ->limit(8)
            ->pluck('count', 'label');
    }

    private function trend($query, string $column, Carbon $start, Carbon $end): Collection
    {
        $rows = $query->selectRaw("DATE({$column}) as day, COUNT(*) as count")
            ->groupBy('day')
            ->pluck('count', 'day');

        return $this->days($start, $end)->mapWithKeys(fn (string $day) => [$day => (int) ($rows[$day] ?? 0)]);
    }

    private function activityTrend($query, Carbon $start, Carbon $end): Collection
    {
        $rows = $query->selectRaw('DATE(created_at) as day, COUNT(*) as count')
            ->groupBy('day')
            ->pluck('count', 'day');

        return $this->days($start, $end)->mapWithKeys(fn (string $day) => [$day => (int) ($rows[$day] ?? 0)]);
    }

    private function topContributors($query, Carbon $start, Carbon $end): Collection
    {
        return $query->whereBetween('files.created_at', [$start, $end])
            ->with('uploadedBy:id,name,employee_code')
            ->get()
            ->filter(fn (File $file) => $file->uploadedBy)
            ->groupBy('uploaded_by')
            ->map(function (Collection $files) {
                $owner = $files->first()->uploadedBy;

                return (object) [
                    'name' => $owner->name,
                    'employee_code' => $owner->employee_code,
                    'count' => $files->count(),
                    'bytes' => $files->sum('file_size'),
                ];
            })
            ->sortByDesc('count')
            ->take(8)
            ->values();
    }

    private function days(Carbon $start, Carbon $end): Collection
    {
        $days = collect();
        $cursor = $start->copy();
        while ($cursor->lte($end) && $days->count() < 62) {
            $days->push($cursor->toDateString());
            $cursor->addDay();
        }

        return $days;
    }
    // UI-REDESIGN END
}
