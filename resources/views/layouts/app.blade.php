<!DOCTYPE html>
{{-- UI-REDESIGN START: themed application document shell --}}
<html lang="en" data-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    {{-- Expose user permissions to JS for role-based UI --}}
    <meta name="user-permissions" content="{{ json_encode(auth()->user()->permissions->pluck('permission_name') ?? []) }}">
    <meta name="user-roles"       content="{{ json_encode(auth()->user()->roles->pluck('role_name') ?? []) }}">
    <meta name="user-data-scope"  content="{{ auth()->user()->getBroadestDataScope() }}">
    <title>DMS Pro — @yield('title', 'Dashboard')</title>
    <script>
        // UI-REDESIGN: Apply the saved theme before paint to prevent a color flash.
        document.documentElement.dataset.theme = localStorage.getItem('dms_theme') === 'dark' ? 'dark' : 'light';
    </script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    @stack('styles')
    {{-- UI-REDESIGN: Load the shared design system after page legacy styles so theme tokens win consistently. --}}
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="app-shell">
{{-- UI-REDESIGN END --}}

@php
    $user       = auth()->user();
    $canUpload  = $user->hasPermission('upload_files');
    $canFolders = $user->hasPermission('manage_folders');
    // FIXED: use the isAdmin() helper on Employee model instead of repeating the long call
    $isAdmin    = $user->isAdmin();
@endphp

