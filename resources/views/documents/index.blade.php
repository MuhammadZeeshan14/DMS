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

{{-- UI-REDESIGN START: favorite folder quick access --}}
@if(($favoriteFolders ?? collect())->isNotEmpty())
<section class="mb-4" aria-labelledby="favorite-folders-title">
    <div class="d-flex align-items-center justify-content-between mb-3">
        <h6 class="fw-bold mb-0" id="favorite-folders-title"><i class="bi bi-star-fill text-warning me-2"></i>Favorite Folders</h6>
        <span class="text-muted small">{{ $favoriteFolders->count() }} pinned</span>
    </div>
    <div class="row g-3">
        @foreach($favoriteFolders as $favorite)
        <div class="col-sm-6 col-lg-4 col-xl-3" data-favorite-folder-card="{{ $favorite->id }}">
            <a href="{{ route('folder.show', $favorite) }}" class="dms-folder-card text-decoration-none d-flex align-items-center gap-3">
                <div class="folder-card-icon"><i class="bi bi-folder-fill"></i></div>
                <div class="overflow-hidden flex-grow-1">
                    <div class="folder-card-name">{{ $favorite->name }}</div>
                    <div class="folder-card-meta">{{ $favorite->files_count }} files · {{ $favorite->children_count }} subfolders</div>
                </div>
                <i class="bi bi-star-fill text-warning" aria-hidden="true"></i>
            </a>
        </div>
        @endforeach
    </div>
</section>
@endif
{{-- UI-REDESIGN END --}}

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
    {{-- UI-REDESIGN: permission-aware empty folder action --}}
    @if(auth()->user()->hasPermission('manage_folders'))
    <a href="{{ route('folder.create') }}" class="btn btn-primary">
        <i class="bi bi-folder-plus me-2"></i>Create First Folder
    </a>
    @endif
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
                    {{-- UI-REDESIGN START: folder size and sharing summary columns --}}
                    <th>Category</th>
                    <th>Size</th>
                    <th>Access</th>
                    {{-- UI-REDESIGN END --}}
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
                    {{-- UI-REDESIGN START: folder category badge --}}
                    <td>
                        @if($folder->category)
                            <span class="badge bg-secondary bg-opacity-10 text-secondary">
                                <i class="bi {{ $folder->category->icon ?: 'bi-tag' }} me-1" style="color:{{ $folder->category->color }}"></i>{{ $folder->category->name }}
                            </span>
                        @else
                            <span class="text-muted small">Uncategorized</span>
                        @endif
                    </td>
                    {{-- UI-REDESIGN END --}}
                    @php
                        $folderBytes = (int) $folder->total_size;
                        $folderSize = $folderBytes < 1024 ? $folderBytes.' B'
                            : ($folderBytes < 1048576 ? round($folderBytes / 1024, 1).' KB'
                            : ($folderBytes < 1073741824 ? round($folderBytes / 1048576, 1).' MB' : round($folderBytes / 1073741824, 2).' GB'));
                    @endphp
                    <td class="text-muted small">{{ $folderSize }}</td>
                    <td><span class="badge bg-secondary bg-opacity-10 text-secondary">{{ str_replace('_', ' ', $folder->visibility_scope) }}</span></td>
                    <td class="text-muted small">{{ $folder->created_at->format('d M Y') }}</td>
                    <td class="text-end pe-3">
                        <div class="d-flex gap-1 justify-content-end">
                            {{-- UI-REDESIGN START: folder favorite and copy actions --}}
                            <button type="button" class="btn btn-sm btn-outline-secondary folder-favorite-btn" title="{{ $folder->is_favorite ? 'Remove from favorites' : 'Add to favorites' }}"
                                    aria-pressed="{{ $folder->is_favorite ? 'true' : 'false' }}"
                                    onclick="toggleFolderFavorite({{ $folder->id }}, this)">
                                <i class="bi {{ $folder->is_favorite ? 'bi-star-fill text-warning' : 'bi-star' }}"></i>
                            </button>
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
                            <button type="button" class="btn btn-sm btn-outline-secondary" title="Copy"
                                    onclick="openCopyFolderModal({{ $folder->id }}, @js($folder->name), {{ $folder->parent_id ?? 'null' }})">
                                <i class="bi bi-copy"></i>
                            </button>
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
                            {{-- UI-REDESIGN END --}}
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
