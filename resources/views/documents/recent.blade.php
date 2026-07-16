@extends('layouts.app')
@section('title', $periodLabel ?? 'Recent Files')
@section('page-title', $periodLabel ?? 'Recent Files')

@section('content')
@php
    $period = $period ?? '30d';
    $periodLabel = $periodLabel ?? 'Recent Files';
@endphp
<div class="breadcrumb" style="margin-bottom:6px">
    <a href="{{ route('dashboard') }}">Home</a>
    <span class="bc-sep">›</span>
    <span>{{ $periodLabel }}</span>
</div>

<div class="d-flex align-items-center justify-content-between mb-3 flex-wrap gap-2">
    <div>
        <h6 class="fw-bold mb-0">
            <i class="bi {{ $period === 'today' ? 'bi-calendar-day' : 'bi-clock-history' }} text-primary me-2"></i>{{ $periodLabel }}
        </h6>
        <p class="text-muted small mb-0 mt-1">
            @if($period === 'today')
                Documents uploaded today in your scope (all approval statuses).
            @else
                Published documents from the last 30 days in your scope.
            @endif
        </p>
    </div>
    <div class="d-flex align-items-center gap-2">
        <a href="{{ route('files.recent') }}" class="btn btn-sm {{ $period !== 'today' ? 'btn-primary' : 'btn-outline-secondary' }}">Last 30 days</a>
        <a href="{{ route('files.recent', ['period' => 'today']) }}" class="btn btn-sm {{ $period === 'today' ? 'btn-primary' : 'btn-outline-secondary' }}">Today</a>
        <span class="text-muted small">{{ $files->total() }} file{{ $files->total() !== 1 ? 's' : '' }}</span>
    </div>
</div>

@include('partials.file-results-table', [
    'files'      => $files,
    'showFolder' => true,
    'showTags'   => false,
    'dateLabel'  => $period === 'today' ? 'Uploaded' : 'Updated',
    'emptyTitle' => $period === 'today' ? 'No uploads today' : 'No recent files',
    'emptySub'   => $period === 'today' ? 'Files uploaded today will appear here.' : 'Files you upload or view will appear here.',
    'emptyIcon'  => $period === 'today' ? 'bi-calendar-day' : 'bi-clock-history',
])

@if($files->hasPages())
    <div class="mt-3">{{ $files->links() }}</div>
@endif
@endsection
