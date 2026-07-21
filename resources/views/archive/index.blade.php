@extends('layouts.app')
@section('title', 'Archive')
@section('page-title', 'Archive')

@section('content')
{{-- UI-REDESIGN START: archive management view --}}
<x-ui.page-header title="Archive management" kicker="Document retention" description="Review archived documents and restore them when they need to return to active workflows." icon="bi-archive-fill" />

<section class="card archive-panel">
    <div class="metadata-card-header">
        <div>
            <h2>Archived documents</h2>
            <p>{{ $files->total() }} document{{ $files->total() === 1 ? '' : 's' }} currently archived in your visible workspace.</p>
        </div>
        <a href="{{ route('documents.index') }}" class="btn btn-outline btn-sm"><i class="bi bi-folder2-open"></i> Browse documents</a>
    </div>

    <div class="archive-list">
        @forelse($files as $file)
            @php($metadata = $file->metadataMap())
            <article class="archive-item">
                <div class="archive-icon"><i class="bi bi-file-earmark-zip"></i></div>
                <div class="archive-content">
                    <h3><a href="{{ route('files.show', $file->id) }}">{{ $file->name }}</a></h3>
                    <p>
                        {{ $file->document_type ?? 'Document' }}
                        &middot; {{ $file->folder?->name ?? 'Unfiled' }}
                        &middot; uploaded by {{ $file->uploadedBy?->name ?? 'Unknown' }}
                    </p>
                    <div class="archive-meta">
                        Archived {{ $metadata->get('archived_at') ? \Carbon\Carbon::parse($metadata->get('archived_at'))->diffForHumans() : 'date unavailable' }}
                        @if($metadata->get('archive_reason')) &middot; {{ $metadata->get('archive_reason') }} @endif
                    </div>
                </div>
                @can('restoreArchive', $file)
                    <form action="{{ route('files.archive.restore', $file->id) }}" method="POST">
                        @csrf
                        <button class="btn btn-outline btn-sm" type="submit"><i class="bi bi-arrow-counterclockwise"></i> Restore</button>
                    </form>
                @endcan
            </article>
        @empty
            <x-ui.empty-state icon="bi-archive" title="No archived documents" message="Documents archived from preview or API actions will appear here." />
        @endforelse
    </div>

    <div class="notification-pagination">{{ $files->links() }}</div>
</section>
{{-- UI-REDESIGN END --}}
@endsection
