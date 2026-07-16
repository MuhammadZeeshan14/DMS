@extends('layouts.app')
@section('title', $folder->name)
@section('page-title', $folder->name)

@section('content')

{{-- Breadcrumb --}}
<div class="breadcrumb" style="margin-bottom:14px">
    <a href="{{ route('dashboard') }}">Home</a>
    @foreach($breadcrumbs as $crumb)
        <span class="bc-sep">›</span>
        @if(!$loop->last)
            <a href="{{ $crumb['url'] }}">{{ $crumb['name'] }}</a>
        @else
            <span>{{ $crumb['name'] }}</span>
        @endif
    @endforeach
</div>

{{-- Stats bar --}}
<div class="d-flex flex-wrap gap-3 mb-3 align-items-center">
    <div class="dms-stat-pill"><i class="bi bi-folder2-open text-warning me-2"></i><strong>{{ $stats['sub_folders'] }}</strong> sub-folders</div>
    <div class="dms-stat-pill"><i class="bi bi-file-earmark text-primary me-2"></i><strong>{{ $stats['direct_files'] }}</strong> files here</div>
    <div class="dms-stat-pill"><i class="bi bi-files text-info me-2"></i><strong>{{ $stats['total_files'] }}</strong> in tree</div>
    <div class="dms-stat-pill"><i class="bi bi-hdd text-success me-2"></i><strong>{{ $stats['total_size'] }}</strong> total size</div>
    <div class="ms-auto d-flex gap-2 flex-wrap">
        @if(auth()->user()->hasPermission('manage_folders'))
        <a href="{{ route('folder.create', ['parent_id' => $folder->id]) }}" class="btn btn-outline-primary btn-sm">
            <i class="bi bi-folder-plus me-1"></i>New Sub-folder
        </a>
        <a href="{{ route('folder.edit', $folder->id) }}" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-pencil me-1"></i>Edit
        </a>
        @endif
        @if(auth()->user()->hasPermission('upload_files'))
        <button type="button" class="btn btn-primary btn-sm" onclick="openUploadModal({{ $folder->id }})">
            <i class="bi bi-cloud-upload-fill me-1"></i>Upload to this folder
        </button>
        @endif
    </div>
</div>

{{-- Folder Statistics panel --}}
@php $a = $folderAnalytics ?? []; @endphp
<div class="card border-0 shadow-sm mb-4" style="padding:18px 20px">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
        <h6 class="fw-bold mb-0"><i class="bi bi-bar-chart-fill text-primary me-2"></i>Folder Statistics</h6>
        <span class="text-muted small">Includes nested sub-folders · Last upload: {{ $a['last_upload_human'] ?? '—' }}</span>
    </div>
    <div class="row g-3">
        <div class="col-md-3 col-6">
            <div class="small text-muted">Size in this folder</div>
            <div class="fw-semibold">{{ $a['direct_size'] ?? $stats['direct_size'] ?? '0 B' }}</div>
        </div>
        <div class="col-md-3 col-6">
            <div class="small text-muted">Size in nested folders</div>
            <div class="fw-semibold">{{ $a['nested_size'] ?? $stats['nested_size'] ?? '0 B' }}</div>
        </div>
        <div class="col-md-3 col-6">
            <div class="small text-muted">Total tree size</div>
            <div class="fw-semibold">{{ $a['total_size'] ?? $stats['total_size'] }}</div>
        </div>
        <div class="col-md-3 col-6">
            <div class="small text-muted">Nested files</div>
            <div class="fw-semibold">{{ $a['nested_files'] ?? $stats['nested_files'] ?? 0 }}</div>
        </div>
    </div>

    <div class="row g-3 mt-1">
        <div class="col-lg-4">
            <div class="small fw-semibold mb-2">Approval status (tree)</div>
            @foreach(($a['by_status'] ?? []) as $status => $count)
            <div class="d-flex justify-content-between py-1 border-bottom small">
                <span>{{ str_replace('_', ' ', ucfirst($status)) }}</span>
                <span class="fw-semibold">{{ $count }}</span>
            </div>
            @endforeach
        </div>
        <div class="col-lg-4">
            <div class="small fw-semibold mb-2">By document type</div>
            @forelse(($a['by_type'] ?? []) as $row)
            <div class="d-flex justify-content-between py-1 border-bottom small">
                <span>{{ $row['label'] }} <span class="text-muted">({{ $row['total'] }})</span></span>
                <span class="text-muted">{{ $row['human'] }}</span>
            </div>
            @empty
            <p class="small text-muted mb-0">No published files in this tree yet.</p>
            @endforelse
        </div>
        <div class="col-lg-4">
            <div class="small fw-semibold mb-2">Top uploaders</div>
            @forelse(($a['top_uploaders'] ?? []) as $u)
            <div class="d-flex justify-content-between py-1 border-bottom small">
                <span>{{ $u['name'] }}</span>
                <span class="text-muted">{{ $u['total'] }} · {{ $u['human'] }}</span>
            </div>
            @empty
            <p class="small text-muted mb-0">No uploader data yet.</p>
            @endforelse
        </div>
    </div>

    @if(!empty($a['upload_trend']['labels']))
    <div class="mt-3">
        <div class="small fw-semibold mb-2">Uploads in this folder tree (last 14 days)</div>
        <div style="position:relative;height:160px">
            <canvas id="folder-upload-trend"></canvas>
        </div>
    </div>
    @endif
