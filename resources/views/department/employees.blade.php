@extends('layouts.app')

@section('title', 'Department Team')
@section('page-title', $department->name . ' — Team')

@push('styles')
@include('department._employee-styles')
@endpush

@section('content')

<div class="section-header" style="margin-bottom:16px;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px">
    <div>
        <p class="text-muted small mb-0">Manage employees in <strong>{{ $department->name }}</strong> department (all sub-departments).</p>
        @if($pendingInDept > 0)
            <span class="badge bg-warning text-dark mt-1">{{ $pendingInDept }} pending registration(s) in your department</span>
        @endif
    </div>
    <a href="{{ route('department.employees.create') }}" class="btn btn-primary btn-sm">
        <i class="bi bi-person-plus-fill me-1"></i>Add Team Member
    </a>
</div>

@if(session('success'))
<div class="alert alert-success">{{ session('success') }}</div>
@endif
@if(session('error'))
<div class="alert alert-danger">{{ session('error') }}</div>
@endif

<form method="GET" action="{{ route('department.employees') }}">
    <div class="filter-row">
        <input type="text" name="search" placeholder="Search name, email, code…" value="{{ request('search') }}">
        <select name="status">
            <option value="">All statuses</option>
            <option value="active" {{ request('status') === 'active' ? 'selected' : '' }}>Active</option>
            <option value="inactive" {{ request('status') === 'inactive' ? 'selected' : '' }}>Inactive / Pending</option>
        </select>
        <button type="submit" class="btn btn-primary btn-sm">Filter</button>
    </div>
</form>

<div class="table-wrap">
    <table>
        <thead>
            <tr>
                <th>Employee</th>
                <th>Sub-department</th>
                <th>Roles</th>
                <th>Status</th>
                <th>Actions</th>
            </tr>
        </thead>
        <tbody>
        @forelse($employees as $emp)
            <tr>
                <td>
                    <div class="emp-info">
                        <div class="emp-avatar">{{ strtoupper(substr($emp->name, 0, 1)) }}</div>
                        <div>
                            <div class="emp-name">{{ $emp->name }}</div>
                            <div class="emp-code">{{ $emp->email }}</div>
                        </div>
                    </div>
                </td>
                <td>{{ $emp->subDepartment?->name ?? '—' }}</td>
                <td>
                    @foreach($emp->roles as $role)
                        <span class="badge badge-role">{{ $role->role_name }}</span>
                    @endforeach
                </td>
                <td>
                    @if($emp->is_active)
                        <span class="badge badge-active">Active</span>
                    @elseif(($emp->employment_status ?? 'active') === 'suspended')
                        <span class="badge badge-inactive">Deactivated</span>
                    @else
                        <span class="badge badge-inactive">Pending</span>
                    @endif
                </td>
                <td>
                    <div class="actions-cell">
                        @if(!$emp->is_active)
                            @if(($emp->employment_status ?? 'active') === 'suspended')
                                <span class="badge badge-inactive me-1">Deactivated</span>
                                <form action="{{ route('department.employees.approve', $emp) }}" method="POST" style="display:inline">@csrf @method('PATCH')
                                    <button type="submit" class="act-btn success">Reactivate</button>
                                </form>
                            @else
                                <form action="{{ route('department.employees.approve', $emp) }}" method="POST" style="display:inline">@csrf @method('PATCH')
                                    <button type="submit" class="act-btn success">Approve</button>
                                </form>
                            @endif
                        @else
                        <button type="button" class="act-btn js-open-roles"
                                data-emp-id="{{ $emp->id }}"
                                data-emp-name="{{ $emp->name }}"
                                data-role-ids="{{ $emp->roles->pluck('id')->implode(',') }}">Roles</button>
                        <button type="button" class="act-btn js-open-reset"
                                data-emp-id="{{ $emp->id }}"
                                data-emp-name="{{ $emp->name }}">Reset pwd</button>
                        <form action="{{ route('department.employees.deactivate', $emp) }}" method="POST" style="display:inline" onsubmit="return confirm('Deactivate this employee?')">@csrf @method('PATCH')
                            <button type="submit" class="act-btn danger">Deactivate</button>
                        </form>
                        @endif
                    </div>
                </td>
            </tr>
        @empty
            <tr><td colspan="5" style="text-align:center;padding:32px;color:#9ca3af">No employees in your department yet.</td></tr>
        @endforelse
        </tbody>
    </table>
    @if($employees->hasPages())
    <div class="pagination-row">{{ $employees->links() }}</div>
    @endif
