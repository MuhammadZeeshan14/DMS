@extends('layouts.app')
@section('title', 'OCR Search')
@section('page-title', 'OCR Search')

@section('content')
<div class="breadcrumb" style="margin-bottom:6px">
    <a href="{{ route('dashboard') }}">Home</a>
    <span class="bc-sep">›</span>
    <a href="{{ route('search.basic') }}">Search</a>
    <span class="bc-sep">›</span>
    <span>OCR Search</span>
</div>

<div class="card border-0 shadow-sm mb-4" style="padding:20px">
    <div class="mb-3">
        <h6 class="fw-bold mb-1"><i class="bi bi-eyeglasses text-primary me-1"></i> Search inside extracted document text</h6>
        <p class="text-muted small mb-0">Searches OCR / extracted text via the search index. Confidential document bodies are excluded.</p>
    </div>
    <form action="{{ route('search.ocr') }}" method="GET" class="d-flex gap-2 align-items-end flex-wrap">
        <div class="flex-grow-1" style="min-width:220px">
            <label class="form-label small fw-semibold text-secondary mb-1" for="ocr-q-input">Search OCR text</label>
            <div class="position-relative">
                <i class="bi bi-search position-absolute text-muted" style="left:12px;top:50%;transform:translateY(-50%)"></i>
                <input type="text" name="q" id="ocr-q-input" value="{{ request('q') }}"
                       placeholder="Type words that appear inside scanned/PDF documents…"
                       class="form-control" style="padding-left:36px;border-radius:8px"
                       autocomplete="off" required>
            </div>
        </div>
        <div>
            <label class="form-label small fw-semibold text-secondary mb-1" for="ocr-file-type">Type</label>
            <select name="file_type" id="ocr-file-type" class="form-select" style="min-width:140px">
                <option value="">All Types</option>
                @foreach(['Contract','Policy','Invoice','Report','Memo','HR Document','Legal','Finance','Other'] as $t)
                    <option value="{{ $t }}" {{ request('file_type') === $t ? 'selected' : '' }}>{{ $t }}</option>
                @endforeach
            </select>
        </div>
        <button type="submit" class="btn btn-primary">
            <i class="bi bi-search me-1"></i>Search OCR
        </button>
        <a href="{{ route('search.advanced') }}" class="btn btn-outline-secondary">Advanced</a>
        <a href="{{ route('search.basic') }}" class="btn btn-outline-secondary">Basic</a>
    </form>
</div>

@if(isset($results))
    <div class="search-results-header">
        <div class="search-results-count">
            Found <strong>{{ $results->total() }}</strong> result{{ $results->total() != 1 ? 's' : '' }}
            @if(request('q')) containing “{{ request('q') }}” in extracted text @endif
        </div>
    </div>

    @include('partials.file-results-table', [
        'files'      => $results,
        'showFolder' => true,
        'showTags'   => true,
        'dateLabel'  => 'Date',
        'emptyTitle' => 'No OCR matches',
        'emptySub'   => 'No indexed text matched your query. Ensure queue workers and OCR tools (tesseract / pdftotext) are running.',
        'emptyIcon'  => 'bi-eyeglasses',
    ])

    @if($results->hasPages())
        <div class="mt-3">{{ $results->withQueryString()->links() }}</div>
    @endif
@endif
@endsection
