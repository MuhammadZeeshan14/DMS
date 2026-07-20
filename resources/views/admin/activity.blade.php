{{-- resources/views/admin/activity.blade.php --}}
@extends('layouts.app')

@section('title', 'Activity Log')
@section('page-title', 'Activity Log')

@push('styles')
<style>
.filter-bar {
    background: #fff;
    border: 1px solid #e5e7eb;
    border-radius: 12px;
    padding: 16px 20px;
    margin-bottom: 20px;
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
    align-items: flex-end;
}
.filter-bar select,
.filter-bar input[type=text],
.filter-bar input[type=date] {
    padding: 8px 12px;
    border: 1px solid #e5e7eb;
    border-radius: 8px;
    font-size: 13px;
    outline: none;
    font-family: inherit;
    min-width: 150px;
    color: #374151;
    background: #fff;
    transition: border-color .15s;
}
.filter-bar select:focus,
.filter-bar input:focus { border-color: #4f46e5; box-shadow: 0 0 0 3px rgba(79,70,229,.08); }
.filter-bar label { font-size: 11px; font-weight: 600; color: #6b7280; display: block; margin-bottom: 3px; text-transform: uppercase; letter-spacing: .04em; }
.filter-field { display: flex; flex-direction: column; }
.log-table-wrap { background: #fff; border: 1px solid #e5e7eb; border-radius: 12px; overflow: hidden; }
table { width: 100%; border-collapse: collapse; }
th { background: #f9fafb; font-size: 11px; font-weight: 700; color: #6b7280; text-transform: uppercase; letter-spacing: .05em; padding: 12px 16px; text-align: left; border-bottom: 1px solid #e5e7eb; white-space: nowrap; }
td { padding: 11px 16px; border-bottom: 1px solid #f3f4f6; font-size: 12px; color: #374151; vertical-align: middle; }
tr:last-child td { border-bottom: none; }
tr:hover td { background: #fafafa; }
.action-badge { display: inline-block; padding: 2px 8px; border-radius: 20px; font-size: 11px; font-weight: 600; font-family: monospace; background: #f3f4f6; color: #374151; }
.action-badge.upload   { background: #dbeafe; color: #1d4ed8; }
.action-badge.delete   { background: #fee2e2; color: #dc2626; }
.action-badge.download { background: #d1fae5; color: #065f46; }
.action-badge.login    { background: #fef3c7; color: #92400e; }
.action-badge.edit     { background: #f3e8ff; color: #6d28d9; }
.action-badge.admin    { background: #fce7f3; color: #be185d; }
.pagination-row { padding: 14px 16px; display: flex; justify-content: space-between; align-items: center; font-size: 13px; color: #6b7280; border-top: 1px solid #e5e7eb; flex-wrap: wrap; gap: 8px; }
.summary-bar {
    display: flex; gap: 16px; flex-wrap: wrap;
    margin-bottom: 16px;
}
.summary-pill {
    display: inline-flex; align-items: center; gap: 6px;
    background: #fff; border: 1px solid #e5e7eb; border-radius: 8px;
    padding: 7px 14px; font-size: 12px; font-weight: 600; color: #374151;
}
</style>
@endpush

@section('content')

{{-- UI-REDESIGN START: standardized admin audit heading --}}
<x-ui.page-header title="System activity" kicker="Administration" description="Monitor account, document, and governance events across the organization." icon="bi-activity" />
{{-- UI-REDESIGN END --}}

<div style="margin-bottom:16px;display:flex;gap:12px;flex-wrap:wrap;align-items:center;justify-content:space-between">
    <div style="display:flex;gap:10px;flex-wrap:wrap">
        <a href="{{ route('admin.employees') }}" class="btn btn-outline btn-sm">
            <i class="bi bi-arrow-left me-1"></i>Employees
        </a>
        <a href="{{ route('admin.pending') }}" class="btn btn-outline btn-sm">
            <i class="bi bi-hourglass-split me-1"></i>Pending Approvals
        </a>
    </div>
    <span style="font-size:12px;color:#9ca3af">{{ $logs->total() }} total records</span>
</div>

{{-- Summary pills --}}
<div class="summary-bar">
    <div class="summary-pill"><i class="bi bi-calendar3 text-primary"></i>Showing last 30 days by default</div>
    <div class="summary-pill"><i class="bi bi-person-fill" style="color:#f59e0b"></i>{{ $employees->count() }} active employees</div>
</div>

{{-- Filters --}}
<form method="GET" action="{{ route('admin.activity') }}">
    <div class="filter-bar">
        <div class="filter-field">
            <label>Employee</label>
            <select name="user_id">
                <option value="">All Users</option>
                @foreach($employees as $emp)
                    <option value="{{ $emp->id }}" {{ request('user_id') == $emp->id ? 'selected' : '' }}>
                        {{ $emp->name }}
                    </option>
                @endforeach
            </select>
        </div>
        <div class="filter-field">
            <label>Action Type</label>
            <select name="action">
                <option value="">All Actions</option>
                @foreach([
                    'upload'           => '⬆ Upload',
                    'download'         => '⬇ Download',
                    'delete'           => '🗑 Delete',
                    'login'            => '🔑 Login',
                    'password_change'  => '🔒 Password Change',
                    'profile_update'   => '👤 Profile Update',
                    'employee_approved'=> '✅ Employee Approved',
                    'roles_updated'    => '🔰 Roles Updated',
                ] as $act => $label)
                    <option value="{{ $act }}" {{ request('action') === $act ? 'selected' : '' }}>
                        {{ $label }}
                    </option>
                @endforeach
            </select>
        </div>
        <div class="filter-field">
            <label>From Date</label>
            <input type="date" name="date_from" value="{{ request('date_from') }}">
        </div>
        <div class="filter-field">
            <label>To Date</label>
            <input type="date" name="date_to" value="{{ request('date_to') }}">
        </div>
        <div style="display:flex;gap:8px;align-items:flex-end">
            <button type="submit" class="btn btn-primary btn-sm">
                <i class="bi bi-funnel-fill me-1"></i>Filter
            </button>
            <a href="{{ route('admin.activity') }}" class="btn btn-outline btn-sm">Clear</a>
        </div>
    </div>
</form>

<div class="log-table-wrap">
    <table>
        <thead>
            <tr>
                <th>Time</th>
                <th>Employee</th>
                <th>Action</th>
                <th>Resource</th>
                <th>IP Address</th>
            </tr>
        </thead>
        <tbody>
            @forelse($logs as $log)
                <tr>
                    <td style="white-space:nowrap;color:#9ca3af">
                        <div style="font-weight:500;color:#374151">{{ $log->created_at->format('d M Y') }}</div>
                        <div style="font-size:11px">{{ $log->created_at->format('H:i:s') }}</div>
                    </td>
                    <td>
                        @if($log->employee)
                        <div style="font-weight:600;color:#111827">{{ $log->employee->name }}</div>
                        <div style="font-size:11px;color:#9ca3af;font-family:monospace">{{ $log->employee->employee_code }}</div>
                        @else
                        <span style="color:#9ca3af">System</span>
                        @endif
                    </td>
                    <td>
                        @php
                            $actClass = match(true) {
                                str_contains($log->action, 'upload')   => 'upload',
                                str_contains($log->action, 'delete')   => 'delete',
                                str_contains($log->action, 'download') => 'download',
                                str_contains($log->action, 'login')    => 'login',
                                str_contains($log->action, 'edit') || str_contains($log->action, 'update') => 'edit',
                                str_contains($log->action, 'role') || str_contains($log->action, 'approve') || str_contains($log->action, 'employee') => 'admin',
                                default => '',
                            };
                        @endphp
                        <span class="action-badge {{ $actClass }}">{{ $log->action }}</span>
                    </td>
                    <td>
                        @if($log->model_type)
                            <span style="color:#6b7280;font-size:11px">{{ class_basename($log->model_type) }}</span>
                            <span style="color:#9ca3af;font-size:11px"> #{{ $log->model_id }}</span>
                            @if(!empty($log->payload['name']))
                                <div style="font-weight:500;color:#374151;font-size:12px">{{ $log->payload['name'] }}</div>
                            @endif
                        @else
                            <span style="color:#d1d5db">—</span>
                        @endif
                    </td>
                    <td style="font-family:monospace;color:#9ca3af;font-size:11px">
                        {{ $log->ip_address ?? '—' }}
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="5" style="text-align:center;padding:48px;color:#9ca3af">
                        <div style="font-size:32px;margin-bottom:10px">📋</div>
                        No activity records found.
                        @if(request()->hasAny(['user_id','action','date_from','date_to']))
                            <div style="margin-top:8px"><a href="{{ route('admin.activity') }}" style="color:#4f46e5;font-size:13px">Clear filters</a></div>
                        @endif
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>
    <div class="pagination-row">
        <span>
            @if($logs->total() > 0)
                Showing {{ $logs->firstItem() }}–{{ $logs->lastItem() }} of {{ $logs->total() }} records
            @else
                No records
            @endif
        </span>
        {{ $logs->appends(request()->all())->links() }}
    </div>
</div>

@endsection
