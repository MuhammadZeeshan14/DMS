@extends('layouts.guest')
@section('title', $link->file->name)

@section('content')
{{-- UI-REDESIGN START: external document sharing public view --}}
<div class="external-share-card">
    <div class="external-share-header">
        <div>
            <div class="page-kicker">Shared document</div>
            <h1>{{ $link->file->name }}</h1>
            <p>
                Shared by {{ $link->creator?->name ?? 'DMS Pro' }}
                @if($link->expires_at) &middot; expires {{ $link->expires_at->format('d M Y H:i') }} @endif
            </p>
        </div>
        <span class="badge badge-{{ $link->allow_download ? 'green' : 'yellow' }}">
            {{ $link->allow_download ? 'Download allowed' : 'View only' }}
        </span>
    </div>

    <div class="external-share-preview">
        @php
            $isPdf = str_contains(strtolower($link->file->file_type ?? ''), 'pdf') || str_ends_with(strtolower($link->file->name), '.pdf');
            $isImage = str_starts_with(strtolower($link->file->file_type ?? ''), 'image/');
        @endphp
        @if($isPdf || $isImage)
            <iframe src="{{ route('external-links.stream', $token) }}" title="Preview of {{ $link->file->name }}"></iframe>
        @else
            <div class="document-preview-fallback">
                <i class="bi bi-file-earmark-lock"></i>
                <h3>Preview unavailable</h3>
                <p>This file type must be opened in its native application.</p>
            </div>
        @endif
    </div>

    <div class="external-share-actions">
        @if($link->allow_download)
            <a class="btn btn-primary" href="{{ route('external-links.download', $token) }}">
                <i class="bi bi-download me-1"></i>Download
            </a>
        @else
            <span class="text-muted small">The sender disabled downloads for this link.</span>
        @endif
    </div>
</div>
{{-- UI-REDESIGN END --}}
@endsection
