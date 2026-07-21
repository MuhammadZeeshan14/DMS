@extends('layouts.app')
@section('title', $file->name)
@section('page-title', $file->name)

@section('content')
{{-- UI-REDESIGN START: standardized document preview heading --}}
<x-ui.page-header :title="$file->name" kicker="Document preview" description="Review metadata, version status, permissions, and available document actions." icon="bi-file-earmark-text" />
{{-- UI-REDESIGN END --}}
<div class="breadcrumb" style="margin-bottom:6px">
    <a href="{{ route('dashboard') }}">Home</a>
    @foreach($breadcrumbs as $label => $target)
        <span class="bc-sep">&rsaquo;</span>
        @if($target !== '#')
            <a href="{{ $target }}">{{ is_string($label) ? $label : $target }}</a>
        @else
            <span>{{ is_string($label) ? $label : $target }}</span>
        @endif
    @endforeach
</div>

{{-- UI-REDESIGN START: complete SRS metadata preview --}}
@php
    $metadataValues = $file->metadataMap();
    $identityKeys = ['file_id','document_number','reference_number','barcode_value','qr_code_value'];
    $taxonomyKeys = ['subject','department','category','subcategory','author','owner'];
    $stateKeys = ['status','classification','confidentiality','effective_date','expiry_date','retention_date'];
    $descriptorKeys = ['tags','keywords','description','remarks'];
    $labels = \App\Services\FileMetadataService::FIELD_DEFINITIONS;
    $customValues = $file->customFieldValues
        ->mapWithKeys(fn ($value) => [($value->definition?->field_label ?? $value->field_key ?? 'Custom Field') => $value->display_value])
        ->filter();
@endphp

<div class="metadata-preview-grid">
    <section class="card metadata-summary-card">
        <div class="metadata-card-header">
            <div>
                <h2>{{ $file->name }}</h2>
                <p>
                    {{ $file->document_type ?? 'Document' }}
                    &middot; {{ $file->file_size_formatted }}
                    &middot; v{{ $file->version }}
                    &middot; Uploaded {{ $file->created_at?->format('d M Y') }}
                </p>
            </div>
            <span class="badge badge-{{ ($file->virus_scan_status ?? 'pending') === 'clean' ? 'green' : (($file->virus_scan_status ?? 'pending') === 'infected' ? 'red' : 'yellow') }}">
                {{ ucfirst($file->virus_scan_status ?? 'pending') }}
            </span>
        </div>

        @if($metadataValues->get('description'))
            <div class="metadata-description">{{ $metadataValues->get('description') }}</div>
        @endif

        <div class="metadata-action-row">
            <a href="{{ route('files.download', $file->id) }}" class="btn btn-primary"><i class="bi bi-download"></i> Download</a>
            <a href="{{ route('files.edit', $file->id) }}" class="btn btn-outline"><i class="bi bi-pencil-square"></i> Edit</a>
        </div>
    </section>

    <aside class="card metadata-status-card">
        <div class="metadata-section-label">Workflow state</div>
        <dl class="metadata-definition-list">
            <div><dt>Folder</dt><dd>{{ $file->folder?->name ?? 'Unfiled' }}</dd></div>
            <div><dt>Uploaded by</dt><dd>{{ $file->uploadedBy?->name ?? 'Unknown' }}</dd></div>
            <div><dt>Checked out</dt><dd>{{ $file->checked_out_by ? 'Yes' : 'No' }}</dd></div>
            <div><dt>Last accessed</dt><dd>{{ $metadataValues->get('last_accessed_at') ? \Carbon\Carbon::parse($metadataValues->get('last_accessed_at'))->format('d M Y H:i') : 'Not recorded' }}</dd></div>
        </dl>
    </aside>

    @foreach([
        'Identifiers' => $identityKeys,
        'Ownership and taxonomy' => $taxonomyKeys,
        'State and lifecycle' => $stateKeys,
        'Search descriptors' => $descriptorKeys,
    ] as $section => $keys)
        <section class="card metadata-panel">
            <div class="metadata-section-label">{{ $section }}</div>
            <dl class="metadata-definition-list">
                @foreach($keys as $key)
                    @php($value = $metadataValues->get($key))
                    <div>
                        <dt>{{ $labels[$key]['label'] }}</dt>
                        <dd>
                            @if($value)
                                @if(str_ends_with($key, '_date'))
                                    {{ \Carbon\Carbon::parse($value)->format('d M Y') }}
                                @else
                                    {{ $value }}
                                @endif
                            @else
                                <span class="metadata-empty-value">Not set</span>
                            @endif
                        </dd>
                    </div>
                @endforeach
            </dl>
        </section>
    @endforeach

    @if($customValues->isNotEmpty())
        <section class="card metadata-panel">
            <div class="metadata-section-label">Custom fields</div>
            <dl class="metadata-definition-list">
                @foreach($customValues as $label => $value)
                    <div>
                        <dt>{{ $label }}</dt>
                        <dd>{{ $value }}</dd>
                    </div>
                @endforeach
            </dl>
        </section>
    @endif
</div>
{{-- UI-REDESIGN END --}}
@endsection
