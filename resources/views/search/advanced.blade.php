@extends('layouts.app')
@section('title', 'Advanced Search')
@section('page-title', 'Advanced Search')

@section('content')
{{-- UI-REDESIGN START: standardized advanced-search heading --}}
<x-ui.page-header title="Advanced search" kicker="Discovery" description="Combine metadata, ownership, date, and confidentiality filters." icon="bi-sliders" />
{{-- UI-REDESIGN END --}}
<div class="breadcrumb" style="margin-bottom:6px">
    <a href="{{ route('dashboard') }}">Home</a>
    <span class="bc-sep">›</span>
    <a href="{{ route('search.basic') }}">Search</a>
    <span class="bc-sep">›</span>
    <span>Advanced</span>
</div>

<div class="card" style="padding:20px;margin-bottom:20px">
    <form action="{{ route('search.advanced') }}" method="GET">
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;margin-bottom:16px">
            <div>
                <label style="display:block;font-size:13px;font-weight:500;color:#374151;margin-bottom:6px">Keywords</label>
                <input type="text" name="q" value="{{ request('q') }}" placeholder="Search keywords…"
                       style="width:100%;padding:10px 14px;border:1px solid #d1d5db;border-radius:8px;font-size:14px;outline:none">
            </div>
            <div>
                <label style="display:block;font-size:13px;font-weight:500;color:#374151;margin-bottom:6px">Document Type</label>
                <select name="type" style="width:100%;padding:10px 14px;border:1px solid #d1d5db;border-radius:8px;font-size:14px;outline:none">
                    <option value="">All Types</option>
                    @foreach(['Contract','Policy','Invoice','Report','Memo','HR Document','Legal','Finance','Other'] as $t)
                        <option value="{{ $t }}" {{ request('type') === $t ? 'selected' : '' }}>{{ $t }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label style="display:block;font-size:13px;font-weight:500;color:#374151;margin-bottom:6px">Folder</label>
                <select name="folder_id" style="width:100%;padding:10px 14px;border:1px solid #d1d5db;border-radius:8px;font-size:14px;outline:none">
                    <option value="">All Folders</option>
                    @foreach($folders as $folder)
                        <option value="{{ $folder->id }} {{ request('folder_id') == $folder->id ? 'selected' : '' }}">{{ $folder->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label style="display:block;font-size:13px;font-weight:500;color:#374151;margin-bottom:6px">Confidentiality</label>
                <select name="confidentiality" style="width:100%;padding:10px 14px;border:1px solid #d1d5db;border-radius:8px;font-size:14px;outline:none">
                    <option value="">Any</option>
                    @foreach(['public','internal','confidential'] as $c)
                        <option value="{{ $c }}" {{ request('confidentiality') === $c ? 'selected' : '' }}>{{ ucfirst($c) }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label style="display:block;font-size:13px;font-weight:500;color:#374151;margin-bottom:6px">Date From</label>
                <input type="date" name="date_from" value="{{ request('date_from') }}"
                       style="width:100%;padding:10px 14px;border:1px solid #d1d5db;border-radius:8px;font-size:14px;outline:none">
            </div>
            <div>
                <label style="display:block;font-size:13px;font-weight:500;color:#374151;margin-bottom:6px">Date To</label>
                <input type="date" name="date_to" value="{{ request('date_to') }}"
                       style="width:100%;padding:10px 14px;border:1px solid #d1d5db;border-radius:8px;font-size:14px;outline:none">
            </div>
        </div>
        <div style="display:flex;gap:10px">
            <button type="submit" class="btn btn-primary">🔍 Search</button>
            <a href="{{ route('search.advanced') }}" class="btn btn-outline">Clear</a>
            <a href="{{ route('search.basic') }}" class="btn btn-outline">Basic Search</a>
        </div>
    </form>
</div>

@if(isset($results))
    <div style="font-size:13px;color:#6b7280;margin-bottom:12px">
        Found {{ $results->total() }} result{{ $results->total() != 1 ? 's' : '' }}
    </div>
    @if($results->isEmpty())
        <div class="empty-state">
            <div class="empty-state-icon">🔍</div>
            <div class="empty-state-title">No results found</div>
            <div class="empty-state-sub">Try adjusting your search filters.</div>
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
