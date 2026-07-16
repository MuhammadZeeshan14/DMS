@extends('layouts.app')
@section('title', 'Reports & Analytics')
@section('page-title', 'Reports & Analytics')

@push('styles')
<style>
.report-stat-grid { display:grid; grid-template-columns:repeat(auto-fill,minmax(150px,1fr)); gap:12px; margin-bottom:20px; }
.report-stat { background:#fff; border:1px solid #e5e7eb; border-radius:12px; padding:16px; }
.report-stat .num { font-size:22px; font-weight:700; color:#1e1b4b; }
.report-stat .lbl { font-size:12px; color:#6b7280; margin-top:4px; }
.chart-card { background:#fff; border:1px solid #e5e7eb; border-radius:12px; padding:18px; height:100%; }
.chart-card h6 { font-size:14px; font-weight:700; margin-bottom:14px; }
.chart-wrap { position:relative; height:260px; }
.report-filters { background:#fff; border:1px solid #e5e7eb; border-radius:12px; padding:14px 16px; margin-bottom:20px; }
</style>
@endpush

@section('content')
<div class="breadcrumb" style="margin-bottom:14px">
    <a href="{{ route('dashboard') }}">Home</a>
    <span class="bc-sep">›</span>
    <span>Reports &amp; Analytics</span>
</div>

<form method="GET" action="{{ route('reports.index') }}" class="report-filters d-flex flex-wrap gap-2 align-items-end">
    <div>
        <label class="form-label small fw-semibold mb-1" for="report-from">From</label>
        <input type="date" id="report-from" name="from" value="{{ $from }}" class="form-control form-control-sm">
    </div>
    <div>
        <label class="form-label small fw-semibold mb-1" for="report-to">To</label>
        <input type="date" id="report-to" name="to" value="{{ $to }}" class="form-control form-control-sm">
    </div>
    <button type="submit" class="btn btn-primary btn-sm">Apply</button>
    <a href="{{ route('reports.index') }}" class="btn btn-outline-secondary btn-sm">Last 30 days</a>
    <a href="{{ route('reports.export', ['from' => $from, 'to' => $to]) }}" class="btn btn-outline-success btn-sm ms-auto">
        <i class="bi bi-download me-1"></i>Export CSV
    </a>
</form>

@php $s = $report['summary']; @endphp
<p class="small text-muted mb-3">
    Showing {{ $report['period']['from'] }} → {{ $report['period']['to'] }}
    ({{ $report['period']['days'] }} days) · scoped to your access
</p>

<div class="report-stat-grid">
    <div class="report-stat"><div class="num">{{ number_format($s['uploads_in_range']) }}</div><div class="lbl">Uploads in range</div></div>
    <div class="report-stat"><div class="num">{{ number_format($s['total_files']) }}</div><div class="lbl">Total Documents</div></div>
    <div class="report-stat"><div class="num">{{ $s['total_storage_human'] }}</div><div class="lbl">Storage Used</div></div>
    <div class="report-stat"><div class="num">{{ number_format($s['published']) }}</div><div class="lbl">Published</div></div>
    <div class="report-stat"><div class="num">{{ number_format($s['pending_dept'] + $s['pending_system']) }}</div><div class="lbl">Pending Approvals</div></div>
    <div class="report-stat"><div class="num">{{ number_format($s['rejected']) }}</div><div class="lbl">Rejected</div></div>
    <div class="report-stat"><div class="num">{{ $s['ocr_coverage_pct'] }}%</div><div class="lbl">OCR coverage (range)</div></div>
    <div class="report-stat"><div class="num">{{ number_format($s['workflow_approved']) }}</div><div class="lbl">Published in range</div></div>
</div>

<div class="row g-3 mb-4">
    <div class="col-lg-8">
        <div class="chart-card">
            <h6><i class="bi bi-graph-up text-primary me-1"></i> Upload Trend</h6>
            <div class="chart-wrap"><canvas id="chart-upload-trend"></canvas></div>
        </div>
    </div>
    <div class="col-lg-4">
        <div class="chart-card">
            <h6><i class="bi bi-pie-chart text-warning me-1"></i> Workflow Status (current)</h6>
            <div class="chart-wrap"><canvas id="chart-workflow"></canvas></div>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="chart-card">
            <h6><i class="bi bi-check2-square text-success me-1"></i> Workflow Throughput (range)</h6>
            <div class="chart-wrap"><canvas id="chart-throughput"></canvas></div>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="chart-card">
            <h6><i class="bi bi-eyeglasses text-primary me-1"></i> OCR Coverage (uploads in range)</h6>
            <div class="chart-wrap"><canvas id="chart-ocr"></canvas></div>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="chart-card">
            <h6><i class="bi bi-building text-success me-1"></i> Department / Folder Usage (range)</h6>
            <div class="chart-wrap"><canvas id="chart-dept"></canvas></div>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="chart-card">
            <h6><i class="bi bi-hdd text-info me-1"></i> Storage by Document Type (MB)</h6>
            <div class="chart-wrap"><canvas id="chart-storage"></canvas></div>
        </div>
    </div>
</div>

<div class="row g-3">
    <div class="col-lg-5">
        <div class="chart-card">
            <h6><i class="bi bi-people text-primary me-1"></i> Top Uploaders (range)</h6>
            @forelse($report['top_uploaders'] as $u)
                <div class="d-flex justify-content-between py-2 border-bottom">
                    <span class="small fw-semibold">{{ $u['name'] }}</span>
                    <span class="badge bg-primary bg-opacity-10 text-primary">{{ $u['total'] }}</span>
                </div>
            @empty
                <p class="text-muted small mb-0">No upload data in this range.</p>
            @endforelse
        </div>
    </div>
    <div class="col-lg-7">
        <div class="chart-card">
            <h6><i class="bi bi-activity text-secondary me-1"></i> Recent Activity (range)</h6>
            @forelse($report['recent_activity'] as $a)
                <div class="d-flex justify-content-between py-2 border-bottom small">
                    <span><strong>{{ $a['user'] }}</strong> — {{ str_replace('_', ' ', $a['action']) }}</span>
                    <span class="text-muted">{{ $a['when'] }}</span>
                </div>
            @empty
                <p class="text-muted small mb-0">No activity in this range.</p>
            @endforelse
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script>
(function () {
    const report = @json($report);
    const colors = ['#4f46e5','#06b6d4','#10b981','#f59e0b','#ef4444','#8b5cf6','#ec4899','#64748b'];

    function makeChart(id, type, labels, data, label) {
        const el = document.getElementById(id);
        if (!el || typeof Chart === 'undefined') return;
        new Chart(el, {
            type,
            data: {
                labels: labels || [],
                datasets: [{
                    label: label || '',
                    data: data || [],
                    backgroundColor: type === 'line' ? 'rgba(79,70,229,.15)' : colors,
                    borderColor: type === 'line' ? '#4f46e5' : colors,
                    borderWidth: type === 'line' ? 2 : 0,
                    fill: type === 'line',
                    tension: 0.3,
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { display: type !== 'bar' && type !== 'line' } },
                scales: type === 'doughnut' ? {} : { y: { beginAtZero: true, ticks: { precision: 0 } } }
            }
        });
    }

    makeChart('chart-upload-trend', 'line', report.upload_trend.labels, report.upload_trend.data, 'Uploads');
    makeChart('chart-workflow', 'doughnut', report.workflow_status.labels, report.workflow_status.data);
    makeChart('chart-throughput', 'bar', report.workflow_throughput.labels, report.workflow_throughput.data, 'Events');
    makeChart('chart-ocr', 'doughnut', report.ocr_coverage.labels, report.ocr_coverage.data);
    makeChart('chart-dept', 'bar', report.department_usage.labels, report.department_usage.data, 'Documents');
    makeChart('chart-storage', 'bar', report.storage_by_type.labels, report.storage_by_type.data, 'MB');
})();
</script>
@endpush
