@extends('layouts.app')
@section('title', $file->name)
@section('page-title', $file->name)

@section('content')
{{-- UI-REDESIGN START: standardized document preview heading --}}
<x-ui.page-header :title="$file->name" kicker="Document preview" description="Review metadata, version status, permissions, and available document actions." icon="bi-file-earmark-text" />
{{-- UI-REDESIGN END --}}
<div class="breadcrumb" style="margin-bottom:6px">
    <a href="{{ route('dashboard') }}">Home</a>
    @foreach($breadcrumbs as $label => $target)
        <span class="bc-sep">&rsaquo;</span>
        @if($target !== '#')
            <a href="{{ $target }}">{{ is_string($label) ? $label : $target }}</a>
        @else
            <span>{{ is_string($label) ? $label : $target }}</span>
        @endif
    @endforeach
</div>

{{-- UI-REDESIGN START: complete SRS metadata preview --}}
@php
    $metadataValues = $file->metadataMap();
    $identityKeys = ['file_id','document_number','reference_number','barcode_value','qr_code_value'];
    $taxonomyKeys = ['subject','department','category','subcategory','author','owner'];
    $stateKeys = ['status','classification','confidentiality','effective_date','expiry_date','retention_date'];
    $descriptorKeys = ['tags','keywords','description','remarks'];
    $labels = \App\Services\FileMetadataService::FIELD_DEFINITIONS;
    $customValues = $file->customFieldValues
        ->mapWithKeys(fn ($value) => [($value->definition?->field_label ?? $value->field_key ?? 'Custom Field') => $value->display_value])
        ->filter();
    $versions = $file->getVersionHistory();
    $latestVersion = $versions->sortByDesc('version')->first();
    // UI-REDESIGN START: document approval workflow state
    $approvalHistory = $file->approvals->sortByDesc('requested_at');
    $pendingApproval = $approvalHistory->firstWhere('status', 'pending');
    $latestApproval = $approvalHistory->first();
    $canSubmitApproval = auth()->user()->can('submitApproval', $file);
    $canApproveDocument = $pendingApproval && auth()->user()->can('approve', $file);
    $isArchived = $metadataValues->get('status') === 'archived';
    // UI-REDESIGN START: document viewer tools state
    $isPdf = str_contains(strtolower($file->file_type ?? ''), 'pdf') || str_ends_with(strtolower($file->name), '.pdf');
    $isImage = str_starts_with(strtolower($file->file_type ?? ''), 'image/');
    $viewerUrl = route('files.preview-stream', $file->id);
    $comments = $file->comments->sortByDesc('created_at');
    // UI-REDESIGN END
    // UI-REDESIGN END
@endphp

