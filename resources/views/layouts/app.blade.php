<!DOCTYPE html>
{{-- UI-REDESIGN START: requested DMS hierarchy application shell --}}
<html lang="en" data-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="user-permissions" content="{{ json_encode(auth()->user()->permissions->pluck('permission_name') ?? []) }}">
    <meta name="user-roles" content="{{ json_encode(auth()->user()->roles->pluck('role_name') ?? []) }}">
    <meta name="user-data-scope" content="{{ auth()->user()->getBroadestDataScope() }}">
    <title>DMS Pro — @yield('title', 'Dashboard')</title>
    <script>
        document.documentElement.dataset.theme = localStorage.getItem('dms_theme') === 'dark' ? 'dark' : 'light';
    </script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    @stack('styles')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="app-shell">
@php
    $user = auth()->user();
    $canUpload = $user->hasPermission('upload_files');
    $isEmployeeRole = $user->roles->contains('role_name', 'Employee');
    $canFolders = $user->hasPermission('manage_folders') && ! $isEmployeeRole;
    $isAdmin = $user->isAdmin();
@endphp

<aside class="sidebar" id="sidebar">
    <div class="sidebar-brand">
        <div class="brand-icon">D</div>
        <div style="flex:1;min-width:0">
            <div class="brand-name">DMS Pro</div>
            <div class="brand-sub">Document Control</div>
        </div>
        <button class="sidebar-toggle-btn d-none d-lg-flex" id="sidebarCollapseBtn" title="Collapse sidebar" onclick="toggleSidebar()">
            <i class="bi bi-layout-sidebar-reverse" style="font-size:14px"></i>
        </button>
    </div>

    <div class="sidebar-scroll">
        <a href="{{ route('dashboard') }}" class="sidebar-item {{ request()->routeIs('dashboard') ? 'active' : '' }}" data-label="Dashboard">
            <i class="bi bi-grid-1x2-fill icon"></i><span>Dashboard</span>
        </a>
        <a href="{{ route('notifications.index') }}" class="sidebar-item {{ request()->routeIs('notifications.*') ? 'active' : '' }}" data-label="Notifications">
            <i class="bi bi-bell-fill icon"></i><span>Notifications</span>
            <span class="sidebar-badge d-none" id="notification-sidebar-badge">0</span>
        </a>
        <a href="{{ route('documents.index') }}" class="sidebar-item {{ request()->routeIs('documents.*') ? 'active' : '' }}" data-label="My Documents">
            <i class="bi bi-folder2-open icon"></i><span>My Documents</span>
        </a>
        <a href="{{ route('files.recent') }}" class="sidebar-item {{ request()->routeIs('files.recent') ? 'active' : '' }}" data-label="Recent Files">
            <i class="bi bi-clock-history icon"></i><span>Recent Files</span>
        </a>
        <a href="{{ route('activity.index') }}" class="sidebar-item {{ request()->routeIs('activity.index') ? 'active' : '' }}" data-label="My Activity">
            <i class="bi bi-activity icon"></i><span>My Activity</span>
        </a>
        @if($user->hasPermission('view_files'))
            <a href="{{ route('reports.index') }}" class="sidebar-item {{ request()->routeIs('reports.*') ? 'active' : '' }}" data-label="Reports">
                <i class="bi bi-bar-chart-fill icon"></i><span>Reports</span>
            </a>
            <a href="{{ route('archive.index') }}" class="sidebar-item {{ request()->routeIs('archive.*') ? 'active' : '' }}" data-label="Archieve">
                <i class="bi bi-archive-fill icon"></i><span>Archieve</span>
            </a>
        @endif

        @if($isAdmin)
            <div class="sidebar-divider"></div>
            <div class="sidebar-section">Administration</div>
            <a href="{{ route('admin.employees') }}" class="sidebar-item {{ request()->routeIs('admin.employees*') ? 'active' : '' }}" data-label="Employees">
                <i class="bi bi-people-fill icon"></i><span>Employees</span>
            </a>
            <a href="{{ route('admin.organizations') }}" class="sidebar-item {{ request()->routeIs('admin.organizations*') ? 'active' : '' }}" data-label="Organizations">
                <i class="bi bi-building icon"></i><span>Organizations</span>
            </a>
            <a href="{{ route('admin.roles') }}" class="sidebar-item {{ request()->routeIs('admin.roles*') ? 'active' : '' }}" data-label="Roles">
                <i class="bi bi-shield-fill-check icon"></i><span>Roles</span>
            </a>
        @endif
    </div>

    <form id="logout-form" action="{{ route('auth.logout') }}" method="POST" style="display:none">@csrf</form>
</aside>
{{-- UI-REDESIGN END --}}

{{-- UI-REDESIGN START: accessible logout confirmation --}}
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

<div class="sidebar-overlay d-lg-none" id="sidebarOverlay"></div>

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
                        $url = is_array($crumb) ? ($crumb['url'] ?? (isset($crumb['id']) ? route('folder.show', $crumb['id']) : '#')) : '#';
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

        {{-- UI-REDESIGN START: account controls moved to topbar --}}
        <div class="topbar-right">
            <a href="{{ route('notifications.index') }}" class="topbar-icon-btn notification-topbar-link" aria-label="Open notifications">
                <i class="bi bi-bell"></i>
                <span class="notification-badge d-none" id="notification-badge">0</span>
            </a>
            <button type="button" class="theme-toggle" data-theme-toggle aria-label="Toggle color theme" aria-pressed="false">
                <i class="bi bi-moon-stars"></i>
            </button>
            <a href="{{ route('profile.index') }}" class="btn btn-outline btn-sm">
                <span class="avatar" style="width:28px;height:28px;font-size:11px">
                    @if($user->photo_path)
                        <img src="{{ asset('storage/'.$user->photo_path) }}" alt="" style="width:100%;height:100%;object-fit:cover;border-radius:50%">
                    @else
                        {{ strtoupper(substr($user->name ?? 'U', 0, 2)) }}
                    @endif
                </span>
                <span class="d-none d-md-inline">{{ $user->name ?? 'Account' }}</span>
            </a>
            <button type="button" class="btn btn-outline btn-sm" onclick="showLogoutModal()">
                <i class="bi bi-box-arrow-right"></i><span class="d-none d-md-inline">Sign Out</span>
            </button>
        </div>
        {{-- UI-REDESIGN END --}}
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
function toggleSidebar() {
    const collapsed = document.body.classList.toggle('sidebar-collapsed');
    localStorage.setItem('dms_sidebar_collapsed', collapsed ? '1' : '0');
    const icon = document.querySelector('#sidebarCollapseBtn i');
    if (icon) {
        icon.className = collapsed ? 'bi bi-layout-sidebar' : 'bi bi-layout-sidebar-reverse';
        icon.style.fontSize = '14px';
    }
}
(function () {
    if (localStorage.getItem('dms_sidebar_collapsed') === '1') {
        document.body.classList.add('sidebar-collapsed');
        const icon = document.querySelector('#sidebarCollapseBtn i');
        if (icon) { icon.className = 'bi bi-layout-sidebar'; icon.style.fontSize = '14px'; }
    }
})();
function showLogoutModal() {
    new bootstrap.Modal(document.getElementById('logoutModal')).show();
}
</script>
{{-- UI-REDESIGN END --}}
</body>
</html>
