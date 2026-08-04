@extends('layouts.app')
@section('title', 'Help Center')
@section('page-title', 'Help Center')

@section('content')
{{-- UI-REDESIGN START: help center page --}}
<x-ui.page-header
    title="Help center"
    kicker="DMS Pro guide"
    description="A practical guide to the document workflows available in your workspace."
    icon="bi-question-circle-fill"
/>

<div class="help-grid">
    <section class="card help-quickstart">
        <div class="card-body p-4">
            <div class="d-flex align-items-start justify-content-between gap-3 mb-3">
                <div>
                    <h5 class="fw-bold mb-1">Your available actions</h5>
                    <p class="text-muted small mb-0">This checklist reflects your current permissions.</p>
                </div>
                <i class="bi bi-person-check fs-3 text-primary"></i>
            </div>
            <div class="help-action-list">
                @foreach([
                    'upload_documents' => ['Upload documents', 'bi-cloud-upload'],
                    'manage_folders' => ['Manage folders/categories', 'bi-folder-plus'],
                    'edit_metadata' => ['Edit metadata', 'bi-pencil-square'],
                    'approve_documents' => ['Approve documents', 'bi-check2-square'],
                    'view_reports' => ['View reports', 'bi-bar-chart'],
                    'administer_system' => ['Administer system', 'bi-shield-lock'],
                ] as $key => [$label, $icon])
                    <div class="help-action {{ $availableActions[$key] ? 'is-available' : '' }}">
                        <i class="bi {{ $icon }}"></i>
                        <span>{{ $label }}</span>
                        <strong>{{ $availableActions[$key] ? 'Available' : 'Not assigned' }}</strong>
                    </div>
                @endforeach
            </div>
        </div>
    </section>

    <section class="card help-support">
        <div class="card-body p-4">
            <h5 class="fw-bold mb-1">Need a fast path?</h5>
            <p class="text-muted small">Use these shortcuts for common jobs.</p>
            <div class="d-flex flex-wrap gap-2">
                <a class="btn btn-primary btn-sm" href="{{ route('documents.index') }}"><i class="bi bi-folder2-open me-1"></i>Open library</a>
                <a class="btn btn-outline btn-sm" href="{{ route('documents.index') }}"><i class="bi bi-search me-1"></i>Search documents</a>
                @if(auth()->user()->hasPermission('upload_files'))
                    <button class="btn btn-outline btn-sm" onclick="openUploadModal()"><i class="bi bi-cloud-upload me-1"></i>Upload</button>
                @endif
                @if(auth()->user()->hasPermission('approve_files') || auth()->user()->isAdmin())
                    <a class="btn btn-outline btn-sm" href="{{ route('workflow.inbox') }}"><i class="bi bi-inboxes me-1"></i>Workflow inbox</a>
                @endif
            </div>
        </div>
    </section>
</div>

<div class="help-section-grid mt-4">
    @foreach($sections as $section)
        <article class="help-card">
            <div class="help-card-icon"><i class="bi {{ $section['icon'] }}"></i></div>
            <div>
                <h3>{{ $section['title'] }}</h3>
                <ol>
                    @foreach($section['steps'] as $step)
                        <li>{{ $step }}</li>
                    @endforeach
                </ol>
            </div>
        </article>
    @endforeach
</div>
{{-- UI-REDESIGN END --}}
@endsection
