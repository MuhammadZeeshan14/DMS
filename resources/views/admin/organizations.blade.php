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
.subdept-badge { background:#e0e7ff; color:#3730a3; border-radius:4px; padding:1px 7px; font-size:11px; margin-left:6px; }
.add-inline-form { display:none; padding:8px 12px; background:#f9fafb; border-top:1px solid #f3f4f6; }
.add-inline-form.show { display:flex; gap:8px; align-items:center; flex-wrap:wrap; }
.add-inline-form input { border:1px solid #d1d5db; border-radius:6px; padding:6px 10px; font-size:13px; flex:1; min-width:150px; outline:none; }
.add-inline-form input:focus { border-color:#4f46e5; }
</style>
@endpush

@section('content')

{{-- UI-REDESIGN START: standardized organization management heading --}}
<x-ui.page-header title="Organization hierarchy" kicker="Administration" description="Manage organizations, companies, offices, departments, and sub-departments." icon="bi-diagram-3" />
{{-- UI-REDESIGN END --}}

<div class="d-flex align-items-center justify-content-between mb-4">
    <p class="text-muted mb-0">Manage your organization hierarchy: Organization → Company → Office → Department → Sub-Department</p>
    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addOrgModal">
        <i class="bi bi-building-add me-2"></i>New Organization
    </button>
</div>

@if($organizations->isEmpty())
<div class="dms-empty-state">
    <i class="bi bi-building display-4 text-muted mb-3 d-block"></i>
    <h5 class="fw-bold">No organizations yet</h5>
    <p class="text-muted">Create your first organization to start building the hierarchy.</p>
    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addOrgModal">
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
                                            <span class="subdept-badge">{{ $sub->name }}</span>
                                        @endforeach
                                    </div>
                                    <div class="d-flex gap-1">
                                        <button class="btn btn-sm btn-outline-secondary py-0 px-2"
                                                onclick="toggleAddSubDept({{ $dept->id }})" title="Add Sub-Department">
                                            <i class="bi bi-plus" style="font-size:12px"></i>
                                        </button>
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

{{-- Add Organization Modal --}}
<div class="modal fade" id="addOrgModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title"><i class="bi bi-building-add me-2"></i>New Organization</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form action="{{ route('admin.organizations.store') }}" method="POST">
                @csrf
                <div class="modal-body">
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
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg me-1"></i>Create Organization</button>
                </div>
            </form>
        </div>
    </div>
</div>

@endsection

@push('scripts')
<script>
function toggleSection(id) {
    const el = document.getElementById(id);
    if (!el) return;
    const isHidden = el.style.display === 'none' || el.style.display === '';
    el.style.display = isHidden ? 'block' : 'none';
    // rotate chevron
    const chevron = document.getElementById('chevron-' + id);
    if (chevron) chevron.style.transform = isHidden ? 'rotate(180deg)' : 'rotate(0)';
}

function toggleAddSubDept(deptId) {
    const form = document.getElementById('subdept-form-' + deptId);
    if (form) form.classList.toggle('show');
}

// Open all org sections by default on page load
document.querySelectorAll('[id^="org-"]').forEach(el => el.style.display = 'block');
</script>
@endpush
