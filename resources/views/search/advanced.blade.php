@extends('layouts.app')
@section('title', 'Advanced Search')
@section('page-title', 'Advanced Search')

@section('content')
@php
    $hasResults = isset($results);
@endphp
<div class="breadcrumb" style="margin-bottom:14px">
    <a href="{{ route('dashboard') }}">Home</a>
    <span class="bc-sep">›</span>
    <a href="{{ route('search.basic') }}">Search</a>
    <span class="bc-sep">›</span>
    <span>Advanced</span>
</div>

<form action="{{ route('search.advanced') }}" method="GET" class="adv-search" id="advanced-search-form">
    <div class="adv-search-shell">
        <div class="adv-search-toolbar">
            <div>
                <h1 class="adv-search-title">Advanced Search</h1>
                <p class="adv-search-sub">Narrow results with keywords and filters</p>
            </div>
            <div class="adv-search-nav">
                <a href="{{ route('search.basic') }}" class="adv-nav-link">Basic</a>
                <a href="{{ route('search.ocr') }}" class="adv-nav-link">OCR</a>
                <a href="{{ route('search.saved') }}" class="adv-nav-link">Saved</a>
            </div>
        </div>

        <div class="adv-search-hero">
            <div class="adv-keyword-wrap">
                <i class="bi bi-search adv-keyword-icon"></i>
                <input type="text" name="q" value="{{ request('q') }}"
                       class="adv-keyword-input"
                       placeholder="Search by keywords, description, tags, or OCR text…">
            </div>
            <div class="adv-hero-actions">
                <button type="submit" class="btn btn-primary">
                    <i class="bi bi-search"></i> Search
                </button>
                <a href="{{ route('search.advanced') }}" class="btn btn-outline">Clear</a>
            </div>
        </div>
        <label class="adv-ocr-toggle">
            <input type="checkbox" name="include_ocr" value="1" id="include_ocr"
                   {{ request()->boolean('include_ocr', true) ? 'checked' : '' }}>
            <span>Include OCR / extracted text</span>
        </label>

        <div class="adv-panels">
            <section class="adv-panel">
                <header class="adv-panel-head">
                    <span class="adv-panel-icon"><i class="bi bi-fingerprint"></i></span>
                    <div>
                        <h2>Identity</h2>
                        <p>Name &amp; document numbers</p>
                    </div>
                </header>
                <div class="adv-panel-body adv-grid-2">
                    <div class="adv-field">
                        <label for="adv-name">File name</label>
                        <input type="text" id="adv-name" name="name"
                               value="{{ request('name', request('file_name')) }}"
                               placeholder="Partial or full name">
                    </div>
                    <div class="adv-field">
                        <label for="adv-file-id">Document ID</label>
                        <input type="text" id="adv-file-id" name="file_id"
                               value="{{ request('file_id') }}"
                               placeholder="DOC-2024-001">
                    </div>
                    <div class="adv-field">
                        <label for="adv-ref">Reference number</label>
                        <input type="text" id="adv-ref" name="reference_number"
                               value="{{ request('reference_number') }}"
                               placeholder="Invoice / ref #">
                    </div>
                    <div class="adv-field">
                        <label for="adv-barcode">Barcode</label>
                        <input type="text" id="adv-barcode" name="barcode_value"
                               value="{{ request('barcode_value') }}"
                               placeholder="Code 128 value">
                    </div>
                </div>
            </section>

            <section class="adv-panel">
                <header class="adv-panel-head">
                    <span class="adv-panel-icon"><i class="bi bi-people"></i></span>
                    <div>
                        <h2>People &amp; place</h2>
                        <p>Author, department, folder</p>
                    </div>
                </header>
                <div class="adv-panel-body adv-grid-2">
                    <div class="adv-field">
                        <label for="adv-author">Author / owner</label>
                        <input type="text" id="adv-author" name="author"
                               value="{{ request('author', request('owner')) }}"
                               placeholder="Uploader or owner name">
                    </div>
                    @if(($departments ?? collect())->isNotEmpty())
                    <div class="adv-field">
                        <label for="adv-dept">Department</label>
                        <select id="adv-dept" name="department_id">
                            <option value="">All departments</option>
                            @foreach($departments as $dept)
                                <option value="{{ $dept->id }}" {{ (string) request('department_id') === (string) $dept->id ? 'selected' : '' }}>
                                    {{ $dept->name }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    @endif
                    <div class="adv-field adv-field-span">
                        <label for="adv-folder">Folder</label>
                        <select id="adv-folder" name="folder_id">
                            <option value="">All folders</option>
                            @foreach($folders as $folder)
                                <option value="{{ $folder->id }}" {{ (string) request('folder_id') === (string) $folder->id ? 'selected' : '' }}>
                                    {{ $folder->name }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                </div>
            </section>

            <section class="adv-panel">
                <header class="adv-panel-head">
                    <span class="adv-panel-icon"><i class="bi bi-tags"></i></span>
                    <div>
                        <h2>Classification</h2>
                        <p>Category, tags &amp; status</p>
                    </div>
                </header>
                <div class="adv-panel-body adv-grid-2">
                    <div class="adv-field">
                        <label for="adv-category">Category</label>
                        <select id="adv-category" name="document_type">
                            <option value="">All categories</option>
                            @foreach(['Contract','Policy','Invoice','Report','Memo','HR Document','Legal','Finance','Other'] as $t)
                                <option value="{{ $t }}" {{ request('document_type', request('file_type', request('type'))) === $t ? 'selected' : '' }}>{{ $t }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="adv-field">
                        <label for="adv-tags">Tags</label>
                        <input type="text" id="adv-tags" name="tags"
                               value="{{ request('tags') }}"
                               placeholder="finance, contract">
                    </div>
                    <div class="adv-field">
                        <label for="adv-status">Approval status</label>
                        <select id="adv-status" name="approval_status">
                            <option value="">Any status</option>
                            @foreach(config('approval.statuses', []) as $key => $label)
                                <option value="{{ $key }}" {{ request('approval_status') === $key ? 'selected' : '' }}>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="adv-field">
                        <label for="adv-conf">Confidentiality</label>
                        <select id="adv-conf" name="confidentiality">
                            <option value="">Any</option>
                            @foreach(['public','internal','confidential'] as $c)
                                <option value="{{ $c }}" {{ request('confidentiality') === $c ? 'selected' : '' }}>{{ ucfirst($c) }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
            </section>

            <section class="adv-panel">
                <header class="adv-panel-head">
                    <span class="adv-panel-icon"><i class="bi bi-file-earmark"></i></span>
                    <div>
                        <h2>File &amp; date</h2>
                        <p>Format, version &amp; upload range</p>
                    </div>
                </header>
                <div class="adv-panel-body adv-grid-2">
                    <div class="adv-field">
                        <label for="adv-ext">File format</label>
                        <select id="adv-ext" name="extension">
                            <option value="">Any format</option>
                            @foreach(['pdf','doc','docx','xls','xlsx','ppt','pptx','jpg','jpeg','png','gif','txt','csv','zip'] as $ext)
                                <option value="{{ $ext }}" {{ request('extension') === $ext ? 'selected' : '' }}>{{ strtoupper($ext) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="adv-field">
                        <label for="adv-version">Version</label>
                        <input type="number" id="adv-version" name="version"
                               value="{{ request('version') }}" min="1" placeholder="e.g. 2">
                    </div>
                    <div class="adv-field">
                        <label for="adv-from">Date from</label>
                        <input type="date" id="adv-from" name="date_from" value="{{ request('date_from') }}">
                    </div>
                    <div class="adv-field">
                        <label for="adv-to">Date to</label>
                        <input type="date" id="adv-to" name="date_to" value="{{ request('date_to') }}">
                    </div>
                    <div class="adv-field">
                        <label for="adv-min">Min size (MB)</label>
                        <input type="number" id="adv-min" name="min_size"
                               value="{{ request('min_size') }}" min="0" step="0.1" placeholder="0">
                    </div>
                    <div class="adv-field">
                        <label for="adv-max">Max size (MB)</label>
                        <input type="number" id="adv-max" name="max_size"
                               value="{{ request('max_size') }}" min="0" step="0.1" placeholder="50">
                    </div>
                    <div class="adv-field adv-field-span">
                        <label for="adv-mime">MIME type <span class="adv-optional">optional</span></label>
                        <input type="text" id="adv-mime" name="mime_type"
                               value="{{ request('mime_type') }}"
                               placeholder="application/pdf">
                    </div>
                </div>
            </section>
        </div>

        <div class="adv-search-footer">
            <button type="submit" class="btn btn-primary">
                <i class="bi bi-search"></i> Search documents
            </button>
            <button type="button" class="btn btn-outline" id="save-search-btn">
                <i class="bi bi-bookmark-plus"></i> Save search
            </button>
            <a href="{{ route('search.advanced') }}" class="adv-link-muted">Reset filters</a>
        </div>
    </div>
</form>

@if($hasResults)
    <div class="search-results-header" style="margin-top:22px">
        <div class="search-results-count">
            Found <strong>{{ $results->total() }}</strong> result{{ $results->total() != 1 ? 's' : '' }}
        </div>
    </div>

    @include('partials.file-results-table', [
        'files'      => $results,
        'showFolder' => true,
        'showTags'   => true,
        'dateLabel'  => 'Date',
        'emptyTitle' => 'No results found',
        'emptySub'   => 'Try adjusting your search filters.',
        'emptyIcon'  => 'bi-funnel',
    ])

    @if($results->hasPages())
        <div class="mt-3">{{ $results->withQueryString()->links() }}</div>
    @endif
@endif
@endsection
