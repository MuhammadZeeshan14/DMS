@extends('layouts.app')
@section('title', 'Archive')
@section('page-title', 'Archive')

@section('content')
{{-- UI-REDESIGN START: archive management view --}}
<x-ui.page-header title="Archive management" kicker="Document retention" description="Review archived documents, retention-due records, legal holds, and permanent disposition safeguards." icon="bi-archive-fill">
    @if(auth()->user()?->hasPermission('delete_files'))
        <form action="{{ route('archive.auto-archive') }}" method="POST">
            @csrf
            <button class="btn btn-primary" type="submit"><i class="bi bi-magic"></i> Auto-archive due</button>
        </form>
    @endif
</x-ui.page-header>

{{-- UI-REDESIGN START: retention governance summary --}}
<div class="report-kpi-grid archive-governance-grid">
    <div class="stat-card"><div class="stat-icon"><i class="bi bi-archive"></i></div><div><div class="stat-num">{{ number_format($summary['archived'] ?? 0) }}</div><div class="stat-label">Archived</div><div class="stat-sub">Reversible archive records</div></div></div>
    <div class="stat-card"><div class="stat-icon"><i class="bi bi-calendar-check"></i></div><div><div class="stat-num">{{ number_format($summary['retention_due'] ?? 0) }}</div><div class="stat-label">Retention due</div><div class="stat-sub">At or beyond retention date</div></div></div>
    <div class="stat-card"><div class="stat-icon"><i class="bi bi-calendar-x"></i></div><div><div class="stat-num">{{ number_format($summary['expired'] ?? 0) }}</div><div class="stat-label">Expired</div><div class="stat-sub">At or beyond expiry date</div></div></div>
    <div class="stat-card"><div class="stat-icon"><i class="bi bi-shield-lock"></i></div><div><div class="stat-num">{{ number_format($summary['legal_hold'] ?? 0) }}</div><div class="stat-label">Legal hold</div><div class="stat-sub">Protected from deletion</div></div></div>
</div>
{{-- UI-REDESIGN END --}}

{{-- UI-REDESIGN START: retention review queue --}}
<section class="card archive-panel">
    <div class="metadata-card-header">
        <div>
            <h2>Retention review</h2>
            <p>{{ $retentionFiles->total() }} active document{{ $retentionFiles->total() === 1 ? '' : 's' }} are due for retention or expiry review.</p>
        </div>
    </div>

    <div class="archive-list">
        @forelse($retentionFiles as $file)
            @php($metadata = $file->metadataMap())
            <article class="archive-item">
                <div class="archive-icon"><i class="bi bi-hourglass-split"></i></div>
                <div class="archive-content">
                    <h3><a href="{{ route('files.show', $file->id) }}">{{ $file->name }}</a></h3>
                    <p>
                        {{ $file->document_type ?? 'Document' }}
                        &middot; {{ $file->folder?->name ?? 'Unfiled' }}
                        &middot; uploaded by {{ $file->uploadedBy?->name ?? 'Unknown' }}
                    </p>
                    <div class="archive-meta archive-meta-grid">
                        @if($metadata->get('retention_date')) <span>Retention: {{ $metadata->get('retention_date') }}</span> @endif
                        @if($metadata->get('expiry_date')) <span>Expiry: {{ $metadata->get('expiry_date') }}</span> @endif
                        @if($metadata->get('legal_hold') === '1') <span class="badge badge-yellow"><i class="bi bi-shield-lock"></i> Legal hold</span> @endif
                    </div>
                </div>
                @can('archive', $file)
                    <div class="archive-actions">
                        @if($metadata->get('legal_hold') === '1')
                            <form action="{{ route('files.legal-hold.release', $file->id) }}" method="POST">
                                @csrf
                                <button class="btn btn-outline btn-sm" type="submit"><i class="bi bi-unlock"></i> Release hold</button>
                            </form>
                        @else
                            <form action="{{ route('files.legal-hold', $file->id) }}" method="POST">
                                @csrf
                                <input type="hidden" name="reason" value="Applied from retention review.">
                                <button class="btn btn-outline btn-sm" type="submit"><i class="bi bi-shield-lock"></i> Legal hold</button>
                            </form>
                            <form action="{{ route('files.archive', $file->id) }}" method="POST">
                                @csrf
                                <input type="hidden" name="reason" value="Archived from retention review.">
                                <button class="btn btn-primary btn-sm" type="submit"><i class="bi bi-archive"></i> Archive</button>
                            </form>
                        @endif
                    </div>
                @endcan
            </article>
        @empty
            <x-ui.empty-state icon="bi-calendar2-check" title="No retention exceptions" message="No active documents are currently past expiry or retention review dates." />
        @endforelse
    </div>

    <div class="notification-pagination">{{ $retentionFiles->links() }}</div>
</section>
{{-- UI-REDESIGN END --}}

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
                    <div class="archive-actions">
                        @if($metadata->get('legal_hold') === '1')
                            <span class="badge badge-yellow"><i class="bi bi-shield-lock"></i> Legal hold</span>
                            <form action="{{ route('files.legal-hold.release', $file->id) }}" method="POST">
                                @csrf
                                <button class="btn btn-outline btn-sm" type="submit"><i class="bi bi-unlock"></i> Release hold</button>
                            </form>
                        @else
                            <form action="{{ route('files.legal-hold', $file->id) }}" method="POST">
                                @csrf
                                <input type="hidden" name="reason" value="Applied from archive management.">
                                <button class="btn btn-outline btn-sm" type="submit"><i class="bi bi-shield-lock"></i> Legal hold</button>
                            </form>
                        @endif
                        <form action="{{ route('files.archive.restore', $file->id) }}" method="POST">
                            @csrf
                            <button class="btn btn-outline btn-sm" type="submit"><i class="bi bi-arrow-counterclockwise"></i> Restore</button>
                        </form>
                        @can('permanentDelete', $file)
                            <form action="{{ route('files.permanent-delete', $file->id) }}" method="POST" onsubmit="return confirm('Permanently delete this archived document? This cannot be undone.');">
                                @csrf
                                @method('DELETE')
                                <button class="btn btn-danger btn-sm" type="submit"><i class="bi bi-trash3"></i> Permanent delete</button>
                            </form>
                        @endcan
                    </div>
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
