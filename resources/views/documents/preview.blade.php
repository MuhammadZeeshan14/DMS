@extends('layouts.app')
@section('title', $file->name)
@section('page-title', $file->name)

@section('content')
{{-- UI-REDESIGN START: standardized document preview heading --}}
<x-ui.page-header :title="$file->name" kicker="Document preview" description="Review metadata, version status, permissions, and available document actions." icon="bi-file-earmark-text" />
{{-- UI-REDESIGN END --}}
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

    @if($file->description)
    <div style="background:#f9fafb;border-radius:8px;padding:14px;margin-bottom:16px;font-size:14px;color:#374151">
        {{ $file->description }}
    </div>
    @endif

    <table style="width:100%;border-collapse:collapse;font-size:13px">
        <tr style="border-bottom:1px solid #f0f0f0">
            <td style="padding:8px 0;color:#6b7280;width:160px">Confidentiality</td>
            <td style="padding:8px 0;font-weight:500;color:#374151">{{ ucfirst($file->confidentiality ?? 'internal') }}</td>
        </tr>
        <tr style="border-bottom:1px solid #f0f0f0">
            <td style="padding:8px 0;color:#6b7280">Status</td>
            <td style="padding:8px 0;font-weight:500;color:#374151">{{ ucfirst($file->virus_scan_status ?? 'pending') }}</td>
        </tr>
        @if($file->tags)
        <tr style="border-bottom:1px solid #f0f0f0">
            <td style="padding:8px 0;color:#6b7280">Tags</td>
            <td style="padding:8px 0;color:#374151">{{ $file->tags }}</td>
        </tr>
        @endif
        @if($file->expiry_date)
        <tr>
            <td style="padding:8px 0;color:#6b7280">Expiry Date</td>
            <td style="padding:8px 0;color:#374151">{{ \Carbon\Carbon::parse($file->expiry_date)->format('d M Y') }}</td>
        </tr>
        @endif
    </table>
</div>
@endsection
