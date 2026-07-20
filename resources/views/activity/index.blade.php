@extends('layouts.app')

@section('title', $isAdmin ? 'Activity Log' : 'My Activity')
@section('page-title', $isAdmin ? 'Activity Log' : 'My Activity')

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
.filter-bar input[type=date] {
    padding: 8px 12px;
    border: 1px solid #e5e7eb;
    border-radius: 8px;
    font-size: 13px;
    min-width: 150px;
}
.filter-field label { font-size: 11px; font-weight: 600; color: #6b7280; display: block; margin-bottom: 3px; }
.log-table-wrap { background: #fff; border: 1px solid #e5e7eb; border-radius: 12px; overflow: hidden; }
table { width: 100%; border-collapse: collapse; }
th { background: #f9fafb; font-size: 11px; font-weight: 700; color: #6b7280; text-transform: uppercase; padding: 12px 16px; text-align: left; }
td { padding: 11px 16px; border-bottom: 1px solid #f3f4f6; font-size: 12px; }
.action-badge { display: inline-block; padding: 2px 8px; border-radius: 20px; font-size: 11px; font-weight: 600; background: #f3f4f6; }
.action-badge.upload { background: #dbeafe; color: #1d4ed8; }
.action-badge.download { background: #d1fae5; color: #065f46; }
.action-badge.delete { background: #fee2e2; color: #dc2626; }
.action-badge.login { background: #fef3c7; color: #92400e; }
</style>
@endpush

@section('content')

{{-- UI-REDESIGN START: standardized activity heading --}}
<x-ui.page-header :title="$isAdmin ? 'Activity log' : 'My activity'" kicker="Audit trail" description="Review document and account events in chronological order." icon="bi-activity" />
{{-- UI-REDESIGN END --}}

@if($isAdmin)
<div style="margin-bottom:16px">
    <a href="{{ route('admin.activity') }}" class="btn btn-outline btn-sm">
        <i class="bi bi-shield-fill-check me-1"></i>Admin Activity View
    </a>
</div>
@endif

<form method="GET" action="{{ route('activity.index') }}">
    <div class="filter-bar">
        @if($isAdmin && $employees->count())
        <div class="filter-field">
            <label>Employee</label>
            <select name="user_id">
                <option value="">All (your view)</option>
                @foreach($employees as $emp)
                    <option value="{{ $emp->id }}" {{ request('user_id') == $emp->id ? 'selected' : '' }}>{{ $emp->name }}</option>
                @endforeach
            </select>
        </div>
        @endif
        <div class="filter-field">
            <label>Action</label>
            <select name="action">
                <option value="">All</option>
                @foreach(['login','logout','upload','download','delete','search','folder_create','folder_update','folder_delete','edit_metadata'] as $act)
                    <option value="{{ $act }}" {{ request('action') === $act ? 'selected' : '' }}>{{ $act }}</option>
                @endforeach
            </select>
        </div>
        <div class="filter-field">
            <label>From</label>
            <input type="date" name="date_from" value="{{ request('date_from') }}">
        </div>
        <div class="filter-field">
            <label>To</label>
            <input type="date" name="date_to" value="{{ request('date_to') }}">
        </div>
        <button type="submit" class="btn btn-primary btn-sm">Filter</button>
        <a href="{{ route('activity.index') }}" class="btn btn-outline btn-sm">Clear</a>
    </div>
</form>

<div class="log-table-wrap">
    <table>
        <thead>
            <tr>
                <th>Time</th>
                @if($isAdmin)<th>User</th>@endif
                <th>Action</th>
                <th>Details</th>
            </tr>
        </thead>
        <tbody>
            @forelse($logs as $log)
            <tr>
                <td>
                    <div>{{ $log->created_at->format('d M Y') }}</div>
                    <div style="font-size:11px;color:#9ca3af">{{ $log->created_at->format('H:i:s') }}</div>
                </td>
                @if($isAdmin)
                <td>{{ $log->employee?->name ?? '—' }}</td>
                @endif
                <td><span class="action-badge {{ str_contains($log->action, 'upload') ? 'upload' : (str_contains($log->action, 'download') ? 'download' : (str_contains($log->action, 'delete') ? 'delete' : (str_contains($log->action, 'login') ? 'login' : ''))) }}">{{ $log->action }}</span></td>
                <td>
                    @if($log->entity_type)
                        {{ class_basename($log->entity_type) }} #{{ $log->entity_id }}
                    @endif
                    @if(!empty($log->payload['name']))
                        — {{ $log->payload['name'] }}
                    @elseif(!empty($log->payload['query']))
                        — “{{ Str::limit($log->payload['query'], 40) }}”
                    @endif
                </td>
            </tr>
            @empty
            <tr>
                <td colspan="{{ $isAdmin ? 4 : 3 }}" style="text-align:center;padding:40px;color:#9ca3af">No activity recorded yet.</td>
            </tr>
            @endforelse
        </tbody>
    </table>
    <div style="padding:14px 16px">{{ $logs->appends(request()->all())->links() }}</div>
</div>

@endsection
