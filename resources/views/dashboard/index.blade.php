{{-- Dashboard scoped by UserContext: org admin, dept admin, sub-dept, viewer --}}
@extends('layouts.app')

@section('title', 'Dashboard')
@section('page-title', 'Dashboard')

@push('styles')
<style>
.welcome-banner {
    background: linear-gradient(135deg, #4f46e5 0%, #7c3aed 100%);
    border-radius: 16px;
    padding: 24px 28px;
    color: #fff;
    margin-bottom: 24px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 16px;
    flex-wrap: wrap;
}
.welcome-text h2 { font-size: 20px; font-weight: 700; margin: 0 0 4px; }
.welcome-text p  { font-size: 13px; opacity: .85; margin: 0; }
.welcome-time    { font-size: 12px; opacity: .7; margin-top: 6px; }
.welcome-actions { display: flex; gap: 10px; flex-wrap: wrap; }
.welcome-btn {
    background: rgba(255,255,255,.18); color: #fff;
    border: 1px solid rgba(255,255,255,.3);
    border-radius: 8px; padding: 8px 16px;
    font-size: 13px; font-weight: 600;
    cursor: pointer; text-decoration: none;
    display: inline-flex; align-items: center; gap: 6px;
    transition: background .15s;
}
.welcome-btn:hover { background: rgba(255,255,255,.28); color: #fff; }
.welcome-btn.solid { background: #fff; color: #4f46e5; border-color: #fff; }
.welcome-btn.solid:hover { background: #f0f0ff; }
</style>
@endpush

@section('content')

@php
    $hour       = now()->hour;
    $greeting   = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');
    $user       = auth()->user();
    $canUpload  = $user->hasPermission('upload_files');
    $canFolders = $user->hasPermission('manage_folders');
    // $isAdmin is passed from DashboardController; fall back gracefully
    $isAdmin    = $isAdmin ?? $user->isAdmin();
    $scopeLabel = $context->scopeLabel() ?? 'My Department';
    $dashType   = $context->dashboardType ?? 'SUB_DEPT';
@endphp

{{-- ── Welcome Banner ── --}}
<div class="welcome-banner">
    <div class="welcome-text">
        <h2>{{ $greeting }}, {{ Str::before($user->name, ' ') }} 👋</h2>
        <p>
            @if($dashType === 'ORG_ADMIN')
                Organization-wide overview of the document system.
            @elseif($dashType === 'DEPT_ADMIN')
                Department dashboard — {{ $scopeLabel }}
            @elseif($dashType === 'VIEWER')
                View-only access — {{ $scopeLabel }}
            @else
                Your sub-department workspace — {{ $scopeLabel }}
            @endif
        </p>
        @if(!empty($context->breadcrumb))
        <div class="welcome-time"><i class="bi bi-diagram-3 me-1"></i>{{ implode(' → ', $context->breadcrumb) }}</div>
        @endif
        <div class="welcome-time"><i class="bi bi-clock me-1"></i>{{ now()->format('l, d F Y') }}</div>
    </div>
    <div class="welcome-actions">
        @if($canUpload)
        <button class="welcome-btn solid" onclick="openUploadModal()">
            <i class="bi bi-cloud-upload-fill"></i> Upload File
        </button>
        @endif
        @if($stats['pending_my_uploads'] ?? 0)
        <a href="{{ route('approvals.index') }}" class="welcome-btn">
            <i class="bi bi-hourglass-split"></i> My Pending ({{ $stats['pending_my_uploads'] }})
        </a>
        @endif
        @if(($context->isDeptAdmin || $context->isAdmin) && ($stats['pending_dept_approval'] ?? 0))
        <a href="{{ route('approvals.index') }}" class="welcome-btn">
            <i class="bi bi-check2-square"></i> Dept Queue ({{ $stats['pending_dept_approval'] }})
        </a>
        @endif
        @if($context->isAdmin && ($stats['pending_system_approval'] ?? 0))
        <a href="{{ route('approvals.index') }}" class="welcome-btn">
            <i class="bi bi-shield-check"></i> System Queue ({{ $stats['pending_system_approval'] }})
        </a>
        @endif
        @if($canFolders)
        <a href="{{ route('folder.create') }}" class="welcome-btn">
            <i class="bi bi-folder-plus"></i> New Folder
        </a>
        @endif
        <a href="{{ route('search.advanced') }}" class="welcome-btn">
            <i class="bi bi-search"></i> Search Docs
        </a>
    </div>
</div>

{{-- ── Stat Cards ── --}}
<div class="stats-row" style="margin-bottom:16px">
    <a href="{{ route('files.recent', ['period' => 'today']) }}" class="stat-card" style="text-decoration:none;color:inherit">
        <div class="stat-icon" style="background:#ECFDF5">📅</div>
        <div>
            <div class="stat-num">{{ $stats['todays_uploads'] ?? 0 }}</div>
            <div class="stat-label">Today's Uploads</div>
            <div class="stat-sub">{{ $stats['todays_bytes_human'] ?? '0 B' }} uploaded today</div>
        </div>
    </a>
    <div class="stat-card">
        <div class="stat-icon" style="background:#EFF6FF">📁</div>
        <div>
            <div class="stat-num">{{ $stats['root_folders'] }}</div>
            <div class="stat-label">{{ $isAdmin ? 'Root Folders' : 'My Folders' }}</div>
            <div class="stat-sub">{{ $isAdmin ? 'Top-level directories' : 'Folders you created' }}</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon" style="background:#F0FDF4">📄</div>
        <div>
            <div class="stat-num">{{ $stats['total_files'] }}</div>
            <div class="stat-label">{{ $isAdmin ? 'Total Files' : 'Accessible Files' }}</div>
            <div class="stat-sub">{{ $isAdmin ? 'Across all folders' : 'Published + your uploads' }}</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon" style="background:#FFF7ED">👥</div>
        <div>
            <div class="stat-num">{{ $stats['team_members'] ?? ($isAdmin ? $stats['unique_owners'] : 1) }}</div>
            <div class="stat-label">{{ $isAdmin ? 'Team Preview' : 'Team Members' }}</div>
            <div class="stat-sub">{{ $context->isDeptAdmin ? 'In your department' : ($isAdmin ? 'Recent employees' : 'In your sub-dept') }}</div>
        </div>
    </div>
</div>

{{-- ── Storage Usage (quota) ── --}}
@php
    $storageLevel = $stats['storage_level'] ?? 'ok';
    $barColor = match ($storageLevel) {
        'critical' => '#dc2626',
        'warn'     => '#d97706',
        default    => '#4f46e5',
    };
@endphp
<div class="card border-0 shadow-sm mb-4" style="padding:18px 20px">
    <div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-2">
        <div>
            <div style="font-size:14px;font-weight:700;color:#1e1b4b">
                <i class="bi bi-hdd text-primary me-1"></i> Storage Usage
            </div>
            <div class="small text-muted">
                {{ $stats['storage_human'] ?? '0 B' }} used
                @if(!empty($stats['storage_quota_human']))
                    of {{ $stats['storage_quota_human'] }} quota
                    ({{ $stats['storage_percent'] }}%)
                @else
                    in your accessible documents
                @endif
            </div>
        </div>
        <div class="d-flex gap-2 align-items-center">
            @if($storageLevel === 'warn')
                <span class="badge bg-warning text-dark">Approaching quota</span>
            @elseif($storageLevel === 'critical')
                <span class="badge bg-danger">Quota nearly full</span>
            @endif
            <a href="{{ route('reports.index') }}" class="btn btn-outline btn-sm">Details</a>
        </div>
    </div>
    @if(!empty($stats['storage_quota_bytes']))
    <div class="progress-track" style="height:10px">
        <div class="progress-fill" style="width:{{ min(100, $stats['storage_percent'] ?? 0) }}%;background:{{ $barColor }}"></div>
    </div>
    <div class="progress-label d-flex justify-content-between">
        <span>{{ $stats['storage_percent'] }}% of quota</span>
        <span>{{ $stats['storage_remaining_human'] }} remaining</span>
    </div>
    @else
    <p class="small text-muted mb-0">Set <code>STORAGE_QUOTA_GB</code> in <code>.env</code> to enable the quota bar.</p>
    @endif
</div>

@if(($todays_files ?? collect())->isNotEmpty())
<div class="section-header" style="margin-bottom:12px">
    <div class="section-title">📅 Today's Uploads</div>
    <a href="{{ route('files.recent', ['period' => 'today']) }}" class="btn btn-outline btn-sm">View all</a>
</div>
<div class="card border-0 shadow-sm mb-4">
    <div class="table-responsive">
        <table class="table table-sm mb-0">
            <thead class="table-light"><tr><th>File</th><th>Folder</th><th>Owner</th><th>Status</th><th>Time</th></tr></thead>
            <tbody>
            @foreach($todays_files as $file)
            <tr>
                <td><a href="{{ route('files.show', $file->id) }}">{{ Str::limit($file->name, 40) }}</a></td>
                <td>{{ $file->folder?->name ?? '—' }}</td>
                <td>{{ $file->uploadedBy?->name ?? '—' }}</td>
                <td>
                    <span class="badge bg-{{ ($file->approval_status ?? 'published') === 'published' ? 'success' : (($file->approval_status ?? '') === 'rejected' ? 'danger' : 'secondary') }}">
                        {{ str_replace('_', ' ', ucfirst($file->approval_status ?? 'published')) }}
                    </span>
                </td>
                <td>{{ $file->created_at->format('H:i') }}</td>
            </tr>
            @endforeach
            </tbody>
        </table>
    </div>
</div>
@elseif(($stats['todays_uploads'] ?? 0) === 0)
<div class="card border-0 shadow-sm mb-4" style="padding:16px 20px">
    <div class="d-flex align-items-center justify-content-between flex-wrap gap-2">
        <div>
            <div style="font-size:14px;font-weight:600;color:#1e1b4b">📅 Today's Uploads</div>
            <div class="small text-muted mb-0">No documents uploaded today in your scope.</div>
        </div>
        @if($canUpload)
        <button class="btn btn-primary btn-sm" onclick="openUploadModal()">Upload File</button>
        @endif
    </div>
</div>
@endif

@if($context->isDeptAdmin && ($sub_departments ?? collect())->isNotEmpty())
<div class="section-header" style="margin-bottom:12px">
    <div class="section-title">🏢 Sub-Departments in {{ $context->department?->name }}</div>
</div>
<div class="card border-0 shadow-sm mb-4">
    <div class="table-responsive">
        <table class="table table-sm mb-0">
            <thead class="table-light"><tr><th>Sub-Department</th><th>Users</th><th>Published Files</th></tr></thead>
            <tbody>
            @foreach($sub_departments as $sub)
            <tr>
                <td>{{ $sub['name'] }}</td>
                <td>{{ $sub['user_count'] }}</td>
                <td>{{ $sub['file_count'] }}</td>
            </tr>
            @endforeach
            </tbody>
        </table>
    </div>
</div>
@endif

@if(($team ?? collect())->isNotEmpty())
<div class="section-header" style="margin-bottom:12px">
    <div class="section-title">👥 Team</div>
</div>
<div class="card border-0 shadow-sm mb-4" style="padding:16px">
    <div class="d-flex flex-wrap gap-2">
        @foreach($team as $member)
        <span class="badge bg-light text-dark border">{{ $member->name }}</span>
        @endforeach
    </div>
</div>
@endif

@if(($recent_files ?? collect())->isNotEmpty())
<div class="section-header" style="margin-bottom:12px">
    <div class="section-title">🕐 Recent Published Files</div>
    <a href="{{ route('files.recent') }}" class="btn btn-outline btn-sm">View all</a>
</div>
<div class="card border-0 shadow-sm mb-4">
    <div class="table-responsive">
        <table class="table table-sm mb-0">
            <thead class="table-light"><tr><th>File</th><th>Folder</th><th>Owner</th><th>Date</th></tr></thead>
            <tbody>
            @foreach($recent_files as $file)
            <tr>
                <td><a href="{{ route('files.show', $file->id) }}">{{ Str::limit($file->name, 40) }}</a></td>
                <td>{{ $file->folder?->name ?? '—' }}</td>
                <td>{{ $file->uploadedBy?->name ?? '—' }}</td>
                <td>{{ $file->created_at->format('d M Y') }}</td>
            </tr>
            @endforeach
            </tbody>
        </table>
    </div>
</div>
@endif

{{-- ── Quick Actions ── --}}
<div class="section-header" style="margin-bottom:12px">
    <div class="section-title"><i class="bi bi-lightning-charge-fill text-warning me-1"></i> Quick Actions</div>
</div>
<div class="quick-action-grid" style="margin-bottom:32px">
    <a href="{{ route('files.recent') }}" class="quick-action-card">
        <span class="quick-action-icon-wrap qa-slate"><i class="bi bi-clock-history"></i></span>
        <div class="quick-action-label">Recent Files</div>
        <div class="quick-action-hint">Last 30 days</div>
    </a>
    <a href="{{ route('search.basic') }}" class="quick-action-card">
        <span class="quick-action-icon-wrap qa-indigo"><i class="bi bi-search"></i></span>
        <div class="quick-action-label">Quick Search</div>
        <div class="quick-action-hint">Find by keyword</div>
    </a>
    <a href="{{ route('search.advanced') }}" class="quick-action-card">
        <span class="quick-action-icon-wrap qa-violet"><i class="bi bi-funnel"></i></span>
        <div class="quick-action-label">Advanced Search</div>
        <div class="quick-action-hint">Filter by type &amp; date</div>
    </a>
    <a href="{{ route('search.saved') }}" class="quick-action-card">
        <span class="quick-action-icon-wrap qa-amber"><i class="bi bi-bookmark-star"></i></span>
        <div class="quick-action-label">Saved Searches</div>
        <div class="quick-action-hint">Reuse queries</div>
    </a>
    <a href="{{ route('search.ocr') }}" class="quick-action-card">
        <span class="quick-action-icon-wrap qa-teal"><i class="bi bi-eyeglasses"></i></span>
        <div class="quick-action-label">OCR Search</div>
        <div class="quick-action-hint">Search extracted text</div>
    </a>
    <a href="{{ route('reports.index') }}" class="quick-action-card">
        <span class="quick-action-icon-wrap qa-violet"><i class="bi bi-bar-chart-fill"></i></span>
        <div class="quick-action-label">Reports</div>
        <div class="quick-action-hint">Analytics &amp; charts</div>
    </a>
    <a href="{{ route('approvals.index') }}" class="quick-action-card">
        <span class="quick-action-icon-wrap qa-green"><i class="bi bi-check2-square"></i></span>
        <div class="quick-action-label">Approvals</div>
        <div class="quick-action-hint">Review documents</div>
    </a>
    @if($canUpload)
    <a href="#" onclick="openUploadModal(); return false;" class="quick-action-card">
        <span class="quick-action-icon-wrap qa-sky"><i class="bi bi-cloud-arrow-up"></i></span>
        <div class="quick-action-label">Upload</div>
        <div class="quick-action-hint">Add a document</div>
    </a>
    @endif
    @if($isAdmin)
    <a href="{{ route('admin.employees') }}" class="quick-action-card">
        <span class="quick-action-icon-wrap qa-rose"><i class="bi bi-people"></i></span>
        <div class="quick-action-label">Employees</div>
        <div class="quick-action-hint">Manage users</div>
    </a>
    <a href="{{ route('admin.organizations') }}" class="quick-action-card">
        <span class="quick-action-icon-wrap qa-teal"><i class="bi bi-building"></i></span>
        <div class="quick-action-label">Organizations</div>
        <div class="quick-action-hint">Hierarchy &amp; depts</div>
    </a>
    <a href="{{ route('admin.activity') }}" class="quick-action-card">
        <span class="quick-action-icon-wrap qa-slate"><i class="bi bi-journal-text"></i></span>
        <div class="quick-action-label">Activity Log</div>
        <div class="quick-action-hint">Audit trail</div>
    </a>
    @endif
</div>

{{-- ── Folders ── --}}
<div class="section-header">
    <div class="section-title">📁 {{ $isAdmin ? 'All Root Folders' : ($context->isDeptAdmin ? 'Department Folders' : 'My Folders') }}</div>
    @if($canFolders)
    <a href="{{ route('folder.create') }}" class="btn btn-outline btn-sm">
        <i class="bi bi-folder-plus me-1"></i>New Folder
    </a>
    @endif
</div>

@if($folders->isEmpty())
    <div class="dms-empty-state">
        <div style="font-size:48px;margin-bottom:14px">📁</div>
        @if($isAdmin)
            <h5>No folders yet</h5>
            <p>Create the first folder to start organising documents.</p>
        @else
            <h5>You haven't created any folders yet</h5>
            <p>Create a folder to start organising your documents.</p>
        @endif
        @if($canFolders)
        <a href="{{ route('folder.create') }}" class="btn btn-primary">
            <i class="bi bi-folder-plus me-1"></i>Create First Folder
        </a>
        @endif
    </div>
@else
    <div class="folder-grid">
        @foreach($folders as $folder)
            <a href="{{ route('folder.show', $folder->id) }}" class="folder-card">
                <div class="folder-icon" style="background:{{ $folder->category?->color ?? '#FEF3C7' }}">📁</div>
                <div>
                    <div class="folder-name">{{ $folder->name }}</div>
                    <div class="folder-meta">
                        ↳ {{ $folder->sub_folder_count ?? 0 }} sub-folder{{ ($folder->sub_folder_count ?? 0) != 1 ? 's' : '' }}
                        · {{ $folder->direct_file_count ?? 0 }} file{{ ($folder->direct_file_count ?? 0) != 1 ? 's' : '' }}
                        · {{ $folder->storage_human ?? '0 B' }}
                    </div>
                    <div class="folder-date">
                        🗓 {{ $folder->created_at->format('d M Y') }}
                    </div>
                </div>
            </a>
        @endforeach
    </div>
@endif

@endsection
