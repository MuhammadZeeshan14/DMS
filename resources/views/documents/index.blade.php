@extends('layouts.app')
@section('title', 'All Documents')
@section('page-title', 'All Documents')

@section('content')

{{-- UI-REDESIGN START: standardized document workspace heading --}}
<x-ui.page-header title="Document library" kicker="Workspace" description="Browse folders, manage files, and keep organizational knowledge in one place." icon="bi-folder2-open" />
{{-- UI-REDESIGN END --}}

{{-- Summary stats --}}
<div class="row g-3 mb-4">
    <div class="col-6 col-lg-3">
        <div class="dms-stat-card">
            <div class="stat-icon" style="background:#eff6ff"><i class="bi bi-folder-fill text-primary fs-4"></i></div>
            <div><div class="stat-num">{{ $totals['folders'] }}</div><div class="stat-label">Total Folders</div></div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="dms-stat-card">
            <div class="stat-icon" style="background:#f0fdf4"><i class="bi bi-file-earmark-fill text-success fs-4"></i></div>
            <div><div class="stat-num">{{ $totals['files'] }}</div><div class="stat-label">Total Files</div></div>
        </div>
    </div>
</div>

{{-- Folder list --}}
<div class="d-flex align-items-center justify-content-between mb-3">
    <h6 class="fw-bold mb-0"><i class="bi bi-folder2-open text-warning me-2"></i>All Folders</h6>
    @if(auth()->user()->hasPermission('manage_folders'))
    <a href="{{ route('folder.create') }}" class="btn btn-primary btn-sm">
        <i class="bi bi-folder-plus me-1"></i>New Folder
    </a>
    @endif
</div>

@if($folders->isEmpty())
<div class="dms-empty-state">
    <i class="bi bi-folder2-open display-4 text-muted mb-3 d-block"></i>
    <h5 class="fw-bold">No folders yet</h5>
    <p class="text-muted">Create your first folder to start organising documents.</p>
    <a href="{{ route('folder.create') }}" class="btn btn-primary">
        <i class="bi bi-folder-plus me-2"></i>Create First Folder
    </a>
</div>
@else
<div class="card border-0 shadow-sm">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th class="ps-3" style="width:40px">
                        <input type="checkbox" id="check-all" class="form-check-input">
                    </th>
                    <th>Folder Name</th>
                    <th>Sub-folders</th>
                    <th>Files</th>
                    <th>Created</th>
                    <th class="text-end pe-3">Actions</th>
                </tr>
            </thead>
            <tbody>
                @foreach($folders as $folder)
                <tr>
                    <td class="ps-3"><input type="checkbox" class="form-check-input row-check"></td>
                    <td>
                        <div class="d-flex align-items-center gap-2">
                            <i class="bi bi-folder-fill text-warning fs-5"></i>
                            <div>
                                <a href="{{ route('folder.show', $folder->id) }}" class="fw-semibold text-decoration-none text-dark">
                                    {{ $folder->name }}
                                </a>
                            </div>
                        </div>
                    </td>
                    <td><span class="text-muted small">{{ $folder->sub_folder_count }} sub-folder{{ $folder->sub_folder_count != 1 ? 's':'' }}</span></td>
                    <td><span class="text-muted small"><i class="bi bi-file me-1"></i>{{ $folder->total_files }}</span></td>
                    <td class="text-muted small">{{ $folder->created_at->format('d M Y') }}</td>
                    <td class="text-end pe-3">
                        <div class="d-flex gap-1 justify-content-end">
                            <a href="{{ route('folder.show', $folder->id) }}" class="btn btn-sm btn-outline-primary" title="Open">
                                <i class="bi bi-folder2-open"></i>
                            </a>
                            @if(auth()->user()->hasPermission('upload_files'))
                            <button class="btn btn-sm btn-outline-secondary" title="Upload to this folder"
                                    onclick="openUploadModal({{ $folder->id }})">
                                <i class="bi bi-cloud-upload"></i>
                            </button>
                            @endif
                            @if(auth()->user()->hasPermission('manage_folders'))
                            <a href="{{ route('folder.edit', $folder->id) }}" class="btn btn-sm btn-outline-warning" title="Rename">
                                <i class="bi bi-pencil"></i>
                            </a>
                            <form action="{{ route('folder.destroy', $folder->id) }}" method="POST" class="d-inline">
                                @csrf @method('DELETE')
                                <button type="submit" class="btn btn-sm btn-outline-danger" title="Delete"
                                        onclick="return confirm('Delete folder &quot;{{ addslashes($folder->name) }}&quot; and all its contents? This cannot be undone.')">
                                    <i class="bi bi-trash"></i>
                                </button>
                            </form>
                            @endif
                        </div>
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>

@push('scripts')
<script>
// Select all checkbox
$('#check-all').on('change', function() {
    $('.row-check').prop('checked', this.checked);
});
</script>
@endpush
@endif

@endsection
