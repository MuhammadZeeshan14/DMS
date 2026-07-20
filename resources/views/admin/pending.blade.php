{{-- resources/views/admin/pending.blade.php --}}
@extends('layouts.app')

@section('title', 'Pending Approvals')
@section('page-title', 'Pending Account Approvals')

@push('styles')
<style>
.pending-card {
    background: #fff;
    border: 1px solid #e5e7eb;
    border-radius: 12px;
    padding: 18px 22px;
    display: flex;
    align-items: center;
    gap: 16px;
    margin-bottom: 10px;
    transition: box-shadow .15s, border-color .15s;
}
.pending-card:hover { box-shadow: 0 2px 12px rgba(0,0,0,.07); border-color: #d1d5db; }
.pending-avatar {
    width: 46px; height: 46px; border-radius: 50%;
    background: linear-gradient(135deg, #f59e0b, #d97706);
    color: #fff; font-size: 16px; font-weight: 700;
    display: flex; align-items: center; justify-content: center;
    flex-shrink: 0;
}
.pending-info { flex: 1; min-width: 0; }
.pending-name { font-weight: 700; color: #111827; font-size: 15px; }
.pending-meta { font-size: 12px; color: #6b7280; margin-top: 3px; line-height: 1.6; }
.pending-meta span { display: inline-flex; align-items: center; gap: 4px; margin-right: 12px; }
.pending-actions { display: flex; gap: 8px; flex-shrink: 0; }
.empty-pending {
    background: #fff; border: 1px solid #e5e7eb; border-radius: 16px;
    padding: 64px 24px; text-align: center; color: #9ca3af;
}
.counter-badge {
    display: inline-flex; align-items: center; justify-content: center;
    background: #fef3c7; color: #92400e;
    font-size: 13px; font-weight: 700;
    padding: 6px 14px; border-radius: 8px;
    border: 1px solid #fde68a;
}
.pending-time {
    font-size: 11px; color: #d97706; font-weight: 600;
    background: #fef9c3; padding: 2px 7px; border-radius: 4px;
}
</style>
@endpush

@section('content')

{{-- UI-REDESIGN START: standardized approvals heading --}}
<x-ui.page-header title="Pending approvals" kicker="Administration" description="Review and activate employee access requests." icon="bi-person-check" />
{{-- UI-REDESIGN END --}}

<div style="margin-bottom:20px;display:flex;gap:12px;flex-wrap:wrap;align-items:center;justify-content:space-between">
    <div style="display:flex;gap:10px;flex-wrap:wrap">
        <a href="{{ route('admin.employees') }}" class="btn btn-outline btn-sm">
            <i class="bi bi-arrow-left me-1"></i>All Employees
        </a>
        <a href="{{ route('admin.activity') }}" class="btn btn-outline btn-sm">
            <i class="bi bi-activity me-1"></i>Activity Log
        </a>
        <a href="{{ route('admin.roles') }}" class="btn btn-outline btn-sm">
            <i class="bi bi-shield-fill-check me-1"></i>Roles
        </a>
    </div>
    @if(!$pending->isEmpty())
    <span class="counter-badge">
        ⏳ {{ $pending->count() }} pending {{ $pending->count() === 1 ? 'request' : 'requests' }}
    </span>
    @endif
</div>

@if($pending->isEmpty())
    <div class="empty-pending">
        <div style="font-size:52px;margin-bottom:14px">✅</div>
        <div style="font-size:17px;font-weight:700;color:#374151;margin-bottom:6px">All Clear!</div>
        <div style="font-size:13px">No pending account requests. All employees have been reviewed.</div>
        <div style="margin-top:20px">
            <a href="{{ route('admin.employees') }}" class="btn btn-primary btn-sm">
                <i class="bi bi-people-fill me-1"></i>View All Employees
            </a>
        </div>
    </div>
@else
    <div style="margin-bottom:14px;font-size:13px;color:#6b7280">
        Review and approve or reject the following account requests.
        Approved employees will immediately gain access to the system.
    </div>

    @foreach($pending as $emp)
        <div class="pending-card">
            <div class="pending-avatar">{{ strtoupper(substr($emp->name, 0, 2)) }}</div>
            <div class="pending-info">
                <div class="pending-name">{{ $emp->name }}</div>
                <div class="pending-meta">
                    <span><i class="bi bi-envelope"></i>{{ $emp->email }}</span>
                    @if($emp->designation)
                    <span><i class="bi bi-briefcase"></i>{{ $emp->designation }}</span>
                    @endif
                    @if($emp->subDepartment)
                    <span><i class="bi bi-building"></i>
                        {{ $emp->subDepartment->department?->name }} / {{ $emp->subDepartment->name }}
                    </span>
                    @endif
                    @if($emp->phone)
                    <span><i class="bi bi-phone"></i>{{ $emp->phone }}</span>
                    @endif
                </div>
                <div style="margin-top:6px">
                    <span class="pending-time">
                        <i class="bi bi-clock me-1"></i>Registered {{ $emp->created_at->diffForHumans() }}
                    </span>
                </div>
            </div>
            <div class="pending-actions">
                <form action="{{ route('admin.employees.approve', $emp->id) }}" method="POST" style="display:inline">
                    @csrf @method('PATCH')
                    <button type="submit" class="btn btn-primary btn-sm">
                        <i class="bi bi-check2-circle me-1"></i>Approve
                    </button>
                </form>
                <form action="{{ route('admin.employees.deactivate', $emp->id) }}" method="POST"
                      style="display:inline"
                      onsubmit="return confirm('Reject {{ addslashes($emp->name) }} and keep inactive?')">
                    @csrf @method('PATCH')
                    <button type="submit" class="btn btn-outline btn-sm" style="color:#dc2626;border-color:#fca5a5">
                        <i class="bi bi-x-circle me-1"></i>Reject
                    </button>
                </form>
            </div>
        </div>
    @endforeach
@endif

@endsection
