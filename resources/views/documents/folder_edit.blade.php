@extends('layouts.app')
@section('title', 'Edit Folder')
@section('page-title', 'Edit Folder')

@section('content')
{{-- UI-REDESIGN START: standardized folder editor heading --}}
<x-ui.page-header :title="'Edit '.$folder->name" kicker="Folder settings" description="Update folder details and visibility without changing its contents." icon="bi-folder-symlink" />
{{-- UI-REDESIGN END --}}
<div style="max-width:520px">
    <a href="{{ route('folder.show', $folder) }}" class="btn btn-outline btn-sm mb-3">
        <i class="bi bi-arrow-left me-1"></i>Back to folder
    </a>

    <div class="card border-0 shadow-sm">
        <div class="card-body p-4">
            <form id="folder-edit-form" onsubmit="return submitFolderEdit(event)">
                <div class="mb-3">
                    <label class="form-label fw-semibold small">Folder name</label>
                    <input type="text" class="form-control" id="folder-name" value="{{ $folder->name }}" required maxlength="255">
                </div>
                @php
                    $visLabels = [
                        'private' => 'Only me (private)',
                        'dept'    => 'My department',
                        'company' => 'My company',
                        'all_org' => 'Whole organization',
                    ];
                    $visHints = [
                        'private' => 'Only the folder creator can see it.',
                        'dept'    => 'Everyone in the same department as the creator.',
                        'company' => 'Everyone in the same company as the creator.',
                        'all_org' => 'Everyone in the same organization as the creator.',
                    ];
                    $allowedVis = auth()->user()->isAdmin()
                        ? array_keys($visLabels)
                        : (match(auth()->user()->getBroadestDataScope()) {
                            'all_org' => ['private','dept','company','all_org'],
                            'company' => ['private','dept','company'],
                            default   => ['private','dept'],
                        });
                @endphp
                <div class="mb-3">
                    <label class="form-label fw-semibold small">Who can see this folder?</label>
                    <select class="form-select" id="folder-visibility">
                        @foreach($allowedVis as $val)
                            <option value="{{ $val }}" {{ $folder->visibility_scope === $val ? 'selected' : '' }}>
                                {{ $visLabels[$val] }}
                            </option>
                        @endforeach
                    </select>
                    <p class="text-muted small mt-1 mb-0" id="folder-vis-hint">{{ $visHints[$folder->visibility_scope] ?? '' }}</p>
                </div>
                <button type="submit" class="btn btn-primary">Save changes</button>
            </form>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
const VIS_HINTS = @json($visHints);
document.getElementById('folder-visibility')?.addEventListener('change', function () {
    const h = document.getElementById('folder-vis-hint');
    if (h) h.textContent = VIS_HINTS[this.value] ?? '';
});

async function submitFolderEdit(e) {
    e.preventDefault();
    const body = { name: document.getElementById('folder-name').value.trim() };
    const vis = document.getElementById('folder-visibility');
    if (vis) body.visibility_scope = vis.value;
    try {
        await api('PUT', '/folders/{{ $folder->id }}', body);
        toast('Folder updated.');
        window.location.href = '{{ route('folder.show', $folder) }}';
    } catch (err) {
        toast(err.message || 'Update failed.', 'error');
    }
    return false;
}
</script>
@endpush
