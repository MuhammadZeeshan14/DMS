{{-- resources/views/documents/subfolder.blade.php --}}
@extends('layouts.app')

@section('title', $folder->name)
@section('page-title', $folder->name)

@section('content')

{{-- UI-REDESIGN START: standardized sub-folder heading --}}
<x-ui.page-header :title="$folder->name" kicker="Document workspace" description="Find, review, and manage the documents stored in this folder." icon="bi-folder2-open">
    <x-slot:actions>
        {{-- UI-REDESIGN START: subfolder favorite and management actions --}}
        <button type="button" class="btn btn-outline folder-favorite-btn" aria-pressed="{{ $stats['is_favorite'] ? 'true' : 'false' }}"
                onclick="toggleFolderFavorite({{ $folder->id }}, this)">
            <i class="bi {{ $stats['is_favorite'] ? 'bi-star-fill text-warning' : 'bi-star' }}"></i>
            <span>{{ $stats['is_favorite'] ? 'Favorited' : 'Favorite' }}</span>
        </button>
        @if(auth()->user()->hasPermission('manage_folders'))
            <button type="button" class="btn btn-outline" onclick="openCopyFolderModal({{ $folder->id }}, @js($folder->name), {{ $folder->parent_id ?? 'null' }})"><i class="bi bi-copy"></i> Copy</button>
            <a href="{{ route('folder.edit', $folder) }}" class="btn btn-outline"><i class="bi bi-gear"></i> Settings</a>
        @endif
        {{-- UI-REDESIGN END --}}
    </x-slot:actions>
</x-ui.page-header>
{{-- UI-REDESIGN END --}}

{{-- Breadcrumb --}}
<div class="breadcrumb" style="margin-bottom:14px">
    <a href="{{ route('dashboard') }}">Home</a>
    {{-- UI-REDESIGN START: consistent structured breadcrumbs --}}
    @foreach($breadcrumbs as $crumb)
        <span class="bc-sep">›</span>
        <a href="{{ $crumb['url'] }}">{{ $crumb['label'] }}</a>
    @endforeach
    {{-- UI-REDESIGN END --}}
</div>

{{-- Stat cards --}}
<div class="stats-row" style="grid-template-columns:repeat(4,1fr)">
    <div class="stat-card">
        <div class="stat-icon" style="background:#F0FDF4">📄</div>
        <div>
            <div class="stat-num">{{ $stats['total_files'] }}</div>
            <div class="stat-label">Total Files</div>
            <div class="stat-sub">in the subfolder</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon" style="background:#EFF6FF">🗂</div>
        <div>
            <div class="stat-num">{{ $stats['file_types'] }}</div>
            <div class="stat-label">File Types</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon" style="background:#FFF7ED">👤</div>
        <div>
            <div class="stat-num">{{ $stats['owners'] }}</div>
            <div class="stat-label">Owners</div>
            {{-- UI-REDESIGN: recursive owner statistic context --}}
            <div class="stat-sub">Across this folder tree</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon" style="background:#FDF4FF">💾</div>
        <div>
            <div class="stat-num">{{ $stats['total_size'] }}</div>
            <div class="stat-label">Total Size</div>
            @if($stats['last_upload'])
                <div class="stat-sub">Last: {{ \Carbon\Carbon::parse($stats['last_upload'])->format('d M Y') }}</div>
            @endif
        </div>
    </div>
</div>

{{-- File type breakdown --}}
@if($typeBreakdown->isNotEmpty())
    <div class="type-breakdown">
        <div class="type-breakdown-title">🔵 File Type Breakdown</div>
        <div class="type-badges">
            @foreach($typeBreakdown as $type => $count)
                @php
                    $ext  = strtolower(explode('/', $type)[1] ?? $type);
                    $map  = ['pdf'=>'ext-pdf','vnd.openxmlformats-officedocument.spreadsheetml.sheet'=>'ext-excel',
                             'vnd.openxmlformats-officedocument.wordprocessingml.document'=>'ext-word',
                             'vnd.openxmlformats-officedocument.presentationml.presentation'=>'ext-ppt',
                             'jpeg'=>'ext-image','png'=>'ext-image','gif'=>'ext-image','plain'=>'ext-txt'];
                    $cls  = $map[$ext] ?? 'ext-txt';
                    $label= strtoupper(['pdf'=>'PDF','sheet'=>'EXCEL','wordprocessing'=>'DOCX',
                                        'presentation'=>'PPT','jpeg'=>'IMAGE','png'=>'IMAGE',
                                        'gif'=>'IMAGE','plain'=>'TXT'][$ext] ?? $ext);
                @endphp
                <span class="type-badge">
                    <span class="file-ext-badge {{ $cls }}">{{ $label }}</span>
                    {{ $count }} file{{ $count != 1 ? 's' : '' }}
                </span>
            @endforeach
        </div>
    </div>
@endif

{{-- Files table --}}
<div class="section-header">
    <div class="section-title">📄 Files ({{ $files->total() }})</div>
    @if(auth()->user()->hasPermission('upload_files'))
    <button class="btn btn-outline btn-sm" onclick="openUploadModal({{ $folder->id }})">⬆ Upload File</button>
    @endif
