@extends('layouts.app')
@section('title', 'Edit: ' . $file->name)
@section('page-title', 'Edit Document')

@section('content')
@php
    $cfValuesByDef = $file->customFieldValues->keyBy('custom_field_definition_id');
    $cfValuesByKey = $file->customFieldValues->keyBy('field_key');
@endphp
<div class="breadcrumb" style="margin-bottom:6px">
    <a href="{{ route('dashboard') }}">Home</a>
    <span class="bc-sep">›</span>
    <a href="{{ route('files.show', $file->id) }}">{{ $file->name }}</a>
    <span class="bc-sep">›</span>
    <span>Edit</span>
</div>

<div class="card" style="padding:24px;max-width:720px">
    <h2 style="font-size:16px;font-weight:600;margin-bottom:20px;color:#1e1b4b">Edit Document Metadata</h2>

    @if($errors->any())
    <div class="alert alert-danger" style="margin-bottom:16px;font-size:13px">
        <ul class="mb-0" style="padding-left:18px">
            @foreach($errors->all() as $err)
                <li>{{ $err }}</li>
            @endforeach
        </ul>
    </div>
    @endif

    <form action="{{ route('files.update', $file->id) }}" method="POST" id="edit-metadata-form">
        @csrf @method('PUT')

        <div class="form-group" style="margin-bottom:16px">
            <label style="display:block;font-size:13px;font-weight:500;color:#374151;margin-bottom:6px">Document Name</label>
            <input type="text" name="name" value="{{ old('name', $file->name) }}"
                   style="width:100%;padding:10px 14px;border:1px solid #d1d5db;border-radius:8px;font-size:14px;outline:none">
        </div>

        <div class="form-group" style="margin-bottom:16px">
            <label style="display:block;font-size:13px;font-weight:500;color:#374151;margin-bottom:6px">Document Type</label>
            <select name="document_type" style="width:100%;padding:10px 14px;border:1px solid #d1d5db;border-radius:8px;font-size:14px;outline:none">
                @foreach(['Contract','Policy','Invoice','Report','Memo','HR Document','Legal','Finance','PDF','Word','Excel','PowerPoint','Image','Text','Other'] as $type)
                    <option value="{{ $type }}" {{ old('document_type', $file->document_type) === $type ? 'selected' : '' }}>{{ $type }}</option>
                @endforeach
            </select>
        </div>

        <div class="form-group" style="margin-bottom:16px">
            <label style="display:block;font-size:13px;font-weight:500;color:#374151;margin-bottom:6px">Description</label>
            <textarea name="description" rows="3"
                      style="width:100%;padding:10px 14px;border:1px solid #d1d5db;border-radius:8px;font-size:14px;outline:none;resize:vertical">{{ old('description', $file->getMeta('description')) }}</textarea>
        </div>

        <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;margin-bottom:16px">
            <div>
                <label style="display:block;font-size:13px;font-weight:500;color:#374151;margin-bottom:6px">Barcode / QR</label>
                <div style="display:flex;gap:8px">
                    <input type="text" name="barcode_value" id="barcode-value-input"
                           value="{{ old('barcode_value', $file->getMeta('barcode_value')) }}"
                           style="flex:1;padding:10px 14px;border:1px solid #d1d5db;border-radius:8px;font-size:14px;outline:none">
                    <button type="button" class="btn btn-outline btn-sm"
                            onclick="openBarcodeScanner({ targetInputId: 'barcode-value-input' })">📷 Scan</button>
                    <button type="button" class="btn btn-outline btn-sm" onclick="generateBarcodeValue()">＋ Generate</button>
                </div>
            </div>
            <div>
                <label style="display:block;font-size:13px;font-weight:500;color:#374151;margin-bottom:6px">Reference Number</label>
                <input type="text" name="reference_number"
                       value="{{ old('reference_number', $file->getMeta('reference_number')) }}"
                       style="width:100%;padding:10px 14px;border:1px solid #d1d5db;border-radius:8px;font-size:14px;outline:none">
            </div>
        </div>

        <div class="form-group" style="margin-bottom:16px">
            <label style="display:block;font-size:13px;font-weight:500;color:#374151;margin-bottom:6px">Remarks</label>
            <textarea name="remarks" rows="2"
                      style="width:100%;padding:10px 14px;border:1px solid #d1d5db;border-radius:8px;font-size:14px;outline:none;resize:vertical">{{ old('remarks', $file->getMeta('remarks')) }}</textarea>
        </div>

        <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;margin-bottom:16px">
            <div>
                <label style="display:block;font-size:13px;font-weight:500;color:#374151;margin-bottom:6px">Owner</label>
                <input type="text" name="owner_name" value="{{ old('owner_name', $file->getMeta('owner_name')) }}"
                       style="width:100%;padding:10px 14px;border:1px solid #d1d5db;border-radius:8px;font-size:14px;outline:none">
            </div>
            <div>
                <label style="display:block;font-size:13px;font-weight:500;color:#374151;margin-bottom:6px">File ID</label>
                <input type="text" name="file_id" value="{{ old('file_id', $file->getMeta('file_id')) }}"
                       style="width:100%;padding:10px 14px;border:1px solid #d1d5db;border-radius:8px;font-size:14px;outline:none">
            </div>
        </div>

        <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;margin-bottom:16px">
            <div>
                <label style="display:block;font-size:13px;font-weight:500;color:#374151;margin-bottom:6px">Effective Date</label>
                <input type="date" name="effective_date" value="{{ old('effective_date', $file->getMeta('effective_date')) }}"
                       style="width:100%;padding:10px 14px;border:1px solid #d1d5db;border-radius:8px;font-size:14px;outline:none">
            </div>
            <div>
                <label style="display:block;font-size:13px;font-weight:500;color:#374151;margin-bottom:6px">Expiry Date</label>
                <input type="date" name="expiry_date" value="{{ old('expiry_date', $file->getMeta('expiry_date')) }}"
                       style="width:100%;padding:10px 14px;border:1px solid #d1d5db;border-radius:8px;font-size:14px;outline:none">
            </div>
        </div>

        <div class="form-group" style="margin-bottom:16px">
            <label style="display:block;font-size:13px;font-weight:500;color:#374151;margin-bottom:6px">Tags (comma-separated)</label>
            <input type="text" name="tags" id="tags-input" value="{{ old('tags', $file->getMeta('tags')) }}" placeholder="e.g. finance, 2026, approved"
                   style="width:100%;padding:10px 14px;border:1px solid #d1d5db;border-radius:8px;font-size:14px;outline:none">
            @if($file->getMeta('ai_suggested_tags'))
            <div style="margin-top:10px;background:#fffbeb;border:1px solid #fde68a;border-radius:8px;padding:12px;font-size:13px;color:#92400e">
                AI suggests: <strong>{{ $file->getMeta('ai_suggested_tags') }}</strong>
                @if($file->getMeta('ai_suggested_document_type'))
                    · type: <strong>{{ $file->getMeta('ai_suggested_document_type') }}</strong>
                @endif
                <div style="margin-top:8px;display:flex;gap:8px">
                    <button type="button" class="btn btn-outline btn-sm" data-action="apply-ai-tags" data-file-id="{{ $file->id }}" data-apply-type="0">Apply to tags field</button>
                </div>
            </div>
            @endif
        </div>

        <div class="form-group" style="margin-bottom:24px">
            <label style="display:block;font-size:13px;font-weight:500;color:#374151;margin-bottom:6px">Confidentiality</label>
            <select name="confidentiality" style="width:100%;padding:10px 14px;border:1px solid #d1d5db;border-radius:8px;font-size:14px;outline:none">
                @foreach(['public','internal','confidential'] as $level)
                    <option value="{{ $level }}" {{ old('confidentiality', $file->getMeta('confidentiality', 'internal')) === $level ? 'selected' : '' }}>{{ ucfirst($level) }}</option>
                @endforeach
            </select>
        </div>

        @if($customFields->isNotEmpty())
        <div style="margin-bottom:24px;padding-top:8px;border-top:1px solid #e5e7eb">
            <div style="font-size:14px;font-weight:600;color:#1e1b4b;margin-bottom:14px">Custom Fields — {{ $file->document_type }}</div>
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px">
                @foreach($customFields as $cf)
                    @php
                        $existing = $cfValuesByDef->get($cf->id) ?? $cfValuesByKey->get($cf->field_name);
                        $val = old('custom_fields.'.$cf->id, $existing?->field_value ?? $existing?->value ?? '');
                    @endphp
                    <div class="form-group" @if(in_array($cf->field_type, ['textarea'], true)) style="grid-column:span 2" @endif>
                        <label style="display:block;font-size:13px;font-weight:500;color:#374151;margin-bottom:6px">
                            {{ $cf->field_label }}
                            @if($cf->is_required)<span style="color:#dc2626">*</span>@endif
                        </label>
                        @if($cf->field_type === 'dropdown')
                            <select name="custom_fields[{{ $cf->id }}]" style="width:100%;padding:10px 14px;border:1px solid #d1d5db;border-radius:8px;font-size:14px">
                                <option value="">—</option>
                                @foreach($cf->options ?? [] as $opt)
                                    <option value="{{ $opt }}" @selected($val == $opt)>{{ $opt }}</option>
                                @endforeach
                            </select>
                        @elseif($cf->field_type === 'textarea')
                            <textarea name="custom_fields[{{ $cf->id }}]" rows="3"
                                      style="width:100%;padding:10px 14px;border:1px solid #d1d5db;border-radius:8px;font-size:14px;resize:vertical">{{ $val }}</textarea>
                        @elseif($cf->field_type === 'checkbox')
                            <label style="font-size:13px;display:flex;gap:8px;align-items:center">
                                <input type="hidden" name="custom_fields[{{ $cf->id }}]" value="0">
                                <input type="checkbox" name="custom_fields[{{ $cf->id }}]" value="1" @checked($val == '1' || $val === true || $val === 'true')>
                                Yes
                            </label>
                        @else
                            <input type="{{ $cf->field_type === 'number' ? 'number' : ($cf->field_type === 'date' ? 'date' : ($cf->field_type === 'email' ? 'email' : ($cf->field_type === 'url' ? 'url' : 'text'))) }}"
                                   name="custom_fields[{{ $cf->id }}]" value="{{ $val }}"
                                   style="width:100%;padding:10px 14px;border:1px solid #d1d5db;border-radius:8px;font-size:14px;outline:none"
                                   @if($cf->is_required) required @endif>
                        @endif
                    </div>
                @endforeach
            </div>
        </div>
        @endif

        <div style="display:flex;gap:10px">
            <button type="submit" class="btn btn-primary">💾 Save Changes</button>
            <a href="{{ route('files.show', $file->id) }}" class="btn btn-outline">Cancel</a>
        </div>
    </form>
</div>
@endsection
