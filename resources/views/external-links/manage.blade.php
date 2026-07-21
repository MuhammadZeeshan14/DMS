@extends('layouts.app')
@section('title', 'External Links')
@section('page-title', 'External Links')

@section('content')
{{-- UI-REDESIGN START: external document sharing management page --}}
<x-ui.page-header title="External links" kicker="Document sharing" description="Review temporary external document links, usage limits, expiry, and revoke access when needed." icon="bi-link-45deg" />

<div class="card border-0 shadow-sm">
    <div class="card-body p-0">
        @if($links->isEmpty())
            <div class="dms-empty-state m-3">
                <i class="bi bi-link-45deg display-5 text-muted mb-3 d-block"></i>
                <h5 class="fw-bold">No external links yet</h5>
                <p class="text-muted mb-0">Create external links from a document preview using the External link panel.</p>
            </div>
        @else
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th class="ps-3">Document</th>
                            <th>Expires</th>
                            <th>Usage</th>
                            <th>Download</th>
                            <th>Status</th>
                            <th class="text-end pe-3">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($links as $link)
                            <tr>
                                <td class="ps-3">
                                    <strong>{{ $link->file?->name ?? 'Deleted document' }}</strong>
                                    <small class="d-block text-muted">Created by {{ $link->creator?->name ?? 'Unknown' }}</small>
                                </td>
                                <td class="text-muted small">{{ $link->expires_at ? $link->expires_at->format('d M Y H:i') : 'No expiry' }}</td>
                                <td><span class="badge bg-secondary bg-opacity-10 text-secondary">{{ $link->access_count }}{{ $link->max_uses ? ' / '.$link->max_uses : '' }}</span></td>
                                <td>{{ $link->allow_download ? 'Allowed' : 'Blocked' }}</td>
                                <td>
                                    @if($link->revoked_at)
                                        <span class="badge badge-red">Revoked</span>
                                    @elseif(!$link->isUsable())
                                        <span class="badge badge-yellow">Expired</span>
                                    @else
                                        <span class="badge badge-green">Active</span>
                                    @endif
                                </td>
                                <td class="text-end pe-3">
                                    @if(!$link->revoked_at)
                                        <form action="{{ route('external-links.revoke', $link) }}" method="POST">
                                            @csrf
                                            @method('DELETE')
                                            <button class="btn btn-sm btn-outline-danger" type="submit" onclick="return confirm('Revoke this external link?')">Revoke</button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="p-3">{{ $links->links() }}</div>
        @endif
    </div>
</div>
{{-- UI-REDESIGN END --}}
@endsection
