@extends('layouts.app')

@section('title', 'Document Approvals')
@section('page-title', 'Document Approvals')

@push('styles')
<style>
.wf-steps { display:flex; gap:0; align-items:center; flex-wrap:wrap; margin:12px 0 4px; }
.wf-step {
    display:flex; align-items:center; gap:8px; font-size:12px; font-weight:600; color:#9ca3af;
}
.wf-step .dot {
    width:22px; height:22px; border-radius:50%; display:flex; align-items:center; justify-content:center;
    border:2px solid #d1d5db; background:#fff; font-size:11px;
}
.wf-step.done { color:#059669; }
.wf-step.done .dot { border-color:#059669; background:#ecfdf5; color:#059669; }
.wf-step.current { color:#1d4ed8; }
.wf-step.current .dot { border-color:#1d4ed8; background:#eff6ff; color:#1d4ed8; }
.wf-step.rejected { color:#dc2626; }
.wf-step.rejected .dot { border-color:#dc2626; background:#fef2f2; color:#dc2626; }
.wf-sep { width:28px; height:2px; background:#e5e7eb; margin:0 6px; }
.wf-sep.done { background:#059669; }
.approve-comment { min-width:160px; font-size:12px; padding:4px 8px; margin-right:6px; }
</style>
@endpush

@section('content')
@if(session('success'))
<div class="alert alert-success">{{ session('success') }}</div>
@endif
@if(session('error'))
<div class="alert alert-danger">{{ session('error') }}</div>
@endif

<div class="card" style="padding:20px;margin-bottom:24px">
    <h5 style="margin:0 0 8px">Workflow path</h5>
    <div class="wf-steps" aria-hidden="true">
        <div class="wf-step done"><span class="dot">1</span> Submit</div>
        <div class="wf-sep done"></div>
        <div class="wf-step current"><span class="dot">2</span> Department</div>
        @if($requireSystem)
        <div class="wf-sep"></div>
        <div class="wf-step"><span class="dot">3</span> System (sensitive)</div>
        <div class="wf-sep"></div>
        <div class="wf-step"><span class="dot">4</span> Published</div>
        @else
        <div class="wf-sep"></div>
        <div class="wf-step"><span class="dot">3</span> Published</div>
        @endif
    </div>
    <ul style="font-size:13px;color:#6b7280;margin:12px 0 0;padding-left:18px">
        <li><strong>Confidential / legal</strong> documents: Department Admin → @if($requireSystem) System Admin @else Department only (system step disabled) @endif</li>
        <li><strong>Normal</strong> documents from staff: Department Admin only</li>
        <li><strong>Pending / rejected</strong> uploads stay out of folder listings until published</li>
        @if($allowResubmit)
        <li>Rejected documents can be <strong>resubmitted</strong> by the uploader from Approvals or document preview</li>
        @endif
    </ul>
</div>

@if($myPending->isNotEmpty())
<div class="card" style="padding:20px;margin-bottom:24px">
    <h5 style="margin-bottom:14px">My uploads awaiting action</h5>
    <table class="table table-sm align-middle">
        <thead><tr><th>Document</th><th>Status</th><th>Reason</th><th>Date</th><th></th></tr></thead>
        <tbody>
        @foreach($myPending as $file)
        <tr>
            <td><a href="{{ route('files.show', $file->id) }}">{{ $file->name }}</a></td>
            <td>
                @php
                    $statusClass = match($file->approval_status) {
                        'rejected' => 'danger',
                        'pending_system' => 'warning',
                        default => 'secondary',
                    };
                    $statusLabel = config('approval.statuses.'.$file->approval_status, str_replace('_', ' ', ucfirst($file->approval_status)));
                @endphp
                <span class="badge bg-{{ $statusClass }}">{{ $statusLabel }}</span>
            </td>
            <td>{{ $file->rejection_reason ?? '—' }}</td>
            <td>{{ $file->created_at->format('d M Y') }}</td>
            <td style="white-space:nowrap">
                @if($file->approval_status === 'rejected' && $allowResubmit && $service->canResubmit($file, auth()->user()))
                <form action="{{ route('approvals.resubmit', $file) }}" method="POST" class="d-inline">@csrf
                    <button class="btn btn-outline-primary btn-sm">Resubmit</button>
                </form>
                @endif
            </td>
        </tr>
        @endforeach
        </tbody>
    </table>
</div>
@endif

@if($context->isDeptAdmin || $context->isAdmin)
<div class="card" style="padding:20px;margin-bottom:24px">
    <h5 style="margin-bottom:14px">Department approval queue</h5>
    @if($deptPending->isEmpty())
        <p class="text-muted mb-0">No documents awaiting department approval.</p>
    @else
    <table class="table table-sm align-middle">
        <thead><tr><th>Document</th><th>Uploaded by</th><th>Sub-department</th><th>Type</th><th>Actions</th></tr></thead>
        <tbody>
        @foreach($deptPending as $file)
        <tr>
            <td><a href="{{ route('files.show', $file->id) }}">{{ $file->name }}</a></td>
            <td>{{ $file->uploadedBy?->name }}</td>
            <td>{{ $file->uploadedBy?->subDepartment?->name ?? '—' }}</td>
            <td>{{ $file->document_type ?? $file->getMeta('document_type') ?? '—' }}</td>
            <td>
                <form action="{{ route('approvals.approve-dept', $file) }}" method="POST" class="d-inline-flex align-items-center flex-wrap gap-1">@csrf
                    <input type="text" name="comment" class="form-control form-control-sm approve-comment" placeholder="Comment (optional)">
                    <button class="btn btn-success btn-sm">Approve</button>
                </form>
                <button type="button" class="btn btn-outline-danger btn-sm reject-doc-btn"
                        data-file-id="{{ $file->id }}"
                        data-file-name="{{ $file->name }}">Reject</button>
            </td>
        </tr>
        @endforeach
        </tbody>
    </table>
    {{ $deptPending->links() }}
    @endif
</div>
@endif

@if($context->isAdmin)
<div class="card" style="padding:20px">
    <h5 style="margin-bottom:14px">System approval queue <span class="badge bg-danger">Confidential / Legal</span></h5>
    @if($systemPending->isEmpty())
        <p class="text-muted mb-0">No documents awaiting system approval.</p>
    @else
    <table class="table table-sm align-middle">
        <thead><tr><th>Document</th><th>Uploaded by</th><th>Confidentiality</th><th>Dept approved</th><th>Actions</th></tr></thead>
        <tbody>
        @foreach($systemPending as $file)
        <tr>
            <td><a href="{{ route('files.show', $file->id) }}">{{ $file->name }}</a></td>
            <td>{{ $file->uploadedBy?->name }}</td>
            <td>{{ $file->getMeta('confidentiality', 'internal') }}</td>
            <td>{{ $file->dept_approved_at?->format('d M Y H:i') ?? '—' }}</td>
            <td>
                <form action="{{ route('approvals.approve-system', $file) }}" method="POST" class="d-inline-flex align-items-center flex-wrap gap-1">@csrf
                    <input type="text" name="comment" class="form-control form-control-sm approve-comment" placeholder="Comment (optional)">
                    <button class="btn btn-success btn-sm">Publish</button>
                </form>
                <button type="button" class="btn btn-outline-danger btn-sm reject-doc-btn"
                        data-file-id="{{ $file->id }}"
                        data-file-name="{{ $file->name }}">Reject</button>
            </td>
        </tr>
        @endforeach
        </tbody>
    </table>
    {{ $systemPending->links() }}
    @endif
</div>
@endif

<div class="modal-overlay" id="reject-modal" onclick="closeOnOverlay(event, 'reject-modal')">
    <div class="dms-modal" style="max-width:480px" onclick="event.stopPropagation()">
        <form id="reject-form" method="POST">
            @csrf
            <div class="dms-modal-header">
                <div class="dms-modal-title">Reject document</div>
                <button type="button" class="dms-modal-close" onclick="closeModal('reject-modal')">✕</button>
            </div>
            <div class="dms-modal-body">
                <p id="reject-doc-name" class="mb-2 fw-semibold"></p>
                <label class="form-label small fw-semibold">Reason for rejection</label>
                <textarea name="reason" class="form-control" rows="3" required placeholder="Explain why this document is rejected"></textarea>
            </div>
            <div class="dms-modal-footer">
                <button type="button" class="btn btn-outline" onclick="closeModal('reject-modal')">Cancel</button>
                <button type="submit" class="btn btn-danger">Reject</button>
            </div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script>
function rejectFile(id, name) {
    const form = document.getElementById('reject-form');
    if (!form) return;
    form.action = '{{ url('/approvals') }}/' + id + '/reject';
    document.getElementById('reject-doc-name').textContent = 'Reject: ' + name;
    const reason = form.querySelector('[name="reason"]');
    if (reason) reason.value = '';
    if (typeof openModal === 'function') {
        openModal('reject-modal');
    } else {
        const el = document.getElementById('reject-modal');
        if (el) { el.classList.add('active'); el.style.display = 'flex'; }
    }
}

document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('.reject-doc-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            rejectFile(this.dataset.fileId, this.dataset.fileName || 'Document');
        });
    });
});
</script>
@endpush
