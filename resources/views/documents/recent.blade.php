@extends('layouts.app')
@section('title', 'Recent Files')
@section('page-title', 'Recent Files')

@section('content')
{{-- UI-REDESIGN START: standardized recent documents heading --}}
<x-ui.page-header title="Recent documents" kicker="Workspace" description="Quickly return to documents you recently viewed or updated." icon="bi-clock-history" />
{{-- UI-REDESIGN END --}}
<div class="breadcrumb" style="margin-bottom:6px">
    <a href="{{ route('dashboard') }}">Home</a>
    <span class="bc-sep">›</span>
    <span>Recent Files</span>
</div>

@if($files->isEmpty())
    <div class="empty-state">
        <div class="empty-state-icon">🕐</div>
        <div class="empty-state-title">No recent files</div>
        <div class="empty-state-sub">Files you upload or view will appear here.</div>
    </div>
@else
    <div class="folder-list-card">
        @foreach($files as $file)
        <div class="folder-list-row">
            <div class="folder-list-left">
                <span class="folder-list-icon">📄</span>
                <div>
                    <div class="folder-list-name">{{ $file->name }}</div>
                    <div class="folder-list-meta">
                        {{ $file->document_type }} &nbsp;·&nbsp;
                        {{ number_format($file->file_size / 1024, 1) }} KB &nbsp;·&nbsp;
                        {{ $file->updated_at->diffForHumans() }}
                    </div>
                </div>
            </div>
            <div class="folder-list-actions">
                <a href="{{ route('files.show', $file->id) }}" class="action-btn" title="View">👁</a>
                <a href="{{ route('files.download', $file->id) }}" class="action-btn" title="Download">⬇</a>
            </div>
        </div>
        @endforeach
    </div>
@endif
@endsection