</div>

{{-- Sub-folders --}}
<div class="d-flex align-items-center justify-content-between mb-3 flex-wrap gap-2">
    <h6 class="fw-bold mb-0"><i class="bi bi-folder-fill text-warning me-2"></i>Sub-folders</h6>
    <div class="d-flex align-items-center gap-2">
        <span class="text-muted small">{{ $subFolders->count() }} folder{{ $subFolders->count() !== 1 ? 's' : '' }}</span>
        @if(auth()->user()->hasPermission('manage_folders'))
        <a href="{{ route('folder.create', ['parent_id' => $folder->id]) }}" class="btn btn-outline-primary btn-sm">
            <i class="bi bi-folder-plus me-1"></i>New Sub-folder
        </a>
        @endif
    </div>
</div>

@if($subFolders->isEmpty())
    <div class="dms-empty-state mb-4" style="padding:36px 24px">
        <i class="bi bi-folder2 display-6 text-muted mb-2 d-block"></i>
        <h6 class="fw-bold mb-1">No sub-folders yet</h6>
        <p class="text-muted small mb-3">
            Create a nested folder, then upload documents into it.
            You can also upload files directly into <strong>{{ $folder->name }}</strong> below.
        </p>
        <div class="d-flex gap-2 justify-content-center flex-wrap">
            @if(auth()->user()->hasPermission('manage_folders'))
            <a href="{{ route('folder.create', ['parent_id' => $folder->id]) }}" class="btn btn-outline-primary btn-sm">
                <i class="bi bi-folder-plus me-1"></i>Create Sub-folder
            </a>
            @endif
            @if(auth()->user()->hasPermission('upload_files'))
            <button type="button" class="btn btn-primary btn-sm" onclick="openUploadModal({{ $folder->id }})">
                <i class="bi bi-cloud-upload-fill me-1"></i>Upload files here
            </button>
            @endif
        </div>
    </div>
