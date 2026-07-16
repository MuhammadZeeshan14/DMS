@php
    $events = $file->workflowEvents ?? collect();
    $steps = $workflowSteps ?? [];
@endphp

<div style="margin-bottom:20px">
    <div style="font-size:14px;font-weight:600;color:#1e1b4b;margin-bottom:10px">Workflow</div>

    @if(!empty($steps))
    <div class="wf-steps" style="display:flex;align-items:center;flex-wrap:wrap;gap:0;margin-bottom:14px">
        @foreach($steps as $i => $step)
            @if($i > 0)
                <div style="width:24px;height:2px;background:{{ in_array($steps[$i-1]['state'] ?? '', ['done']) ? '#059669' : '#e5e7eb' }};margin:0 4px"></div>
            @endif
            @php
                $color = match($step['state'] ?? 'todo') {
                    'done' => '#059669',
                    'current' => '#1d4ed8',
                    'rejected' => '#dc2626',
                    default => '#9ca3af',
                };
            @endphp
            <div style="display:flex;align-items:center;gap:6px;font-size:12px;font-weight:600;color:{{ $color }}">
                <span style="width:20px;height:20px;border-radius:50%;border:2px solid {{ $color }};display:inline-flex;align-items:center;justify-content:center;font-size:10px">{{ $i + 1 }}</span>
                {{ $step['label'] }}
            </div>
        @endforeach
    </div>
    @endif

    @if(($file->approval_status ?? '') === 'rejected' && !empty($canResubmit))
    <form action="{{ route('approvals.resubmit', $file) }}" method="POST" class="mb-3 d-flex gap-2 flex-wrap align-items-center">
        @csrf
        <input type="text" name="comment" class="form-control form-control-sm" style="max-width:280px" placeholder="Note for resubmit (optional)">
        <button type="submit" class="btn btn-outline-primary btn-sm">Resubmit for approval</button>
    </form>
    @endif

    @if(!empty($canApproveDept))
    <form action="{{ route('approvals.approve-dept', $file) }}" method="POST" class="mb-2 d-flex gap-2 flex-wrap align-items-center">
        @csrf
        <input type="text" name="comment" class="form-control form-control-sm" style="max-width:280px" placeholder="Approval comment (optional)">
        <button type="submit" class="btn btn-success btn-sm">Approve (Department)</button>
    </form>
    @endif

    @if(!empty($canApproveSystem))
    <form action="{{ route('approvals.approve-system', $file) }}" method="POST" class="mb-2 d-flex gap-2 flex-wrap align-items-center">
        @csrf
        <input type="text" name="comment" class="form-control form-control-sm" style="max-width:280px" placeholder="Approval comment (optional)">
        <button type="submit" class="btn btn-success btn-sm">Publish (System)</button>
    </form>
    @endif

    <div style="font-size:13px;font-weight:600;color:#374151;margin:12px 0 8px">History</div>
    @forelse($events as $event)
        <div style="border-left:3px solid #e5e7eb;padding:8px 0 8px 14px;margin-bottom:6px">
            <div style="font-size:13px;font-weight:600;color:#1e1b4b">{{ $event->label() }}</div>
            <div style="font-size:12px;color:#6b7280">
                {{ $event->actor?->name ?? 'System' }}
                · {{ optional($event->created_at)->format('d M Y H:i') }}
                @if($event->from_status || $event->to_status)
                    · {{ $event->from_status ?? '—' }} → {{ $event->to_status ?? '—' }}
                @endif
            </div>
            @if($event->comment)
                <div style="font-size:12px;color:#374151;margin-top:4px">{{ $event->comment }}</div>
            @endif
        </div>
    @empty
        <em style="font-size:13px;color:#9ca3af">No workflow history recorded yet.</em>
    @endforelse
</div>
