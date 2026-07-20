@extends('layouts.guest')

@section('title', 'Sign In')

@section('content')
{{-- UI-REDESIGN START: enterprise sign-in experience --}}
<div class="auth-frame">
    <section class="auth-hero" aria-label="DMS Pro overview">
        <div class="auth-hero-brand"><span class="auth-brand-mark">D</span><span>DMS Pro</span></div>
        <div>
            <h1>Your documents.<br>Organized and secure.</h1>
            <p>Manage, discover, and collaborate on organizational knowledge from one controlled workspace.</p>
            <div class="auth-feature-list">
                <div class="auth-feature"><i class="bi bi-shield-check"></i><span>Role-based access and permissions</span></div>
                <div class="auth-feature"><i class="bi bi-search"></i><span>Fast full-text search and filters</span></div>
                <div class="auth-feature"><i class="bi bi-clock-history"></i><span>Version history and audit trails</span></div>
                <div class="auth-feature"><i class="bi bi-cloud-arrow-up"></i><span>Secure document upload and processing</span></div>
            </div>
        </div>
        <div class="auth-hero-foot">DOCUMENT CONTROL · ACCESS · GOVERNANCE</div>
    </section>

    <section class="auth-card">
        <header class="auth-card-header">
            <div class="auth-brand-mark">D</div>
            <h2 class="auth-card-title">Welcome back</h2>
            <p class="auth-card-copy">Sign in to continue to your document workspace.</p>
        </header>

        @if(session('success'))
            <div class="alert alert-success" role="status">{{ session('success') }}</div>
        @endif
        @if(session('error'))
            <div class="alert alert-danger" role="alert">{{ session('error') }}</div>
        @endif
        <div class="alert alert-danger d-none" id="error-msg" role="alert"></div>

        <div class="form-group">
            <label class="form-label" for="email">Email address</label>
            <input class="form-control" type="email" id="email" placeholder="you@company.com" autocomplete="email" autofocus>
        </div>
        <div class="form-group">
            <div class="d-flex align-items-center justify-content-between gap-3">
                <label class="form-label" for="password">Password</label>
                <a href="{{ route('password.request') }}" class="forgot-link text-sm text-decoration-none">Forgot password?</a>
            </div>
            <input class="form-control" type="password" id="password" placeholder="Enter your password" autocomplete="current-password">
        </div>
        <button type="button" class="btn btn-primary" id="login-btn" onclick="doLogin()">
            Sign in <i class="bi bi-arrow-right"></i>
        </button>

        <div class="auth-divider">New to DMS Pro?</div>
        <div class="auth-link-row">Need an account? <a href="{{ route('register') }}">Request access</a></div>
    </section>
</div>
{{-- UI-REDESIGN END --}}
@endsection

@push('scripts')
{{-- UI-REDESIGN START: accessible login interaction preserving the existing endpoint --}}
<script>
async function doLogin() {
    const email = document.getElementById('email').value.trim();
    const password = document.getElementById('password').value;
    const errEl = document.getElementById('error-msg');
    const btn = document.getElementById('login-btn');
    errEl.classList.add('d-none');
    if (!email || !password) {
        errEl.textContent = 'Please enter your email and password.';
        errEl.classList.remove('d-none');
        return;
    }
    btn.disabled = true;
    btn.innerHTML = '<span class="spinner"></span> Signing in…';
    try {
        const res = await fetch('/login', {
            method: 'POST',
            headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content},
            body: JSON.stringify({email, password})
        });
        const data = await res.json();
        if (!res.ok) {
            errEl.textContent = data.message || 'Login failed. Check your credentials.';
            errEl.classList.remove('d-none');
            return;
        }
        if (data.token) localStorage.setItem('dms_token', data.token);
        window.location.href = data.redirect || '/dashboard';
    } catch (error) {
        errEl.textContent = 'Network error. Please try again.';
        errEl.classList.remove('d-none');
    } finally {
        btn.disabled = false;
        btn.innerHTML = 'Sign in <i class="bi bi-arrow-right"></i>';
    }
}
document.addEventListener('keydown', event => { if (event.key === 'Enter') doLogin(); });
</script>
{{-- UI-REDESIGN END --}}
@endpush