@else
    <div class="card border-0 shadow-sm mb-4 file-results-card">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 file-results-table">
                <thead class="table-light">
                    <tr>
                        <th class="ps-3">Folder Name</th>
                        <th>Sub-folders</th>
                        <th>Files (tree)</th>
                        <th>Size</th>
                        <th>Created</th>
                        <th class="text-end pe-3">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($subFolders as $sub)
                    <tr>
                        <td class="ps-3">
                            <div class="d-flex align-items-center gap-2">
                                <span class="subfolder-icon-wrap" style="--folder-color: {{ $sub->color ?? '#f59e0b' }}">
                                    <i class="bi bi-folder-fill"></i>
                                </span>
                                <div class="min-w-0">
                                    <a href="{{ route('folder.show', $sub->id) }}"
                                       class="fw-semibold text-decoration-none text-dark file-results-name">
                                        {{ $sub->name }}
                                    </a>
                                    @if($sub->visibility_scope ?? null)
                                        <div class="text-muted small">{{ str_replace('_', ' ', ucfirst($sub->visibility_scope)) }}</div>
                                    @endif
                                </div>
                            </div>
                        </td>
                        <td class="text-muted small">
                            {{ $sub->sub_folder_count ?? 0 }}
                        </td>
                        <td class="text-muted small">
                            <i class="bi bi-file-earmark me-1"></i>{{ $sub->tree_file_count ?? $sub->file_count ?? 0 }}
                        </td>
                        <td class="text-muted small text-nowrap">{{ $sub->tree_size ?? '0 B' }}</td>
                        <td class="text-muted small text-nowrap">{{ $sub->created_at?->format('d M Y') }}</td>
                        <td class="text-end pe-3">
                            <div class="d-flex gap-1 justify-content-end flex-wrap">
                                <a href="{{ route('folder.show', $sub->id) }}"
                                   class="btn btn-sm btn-outline-secondary" title="Open">
                                    <i class="bi bi-folder2-open me-1"></i>Open
                                </a>
                                @if(auth()->user()->hasPermission('upload_files'))
                                <button type="button" class="btn btn-sm btn-primary" title="Upload files into this sub-folder"
                                        onclick="openUploadModal({{ $sub->id }})">
                                    <i class="bi bi-cloud-upload-fill me-1"></i>Upload
                                </button>
                                @endif
                                @if(auth()->user()->hasPermission('manage_folders'))
                                <a href="{{ route('folder.edit', $sub->id) }}"
                                   class="btn btn-sm btn-outline-warning" title="Edit">
                                    <i class="bi bi-pencil"></i>
                                </a>
                                <form action="{{ route('folder.destroy', $sub->id) }}" method="POST" class="d-inline">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="btn btn-sm btn-outline-danger" title="Delete"
                                            onclick="return confirm('Delete folder &quot;{{ addslashes($sub->name) }}&quot; and all its contents?')">
                                        <i class="bi bi-trash"></i>
                                    </button>
                                </form>
                                @endif
                            </div>
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endif

{{-- Files table --}}
<div class="d-flex align-items-center justify-content-between mb-3 flex-wrap gap-2">
    <h6 class="fw-bold mb-0"><i class="bi bi-file-earmark-fill text-primary me-2"></i>Files in this folder</h6>
    <div class="d-flex align-items-center gap-2">
        <span class="text-muted small">{{ $files->count() }} file(s)</span>
        @if(auth()->user()->hasPermission('upload_files'))
        <button type="button" class="btn btn-primary btn-sm" onclick="openUploadModal({{ $folder->id }})">
            <i class="bi bi-cloud-upload-fill me-1"></i>Upload
        </button>
        @endif
    </div>
</div>

@if($files->isEmpty())
<div class="dms-empty-state">
    <i class="bi bi-cloud-upload display-4 text-muted mb-3 d-block"></i>
    <h5 class="fw-bold">No files yet</h5>
    <p class="text-muted">Be the first to upload a document to this folder.</p>
    @if(auth()->user()->hasPermission('upload_files'))
    <button class="btn btn-primary" onclick="openUploadModal({{ $folder->id }})">
        <i class="bi bi-cloud-upload-fill me-2"></i>Upload File
    </button>
    @endif
