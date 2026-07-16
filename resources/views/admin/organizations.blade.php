@extends('layouts.app')
@section('title', 'Organization Management')
@section('page-title', 'Organization Management')

@push('styles')
<style>
.org-tree { }
.org-card { background:#fff; border:1px solid #e5e7eb; border-radius:12px; margin-bottom:16px; overflow:hidden; }
.org-header { background:linear-gradient(135deg,#4f46e5,#7c3aed); color:#fff; padding:14px 20px; display:flex; align-items:center; gap:12px; cursor:pointer; }
.org-header h6 { margin:0; font-weight:700; font-size:15px; }
.org-header .badge-count { background:rgba(255,255,255,.2); border-radius:20px; padding:2px 10px; font-size:12px; }
.company-row { border-left:3px solid #818cf8; margin:0 16px 12px; border-radius:8px; background:#f8f9ff; }
.company-header { padding:10px 14px; display:flex; align-items:center; gap:8px; cursor:pointer; }
.company-header span { font-weight:600; font-size:13.5px; color:#3730a3; }
.office-row { margin:0 14px 8px; background:#fff; border:1px solid #e5e7eb; border-radius:8px; }
.office-header { padding:8px 12px; display:flex; align-items:center; gap:8px; cursor:pointer; }
.dept-list { padding:0 12px 8px; }
.dept-item { display:flex; align-items:center; justify-content:space-between; padding:6px 10px; border-radius:6px; font-size:13px; }
.dept-item:hover { background:#f3f4f6; }
.subdept-badge { background:#e0e7ff; color:#3730a3; border-radius:4px; padding:1px 7px; font-size:11px; margin-left:6px; display:inline-flex; align-items:center; gap:4px; }
.btn-delete-inline { border:none; background:transparent; color:inherit; opacity:.7; padding:0 2px; line-height:1; font-size:11px; }
.btn-delete-inline:hover { opacity:1; color:#dc3545; }
.add-inline-form { display:none; padding:8px 12px; background:#f9fafb; border-top:1px solid #f3f4f6; }
.add-inline-form.show { display:flex; gap:8px; align-items:center; flex-wrap:wrap; }
.add-inline-form input { border:1px solid #d1d5db; border-radius:6px; padding:6px 10px; font-size:13px; flex:1; min-width:150px; outline:none; }
.add-inline-form input:focus { border-color:#4f46e5; }
</style>
@endpush

@section('content')

<div class="d-flex align-items-center justify-content-between mb-4">
    <p class="text-muted mb-0">Manage your organization hierarchy: Organization → Company → Office → Department → Sub-Department</p>
    <button type="button" class="btn btn-primary" onclick="openModal('add-org-modal')">
        <i class="bi bi-building-add me-2"></i>New Organization
    </button>
</div>

@if($organizations->isEmpty())
<div class="dms-empty-state">
    <i class="bi bi-building display-4 text-muted mb-3 d-block"></i>
    <h5 class="fw-bold">No organizations yet</h5>
    <p class="text-muted">Create your first organization to start building the hierarchy.</p>
    <button type="button" class="btn btn-primary" onclick="openModal('add-org-modal')">
        <i class="bi bi-building-add me-2"></i>Create Organization
    </button>
</div>
@else
<div class="org-tree">
    @foreach($organizations as $org)
    <div class="org-card">
        <div class="org-header" onclick="toggleSection('org-{{ $org->id }}')">
            <i class="bi bi-building-fill fs-5"></i>
            <div class="flex-grow-1">
                <h6>{{ $org->name }}</h6>
                <div style="font-size:12px;opacity:.8">{{ $org->org_code }}</div>
            </div>
            <span class="badge-count">{{ $org->companies->count() }} companies</span>
            <form action="{{ route('admin.organizations.destroy', $org->id) }}" method="POST" class="ms-2"
                  onclick="event.stopPropagation()"
                  onsubmit="return confirm('Delete organization &quot;{{ addslashes($org->name) }}&quot;? This cannot be undone.')">
                @csrf @method('DELETE')
                <button type="submit" class="btn btn-sm btn-outline-light py-0 px-2" title="Delete organization">
                    <i class="bi bi-trash"></i>
                </button>
            </form>
            <i class="bi bi-chevron-down ms-2" id="chevron-org-{{ $org->id }}"></i>
        </div>

        <div id="org-{{ $org->id }}" style="padding:16px">
            {{-- Add Company form --}}
            <form action="{{ route('admin.organizations.company.store', $org->id) }}" method="POST" class="d-flex gap-2 mb-3 flex-wrap">
                @csrf
                <input type="text" name="name" class="form-control form-control-sm" style="max-width:200px" placeholder="New company name" required>
                <input type="text" name="company_code" class="form-control form-control-sm" style="max-width:150px" placeholder="Code e.g. COMP-002" required>
                <button class="btn btn-sm btn-outline-primary"><i class="bi bi-plus-lg me-1"></i>Add Company</button>
            </form>

            @forelse($org->companies as $company)
            <div class="company-row">
                <div class="company-header" onclick="toggleSection('company-{{ $company->id }}')">
                    <i class="bi bi-bank text-indigo"></i>
                    <span>{{ $company->name }}</span>
                    <span class="text-muted small ms-1">({{ $company->company_code }})</span>
                    <span class="ms-auto text-muted small me-2">{{ $company->offices->count() }} offices</span>
                    <form action="{{ route('admin.companies.destroy', $company->id) }}" method="POST" class="me-1"
                          onclick="event.stopPropagation()"
                          onsubmit="return confirm('Delete company &quot;{{ addslashes($company->name) }}&quot;? This cannot be undone.')">
                        @csrf @method('DELETE')
                        <button type="submit" class="btn btn-sm btn-outline-danger py-0 px-2" title="Delete company">
                            <i class="bi bi-trash" style="font-size:12px"></i>
                        </button>
                    </form>
                    <i class="bi bi-chevron-right" id="chevron-company-{{ $company->id }}"></i>
                </div>

                <div id="company-{{ $company->id }}" style="display:none;padding:8px 14px 12px">
                    {{-- Add Office --}}
                    <form action="{{ route('admin.offices.store', $company->id) }}" method="POST" class="d-flex gap-2 mb-2 flex-wrap">
                        @csrf
                        <input type="text" name="name" class="form-control form-control-sm" style="max-width:200px" placeholder="New office name" required>
                        <input type="text" name="location" class="form-control form-control-sm" style="max-width:160px" placeholder="Location (optional)">
                        <button class="btn btn-sm btn-outline-secondary"><i class="bi bi-plus-lg me-1"></i>Add Office</button>
                    </form>

                    @forelse($company->offices as $office)
                    <div class="office-row">
                        <div class="office-header" onclick="toggleSection('office-{{ $office->id }}')">
                            <i class="bi bi-geo-alt-fill text-warning"></i>
                            <span class="fw-medium small">{{ $office->name }}</span>
                            @if($office->location)<span class="text-muted small ms-1">· {{ $office->location }}</span>@endif
                            <span class="ms-auto text-muted" style="font-size:11px">{{ $office->departments->count() }} depts</span>
                            <form action="{{ route('admin.offices.destroy', $office->id) }}" method="POST" class="ms-2"
                                  onclick="event.stopPropagation()"
                                  onsubmit="return confirm('Delete office &quot;{{ addslashes($office->name) }}&quot;? This cannot be undone.')">
                                @csrf @method('DELETE')
                                <button type="submit" class="btn btn-sm btn-outline-danger py-0 px-2" title="Delete office">
                                    <i class="bi bi-trash" style="font-size:11px"></i>
                                </button>
                            </form>
                        </div>

                        <div id="office-{{ $office->id }}" style="display:none;padding:8px 12px 10px">
                            {{-- Add Department --}}
                            <form action="{{ route('admin.departments.store', $office->id) }}" method="POST" class="d-flex gap-2 mb-2 flex-wrap">
                                @csrf
                                <input type="text" name="name" class="form-control form-control-sm" style="max-width:200px" placeholder="New department name" required>
                                <button class="btn btn-sm btn-outline-secondary btn-sm"><i class="bi bi-plus-lg me-1"></i>Add Dept</button>
                            </form>

                            <div class="dept-list">
                                @forelse($office->departments as $dept)
                                <div class="dept-item">
                                    <div>
                                        <i class="bi bi-diagram-2 text-muted me-2"></i>
                                        <span class="fw-medium">{{ $dept->name }}</span>
                                        @foreach($dept->subDepartments as $sub)
                                            <span class="subdept-badge">
                                                {{ $sub->name }}
                                                <form action="{{ route('admin.subdepartments.destroy', $sub->id) }}" method="POST" class="d-inline"
                                                      onclick="event.stopPropagation()"
                                                      onsubmit="return confirm('Delete sub-department &quot;{{ addslashes($sub->name) }}&quot;?')">
                                                    @csrf @method('DELETE')
                                                    <button type="submit" class="btn-delete-inline" title="Delete sub-department">&times;</button>
                                                </form>
                                            </span>
                                        @endforeach
                                    </div>
                                    <div class="d-flex gap-1">
                                        <button class="btn btn-sm btn-outline-secondary py-0 px-2"
                                                onclick="event.stopPropagation(); toggleAddSubDept({{ $dept->id }})" title="Add Sub-Department">
                                            <i class="bi bi-plus" style="font-size:12px"></i>
                                        </button>
                                        <form action="{{ route('admin.departments.destroy', $dept->id) }}" method="POST"
                                              onclick="event.stopPropagation()"
                                              onsubmit="return confirm('Delete department &quot;{{ addslashes($dept->name) }}&quot;? This cannot be undone.')">
                                            @csrf @method('DELETE')
                                            <button type="submit" class="btn btn-sm btn-outline-danger py-0 px-2" title="Delete department">
                                                <i class="bi bi-trash" style="font-size:12px"></i>
                                            </button>
                                        </form>
                                    </div>
                                </div>
                                {{-- Add Sub-Department inline --}}
                                <form id="subdept-form-{{ $dept->id }}" class="add-inline-form"
                                      action="{{ route('admin.subdepartments.store', $dept->id) }}" method="POST">
                                    @csrf
                                    <input type="text" name="name" placeholder="Sub-department name" required>
                                    <button type="submit" class="btn btn-sm btn-primary">Add</button>
                                    <button type="button" class="btn btn-sm btn-secondary" onclick="toggleAddSubDept({{ $dept->id }})">Cancel</button>
                                </form>
                                @empty
                                    <div class="text-muted small py-2 ps-2">No departments yet.</div>
                                @endforelse
                            </div>
                        </div>
                    </div>
                    @empty
                        <div class="text-muted small py-2">No offices yet.</div>
                    @endforelse
                </div>
            </div>
            @empty
                <div class="text-muted small">No companies yet. Add one above.</div>
            @endforelse
        </div>
    </div>
    @endforeach
</div>
@endif

{{-- Add Organization Modal (dms-modal — same pattern as upload/reject) --}}
<div class="modal-overlay" id="add-org-modal" onclick="closeOnOverlay(event, 'add-org-modal')">
    <div class="dms-modal" style="max-width:480px" onclick="event.stopPropagation()">
        <form action="{{ route('admin.organizations.store') }}" method="POST">
            @csrf
            <div class="dms-modal-header" style="background:linear-gradient(135deg,#4f46e5,#7c3aed);color:#fff;border-radius:12px 12px 0 0;margin:-1px -1px 0">
                <div class="dms-modal-title" style="color:#fff"><i class="bi bi-building-add me-2"></i>New Organization</div>
                <button type="button" class="dms-modal-close" style="color:#fff" onclick="closeModal('add-org-modal')">✕</button>
            </div>
            <div class="dms-modal-body">
                <div class="mb-3">
                    <label class="form-label fw-medium">Organization Name <span class="text-danger">*</span></label>
                    <input type="text" name="name" class="form-control" placeholder="e.g. Acme Corporation" required>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-medium">Organization Code <span class="text-danger">*</span></label>
                    <input type="text" name="org_code" class="form-control" placeholder="e.g. ORG-002" required>
                    <div class="form-text">Must be unique. Used as identifier.</div>
                </div>
            </div>
            <div class="dms-modal-footer">
                <button type="button" class="btn btn-outline" onclick="closeModal('add-org-modal')">Cancel</button>
                <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg me-1"></i>Create Organization</button>
            </div>
        </form>
    </div>
</div>

@endsection

@push('scripts')
<script>
function toggleSection(id) {
    const el = document.getElementById(id);
    if (!el) return;
    const isHidden = el.style.display === 'none' || getComputedStyle(el).display === 'none';
    el.style.display = isHidden ? 'block' : 'none';
    const chevron = document.getElementById('chevron-' + id);
    if (chevron) chevron.style.transform = isHidden ? 'rotate(90deg)' : 'rotate(0)';
}

function openSection(id) {
    const el = document.getElementById(id);
    if (!el) return;
    el.style.display = 'block';
    const chevron = document.getElementById('chevron-' + id);
    if (chevron) chevron.style.transform = 'rotate(90deg)';
}

function toggleAddSubDept(deptId) {
    const form = document.getElementById('subdept-form-' + deptId);
    if (form) form.classList.toggle('show');
}

document.addEventListener('DOMContentLoaded', function () {
    // Always show org roots
    document.querySelectorAll('[id^="org-"]').forEach(el => {
        if (el.id.match(/^org-\d+$/)) el.style.display = 'block';
    });

    const params = new URLSearchParams(window.location.search);
    const expandOrg = params.get('expand_org');
    const expandCompany = params.get('expand_company');
    const expandOffice = params.get('expand_office');
    const highlightDept = params.get('highlight_dept');

    if (expandOrg) openSection('org-' + expandOrg);
    if (expandCompany) openSection('company-' + expandCompany);
    if (expandOffice) openSection('office-' + expandOffice);
    if (highlightDept) {
        const form = document.getElementById('subdept-form-' + highlightDept);
        if (form) form.classList.add('show');
        const item = form?.previousElementSibling;
        if (item) {
            item.style.background = '#ecfdf5';
            item.scrollIntoView({ behavior: 'smooth', block: 'center' });
            setTimeout(() => { item.style.background = ''; }, 2500);
        }
    }
});
</script>
@endpush