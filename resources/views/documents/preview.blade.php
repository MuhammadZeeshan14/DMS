@extends('layouts.app')
@section('title', $file->name)
@section('page-title', $file->name)

@section('content')
@if(session('success'))
<div class="alert alert-success">{{ session('success') }}</div>
@endif
@if(session('error'))
<div class="alert alert-danger">{{ session('error') }}</div>
@endif

<div class="breadcrumb" style="margin-bottom:6px">
    <a href="{{ route('dashboard') }}">Home</a>
   @foreach($breadcrumbs as $bc)
        <span class="bc-sep">›</span>

        @if(is_array($bc))
            <a href="{{ route('folder.show', $bc['id']) }}">
                {{ $bc['name'] }}
            </a>
        @else
            <span>{{ $bc }}</span>
        @endif
    @endforeach
    <span class="bc-sep">›</span>
    <span>{{ $file->name }}</span>
</div>

<div class="card" style="padding:24px">
    <div style="display:flex;justify-content:space-between;align-items:flex-start;flex-wrap:wrap;gap:12px;margin-bottom:20px">
        <div>
            <div style="font-size:20px;font-weight:700;color:#1e1b4b;margin-bottom:4px">{{ $file->name }}</div>
            <div style="font-size:13px;color:#6b7280">
                {{ $file->document_type }} &nbsp;·&nbsp;
                {{ number_format($file->file_size / 1024, 1) }} KB &nbsp;·&nbsp;
                v{{ $file->version }} &nbsp;·&nbsp;
                Uploaded {{ $file->created_at->format('d M Y') }}
            </div>
        </div>
        <div style="display:flex;gap:8px;flex-wrap:wrap">
            <a href="{{ route('files.download', $file->id) }}" class="btn btn-primary">⬇ Download</a>
            @if(auth()->user()->hasPermission('edit_files'))
            <a href="{{ route('files.edit', $file->id) }}" class="btn btn-outline">Edit</a>
            @endif
            <a href="{{ route('files.barcode.label', $file->id) }}" class="btn btn-outline">Label</a>
            @if(auth()->user()->hasPermission('edit_files') && !$file->getMeta('barcode_value'))
            <form action="{{ route('files.barcode.generate', $file->id) }}" method="POST" style="display:inline">
                @csrf
                <button type="submit" class="btn btn-outline">Generate barcode</button>
            </form>
            @endif
            @if(auth()->user()->hasPermission('manage_permissions'))
            <button type="button" class="btn btn-outline" data-action="share" data-file-id="{{ $file->id }}">Share</button>
            @endif
            @if(auth()->user()->hasPermission('edit_files'))
                @if($file->checked_out_by === auth()->id())
                <input type="file" id="checkin-file-input" class="d-none" accept=".pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.jpg,.jpeg,.png,.gif,.txt,.csv,.zip">
                <button type="button" class="btn btn-outline" data-action="checkin" data-file-id="{{ $file->id }}">📥 Check In</button>
                @elseif(!$file->checked_out_by)
                <button type="button" class="btn btn-outline" data-action="checkout" data-file-id="{{ $file->id }}">📤 Check Out</button>
                @else
                <span class="badge bg-warning text-dark">Checked out by another user</span>
                @endif
            @endif
        </div>
    </div>

    @php
        $approvalStatus = $file->approval_status ?? 'published';
        $approvalLabels = [
            'pending_dept'   => ['warning', 'Awaiting department approval', 'This file is not visible in folders until approved.'],
            'pending_system' => ['danger',  'Awaiting system administrator approval', 'Confidential/legal document — system admin must publish.'],
            'rejected'       => ['danger',  'Rejected', $file->rejection_reason ?? 'No reason provided.'],
            'published'      => ['success', 'Published', 'Visible to authorized users in your department.'],
        ];
        [$badgeClass, $approvalTitle, $approvalHint] = $approvalLabels[$approvalStatus] ?? ['secondary', ucfirst($approvalStatus), ''];
    @endphp
    @if($approvalStatus !== 'published')
    <div class="alert alert-{{ $badgeClass }} mb-3" style="font-size:14px">
        <strong>{{ $approvalTitle }}</strong> — {{ $approvalHint }}
        <a href="{{ route('approvals.index') }}" class="alert-link ms-1">View approvals</a>
    </div>
    @endif

    @include('partials.workflow-timeline')

    @if(!empty($previewUrl))
    <div class="doc-preview-panel mb-4" id="doc-preview-panel" data-preview-kind="{{ $previewKind ?? 'pdf' }}">
        <div class="doc-preview-toolbar">
            <span class="doc-preview-toolbar-label">
                <i class="bi bi-eye me-1"></i>Document Preview
            </span>
            <div class="doc-preview-zoom-controls">
                <button type="button" class="btn btn-sm btn-outline-secondary" id="preview-zoom-out" title="Zoom out">
                    <i class="bi bi-zoom-out"></i>
                </button>
                <span class="doc-preview-zoom-label" id="preview-zoom-label">100%</span>
                <button type="button" class="btn btn-sm btn-outline-secondary" id="preview-zoom-in" title="Zoom in">
                    <i class="bi bi-zoom-in"></i>
                </button>
                <button type="button" class="btn btn-sm btn-outline-secondary" id="preview-zoom-reset" title="Reset zoom">
                    <i class="bi bi-aspect-ratio"></i> Fit
                </button>
            </div>
        </div>
        <div class="doc-preview-viewport" id="doc-preview-viewport">
            <div class="doc-preview-stage" id="doc-preview-stage">
                @if(($previewKind ?? '') === 'image')
                    <img src="{{ $previewUrl }}" alt="{{ $file->name }}" class="doc-preview-image" id="doc-preview-content" draggable="false">
                @else
                    <iframe src="{{ $previewUrl }}" class="doc-preview-iframe" id="doc-preview-content" title="Document preview"></iframe>
                @endif
            </div>
        </div>
    </div>
    @push('scripts')
    <script>
    (function () {
        const panel = document.getElementById('doc-preview-panel');
        if (!panel) return;

        const stage = document.getElementById('doc-preview-stage');
        const label = document.getElementById('preview-zoom-label');
        const kind = panel.dataset.previewKind || 'pdf';
        const minZoom = 0.5;
        const maxZoom = 3;
        const step = 0.25;
        let zoom = 1;

        function applyZoom() {
            zoom = Math.round(zoom * 100) / 100;
            stage.style.transform = 'scale(' + zoom + ')';
            stage.style.transformOrigin = kind === 'image' ? 'top center' : 'top left';
            label.textContent = Math.round(zoom * 100) + '%';
        }

        document.getElementById('preview-zoom-in')?.addEventListener('click', function () {
            zoom = Math.min(maxZoom, zoom + step);
            applyZoom();
        });
        document.getElementById('preview-zoom-out')?.addEventListener('click', function () {
            zoom = Math.max(minZoom, zoom - step);
            applyZoom();
        });
        document.getElementById('preview-zoom-reset')?.addEventListener('click', function () {
            zoom = 1;
            applyZoom();
        });

        // Ctrl + wheel zoom inside the viewport
        document.getElementById('doc-preview-viewport')?.addEventListener('wheel', function (e) {
            if (!e.ctrlKey) return;
            e.preventDefault();
            zoom = e.deltaY < 0
                ? Math.min(maxZoom, zoom + step)
                : Math.max(minZoom, zoom - step);
            applyZoom();
        }, { passive: false });

        applyZoom();
    })();
    </script>
    @endpush
    @endif

    @if($file->getMeta('description'))
    <div style="background:#f9fafb;border-radius:8px;padding:14px;margin-bottom:16px;font-size:14px;color:#374151">
        {{ $file->getMeta('description') }}
    </div>
    @endif

    @php
        $aiSummary = $file->getMeta('ai_summary');
        $aiStatus  = $file->getMeta('ai_processing_status');
        $aiSkippedConfidential = $aiStatus === 'skipped_confidential';
        $hideOcr = $file->getMeta('confidentiality', 'internal') === 'confidential' && config('ai.skip_confidential', true);
        $aiSuggestedTags = $file->getMeta('ai_suggested_tags');
        $aiSuggestedType = $file->getMeta('ai_suggested_document_type');
        $canEdit = auth()->user()->hasPermission('edit_files');
    @endphp

    <div style="margin-bottom:16px">
        <div style="font-size:14px;font-weight:600;color:#1e1b4b;margin-bottom:8px">AI Summary</div>
        <div id="ai-summary-container">
            @if($aiSummary)
                <div style="background:#f0fdf4;border:1px solid #bbf7d0;border-radius:8px;padding:14px;font-size:14px;line-height:1.6;color:#166534">
                    {{ $aiSummary }}
                </div>
            @elseif($aiSkippedConfidential)
                <em style="font-size:13px;color:#9ca3af">AI processing skipped for confidential documents.</em>
            @elseif($aiStatus === 'processing')
                <em style="font-size:13px;color:#9ca3af">Generating summary…</em>
            @else
                <em style="font-size:13px;color:#9ca3af">No AI summary yet. Summaries are generated automatically after upload when text is available.</em>
            @endif
        </div>
        @if($file->getMeta('ai_summary_at'))
        <div style="font-size:11px;color:#9ca3af;margin-top:6px">
            Generated {{ \Carbon\Carbon::parse($file->getMeta('ai_summary_at'))->format('d M Y H:i') }}
            @if($file->getMeta('ai_summary_model'))
                · {{ $file->getMeta('ai_summary_model') }}
            @endif
        </div>
        @endif
    </div>

    @if(!$aiSkippedConfidential && ($aiSuggestedTags || $aiSuggestedType))
    <div style="margin-bottom:16px">
        <div style="font-size:14px;font-weight:600;color:#1e1b4b;margin-bottom:8px">AI Tag Suggestions</div>
        <div id="ai-tags-container" style="background:#fffbeb;border:1px solid #fde68a;border-radius:8px;padding:14px">
            @if($aiSuggestedType)
                <div style="font-size:13px;color:#92400e;margin-bottom:8px">
                    Suggested type: <strong>{{ $aiSuggestedType }}</strong>
                </div>
            @endif
            @if($aiSuggestedTags)
                <div style="font-size:13px;color:#92400e;margin-bottom:10px">
                    Suggested tags: <strong>{{ $aiSuggestedTags }}</strong>
                </div>
            @endif
            @if($canEdit)
                <div style="display:flex;gap:8px;flex-wrap:wrap">
                    <button type="button" class="btn btn-outline btn-sm" data-action="apply-ai-tags" data-file-id="{{ $file->id }}" data-apply-type="0">
                        Apply tags
                    </button>
                    @if($aiSuggestedType)
                    <button type="button" class="btn btn-outline btn-sm" data-action="apply-ai-tags" data-file-id="{{ $file->id }}" data-apply-type="1">
                        Apply tags + type
                    </button>
                    @endif
                </div>
            @else
                <em style="font-size:12px;color:#9ca3af">Suggestions only — edit permission required to apply.</em>
            @endif
        </div>
    </div>
    @endif

    @if($canEdit && !$aiSkippedConfidential && !$aiSummary && $file->getMeta('ocr_text'))
    <div style="margin-bottom:16px">
        <button type="button" class="btn btn-outline btn-sm" data-action="ai-reprocess" data-file-id="{{ $file->id }}">
            Re-run AI analysis
        </button>
    </div>
    @endif

    @php
        $ocrStatus = $file->getMeta('ocr_status');
        $ocrLabels = config('ocr.statuses', []);
        $ocrBadge = match ($ocrStatus) {
            'done' => 'success',
            'processing', 'pending' => 'info',
            'failed', 'skipped_no_tools' => 'danger',
            'skipped_no_text', 'unsupported' => 'warning',
            default => 'secondary',
        };
        $ocrLabel = $ocrStatus ? ($ocrLabels[$ocrStatus] ?? str_replace('_', ' ', ucfirst($ocrStatus))) : 'Not processed';
    @endphp
    <div style="margin-bottom:16px">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:8px">
            <div style="font-size:14px;font-weight:600;color:#1e1b4b">
                Extracted Text (OCR)
                <span class="badge bg-{{ $ocrBadge }} ms-1">{{ $ocrLabel }}</span>
            </div>
            @if($canEdit)
            <form action="{{ route('files.ocr.reprocess', $file) }}" method="POST" style="margin:0">
                @csrf
                <button type="submit" class="btn btn-outline btn-sm">
                    <i class="bi bi-arrow-repeat"></i> Re-run OCR
                </button>
            </form>
            @endif
        </div>
        @if($file->getMeta('ocr_engine') || $file->getMeta('ocr_processed_at'))
        <div class="small text-muted mb-2">
            @if($file->getMeta('ocr_engine'))
                Engine: <code>{{ $file->getMeta('ocr_engine') }}</code>
            @endif
            @if($file->getMeta('ocr_processed_at'))
                · Processed {{ \Carbon\Carbon::parse($file->getMeta('ocr_processed_at'))->diffForHumans() }}
            @endif
        </div>
        @endif
        @if($file->getMeta('ocr_error') && !in_array($ocrStatus, ['done'], true))
        <div class="alert alert-warning py-2 px-3 small mb-2">{{ $file->getMeta('ocr_error') }}</div>
        @endif
        <div id="ocr-result-container">
            @if($hideOcr)
                <em style="font-size:13px;color:#9ca3af">Extracted text is hidden for confidential documents.</em>
            @elseif($file->getMeta('ocr_text'))
                <div style="background:#f9fafb;border:1px solid #e5e7eb;border-radius:8px;padding:14px;font-family:monospace;font-size:12px;line-height:1.6;white-space:pre-wrap;max-height:300px;overflow-y:auto">{{ $file->getMeta('ocr_text') }}</div>
            @else
                <em style="font-size:13px;color:#9ca3af">No OCR text available.</em>
            @endif
        </div>
    </div>

    <div id="file-detail-api" data-file-id="{{ $file->id }}" style="display:none"></div>

    <div style="margin-bottom:16px">
        <div style="font-size:14px;font-weight:600;color:#1e1b4b;margin-bottom:8px">Version History</div>
        <div id="version-history-container" data-can-edit="{{ auth()->user()->hasPermission('edit_files') ? '1' : '0' }}">
            <em style="font-size:13px;color:#9ca3af">Loading versions…</em>
        </div>
    </div>

    <table style="width:100%;border-collapse:collapse;font-size:13px">
        <tr style="border-bottom:1px solid #f0f0f0">
            <td style="padding:8px 0;color:#6b7280;width:160px">Confidentiality</td>
            <td style="padding:8px 0;font-weight:500;color:#374151">{{ ucfirst($file->getMeta('confidentiality', 'internal')) }}</td>
        </tr>
        <tr style="border-bottom:1px solid #f0f0f0">
            <td style="padding:8px 0;color:#6b7280">Approval</td>
            <td style="padding:8px 0;font-weight:500;color:#374151">{{ str_replace('_', ' ', ucfirst($approvalStatus)) }}</td>
        </tr>
        <tr style="border-bottom:1px solid #f0f0f0">
            <td style="padding:8px 0;color:#6b7280">Virus scan</td>
            <td style="padding:8px 0;font-weight:500;color:#374151">
                {{ ucfirst($file->virus_scan_status ?? 'pending') }}
                @if($file->getMeta('virus_scan_engine'))
                    <span class="text-muted">({{ $file->getMeta('virus_scan_engine') }})</span>
                @endif
            </td>
        </tr>
        <tr style="border-bottom:1px solid #f0f0f0">
            <td style="padding:8px 0;color:#6b7280">OCR status</td>
            <td style="padding:8px 0;font-weight:500;color:#374151">
                {{ $ocrLabel }}
                @if($file->getMeta('ocr_engine'))
                    <span class="text-muted">({{ $file->getMeta('ocr_engine') }})</span>
                @endif
            </td>
        </tr>
        @if($file->getMeta('tags'))
        <tr style="border-bottom:1px solid #f0f0f0">
            <td style="padding:8px 0;color:#6b7280">Tags</td>
            <td style="padding:8px 0;color:#374151">{{ $file->getMeta('tags') }}</td>
        </tr>
        @endif
        <tr style="border-bottom:1px solid #f0f0f0">
            <td style="padding:8px 0;color:#6b7280;vertical-align:top">Barcode / QR</td>
            <td style="padding:8px 0;color:#374151">
                @php $bcCode = $file->getMeta('barcode_value') ?: $file->getMeta('file_id'); @endphp
                @if($bcCode)
                    <div style="margin-bottom:10px;font-family:ui-monospace,monospace;font-size:13px">{{ $bcCode }}</div>
                @else
                    <div style="margin-bottom:10px;color:#9ca3af;font-size:12px">No barcode value yet. Click Generate barcode or enter one on Edit.</div>
                @endif
                <div style="display:grid;grid-template-columns:minmax(160px,1fr) 120px;gap:16px;align-items:center;max-width:420px">
                    <div style="background:#f9fafb;border:1px solid #e5e7eb;border-radius:8px;padding:12px;text-align:center">
                        <img src="{{ route('files.barcode.image', $file) }}" alt="Barcode"
                             style="max-width:100%;height:56px;width:auto;display:block;margin:0 auto">
                        <div style="font-size:11px;color:#9ca3af;margin-top:8px">Code 128</div>
                    </div>
                    <div style="background:#f9fafb;border:1px solid #e5e7eb;border-radius:8px;padding:10px;text-align:center">
                        <img src="{{ route('files.qr.image', $file) }}" alt="QR"
                             width="88" height="88"
                             style="display:block;margin:0 auto;width:88px;height:88px">
                        <div style="font-size:11px;color:#9ca3af;margin-top:6px">QR link</div>
                    </div>
                </div>
                <div style="margin-top:10px;display:flex;gap:8px;flex-wrap:wrap">
                    <a href="{{ route('files.barcode.label', $file) }}" class="btn btn-outline btn-sm">Print label</a>
                    <a href="{{ route('files.barcode.download', $file) }}" class="btn btn-outline btn-sm">Download barcode</a>
                    <a href="{{ route('files.qr.download', $file) }}" class="btn btn-outline btn-sm">Download QR</a>
                </div>
            </td>
        </tr>
        @if($file->getMeta('reference_number'))
        <tr style="border-bottom:1px solid #f0f0f0">
            <td style="padding:8px 0;color:#6b7280">Reference No.</td>
            <td style="padding:8px 0;color:#374151">{{ $file->getMeta('reference_number') }}</td>
        </tr>
        @endif
        @if($file->getMeta('remarks'))
        <tr style="border-bottom:1px solid #f0f0f0">
            <td style="padding:8px 0;color:#6b7280">Remarks</td>
            <td style="padding:8px 0;color:#374151">{{ $file->getMeta('remarks') }}</td>
        </tr>
        @endif
        @if($file->getMeta('owner_name'))
        <tr style="border-bottom:1px solid #f0f0f0">
            <td style="padding:8px 0;color:#6b7280">Owner</td>
            <td style="padding:8px 0;color:#374151">{{ $file->getMeta('owner_name') }}</td>
        </tr>
        @endif
        @if($file->getMeta('file_id'))
        <tr style="border-bottom:1px solid #f0f0f0">
            <td style="padding:8px 0;color:#6b7280">File ID</td>
            <td style="padding:8px 0;color:#374151"><code>{{ $file->getMeta('file_id') }}</code></td>
        </tr>
        @endif
        @php
            $previewCustom = $file->relationLoaded('customFieldValues')
                ? $file->customFieldValues
                : $file->customFieldValues()->with('definition')->get();
        @endphp
        @foreach($previewCustom as $cfv)
            @php
                $label = $cfv->definition?->field_label ?? $cfv->field_key ?? 'Custom';
                $cval = $cfv->field_value ?? $cfv->value;
            @endphp
            @if($cval !== null && $cval !== '')
            <tr style="border-bottom:1px solid #f0f0f0">
                <td style="padding:8px 0;color:#6b7280">{{ $label }}</td>
                <td style="padding:8px 0;color:#374151">{{ $cval }}</td>
            </tr>
            @endif
        @endforeach
        @if($file->getMeta('expiry_date'))
        <tr>
            <td style="padding:8px 0;color:#6b7280">Expiry Date</td>
            <td style="padding:8px 0;color:#374151">{{ \Carbon\Carbon::parse($file->getMeta('expiry_date'))->format('d M Y') }}</td>
        </tr>
        @endif
    </table>
</div>
@endsection