{{-- ════════════════════════════════════════════════════════
     SIDEBAR
════════════════════════════════════════════════════════ --}}
<aside class="sidebar" id="sidebar">

    {{-- Brand + collapse toggle --}}
    <div class="sidebar-brand">
        <div class="brand-icon">D</div>
        <div style="flex:1;min-width:0">
            <div class="brand-name">DMS Pro</div>
            <div class="brand-sub">Document Control</div>
        </div>
        <button class="sidebar-toggle-btn d-none d-lg-flex" id="sidebarCollapseBtn"
                title="Collapse sidebar" onclick="toggleSidebar()">
            <i class="bi bi-layout-sidebar-reverse" style="font-size:14px"></i>
        </button>
    </div>

    {{-- Main nav — visible to all authenticated users --}}
    {{-- UI-REDESIGN START: workflow-oriented sidebar navigation --}}
    <div class="sidebar-scroll">
    <div class="sidebar-section">Workspace</div>
    <a href="{{ route('dashboard') }}"
       class="sidebar-item {{ request()->routeIs('dashboard') ? 'active' : '' }}"
       data-label="Dashboard">
        <i class="bi bi-grid-1x2-fill icon"></i><span>Dashboard</span>
    </a>
    <a href="{{ route('documents.index') }}"
       class="sidebar-item {{ request()->routeIs('documents.*') ? 'active' : '' }}"
       data-label="{{ $isAdmin ? 'All Documents' : 'My Documents' }}">
        <i class="bi bi-folder2-open icon"></i><span>{{ $isAdmin ? 'All Documents' : 'My Documents' }}</span>
    </a>
    <a href="{{ route('files.recent') }}"
       class="sidebar-item {{ request()->routeIs('files.recent') ? 'active' : '' }}"
       data-label="Recent Files">
        <i class="bi bi-clock-history icon"></i><span>Recent Files</span>
    </a>
    {{-- UI-REDESIGN START: archive management navigation --}}
    @if($user->hasPermission('view_files'))
    <a href="{{ route('archive.index') }}"
       class="sidebar-item {{ request()->routeIs('archive.*') ? 'active' : '' }}"
       data-label="Archive">
        <i class="bi bi-archive-fill icon"></i><span>Archive</span>
    </a>
    @endif
    {{-- UI-REDESIGN END --}}
    {{-- UI-REDESIGN START: reports and analytics navigation --}}
    @if($user->hasPermission('view_files'))
    <a href="{{ route('reports.index') }}"
       class="sidebar-item {{ request()->routeIs('reports.*') ? 'active' : '' }}"
       data-label="Reports">
        <i class="bi bi-bar-chart-fill icon"></i><span>Reports</span>
    </a>
    @endif
    {{-- UI-REDESIGN END --}}
    <a href="{{ route('activity.index') }}"
       class="sidebar-item {{ request()->routeIs('activity.index') ? 'active' : '' }}"
       data-label="My Activity">
        <i class="bi bi-clock-history icon"></i><span>My Activity</span>
    </a>
    {{-- UI-REDESIGN START: notification center navigation --}}
    <a href="{{ route('notifications.index') }}"
       class="sidebar-item {{ request()->routeIs('notifications.*') ? 'active' : '' }}"
       data-label="Notifications">
        <i class="bi bi-bell-fill icon"></i><span>Notifications</span>
        <span class="sidebar-badge d-none" id="notification-sidebar-badge">0</span>
    </a>
    {{-- UI-REDESIGN END --}}
    {{-- UI-REDESIGN START: external sharing navigation --}}
    @if($user->hasPermission('manage_permissions'))
    <a href="{{ route('external-links.manage') }}"
       class="sidebar-item {{ request()->routeIs('external-links.manage') ? 'active' : '' }}"
       data-label="External Links">
        <i class="bi bi-link-45deg icon"></i><span>External Links</span>
    </a>
    @endif
    {{-- UI-REDESIGN END --}}
    {{-- UI-REDESIGN START: help center navigation --}}
    <a href="{{ route('help.index') }}"
       class="sidebar-item {{ request()->routeIs('help.*') ? 'active' : '' }}"
       data-label="Help Center">
        <i class="bi bi-question-circle-fill icon"></i><span>Help Center</span>
    </a>
    {{-- UI-REDESIGN END --}}
    {{-- UI-REDESIGN START: document approval inbox navigation --}}
    @if($user->hasPermission('approve_files') || $isAdmin)
    <a href="{{ route('workflow.inbox') }}"
       class="sidebar-item {{ request()->routeIs('workflow.*') ? 'active' : '' }}"
       data-label="Workflow Inbox">
        <i class="bi bi-inboxes-fill icon"></i><span>Workflow Inbox</span>
    </a>
    @endif
    {{-- UI-REDESIGN END --}}

    {{-- Upload — only for users with upload_files permission --}}
    @if($canUpload)
    <div class="sidebar-divider"></div>
    <div class="sidebar-section">Actions</div>
    <a href="#" class="sidebar-item" onclick="openUploadModal(); return false;" data-label="Upload File">
        <i class="bi bi-cloud-upload-fill icon"></i><span>Upload File</span>
    </a>
    @endif

    {{-- UI-REDESIGN START: category management navigation --}}
    @if($canFolders)
    <a href="{{ route('categories.index') }}"
       class="sidebar-item {{ request()->routeIs('categories.*') ? 'active' : '' }}"
       data-label="Categories">
        <i class="bi bi-tags-fill icon"></i><span>Categories</span>
    </a>
    @endif
    {{-- UI-REDESIGN END --}}

    {{-- ── Admin section — HIDDEN from non-admin users ── --}}
    @if($isAdmin)
    <div class="sidebar-divider"></div>
    <div class="sidebar-section">Administration</div>
    <a href="{{ route('admin.employees') }}"
       class="sidebar-item {{ request()->routeIs('admin.employees*') ? 'active' : '' }}"
       data-label="Employees">
        <i class="bi bi-people-fill icon"></i><span>Employees</span>
    </a>
    <a href="{{ route('admin.pending') }}"
       class="sidebar-item {{ request()->routeIs('admin.pending*') ? 'active' : '' }}"
       id="pending-link" data-label="Pending Approvals">
        <i class="bi bi-hourglass-split icon"></i>
        <span>Pending Approvals</span>
        <span class="sidebar-badge d-none" id="pending-badge">0</span>
    </a>
    <a href="{{ route('admin.organizations') }}"
       class="sidebar-item {{ request()->routeIs('admin.organizations*') ? 'active' : '' }}"
       data-label="Organizations">
        <i class="bi bi-building icon"></i><span>Organizations</span>
    </a>
    <a href="{{ route('admin.roles') }}"
       class="sidebar-item {{ request()->routeIs('admin.roles*') ? 'active' : '' }}"
       data-label="Roles">
        <i class="bi bi-shield-fill-check icon"></i><span>Roles</span>
    </a>
    <a href="{{ route('admin.activity') }}"
       class="sidebar-item {{ request()->routeIs('admin.activity*') ? 'active' : '' }}"
       data-label="Activity Log">
        <i class="bi bi-activity icon"></i><span>Activity Log</span>
    </a>
    {{-- UI-REDESIGN START: backup and restore navigation --}}
    <a href="{{ route('admin.backups.index') }}"
       class="sidebar-item {{ request()->routeIs('admin.backups.*') ? 'active' : '' }}"
       data-label="Backups">
        <i class="bi bi-database-fill-gear icon"></i><span>Backups</span>
    </a>
    {{-- UI-REDESIGN END --}}
    @endif
    {{-- END admin-only section --}}

    {{-- Folders — visible to all logged-in users, but scoped to their visible folders --}}
    <div class="sidebar-divider"></div>
    <div class="sidebar-section">
        {{ $isAdmin ? 'Folders' : 'My Folders' }}
        @if($canFolders)
            <a href="{{ route('folder.create') }}" class="sidebar-add-btn" title="New folder">+</a>
        @endif
    </div>
    <div class="sidebar-folders">
        @forelse($sidebarFolders ?? [] as $folder)
            <a href="{{ route('folder.show', $folder) }}" class="folder-item">
                <span class="folder-dot"
                      style="background:{{ preg_match('/^#[0-9A-Fa-f]{6}$/', $folder->color ?? '') ? $folder->color : '#3B82F6' }}">
                </span>
                {{ Str::limit($folder->name, 18) }}
            </a>
        @empty
            <span class="folder-item" style="opacity:.5;font-size:12px;cursor:default">No folders yet</span>
        @endforelse
    </div>

    <div class="sidebar-divider"></div>
    <div class="sidebar-section">Search &amp; discovery</div>
    <a href="{{ route('search.basic') }}"
       class="sidebar-item {{ request()->routeIs('search.basic') ? 'active' : '' }}"
       data-label="Search">
        <i class="bi bi-search icon"></i><span>Search documents</span>
    </a>
    <a href="{{ route('search.advanced') }}"
       class="sidebar-item {{ request()->routeIs('search.advanced') ? 'active' : '' }}"
       data-label="Advanced Search">
        <i class="bi bi-filter-circle icon"></i><span>Advanced Search</span>
    </a>
    <a href="{{ route('search.saved') }}"
       class="sidebar-item {{ request()->routeIs('search.saved') ? 'active' : '' }}"
       data-label="Saved Searches">
        <i class="bi bi-bookmark-fill icon"></i><span>Saved Searches</span>
    </a>
    </div>
    {{-- UI-REDESIGN END --}}

    {{-- User info at bottom --}}
    <div class="sidebar-bottom">
        <div class="avatar">
            @if($user->photo_path)
                <img src="{{ asset('storage/'.$user->photo_path) }}"
                     alt="" style="width:100%;height:100%;object-fit:cover;border-radius:50%">
            @else
                {{ strtoupper(substr($user->name ?? 'U', 0, 2)) }}
            @endif
        </div>
        <div style="flex:1;min-width:0">
            <div class="avatar-name">{{ $user->name ?? 'Guest' }}</div>
            <div class="avatar-role">{{ $user->roles->first()->role_name ?? 'User' }}</div>
        </div>
        <a href="{{ route('profile.index') }}" class="sidebar-logout" title="Profile Settings">
            <i class="bi bi-person-circle"></i>
        </a>
        <a href="#" class="sidebar-logout" title="Sign Out"
           onclick="event.preventDefault(); showLogoutModal()">
            <i class="bi bi-box-arrow-right"></i>
        </a>
        <form id="logout-form" action="{{ route('auth.logout') }}" method="POST" style="display:none">
            @csrf
        </form>
    </div>
