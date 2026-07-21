@extends('layouts.app')
@section('title', $folder->name)
@section('page-title', $folder->name)

@section('content')

{{-- UI-REDESIGN START: standardized folder heading --}}
<x-ui.page-header :title="$folder->name" kicker="Folder" description="Review sub-folders, files, ownership, and document activity." icon="bi-folder-fill">
    <x-slot:actions>
        {{-- UI-REDESIGN START: folder workspace actions --}}
        <button type="button" class="btn btn-outline folder-favorite-btn" aria-pressed="{{ $stats['is_favorite'] ? 'true' : 'false' }}"
                onclick="toggleFolderFavorite({{ $folder->id }}, this)">
            <i class="bi {{ $stats['is_favorite'] ? 'bi-star-fill text-warning' : 'bi-star' }}"></i>
            <span>{{ $stats['is_favorite'] ? 'Favorited' : 'Favorite' }}</span>
        </button>
        @if(auth()->user()->hasPermission('manage_folders'))
        <button type="button" class="btn btn-outline" onclick="openCopyFolderModal({{ $folder->id }}, @js($folder->name), {{ $folder->parent_id ?? 'null' }})">
            <i class="bi bi-copy"></i> Copy
        </button>
        <a href="{{ route('folder.edit', $folder) }}" class="btn btn-outline"><i class="bi bi-gear"></i> Settings</a>
        @endif
        {{-- UI-REDESIGN END --}}
    </x-slot:actions>
</x-ui.page-header>
{{-- UI-REDESIGN END --}}

{{-- Stats bar --}}
<div class="d-flex flex-wrap gap-3 mb-4">
    {{-- UI-REDESIGN START: recursive folder statistics display --}}
    <div class="dms-stat-pill" title="{{ $stats['sub_folders'] }} direct"><i class="bi bi-folder2-open text-warning me-2"></i><strong>{{ $stats['total_subfolders'] }}</strong> sub-folders</div>
    <div class="dms-stat-pill" title="{{ $stats['direct_files'] }} direct"><i class="bi bi-file-earmark text-primary me-2"></i><strong>{{ $stats['total_files'] }}</strong> files</div>
    <div class="dms-stat-pill"><i class="bi bi-hdd text-success me-2"></i>{{ $stats['total_size'] }}</div>
    <div class="dms-stat-pill"><i class="bi bi-people text-info me-2"></i><strong>{{ $stats['owners'] }}</strong> owners</div>
    {{-- UI-REDESIGN END --}}
    <div class="ms-auto">
        {{-- UI-REDESIGN: permission-aware folder upload action --}}
        @if(auth()->user()->hasPermission('upload_files'))
        <button class="btn btn-primary btn-sm" onclick="openUploadModal({{ $folder->id }})">
            <i class="bi bi-cloud-upload-fill me-1"></i>Upload Here
        </button>
        @endif
    </div>
</div>

{{-- Sub-folders --}}
@if($subFolders->count())
<h6 class="fw-bold mb-3"><i class="bi bi-folder-fill text-warning me-2"></i>Sub-folders</h6>
<div class="row g-3 mb-4">
    @foreach($subFolders as $sub)
    <div class="col-sm-6 col-lg-4 col-xl-3">
        <a href="{{ route('folder.show', $sub->id) }}" class="dms-folder-card text-decoration-none d-flex align-items-center gap-3">
            <div class="folder-card-icon"><i class="bi bi-folder-fill"></i></div>
            <div class="overflow-hidden">
                <div class="folder-card-name">{{ $sub->name }}</div>
                <div class="folder-card-meta"><i class="bi bi-file me-1"></i>{{ $sub->file_count ?? 0 }} files</div>
            </div>
        </a>
    </div>
    @endforeach
</div>
@endif

{{-- Files table --}}
<div class="d-flex align-items-center justify-content-between mb-3">
    <h6 class="fw-bold mb-0"><i class="bi bi-file-earmark-fill text-primary me-2"></i>Files</h6>
    <span class="text-muted small">{{ $files->count() }} file(s)</span>
