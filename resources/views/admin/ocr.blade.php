@extends('layouts.app')

@section('title', 'OCR Engine')
@section('page-title', 'OCR Engine')

@section('content')
@php
    $tools = $health['tools'];
    $ready = $health['ready'];
@endphp

<div class="breadcrumb" style="margin-bottom:14px">
    <a href="{{ route('dashboard') }}">Home</a>
    <span class="bc-sep">›</span>
    <a href="{{ route('admin.employees') }}">Admin</a>
    <span class="bc-sep">›</span>
    <span>OCR Engine</span>
</div>

<div class="alert {{ $ready ? 'alert-success' : 'alert-warning' }}" style="margin-bottom:20px">
    <strong>{{ $ready ? 'OCR ready' : 'OCR incomplete' }}</strong> — {{ $health['message'] }}
</div>

<div class="row g-3 mb-4">
    <div class="col-md-4">
        <div class="card" style="padding:18px">
            <div class="text-muted small mb-1">Default language</div>
            <div class="fw-semibold" style="font-size:18px">{{ $health['default_lang'] }}</div>
            <div class="text-muted small mt-2">Set <code>OCR_DEFAULT_LANG</code> in <code>.env</code></div>
        </div>
    </div>
    <div class="col-md-8">
        <div class="card" style="padding:18px">
            <h6 class="mb-3">How uploads are processed</h6>
            <ol class="small mb-0" style="padding-left:18px;color:#4b5563">
                <li>On upload, text is extracted synchronously when possible.</li>
                <li>Virus scan then re-runs metadata/OCR if queued.</li>
                <li>Search index is updated with OCR text (non-confidential).</li>
                <li>Operators can re-run OCR from the document preview page.</li>
            </ol>
        </div>
    </div>
</div>

<div class="card" style="padding:20px;margin-bottom:24px">
    <h5 style="margin-bottom:14px">Server tools</h5>
    <p class="small text-muted mb-3">Shows whether each tool is available on this server. Absolute filesystem paths are not displayed.</p>
    <table class="table table-sm align-middle mb-0">
        <thead>
            <tr>
                <th>Tool</th>
                <th>Status</th>
                <th>Detected via</th>
            </tr>
        </thead>
        <tbody>
            @foreach($tools as $name => $info)
            <tr>
                <td><code>{{ $name }}</code></td>
                <td>
                    @if($info['available'])
                        <span class="badge bg-success">Found</span>
                    @else
                        <span class="badge bg-danger">Missing</span>
                    @endif
                </td>
                <td class="small text-muted">
                    @if(($info['source'] ?? null) === 'env')
                        .env setting
                    @elseif(($info['source'] ?? null) === 'path')
                        System PATH
                    @else
                        —
                    @endif
                </td>
            </tr>
            @endforeach
        </tbody>
    </table>
</div>

<div class="card" style="padding:20px;margin-bottom:24px">
    <h5 style="margin-bottom:14px">Configure paths (.env) — per environment</h5>
    <p class="small text-muted">These values are <strong>not</strong> shipped in the app. Each server sets its own paths (or adds tools to PATH so you can leave them empty).</p>
    <pre class="small mb-2" style="background:#f9fafb;border:1px solid #e5e7eb;border-radius:8px;padding:14px;white-space:pre-wrap"># Prefer: install tools so `tesseract` / `pdftotext` work in shell PATH
# Then leave these empty.

# Only if PATH is not enough (example placeholders — use your server's real paths):
# OCR_TESSERACT_PATH="/usr/bin/tesseract"
# OCR_PDFTOTEXT_PATH="/usr/bin/pdftotext"
# OCR_PDFTOPPM_PATH="/usr/bin/pdftoppm"
# OCR_PDFINFO_PATH="/usr/bin/pdfinfo"
OCR_DEFAULT_LANG=eng</pre>
    <p class="small text-muted mb-0">Use forward slashes on Windows if you must set absolute paths. Restart the web server after changing <code>.env</code>, then run <code>php artisan config:clear</code>.</p>
</div>

<div class="card" style="padding:20px">
    <h5 style="margin-bottom:14px">OCR status values</h5>
    <div class="d-flex flex-wrap gap-2">
        @foreach($health['statuses'] as $key => $label)
            <span class="badge bg-secondary bg-opacity-10 text-dark border">{{ $key }} — {{ $label }}</span>
        @endforeach
    </div>
</div>
@endsection
