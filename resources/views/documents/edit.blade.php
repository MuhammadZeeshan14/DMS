@extends('layouts.app')
@section('title', 'Edit: ' . $file->name)
@section('page-title', 'Edit Document')

@section('content')
{{-- UI-REDESIGN START: standardized metadata editor heading --}}
<x-ui.page-header :title="'Edit '.$file->name" kicker="Document metadata" description="Update classification, dates, tags, and descriptive information." icon="bi-pencil-square" />
{{-- UI-REDESIGN END --}}
<div class="breadcrumb" style="margin-bottom:6px">
    <a href="{{ route('dashboard') }}">Home</a>
    <span class="bc-sep">&rsaquo;</span>
    <a href="{{ route('files.show', $file->id) }}">{{ $file->name }}</a>
    <span class="bc-sep">&rsaquo;</span>
    <span>Edit</span>
</div>

{{-- UI-REDESIGN START: complete SRS metadata editor --}}
<div class="metadata-edit-grid">
    <div class="card metadata-editor-card">
        <div class="metadata-card-header">
            <div>
                <h2>Core document details</h2>
                <p>Keep the document identity, classification, lifecycle dates, and searchable descriptors current.</p>
            </div>
            <span class="badge badge-blue">v{{ $file->version }}</span>
        </div>

        <form action="{{ route('files.update', $file->id) }}" method="POST">
            @csrf @method('PUT')

            @if ($errors->any())
                <div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>
            @endif

            <div class="metadata-form-grid">
                <div class="form-group">
                    <label class="form-label" for="metadata-name">Document Name</label>
                    <input class="form-control" id="metadata-name" type="text" name="name" value="{{ old('name', $file->name) }}" required>
                </div>

                <div class="form-group">
                    <label class="form-label" for="metadata-document-type">Document Type</label>
                    <select class="form-control form-select" id="metadata-document-type" name="document_type">
                        @foreach(['Contract','Policy','Invoice','Report','Memo','HR Document','Legal','Finance','PDF','Word','Excel','PowerPoint','Image','Text','Other'] as $type)
                            <option value="{{ $type }}" {{ old('document_type', $file->document_type) === $type ? 'selected' : '' }}>{{ $type }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div class="metadata-section-label">Identifiers</div>
            <div class="metadata-form-grid">
                @foreach(['file_id','document_number','reference_number','barcode_value','qr_code_value'] as $key)
                    <div class="form-group">
                        <label class="form-label" for="metadata-{{ $key }}">{{ $metadataFields[$key]['label'] }}</label>
                        <input class="form-control" id="metadata-{{ $key }}" type="text" name="{{ $key }}" value="{{ old($key, $metadataValues->get($key)) }}">
                    </div>
                @endforeach
            </div>

            <div class="metadata-section-label">Ownership and taxonomy</div>
            <div class="metadata-form-grid">
                @foreach(['subject','department','category','subcategory','author','owner'] as $key)
                    <div class="form-group">
                        <label class="form-label" for="metadata-{{ $key }}">{{ $metadataFields[$key]['label'] }}</label>
                        <input class="form-control" id="metadata-{{ $key }}" type="text" name="{{ $key }}" value="{{ old($key, $metadataValues->get($key)) }}">
                    </div>
                @endforeach
            </div>

            <div class="metadata-section-label">State and lifecycle</div>
            <div class="metadata-form-grid">
                @foreach(['status','classification','confidentiality'] as $key)
                    <div class="form-group">
                        <label class="form-label" for="metadata-{{ $key }}">{{ $metadataFields[$key]['label'] }}</label>
                        <select class="form-control form-select" id="metadata-{{ $key }}" name="{{ $key }}">
                            <option value="">Not set</option>
                            @foreach($metadataFields[$key]['options'] as $option)
                                <option value="{{ $option }}" {{ old($key, $metadataValues->get($key)) === $option ? 'selected' : '' }}>{{ ucfirst($option) }}</option>
                            @endforeach
                        </select>
                    </div>
                @endforeach
                @foreach(['effective_date','expiry_date','retention_date'] as $key)
                    <div class="form-group">
                        <label class="form-label" for="metadata-{{ $key }}">{{ $metadataFields[$key]['label'] }}</label>
                        <input class="form-control" id="metadata-{{ $key }}" type="date" name="{{ $key }}" value="{{ old($key, $metadataValues->get($key)) }}">
                    </div>
                @endforeach
            </div>

            <div class="metadata-section-label">Search descriptors</div>
            <div class="metadata-form-grid">
                @foreach(['tags','keywords'] as $key)
                    <div class="form-group">
                        <label class="form-label" for="metadata-{{ $key }}">{{ $metadataFields[$key]['label'] }}</label>
                        <input class="form-control" id="metadata-{{ $key }}" type="text" name="{{ $key }}" value="{{ old($key, $metadataValues->get($key)) }}" placeholder="Comma-separated values">
                    </div>
                @endforeach
            </div>

            <div class="form-group">
                <label class="form-label" for="metadata-description">Description</label>
                <textarea class="form-control" id="metadata-description" name="description" rows="4">{{ old('description', $metadataValues->get('description')) }}</textarea>
            </div>

            <div class="form-group">
                <label class="form-label" for="metadata-remarks">Remarks</label>
                <textarea class="form-control" id="metadata-remarks" name="remarks" rows="3">{{ old('remarks', $metadataValues->get('remarks')) }}</textarea>
            </div>

            @if($customFields->isNotEmpty())
                <div class="metadata-section-label">Custom fields</div>
                <div class="metadata-form-grid">
                    @foreach($customFields as $field)
                        @php($fieldValue = old("custom_fields.$field->id", $customFieldValues->get($field->id)))
                        <div class="form-group {{ $field->field_type === 'textarea' ? 'metadata-span-2' : '' }}">
                            <label class="form-label" for="custom-field-{{ $field->id }}">
                                {{ $field->field_label }}
                                @if($field->is_required)<span class="req">*</span>@endif
                            </label>
                            @if($field->field_type === 'textarea')
                                <textarea class="form-control" id="custom-field-{{ $field->id }}" name="custom_fields[{{ $field->id }}]" rows="3" @required($field->is_required)>{{ $fieldValue }}</textarea>
                            @elseif($field->field_type === 'dropdown')
                                <select class="form-control form-select" id="custom-field-{{ $field->id }}" name="custom_fields[{{ $field->id }}]" @required($field->is_required)>
                                    <option value="">Select</option>
                                    @foreach($field->options ?? [] as $option)
                                        <option value="{{ $option }}" {{ $fieldValue === $option ? 'selected' : '' }}>{{ $option }}</option>
                                    @endforeach
                                </select>
                            @elseif($field->field_type === 'checkbox')
                                <select class="form-control form-select" id="custom-field-{{ $field->id }}" name="custom_fields[{{ $field->id }}]" @required($field->is_required)>
                                    <option value="">Not set</option>
                                    <option value="1" {{ (string) $fieldValue === '1' ? 'selected' : '' }}>Yes</option>
                                    <option value="0" {{ (string) $fieldValue === '0' ? 'selected' : '' }}>No</option>
                                </select>
                            @else
                                <input class="form-control" id="custom-field-{{ $field->id }}" type="{{ in_array($field->field_type, ['number','date','email','url'], true) ? $field->field_type : 'text' }}" name="custom_fields[{{ $field->id }}]" value="{{ $fieldValue }}" @required($field->is_required)>
                            @endif
                        </div>
                    @endforeach
                </div>
            @endif

            <div class="metadata-form-actions">
                <button type="submit" class="btn btn-primary"><i class="bi bi-save"></i> Save Changes</button>
                <a href="{{ route('files.show', $file->id) }}" class="btn btn-outline">Cancel</a>
            </div>
        </form>
    </div>

    <aside class="metadata-help-panel">
        <div class="metadata-section-label">Compatibility notes</div>
        <p>Field names and routes are unchanged. Blank SRS metadata values are removed from files_metadata, and saved changes are reindexed for search.</p>
        <div class="metadata-help-list">
            <span>Folder: {{ $file->folder?->name ?? 'Unfiled' }}</span>
            <span>Uploaded: {{ $file->created_at?->format('d M Y') }}</span>
            <span>Scan: {{ ucfirst($file->virus_scan_status ?? 'pending') }}</span>
        </div>
    </aside>
</div>
{{-- UI-REDESIGN END --}}
@endsection
