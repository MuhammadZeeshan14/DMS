@extends('layouts.app')
@section('title', 'Backups')
@section('page-title', 'Backups')

@section('content')
{{-- UI-REDESIGN START: backup and restore management page --}}
<x-ui.page-header
    title="Backup & restore"
    kicker="Administration"
    description="Create portable DMS backup packages, download them, and validate restore packages before applying them."
    icon="bi-database-fill-gear"
/>

<div class="row g-4">
    <div class="col-lg-4">
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-body p-4">
                <h5 class="fw-bold mb-1">Create backup</h5>
                <p class="text-muted small mb-3">Packages include database rows, a manifest, and stored document files from the active filesystem disk.</p>
                <form action="{{ route('admin.backups.store') }}" method="POST">
                    @csrf
                    <button type="submit" class="btn btn-primary w-100">
                        <i class="bi bi-cloud-arrow-down-fill me-1"></i>Create backup package
                    </button>
                </form>
            </div>
        </div>

        <div class="card border-0 shadow-sm">
            <div class="card-body p-4">
                <h5 class="fw-bold mb-1">Restore package</h5>
                <p class="text-muted small mb-3">Upload a `.zip` backup to validate it. To apply it, check the apply option and type the confirmation phrase.</p>
                <form action="{{ route('admin.backups.restore') }}" method="POST" enctype="multipart/form-data">
                    @csrf
                    <div class="mb-3">
                        <label class="form-label fw-semibold small" for="backup-file">Backup file</label>
                        <input class="form-control" id="backup-file" name="backup" type="file" accept=".zip" required>
                    </div>
                    <div class="form-check mb-3">
                        <input class="form-check-input" type="checkbox" value="1" id="apply-restore" name="apply_restore">
                        <label class="form-check-label" for="apply-restore">Apply restore after validation</label>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold small" for="restore-confirmation">Confirmation phrase</label>
                        <input class="form-control" id="restore-confirmation" name="confirmation" type="text" placeholder="RESTORE DATA">
                        <div class="form-text">Required only when applying a restore. Validation alone is non-destructive.</div>
                    </div>
                    <button type="submit" class="btn btn-outline w-100">
                        <i class="bi bi-shield-check me-1"></i>Validate / restore
                    </button>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-8">
        <div class="card border-0 shadow-sm">
            <div class="card-body p-0">
                @if(empty($backups))
                    <div class="dms-empty-state m-3">
                        <i class="bi bi-database display-5 text-muted mb-3 d-block"></i>
                        <h5 class="fw-bold">No backup packages yet</h5>
                        <p class="text-muted mb-0">Create a backup to capture the current database and stored files.</p>
                    </div>
                @else
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th class="ps-3">Backup</th>
                                    <th>Captured</th>
                                    <th>Contents</th>
                                    <th>Checksum</th>
                                    <th class="text-end pe-3">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($backups as $backup)
                                <tr>
                                    <td class="ps-3">
                                        <div class="fw-semibold">{{ $backup['filename'] }}</div>
                                        <div class="text-muted small">{{ number_format($backup['size'] / 1024, 1) }} KB</div>
                                    </td>
                                    <td class="text-muted small">{{ \Carbon\Carbon::parse($backup['created_at'])->format('d M Y H:i') }}</td>
                                    <td>
                                        <span class="badge bg-secondary bg-opacity-10 text-secondary">{{ $backup['table_count'] ?? '—' }} tables</span>
                                        <span class="badge bg-secondary bg-opacity-10 text-secondary">{{ $backup['storage_file_count'] ?? '—' }} files</span>
                                    </td>
                                    <td><code class="small">{{ substr($backup['checksum'], 0, 12) }}</code></td>
                                    <td class="text-end pe-3">
                                        <a href="{{ route('admin.backups.download', $backup['filename']) }}" class="btn btn-sm btn-outline-primary">
                                            <i class="bi bi-download me-1"></i>Download
                                        </a>
                                    </td>
                                </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </div>
    </div>
</div>
{{-- UI-REDESIGN END --}}
@endsection