</div>

@if($files->isEmpty())
    <div class="empty-state">
        <div class="empty-state-icon">📄</div>
        <div class="empty-state-title">No Files Yet</div>
        <div class="empty-state-sub">Upload files to this folder to get started.</div>
        @if(auth()->user()->hasPermission('upload_files'))
        <button class="btn btn-primary" onclick="openUploadModal({{ $folder->id }})">⬆ Upload First File</button>
        @endif
    </div>
@else
    <div class="table-card">
        <table class="file-table">
            <thead>
                <tr>
                    <th><input type="checkbox" id="select-all" onchange="toggleAll(this)"></th>
                    <th>FILE NAME</th>
                    <th>FILE ID</th>
                    <th>TYPE</th>
                    <th>OWNER</th>
                    <th>DATE</th>
                    <th>SIZE</th>
                    <th>ACTIONS</th>
                </tr>
            </thead>
            <tbody>
                @foreach($files as $file)
                    @php
                        $ext  = strtolower(pathinfo($file->name, PATHINFO_EXTENSION));
                        $extMap = ['pdf'=>'ext-pdf','xlsx'=>'ext-excel','xls'=>'ext-excel',
                                   'docx'=>'ext-word','doc'=>'ext-word','pptx'=>'ext-ppt',
                                   'ppt'=>'ext-ppt','png'=>'ext-image','jpg'=>'ext-image',
                                   'jpeg'=>'ext-image','gif'=>'ext-image','txt'=>'ext-txt'];
                        $extCls = $extMap[$ext] ?? 'ext-txt';
                        $icons  = ['pdf'=>'📄','xlsx'=>'📊','xls'=>'📊','docx'=>'📝','doc'=>'📝',
                                   'pptx'=>'📊','ppt'=>'📊','png'=>'🖼','jpg'=>'🖼','jpeg'=>'🖼',
                                   'gif'=>'🖼','txt'=>'📋'];
                        $icon   = $icons[$ext] ?? '📄';
                    @endphp
                    <tr>
                        <td><input type="checkbox" class="row-check" value="{{ $file->id }}"></td>
                        <td>
                            <div class="file-name-cell">
                                <span class="file-icon">{{ $icon }}</span>
                                <a href="{{ route('files.show', $file->id) }}" class="file-link">
                                    {{ Str::limit($file->name, 40) }}
                                </a>
                                @if($file->checked_out_by)
                                    <span class="badge-locked" title="Checked out by {{ $file->checkedOutBy?->name }}">🔒</span>
                                @endif
                                @if($file->version > 1)
                                    <span class="badge-version">v{{ $file->version }}</span>
                                @endif
                            </div>
                        </td>
                        <td>
                            <span class="file-id-badge">{{ $file->getMeta('file_id') ?? ('File#' . $file->id) }}</span>
                        </td>
                        <td><span class="file-ext-badge {{ $extCls }}">{{ strtoupper($ext) }}</span></td>
                        <td class="text-muted">{{ $file->uploadedBy?->name ?? '—' }}</td>
                        <td class="text-muted text-sm">{{ $file->created_at->format('d M Y') }}</td>
                        <td class="text-sm">{{ $file->file_size_formatted }}</td>
                        <td>
                            <div class="file-actions">
                                {{-- Download --}}
                                <a href="{{ route('files.download', $file->id) }}"
                                   class="action-btn" title="Download">⬇</a>

                                {{-- Preview --}}
                                <a href="{{ route('files.show', $file->id) }}"
                                   class="action-btn" title="Preview">👁</a>

                                {{-- Check out / Check in --}}
                                @if($file->checked_out_by === auth()->id())
                                    <button class="action-btn" title="Check In"
                                            onclick="openCheckinModal({{ $file->id }})">↩</button>
                                @elseif(!$file->checked_out_by)
                                    <form action="{{ route('files.checkout', $file->id) }}" method="POST" style="display:inline">
                                        @csrf
                                        <button type="submit" class="action-btn" title="Check Out">↗</button>
                                    </form>
                                @endif

                                {{-- Edit --}}
                                <a href="{{ route('files.edit', $file->id) }}"
                                   class="action-btn" title="Edit details">✏️</a>

                                {{-- Delete --}}
                                <form action="{{ route('files.destroy', $file->id) }}" method="POST"
                                      style="display:inline"
                                      onsubmit="return confirm('Delete {{ addslashes($file->name) }}?')">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="action-btn action-btn-danger" title="Delete">🗑</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        {{-- Pagination --}}
        @if($files->hasPages())
            <div class="pagination-bar">
                {{ $files->links() }}
            </div>
        @endif
    </div>
@endif

@endsection

@push('scripts')
<script>
// Select all checkboxes
function toggleAll(master) {
    document.querySelectorAll('.row-check').forEach(cb => cb.checked = master.checked);
}

// NOTE: openUploadModal is defined in dms.js — do NOT redefine it here.
// The global version correctly sets the folder ID, resets the form,
// loads the folder dropdown, and opens the modal with the 'active' class.
</script>
@endpush
