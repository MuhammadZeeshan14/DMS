@extends('layouts.app')
@section('title', 'Add Employee')
@section('page-title', 'Add New Employee')

@push('styles')
<style>
/* Fix Bootstrap .card conflicting with DMS custom card styles on this page */
.emp-form-card {
    background: #fff;
    border: 1px solid #e5e7eb;
    border-radius: 12px;
    margin-bottom: 20px;
    overflow: hidden;
}
.emp-form-card-header {
    background: #f9fafb;
    padding: 14px 20px;
    border-bottom: 1px solid #e5e7eb;
    font-size: 14px;
    font-weight: 700;
    color: #111827;
    display: flex;
    align-items: center;
    gap: 8px;
}
.emp-form-card-body { padding: 20px; }
.dms-form-grid-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; }
.dms-form-grid-3 { display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 16px; }
@media (max-width: 640px) {
    .dms-form-grid-2, .dms-form-grid-3 { grid-template-columns: 1fr; }
}
.dms-form-group { display: flex; flex-direction: column; gap: 5px; }
.dms-form-group label { font-size: 12px; font-weight: 600; color: #374151; }
.dms-form-group input,
.dms-form-group select {
    border: 1.5px solid #e5e7eb; border-radius: 8px;
    padding: 9px 12px; font-size: 13px; font-family: inherit;
    outline: none; transition: border-color .2s, box-shadow .2s;
    background: #fff; color: #111827; width: 100%;
}
.dms-form-group input:focus,
.dms-form-group select:focus {
    border-color: #4f46e5; box-shadow: 0 0 0 3px rgba(79,70,229,.1);
}
.dms-form-group input.error,
.dms-form-group select.error { border-color: #dc2626; }
.field-error { font-size: 11px; color: #dc2626; margin-top: 2px; }
.role-checks { display: flex; flex-wrap: wrap; gap: 12px; margin-top: 4px; }
.dms-role-check-item { display: flex; align-items: center; gap: 7px; font-size: 13px; cursor: pointer; }
.dms-role-check-item input { width: 15px; height: 15px; cursor: pointer; accent-color: #4f46e5; }
.dms-pw-bar { height: 4px; background: #e5e7eb; border-radius: 2px; margin-top: 5px; overflow: hidden; }
.dms-pw-bar-fill { height: 100%; width: 0%; transition: width .3s, background .3s; border-radius: 2px; }
.dms-form-hint { font-size: 11px; color: #9ca3af; margin-top: 3px; }
.dms-toggle-switch { display: flex; align-items: center; gap: 10px; }
.dms-toggle-switch input[type=checkbox] { width: 18px; height: 18px; accent-color: #4f46e5; cursor: pointer; }
</style>
@endpush

@section('content')
<div style="max-width:760px;width:100%;box-sizing:border-box">

    <div style="margin-bottom:18px">
        <a href="{{ route('admin.employees') }}" class="btn btn-outline btn-sm">
            <i class="bi bi-arrow-left me-1"></i>Back to Employees
        </a>
    </div>

    @if($errors->any())
        <div style="background:#fef2f2;color:#b91c1c;border:1px solid #fca5a5;border-radius:10px;padding:12px 16px;font-size:13px;margin-bottom:18px">
            <ul style="margin:0;padding-left:18px">
                @foreach($errors->all() as $err)<li>{{ $err }}</li>@endforeach
            </ul>
        </div>
    @endif

    <form action="{{ route('admin.employees.store') }}" method="POST" id="emp-form">
        @csrf

        {{-- Personal Information --}}
        <div class="emp-form-card">
            <div class="emp-form-card-header">
                <i class="bi bi-person-fill text-primary"></i> Personal Information
            </div>
            <div class="emp-form-card-body">
                <div class="dms-form-grid-2">
                    <div class="dms-form-group">
                        <label>Full Name <span style="color:#dc2626">*</span></label>
                        <input type="text" name="name" value="{{ old('name') }}"
                               placeholder="John Smith" required
                               class="{{ $errors->has('name') ? 'error' : '' }}">
                        @error('name')<div class="field-error">{{ $message }}</div>@enderror
                    </div>
                    <div class="dms-form-group">
                        <label>Email Address <span style="color:#dc2626">*</span></label>
                        <input type="email" name="email" value="{{ old('email') }}"
                               placeholder="john@company.com" required
                               class="{{ $errors->has('email') ? 'error' : '' }}">
                        @error('email')<div class="field-error">{{ $message }}</div>@enderror
                    </div>
                    <div class="dms-form-group">
                        <label>Phone Number</label>
                        <input type="text" name="phone" value="{{ old('phone') }}"
                               placeholder="+92 300 0000000">
                    </div>
                    <div class="dms-form-group">
                        <label>Designation</label>
                        <input type="text" name="designation" value="{{ old('designation') }}"
                               placeholder="e.g. Assistant Manager">
                    </div>
                </div>
            </div>
        </div>

        {{-- Department Assignment --}}
        <div class="emp-form-card">
            <div class="emp-form-card-header">
                <i class="bi bi-building text-primary"></i> Department Assignment
            </div>
            <div class="emp-form-card-body">
                <div class="dms-form-grid-2" style="margin-bottom:14px">
                    <div class="dms-form-group">
                        <label>Organisation</label>
                        <select id="org-sel" onchange="loadCompanies(this.value)">
                            <option value="">— Select —</option>
                        </select>
                    </div>
                    <div class="dms-form-group">
                        <label>Company</label>
                        <select id="comp-sel" onchange="loadOffices(this.value)" disabled>
                            <option value="">— Select Organisation first —</option>
                        </select>
                    </div>
                    <div class="dms-form-group">
                        <label>Office</label>
                        <select id="off-sel" onchange="loadDepts(this.value)" disabled>
                            <option value="">— Select Company first —</option>
                        </select>
                    </div>
                    <div class="dms-form-group">
                        <label>Department</label>
                        <select id="dept-sel" onchange="loadSubDepts(this.value)" disabled>
                            <option value="">— Select Office first —</option>
                        </select>
                    </div>
                </div>
                <div class="dms-form-group">
                    <label>Sub-Department <span style="color:#dc2626">*</span></label>
                    <select id="subdept-sel" disabled
                            class="{{ $errors->has('sub_department_id') ? 'error' : '' }}">
                        <option value="">— Select Department first —</option>
                    </select>
                    @error('sub_department_id')<div class="field-error">{{ $message }}</div>@enderror
                    <div class="dms-form-hint">Or choose directly from all sub-departments:</div>
                    <select id="subdept-direct" style="margin-top:6px">
                        <option value="">— Direct select sub-department —</option>
                        @foreach($subDepartments as $sd)
                            <option value="{{ $sd->id }}" {{ old('sub_department_id') == $sd->id ? 'selected' : '' }}>
                                {{ optional(optional(optional($sd->department)->office)->company)->name ?? '?' }}
                                / {{ optional($sd->department)->name ?? '?' }}
                                / {{ $sd->name }}
                            </option>
                        @endforeach
                    </select>
                    <input type="hidden" name="sub_department_id" id="hidden-subdept" value="{{ old('sub_department_id') }}" required>
                </div>
            </div>
        </div>

        {{-- Roles & Status --}}
        <div class="emp-form-card">
            <div class="emp-form-card-header">
                <i class="bi bi-shield-fill-check text-primary"></i> Roles & Account Status
            </div>
            <div class="emp-form-card-body">
                <div class="dms-form-group" style="margin-bottom:16px">
                    <label>Assign Roles</label>
                    <div class="role-checks">
                        @foreach($roles as $role)
                            <label class="dms-role-check-item">
                                <input type="checkbox" name="role_ids[]" value="{{ $role->id }}"
                                       {{ $role->role_name === 'Employee' ? 'checked' : '' }}>
                                {{ $role->role_name }}
                                @if($role->description)
                                    <span style="font-size:11px;color:#9ca3af">({{ $role->description }})</span>
                                @endif
                            </label>
                        @endforeach
                    </div>
                    <div class="dms-form-hint">Defaults to "Employee" if none selected.</div>
                </div>
                <div class="dms-toggle-switch">
                    <input type="hidden" name="is_active" value="0">
                    <input type="checkbox" name="is_active" value="1" id="is-active" checked>
                    <label for="is-active" style="font-size:13px;font-weight:600;cursor:pointer">
                        Account Active
                        <span style="font-size:11px;color:#9ca3af;font-weight:400">
                            — uncheck to create as inactive (pending approval)
                        </span>
                    </label>
                </div>
            </div>
        </div>

        {{-- Password --}}
        <div class="emp-form-card">
            <div class="emp-form-card-header">
                <i class="bi bi-lock-fill text-primary"></i> Set Password
            </div>
            <div class="emp-form-card-body">
                <div class="dms-form-grid-2">
                    <div class="dms-form-group">
                        <label>Password <span style="color:#dc2626">*</span></label>
                        <input type="password" name="password" id="np"
                               placeholder="Min 8 characters" required
                               class="{{ $errors->has('password') ? 'error' : '' }}">
                        <div class="dms-pw-bar"><div class="pw-bar-fill" id="dms-pw-bar"></div></div>
                        @error('password')<div class="field-error">{{ $message }}</div>@enderror
                    </div>
                    <div class="dms-form-group">
                        <label>Confirm Password <span style="color:#dc2626">*</span></label>
                        <input type="password" name="password_confirmation"
                               placeholder="Repeat password" required>
                    </div>
                </div>
                <div class="dms-form-hint" style="margin-top:8px">
                    Share this temporary password with the employee. They can change it via Profile Settings.
                </div>
            </div>
        </div>

        <div style="display:flex;gap:12px;margin-top:4px">
            <button type="submit" class="btn btn-primary" style="padding:10px 28px">
                <i class="bi bi-person-plus-fill me-2"></i>Create Employee
            </button>
            <a href="{{ route('admin.employees') }}" class="btn btn-outline" style="padding:10px 20px">
                Cancel
            </a>
        </div>
    </form>
</div>

@push('scripts')
<script>
/* ── Password strength ── */
document.getElementById('np').addEventListener('input', function () {
    let s = 0, pw = this.value;
    if (pw.length >= 8)  s++;
    if (pw.length >= 12) s++;
    if (/[A-Z]/.test(pw) && /[a-z]/.test(pw)) s++;
    if (/\d/.test(pw)) s++;
    if (/[^A-Za-z0-9]/.test(pw)) s++;
    const lvl = [['20%','#ef4444'],['40%','#f97316'],['60%','#eab308'],['80%','#22c55e'],['100%','#16a34a']];
    const [w, c] = pw.length ? (lvl[Math.min(s-1,4)] ?? lvl[0]) : ['0%','#e5e7eb'];
    const b = document.getElementById('dms-pw-bar');
    b.style.width = w; b.style.background = c;
});

/* ── Cascade dropdowns ── */
// Use authenticated /dropdowns/ if token available, else fall back to public endpoints
const tok = localStorage.getItem('dms_token') || '';
const API = tok ? '/api/v1/dropdowns' : '/api/v1/public';

async function apiFetch(url) {
    try {
        const h = { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' };
        if (tok) h['Authorization'] = 'Bearer ' + tok;
        const r = await fetch(url, { headers: h, credentials: 'same-origin' });
        if (!r.ok) return [];
        const j = await r.json();
        if (Array.isArray(j)) return j;
        if (Array.isArray(j.data)) return j.data;
        if (j.data?.data && Array.isArray(j.data.data)) return j.data.data;
        return [];
    } catch { return []; }
}

function fillSel(id, items, ph) {
    const s = document.getElementById(id);
    s.innerHTML = '';
    if (!items.length) { s.add(new Option('— None found —', '')); s.disabled = true; return; }
    s.add(new Option(ph, ''));
    items.forEach(d => s.add(new Option(d.name, d.id)));
    s.disabled = false;
}

function lockSel(id, msg) {
    const s = document.getElementById(id);
    s.innerHTML = ''; s.add(new Option(msg, '')); s.disabled = true;
}

/* Load organisations on page load */
apiFetch(API + '/organizations').then(items => {
    fillSel('org-sel', items, '— Select Organisation —');
    document.getElementById('org-sel').disabled = false;
});

document.getElementById('org-sel').addEventListener('change', async function () {
    lockSel('comp-sel','— Loading… —'); lockSel('off-sel','—'); lockSel('dept-sel','—'); lockSel('subdept-sel','—');
    if (!this.value) { lockSel('comp-sel','— Select Organisation first —'); return; }
    fillSel('comp-sel', await apiFetch(`${API}/companies?organization_id=${this.value}`), '— Select Company —');
    lockSel('off-sel','— Select Company first —');
    lockSel('dept-sel','— Select Office first —');
    lockSel('subdept-sel','— Select Department first —');
});

document.getElementById('comp-sel').addEventListener('change', async function () {
    lockSel('off-sel','— Loading… —'); lockSel('dept-sel','—'); lockSel('subdept-sel','—');
    if (!this.value) { lockSel('off-sel','— Select Company first —'); return; }
    fillSel('off-sel', await apiFetch(`${API}/offices?company_id=${this.value}`), '— Select Office —');
    lockSel('dept-sel','— Select Office first —');
    lockSel('subdept-sel','— Select Department first —');
});

document.getElementById('off-sel').addEventListener('change', async function () {
    lockSel('dept-sel','— Loading… —'); lockSel('subdept-sel','—');
    if (!this.value) { lockSel('dept-sel','— Select Office first —'); return; }
    fillSel('dept-sel', await apiFetch(`${API}/departments?office_id=${this.value}`), '— Select Department —');
    lockSel('subdept-sel','— Select Department first —');
});

document.getElementById('dept-sel').addEventListener('change', async function () {
    lockSel('subdept-sel','— Loading… —');
    if (!this.value) { lockSel('subdept-sel','— Select Department first —'); return; }
    fillSel('subdept-sel', await apiFetch(`${API}/sub-departments?department_id=${this.value}`), '— Select Sub-Department —');
});

/* ── Hidden input pattern to avoid dual name conflict ── */
function updateHidden() {
    const cascade = document.getElementById('subdept-sel').value;
    const direct  = document.getElementById('subdept-direct').value;
    document.getElementById('hidden-subdept').value = cascade || direct;
}

document.getElementById('subdept-sel').addEventListener('change', function () {
    if (this.value) document.getElementById('subdept-direct').value = '';
    updateHidden();
});
document.getElementById('subdept-direct').addEventListener('change', function () {
    if (this.value) {
        document.getElementById('subdept-sel').value = '';
        // Also reset cascades visually
    }
    updateHidden();
});

/* The visible selects have no name attr — only hidden-subdept submits the value */
document.getElementById('subdept-direct').removeAttribute('name');

/* Init hidden from old() value */
updateHidden();

/* Prevent submission without a sub-department */
document.getElementById('emp-form').addEventListener('submit', function(e) {
    const val = document.getElementById('hidden-subdept').value;
    if (!val) {
        e.preventDefault();
        const sel = document.getElementById('subdept-direct');
        sel.style.border = '1.5px solid #dc2626';
        sel.scrollIntoView({behavior:'smooth', block:'center'});
        alert('Please select a Sub-Department (use the direct dropdown below the hierarchy).');
    }
});
</script>
@endpush