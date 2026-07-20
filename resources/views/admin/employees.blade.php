{{-- resources/views/admin/employees.blade.php --}}
@extends('layouts.app')

@section('title', 'Employee Management')
@section('page-title', 'Employee Management')

@push('styles')
<style>
.filter-row { display: flex; gap: 12px; flex-wrap: wrap; margin-bottom: 20px; align-items: flex-end; }
.filter-row input, .filter-row select { padding: 9px 12px; border: 1px solid #e5e7eb; border-radius: 8px; font-size: 13px; outline: none; font-family: inherit; min-width: 160px; }
.filter-row input:focus, .filter-row select:focus { border-color: #4f46e5; }
.table-wrap { background: #fff; border: 1px solid #e5e7eb; border-radius: 12px; overflow: hidden; }
table { width: 100%; border-collapse: collapse; }
th { background: #f9fafb; font-size: 11px; font-weight: 700; color: #6b7280; text-transform: uppercase; letter-spacing: .05em; padding: 12px 16px; text-align: left; border-bottom: 1px solid #e5e7eb; white-space: nowrap; }
td { padding: 12px 16px; border-bottom: 1px solid #f3f4f6; font-size: 13px; color: #374151; vertical-align: middle; }
tr:last-child td { border-bottom: none; }
tr:hover td { background: #f9fafb; }
.emp-avatar { width: 34px; height: 34px; border-radius: 50%; background: #4f46e5; color: #fff; font-size: 13px; font-weight: 600; display: flex; align-items: center; justify-content: center; flex-shrink: 0; overflow: hidden; }
.emp-avatar img { width: 100%; height: 100%; object-fit: cover; }
.emp-info { display: flex; align-items: center; gap: 10px; }
.emp-name { font-weight: 600; color: #111827; }
.emp-code { font-size: 11px; color: #9ca3af; font-family: monospace; }
.badge { display: inline-block; padding: 2px 8px; border-radius: 20px; font-size: 11px; font-weight: 600; }
.badge-active    { background: #dcfce7; color: #166534; }
.badge-inactive  { background: #fef3c7; color: #92400e; }
.badge-suspended { background: #fce7f3; color: #9d174d; }
.badge-role      { background: #dbeafe; color: #1d4ed8; margin: 1px; }
.actions-cell { display: flex; gap: 6px; }
.act-btn { padding: 5px 10px; border: 1px solid #e5e7eb; border-radius: 6px; font-size: 12px; cursor: pointer; background: #fff; font-family: inherit; transition: background .15s; text-decoration: none; color: #374151; display: inline-flex; align-items: center; gap: 4px; }
.act-btn:hover { background: #f3f4f6; }
.act-btn.danger { color: #dc2626; border-color: #fca5a5; }
.act-btn.danger:hover { background: #fef2f2; }
.act-btn.success { color: #16a34a; border-color: #86efac; }
.act-btn.success:hover { background: #f0fdf4; }
.pagination-row { padding: 14px 16px; display: flex; justify-content: space-between; align-items: center; font-size: 13px; color: #6b7280; border-top: 1px solid #e5e7eb; }
/* modal-overlay visibility is controlled by dms.css (.active class) — no override needed here */
.modal-box { background: #fff; border-radius: 16px; padding: 28px; width: 100%; max-width: 440px; box-shadow: 0 20px 60px rgba(0,0,0,.2); }
.modal-title { font-size: 17px; font-weight: 700; margin-bottom: 18px; color: #111827; }
.modal-close-btn { float: right; background: none; border: none; font-size: 18px; cursor: pointer; color: #9ca3af; margin-top: -2px; }
</style>
@endpush

@section('content')

{{-- UI-REDESIGN START: standardized employee management heading --}}
<x-ui.page-header title="Employees" kicker="Administration" description="Manage access, roles, status, and document permissions for your workforce." icon="bi-people" />
{{-- UI-REDESIGN END --}}

<div class="section-header" style="margin-bottom:16px;display:flex;justify-content:space-between;align-items:center">
    <div style="display:flex;gap:10px;flex-wrap:wrap">
        <a href="{{ route('admin.employees') }}" class="btn {{ !request()->routeIs('admin.pending') ? 'btn-primary' : 'btn-outline-secondary' }} btn-sm">
            <i class="bi bi-people-fill me-1"></i>All Employees
        </a>
        <a href="{{ route('admin.pending') }}" class="btn btn-outline-secondary btn-sm" style="position:relative">
            <i class="bi bi-hourglass-split me-1"></i>Pending Approval
            @if($pendingCount > 0)
                <span class="badge bg-danger ms-1" style="font-size:10px">{{ $pendingCount }}</span>
            @endif
        </a>
        <a href="{{ route('admin.activity') }}" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-activity me-1"></i>Activity Log
        </a>
        <a href="{{ route('admin.roles') }}" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-shield-fill-check me-1"></i>Roles
        </a>
    </div>
    <a href="{{ route('admin.employees.create') }}" class="btn btn-primary btn-sm">
        <i class="bi bi-person-plus-fill me-1"></i>Add Employee
    </a>
</div>

{{-- Filters --}}
<form method="GET" action="{{ route('admin.employees') }}">
    <div class="filter-row">
        <input type="text" name="search" placeholder="🔍 Search name, email, code…" value="{{ request('search') }}">
        <select name="status">
            <option value="">All Statuses</option>
            <option value="active"   {{ request('status') === 'active'   ? 'selected' : '' }}>Active</option>
            <option value="inactive" {{ request('status') === 'inactive' ? 'selected' : '' }}>Inactive</option>
        </select>
        <select name="role">
            <option value="">All Roles</option>
            @foreach($roles as $role)
                <option value="{{ $role->role_name }}" {{ request('role') === $role->role_name ? 'selected' : '' }}>
                    {{ $role->role_name }}
                </option>
            @endforeach
        </select>
        <button type="submit" class="btn btn-primary btn-sm">Apply Filter</button>
        <a href="{{ route('admin.employees') }}" class="btn btn-outline btn-sm">Clear</a>
    </div>
</form>

<div class="table-wrap">
    <table>
        <thead>
            <tr>
                <th>Employee</th>
                <th>Department</th>
                <th>Roles</th>
                <th>Status</th>
                <th>Last Login</th>
                <th>Actions</th>
            </tr>
        </thead>
        <tbody>
            @forelse($employees as $emp)
                <tr>
                    <td>
                        <div class="emp-info">
                            <div class="emp-avatar">
                                @if($emp->photo_path)
                                    <img src="{{ asset('storage/' . $emp->photo_path) }}" alt="">
                                @else
                                    {{ strtoupper(substr($emp->name, 0, 2)) }}
                                @endif
                            </div>
                            <div>
                                <div class="emp-name">{{ $emp->name }}</div>
                                <div class="emp-code">{{ $emp->employee_code }} · {{ $emp->email }}</div>
                            </div>
                        </div>
                    </td>
                    <td>
                        {{ $emp->subDepartment?->department?->name ?? '—' }}<br>
                        <span style="font-size:11px;color:#9ca3af">{{ $emp->subDepartment?->name ?? '' }}</span>
                    </td>
                    <td>
                        @forelse($emp->roles as $role)
                            <span class="badge badge-role">{{ $role->role_name }}</span>
                        @empty
                            <span style="color:#9ca3af">None</span>
                        @endforelse
                    </td>
                    <td>
                        @if($emp->is_active)
                            <span class="badge badge-active">Active</span>
                        @else
                            <span class="badge badge-inactive">Inactive</span>
                        @endif
                    </td>
                    <td style="font-size:12px;color:#6b7280">
                        {{ $emp->last_login_at?->format('d M Y, H:i') ?? 'Never' }}
                    </td>
                    <td>
                        <div class="actions-cell">
                            @php
                                $isSelf       = $emp->id === auth()->id();
                                $isTargetAdmin = $emp->roles->contains('role_name', 'Admin');
                            @endphp

                            @if(!$isSelf && !$isTargetAdmin)
                            <button class="act-btn" onclick="openRolesModal({{ $emp->id }}, '{{ addslashes($emp->name) }}', [{{ $emp->roles->pluck('id')->join(',') }}])">
                                🔑 Roles
                            </button>
                            @else
                            <span class="act-btn" style="opacity:.4;cursor:default" title="{{ $isSelf ? 'Cannot edit own roles' : 'Cannot edit Admin roles' }}">
                                🔑 Roles
                            </span>
                            @endif

                            <a href="{{ route('admin.employees.permissions', $emp->id) }}" class="act-btn" title="Manage Permissions">
                                🛡 Perms
                            </a>
                            <button class="act-btn" onclick="openResetModal({{ $emp->id }}, '{{ addslashes($emp->name) }}')">
                                🔒 Reset PW
                            </button>
                            @if($emp->is_active)
                                <form action="{{ route('admin.employees.deactivate', $emp->id) }}" method="POST" style="display:inline" onsubmit="return confirm('Deactivate {{ addslashes($emp->name) }}?')">
                                    @csrf @method('PATCH')
                                    <button type="submit" class="act-btn danger">🚫 Deactivate</button>
                                </form>
                            @else
                                <form action="{{ route('admin.employees.approve', $emp->id) }}" method="POST" style="display:inline">
                                    @csrf @method('PATCH')
                                    <button type="submit" class="act-btn success">✓ Activate</button>
                                </form>
                            @endif
                        </div>
                    </td>
                </tr>
            @empty
                <tr><td colspan="6" style="text-align:center;padding:40px;color:#9ca3af">No employees found.</td></tr>
            @endforelse
        </tbody>
    </table>
    <div class="pagination-row">
        <span>Showing {{ $employees->firstItem() }}–{{ $employees->lastItem() }} of {{ $employees->total() }} employees</span>
        {{ $employees->links() }}
    </div>
</div>

{{-- Roles Modal --}}
<div class="modal-overlay" id="roles-modal">
    <div class="dms-modal" style="max-width:460px">
        <div class="dms-modal-header">
            <span class="dms-modal-title">🔑 Manage Roles — <span id="roles-emp-name"></span></span>
            <button class="dms-modal-close" onclick="document.getElementById('roles-modal').classList.remove('active')">✕</button>
        </div>
        <div class="dms-modal-body">
        <form id="roles-form" method="POST">
            @csrf @method('POST')
            <div id="roles-checkboxes" style="display:flex;flex-direction:column;gap:10px;margin-bottom:20px">
                @foreach($roles as $role)
                    <label style="display:flex;align-items:center;gap:10px;font-size:14px;cursor:pointer;padding:10px 12px;border:1px solid #e5e7eb;border-radius:8px;transition:background .15s" onmouseover="this.style.background='#f9fafb'" onmouseout="this.style.background=''">
                        <input type="checkbox" name="role_ids[]" value="{{ $role->id }}" class="role-cb" style="width:16px;height:16px;accent-color:#4f46e5">
                        <span>
                            <strong>{{ $role->role_name }}</strong>
                            @if($role->description)
                                <span style="font-size:12px;color:#6b7280;display:block">{{ $role->description }}</span>
                            @endif
                        </span>
                    </label>
                @endforeach
            </div>
            <button type="submit" class="btn btn-primary" style="width:100%">💾 Save Roles</button>
        </form>
        </div>
    </div>
</div>

{{-- Password Reset Modal --}}
<div class="modal-overlay" id="reset-modal">
    <div class="dms-modal" style="max-width:440px">
        <div class="dms-modal-header">
            <span class="dms-modal-title">🔒 Reset Password — <span id="reset-emp-name"></span></span>
            <button class="dms-modal-close" onclick="document.getElementById('reset-modal').classList.remove('active')">✕</button>
        </div>
        <div class="dms-modal-body">
        <form id="reset-form" method="POST">
            @csrf
            <div class="form-group" style="margin-bottom:14px">
                <label class="form-label" style="font-size:12px;font-weight:600;color:#374151;display:block;margin-bottom:5px">New Password <span class="req">*</span></label>
                <input class="form-control" type="password" name="password" placeholder="Min 8 characters" required style="border-radius:8px;font-size:13px">
            </div>
            <div class="form-group" style="margin-bottom:18px">
                <label class="form-label" style="font-size:12px;font-weight:600;color:#374151;display:block;margin-bottom:5px">Confirm Password <span class="req">*</span></label>
                <input class="form-control" type="password" name="password_confirmation" placeholder="Repeat password" required style="border-radius:8px;font-size:13px">
            </div>
            <button type="submit" class="btn btn-primary" style="width:100%">🔒 Reset Password</button>
        </form>
        </div>
    </div>
</div>

@push('scripts')
<script>
function openRolesModal(empId, empName, currentRoles) {
    document.getElementById('roles-emp-name').textContent = empName;
    document.getElementById('roles-form').action = '/admin/employees/' + empId + '/roles';
    document.querySelectorAll('.role-cb').forEach(cb => {
        cb.checked = currentRoles.includes(parseInt(cb.value));
    });
    document.getElementById('roles-modal').classList.add('active');
}

function openResetModal(empId, empName) {
    document.getElementById('reset-emp-name').textContent = empName;
    document.getElementById('reset-form').action = '/admin/employees/' + empId + '/reset-password';
    // Clear previous values
    document.getElementById('reset-form').reset();
    document.getElementById('reset-modal').classList.add('active');
}

function closeModal(id) {
    document.getElementById(id).classList.remove('active');
}

// Close on overlay click
['roles-modal','reset-modal'].forEach(id => {
    document.getElementById(id).addEventListener('click', function(e) {
        if (e.target === this) this.classList.remove('active');
    });
});

// Close on ESC key
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        ['roles-modal','reset-modal'].forEach(id => {
            document.getElementById(id).classList.remove('active');
        });
    }
});
</script>
@endpush

@endsection
