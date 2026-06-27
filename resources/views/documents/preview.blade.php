@extends('layouts.app')
@section('title', $file->name)
@section('page-title', $file->name)

@section('content')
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
        <div style="display:flex;gap:8px">
            <a href="{{ route('files.download', $file->id) }}" class="btn btn-primary">⬇ Download</a>
            <a href="{{ route('files.edit', $file->id) }}" class="btn btn-outline">✏️ Edit</a>
        </div>
    </div>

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

    <div style="margin-bottom:16px">
        <div style="font-size:14px;font-weight:600;color:#1e1b4b;margin-bottom:8px">Extracted Text (OCR)</div>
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

    <table style="width:100%;border-collapse:collapse;font-size:13px">
        <tr style="border-bottom:1px solid #f0f0f0">
            <td style="padding:8px 0;color:#6b7280;width:160px">Confidentiality</td>
            <td style="padding:8px 0;font-weight:500;color:#374151">{{ ucfirst($file->getMeta('confidentiality', 'internal')) }}</td>
        </tr>
        <tr style="border-bottom:1px solid #f0f0f0">
            <td style="padding:8px 0;color:#6b7280">Status</td>
            <td style="padding:8px 0;font-weight:500;color:#374151">{{ ucfirst($file->virus_scan_status ?? 'pending') }}</td>
        </tr>
        @if($file->getMeta('tags'))
        <tr style="border-bottom:1px solid #f0f0f0">
            <td style="padding:8px 0;color:#6b7280">Tags</td>
            <td style="padding:8px 0;color:#374151">{{ $file->getMeta('tags') }}</td>
        </tr>
        @endif
        @if($file->getMeta('expiry_date'))
        <tr>
            <td style="padding:8px 0;color:#6b7280">Expiry Date</td>
            <td style="padding:8px 0;color:#374151">{{ \Carbon\Carbon::parse($file->getMeta('expiry_date'))->format('d M Y') }}</td>
        </tr>
        @endif
    </table>
</div>
@endsection
