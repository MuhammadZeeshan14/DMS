@extends('layouts.app')
@section('title', 'Workflow Inbox')
@section('page-title', 'Workflow Inbox')

@section('content')
{{-- UI-REDESIGN START: document approval inbox view --}}
<x-ui.page-header title="Workflow inbox" kicker="Document approvals" description="Review submitted documents and record approval decisions." icon="bi-inboxes-fill" />

<section class="card metadata-panel workflow-inbox-panel">
    <div class="metadata-card-header">
        <div>
            <h2>Pending approvals</h2>
            <p>{{ $approvals->count() }} document{{ $approvals->count() === 1 ? '' : 's' }} awaiting review.</p>
        </div>
        <a href="{{ route('documents.index') }}" class="btn btn-outline btn-sm"><i class="bi bi-folder2-open"></i> Browse documents</a>
    </div>

    @forelse($approvals as $approval)
        <article class="workflow-approval-card">
            <div class="workflow-approval-main">
                <div class="workflow-approval-icon"><i class="bi bi-file-earmark-check"></i></div>
                <div>
                    <h3><a href="{{ route('files.show', $approval->file_id) }}">{{ $approval->file?->name ?? 'Document' }}</a></h3>
                    <p>
                        {{ $approval->file?->document_type ?? 'Document' }}
                        &middot; {{ $approval->file?->folder?->name ?? 'Unfiled' }}
                        &middot; submitted by {{ $approval->requester?->name ?? 'Unknown' }}
                        {{ $approval->requested_at ? 'on '.$approval->requested_at->format('d M Y H:i') : '' }}
                    </p>
                    @if($approval->comments)
                        <div class="workflow-approval-comment">{{ $approval->comments }}</div>
                    @endif
                </div>
            </div>
            <div class="workflow-approval-actions">
                <form action="{{ route('approvals.approve', $approval->id) }}" method="POST">
                    @csrf
                    <input type="hidden" name="decision_notes" value="Approved from workflow inbox.">
                    <button class="btn btn-primary btn-sm" type="submit"><i class="bi bi-check2-circle"></i> Approve</button>
                </form>
                <form action="{{ route('approvals.reject', $approval->id) }}" method="POST">
                    @csrf
                    <input type="hidden" name="decision_notes" value="Rejected from workflow inbox.">
                    <button class="btn btn-outline btn-sm" type="submit"><i class="bi bi-x-circle"></i> Reject</button>
                </form>
            </div>
        </article>
    @empty
        <x-ui.empty-state icon="bi-check2-circle" title="No pending approvals" message="Everything submitted for review has already been decided." />
    @endforelse
</section>
{{-- UI-REDESIGN END --}}
@endsection