</div>

{{-- Roles modal --}}
<div class="modal-overlay" id="roles-modal" onclick="closeOnOverlay(event,'roles-modal')">
    <div class="dms-modal" style="max-width:440px" onclick="event.stopPropagation()">
        <form id="roles-form" method="POST">
            @csrf
            <div class="dms-modal-header">
                <span class="dms-modal-title">Roles — <span id="roles-emp-name"></span></span>
                <button type="button" class="dms-modal-close" onclick="closeModal('roles-modal')">✕</button>
            </div>
            <div class="dms-modal-body">
                @foreach($roles as $role)
                <label style="display:block;margin-bottom:8px;font-size:14px">
                    <input type="checkbox" name="role_ids[]" value="{{ $role->id }}" class="role-cb"> {{ $role->role_name }}
                </label>
                @endforeach
            </div>
            <div class="dms-modal-footer">
                <button type="button" class="btn btn-outline" onclick="closeModal('roles-modal')">Cancel</button>
                <button type="submit" class="btn btn-primary">Save</button>
            </div>
        </form>
    </div>
</div>

{{-- Reset password modal --}}
<div class="modal-overlay" id="reset-modal" onclick="closeOnOverlay(event,'reset-modal')">
    <div class="dms-modal" style="max-width:440px" onclick="event.stopPropagation()">
        <form id="reset-form" method="POST">
            @csrf
            <div class="dms-modal-header">
                <span class="dms-modal-title">Reset password — <span id="reset-emp-name"></span></span>
                <button type="button" class="dms-modal-close" onclick="closeModal('reset-modal')">✕</button>
            </div>
            <div class="dms-modal-body">
                <input type="password" name="password" class="form-control mb-2" placeholder="New password" required minlength="8">
                <input type="password" name="password_confirmation" class="form-control" placeholder="Confirm password" required>
            </div>
            <div class="dms-modal-footer">
                <button type="button" class="btn btn-outline" onclick="closeModal('reset-modal')">Cancel</button>
                <button type="submit" class="btn btn-danger">Reset</button>
            </div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script>
function openRolesModal(id, name, roleIds) {
    const form = document.getElementById('roles-form');
    if (!form) return;
    form.action = '{{ url('/department/employees') }}/' + id + '/roles';
    document.getElementById('roles-emp-name').textContent = name;
    const ids = Array.isArray(roleIds) ? roleIds.map(Number) : String(roleIds || '').split(',').filter(Boolean).map(Number);
    document.querySelectorAll('.role-cb').forEach(cb => {
        cb.checked = ids.includes(parseInt(cb.value, 10));
    });
    if (typeof openModal === 'function') openModal('roles-modal');
    else document.getElementById('roles-modal')?.classList.add('active');
}
function openResetModal(id, name) {
    const form = document.getElementById('reset-form');
    if (!form) return;
    form.action = '{{ url('/department/employees') }}/' + id + '/reset-password';
    document.getElementById('reset-emp-name').textContent = name;
    form.querySelector('[name="password"]')?.setAttribute('value', '');
    form.reset();
    if (typeof openModal === 'function') openModal('reset-modal');
    else document.getElementById('reset-modal')?.classList.add('active');
}

document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('.js-open-roles').forEach(btn => {
        btn.addEventListener('click', function () {
            openRolesModal(this.dataset.empId, this.dataset.empName || '', this.dataset.roleIds || '');
        });
    });
    document.querySelectorAll('.js-open-reset').forEach(btn => {
        btn.addEventListener('click', function () {
            openResetModal(this.dataset.empId, this.dataset.empName || '');
        });
    });
});
</script>
@endpush
