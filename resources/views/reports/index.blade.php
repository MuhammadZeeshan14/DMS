@extends('layouts.app')
@section('title', 'Reports')
@section('page-title', 'Reports')

@section('content')
{{-- UI-REDESIGN START: reports and analytics dashboard view --}}
<x-ui.page-header title="Reports and analytics" kicker="Workspace intelligence" description="Track document volume, usage, workflow pressure, and governance activity across your visible workspace." icon="bi-bar-chart-fill">
    <a class="btn btn-outline btn-sm" href="{{ route('reports.export', request()->only(['from', 'to'])) }}">
        <i class="bi bi-download"></i> Export CSV
    </a>
</x-ui.page-header>

@php
    $summary = $data['summary'];
    $maxUpload = max(1, collect($data['upload_trend'])->max());
    $maxActivity = max(1, collect($data['activity_trend'])->max());
    $formatBytes = function (int $bytes): string {
        if ($bytes < 1024) return $bytes.' B';
        if ($bytes < 1048576) return round($bytes / 1024, 1).' KB';
        if ($bytes < 1073741824) return round($bytes / 1048576, 1).' MB';
        return round($bytes / 1073741824, 2).' GB';
    };
@endphp

<form class="report-filter-bar" method="GET" action="{{ route('reports.index') }}">
    <div class="form-group">
        <label class="form-label" for="report-from">From</label>
        <input class="form-control" id="report-from" name="from" type="date" value="{{ $data['range']['from'] }}">
    </div>
    <div class="form-group">
        <label class="form-label" for="report-to">To</label>
        <input class="form-control" id="report-to" name="to" type="date" value="{{ $data['range']['to'] }}">
    </div>
    <button class="btn btn-primary" type="submit"><i class="bi bi-funnel"></i> Apply</button>
    <a class="btn btn-outline" href="{{ route('reports.index') }}">Reset</a>
</form>

<div class="stats-row report-kpi-grid">
    <div class="stat-card"><div class="stat-icon"><i class="bi bi-file-earmark-plus"></i></div><div><div class="stat-num">{{ number_format($summary['documents_uploaded']) }}</div><div class="stat-label">Uploaded in range</div><div class="stat-sub">{{ $summary['visible_documents'] }} visible total</div></div></div>
    <div class="stat-card"><div class="stat-icon"><i class="bi bi-hdd"></i></div><div><div class="stat-num">{{ $formatBytes($summary['storage_bytes']) }}</div><div class="stat-label">Storage added</div><div class="stat-sub">Within selected range</div></div></div>
    <div class="stat-card"><div class="stat-icon"><i class="bi bi-download"></i></div><div><div class="stat-num">{{ number_format($summary['downloads']) }}</div><div class="stat-label">Downloads</div><div class="stat-sub">Recorded activity</div></div></div>
    <div class="stat-card"><div class="stat-icon"><i class="bi bi-send-check"></i></div><div><div class="stat-num">{{ number_format($summary['pending_approvals']) }}</div><div class="stat-label">Pending approvals</div><div class="stat-sub">{{ $summary['active_users'] }} active users</div></div></div>
</div>

<div class="report-grid">
    <section class="card report-panel">
        <div class="metadata-card-header"><div><h2>Upload trend</h2><p>Daily uploaded document count.</p></div></div>
        <div class="report-sparkline" aria-label="Upload trend">
            @foreach($data['upload_trend'] as $day => $count)
                <span title="{{ $day }}: {{ $count }}" style="height:{{ max(4, ($count / $maxUpload) * 100) }}%"></span>
            @endforeach
        </div>
    </section>

    <section class="card report-panel">
        <div class="metadata-card-header"><div><h2>Activity trend</h2><p>All visible audit events by day.</p></div></div>
        <div class="report-sparkline report-sparkline-muted" aria-label="Activity trend">
            @foreach($data['activity_trend'] as $day => $count)
                <span title="{{ $day }}: {{ $count }}" style="height:{{ max(4, ($count / $maxActivity) * 100) }}%"></span>
            @endforeach
        </div>
    </section>

    @foreach(['Document types' => $data['document_types'], 'Workflow status' => $data['statuses'], 'Classification' => $data['classifications']] as $title => $rows)
        <section class="card report-panel">
            <div class="metadata-card-header"><div><h2>{{ $title }}</h2><p>Top values in the visible document set.</p></div></div>
            <div class="report-breakdown-list">
                @forelse($rows as $label => $count)
                    @php($max = max(1, collect($rows)->max()))
                    <div class="report-breakdown-row">
                        <div><strong>{{ $label ?: 'Not set' }}</strong><span>{{ $count }} document{{ $count == 1 ? '' : 's' }}</span></div>
                        <div class="report-bar"><span style="width:{{ ($count / $max) * 100 }}%"></span></div>
                    </div>
                @empty
                    <x-ui.empty-state icon="bi-bar-chart" title="No data yet" message="No matching documents were found for this range." />
                @endforelse
            </div>
        </section>
    @endforeach

    <section class="card report-panel">
        <div class="metadata-card-header"><div><h2>Top contributors</h2><p>Employees uploading the most documents in range.</p></div></div>
        <div class="report-table-wrap">
            <table class="table report-table">
                <thead><tr><th>Employee</th><th>Uploads</th><th>Storage</th></tr></thead>
                <tbody>
                    @forelse($data['top_contributors'] as $row)
                        <tr><td>{{ $row->name }} <span class="text-muted small">{{ $row->employee_code }}</span></td><td>{{ $row->count }}</td><td>{{ $formatBytes((int) $row->bytes) }}</td></tr>
                    @empty
                        <tr><td colspan="3">No contributor data in this range.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</div>
{{-- UI-REDESIGN END --}}
@endsection