</aside>

{{-- ════════════════════════════════════════════════════════
     LOGOUT CONFIRMATION MODAL
════════════════════════════════════════════════════════ --}}
{{-- UI-REDESIGN START: accessible, theme-aware logout confirmation --}}
<div class="modal fade" id="logoutModal" tabindex="-1" aria-labelledby="logoutModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content">
            <div class="modal-body text-center p-4">
                <div class="logout-modal-icon" aria-hidden="true"><i class="bi bi-box-arrow-right"></i></div>
                <h2 class="logout-modal-title" id="logoutModalTitle">Sign out?</h2>
                <p class="logout-modal-copy">You’ll be logged out of your session. Any unsaved work may be lost.</p>
                <div class="d-flex gap-2 justify-content-center">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-danger" onclick="document.getElementById('logout-form').submit()">
                        <i class="bi bi-box-arrow-right"></i>Sign Out
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>
{{-- UI-REDESIGN END --}}

{{-- Mobile sidebar overlay --}}
<div class="sidebar-overlay d-lg-none" id="sidebarOverlay"></div>

{{-- ════════════════════════════════════════════════════════
     MAIN CONTENT
════════════════════════════════════════════════════════ --}}
<div class="main" id="main">
    <header class="topbar">
        <div class="topbar-left">
            <button class="topbar-icon-btn d-lg-none me-2" id="sidebarToggle" aria-label="Open navigation" aria-expanded="false">
                <i class="bi bi-list fs-4"></i>
            </button>
            <h1 class="topbar-title">@yield('page-title', 'Dashboard')</h1>
            @if(isset($breadcrumbs))
            <div class="breadcrumb ms-3 mb-0">
                <a href="{{ route('dashboard') }}">Home</a>
                @foreach($breadcrumbs as $crumb)
                    <span class="bc-sep">›</span>
                    @php
                        $label = is_array($crumb) ? ($crumb['label'] ?? $crumb['name'] ?? '') : $crumb;
                        $url   = is_array($crumb) ? ($crumb['url'] ?? (isset($crumb['id']) ? route('folder.show', $crumb['id']) : '#')) : '#';
                    @endphp
                    @if($loop->last)
                        <span>{{ $label }}</span>
                    @else
                        <a href="{{ $url }}">{{ $label }}</a>
                    @endif
                @endforeach
            </div>
            @endif
        </div>
        <div class="topbar-right">
            <form action="{{ route('search.basic') }}" method="GET"
                  class="topbar-search d-none d-md-flex">
                <i class="bi bi-search" style="color:#9ca3af;font-size:13px"></i>
                <input type="text" name="q" placeholder="Search documents…"
                       value="{{ request('q') }}" autocomplete="off">
            </form>
            {{-- UI-REDESIGN START: persistent theme switcher --}}
            {{-- UI-REDESIGN START: notification unread badge --}}
            <a href="{{ route('notifications.index') }}" class="topbar-icon-btn notification-topbar-link" aria-label="Open notifications">
                <i class="bi bi-bell"></i>
                <span class="notification-badge d-none" id="notification-badge">0</span>
            </a>
            {{-- UI-REDESIGN END --}}
            <button type="button" class="theme-toggle" data-theme-toggle aria-label="Toggle color theme" aria-pressed="false">
                <i class="bi bi-moon-stars"></i>
            </button>
            {{-- UI-REDESIGN END --}}
            @if($canFolders)
            <a href="{{ route('folder.create') }}" class="btn btn-outline btn-sm">
                <i class="bi bi-folder-plus"></i><span class="action-label">New Folder</span>
            </a>
            @endif
            @if($canUpload)
            <button class="btn btn-primary btn-sm" onclick="openUploadModal()">
                <i class="bi bi-cloud-upload-fill"></i><span class="action-label">Upload</span>
            </button>
            @endif
        </div>
    </header>

    @if(session('success'))
        <div class="flash flash-success" role="status" data-auto-dismiss>
            <i class="bi bi-check-circle-fill me-2"></i>{{ session('success') }}
        </div>
    @endif
    @if(session('error'))
        <div class="flash flash-error" role="alert">
            <i class="bi bi-exclamation-triangle-fill me-2"></i>{{ session('error') }}
        </div>
    @endif

    <main class="content">
        @yield('content')
    </main>