<div class="metadata-preview-grid">
    {{-- UI-REDESIGN START: document viewer tools and comments --}}
    <section class="card metadata-panel document-viewer-panel">
        <div class="metadata-card-header">
            <div>
                <h2>Document viewer</h2>
                <p>Preview, print, rotate, zoom, jump pages, and add review notes without leaving this document.</p>
            </div>
            <div class="document-viewer-toolbar" aria-label="Document viewer tools">
                <button type="button" class="btn btn-outline btn-sm" data-viewer-action="zoom-out" aria-label="Zoom out"><i class="bi bi-zoom-out"></i></button>
                <button type="button" class="btn btn-outline btn-sm" data-viewer-action="zoom-in" aria-label="Zoom in"><i class="bi bi-zoom-in"></i></button>
                <button type="button" class="btn btn-outline btn-sm" data-viewer-action="rotate" aria-label="Rotate preview"><i class="bi bi-arrow-clockwise"></i></button>
                <button type="button" class="btn btn-outline btn-sm" data-viewer-action="print" aria-label="Print document"><i class="bi bi-printer"></i></button>
            </div>
        </div>
        @if($isPdf)
            <div class="document-page-jump">
                <label class="form-label small mb-0" for="viewer-page-number">Page</label>
                <input class="form-control form-control-sm" id="viewer-page-number" type="number" min="1" value="1">
                <button class="btn btn-outline btn-sm" type="button" data-viewer-action="page">Go</button>
            </div>
        @endif
        <div class="document-viewer-frame" id="document-viewer-frame" data-viewer-url="{{ $viewerUrl }}" data-viewer-kind="{{ $isImage ? 'image' : ($isPdf ? 'pdf' : 'file') }}">
            @if($isImage)
                <img id="document-preview-media" src="{{ $viewerUrl }}" alt="Preview of {{ $file->name }}">
            @elseif($isPdf)
                <iframe id="document-preview-media" src="{{ $viewerUrl }}#page=1" title="Preview of {{ $file->name }}"></iframe>
            @else
                <div class="document-preview-fallback">
                    <i class="bi bi-file-earmark-arrow-down"></i>
                    <h3>Preview is not available for this file type</h3>
                    <p>Download the document to open it in its native application.</p>
                    <a href="{{ route('files.download', $file->id) }}" class="btn btn-primary btn-sm"><i class="bi bi-download me-1"></i>Download</a>
                </div>
            @endif
        </div>
    </section>

    <aside class="card metadata-panel document-comments-panel">
        <div class="metadata-card-header">
            <div>
                <h2>Comments & highlights</h2>
                <p>{{ $comments->count() }} note{{ $comments->count() === 1 ? '' : 's' }} on this document.</p>
            </div>
            <span class="badge badge-blue">Review notes</span>
        </div>
        <form class="document-comment-form" action="{{ route('files.comments.store', $file->id) }}" method="POST">
            @csrf
            <div class="row g-2">
                <div class="col-sm-5">
                    <label class="form-label small" for="comment-type">Type</label>
                    <select class="form-select form-select-sm" id="comment-type" name="type">
                        <option value="comment">Comment</option>
                        <option value="highlight">Highlight</option>
                    </select>
                </div>
                <div class="col-sm-3">
                    <label class="form-label small" for="comment-page">Page</label>
                    <input class="form-control form-control-sm" id="comment-page" name="page_number" type="number" min="1">
                </div>
                <div class="col-12">
                    <label class="form-label small" for="comment-selected-text">Highlighted text</label>
                    <input class="form-control form-control-sm" id="comment-selected-text" name="selected_text" maxlength="1000" placeholder="Optional quote or selected text">
                </div>
                <div class="col-12">
                    <label class="form-label small" for="comment-body">Note</label>
                    <textarea class="form-control" id="comment-body" name="body" rows="3" required maxlength="2000" placeholder="Add a review note, instruction, or highlight reason"></textarea>
                </div>
            </div>
            <button class="btn btn-primary btn-sm mt-2" type="submit"><i class="bi bi-chat-left-text me-1"></i>Add note</button>
        </form>
        <div class="document-comment-list">
            @forelse($comments as $comment)
                <article class="document-comment-item {{ $comment->type === 'highlight' ? 'is-highlight' : '' }}">
                    <div>
                        <strong>{{ $comment->employee?->name ?? 'Unknown user' }}</strong>
                        <span>{{ ucfirst($comment->type) }}{{ $comment->page_number ? ' · page '.$comment->page_number : '' }} · {{ $comment->created_at?->diffForHumans() }}</span>
                    </div>
                    @if($comment->selected_text)
                        <blockquote>{{ $comment->selected_text }}</blockquote>
                    @endif
                    <p>{{ $comment->body }}</p>
                    @if($comment->employee_id === auth()->id() || auth()->user()->isAdmin())
                        <form action="{{ route('files.comments.destroy', $comment->id) }}" method="POST">
                            @csrf
                            @method('DELETE')
                            <button class="btn btn-outline-danger btn-sm" type="submit" onclick="return confirm('Remove this comment?')">Remove</button>
                        </form>
                    @endif
                </article>
            @empty
                <x-ui.empty-state icon="bi-chat-left-text" title="No comments yet" message="Add a comment or highlight to capture review context." />
            @endforelse
        </div>
    </aside>
    {{-- UI-REDESIGN END --}}

    <section class="card metadata-summary-card">
        <div class="metadata-card-header">
            <div>
                <h2>{{ $file->name }}</h2>
                <p>
                    {{ $file->document_type ?? 'Document' }}
                    &middot; {{ $file->file_size_formatted }}
                    &middot; v{{ $file->version }}
                    &middot; Uploaded {{ $file->created_at?->format('d M Y') }}
                </p>
            </div>
            <span class="badge badge-{{ ($file->virus_scan_status ?? 'pending') === 'clean' ? 'green' : (($file->virus_scan_status ?? 'pending') === 'infected' ? 'red' : 'yellow') }}">
                {{ ucfirst($file->virus_scan_status ?? 'pending') }}
            </span>
        </div>

        @if($metadataValues->get('description'))
            <div class="metadata-description">{{ $metadataValues->get('description') }}</div>
        @endif

        <div class="metadata-action-row">
            <a href="{{ route('files.download', $file->id) }}" class="btn btn-primary"><i class="bi bi-download"></i> Download</a>
            <a href="{{ route('files.edit', $file->id) }}" class="btn btn-outline"><i class="bi bi-pencil-square"></i> Edit</a>
            {{-- UI-REDESIGN START: document favorite action --}}
            @if($file->isFavoriteFor(auth()->id()))
                <form action="{{ route('files.favorite.destroy', $file->id) }}" method="POST">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-outline"><i class="bi bi-star-fill text-warning"></i> Favorited</button>
                </form>
            @else
                <form action="{{ route('files.favorite', $file->id) }}" method="POST">
                    @csrf
                    <button type="submit" class="btn btn-outline"><i class="bi bi-star"></i> Favorite</button>
                </form>
            @endif
            {{-- UI-REDESIGN END --}}
            {{-- UI-REDESIGN START: document sharing action --}}
            @can('share', $file)
                <button type="button" class="btn btn-outline" data-action="share" data-file-id="{{ $file->id }}">
                    <i class="bi bi-people"></i> Share
                </button>
            @endcan
            {{-- UI-REDESIGN END --}}
            {{-- UI-REDESIGN START: document archive actions --}}
            @can('archive', $file)
                @if($isArchived)
                    <form action="{{ route('files.archive.restore', $file->id) }}" method="POST">
                        @csrf
                        <button type="submit" class="btn btn-outline"><i class="bi bi-arrow-counterclockwise"></i> Restore</button>
                    </form>
                @else
                    <form action="{{ route('files.archive', $file->id) }}" method="POST">
                        @csrf
                        <input type="hidden" name="reason" value="Archived from document preview.">
                        <button type="submit" class="btn btn-outline"><i class="bi bi-archive"></i> Archive</button>
                    </form>
                @endif
            @endcan
            {{-- UI-REDESIGN END --}}
        </div>
    </section>

    <aside class="card metadata-status-card">
        <div class="metadata-section-label">Workflow state</div>
        <dl class="metadata-definition-list">
            <div><dt>Folder</dt><dd>{{ $file->folder?->name ?? 'Unfiled' }}</dd></div>
            <div><dt>Uploaded by</dt><dd>{{ $file->uploadedBy?->name ?? 'Unknown' }}</dd></div>
            <div><dt>Checked out</dt><dd>{{ $file->checked_out_by ? ($file->checkedOutBy?->name ?? 'Yes') : 'No' }}</dd></div>
            <div><dt>Latest version</dt><dd>{{ $file->is_latest_version ? 'Yes' : 'No, latest is v'.$latestVersion?->version }}</dd></div>
            <div><dt>Last accessed</dt><dd>{{ $metadataValues->get('last_accessed_at') ? \Carbon\Carbon::parse($metadataValues->get('last_accessed_at'))->format('d M Y H:i') : 'Not recorded' }}</dd></div>
            {{-- UI-REDESIGN START: document approval workflow status summary --}}
            <div><dt>Approval</dt><dd>{{ $latestApproval ? ucfirst(str_replace('_', ' ', $latestApproval->status)) : 'Not submitted' }}</dd></div>
            @if($pendingApproval)
                <div><dt>Reviewer</dt><dd>{{ $pendingApproval->assignee?->name ?? 'Any authorized reviewer' }}</dd></div>
                <div><dt>Due</dt><dd>{{ $pendingApproval->due_at ? $pendingApproval->due_at->format('d M Y H:i') : 'No due date' }}</dd></div>
                @if($pendingApproval->escalated_at)
                    <div><dt>Escalated</dt><dd>{{ $pendingApproval->escalated_at->format('d M Y H:i') }}</dd></div>
                @endif
            @endif
            {{-- UI-REDESIGN END --}}
        </dl>
    </aside>

    {{-- UI-REDESIGN START: external document sharing panel --}}
    @can('share', $file)
    <section class="card metadata-panel external-share-panel">
        <div class="metadata-card-header">
            <div>
                <h2>External sharing</h2>
                <p>Create temporary links for people outside DMS Pro. Use passwords and expiry for sensitive documents.</p>
            </div>
            <a href="{{ route('external-links.manage') }}" class="btn btn-outline btn-sm"><i class="bi bi-link-45deg me-1"></i>Manage links</a>
        </div>
        <form action="{{ route('files.external-links.store', $file->id) }}" method="POST" class="external-share-form">
            @csrf
            <div class="row g-2">
                <div class="col-md-4">
                    <label class="form-label small" for="external-expires-at">Expires at</label>
                    <input class="form-control form-control-sm" id="external-expires-at" name="expires_at" type="datetime-local" value="{{ now()->addDays(7)->format('Y-m-d\TH:i') }}">
                </div>
                <div class="col-md-3">
                    <label class="form-label small" for="external-max-uses">Max uses</label>
                    <input class="form-control form-control-sm" id="external-max-uses" name="max_uses" type="number" min="1" max="10000">
                </div>
                <div class="col-md-5">
                    <label class="form-label small" for="external-password">Password</label>
                    <input class="form-control form-control-sm" id="external-password" name="password" type="text" minlength="6" placeholder="Optional">
                </div>
                <div class="col-12">
                    <label class="form-check">
                        <input class="form-check-input" type="checkbox" name="allow_download" value="1">
                        <span class="form-check-label">Allow external recipient to download the file</span>
                    </label>
                </div>
            </div>
            <button class="btn btn-primary btn-sm mt-2" type="submit"><i class="bi bi-link-45deg me-1"></i>Create external link</button>
        </form>

        @if($file->externalLinks->isNotEmpty())
            <div class="external-share-list">
                @foreach($file->externalLinks->sortByDesc('created_at') as $link)
                    <div class="external-share-row">
                        <div>
                            <strong>{{ $link->revoked_at ? 'Revoked link' : ($link->isUsable() ? 'Active link' : 'Expired link') }}</strong>
                            <span>{{ $link->access_count }}{{ $link->max_uses ? ' / '.$link->max_uses : '' }} uses · expires {{ $link->expires_at ? $link->expires_at->format('d M Y H:i') : 'never' }} · {{ $link->allow_download ? 'download allowed' : 'view only' }}</span>
                        </div>
                        @if(!$link->revoked_at)
                            <form action="{{ route('external-links.revoke', $link) }}" method="POST">
                                @csrf
                                @method('DELETE')
                                <button class="btn btn-outline-danger btn-sm" type="submit" onclick="return confirm('Revoke this external link?')">Revoke</button>
                            </form>
                        @endif
                    </div>
                @endforeach
            </div>
        @endif
    </section>
    @endcan
    {{-- UI-REDESIGN END --}}

    {{-- UI-REDESIGN START: document approval workflow panel --}}
    <section class="card metadata-panel metadata-approval-panel">
        <div class="metadata-card-header">
            <div>
                <h2>Approval workflow</h2>
                <p>
                    @if($pendingApproval)
                        Waiting for review since {{ $pendingApproval->requested_at?->format('d M Y H:i') }}.
                    @elseif($latestApproval)
                        Last decision: {{ ucfirst($latestApproval->status) }} {{ $latestApproval->decided_at ? 'on '.$latestApproval->decided_at->format('d M Y H:i') : '' }}.
                    @else
                        Submit this document for formal review when metadata and version content are ready.
                    @endif
                </p>
            </div>
            @if($pendingApproval)
                <span class="badge badge-yellow">Pending approval</span>
            @elseif($metadataValues->get('status') === 'approved')
                <span class="badge badge-green">Approved</span>
            @elseif($metadataValues->get('status') === 'rejected')
                <span class="badge badge-red">Rejected</span>
            @else
                <span class="badge badge-gray">Draft</span>
            @endif
        </div>

        @if($canSubmitApproval)
            <form class="metadata-approval-form" action="{{ route('files.approval.submit', $file->id) }}" method="POST">
                @csrf
                <div class="form-group">
                    <label class="form-label" for="approval-assigned-to">Reviewer</label>
                    <select class="form-control form-select" id="approval-assigned-to" name="assigned_to">
                        <option value="">Any authorized reviewer</option>
                        @foreach($approvalReviewers ?? [] as $reviewer)
                            <option value="{{ $reviewer->id }}">{{ $reviewer->name }} ({{ $reviewer->employee_code }})</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-group">
                    {{-- UI-REDESIGN: approval workflow due date input --}}
                    <label class="form-label" for="approval-due-at">Due date</label>
                    <input class="form-control" id="approval-due-at" name="due_at" type="datetime-local">
                </div>
                <div class="form-group">
                    <label class="form-label" for="approval-comments">Submission comments</label>
                    <textarea class="form-control" id="approval-comments" name="comments" rows="2" placeholder="What should the reviewer pay attention to?"></textarea>
                </div>
                <button class="btn btn-primary" type="submit"><i class="bi bi-send-check"></i> Submit for Approval</button>
            </form>
        @elseif($pendingApproval)
            <div class="metadata-approval-note">
                Submitted by {{ $pendingApproval->requester?->name ?? 'Unknown' }}.
                @if($pendingApproval->due_at)
                    Due {{ $pendingApproval->due_at->format('d M Y H:i') }}.
                    @if($pendingApproval->due_at->isPast()) <span class="badge badge-red">Overdue</span> @endif
                    @if($pendingApproval->escalated_at) <span class="badge badge-yellow">Escalated</span> @endif
                @endif
                @if($pendingApproval->comments) “{{ $pendingApproval->comments }}” @endif
            </div>
        @endif

        @if($canApproveDocument)
            <div class="metadata-approval-decisions">
                <form action="{{ route('approvals.approve', $pendingApproval->id) }}" method="POST">
                    @csrf
                    <label class="form-label" for="approval-approve-notes">Approval notes</label>
                    <textarea class="form-control" id="approval-approve-notes" name="decision_notes" rows="2"></textarea>
                    <button class="btn btn-primary btn-sm" type="submit"><i class="bi bi-check2-circle"></i> Approve</button>
                </form>
                <form action="{{ route('approvals.reject', $pendingApproval->id) }}" method="POST">
                    @csrf
                    <label class="form-label" for="approval-reject-notes">Rejection notes</label>
                    <textarea class="form-control" id="approval-reject-notes" name="decision_notes" rows="2"></textarea>
                    <button class="btn btn-danger btn-sm" type="submit"><i class="bi bi-x-circle"></i> Reject</button>
                </form>
                <form action="{{ route('approvals.revision', $pendingApproval->id) }}" method="POST">
                    @csrf
                    <label class="form-label" for="approval-revision-notes">Revision request</label>
                    <textarea class="form-control" id="approval-revision-notes" name="decision_notes" rows="2" placeholder="Describe the changes needed."></textarea>
                    <button class="btn btn-outline btn-sm" type="submit"><i class="bi bi-pencil-square"></i> Request revision</button>
                </form>
            </div>
        @endif

        @if($approvalHistory->isNotEmpty())
            <div class="metadata-approval-history">
                @foreach($approvalHistory as $approval)
                    <div class="metadata-version-row">
                        <div>
                            <strong>{{ ucfirst($approval->status) }}</strong>
                            <span>Requested by {{ $approval->requester?->name ?? 'Unknown' }} on {{ $approval->requested_at?->format('d M Y H:i') }}</span>
                            @if($approval->due_at)
                                <span>Due {{ $approval->due_at->format('d M Y H:i') }}</span>
                            @endif
                            @if($approval->decisionMaker)
                                <span>Decision by {{ $approval->decisionMaker->name }}</span>
                            @endif
                            @if($approval->revision_notes)
                                <span>Revision notes: {{ $approval->revision_notes }}</span>
                            @endif
                        </div>
                        <span class="badge badge-{{ $approval->status === 'approved' ? 'green' : ($approval->status === 'rejected' ? 'red' : ($approval->status === 'pending' ? 'yellow' : 'gray')) }}">
                            {{ ucfirst($approval->status) }}
                        </span>
                    </div>
                @endforeach
            </div>
        @endif
    </section>
    {{-- UI-REDESIGN END --}}

    {{-- UI-REDESIGN START: version control workflow panel --}}
    <section class="card metadata-panel metadata-version-panel">
        <div class="metadata-card-header">
            <div>
                <h2>Version control</h2>
                <p>{{ $versions->count() }} version{{ $versions->count() === 1 ? '' : 's' }} in this document chain.</p>
            </div>
            @if($file->is_latest_version)
                @if($file->checked_out_by === auth()->id())
                    <span class="badge badge-yellow">Checked out to you</span>
                @elseif($file->checked_out_by)
                    <span class="badge badge-yellow">Locked</span>
                @else
                    <form action="{{ route('files.checkout', $file->id) }}" method="POST">
                        @csrf
                        <button class="btn btn-outline btn-sm" type="submit"><i class="bi bi-box-arrow-up-right"></i> Check Out</button>
                    </form>
                @endif
            @else
                <span class="badge badge-gray">Historical version</span>
            @endif
        </div>

        @if($file->checked_out_by === auth()->id())
            <form class="metadata-checkin-form" action="{{ route('files.checkin', $file->id) }}" method="POST" enctype="multipart/form-data">
                @csrf
                <div class="form-group">
                    <label class="form-label" for="checkin-file-input">Revised file</label>
                    <input class="form-control" id="checkin-file-input" type="file" name="file" required>
                </div>
                <div class="form-group">
                    <label class="form-label" for="checkin-notes">Check-in notes</label>
                    <textarea class="form-control" id="checkin-notes" name="checkin_notes" rows="2" placeholder="Briefly describe what changed"></textarea>
                </div>
                <button class="btn btn-primary" type="submit"><i class="bi bi-box-arrow-in-down"></i> Check In New Version</button>
            </form>
        @endif

        <div id="version-history-container" class="metadata-version-list">
            @foreach($versions->sortByDesc('version') as $version)
                <div class="metadata-version-row">
                    <div>
                        <strong>v{{ $version->version }}</strong>
                        @if($version->id === $latestVersion?->id)<span class="badge badge-green">Latest</span>@endif
                        @if($version->id === $file->id)<span class="badge badge-blue">Viewing</span>@endif
                        <span>{{ $version->created_at?->format('d M Y H:i') }}</span>
                    </div>
                    <div class="metadata-version-actions">
                        <a href="{{ route('files.show', $version->id) }}" class="btn btn-outline btn-sm">Open</a>
                        @if($version->id !== $latestVersion?->id && auth()->user()->hasPermission('edit_files'))
                            <button type="button" class="btn btn-outline btn-sm" data-action="rollback-version" data-file-id="{{ $version->id }}">Rollback</button>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>
    </section>
    {{-- UI-REDESIGN END --}}

    @foreach([
        'Identifiers' => $identityKeys,
        'Ownership and taxonomy' => $taxonomyKeys,
        'State and lifecycle' => $stateKeys,
        'Search descriptors' => $descriptorKeys,
    ] as $section => $keys)
        <section class="card metadata-panel">
            <div class="metadata-section-label">{{ $section }}</div>
            <dl class="metadata-definition-list">
                @foreach($keys as $key)
                    @php($value = $metadataValues->get($key))
                    <div>
                        <dt>{{ $labels[$key]['label'] }}</dt>
                        <dd>
                            @if($value)
                                @if(str_ends_with($key, '_date'))
                                    {{ \Carbon\Carbon::parse($value)->format('d M Y') }}
                                @else
                                    {{ $value }}
                                @endif
                            @else
                                <span class="metadata-empty-value">Not set</span>
                            @endif
                        </dd>
                    </div>
                @endforeach
            </dl>
        </section>
    @endforeach

    @if($customValues->isNotEmpty())
        <section class="card metadata-panel">
            <div class="metadata-section-label">Custom fields</div>
            <dl class="metadata-definition-list">
                @foreach($customValues as $label => $value)
                    <div>
                        <dt>{{ $label }}</dt>
                        <dd>{{ $value }}</dd>
                    </div>
                @endforeach
            </dl>
        </section>
    @endif

    {{-- UI-REDESIGN START: OCR extraction review panel --}}
    <section class="card metadata-panel metadata-ocr-panel">
        <div class="metadata-card-header">
            <div>
                <h2>OCR and extracted text</h2>
                <p>
                    Status: {{ ucfirst($metadataValues->get('ocr_status', 'not processed')) }}
                    @if($metadataValues->get('ocr_engine')) &middot; Engine: {{ $metadataValues->get('ocr_engine') }} @endif
                    @if($metadataValues->get('word_count')) &middot; {{ number_format((int) $metadataValues->get('word_count')) }} words @endif
                </p>
            </div>
            <button type="button" class="btn btn-outline btn-sm" data-action="reprocess-ocr" data-file-id="{{ $file->id }}">
                <i class="bi bi-arrow-clockwise"></i> Reprocess
            </button>
        </div>
        <div id="ocr-result-container" class="metadata-ocr-result">
            @if($metadataValues->get('ocr_text'))
                <pre>{{ $metadataValues->get('ocr_text') }}</pre>
            @else
                <em>No extracted text is available yet.</em>
            @endif
        </div>
    </section>
    {{-- UI-REDESIGN END --}}
</div>
{{-- UI-REDESIGN END --}}
@endsection
