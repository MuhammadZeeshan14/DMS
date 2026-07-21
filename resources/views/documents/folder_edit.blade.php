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
                {{-- UI-REDESIGN START: folder category assignment field --}}
                <div class="mb-3">
                    <label class="form-label fw-semibold small" for="folder-category">Category</label>
                    <select class="form-select" id="folder-category">
                        <option value="">No category</option>
                        @foreach($categories as $category)
                            <option value="{{ $category->id }}" {{ (int) $folder->category_id === (int) $category->id ? 'selected' : '' }}>
                                {{ $category->name }}
                            </option>
                        @endforeach
                    </select>
                    <p class="text-muted small mt-1 mb-0">Categories help organize folders without changing access permissions.</p>
                </div>
                {{-- UI-REDESIGN END --}}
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
                {{-- UI-REDESIGN START: hierarchy-safe folder destination editor --}}
                <div class="mb-3">
                    <label class="form-label fw-semibold small" for="folder-parent">Parent folder</label>
                    <select class="form-select" id="folder-parent">
                        <option value="">Root level</option>
                        @foreach($moveTargets as $target)
                            <option value="{{ $target->id }}" {{ (int) $folder->parent_id === (int) $target->id ? 'selected' : '' }}>
                                {{ $target->name }}
                            </option>
                        @endforeach
                    </select>
                    <p class="text-muted small mt-1 mb-0">The current folder and its descendants are excluded to prevent hierarchy loops.</p>
                </div>
                <div class="d-flex flex-wrap gap-2">
                    <button type="submit" class="btn btn-primary">Save changes</button>
                    <button type="button" class="btn btn-outline" onclick="openCopyFolderModal({{ $folder->id }}, @js($folder->name), {{ $folder->parent_id ?? 'null' }})">
                        <i class="bi bi-copy me-1"></i>Copy folder
                    </button>
                </div>
                {{-- UI-REDESIGN END --}}
            </form>
        </div>
    </div>

    @can('share', $folder)
    {{-- UI-REDESIGN START: explicit folder access editor --}}
    <div class="card border-0 shadow-sm mt-4">
        <div class="card-body p-4">
            <div class="d-flex align-items-start justify-content-between gap-3 mb-3">
                <div>
                    <h5 class="mb-1">Folder access</h5>
                    <p class="text-muted small mb-0">Access applies to this folder and its existing subfolders.</p>
                </div>
                <i class="bi bi-people fs-4 text-primary"></i>
            </div>
            <form id="folder-access-form" onsubmit="return submitFolderAccess(event)">
                <div class="folder-access-list">
                    @forelse($sharingCandidates as $candidate)
                        @php($grant = $folder->permissions->firstWhere('employee_id', $candidate->id))
                        <div class="folder-access-row">
                            <label class="d-flex align-items-center gap-2 mb-0">
                                <input class="form-check-input folder-access-check" type="checkbox" value="{{ $candidate->id }}" {{ $grant ? 'checked' : '' }}>
                                <span>
                                    <strong>{{ $candidate->name }}</strong>
                                    <small class="d-block text-muted">{{ $candidate->employee_code }}</small>
                                </span>
                            </label>
                            <select class="form-select form-select-sm folder-access-level" aria-label="Access level for {{ $candidate->name }}">
                                <option value="view" {{ $grant?->permission === 'view' ? 'selected' : '' }}>View</option>
                                <option value="edit" {{ $grant?->permission === 'edit' ? 'selected' : '' }}>Edit</option>
                                <option value="admin" {{ $grant?->permission === 'admin' ? 'selected' : '' }}>Admin</option>
                            </select>
                        </div>
                    @empty
                        <p class="text-muted small mb-0">No eligible employees are available in your access scope.</p>
                    @endforelse
                </div>
                @if($sharingCandidates->isNotEmpty())
                    <button type="submit" class="btn btn-primary btn-sm mt-3">Save folder access</button>
                @endif
            </form>
        </div>
    </div>
    {{-- UI-REDESIGN END --}}
    @endcan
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
    // UI-REDESIGN: persist folder category assignment from the editor
    body.category_id = document.getElementById('folder-category')?.value || null;
    try {
        await api('PUT', '/folders/{{ $folder->id }}', body);
        const parentId = document.getElementById('folder-parent')?.value || null;
        const originalParentId = @json($folder->parent_id ? (string) $folder->parent_id : null);
        if (parentId !== originalParentId) {
            await api('PATCH', '/folders/{{ $folder->id }}/move', { parent_id: parentId });
        }
        toast('Folder updated.');
        window.location.href = '{{ route('folder.show', $folder) }}';
    } catch (err) {
        toast(err.message || 'Update failed.', 'error');
    }
    return false;
}

// UI-REDESIGN START: explicit folder access submission
async function submitFolderAccess(e) {
    e.preventDefault();
    const permissions = [...document.querySelectorAll('.folder-access-row')]
        .filter(row => row.querySelector('.folder-access-check')?.checked)
        .map(row => ({
            employee_id: Number(row.querySelector('.folder-access-check').value),
            permission: row.querySelector('.folder-access-level').value,
        }));
    try {
        await api('PUT', '/folders/{{ $folder->id }}/permissions', { permissions });
        toast('Folder access updated.');
    } catch (err) {
        toast(err.message || 'Could not update folder access.', 'error');
    }
    return false;
}
// UI-REDESIGN END
</script>
@endpush
