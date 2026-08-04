{{-- resources/views/dashboard/index.blade.php --}}
{{-- FIXED: Stats and folder cards are now scoped to the logged-in user.      --}}
{{--        Admins see global counts; normal users see only their own data.    --}}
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
    // UI-REDESIGN START: employee folder creation UI restriction
    $canFolders = $user->hasPermission('manage_folders') && ! $user->roles->contains('role_name', 'Employee');
    // UI-REDESIGN END
    // $isAdmin is passed from DashboardController; fall back gracefully
    $isAdmin    = $isAdmin ?? $user->isAdmin();
    // UI-REDESIGN START: dashboard formatting helpers
    $formatBytes = function (int $bytes): string {
        if ($bytes >= 1073741824) return round($bytes / 1073741824, 2).' GB';
        if ($bytes >= 1048576) return round($bytes / 1048576, 1).' MB';
        if ($bytes >= 1024) return round($bytes / 1024, 1).' KB';
        return $bytes.' B';
    };
    $trendDays = collect(range(6, 0))->map(fn ($offset) => now()->subDays($offset)->toDateString());
    $maxTrend = max(1, (int) collect($uploadTrend ?? [])->max());
    // UI-REDESIGN END
@endphp

{{-- ── Welcome Banner ── --}}
{{-- UI-REDESIGN START: focused dashboard welcome and primary actions --}}
<div class="welcome-banner">
    <div class="welcome-text">
        <h2>{{ $greeting }}, {{ Str::before($user->name, ' ') }} 👋</h2>
        <p>{{ $isAdmin ? "Here's a global overview of the document system." : "Here are your documents and folders." }}</p>
        <div class="welcome-time"><i class="bi bi-clock me-1"></i>{{ now()->format('l, d F Y') }}</div>
    </div>
    {{-- UI-REDESIGN START: dashboard upload/search moved to My Documents --}}
    <div class="welcome-actions">
        <a href="{{ route('documents.index') }}" class="welcome-btn solid">
            <i class="bi bi-folder2-open"></i> Open My Documents
        </a>
    </div>
    {{-- UI-REDESIGN END --}}
</div>
{{-- UI-REDESIGN END --}}

{{-- ── Stat Cards ── --}}
<div class="stats-row" style="margin-bottom:28px">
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
            <div class="stat-label">{{ $isAdmin ? 'Total Files' : 'My Files' }}</div>
            <div class="stat-sub">{{ $isAdmin ? 'Across all folders' : 'Files you uploaded' }}</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon" style="background:#FFF7ED">👥</div>
        <div>
            <div class="stat-num">{{ $stats['unique_owners'] }}</div>
            <div class="stat-label">{{ $isAdmin ? 'Unique Owners' : 'Owner' }}</div>
            <div class="stat-sub">{{ $isAdmin ? 'Document owners' : 'Documents uploaded by you' }}</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon" style="background:#FDF4FF">🗂</div>
        <div>
            <div class="stat-num">{{ $stats['file_types'] }}</div>
            <div class="stat-label">File Types</div>
            <div class="stat-sub">{{ $isAdmin ? 'Distinct types in system' : 'Distinct types in your files' }}</div>
        </div>
    </div>
</div>

{{-- ── Quick Actions ── --}}
{{-- UI-REDESIGN START: complete SRS dashboard KPI cards --}}
<div class="stats-row dashboard-kpi-grid">
    @foreach([
        ['icon' => 'bi-cloud-upload', 'value' => $stats['today_uploads'], 'label' => 'Today uploads', 'sub' => 'New latest documents today'],
        ['icon' => 'bi-send-check', 'value' => $stats['pending_approvals'], 'label' => 'Pending approvals', 'sub' => 'Visible workflow queue'],
        ['icon' => 'bi-check2-circle', 'value' => $stats['approved_docs'], 'label' => 'Approved docs', 'sub' => 'Current approved records'],
        ['icon' => 'bi-calendar-x', 'value' => $stats['expired_docs'], 'label' => 'Expired docs', 'sub' => 'Past expiry metadata'],
        ['icon' => 'bi-archive', 'value' => $stats['archived_docs'], 'label' => 'Archived docs', 'sub' => 'Retention archive'],
        ['icon' => 'bi-hdd', 'value' => $formatBytes($stats['storage_bytes']), 'label' => 'Storage usage', 'sub' => $stats['file_types'].' file type'.($stats['file_types'] === 1 ? '' : 's')],
    ] as $card)
        <div class="stat-card">
            <div class="stat-icon"><i class="bi {{ $card['icon'] }}"></i></div>
            <div>
                <div class="stat-num">{{ $card['value'] }}</div>
                <div class="stat-label">{{ $card['label'] }}</div>
                <div class="stat-sub">{{ $card['sub'] }}</div>
            </div>
        </div>
    @endforeach
