{{-- resources/views/profile/index.blade.php --}}
@extends('layouts.app')

@section('title', 'Profile Settings')
@section('page-title', 'Profile Settings')

@push('styles')
<style>
.profile-layout { display: grid; grid-template-columns: 280px 1fr; gap: 24px; align-items: start; }
.profile-card { background: #fff; border: 1px solid #e5e7eb; border-radius: 12px; padding: 28px; }
.avatar-section { text-align: center; margin-bottom: 24px; }
.avatar-large {
    width: 96px; height: 96px; border-radius: 50%; background: #4f46e5;
    color: #fff; font-size: 32px; font-weight: 700;
    display: flex; align-items: center; justify-content: center;
    margin: 0 auto 12px; overflow: hidden; position: relative;
}
.avatar-large img { width: 100%; height: 100%; object-fit: cover; }
.avatar-name-lg { font-size: 16px; font-weight: 600; color: #111827; }
.avatar-role-lg { font-size: 12px; color: #6b7280; margin-top: 2px; }
.avatar-code { font-size: 11px; color: #9ca3af; font-family: monospace; margin-top: 4px; }
.profile-nav { display: flex; flex-direction: column; gap: 2px; margin-top: 20px; }
.profile-nav-item {
    display: flex; align-items: center; gap: 10px;
    padding: 10px 12px; border-radius: 8px; font-size: 14px;
    color: #374151; text-decoration: none; cursor: pointer;
    transition: background 0.15s; border: none; background: none; width: 100%; text-align: left;
}
.profile-nav-item:hover { background: #f3f4f6; }
.profile-nav-item.active { background: #eff6ff; color: #1d4ed8; font-weight: 500; }
.profile-nav-item svg { flex-shrink: 0; }

.tab-content { display: none; }
.tab-content.active { display: block; }

.section-title-sm { font-size: 15px; font-weight: 600; color: #111827; margin-bottom: 4px; }
.section-desc { font-size: 13px; color: #6b7280; margin-bottom: 20px; }
.form-grid-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; }
@media (max-width: 640px) { .form-grid-2 { grid-template-columns: 1fr; } .profile-layout { grid-template-columns: 1fr; } }

.badge-role {
    display: inline-block; padding: 3px 10px; border-radius: 20px;
    font-size: 11px; font-weight: 600; background: #dbeafe; color: #1d4ed8; margin: 2px;
}
.info-row { display: flex; gap: 8px; padding: 10px 0; border-bottom: 1px solid #f3f4f6; font-size: 13px; }
.info-label { color: #6b7280; width: 130px; flex-shrink: 0; }
.info-value { color: #111827; font-weight: 500; }

.strength-bar { height: 4px; border-radius: 2px; background: #e5e7eb; margin-top: 6px; overflow: hidden; }
.strength-fill { height: 100%; width: 0%; transition: width 0.3s, background 0.3s; border-radius: 2px; }
.strength-text { font-size: 11px; margin-top: 4px; }

.avatar-upload-area {
    border: 2px dashed #d1d5db; border-radius: 8px;
    padding: 16px; text-align: center; cursor: pointer;
    transition: border-color 0.2s; margin-top: 12px;
}
.avatar-upload-area:hover { border-color: #4f46e5; }
</style>
@endpush

@section('content')
<div class="profile-layout">

    {{-- LEFT: Avatar + Nav --}}
    <div class="profile-card">
        <div class="avatar-section">
            <div class="avatar-large" id="avatar-preview">
                @if($employee->photo_path)
                    <img src="{{ asset('storage/' . $employee->photo_path) }}" alt="{{ $employee->name }}">
                @else
                    {{ strtoupper(substr($employee->name, 0, 2)) }}
                @endif
            </div>
            <div class="avatar-name-lg">{{ $employee->name }}</div>
            <div class="avatar-role-lg">
                @foreach($employee->roles as $role)
                    <span class="badge-role">{{ $role->role_name }}</span>
                @endforeach
            </div>
            <div class="avatar-code">{{ $employee->employee_code }}</div>
        </div>

        <nav class="profile-nav">
            <button class="profile-nav-item active" onclick="switchTab('info', this)">
                <svg width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><circle cx="12" cy="8" r="4"/><path d="M4 20c0-4 3.6-7 8-7s8 3 8 7"/></svg>
                Profile Info
            </button>
            <button class="profile-nav-item" onclick="switchTab('password', this)">
                <svg width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                Change Password
            </button>
            <button class="profile-nav-item" onclick="switchTab('avatar', this)">
                <svg width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><path d="m21 15-5-5L5 21"/></svg>
                Profile Photo
            </button>
            <button class="profile-nav-item" onclick="switchTab('details', this)">
                <svg width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M9 11l3 3L22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/></svg>
                Account Details
            </button>
            <button class="profile-nav-item" onclick="switchTab('delete', this)" style="color:#dc2626">
                <svg width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M3 6h18"/><path d="M8 6V4h8v2"/><path d="M19 6l-1 14H6L5 6"/></svg>
                Delete Account
            </button>
        </nav>
    </div>

    {{-- RIGHT: Tab content --}}
    <div>

        {{-- Flash messages --}}
        @if(session('success'))
            <div class="flash flash-success" style="margin-bottom:16px">✓ {{ session('success') }}</div>
        @endif
        @if($errors->any())
            <div class="flash flash-error" style="margin-bottom:16px">
                @foreach($errors->all() as $err) {{ $err }}<br> @endforeach
            </div>
        @endif

        {{-- TAB 1: Profile Info --}}
        <div id="tab-info" class="tab-content active profile-card">
            <div class="section-title-sm">Personal Information</div>
            <div class="section-desc">Update your name, email address, phone number and designation.</div>

            <form action="{{ route('profile.update') }}" method="POST">
                @csrf
                @method('PUT')
                <div class="form-grid-2">
                    <div class="form-group">
                        <label class="form-label">Full Name <span class="req">*</span></label>
                        <input class="form-control {{ $errors->has('name') ? 'is-invalid' : '' }}"
                               type="text" name="name" value="{{ old('name', $employee->name) }}" required>
                        @error('name') <div style="color:#dc2626;font-size:12px;margin-top:4px">{{ $message }}</div> @enderror
                    </div>
                    <div class="form-group">
                        <label class="form-label">Email Address <span class="req">*</span></label>
                        <input class="form-control {{ $errors->has('email') ? 'is-invalid' : '' }}"
                               type="email" name="email" value="{{ old('email', $employee->email) }}" required>
                        @error('email') <div style="color:#dc2626;font-size:12px;margin-top:4px">{{ $message }}</div> @enderror
                    </div>
                    <div class="form-group">
                        <label class="form-label">Phone Number</label>
                        <input class="form-control" type="text" name="phone"
                               value="{{ old('phone', $employee->phone) }}" placeholder="+92 300 0000000">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Designation</label>
                        <input class="form-control" type="text" name="designation"
                               value="{{ old('designation', $employee->designation) }}" placeholder="e.g. Senior Manager">
                    </div>
                </div>
                <div style="margin-top:20px">
                    <button type="submit" class="btn btn-primary">💾 Save Changes</button>
                </div>
            </form>
        </div>

        {{-- TAB 2: Change Password --}}
        <div id="tab-password" class="tab-content profile-card">
            <div class="section-title-sm">Change Password</div>
            <div class="section-desc">After changing your password, you will be logged out of all devices and must sign in again.</div>

            <form action="{{ route('profile.password') }}" method="POST" style="max-width:480px">
                @csrf
                @method('PUT')
                <div class="form-group">
                    <label class="form-label">Current Password <span class="req">*</span></label>
                    <input class="form-control {{ $errors->has('current_password') ? 'is-invalid' : '' }}"
                           type="password" name="current_password" autocomplete="current-password" required>
                    @error('current_password') <div style="color:#dc2626;font-size:12px;margin-top:4px">{{ $message }}</div> @enderror
                </div>
                <div class="form-group">
                    <label class="form-label">New Password <span class="req">*</span></label>
                    <input class="form-control" type="password" name="password"
                           id="new-password" autocomplete="new-password" oninput="checkStrength(this.value)" required>
                    <div class="strength-bar"><div class="strength-fill" id="pw-strength-fill"></div></div>
                    <div class="strength-text" id="pw-strength-text"></div>
                    @error('password') <div style="color:#dc2626;font-size:12px;margin-top:4px">{{ $message }}</div> @enderror
                </div>
                <div class="form-group">
                    <label class="form-label">Confirm New Password <span class="req">*</span></label>
                    <input class="form-control" type="password" name="password_confirmation"
                           autocomplete="new-password" required>
                </div>
                <div style="margin-top:20px; display:flex; gap:12px; align-items:center">
                    <button type="submit" class="btn btn-primary">🔒 Update Password</button>
                    <span style="font-size:12px;color:#9ca3af">You'll be logged out after saving</span>
                </div>
            </form>
        </div>

        {{-- TAB 3: Profile Photo --}}
        <div id="tab-avatar" class="tab-content profile-card">
            <div class="section-title-sm">Profile Photo</div>
            <div class="section-desc">Upload a profile picture. Max 2MB. JPEG, PNG, GIF, or WebP.</div>

            <form action="{{ route('profile.avatar') }}" method="POST" enctype="multipart/form-data" id="avatar-upload-form">
                @csrf
                <div class="avatar-upload-area" onclick="document.getElementById('photo-input').click()">
                    <svg width="32" height="32" fill="none" stroke="#9ca3af" stroke-width="1.5" viewBox="0 0 24 24" style="margin:0 auto 8px;display:block"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/></svg>
                    <div style="font-size:14px;color:#6b7280">Click to select photo</div>
                    <div style="font-size:12px;color:#9ca3af;margin-top:4px" id="photo-name">JPG, PNG, GIF or WebP — max 2MB</div>
                </div>
                <input type="file" id="photo-input" name="photo" accept="image/jpeg,image/png,image/gif,image/webp" style="display:none"
                       onchange="document.getElementById('photo-name').textContent = this.files[0]?.name || 'No file chosen'">
                @error('photo') <div style="color:#dc2626;font-size:12px;margin-top:4px">{{ $message }}</div> @enderror
                <div style="display:flex;gap:12px;margin-top:16px;align-items:center;flex-wrap:wrap">
                    <button type="submit" class="btn btn-primary">⬆ Upload Photo</button>
                </div>
            </form>

            @if($employee->photo_path)
            <form action="{{ route('profile.avatar.remove') }}" method="POST" style="margin-top:12px" id="avatar-remove-form">
                @csrf
                @method('DELETE')
                <button type="submit" class="btn btn-outline"
                        onclick="return confirm('Remove your profile photo?')">🗑 Remove Photo</button>
            </form>
            @endif
        </div>

        {{-- TAB 4: Account Details (read-only) --}}
        <div id="tab-details" class="tab-content profile-card">
            <div class="section-title-sm">Account Details</div>
            <div class="section-desc">Read-only information about your account. Contact an administrator to change these.</div>

            <div class="info-row">
                <div class="info-label">Employee Code</div>
                <div class="info-value" style="font-family:monospace">{{ $employee->employee_code }}</div>
            </div>
            <div class="info-row">
                <div class="info-label">Joined</div>
                <div class="info-value">{{ $employee->joining_date?->format('d M Y') ?? '—' }}</div>
            </div>
            <div class="info-row">
                <div class="info-label">Status</div>
                <div class="info-value">
                    <span style="color:{{ $employee->employment_status === 'active' ? '#16a34a' : '#dc2626' }};font-weight:600">
                        {{ ucfirst(str_replace('_', ' ', $employee->employment_status)) }}
                    </span>
                </div>
            </div>
            <div class="info-row">
                <div class="info-label">Account Active</div>
                <div class="info-value">{{ $employee->is_active ? '✓ Yes' : '✗ No (Pending Approval)' }}</div>
            </div>
            <div class="info-row">
                <div class="info-label">Last Login</div>
                <div class="info-value">{{ $employee->last_login_at?->format('d M Y, H:i') ?? 'Never' }}</div>
            </div>
            <div class="info-row">
                <div class="info-label">Department</div>
                <div class="info-value">{{ $employee->subDepartment?->department?->name ?? '—' }}</div>
            </div>
            <div class="info-row">
                <div class="info-label">Sub-Department</div>
                <div class="info-value">{{ $employee->subDepartment?->name ?? '—' }}</div>
            </div>
            <div class="info-row">
                <div class="info-label">Office</div>
                <div class="info-value">{{ $employee->subDepartment?->department?->office?->name ?? '—' }}</div>
            </div>
            <div class="info-row">
                <div class="info-label">Company</div>
                <div class="info-value">{{ $employee->subDepartment?->department?->office?->company?->name ?? '—' }}</div>
            </div>
            <div class="info-row" style="border-bottom:none">
                <div class="info-label">Roles</div>
                <div class="info-value">
                    @forelse($employee->roles as $role)
                        <span class="badge-role">{{ $role->role_name }}</span>
                    @empty
                        <span style="color:#9ca3af">No roles assigned</span>
                    @endforelse
                </div>
            </div>
        </div>

        {{-- TAB 5: Delete Account --}}
        <div id="tab-delete" class="tab-content profile-card" style="border-color:#fecaca">
            <div class="section-title-sm" style="color:#dc2626">Delete Account</div>
            <div class="section-desc">Permanently remove your account and anonymize your personal information. Uploaded documents you created may remain for organizational records — contact your administrator if you need those removed too.</div>

            <form action="{{ route('profile.account.delete') }}" method="POST" style="max-width:480px" onsubmit="return confirm('This cannot be undone. Delete your account?');">
                @csrf
                @method('DELETE')
                <div class="form-group">
                    <label class="form-label">Current Password <span class="req">*</span></label>
                    <input class="form-control" type="password" name="password" autocomplete="current-password" required>
                </div>
                <div class="form-group" style="margin-top:12px">
                    <label style="display:flex;align-items:flex-start;gap:8px;font-size:13px;color:#374151;cursor:pointer">
                        <input type="checkbox" name="confirm" value="1" required style="margin-top:3px">
                        <span>I understand this will delete my account and anonymize my personal data.</span>
                    </label>
                </div>
                <div style="margin-top:20px">
                    <button type="submit" class="btn" style="background:#dc2626;color:#fff;border:none">Delete My Account</button>
                </div>
            </form>
        </div>

    </div>{{-- /right column --}}
</div>

@push('scripts')
<script>
function switchTab(tab, btn) {
    document.querySelectorAll('.tab-content').forEach(t => t.classList.remove('active'));
    document.querySelectorAll('.profile-nav-item').forEach(b => b.classList.remove('active'));
    document.getElementById('tab-' + tab).classList.add('active');
    btn.classList.add('active');
}

function checkStrength(pw) {
    const fill = document.getElementById('pw-strength-fill');
    const text = document.getElementById('pw-strength-text');
    let score = 0;
    if (pw.length >= 8)  score++;
    if (pw.length >= 12) score++;
    if (/[A-Z]/.test(pw) && /[a-z]/.test(pw)) score++;
    if (/\d/.test(pw)) score++;
    if (/[^A-Za-z0-9]/.test(pw)) score++;

    const levels = [
        { pct: '20%', color: '#ef4444', label: 'Very Weak' },
        { pct: '40%', color: '#f97316', label: 'Weak' },
        { pct: '60%', color: '#eab308', label: 'Fair' },
        { pct: '80%', color: '#22c55e', label: 'Strong' },
        { pct: '100%', color: '#16a34a', label: 'Very Strong' },
    ];
    const level = levels[Math.min(score - 1, 4)] ?? levels[0];
    fill.style.width = pw.length ? level.pct : '0%';
    fill.style.background = level.color;
    text.textContent = pw.length ? level.label : '';
    text.style.color = level.color;
}

// Auto-open tab if error present (password-related)
@if($errors->has('current_password') || $errors->has('password'))
    switchTab('password', document.querySelector('[onclick*="password"]'));
@endif
@if($errors->has('photo') || session('success') === 'Profile photo updated.' || session('success') === 'Profile photo removed.')
    switchTab('avatar', document.querySelector('[onclick*="avatar"]'));
@endif
</script>
@endpush
@endsection