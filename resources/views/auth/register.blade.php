<!DOCTYPE html>
{{-- UI-REDESIGN START: registration page joins the shared themed guest experience --}}
<html lang="en" data-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>DMS Pro — Request Access</title>
    <script>document.documentElement.dataset.theme = localStorage.getItem('dms_theme') === 'dark' ? 'dark' : 'light';</script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        body {
            font-family: 'Inter', sans-serif;
            background: linear-gradient(135deg, #eef2ff 0%, #faf5ff 50%, #eff6ff 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 24px;
        }
        .card {
            background: #fff;
            border-radius: 16px;
            box-shadow: 0 20px 60px rgba(79,70,229,.12);
            padding: 40px;
            width: 100%;
            max-width: 580px;
            border: none;
        }
        .brand-icon {
            width: 44px; height: 44px; background: #4f46e5;
            border-radius: 10px; display: flex; align-items: center;
            justify-content: center; font-size: 18px; font-weight: 800;
            color: #fff; margin-bottom: 14px;
        }
        .card-title  { font-size: 22px; font-weight: 800; color: #111827; margin-bottom: 2px; }
        .card-sub    { font-size: 13px; color: #6b7280; margin-bottom: 24px; }
        .sec-label   { font-size: 10px; font-weight: 700; color: #9ca3af; text-transform: uppercase; letter-spacing: .06em; margin: 20px 0 12px; padding-bottom: 6px; border-bottom: 1px solid #f3f4f6; }
        .form-label  { font-size: 13px; font-weight: 600; color: #374151; margin-bottom: 5px; }
        .form-control, .form-select {
            font-size: 13px; border: 1.5px solid #e5e7eb;
            border-radius: 8px; padding: 9px 12px;
            transition: border-color .2s, box-shadow .2s;
        }
        .form-control:focus, .form-select:focus {
            border-color: #4f46e5; box-shadow: 0 0 0 3px rgba(79,70,229,.1); outline: none;
        }
        .form-control.is-invalid, .form-select.is-invalid { border-color: #dc2626; }
        .invalid-feedback { font-size: 11.5px; }
        select:disabled  { background: #f9fafb !important; color: #9ca3af; cursor: not-allowed; }
        .sel-loading     { background: #f9fafb; color: #6b7280; font-style: italic; }
        .strength-bar    { height: 4px; background: #e5e7eb; border-radius: 2px; margin-top: 5px; overflow: hidden; }
        .strength-fill   { height: 100%; width: 0%; transition: width .3s, background .3s; border-radius: 2px; }
        .strength-label  { font-size: 11px; margin-top: 3px; }
        .btn-submit {
            width: 100%; padding: 11px; background: #4f46e5; color: #fff;
            border: none; border-radius: 8px; font-size: 14px; font-weight: 700;
            cursor: pointer; transition: background .15s; font-family: inherit;
        }
        .btn-submit:hover   { background: #4338ca; }
        .btn-submit:disabled { background: #a5b4fc; cursor: not-allowed; }
        .note { background: #fffbeb; border: 1px solid #fde68a; border-radius: 8px; padding: 10px 14px; font-size: 12px; color: #92400e; margin-bottom: 20px; }
        .link-row { text-align: center; font-size: 13px; color: #6b7280; margin-top: 16px; }
        .link-row a { color: #4f46e5; font-weight: 600; text-decoration: none; }
        .link-row a:hover { text-decoration: underline; }
        .spinner-border-sm { width: 14px; height: 14px; border-width: 2px; }
    </style>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="guest-page">
<main class="guest-shell">
<button type="button" class="theme-toggle guest-theme-toggle" data-theme-toggle aria-label="Toggle color theme" aria-pressed="false">
    <i class="bi bi-moon-stars"></i>
</button>
<div class="card auth-card registration-card">
    <div class="brand-icon">D</div>
    <div class="card-title">Request access</div>
    <div class="card-sub">Tell us about yourself. An administrator will review and activate your account.</div>

    <div class="note">
        <i class="bi bi-info-circle-fill me-1"></i>
        Your account will be <strong>inactive</strong> until an administrator approves it.
    </div>

    @if($errors->any())
        <div class="alert alert-danger py-2 px-3 mb-3" style="font-size:13px;border-radius:8px">
            <ul class="mb-0 ps-3">
                @foreach($errors->all() as $err)<li>{{ $err }}</li>@endforeach
            </ul>
        </div>
    @endif

    <form action="{{ route('register.submit') }}" method="POST" id="reg-form" novalidate>
        @csrf

        {{-- ── Personal Info ─────────────────────────────── --}}
        <div class="sec-label">Personal Information</div>

        <div class="row g-3 mb-2">
            <div class="col-sm-6">
                <label class="form-label">Full Name <span class="text-danger">*</span></label>
                <input type="text"
                       class="form-control @error('name') is-invalid @enderror"
                       name="name" value="{{ old('name') }}" placeholder="John Smith" required>
                @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-sm-6">
                <label class="form-label">Phone Number</label>
                <input type="text" class="form-control" name="phone"
                       value="{{ old('phone') }}" placeholder="+92 300 0000000">
            </div>
        </div>
        <div class="mb-2">
            <label class="form-label">Email Address <span class="text-danger">*</span></label>
            <input type="email"
                   class="form-control @error('email') is-invalid @enderror"
                   name="email" value="{{ old('email') }}" placeholder="you@company.com" required>
            @error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
        <div class="mb-2">
            <label class="form-label">Designation</label>
            <input type="text" class="form-control" name="designation"
                   value="{{ old('designation') }}" placeholder="e.g. Assistant Manager">
        </div>

        {{-- ── Organisation Cascade ────────────────────────── --}}
        <div class="sec-label">Organisation</div>

        {{-- Organisation --}}
        <div class="mb-2">
            <label class="form-label">Organisation <span class="text-danger">*</span></label>
            <select class="form-select" id="sel-org" required>
                <option value="">— Select Organisation —</option>
                @foreach($organizations as $org)
                    <option value="{{ $org->id }}">{{ $org->name }}</option>
                @endforeach
            </select>
        </div>

        {{-- Company --}}
        <div class="mb-2">
            <label class="form-label">Company <span class="text-danger">*</span></label>
            <select class="form-select" id="sel-company" disabled>
                <option value="">— Select Organisation first —</option>
            </select>
        </div>

        {{-- Office + Department side-by-side --}}
        <div class="row g-3 mb-2">
            <div class="col-sm-6">
                <label class="form-label">Office <span class="text-danger">*</span></label>
                <select class="form-select" id="sel-office" disabled>
                    <option value="">— Select Company first —</option>
                </select>
            </div>
            <div class="col-sm-6">
                <label class="form-label">Department <span class="text-danger">*</span></label>
                <select class="form-select" id="sel-dept" disabled>
                    <option value="">— Select Office first —</option>
                </select>
            </div>
        </div>

        {{-- Sub-Department --}}
        <div class="mb-3">
            <label class="form-label">Sub-Department <span class="text-danger">*</span></label>
            <select class="form-select @error('sub_department_id') is-invalid @enderror"
                    id="sel-subdept" name="sub_department_id" disabled required>
                <option value="">— Select Department first —</option>
            </select>
            @error('sub_department_id')
                <div class="invalid-feedback" style="display:block">{{ $message }}</div>
            @enderror
        </div>

        {{-- ── Password ─────────────────────────────────────── --}}
        <div class="sec-label">Password</div>

        <div class="mb-2">
            <label class="form-label">Password <span class="text-danger">*</span></label>
            <input type="password"
                   class="form-control @error('password') is-invalid @enderror"
                   name="password" id="inp-pw"
                   placeholder="Minimum 8 characters" required>
            <div class="strength-bar"><div class="strength-fill" id="pw-fill"></div></div>
            <div class="strength-label" id="pw-label"></div>
            @error('password')<div class="invalid-feedback" style="display:block">{{ $message }}</div>@enderror
        </div>
        <div class="mb-4">
            <label class="form-label">Confirm Password <span class="text-danger">*</span></label>
            <input type="password" class="form-control" name="password_confirmation"
                   id="inp-pw2" placeholder="Re-enter password" required>
            <div class="strength-label" id="pw-match"></div>
        </div>

        <button type="button" class="btn-submit" id="submit-btn" onclick="handleSubmit()">
            <i class="bi bi-person-plus-fill me-1"></i>Submit Registration
        </button>
    </form>

    <div class="link-row">
        Already have an account? <a href="{{ route('login') }}">Sign In</a>
    </div>
</div>
</main>
{{-- UI-REDESIGN END --}}

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
/* ═══════════════════════════════════════════════════════════════
   Cascade Dropdown Logic
   API base: /api/v1/public/  (public, no auth needed)
   Endpoints return plain JSON arrays: [{id, name}, ...]
═══════════════════════════════════════════════════════════════ */
const API_BASE = '/api/v1/public';

/* Low-level fetch — returns array always, never throws */
async function apiFetch(url) {
    try {
        const res = await fetch(url, {
            headers: { 'Accept': 'application/json' }
        });

        if (!res.ok) {
            console.error('[DMS cascade] HTTP', res.status, url);
            return [];
        }

        const json = await res.json();

        /* The dropdown helpers return a plain array */
        if (Array.isArray(json))            return json;
        /* Safety net for wrapped responses */
        if (Array.isArray(json.data))       return json.data;
        if (json.data?.data && Array.isArray(json.data.data)) return json.data.data;

        console.warn('[DMS cascade] Unexpected shape from', url, json);
        return [];
    } catch (e) {
        console.error('[DMS cascade] fetch error', url, e);
        return [];
    }
}

/* Populate a <select>, enable it if items exist */
function populateSelect(selEl, items, placeholder) {
    selEl.innerHTML = '';

    if (!items.length) {
        selEl.add(new Option('— None found —', ''));
        selEl.disabled = true;
        return;
    }

    selEl.add(new Option(placeholder, ''));
    items.forEach(item => selEl.add(new Option(item.name, item.id)));
    selEl.disabled = false;
}

/* Lock downstream selects with a placeholder */
function lockSelects(selEls, msg) {
    selEls.forEach(sel => {
        sel.innerHTML = '';
        sel.add(new Option(msg, ''));
        sel.disabled = true;
    });
}

/* Grab elements once */
const selOrg     = document.getElementById('sel-org');
const selCompany = document.getElementById('sel-company');
const selOffice  = document.getElementById('sel-office');
const selDept    = document.getElementById('sel-dept');
const selSubdept = document.getElementById('sel-subdept');

/* ── Org → Company ── */
selOrg.addEventListener('change', async function () {
    const orgId = this.value;

    /* Reset all downstream immediately */
    lockSelects([selCompany, selOffice, selDept, selSubdept], '— Loading… —');
    selCompany.disabled = true;

    if (!orgId) {
        lockSelects([selCompany], '— Select Organisation first —');
        lockSelects([selOffice],  '— Select Company first —');
        lockSelects([selDept],    '— Select Office first —');
        lockSelects([selSubdept], '— Select Department first —');
        return;
    }

    /* Show loading state */
    selCompany.innerHTML = '<option>Loading…</option>';

    const companies = await apiFetch(`${API_BASE}/companies?organization_id=${orgId}`);
    populateSelect(selCompany, companies, '— Select Company —');

    /* Reset downstream to waiting state */
    lockSelects([selOffice],  '— Select Company first —');
    lockSelects([selDept],    '— Select Office first —');
    lockSelects([selSubdept], '— Select Department first —');
});

/* ── Company → Office ── */
selCompany.addEventListener('change', async function () {
    const compId = this.value;

    lockSelects([selOffice, selDept, selSubdept], '— Loading… —');

    if (!compId) {
        lockSelects([selOffice],  '— Select Company first —');
        lockSelects([selDept],    '— Select Office first —');
        lockSelects([selSubdept], '— Select Department first —');
        return;
    }

    selOffice.innerHTML = '<option>Loading…</option>';
    const offices = await apiFetch(`${API_BASE}/offices?company_id=${compId}`);
    populateSelect(selOffice, offices, '— Select Office —');

    lockSelects([selDept],    '— Select Office first —');
    lockSelects([selSubdept], '— Select Department first —');
});

/* ── Office → Department ── */
selOffice.addEventListener('change', async function () {
    const offId = this.value;

    lockSelects([selDept, selSubdept], '— Loading… —');

    if (!offId) {
        lockSelects([selDept],    '— Select Office first —');
        lockSelects([selSubdept], '— Select Department first —');
        return;
    }

    selDept.innerHTML = '<option>Loading…</option>';
    const depts = await apiFetch(`${API_BASE}/departments?office_id=${offId}`);
    populateSelect(selDept, depts, '— Select Department —');

    lockSelects([selSubdept], '— Select Department first —');
});

/* ── Department → Sub-Department ── */
selDept.addEventListener('change', async function () {
    const deptId = this.value;

    lockSelects([selSubdept], '— Loading… —');

    if (!deptId) {
        lockSelects([selSubdept], '— Select Department first —');
        return;
    }

    selSubdept.innerHTML = '<option>Loading…</option>';
    const subs = await apiFetch(`${API_BASE}/sub-departments?department_id=${deptId}`);
    populateSelect(selSubdept, subs, '— Select Sub-Department —');
});

/* ═══════════════════════════════════════════════════════════════
   Password Strength
═══════════════════════════════════════════════════════════════ */
document.getElementById('inp-pw').addEventListener('input', function () {
    const pw = this.value;
    let score = 0;
    if (pw.length >= 8)  score++;
    if (pw.length >= 12) score++;
    if (/[A-Z]/.test(pw) && /[a-z]/.test(pw)) score++;
    if (/\d/.test(pw))   score++;
    if (/[^A-Za-z0-9]/.test(pw)) score++;

    const levels = [
        ['20%', '#ef4444', 'Very Weak'],
        ['40%', '#f97316', 'Weak'],
        ['60%', '#eab308', 'Fair'],
        ['80%', '#22c55e', 'Strong'],
        ['100%', '#16a34a', 'Very Strong'],
    ];
    const [w, c, lbl] = pw.length ? (levels[Math.min(score - 1, 4)] ?? levels[0]) : ['0%', '#e5e7eb', ''];

    const fill  = document.getElementById('pw-fill');
    const label = document.getElementById('pw-label');
    fill.style.width      = w;
    fill.style.background = c;
    label.textContent     = lbl;
    label.style.color     = c;

    checkMatch();
});

document.getElementById('inp-pw2').addEventListener('input', checkMatch);

function checkMatch() {
    const p1  = document.getElementById('inp-pw').value;
    const p2  = document.getElementById('inp-pw2').value;
    const msg = document.getElementById('pw-match');
    if (!p2) { msg.textContent = ''; return; }
    if (p1 === p2) {
        msg.textContent  = '✓ Passwords match';
        msg.style.color  = '#16a34a';
    } else {
        msg.textContent  = '✗ Passwords do not match';
        msg.style.color  = '#dc2626';
    }
}

/* ═══════════════════════════════════════════════════════════════
   Form Submit Validation
═══════════════════════════════════════════════════════════════ */
function handleSubmit() {
    let valid = true;
    const highlight = (el, bad) => {
        el.style.borderColor = bad ? '#dc2626' : '';
        el.style.boxShadow   = bad ? '0 0 0 3px rgba(220,38,38,.1)' : '';
    };

    /* Check sub-department selected */
    if (!selSubdept.value) {
        highlight(selSubdept, true);
        selSubdept.scrollIntoView({ behavior: 'smooth', block: 'center' });
        valid = false;
    } else {
        highlight(selSubdept, false);
    }

    /* Check passwords */
    const p1 = document.getElementById('inp-pw').value;
    const p2 = document.getElementById('inp-pw2').value;
    if (!p1 || p1 !== p2) {
        highlight(document.getElementById('inp-pw2'), true);
        document.getElementById('pw-match').textContent = p1 !== p2 ? '✗ Passwords do not match' : '✗ Password required';
        document.getElementById('pw-match').style.color = '#dc2626';
        valid = false;
    }

    if (!valid) return;

    const btn = document.getElementById('submit-btn');
    btn.disabled    = true;
    btn.innerHTML   = '<span class="spinner-border spinner-border-sm me-2" role="status"></span>Submitting…';
    document.getElementById('reg-form').submit();
}
</script>
</body>
</html>
