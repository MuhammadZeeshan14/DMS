{{--
  Shared file results table (Recent, Search, Advanced Search).
  Expects: $files (iterable of File models with uploadedBy, folder)
  Optional: $showFolder (bool, default true), $showTags (bool, default false),
            $dateLabel (string, default 'Date'), $emptyTitle, $emptySub, $emptyIcon
--}}
@php
    $showFolder = $showFolder ?? true;
    $showTags   = $showTags ?? false;
    $dateLabel  = $dateLabel ?? 'Date';
    $emptyTitle = $emptyTitle ?? 'No files found';
    $emptySub   = $emptySub ?? 'Nothing to show here yet.';
    $emptyIcon  = $emptyIcon ?? 'bi-folder2-open';
    $isEmpty    = $files instanceof \Illuminate\Contracts\Pagination\Paginator
        ? $files->isEmpty()
        : (is_countable($files) ? count($files) === 0 : empty($files));
@endphp

@if($isEmpty)
    <div class="dms-empty-state text-center py-5">
        <i class="bi {{ $emptyIcon }} display-4 text-muted mb-3 d-block"></i>
        <h5 class="fw-bold">{{ $emptyTitle }}</h5>
        <p class="text-muted mb-0">{{ $emptySub }}</p>
    </div>
@else
    <div class="card border-0 shadow-sm file-results-card">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 file-results-table">
                <thead class="table-light">
                    <tr>
                        <th class="ps-3">File Name</th>
                        <th>Type</th>
                        @if($showFolder)<th>Folder</th>@endif
                        <th>Size</th>
                        <th>Uploaded By</th>
                        <th>{{ $dateLabel }}</th>
                        <th class="text-end pe-3">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($files as $file)
                        @php
                            $ext = pathinfo($file->name, PATHINFO_EXTENSION);
                            $iconMap = [
                                'pdf'  => 'bi-file-earmark-pdf text-danger',
                                'doc'  => 'bi-file-earmark-word text-primary',
                                'docx' => 'bi-file-earmark-word text-primary',
                                'xls'  => 'bi-file-earmark-excel text-success',
                                'xlsx' => 'bi-file-earmark-excel text-success',
                                'ppt'  => 'bi-file-earmark-ppt text-warning',
                                'pptx' => 'bi-file-earmark-ppt text-warning',
                                'jpg'  => 'bi-file-earmark-image text-info',
                                'jpeg' => 'bi-file-earmark-image text-info',
                                'png'  => 'bi-file-earmark-image text-info',
                                'gif'  => 'bi-file-earmark-image text-info',
                                'txt'  => 'bi-file-earmark-text text-secondary',
                                'csv'  => 'bi-file-earmark-spreadsheet text-success',
                                'zip'  => 'bi-file-earmark-zip text-secondary',
                            ];
                            $icon = $iconMap[strtolower($ext)] ?? 'bi-file-earmark text-muted';
                            $sizeKb = ($file->file_size ?? 0) / 1024;
                            $sizeLabel = $sizeKb >= 1024
                                ? number_format($sizeKb / 1024, 1) . ' MB'
                                : number_format($sizeKb, 1) . ' KB';
                        @endphp
                        <tr>
                            <td class="ps-3">
                                <div class="d-flex align-items-start gap-2">
                                    <i class="bi {{ $icon }} fs-5 flex-shrink-0 mt-1"></i>
                                    <div class="min-w-0">
                                        <a href="{{ route('files.show', $file->id) }}"
                                           class="fw-semibold text-decoration-none text-dark file-results-name">
                                            {{ $file->name }}
                                        </a>
                                        @php
                                            $tagStr = $file->relationLoaded('metadata')
                                                ? ($file->getMeta('tags') ?? '')
                                                : ($file->tags ?? '');
                                        @endphp
                                        @if($showTags && $tagStr !== '' && $tagStr !== null)
                                            <div class="file-results-tags mt-1">
                                                @foreach(array_filter(array_map('trim', explode(',', (string) $tagStr))) as $tag)
                                                    <span class="badge rounded-pill bg-primary bg-opacity-10 text-primary">{{ $tag }}</span>
                                                @endforeach
                                            </div>
                                        @endif
                                        @if($file->checked_out_by ?? false)
                                            <span class="badge bg-warning text-dark ms-1" style="font-size:10px">Checked Out</span>
                                        @endif
                                    </div>
                                </div>
                            </td>
                            <td>
                                <span class="badge bg-secondary bg-opacity-10 text-secondary">
                                    {{ $file->document_type ?? (strtoupper($ext) ?: '—') }}
                                </span>
                            </td>
                            @if($showFolder)
                                <td class="text-muted small">
                                    @if($file->folder)
                                        <a href="{{ route('folder.show', $file->folder->id) }}" class="text-decoration-none text-muted">
                                            <i class="bi bi-folder2 me-1"></i>{{ $file->folder->name }}
                                        </a>
                                    @else
                                        —
                                    @endif
                                </td>
                            @endif
                            <td class="text-muted small text-nowrap">{{ $sizeLabel }}</td>
                            <td class="text-muted small">{{ $file->uploadedBy?->name ?? '—' }}</td>
                            <td class="text-muted small text-nowrap">
                                <span title="{{ $file->created_at?->format('d M Y H:i') }}">
                                    {{ $file->updated_at?->diffForHumans() ?? $file->created_at?->format('d M Y') }}
                                </span>
                            </td>
                            <td class="text-end pe-3">
                                <div class="d-flex gap-1 justify-content-end">
                                    <a href="{{ route('files.show', $file->id) }}"
                                       class="btn btn-sm btn-outline-secondary" title="View">
                                        <i class="bi bi-eye"></i>
                                    </a>
                                    <a href="{{ route('files.download', $file->id) }}"
                                       class="btn btn-sm btn-outline-primary" title="Download">
                                        <i class="bi bi-download"></i>
                                    </a>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endif
