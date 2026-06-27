@extends('layouts.app')
@section('title', 'Edit: ' . $file->name)
@section('page-title', 'Edit Document')

@section('content')
<div class="breadcrumb" style="margin-bottom:6px">
    <a href="{{ route('dashboard') }}">Home</a>
    <span class="bc-sep">›</span>
    <a href="{{ route('files.show', $file->id) }}">{{ $file->name }}</a>
    <span class="bc-sep">›</span>
    <span>Edit</span>
</div>

<div class="card" style="padding:24px;max-width:720px">
    <h2 style="font-size:16px;font-weight:600;margin-bottom:20px;color:#1e1b4b">Edit Document Metadata</h2>
    <form action="{{ route('files.update', $file->id) }}" method="POST">
        @csrf @method('PUT')

        <div class="form-group" style="margin-bottom:16px">
            <label style="display:block;font-size:13px;font-weight:500;color:#374151;margin-bottom:6px">Document Name</label>
            <input type="text" name="name" value="{{ old('name', $file->name) }}"
                   style="width:100%;padding:10px 14px;border:1px solid #d1d5db;border-radius:8px;font-size:14px;outline:none">
        </div>

        <div class="form-group" style="margin-bottom:16px">
            <label style="display:block;font-size:13px;font-weight:500;color:#374151;margin-bottom:6px">Document Type</label>
            <select name="document_type" style="width:100%;padding:10px 14px;border:1px solid #d1d5db;border-radius:8px;font-size:14px;outline:none">
                @foreach(['Contract','Policy','Invoice','Report','Memo','HR Document','Legal','Finance','Other'] as $type)
                    <option value="{{ $type }}" {{ $file->document_type === $type ? 'selected' : '' }}>{{ $type }}</option>
                @endforeach
            </select>
        </div>

        <div class="form-group" style="margin-bottom:16px">
            <label style="display:block;font-size:13px;font-weight:500;color:#374151;margin-bottom:6px">Description</label>
            <textarea name="description" rows="3"
                      style="width:100%;padding:10px 14px;border:1px solid #d1d5db;border-radius:8px;font-size:14px;outline:none;resize:vertical">{{ old('description', $file->description) }}</textarea>
        </div>

        <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;margin-bottom:16px">
            <div>
                <label style="display:block;font-size:13px;font-weight:500;color:#374151;margin-bottom:6px">Effective Date</label>
                <input type="date" name="effective_date" value="{{ old('effective_date', $file->effective_date) }}"
                       style="width:100%;padding:10px 14px;border:1px solid #d1d5db;border-radius:8px;font-size:14px;outline:none">
            </div>
            <div>
                <label style="display:block;font-size:13px;font-weight:500;color:#374151;margin-bottom:6px">Expiry Date</label>
                <input type="date" name="expiry_date" value="{{ old('expiry_date', $file->expiry_date) }}"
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
                    <option value="{{ $level }}" {{ ($file->confidentiality ?? 'internal') === $level ? 'selected' : '' }}>{{ ucfirst($level) }}</option>
                @endforeach
            </select>
        </div>

        <div style="display:flex;gap:10px">
            <button type="submit" class="btn btn-primary">💾 Save Changes</button>
            <a href="{{ route('files.show', $file->id) }}" class="btn btn-outline">Cancel</a>
        </div>
    </form>
</div>
@endsection