</div>

@if($files->isEmpty())
<div class="dms-empty-state">
    <i class="bi bi-cloud-upload display-4 text-muted mb-3 d-block"></i>
    <h5 class="fw-bold">No files yet</h5>
    <p class="text-muted">Be the first to upload a document to this folder.</p>
    {{-- UI-REDESIGN: permission-aware empty-state upload action --}}
    @if(auth()->user()->hasPermission('upload_files'))
    <button class="btn btn-primary" onclick="openUploadModal({{ $folder->id }})">
        <i class="bi bi-cloud-upload-fill me-2"></i>Upload File
    </button>
    @endif
</div>
@else
<div class="card border-0 shadow-sm">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th class="ps-3">File Name</th>
                    <th>Type</th>
                    <th>Size</th>
                    <th>Uploaded By</th>
                    <th>Date</th>
                    <th class="text-end pe-3">Actions</th>
                </tr>
            </thead>
            <tbody>
                @foreach($files as $file)
                <tr>
                    <td class="ps-3">
                        <div class="d-flex align-items-center gap-2">
                            @php
                                $ext = pathinfo($file->name, PATHINFO_EXTENSION);
                                $iconMap = ['pdf'=>'bi-file-pdf text-danger','doc'=>'bi-file-word text-primary','docx'=>'bi-file-word text-primary','xls'=>'bi-file-excel text-success','xlsx'=>'bi-file-excel text-success','ppt'=>'bi-file-ppt text-warning','pptx'=>'bi-file-ppt text-warning','jpg'=>'bi-file-image text-info','jpeg'=>'bi-file-image text-info','png'=>'bi-file-image text-info','txt'=>'bi-file-text text-secondary'];
                                $icon = $iconMap[strtolower($ext)] ?? 'bi-file-earmark text-muted';
                            @endphp
                            <i class="bi {{ $icon }} fs-5"></i>
                            <div>
                                <a href="{{ route('files.show', $file->id) }}" class="fw-semibold text-decoration-none text-dark">
                                    {{ $file->name }}
                                </a>
                                @if($file->checked_out_by)
                                <span class="badge bg-warning text-dark ms-1" style="font-size:10px">Checked Out</span>
                                @endif
                            </div>
                        </div>
                    </td>
                    <td><span class="badge bg-secondary bg-opacity-10 text-secondary">{{ $file->document_type ?? strtoupper($ext) }}</span></td>
                    <td class="text-muted small">{{ number_format($file->file_size / 1024, 1) }} KB</td>
                    <td class="text-muted small">{{ $file->uploadedBy?->name ?? '—' }}</td>
                    <td class="text-muted small">{{ $file->created_at->format('d M Y') }}</td>
                    <td class="text-end pe-3">
                        <div class="d-flex gap-1 justify-content-end">
                            <a href="{{ route('files.show', $file->id) }}" class="btn btn-sm btn-outline-secondary" title="View">
                                <i class="bi bi-eye"></i>
                            </a>
                            <a href="{{ route('files.download', $file->id) }}" class="btn btn-sm btn-outline-primary" title="Download" >
                                <i class="bi bi-download"></i>
                            </a>
                            @if(auth()->user()->hasPermission('edit_files'))
                            <a href="{{ route('files.edit', $file->id) }}" class="btn btn-sm btn-outline-warning" title="Edit">
                                <i class="bi bi-pencil"></i>
                            </a>
                            @endif
                            @if(auth()->user()->hasPermission('delete_files'))
                            <form action="{{ route('files.destroy', $file->id) }}" method="POST" class="d-inline">
                                @csrf @method('DELETE')
                                <button type="submit" class="btn btn-sm btn-outline-danger" title="Delete"
                                        onclick="return confirm('Delete {{ addslashes($file->name) }}?')">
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
@endif

@endsection