</div>
{{-- UI-REDESIGN END --}}

<div class="section-header" style="margin-bottom:12px">
    <div class="section-title">⚡ Quick Actions</div>
</div>
<div class="quick-action-grid" style="margin-bottom:32px">
    <a href="{{ route('files.recent') }}" class="quick-action-card">
        <span class="quick-action-icon">🕐</span>
        <div class="quick-action-label">Recent Files</div>
    </a>
    {{-- UI-REDESIGN START: dashboard search/upload entry points moved to My Documents --}}
    @if(false)
    <a href="{{ route('documents.index') }}" class="quick-action-card">
        <span class="quick-action-icon">🔍</span>
        <div class="quick-action-label">Quick Search</div>
    </a>
    <a href="{{ route('documents.index') }}" class="quick-action-card">
        <span class="quick-action-icon">🔬</span>
        <div class="quick-action-label">Advanced Search</div>
    </a>
    <a href="{{ route('documents.index') }}" class="quick-action-card">
        <span class="quick-action-icon">🔖</span>
        <div class="quick-action-label">Saved Searches</div>
    </a>
    @if($canUpload)
    <a href="#" onclick="openUploadModal(); return false;" class="quick-action-card">
        <span class="quick-action-icon">⬆️</span>
        <div class="quick-action-label">Upload Document</div>
    </a>
    @endif
    @endif
    <a href="{{ route('documents.index') }}" class="quick-action-card">
        <span class="quick-action-icon">📁</span>
        <div class="quick-action-label">My Documents</div>
    </a>
    {{-- UI-REDESIGN END --}}
    @if($isAdmin)
    {{-- Admin-only quick actions --}}
    <a href="{{ route('admin.employees') }}" class="quick-action-card">
        <span class="quick-action-icon">👤</span>
        <div class="quick-action-label">Manage Employees</div>
    </a>
    <a href="{{ route('admin.organizations') }}" class="quick-action-card">
        <span class="quick-action-icon">🏢</span>
        <div class="quick-action-label">Organizations</div>
    </a>
    <a href="{{ route('admin.activity') }}" class="quick-action-card">
        <span class="quick-action-icon">📋</span>
        <div class="quick-action-label">Activity Log</div>
    </a>
    @endif
</div>

{{-- ── Folders ── --}}
<div class="section-header">
    <div class="section-title">📁 {{ $isAdmin ? 'All Root Folders' : 'My Folders' }}</div>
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
                    </div>
                    <div class="folder-date">
                        🗓 {{ $folder->created_at->format('d M Y') }}
                    </div>
                </div>
            </a>
        @endforeach
    </div>
@endif

