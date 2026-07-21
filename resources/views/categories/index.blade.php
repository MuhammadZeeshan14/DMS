@extends('layouts.app')
@section('title', 'Categories')
@section('page-title', 'Categories')

@section('content')
{{-- UI-REDESIGN START: category management page --}}
<x-ui.page-header
    title="Folder categories"
    kicker="Workspace taxonomy"
    description="Create reusable organization-scoped labels for folders, browsing, and reporting."
    icon="bi-tags-fill"
/>

<div class="row g-4">
    <div class="col-lg-4">
        <div class="card border-0 shadow-sm">
            <div class="card-body p-4">
                <h5 class="fw-bold mb-1">Create category</h5>
                <p class="text-muted small mb-3">Use a clear name, a theme color, and an optional Bootstrap icon class.</p>

                <form action="{{ route('categories.store') }}" method="POST">
                    @csrf
                    <div class="mb-3">
                        <label class="form-label fw-semibold small" for="category-name">Name</label>
                        <input type="text" class="form-control @error('name') is-invalid @enderror" id="category-name" name="name" value="{{ old('name') }}" required maxlength="100" placeholder="e.g. Finance">
                        @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold small" for="category-color">Color</label>
                        <input type="color" class="form-control form-control-color @error('color') is-invalid @enderror" id="category-color" name="color" value="{{ old('color', '#3B82F6') }}">
                        @error('color')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold small" for="category-icon">Icon</label>
                        <input type="text" class="form-control @error('icon') is-invalid @enderror" id="category-icon" name="icon" value="{{ old('icon', 'bi-tag-fill') }}" maxlength="50" placeholder="bi-tag-fill">
                        @error('icon')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        <div class="form-text">Example: bi-folder-fill, bi-shield-lock, bi-cash-stack.</div>
                    </div>
                    <button type="submit" class="btn btn-primary w-100">
                        <i class="bi bi-plus-circle me-1"></i>Create category
                    </button>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-8">
        <div class="card border-0 shadow-sm">
            <div class="card-body p-0">
                @if($categories->isEmpty())
                    <div class="dms-empty-state m-3">
                        <i class="bi bi-tags display-5 text-muted mb-3 d-block"></i>
                        <h5 class="fw-bold">No categories yet</h5>
                        <p class="text-muted mb-0">Create your first category to classify folders.</p>
                    </div>
                @else
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th class="ps-3">Category</th>
                                    <th>Folders</th>
                                    <th>Icon</th>
                                    <th class="text-end pe-3">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($categories as $category)
                                <tr>
                                    <td class="ps-3">
                                        <div class="d-flex align-items-center gap-2">
                                            <span class="folder-dot" style="background:{{ $category->color }}"></span>
                                            <strong>{{ $category->name }}</strong>
                                        </div>
                                    </td>
                                    <td><span class="badge bg-secondary bg-opacity-10 text-secondary">{{ $category->folders_count }} folder{{ $category->folders_count === 1 ? '' : 's' }}</span></td>
                                    <td><i class="bi {{ $category->icon ?: 'bi-tag' }}" style="color:{{ $category->color }}"></i> <span class="text-muted small">{{ $category->icon ?: 'bi-tag' }}</span></td>
                                    <td class="text-end pe-3">
                                        <button class="btn btn-sm btn-outline-primary" type="button" data-bs-toggle="collapse" data-bs-target="#edit-category-{{ $category->id }}" aria-expanded="false" aria-controls="edit-category-{{ $category->id }}">
                                            <i class="bi bi-pencil me-1"></i>Edit
                                        </button>
                                        <form action="{{ route('categories.destroy', $category) }}" method="POST" class="d-inline">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-sm btn-outline-danger" {{ $category->folders_count > 0 ? 'disabled' : '' }} onclick="return confirm('Delete category &quot;{{ addslashes($category->name) }}&quot;?')">
                                                <i class="bi bi-trash"></i>
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                                <tr class="collapse" id="edit-category-{{ $category->id }}">
                                    <td colspan="4" class="bg-body-tertiary">
                                        <form action="{{ route('categories.update', $category) }}" method="POST" class="row g-2 align-items-end">
                                            @csrf
                                            @method('PUT')
                                            <div class="col-md-5">
                                                <label class="form-label small fw-semibold" for="category-name-{{ $category->id }}">Name</label>
                                                <input type="text" class="form-control form-control-sm" id="category-name-{{ $category->id }}" name="name" value="{{ old('name', $category->name) }}" required maxlength="100">
                                            </div>
                                            <div class="col-md-2">
                                                <label class="form-label small fw-semibold" for="category-color-{{ $category->id }}">Color</label>
                                                <input type="color" class="form-control form-control-color form-control-sm" id="category-color-{{ $category->id }}" name="color" value="{{ old('color', $category->color) }}">
                                            </div>
                                            <div class="col-md-3">
                                                <label class="form-label small fw-semibold" for="category-icon-{{ $category->id }}">Icon</label>
                                                <input type="text" class="form-control form-control-sm" id="category-icon-{{ $category->id }}" name="icon" value="{{ old('icon', $category->icon ?: 'bi-tag-fill') }}" maxlength="50">
                                            </div>
                                            <div class="col-md-2">
                                                <button type="submit" class="btn btn-primary btn-sm w-100">Save</button>
                                            </div>
                                        </form>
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
