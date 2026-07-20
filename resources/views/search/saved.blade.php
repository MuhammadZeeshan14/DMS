@extends('layouts.app')
@section('title', 'Saved Searches')
@section('page-title', 'Saved Searches')

@section('content')
{{-- UI-REDESIGN START: standardized saved-search heading --}}
<x-ui.page-header title="Saved searches" kicker="Discovery" description="Run and manage the searches you use most often." icon="bi-bookmark-star" />
{{-- UI-REDESIGN END --}}
<div class="breadcrumb" style="margin-bottom:6px">
    <a href="{{ route('dashboard') }}">Home</a>
    <span class="bc-sep">›</span>
    <a href="{{ route('search.basic') }}">Search</a>
    <span class="bc-sep">›</span>
    <span>Saved</span>
</div>

@if($savedSearches->isEmpty())
    <div class="empty-state">
        <div class="empty-state-icon">🔖</div>
        <div class="empty-state-title">No saved searches</div>
        <div class="empty-state-sub">Save a search from the search results page to find it here.</div>
        <a href="{{ route('search.basic') }}" class="btn btn-primary">Go to Search</a>
    </div>
@else
    <div class="folder-list-card">
        @foreach($savedSearches as $saved)
        <div class="folder-list-row">
            <div class="folder-list-left">
                <span class="folder-list-icon">🔖</span>
                <div>
                    <div class="folder-list-name">{{ $saved->name }}</div>
                    <div class="folder-list-meta">
                        Query: {{ $saved->query }} &nbsp;·&nbsp;
                        Saved {{ $saved->created_at->diffForHumans() }}
                        @if($saved->is_shared) &nbsp;·&nbsp; Shared @endif
                    </div>
                </div>
            </div>
            <div class="folder-list-actions">
                <a href="{{ route('search.basic') }}?q={{ urlencode($saved->query) }}" class="action-btn" title="Run">▶</a>
                <form action="{{ route('search.saved.destroy', $saved->id) }}" method="POST"
                      onsubmit="return confirm('Delete this saved search?')">
                    @csrf @method('DELETE')
                    <button type="submit" class="action-btn action-btn-danger" title="Delete">🗑</button>
                </form>
            </div>
        </div>
        @endforeach
    </div>
@endif
@endsection
