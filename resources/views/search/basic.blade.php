@extends('layouts.app')
@section('title', 'Search')
@section('page-title', 'Search Documents')

@section('content')
<div class="breadcrumb" style="margin-bottom:6px">
    <a href="{{ route('dashboard') }}">Home</a>
    <span class="bc-sep">›</span>
    <span>Search</span>
</div>

<div class="card border-0 shadow-sm mb-4" style="padding:20px">
    <form action="{{ route('search.basic') }}" method="GET" id="basic-search-form" class="d-flex gap-2 align-items-center flex-wrap">
        <div class="flex-grow-1 position-relative" style="min-width:220px">
            <i class="bi bi-search position-absolute text-muted" style="left:12px;top:50%;transform:translateY(-50%)"></i>
            <input type="text" name="q" id="search-q-input" value="{{ request('q') }}"
                   placeholder="Search documents, tags, descriptions…"
                   class="form-control" style="padding-left:36px;border-radius:8px">
        </div>
        <button type="submit" class="btn btn-primary">
            <i class="bi bi-search me-1"></i>Search
        </button>
        <a href="{{ route('search.advanced') }}" class="btn btn-outline-secondary">
            <i class="bi bi-funnel me-1"></i>Advanced
        </a>
        <a href="{{ route('search.ocr') }}" class="btn btn-outline-secondary">
            <i class="bi bi-eyeglasses me-1"></i>OCR
        </a>
        <button type="button" class="btn btn-outline-secondary" id="save-search-btn" title="Save this search for quick reuse">
            <i class="bi bi-bookmark-plus me-1"></i>Save
        </button>
        <a href="{{ route('search.saved') }}" class="btn btn-outline-secondary" title="View saved searches">
            <i class="bi bi-bookmarks me-1"></i>Saved
        </a>
    </form>
    <p class="text-muted small mb-0 mt-2">Tip: run a search, then click <strong>Save</strong> to store the keywords for later.</p>
</div>

@if(isset($results))
    <div class="search-results-header">
        <div class="search-results-count">
            Found <strong>{{ $results->total() }}</strong> result{{ $results->total() != 1 ? 's' : '' }}
            @if(request('q')) for “{{ request('q') }}” @endif
        </div>
        <a href="{{ route('search.saved') }}" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-bookmarks me-1"></i>Saved Searches
        </a>
    </div>

    @include('partials.file-results-table', [
        'files'      => $results,
        'showFolder' => true,
        'showTags'   => true,
        'dateLabel'  => 'Date',
        'emptyTitle' => 'No results found',
        'emptySub'   => 'Try different keywords or use advanced search.',
        'emptyIcon'  => 'bi-search',
    ])

    @if($results->hasPages())
        <div class="mt-3">{{ $results->withQueryString()->links() }}</div>
    @endif
@endif
@endsection
