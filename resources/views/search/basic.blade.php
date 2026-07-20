@extends('layouts.app')
@section('title', 'Search')
@section('page-title', 'Search Documents')

@section('content')
{{-- UI-REDESIGN START: standardized search heading --}}
<x-ui.page-header title="Search documents" kicker="Discovery" description="Search names, tags, descriptions, and indexed document content." icon="bi-search" />
{{-- UI-REDESIGN END --}}
<div class="breadcrumb" style="margin-bottom:6px">
    <a href="{{ route('dashboard') }}">Home</a>
    <span class="bc-sep">›</span>
    <span>Search</span>
</div>

<div class="card" style="padding:20px;margin-bottom:20px">
    <form action="{{ route('search.basic') }}" method="GET" style="display:flex;gap:10px;align-items:center">
        <input type="text" name="q" value="{{ request('q') }}" placeholder="Search documents, tags, descriptions…"
               style="flex:1;padding:10px 14px;border:1px solid #d1d5db;border-radius:8px;font-size:14px;outline:none">
        <button type="submit" class="btn btn-primary">🔍 Search</button>
        <a href="{{ route('search.advanced') }}" class="btn btn-outline">Advanced</a>
    </form>
</div>

@if(isset($results))
    <div style="font-size:13px;color:#6b7280;margin-bottom:12px">
        Found {{ $results->total() }} result{{ $results->total() != 1 ? 's' : '' }}
        @if(request('q')) for "<strong>{{ request('q') }}</strong>" @endif
    </div>

    @if($results->isEmpty())
        <div class="empty-state">
            <div class="empty-state-icon">🔍</div>
            <div class="empty-state-title">No results found</div>
            <div class="empty-state-sub">Try different keywords or use advanced search.</div>
        </div>
    @else
        <div class="folder-list-card">
            @foreach($results as $file)
            <div class="folder-list-row">
                <div class="folder-list-left">
                    <span class="folder-list-icon">📄</span>
                    <div>
                        <div class="folder-list-name">{{ $file->name }}</div>
                        <div class="folder-list-meta">
                            {{ $file->document_type }} &nbsp;·&nbsp;
                            {{ number_format($file->file_size / 1024, 1) }} KB &nbsp;·&nbsp;
                            {{ $file->created_at->format('d M Y') }}
                            @if($file->tags) &nbsp;·&nbsp; 🏷 {{ $file->tags }} @endif
                        </div>
                    </div>
                </div>
                <div class="folder-list-actions">
                    <a href="{{ route('files.show', $file->id) }}" class="action-btn">👁</a>
                    <a href="{{ route('files.download', $file->id) }}" class="action-btn">⬇</a>
                </div>
            </div>
            @endforeach
        </div>
        <div style="margin-top:16px">{{ $results->withQueryString()->links() }}</div>
    @endif
@endif
@endsection