{{-- UI-REDESIGN START: dashboard workflow clarity panels --}}
<div class="dashboard-panel-grid">
    <section class="card dashboard-panel">
        <div class="metadata-card-header">
            <div>
                <h2>Recent documents</h2>
                <p>Latest visible files in your workspace.</p>
            </div>
            <a href="{{ route('files.recent') }}" class="btn btn-outline btn-sm">View all</a>
        </div>
        <div class="dashboard-list">
            @forelse($recentFiles as $file)
                <a class="dashboard-list-row" href="{{ route('files.show', $file->id) }}">
                    <span class="dashboard-row-icon"><i class="bi bi-file-earmark-text"></i></span>
                    <span><strong>{{ $file->name }}</strong><small>{{ $file->folder?->name ?? 'Unfiled' }} · {{ $file->created_at?->diffForHumans() }}</small></span>
                    <span class="badge badge-gray">{{ $file->document_type ?? 'Document' }}</span>
                </a>
            @empty
                <x-ui.empty-state icon="bi-file-earmark" title="No documents yet" message="Upload or receive access to documents to populate this list." />
            @endforelse
        </div>
    </section>

    <section class="card dashboard-panel">
        <div class="metadata-card-header">
            <div>
                <h2>Recent activity</h2>
                <p>Audit events from your visible workspace.</p>
            </div>
            <a href="{{ route('activity.index') }}" class="btn btn-outline btn-sm">Audit log</a>
        </div>
        <div class="dashboard-list">
            @forelse($recentActivities as $activity)
                <div class="dashboard-list-row">
                    <span class="dashboard-row-icon"><i class="bi bi-activity"></i></span>
                    <span><strong>{{ Str::headline($activity->action) }}</strong><small>{{ $activity->employee?->name ?? 'System' }} · {{ $activity->created_at?->diffForHumans() }}</small></span>
                </div>
            @empty
                <x-ui.empty-state icon="bi-activity" title="No activity yet" message="Document actions will appear here as people work." />
            @endforelse
        </div>
    </section>

    <section class="card dashboard-panel">
        <div class="metadata-card-header">
            <div>
                <h2>Favorite folders</h2>
                <p>Your pinned workspace shortcuts.</p>
            </div>
            <a href="{{ route('documents.index') }}" class="btn btn-outline btn-sm">Manage</a>
        </div>
        <div class="dashboard-list">
            @forelse($favoriteFolders as $favorite)
                <a class="dashboard-list-row" href="{{ route('folder.show', $favorite->id) }}">
                    <span class="dashboard-row-icon"><i class="bi bi-star-fill"></i></span>
                    <span><strong>{{ $favorite->name }}</strong><small>{{ $favorite->files_count }} file{{ $favorite->files_count === 1 ? '' : 's' }} · {{ $favorite->children_count }} folder{{ $favorite->children_count === 1 ? '' : 's' }}</small></span>
                </a>
            @empty
                <x-ui.empty-state icon="bi-star" title="No favorites yet" message="Star folders from the document library for quick access." />
            @endforelse
        </div>
    </section>
</div>

<div class="dashboard-panel-grid dashboard-panel-grid-secondary">
    <section class="card dashboard-panel">
        <div class="metadata-card-header">
            <div>
                <h2>Workflow status</h2>
                <p>Status mix across visible latest documents.</p>
            </div>
            <a href="{{ route('workflow.inbox') }}" class="btn btn-outline btn-sm">Inbox</a>
        </div>
        <div class="report-breakdown-list">
            @forelse($workflowStatus as $label => $count)
                <div class="report-breakdown-row">
                    <span>{{ Str::headline($label) }}</span>
                    <div class="report-breakdown-bar"><span style="width: {{ min(100, ($count / max(1, $stats['total_files'])) * 100) }}%"></span></div>
                    <strong>{{ $count }}</strong>
                </div>
            @empty
                <x-ui.empty-state icon="bi-kanban" title="No workflow status yet" message="Metadata status values will appear once documents are classified." />
            @endforelse
        </div>
    </section>

    <section class="card dashboard-panel">
        <div class="metadata-card-header">
            <div>
                <h2>Upload trend</h2>
                <p>Latest-document upload volume over the last seven days.</p>
            </div>
            <a href="{{ route('reports.index') }}" class="btn btn-outline btn-sm">Reports</a>
        </div>
        <div class="dashboard-trend">
            @foreach($trendDays as $day)
                @php($count = (int) (($uploadTrend ?? collect())->get($day, 0)))
                <div class="dashboard-trend-day">
                    <div class="dashboard-trend-bar" style="height: {{ max(8, ($count / $maxTrend) * 100) }}%"></div>
                    <span>{{ \Carbon\Carbon::parse($day)->format('D') }}</span>
                    <strong>{{ $count }}</strong>
                </div>
            @endforeach
        </div>
    </section>
</div>

<section class="card dashboard-panel dashboard-favorite-documents">
    <div class="metadata-card-header">
        <div>
            <h2>Favorite documents</h2>
            <p>Files you have pinned for fast retrieval.</p>
        </div>
    </div>
    <div class="dashboard-list">
        @forelse($favoriteDocuments as $favoriteFile)
            <a class="dashboard-list-row" href="{{ route('files.show', $favoriteFile->id) }}">
                <span class="dashboard-row-icon"><i class="bi bi-star-fill"></i></span>
                <span><strong>{{ $favoriteFile->name }}</strong><small>{{ $favoriteFile->folder?->name ?? 'Unfiled' }} · {{ $favoriteFile->updated_at?->diffForHumans() }}</small></span>
                <span class="badge badge-gray">{{ $favoriteFile->document_type ?? 'Document' }}</span>
            </a>
        @empty
            <x-ui.empty-state icon="bi-star" title="No favorite documents" message="Open a document preview and star it to keep it here." />
        @endforelse
    </div>
</section>
{{-- UI-REDESIGN END --}}

@endsection
