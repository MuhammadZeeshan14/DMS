@extends('layouts.app')
@section('title', 'Advanced Search')
@section('page-title', 'Advanced Search')

@section('content')
{{-- UI-REDESIGN START: standardized advanced-search heading --}}
<x-ui.page-header title="Advanced search" kicker="Discovery" description="Combine metadata, ownership, date, and confidentiality filters." icon="bi-sliders" />
{{-- UI-REDESIGN END --}}
<div class="breadcrumb" style="margin-bottom:6px">
    <a href="{{ route('dashboard') }}">Home</a>
    <span class="bc-sep">&rsaquo;</span>
    <a href="{{ route('search.basic') }}">Search</a>
    <span class="bc-sep">&rsaquo;</span>
    <span>Advanced</span>
</div>

{{-- UI-REDESIGN START: metadata-aware advanced search form --}}
<div class="card metadata-search-card">
    <form action="{{ route('search.advanced') }}" method="GET">
        <div class="metadata-form-grid">
            <div class="form-group">
                <label class="form-label" for="search-q">Keywords</label>
                <input class="form-control" id="search-q" type="text" name="q" value="{{ request('q') }}" placeholder="Search names and metadata">
            </div>
            <div class="form-group">
                <label class="form-label" for="search-file-type">Document Type</label>
                <select class="form-control form-select" id="search-file-type" name="file_type">
                    <option value="">All Types</option>
                    @foreach(['Contract','Policy','Invoice','Report','Memo','HR Document','Legal','Finance','PDF','Word','Excel','PowerPoint','Image','Text','Other'] as $t)
                        <option value="{{ $t }}" {{ request('file_type') === $t ? 'selected' : '' }}>{{ $t }}</option>
                    @endforeach
                </select>
            </div>
            <div class="form-group">
                <label class="form-label" for="search-folder">Folder</label>
                <select class="form-control form-select" id="search-folder" name="folder_id">
                    <option value="">All Folders</option>
                    @foreach($folders as $folder)
                        <option value="{{ $folder->id }}" {{ (string) request('folder_id') === (string) $folder->id ? 'selected' : '' }}>{{ $folder->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="form-group">
                <label class="form-label" for="search-owner">Owner</label>
                <input class="form-control" id="search-owner" type="text" name="owner" value="{{ request('owner') }}">
            </div>
            <div class="form-group">
                <label class="form-label" for="search-file-id">Document ID</label>
                <input class="form-control" id="search-file-id" type="text" name="file_id" value="{{ request('file_id') }}">
            </div>
            <div class="form-group">
                <label class="form-label" for="search-keywords">Descriptors</label>
                <input class="form-control" id="search-keywords" type="text" name="keywords" value="{{ request('keywords') }}" placeholder="Tags, subject, remarks">
            </div>
            <div class="form-group">
                <label class="form-label" for="search-category">Category</label>
                <input class="form-control" id="search-category" type="text" name="category" value="{{ request('category') }}">
            </div>
            <div class="form-group">
                <label class="form-label" for="search-department">Department</label>
                <input class="form-control" id="search-department" type="text" name="department" value="{{ request('department') }}">
            </div>
            <div class="form-group">
                <label class="form-label" for="search-classification">Classification</label>
                <select class="form-control form-select" id="search-classification" name="classification">
                    <option value="">Any</option>
                    @foreach(['public','internal','confidential','restricted'] as $c)
                        <option value="{{ $c }}" {{ request('classification') === $c ? 'selected' : '' }}>{{ ucfirst($c) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="form-group">
                <label class="form-label" for="search-confidentiality">Confidentiality</label>
                <select class="form-control form-select" id="search-confidentiality" name="confidentiality">
                    <option value="">Any</option>
                    @foreach(['public','internal','confidential'] as $c)
                        <option value="{{ $c }}" {{ request('confidentiality') === $c ? 'selected' : '' }}>{{ ucfirst($c) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="form-group">
                <label class="form-label" for="search-status">Status</label>
                <select class="form-control form-select" id="search-status" name="status">
                    <option value="">Any</option>
                    {{-- UI-REDESIGN: advanced search can filter workflow status values --}}
                    @foreach(['draft','active','pending_approval','approved','rejected','archived','obsolete'] as $status)
                        <option value="{{ $status }}" {{ request('status') === $status ? 'selected' : '' }}>{{ ucfirst(str_replace('_', ' ', $status)) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="form-group">
                <label class="form-label" for="search-date-from">Uploaded From</label>
                <input class="form-control" id="search-date-from" type="date" name="date_from" value="{{ request('date_from') }}">
            </div>
            <div class="form-group">
                <label class="form-label" for="search-date-to">Uploaded To</label>
                <input class="form-control" id="search-date-to" type="date" name="date_to" value="{{ request('date_to') }}">
            </div>
            <div class="form-group">
                <label class="form-label" for="search-min-size">Minimum Size (MB)</label>
                <input class="form-control" id="search-min-size" type="number" min="0" step="0.1" name="min_size" value="{{ request('min_size') }}">
            </div>
            <div class="form-group">
                <label class="form-label" for="search-max-size">Maximum Size (MB)</label>
                <input class="form-control" id="search-max-size" type="number" min="0" step="0.1" name="max_size" value="{{ request('max_size') }}">
            </div>
        </div>
        <label class="metadata-checkbox-row">
            <input type="checkbox" name="include_ocr" value="1" {{ request('include_ocr') ? 'checked' : '' }}>
            Include OCR text in descriptor search
        </label>
        <div class="metadata-form-actions">
            <button type="submit" class="btn btn-primary"><i class="bi bi-search"></i> Search</button>
            <a href="{{ route('search.advanced') }}" class="btn btn-outline">Clear</a>
            <a href="{{ route('search.basic') }}" class="btn btn-outline">Basic Search</a>
        </div>
    </form>
</div>
{{-- UI-REDESIGN END --}}

@if(isset($results))
    <div style="font-size:13px;color:#6b7280;margin-bottom:12px">
        Found {{ $results->total() }} result{{ $results->total() != 1 ? 's' : '' }}
    </div>
    @if($results->isEmpty())
        <div class="empty-state">
            <div class="empty-state-icon"><i class="bi bi-search"></i></div>
            <div class="empty-state-title">No results found</div>
            <div class="empty-state-sub">Try adjusting your search filters.</div>
        </div>
    @else
        <div class="folder-list-card">
            @foreach($results as $file)
            <div class="folder-list-row">
                <div class="folder-list-left">
                    <span class="folder-list-icon"><i class="bi bi-file-earmark-text"></i></span>
                    <div>
                        <div class="folder-list-name">{{ $file->name }}</div>
                        <div class="folder-list-meta">
                            {{ $file->document_type }} &middot;
                            {{ $file->file_size_formatted }} &middot;
                            {{ $file->created_at->format('d M Y') }}
                            @if($file->classification) &middot; {{ ucfirst($file->classification) }} @endif
                            @if($file->category) &middot; {{ $file->category }} @endif
                        </div>
                    </div>
                </div>
                <div class="folder-list-actions">
                    <a href="{{ route('files.show', $file->id) }}" class="action-btn" aria-label="View {{ $file->name }}"><i class="bi bi-eye"></i></a>
                    <a href="{{ route('files.download', $file->id) }}" class="action-btn" aria-label="Download {{ $file->name }}"><i class="bi bi-download"></i></a>
                </div>
            </div>
            @endforeach
        </div>
        <div style="margin-top:16px">{{ $results->withQueryString()->links() }}</div>
    @endif
@endif
@endsection
