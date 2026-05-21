@extends('layouts.app')
@section('title', 'Edit Folder')
@section('page-title', 'Edit Folder')

@section('content')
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
                @if(auth()->user()->isAdmin())
                <div class="mb-3">
                    <label class="form-label fw-semibold small">Visibility</label>
                    <select class="form-select" id="folder-visibility">
                        @foreach(['private'=>'Private (creator only)','dept'=>'Department','company'=>'Company','all_org'=>'Organization'] as $val => $label)
                            <option value="{{ $val }}" {{ $folder->visibility_scope === $val ? 'selected' : '' }}>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                @else
                <p class="text-muted small mb-3"><i class="bi bi-lock me-1"></i>Private folder — only you can access it.</p>
                @endif
                <button type="submit" class="btn btn-primary">Save changes</button>
            </form>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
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