</div>

@include('upload.modal')
<div id="toast-container"></div>

<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
@stack('scripts')

{{-- UI-REDESIGN START: accessible shell interactions using existing contracts --}}
<script>
/* ── Mobile sidebar ── */
$('#sidebarToggle').on('click', function () {
    $('#sidebar').addClass('open');
    $('#sidebarOverlay').addClass('active');
    $(this).attr('aria-expanded', 'true');
});
$('#sidebarOverlay').on('click', function () {
    $('#sidebar').removeClass('open');
    $(this).removeClass('active');
    $('#sidebarToggle').attr('aria-expanded', 'false').trigger('focus');
});
$(document).on('keydown', function (event) {
    if (event.key === 'Escape' && $('#sidebar').hasClass('open')) $('#sidebarOverlay').trigger('click');
});

/* ── Desktop sidebar collapse/expand ── */
function toggleSidebar() {
    const collapsed = document.body.classList.toggle('sidebar-collapsed');
    localStorage.setItem('dms_sidebar_collapsed', collapsed ? '1' : '0');
    const icon = document.querySelector('#sidebarCollapseBtn i');
    if (icon) {
        icon.className = collapsed
            ? 'bi bi-layout-sidebar'
            : 'bi bi-layout-sidebar-reverse';
        icon.style.fontSize = '14px';
    }
}

/* Restore collapsed state from localStorage */
(function () {
    if (localStorage.getItem('dms_sidebar_collapsed') === '1') {
        document.body.classList.add('sidebar-collapsed');
        const icon = document.querySelector('#sidebarCollapseBtn i');
        if (icon) { icon.className = 'bi bi-layout-sidebar'; icon.style.fontSize = '14px'; }
    }
})();

/* ── Logout modal ── */
function showLogoutModal() {
    new bootstrap.Modal(document.getElementById('logoutModal')).show();
}

/* ── Admin pending badge — only fetched for admin users ── */
@if($isAdmin)
fetch('/admin/pending-count', {
    headers: {
        'Accept': 'application/json',
        'X-CSRF-TOKEN': '{{ csrf_token() }}',
        'Authorization': 'Bearer ' + (localStorage.getItem('dms_token') || '')
    }
}).then(r => r.json()).then(d => {
    if (d && d.count > 0) {
        $('#pending-badge').text(d.count).removeClass('d-none');
    }
}).catch(() => {});
@endif
</script>
{{-- UI-REDESIGN END --}}
</body>
</html>
