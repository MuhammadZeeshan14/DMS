{{-- resources/views/admin/employee-permissions.blade.php --}}
@extends('layouts.app')
@section('title', 'Permissions — ' . $employee->name)
@section('page-title', 'Manage Permissions')

@push('styles')
<style>
.perm-page { max-width: 860px; }
.back-link { display: inline-flex; align-items: center; gap: 6px; font-size: 13px; color: #4f46e5; text-decoration: none; margin-bottom: 22px; font-weight: 500; }
.back-link:hover { text-decoration: underline; }

/* Employee info card */
.emp-info-card {
    background: #fff;
    border: 1px solid #e5e7eb;
    border-radius: 12px;
    padding: 18px 22px;
    display: flex;
    align-items: center;
    gap: 16px;
    margin-bottom: 24px;
}
.emp-avatar-lg {
    width: 48px; height: 48px; border-radius: 50%;
    background: #4f46e5; color: #fff;
    font-size: 17px; font-weight: 700;
    display: flex; align-items: center; justify-content: center;
    flex-shrink: 0; overflow: hidden;
}
.emp-avatar-lg img { width: 100%; height: 100%; object-fit: cover; }
.emp-meta-name  { font-size: 15px; font-weight: 700; color: #111827; }
.emp-meta-sub   { font-size: 12px; color: #6b7280; margin-top: 2px; }
.badge-role-sm  { display: inline-block; background: #dbeafe; color: #1d4ed8; font-size: 11px; font-weight: 600; padding: 2px 8px; border-radius: 20px; margin-right: 4px; }

/* Permissions table card */
.perm-card {
    background: #fff;
    border: 1px solid #e5e7eb;
    border-radius: 12px;
    overflow: hidden;
    margin-bottom: 24px;
}
.perm-card-header {
    background: #f9fafb;
    padding: 14px 20px;
    border-bottom: 1px solid #e5e7eb;
    font-size: 14px; font-weight: 700; color: #111827;
    display: flex; align-items: center; gap: 8px;
}
.perm-table { width: 100%; border-collapse: collapse; }
.perm-table th {
    background: #f9fafb;
    font-size: 11px; font-weight: 700; color: #6b7280;
    text-transform: uppercase; letter-spacing: .05em;
    padding: 11px 16px; text-align: left;
    border-bottom: 1px solid #e5e7eb;
}
.perm-table td {
    padding: 11px 16px;
    border-bottom: 1px solid #f3f4f6;
    font-size: 13px; color: #374151;
    vertical-align: middle;
}
.perm-table tr:last-child td { border-bottom: none; }
.perm-table tr:hover td { background: #fafafa; }
.perm-code {
    font-family: monospace; font-size: 12px;
    color: #4f46e5; background: #eff6ff;
    padding: 3px 8px; border-radius: 4px;
    display: inline-block;
}
.perm-desc { font-size: 12px; color: #6b7280; margin-top: 2px; }
.perm-check { width: 17px; height: 17px; cursor: pointer; accent-color: #4f46e5; }
.scope-sel {
    font-size: 12px; padding: 4px 8px; border: 1px solid #e5e7eb;
    border-radius: 6px; outline: none; background: #fff;
    font-family: inherit; cursor: pointer; color: #374151;
    transition: border-color .15s;
}
.scope-sel:focus { border-color: #4f46e5; }
.scope-sel:disabled { opacity: .4; cursor: default; }

/* Scope colour pills */
.scope-all   { color: #7c3aed; }
.scope-co    { color: #0369a1; }
.scope-dept  { color: #065f46; }

/* Quick-preset buttons */
.preset-row { padding: 14px 20px; display: flex; gap: 8px; flex-wrap: wrap; border-top: 1px solid #f3f4f6; }
.preset-btn {
    padding: 6px 14px; border: 1px solid #e5e7eb;
    border-radius: 8px; font-size: 12px; font-weight: 600;
    cursor: pointer; background: #fff; font-family: inherit;
    transition: background .15s, border-color .15s; color: #374151;
}
.preset-btn:hover { background: #f3f4f6; border-color: #d1d5db; }

/* Save footer */
.save-bar {
    background: #fff;
    border: 1px solid #e5e7eb;
    border-radius: 12px;
    padding: 16px 22px;
    display: flex; align-items: center; justify-content: space-between;
    gap: 12px;
}
.btn-save {
    background: #4f46e5; color: #fff;
    border: none; border-radius: 8px;
    padding: 10px 28px; font-size: 14px; font-weight: 600;
    cursor: pointer; font-family: inherit;
    transition: background .15s;
}
.btn-save:hover { background: #4338ca; }
.btn-cancel {
    background: none; color: #6b7280;
    border: 1px solid #e5e7eb; border-radius: 8px;
    padding: 10px 20px; font-size: 14px;
    cursor: pointer; font-family: inherit;
    text-decoration: none; display: inline-block;
    transition: background .15s;
}
.btn-cancel:hover { background: #f9fafb; color: #374151; }

.alert-success { background: #dcfce7; color: #166534; border: 1px solid #bbf7d0; border-radius: 10px; padding: 12px 16px; font-size: 13px; margin-bottom: 18px; }
.alert-error   { background: #fef2f2; color: #b91c1c; border: 1px solid #fca5a5; border-radius: 10px; padding: 12px 16px; font-size: 13px; margin-bottom: 18px; }

/* Info callout */
.info-callout {
    background: #eff6ff; border: 1px solid #bfdbfe;
    border-radius: 10px; padding: 12px 16px;
    font-size: 12px; color: #1e40af; margin-bottom: 20px;
    display: flex; gap: 10px; align-items: flex-start;
}
</style>
@endpush

@section('content')

{{-- UI-REDESIGN START: standardized permission management heading --}}
<x-ui.page-header :title="'Permissions for '.$employee->name" kicker="Administration" description="Control the employee’s roles, capabilities, and document access." icon="bi-key" />
{{-- UI-REDESIGN END --}}
<div class="perm-page">

    <a href="{{ route('admin.employees') }}" class="back-link">
        <i class="bi bi-arrow-left"></i> Back to Employees
    </a>

    @if(session('success'))
        <div class="alert-success">✅ {{ session('success') }}</div>
    @endif
    @if(session('error'))
        <div class="alert-error">⚠ {{ session('error') }}</div>
    @endif

    {{-- Employee card --}}
    <div class="emp-info-card">
        <div class="emp-avatar-lg">
            @if($employee->photo_path)
                <img src="{{ asset('storage/'.$employee->photo_path) }}" alt="">
            @else
                {{ strtoupper(substr($employee->name, 0, 2)) }}
            @endif
        </div>
        <div style="flex:1">
            <div class="emp-meta-name">{{ $employee->name }}</div>
            <div class="emp-meta-sub">
                {{ $employee->employee_code }} · {{ $employee->email }} ·
                {{ $employee->subDepartment?->department?->name ?? '—' }} /
                {{ $employee->subDepartment?->name ?? '—' }}
            </div>
            <div style="margin-top:6px">
                @forelse($employee->roles as $role)
                    <span class="badge-role-sm">{{ $role->role_name }}</span>
                @empty
                    <span style="font-size:12px;color:#9ca3af">No roles assigned</span>
                @endforelse
            </div>
        </div>
        <div style="text-align:right">
            <div style="font-size:11px;color:#9ca3af;margin-bottom:4px">Current permissions</div>
            <div style="font-size:22px;font-weight:700;color:#4f46e5">{{ count($grantedIds) }}</div>
            <div style="font-size:11px;color:#9ca3af">of {{ $allPermissions->count() }}</div>
        </div>
    </div>

    <div class="info-callout">
        <i class="bi bi-info-circle-fill" style="flex-shrink:0;font-size:15px;margin-top:1px"></i>
        <div>
            <strong>How permissions work:</strong> Each permission can be scoped to <em>own department</em>,
            <em>entire company</em>, or <em>all organisations</em>. Permissions granted here override the
            role-default set. Use the <strong>Quick Presets</strong> buttons below to reset to a role's defaults.
        </div>
    </div>

    <form action="{{ route('admin.employees.permissions.update', $employee->id) }}" method="POST" id="perms-form">
        @csrf

        <div class="perm-card">
            <div class="perm-card-header">
                <i class="bi bi-shield-fill-check" style="color:#4f46e5"></i>
                Permission Matrix
            </div>

            <table class="perm-table">
                <thead>
                    <tr>
                        <th style="width:36px"></th>
                        <th>Permission</th>
                        <th>Description</th>
                        <th style="width:180px">Data Scope</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($allPermissions as $perm)
                    @php $checked = in_array($perm->id, $grantedIds); $scope = $grantedScopes[$perm->id] ?? 'own_dept'; @endphp
                    <tr id="row-{{ $perm->id }}">
                        <td style="text-align:center">
                            <input type="checkbox" class="perm-check" name="permissions[]"
                                   value="{{ $perm->id }}"
                                   id="perm-{{ $perm->id }}"
                                   {{ $checked ? 'checked' : '' }}
                                   onchange="toggleScope({{ $perm->id }}, this.checked)">
                        </td>
                        <td>
                            <label for="perm-{{ $perm->id }}" style="cursor:pointer">
                                <span class="perm-code">{{ $perm->permission_name }}</span>
                            </label>
                        </td>
                        <td>
                            <div class="perm-desc">{{ $perm->description ?? '—' }}</div>
                        </td>
                        <td>
                            <select name="scopes[{{ $perm->id }}]"
                                    id="scope-{{ $perm->id }}"
                                    class="scope-sel"
                                    {{ !$checked ? 'disabled' : '' }}>
                                <option value="own_dept"  {{ $scope === 'own_dept'  ? 'selected' : '' }}>🏢 Own Department</option>
                                <option value="company"   {{ $scope === 'company'   ? 'selected' : '' }}>🏦 Company-wide</option>
                                <option value="all_org"   {{ $scope === 'all_org'   ? 'selected' : '' }}>🌐 All Organisations</option>
                            </select>
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>

            {{-- Quick Presets --}}
            <div class="preset-row">
                <span style="font-size:12px;color:#6b7280;font-weight:600;align-self:center">Quick Presets:</span>
                <button type="button" class="preset-btn" onclick="applyPreset('Admin')">⚡ Admin</button>
                <button type="button" class="preset-btn" onclick="applyPreset('Manager')">👔 Manager</button>
                <button type="button" class="preset-btn" onclick="applyPreset('Employer')">💼 Employer</button>
                <button type="button" class="preset-btn" onclick="applyPreset('Employee')">👤 Employee</button>
                <button type="button" class="preset-btn" onclick="applyPreset('Viewer')">👁 Viewer</button>
                <button type="button" class="preset-btn" style="color:#dc2626;border-color:#fca5a5" onclick="applyPreset('None')">✕ Clear All</button>
            </div>
        </div>

        <div class="save-bar">
            <div style="font-size:13px;color:#6b7280">
                <i class="bi bi-shield-check me-1"></i>
                Changes take effect immediately on the employee's next request.
            </div>
            <div style="display:flex;gap:10px">
                <a href="{{ route('admin.employees') }}" class="btn-cancel">Cancel</a>
                <button type="submit" class="btn-save">
                    <i class="bi bi-floppy me-1"></i> Save Permissions
                </button>
            </div>
        </div>

    </form>

</div>
@endsection

@push('scripts')
<script>
function toggleScope(permId, enabled) {
    const sel = document.getElementById('scope-' + permId);
    if (sel) sel.disabled = !enabled;
}

const PRESETS = {
    Admin:    { scope: 'all_org',  perms: ['view_files','download_files','upload_files','edit_files','delete_files','manage_permissions','manage_folders','manage_employees','manage_roles','manage_organizations'] },
    Manager:  { scope: 'own_dept', perms: ['view_files','download_files','upload_files','edit_files','delete_files','manage_permissions','manage_folders','manage_employees'] },
    Employer: { scope: 'own_dept', perms: ['view_files','download_files','upload_files'] },
    Employee: { scope: 'own_dept', perms: ['view_files','upload_files','manage_folders'] },
    Viewer:   { scope: 'own_dept', perms: ['view_files','download_files'] },
    None:     { scope: 'own_dept', perms: [] },
};

// Map permission_name → id from server
const permMap = {
    @foreach($allPermissions as $p)
    "{{ $p->permission_name }}": {{ $p->id }},
    @endforeach
};

function applyPreset(role) {
    const preset = PRESETS[role];
    if (!preset) return;

    // Uncheck / disable all first
    document.querySelectorAll('.perm-check').forEach(cb => {
        cb.checked = false;
        const permId = cb.value;
        const sel = document.getElementById('scope-' + permId);
        if (sel) sel.disabled = true;
    });

    // Check the preset perms and set scope
    preset.perms.forEach(name => {
        const id = permMap[name];
        if (!id) return;
        const cb  = document.getElementById('perm-' + id);
        const sel = document.getElementById('scope-' + id);
        if (cb)  { cb.checked = true; }
        if (sel) { sel.value = preset.scope; sel.disabled = false; }
    });
}
</script>
@endpush
