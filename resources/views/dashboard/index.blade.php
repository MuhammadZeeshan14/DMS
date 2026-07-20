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
    $canFolders = $user->hasPermission('manage_folders');
    // $isAdmin is passed from DashboardController; fall back gracefully
    $isAdmin    = $isAdmin ?? $user->isAdmin();
@endphp

{{-- ── Welcome Banner ── --}}
{{-- UI-REDESIGN START: focused dashboard welcome and primary actions --}}
<div class="welcome-banner">
    <div class="welcome-text">
        <h2>{{ $greeting }}, {{ Str::before($user->name, ' ') }} 👋</h2>
        <p>{{ $isAdmin ? "Here's a global overview of the document system." : "Here are your documents and folders." }}</p>
        <div class="welcome-time"><i class="bi bi-clock me-1"></i>{{ now()->format('l, d F Y') }}</div>
    </div>
    <div class="welcome-actions">
        @if($canUpload)
        <button class="welcome-btn solid" onclick="openUploadModal()">
            <i class="bi bi-cloud-upload-fill"></i> Upload File
        </button>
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
<div class="section-header" style="margin-bottom:12px">
    <div class="section-title">⚡ Quick Actions</div>
</div>
<div class="quick-action-grid" style="margin-bottom:32px">
    <a href="{{ route('files.recent') }}" class="quick-action-card">
        <span class="quick-action-icon">🕐</span>
        <div class="quick-action-label">Recent Files</div>
    </a>
    <a href="{{ route('search.basic') }}" class="quick-action-card">
        <span class="quick-action-icon">🔍</span>
        <div class="quick-action-label">Quick Search</div>
    </a>
    <a href="{{ route('search.advanced') }}" class="quick-action-card">
        <span class="quick-action-icon">🔬</span>
        <div class="quick-action-label">Advanced Search</div>
    </a>
    <a href="{{ route('search.saved') }}" class="quick-action-card">
        <span class="quick-action-icon">🔖</span>
        <div class="quick-action-label">Saved Searches</div>
    </a>
    @if($canUpload)
    <a href="#" onclick="openUploadModal(); return false;" class="quick-action-card">
        <span class="quick-action-icon">⬆️</span>
        <div class="quick-action-label">Upload Document</div>
    </a>
    @endif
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

@endsection
