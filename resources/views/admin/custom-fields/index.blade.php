@extends('layouts.app')

@section('title', 'Custom Fields')
@section('page-title', 'Custom Fields')

@section('content')
<div class="breadcrumb" style="margin-bottom:14px">
    <a href="{{ route('dashboard') }}">Home</a>
    <span class="bc-sep">›</span>
    <a href="{{ route('admin.employees') }}">Admin</a>
    <span class="bc-sep">›</span>
    <span>Custom Fields</span>
</div>

@if(session('success'))
<div class="alert alert-success" style="margin-bottom:16px">{{ session('success') }}</div>
@endif
@if($errors->any())
<div class="alert alert-danger" style="margin-bottom:16px">
    <ul class="mb-0" style="padding-left:18px">
        @foreach($errors->all() as $err)
            <li>{{ $err }}</li>
        @endforeach
    </ul>
</div>
@endif

<div class="alert alert-info" style="margin-bottom:16px;font-size:13px;line-height:1.5">
    <strong>This page lists field templates only</strong> (e.g. “Invoice No.” for document type Invoice).<br>
    Uploaded PDFs and the values you typed on upload do <strong>not</strong> appear here — those show on each document’s <strong>preview</strong> page.
</div>

<div class="card" style="padding:20px;margin-bottom:20px">
    <h5 style="margin-bottom:6px">Add custom field template</h5>
    <p class="small text-muted mb-3">Create a field for a document type. It then appears on Upload / Edit when that type is selected.</p>

    <form method="POST" action="{{ route('admin.custom-fields.store') }}">
        @csrf
        <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:14px;margin-bottom:14px">
            <div>
                <label class="form-label">Document type</label>
                <input class="form-control" list="doc-type-list" name="document_type" value="{{ old('document_type', $documentType) }}" required placeholder="e.g. Invoice">
                <datalist id="doc-type-list">
                    @foreach($types as $t)
                        <option value="{{ $t }}">
                    @endforeach
                </datalist>
            </div>
            <div>
                <label class="form-label">Field label</label>
                <input class="form-control" name="field_label" value="{{ old('field_label') }}" required placeholder="e.g. Invoice No.">
            </div>
            <div>
                <label class="form-label">Field name (machine)</label>
                <input class="form-control" name="field_name" value="{{ old('field_name') }}" required placeholder="e.g. invoice_no">
                <div class="form-hint" style="font-size:11px;color:#9ca3af;margin-top:4px">Letters, numbers, underscore only</div>
            </div>
        </div>
        <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:14px;margin-bottom:14px">
            <div>
                <label class="form-label">Field type</label>
                <select class="form-control form-select" name="field_type" id="admin-cf-type" required>
                    @foreach($fieldTypes as $ft)
                        <option value="{{ $ft }}" @selected(old('field_type') === $ft)>{{ ucfirst($ft) }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="form-label">Sort order</label>
                <input class="form-control" type="number" name="sort_order" value="{{ old('sort_order', 0) }}" min="0">
            </div>
            <div>
                <label class="form-label">Options (dropdown only)</label>
                <textarea class="form-control" name="options_text" rows="2" placeholder="One per line or comma-separated">{{ old('options_text') }}</textarea>
            </div>
        </div>
        <div style="display:flex;gap:18px;align-items:center;flex-wrap:wrap;margin-bottom:14px">
            <label style="font-size:13px;display:flex;gap:6px;align-items:center">
                <input type="checkbox" name="is_required" value="1" @checked(old('is_required'))> Required
            </label>
            <label style="font-size:13px;display:flex;gap:6px;align-items:center">
                <input type="checkbox" name="is_searchable" value="1" @checked(old('is_searchable', true))> Searchable
            </label>
            <label style="font-size:13px;display:flex;gap:6px;align-items:center">
                <input type="checkbox" name="is_active" value="1" @checked(old('is_active', true))> Active
            </label>
        </div>
        <button type="submit" class="btn btn-primary">Add field</button>
    </form>
</div>

<div class="card" style="padding:20px">
    <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;margin-bottom:14px;flex-wrap:wrap">
        <h5 style="margin:0">
            Field templates
            <span class="text-muted" style="font-size:13px;font-weight:400">({{ $definitions->count() }} shown)</span>
        </h5>
        <form method="GET" action="{{ route('admin.custom-fields') }}" style="display:flex;gap:8px;align-items:center">
            <select class="form-control form-select" name="document_type" style="min-width:180px" onchange="this.form.submit()">
                <option value="">All types</option>
                @foreach($types as $t)
                    <option value="{{ $t }}" @selected($documentType === $t)>{{ $t }}</option>
                @endforeach
            </select>
        </form>
    </div>

    @if($definitions->isEmpty())
        <p class="text-muted small mb-0">
            No field templates yet
            @if($documentType)
                for <strong>{{ $documentType }}</strong> — switch filter to “All types” or add one above.
            @else
                — use the form above to create one (e.g. type <strong>Invoice</strong>, name <code>invoice_no</code>).
            @endif
        </p>
    @else
    <div style="overflow-x:auto">
        <table class="table table-sm align-middle mb-0" style="font-size:13px;width:100%;table-layout:fixed">
            <colgroup>
                <col style="width:12%">
                <col style="width:16%">
                <col style="width:14%">
                <col style="width:10%">
                <col style="width:16%">
                <col style="width:8%">
                <col style="width:24%">
            </colgroup>
            <thead>
                <tr style="border-bottom:1px solid #e5e7eb">
                    <th style="padding:10px 8px;text-align:left">Type</th>
                    <th style="padding:10px 8px;text-align:left">Label</th>
                    <th style="padding:10px 8px;text-align:left">Name</th>
                    <th style="padding:10px 8px;text-align:left">Control</th>
                    <th style="padding:10px 8px;text-align:left">Flags</th>
                    <th style="padding:10px 8px;text-align:left">Order</th>
                    <th style="padding:10px 8px;text-align:left">Actions</th>
                </tr>
            </thead>
            <tbody>
                @foreach($definitions as $def)
                <tr style="border-bottom:1px solid #f3f4f6">
                    <td style="padding:12px 8px;vertical-align:middle">{{ $def->document_type }}</td>
                    <td style="padding:12px 8px;vertical-align:middle;font-weight:500">{{ $def->field_label }}</td>
                    <td style="padding:12px 8px;vertical-align:middle"><code style="font-size:12px">{{ $def->field_name }}</code></td>
                    <td style="padding:12px 8px;vertical-align:middle">{{ $def->field_type }}</td>
                    <td style="padding:12px 8px;vertical-align:middle;color:#6b7280;font-size:12px">
                        @if($def->is_required) Req @endif
                        @if($def->is_searchable){{ $def->is_required ? '· ' : '' }}Search @endif
                        {{ ($def->is_required || $def->is_searchable) ? '· ' : '' }}{{ $def->is_active ? 'Active' : 'Off' }}
                    </td>
                    <td style="padding:12px 8px;vertical-align:middle">{{ $def->sort_order }}</td>
                    <td style="padding:12px 8px;vertical-align:middle">
                        <button type="button" class="btn btn-outline btn-sm"
                                onclick="document.getElementById('cf-edit-{{ $def->id }}').hidden = !document.getElementById('cf-edit-{{ $def->id }}').hidden">
                            Edit
                        </button>
                        <form method="POST" action="{{ route('admin.custom-fields.destroy', $def) }}" style="display:inline"
                              onsubmit="return confirm('Delete this custom field definition?')">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn btn-outline btn-sm" style="color:#dc2626;border-color:#fecaca">Delete</button>
                        </form>
                    </td>
                </tr>
                <tr id="cf-edit-{{ $def->id }}" hidden>
                    <td colspan="7" style="padding:0 8px 16px;background:#f9fafb;border-bottom:1px solid #e5e7eb">
                        <form method="POST" action="{{ route('admin.custom-fields.update', $def) }}" style="padding:14px">
                            @csrf
                            @method('PUT')
                            <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:12px;margin-bottom:12px">
                                <div>
                                    <label class="form-label">Document type</label>
                                    <input class="form-control" name="document_type" value="{{ $def->document_type }}" required>
                                </div>
                                <div>
                                    <label class="form-label">Label</label>
                                    <input class="form-control" name="field_label" value="{{ $def->field_label }}" required>
                                </div>
                                <div>
                                    <label class="form-label">Name</label>
                                    <input class="form-control" name="field_name" value="{{ $def->field_name }}" required>
                                </div>
                                <div>
                                    <label class="form-label">Type</label>
                                    <select class="form-control form-select" name="field_type">
                                        @foreach($fieldTypes as $ft)
                                            <option value="{{ $ft }}" @selected($def->field_type === $ft)>{{ ucfirst($ft) }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div>
                                    <label class="form-label">Sort</label>
                                    <input class="form-control" type="number" name="sort_order" value="{{ $def->sort_order }}">
                                </div>
                                <div>
                                    <label class="form-label">Dropdown options</label>
                                    <textarea class="form-control" name="options_text" rows="2">{{ is_array($def->options) ? implode("\n", $def->options) : '' }}</textarea>
                                </div>
                            </div>
                            <div style="display:flex;gap:16px;flex-wrap:wrap;margin-bottom:12px">
                                <label style="font-size:13px"><input type="checkbox" name="is_required" value="1" @checked($def->is_required)> Required</label>
                                <label style="font-size:13px"><input type="checkbox" name="is_searchable" value="1" @checked($def->is_searchable)> Searchable</label>
                                <label style="font-size:13px"><input type="checkbox" name="is_active" value="1" @checked($def->is_active)> Active</label>
                            </div>
                            <button type="submit" class="btn btn-primary btn-sm">Save</button>
                            <button type="button" class="btn btn-outline btn-sm"
                                    onclick="document.getElementById('cf-edit-{{ $def->id }}').hidden = true">Cancel</button>
                        </form>
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    @endif
</div>
@endsection
