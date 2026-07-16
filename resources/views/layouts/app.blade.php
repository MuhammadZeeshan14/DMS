<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    {{-- Expose user permissions to JS for role-based UI --}}
    <meta name="user-permissions" content="{{ json_encode(auth()->user()->permissions->pluck('permission_name') ?? []) }}">
    <meta name="user-roles"       content="{{ json_encode(auth()->user()->roles->pluck('role_name') ?? []) }}">
    <meta name="user-data-scope"  content="{{ auth()->user()->getBroadestDataScope() }}">
    <title>DMS Pro — @yield('title', 'Dashboard')</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/dms.css') }}">
    @stack('styles')
</head>
<body>

@php
    $user       = auth()->user();
    $canUpload  = $user->hasPermission('upload_files');
    $canFolders = $user->hasPermission('manage_folders');
    $isAdmin    = $user->isAdmin();
    $isDeptManager = !$isAdmin && $user->isDeptAdmin() && $user->hasPermission('manage_employees');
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
    <div class="sidebar-section">Main</div>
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
    <a href="{{ route('search.basic') }}"
       class="sidebar-item {{ request()->routeIs('search.basic') ? 'active' : '' }}"
       data-label="Search">
        <i class="bi bi-search icon"></i><span>Search</span>
    </a>
    <a href="{{ route('search.ocr') }}"
       class="sidebar-item {{ request()->routeIs('search.ocr') ? 'active' : '' }}"
       data-label="OCR Search">
        <i class="bi bi-eyeglasses icon"></i><span>OCR Search</span>
    </a>
    <a href="{{ route('reports.index') }}"
       class="sidebar-item {{ request()->routeIs('reports.*') ? 'active' : '' }}"
       data-label="Reports">
        <i class="bi bi-bar-chart-fill icon"></i><span>Reports</span>
    </a>
    <a href="{{ route('activity.index') }}"
       class="sidebar-item {{ request()->routeIs('activity.index') ? 'active' : '' }}"
       data-label="My Activity">
        <i class="bi bi-clock-history icon"></i><span>My Activity</span>
    </a>
    <a href="{{ route('approvals.index') }}"
       class="sidebar-item {{ request()->routeIs('approvals.*') ? 'active' : '' }}"
       data-label="Document Approvals">
        <i class="bi bi-check2-square icon"></i><span>Approvals</span>
    </a>

    {{-- Upload — only for users with upload_files permission --}}
    @if($canUpload)
    <div class="sidebar-divider"></div>
    <div class="sidebar-section">Actions</div>
    <a href="#" class="sidebar-item" onclick="openUploadModal(); return false;" data-label="Upload File">
        <i class="bi bi-cloud-upload-fill icon"></i><span>Upload File</span>
    </a>
    @endif

    {{-- Department manager: team in their department only --}}
    @if($isDeptManager)
    <div class="sidebar-divider"></div>
    <div class="sidebar-section">Department</div>
    <a href="{{ route('department.employees') }}"
       class="sidebar-item {{ request()->routeIs('department.*') ? 'active' : '' }}"
       data-label="Team Members">
        <i class="bi bi-people icon"></i><span>Team Members</span>
    </a>
    @endif

    {{-- ── Admin section — system administrators only ── --}}
    @if($isAdmin)
    <div class="sidebar-divider"></div>
    <div class="sidebar-section">Admin</div>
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
    <a href="{{ route('admin.ocr') }}"
       class="sidebar-item {{ request()->routeIs('admin.ocr') ? 'active' : '' }}"
       data-label="OCR Engine">
        <i class="bi bi-eyeglasses icon"></i><span>OCR Engine</span>
    </a>
    <a href="{{ route('admin.custom-fields') }}"
       class="sidebar-item {{ request()->routeIs('admin.custom-fields*') ? 'active' : '' }}"
       data-label="Custom Fields">
        <i class="bi bi-ui-checks icon"></i><span>Custom Fields</span>
    </a>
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
    <div class="sidebar-section">Search</div>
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
<div class="modal fade" id="logoutModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" style="max-width:380px">
        <div class="modal-content border-0" style="border-radius:14px;box-shadow:0 20px 60px rgba(0,0,0,.18)">
            <div class="modal-body text-center" style="padding:36px 28px 28px">
                <div style="width:58px;height:58px;background:#fef3c7;border-radius:50%;display:flex;align-items:center;justify-content:center;margin:0 auto 16px">
                    <i class="bi bi-box-arrow-right" style="font-size:24px;color:#d97706"></i>
                </div>
                <h5 style="font-weight:700;color:#111827;margin-bottom:8px;font-size:17px">Sign Out?</h5>
                <p style="font-size:13px;color:#6b7280;margin-bottom:24px;line-height:1.5">
                    You'll be logged out of your session.<br>Any unsaved work may be lost.
                </p>
                <div style="display:flex;gap:10px;justify-content:center">
                    <button type="button" class="btn btn-outline-secondary"
                            style="border-radius:8px;font-size:13px;font-weight:600;padding:8px 24px"
                            data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn"
                            style="background:#ef4444;color:#fff;border-radius:8px;font-size:13px;font-weight:700;border:none;padding:8px 24px"
                            onclick="document.getElementById('logout-form').submit()">
                        <i class="bi bi-box-arrow-right me-1"></i>Sign Out
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

{{-- Mobile sidebar overlay --}}
<div class="sidebar-overlay d-lg-none" id="sidebarOverlay"></div>

{{-- ════════════════════════════════════════════════════════
     MAIN CONTENT
════════════════════════════════════════════════════════ --}}
<div class="main" id="main">
    <header class="topbar">
        <div class="topbar-left">
            <button class="btn btn-link d-lg-none p-0 me-2 text-dark" id="sidebarToggle">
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
                <input type="text" name="q" placeholder="Quick search files…"
                       value="{{ request('q') }}" autocomplete="off">
            </form>
            @if($canFolders)
            <a href="{{ route('folder.create') }}" class="btn btn-outline btn-sm">
                <i class="bi bi-folder-plus me-1"></i>New Folder
            </a>
            @endif
            @if($canUpload)
            <button class="btn btn-primary btn-sm" onclick="openUploadModal()">
                <i class="bi bi-cloud-upload-fill me-1"></i>Upload
            </button>
            @endif
        </div>
    </header>

    @if(session('success'))
        <div class="flash flash-success">
            <i class="bi bi-check-circle-fill me-2"></i>{{ session('success') }}
        </div>
    @endif
    @if(session('error'))
        <div class="flash flash-error">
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
<script src="{{ asset('js/dms.js') }}"></script>
@stack('scripts')

<script>
/* ── Mobile sidebar ── */
$('#sidebarToggle').on('click', function () {
    $('#sidebar').addClass('open');
    $('#sidebarOverlay').addClass('active');
});
$('#sidebarOverlay').on('click', function () {
    $('#sidebar').removeClass('open');
    $(this).removeClass('active');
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
    credentials: 'same-origin',
    headers: {
        'Accept': 'application/json',
        'X-CSRF-TOKEN': '{{ csrf_token() }}',
    }
}).then(r => r.json()).then(d => {
    if (d && d.count > 0) {
        $('#pending-badge').text(d.count).removeClass('d-none');
    }
}).catch(() => {});
@endif
</script>
</body>
</html>