</div>
@else
<div class="card border-0 shadow-sm file-results-card">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 file-results-table">
            <thead class="table-light">
                <tr>
                    <th class="ps-3">File Name</th>
                    <th>Type</th>
                    <th>Size</th>
                    <th>Uploaded By</th>
                    <th>Date</th>
                    <th class="text-end pe-3">Actions</th>
                </tr>
            </thead>
            <tbody>
                @foreach($files as $file)
                <tr>
                    <td class="ps-3">
                        <div class="d-flex align-items-center gap-2">
                            @php
                                $ext = pathinfo($file->name, PATHINFO_EXTENSION);
                                $iconMap = [
                                    'pdf'  => 'bi-file-earmark-pdf text-danger',
                                    'doc'  => 'bi-file-earmark-word text-primary',
                                    'docx' => 'bi-file-earmark-word text-primary',
                                    'xls'  => 'bi-file-earmark-excel text-success',
                                    'xlsx' => 'bi-file-earmark-excel text-success',
                                    'ppt'  => 'bi-file-earmark-ppt text-warning',
                                    'pptx' => 'bi-file-earmark-ppt text-warning',
                                    'jpg'  => 'bi-file-earmark-image text-info',
                                    'jpeg' => 'bi-file-earmark-image text-info',
                                    'png'  => 'bi-file-earmark-image text-info',
                                    'txt'  => 'bi-file-earmark-text text-secondary',
                                ];
                                $icon = $iconMap[strtolower($ext)] ?? 'bi-file-earmark text-muted';
                            @endphp
                            <i class="bi {{ $icon }} fs-5"></i>
                            <div>
                                <a href="{{ route('files.show', $file->id) }}" class="fw-semibold text-decoration-none text-dark">
                                    {{ $file->name }}
                                </a>
                                @if($file->checked_out_by)
                                <span class="badge bg-warning text-dark ms-1" style="font-size:10px">Checked Out</span>
                                @endif
                            </div>
                        </div>
                    </td>
                    <td><span class="badge bg-secondary bg-opacity-10 text-secondary">{{ $file->document_type ?? strtoupper($ext) }}</span></td>
                    <td class="text-muted small">{{ number_format($file->file_size / 1024, 1) }} KB</td>
                    <td class="text-muted small">{{ $file->uploadedBy?->name ?? '—' }}</td>
                    <td class="text-muted small">{{ $file->created_at->format('d M Y') }}</td>
                    <td class="text-end pe-3">
                        <div class="d-flex gap-1 justify-content-end">
                            <a href="{{ route('files.show', $file->id) }}" class="btn btn-sm btn-outline-secondary" title="View">
                                <i class="bi bi-eye"></i>
                            </a>
                            <a href="{{ route('files.download', $file->id) }}" class="btn btn-sm btn-outline-primary" title="Download">
                                <i class="bi bi-download"></i>
                            </a>
                            @if(auth()->user()->hasPermission('manage_permissions'))
                            <button type="button" class="btn btn-sm btn-outline-secondary" title="Share"
                                    data-action="share" data-file-id="{{ $file->id }}">
                                <i class="bi bi-share"></i>
                            </button>
                            @endif
                            @if(auth()->user()->hasPermission('edit_files'))
                            <a href="{{ route('files.edit', $file->id) }}" class="btn btn-sm btn-outline-warning" title="Edit">
                                <i class="bi bi-pencil"></i>
                            </a>
                            @endif
                            @if(auth()->user()->hasPermission('delete_files'))
                            <form action="{{ route('files.destroy', $file->id) }}" method="POST" class="d-inline">
                                @csrf @method('DELETE')
                                <button type="submit" class="btn btn-sm btn-outline-danger" title="Delete"
                                        onclick="return confirm('Delete {{ addslashes($file->name) }}?')">
                                    <i class="bi bi-trash"></i>
                                </button>
                            </form>
                            @endif
                        </div>
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
@endif

@endsection

@push('scripts')
@if(!empty($folderAnalytics['upload_trend']['labels']))
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script>
(function () {
    const el = document.getElementById('folder-upload-trend');
    if (!el || typeof Chart === 'undefined') return;
    const trend = @json($folderAnalytics['upload_trend'] ?? ['labels' => [], 'data' => []]);
    new Chart(el, {
        type: 'line',
        data: {
            labels: trend.labels || [],
            datasets: [{
                label: 'Uploads',
                data: trend.data || [],
                borderColor: '#4f46e5',
                backgroundColor: 'rgba(79,70,229,.12)',
                fill: true,
                tension: 0.3,
                borderWidth: 2,
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { display: false } },
            scales: { y: { beginAtZero: true, ticks: { precision: 0 } } }
        }
    });
})();
</script>
@endif
@endpush

@if(request()->boolean('upload') && auth()->user()->hasPermission('upload_files'))
@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    if (typeof openUploadModal === 'function') {
        openUploadModal({{ (int) $folder->id }});
    }
    if (window.history && window.history.replaceState) {
        var u = new URL(window.location.href);
        u.searchParams.delete('upload');
        window.history.replaceState({}, '', u.pathname + (u.search || ''));
    }
});
</script>
@endpush
@endif
