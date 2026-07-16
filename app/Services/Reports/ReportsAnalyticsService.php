<?php

namespace App\Services\Reports;

use App\Models\File;
use App\Models\WorkflowEvent;
use App\Support\UserContext;
use App\Support\UserDataScope;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ReportsAnalyticsService
{
    /**
     * @return array{from: Carbon, to: Carbon}
     */
    public function resolveDateRange(?string $from, ?string $to): array
    {
        $toDate = $to ? Carbon::parse($to)->endOfDay() : now()->endOfDay();
        $fromDate = $from
            ? Carbon::parse($from)->startOfDay()
            : $toDate->copy()->subDays(29)->startOfDay();

        if ($fromDate->gt($toDate)) {
            [$fromDate, $toDate] = [$toDate->copy()->startOfDay(), $fromDate->copy()->endOfDay()];
        }

        // Cap range at 366 days for performance
        if ($fromDate->diffInDays($toDate) > 366) {
            $fromDate = $toDate->copy()->subDays(365)->startOfDay();
        }

        return ['from' => $fromDate, 'to' => $toDate];
    }

    public function build(UserContext $context, Carbon $from, Carbon $to): array
    {
        $employee = $context->employee;
        $files    = UserDataScope::files($employee);
        $rangeFiles = (clone $files)->whereBetween('created_at', [$from, $to]);

        $totalFiles = (clone $files)->count();
        $totalBytes = (int) (clone $files)->sum('file_size');
        $rangeCount = (clone $rangeFiles)->count();

        $ocr = $this->ocrCoverage($employee, $from, $to);
        $throughput = $this->workflowThroughput($employee, $from, $to);

        return [
            'period' => [
                'from' => $from->toDateString(),
                'to'   => $to->toDateString(),
                'days' => max(1, (int) $from->copy()->startOfDay()->diffInDays($to->copy()->startOfDay()) + 1),
            ],
            'summary' => [
                'total_files'            => $totalFiles,
                'total_storage_bytes'    => $totalBytes,
                'total_storage_human'    => $this->formatBytes($totalBytes),
                'uploads_in_range'       => $rangeCount,
                'published'              => (clone $files)->where('approval_status', 'published')->count(),
                'pending_dept'           => UserDataScope::pendingDeptApprovals($employee)->count(),
                'pending_system'         => UserDataScope::pendingSystemApprovals($employee)->count(),
                'rejected'               => (clone $files)->where('approval_status', 'rejected')->count(),
                'unique_owners'          => (clone $files)->distinct('uploaded_by')->count('uploaded_by'),
                'file_types'             => (clone $files)->whereNotNull('document_type')->distinct('document_type')->count('document_type'),
                'ocr_done'               => $ocr['with_text'],
                'ocr_coverage_pct'       => $ocr['coverage_pct'],
                'workflow_approved'      => $throughput['approved'],
                'workflow_rejected'      => $throughput['rejected'],
            ],
            'upload_trend'         => $this->uploadTrend($employee, $from, $to),
            'workflow_status'      => $this->workflowStatus($employee),
            'workflow_throughput'  => $throughput,
            'ocr_coverage'         => $ocr,
            'department_usage'     => $this->departmentUsage($context, $from, $to),
            'storage_by_type'      => $this->storageByType($employee),
            'top_uploaders'        => $this->topUploaders($employee, $from, $to),
            'recent_activity'      => $this->recentActivity($employee, $from, $to),
        ];
    }

    /**
     * Write a readable multi-section CSV to an open stream handle.
     *
     * @param resource $out
     */
    public function writeCsv($out, UserContext $context, Carbon $from, Carbon $to): void
    {
        $report = $this->build($context, $from, $to);
        $s      = $report['summary'];
        $ocr    = $report['ocr_coverage'];
        $wf     = $report['workflow_throughput'];

        // UTF-8 BOM so Excel opens accents/columns correctly
        fwrite($out, "\xEF\xBB\xBF");

        fputcsv($out, ['DMS Pro — Reports & Analytics']);
        fputcsv($out, ['Report period', $report['period']['from'] . ' to ' . $report['period']['to']]);
        fputcsv($out, ['Days in range', $report['period']['days']]);
        fputcsv($out, ['Generated at', now()->toDateTimeString()]);
        fputcsv($out, []);

        fputcsv($out, ['SUMMARY']);
        fputcsv($out, ['Metric', 'Value']);
        $summaryRows = [
            ['Uploads in range', $s['uploads_in_range']],
            ['Total documents (all time)', $s['total_files']],
            ['Storage used', $s['total_storage_human']],
            ['Published (current)', $s['published']],
            ['Pending department (current)', $s['pending_dept']],
            ['Pending system (current)', $s['pending_system']],
            ['Rejected (current)', $s['rejected']],
            ['Unique uploaders (all time)', $s['unique_owners']],
            ['Document types (all time)', $s['file_types']],
            ['OCR coverage % (uploads in range)', $s['ocr_coverage_pct']],
            ['Published events in range', $s['workflow_approved']],
            ['Rejected events in range', $s['workflow_rejected']],
        ];
        foreach ($summaryRows as $row) {
            fputcsv($out, $row);
        }
        fputcsv($out, []);

        fputcsv($out, ['OCR COVERAGE (uploads in range)']);
        fputcsv($out, ['Category', 'Count']);
        fputcsv($out, ['Uploads in range', $ocr['total']]);
        fputcsv($out, ['With OCR text', $ocr['with_text']]);
        fputcsv($out, ['Without OCR text', $ocr['without_text']]);
        fputcsv($out, ['Coverage %', $ocr['coverage_pct']]);
        fputcsv($out, []);

        fputcsv($out, ['WORKFLOW THROUGHPUT (events in range)']);
        fputcsv($out, ['Event', 'Count']);
        fputcsv($out, ['Published', $wf['approved']]);
        fputcsv($out, ['Rejected', $wf['rejected']]);
        fputcsv($out, ['Submitted', $wf['submitted']]);
        fputcsv($out, ['Resubmitted', $wf['resubmitted']]);
        fputcsv($out, []);

        fputcsv($out, ['WORKFLOW STATUS (current snapshot)']);
        fputcsv($out, ['Status', 'Count']);
        foreach ($report['workflow_status']['labels'] as $i => $label) {
            fputcsv($out, [$label, $report['workflow_status']['data'][$i] ?? 0]);
        }
        fputcsv($out, []);

        fputcsv($out, ['UPLOAD TREND (daily)']);
        fputcsv($out, ['Date', 'Uploads']);
        foreach ($report['upload_trend']['dates'] as $i => $date) {
            fputcsv($out, [$date, $report['upload_trend']['data'][$i] ?? 0]);
        }
        fputcsv($out, []);

        fputcsv($out, ['DEPARTMENT / FOLDER USAGE (uploads in range)']);
        fputcsv($out, ['Name', 'Documents']);
        foreach ($report['department_usage']['labels'] as $i => $label) {
            fputcsv($out, [$label, $report['department_usage']['data'][$i] ?? 0]);
        }
        fputcsv($out, []);

        fputcsv($out, ['STORAGE BY DOCUMENT TYPE']);
        fputcsv($out, ['Document type', 'Size (MB)']);
        foreach ($report['storage_by_type']['labels'] as $i => $label) {
            fputcsv($out, [$label, $report['storage_by_type']['data'][$i] ?? 0]);
        }
        fputcsv($out, []);

        fputcsv($out, ['TOP UPLOADERS (uploads in range)']);
        fputcsv($out, ['Uploader', 'Documents']);
        foreach ($report['top_uploaders'] as $u) {
            fputcsv($out, [$u['name'], $u['total']]);
        }
        fputcsv($out, []);

        fputcsv($out, ['RECENT ACTIVITY (in range)']);
        fputcsv($out, ['User', 'Action', 'When']);
        foreach ($report['recent_activity'] as $a) {
            fputcsv($out, [$a['user'], str_replace('_', ' ', $a['action']), $a['when']]);
        }
    }


    private function uploadTrend($employee, Carbon $from, Carbon $to): array
    {
        $scopedIds = UserDataScope::files($employee)->pluck('id');
        $start = $from->copy()->startOfDay();
        $end   = $to->copy()->endOfDay();
        $days  = max(1, $start->diffInDays($end) + 1);

        $rows = File::query()
            ->when($scopedIds->isNotEmpty(), fn ($q) => $q->whereIn('id', $scopedIds))
            ->when($scopedIds->isEmpty(), fn ($q) => $q->whereRaw('1 = 0'))
            ->whereBetween('created_at', [$start, $end])
            ->selectRaw('DATE(created_at) as day, COUNT(*) as total')
            ->groupBy('day')
            ->orderBy('day')
            ->pluck('total', 'day');

        $labels = [];
        $dates  = [];
        $data   = [];
        for ($i = 0; $i < $days; $i++) {
            $day = $start->copy()->addDays($i)->toDateString();
            $dates[]  = $day;
            $labels[] = Carbon::parse($day)->format('d M');
            $data[]   = (int) ($rows[$day] ?? 0);
        }

        return compact('labels', 'dates', 'data');
    }

    private function workflowStatus($employee): array
    {
        $files = UserDataScope::files($employee);
        $statuses = ['published', 'pending_dept', 'pending_system', 'rejected'];
        $labels = [];
        $data   = [];
        foreach ($statuses as $status) {
            $labels[] = str_replace('_', ' ', ucfirst($status));
            $data[]   = (clone $files)->where('approval_status', $status)->count();
        }

        return compact('labels', 'data');
    }

    private function ocrCoverage($employee, Carbon $from, Carbon $to): array
    {
        $ids = UserDataScope::files($employee)
            ->whereBetween('created_at', [$from, $to])
            ->pluck('id');

        $total = $ids->count();
        if ($total === 0) {
            return [
                'total'        => 0,
                'with_text'    => 0,
                'without_text' => 0,
                'coverage_pct' => 0,
                'labels'       => ['With OCR text', 'Without OCR text'],
                'data'         => [0, 0],
            ];
        }

        $withText = (int) DB::table('files_metadata')
            ->where('meta_key', 'ocr_text')
            ->whereNotNull('meta_value')
            ->where('meta_value', '!=', '')
            ->whereIn('file_id', $ids)
            ->selectRaw('COUNT(DISTINCT file_id) as c')
            ->value('c');

        $without = max(0, $total - $withText);
        $pct = $total > 0 ? round(($withText / $total) * 100, 1) : 0;

        return [
            'total'        => $total,
            'with_text'    => $withText,
            'without_text' => $without,
            'coverage_pct' => $pct,
            'labels'       => ['With OCR text', 'Without OCR text'],
            'data'         => [$withText, $without],
        ];
    }

    private function workflowThroughput($employee, Carbon $from, Carbon $to): array
    {
        $scopedIds = UserDataScope::files($employee)->pluck('id');
        $empty = [
            'approved'    => 0,
            'rejected'    => 0,
            'submitted'   => 0,
            'resubmitted' => 0,
            'labels'      => ['Published', 'Rejected', 'Submitted', 'Resubmitted'],
            'data'        => [0, 0, 0, 0],
        ];

        if ($scopedIds->isEmpty()) {
            return $empty;
        }

        if (!Schema::hasTable('workflow_events')) {
            $approved = File::query()
                ->whereIn('id', $scopedIds)
                ->where('approval_status', 'published')
                ->where(function ($q) use ($from, $to) {
                    $q->whereBetween('dept_approved_at', [$from, $to])
                      ->orWhereBetween('system_approved_at', [$from, $to]);
                })
                ->count();

            $rejected = File::query()
                ->whereIn('id', $scopedIds)
                ->where('approval_status', 'rejected')
                ->whereBetween('updated_at', [$from, $to])
                ->count();

            $submitted = File::query()
                ->whereIn('id', $scopedIds)
                ->whereBetween('created_at', [$from, $to])
                ->count();

            return [
                'approved'    => $approved,
                'rejected'    => $rejected,
                'submitted'   => $submitted,
                'resubmitted' => 0,
                'labels'      => ['Published', 'Rejected', 'Submitted', 'Resubmitted'],
                'data'        => [$approved, $rejected, $submitted, 0],
            ];
        }

        $counts = WorkflowEvent::query()
            ->whereIn('file_id', $scopedIds)
            ->whereBetween('created_at', [$from, $to])
            ->selectRaw('event, COUNT(*) as total')
            ->groupBy('event')
            ->pluck('total', 'event');

        $approved    = (int) ($counts['published'] ?? 0);
        $rejected    = (int) ($counts['rejected'] ?? 0);
        $submitted   = (int) ($counts['submitted'] ?? 0);
        $resubmitted = (int) ($counts['resubmitted'] ?? 0);

        return [
            'approved'    => $approved,
            'rejected'    => $rejected,
            'submitted'   => $submitted,
            'resubmitted' => $resubmitted,
            'labels'      => ['Published', 'Rejected', 'Submitted', 'Resubmitted'],
            'data'        => [$approved, $rejected, $submitted, $resubmitted],
        ];
    }

    private function departmentUsage(UserContext $context, Carbon $from, Carbon $to): array
    {
        $employee = $context->employee;

        if ($context->isAdmin) {
            $rows = DB::table('files')
                ->join('employees', 'files.uploaded_by', '=', 'employees.id')
                ->join('sub_departments', 'employees.sub_department_id', '=', 'sub_departments.id')
                ->join('departments', 'sub_departments.department_id', '=', 'departments.id')
                ->where('files.is_deleted', false)
                ->whereNull('files.deleted_at')
                ->whereBetween('files.created_at', [$from, $to])
                ->selectRaw('departments.name as label, COUNT(files.id) as total')
                ->groupBy('departments.id', 'departments.name')
                ->orderByDesc('total')
                ->limit(10)
                ->get();
        } elseif ($context->departmentId()) {
            $rows = DB::table('files')
                ->join('employees', 'files.uploaded_by', '=', 'employees.id')
                ->join('sub_departments', 'employees.sub_department_id', '=', 'sub_departments.id')
                ->where('sub_departments.department_id', $context->departmentId())
                ->where('files.is_deleted', false)
                ->whereNull('files.deleted_at')
                ->whereBetween('files.created_at', [$from, $to])
                ->selectRaw('sub_departments.name as label, COUNT(files.id) as total')
                ->groupBy('sub_departments.id', 'sub_departments.name')
                ->orderByDesc('total')
                ->get();
        } else {
            $ids = UserDataScope::files($employee)->pluck('id');
            $rows = DB::table('files')
                ->leftJoin('folders', 'files.folder_id', '=', 'folders.id')
                ->when($ids->isNotEmpty(), fn ($q) => $q->whereIn('files.id', $ids))
                ->when($ids->isEmpty(), fn ($q) => $q->whereRaw('1 = 0'))
                ->whereBetween('files.created_at', [$from, $to])
                ->selectRaw('COALESCE(folders.name, \'Unfiled\') as label, COUNT(files.id) as total')
                ->groupBy('label')
                ->orderByDesc('total')
                ->limit(10)
                ->get();
        }

        return [
            'labels' => $rows->pluck('label')->all(),
            'data'   => $rows->pluck('total')->map(fn ($n) => (int) $n)->all(),
        ];
    }

    private function storageByType($employee): array
    {
        $ids = UserDataScope::files($employee)->pluck('id');
        $rows = File::query()
            ->when($ids->isNotEmpty(), fn ($q) => $q->whereIn('id', $ids))
            ->when($ids->isEmpty(), fn ($q) => $q->whereRaw('1 = 0'))
            ->selectRaw('COALESCE(document_type, \'Other\') as label, SUM(file_size) as total')
            ->groupBy('label')
            ->orderByDesc('total')
            ->limit(8)
            ->get();

        return [
            'labels' => $rows->pluck('label')->all(),
            'data'   => $rows->pluck('total')->map(fn ($n) => round(((int) $n) / 1048576, 2))->all(),
        ];
    }

    private function topUploaders($employee, Carbon $from, Carbon $to): array
    {
        $ids = UserDataScope::files($employee)->pluck('id');

        return File::query()
            ->with('uploadedBy:id,name')
            ->when($ids->isNotEmpty(), fn ($q) => $q->whereIn('id', $ids))
            ->when($ids->isEmpty(), fn ($q) => $q->whereRaw('1 = 0'))
            ->whereBetween('created_at', [$from, $to])
            ->selectRaw('uploaded_by, COUNT(*) as total')
            ->groupBy('uploaded_by')
            ->orderByDesc('total')
            ->limit(8)
            ->get()
            ->map(fn ($r) => [
                'name'  => $r->uploadedBy?->name ?? 'Unknown',
                'total' => (int) $r->total,
            ])
            ->all();
    }

    private function recentActivity($employee, Carbon $from, Carbon $to): array
    {
        return UserDataScope::activity($employee)
            ->with('employee:id,name')
            ->whereBetween('created_at', [$from, $to])
            ->latest()
            ->limit(12)
            ->get(['id', 'employee_id', 'action', 'created_at'])
            ->map(fn ($a) => [
                'action' => $a->action,
                'user'   => $a->employee?->name ?? 'System',
                'when'   => optional($a->created_at)->diffForHumans(),
            ])
            ->all();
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
