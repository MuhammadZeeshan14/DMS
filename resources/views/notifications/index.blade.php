@extends('layouts.app')
@section('title', 'Notifications')
@section('page-title', 'Notifications')

@section('content')
{{-- UI-REDESIGN START: notification center view --}}
<x-ui.page-header title="Notification center" kicker="Workspace" description="Review document updates, approval decisions, and access changes that need your attention." icon="bi-bell-fill">
    @if($unreadCount > 0)
        <form action="{{ route('notifications.read-all') }}" method="POST">
            @csrf
            <button class="btn btn-outline btn-sm" type="submit"><i class="bi bi-check2-all"></i> Mark all read</button>
        </form>
    @endif
</x-ui.page-header>

<section class="card notification-center-panel">
    <div class="metadata-card-header">
        <div>
            <h2>Recent notifications</h2>
            <p>{{ $unreadCount }} unread notification{{ $unreadCount === 1 ? '' : 's' }}.</p>
        </div>
    </div>

    @forelse($items as $notification)
        <article class="notification-item {{ $notification->read_at ? 'is-read' : 'is-unread' }}">
            <div class="notification-icon">
                <i class="bi bi-{{ match($notification->type) {
                    'approval_requested' => 'send-check',
                    'approval_decided' => 'check2-circle',
                    'document_shared' => 'people',
                    default => 'bell',
                } }}"></i>
            </div>
            <div class="notification-content">
                <div class="notification-title-row">
                    <h3>{{ $notification->title }}</h3>
                    @unless($notification->read_at)<span class="badge badge-blue">Unread</span>@endunless
                </div>
                @if($notification->body)<p>{{ $notification->body }}</p>@endif
                <div class="notification-meta">{{ $notification->created_at?->diffForHumans() }}</div>
            </div>
            <div class="notification-actions">
                @if($notification->action_url)
                    <a href="{{ $notification->action_url }}" class="btn btn-outline btn-sm">Open</a>
                @endif
                @unless($notification->read_at)
                    <form action="{{ route('notifications.read', $notification->id) }}" method="POST">
                        @csrf
                        <button class="btn btn-outline btn-sm" type="submit">Mark read</button>
                    </form>
                @endunless
            </div>
        </article>
    @empty
        <x-ui.empty-state icon="bi-bell" title="No notifications yet" message="Document updates and approval activity will appear here." />
    @endforelse

    <div class="notification-pagination">
        {{ $items->links() }}
    </div>
</section>
{{-- UI-REDESIGN END --}}
@endsection
