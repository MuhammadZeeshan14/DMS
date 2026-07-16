<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>DMS Pro — Sign In</title>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: 'Plus Jakarta Sans', sans-serif; background: linear-gradient(135deg, #f0f4ff 0%, #faf5ff 50%, #f0f9ff 100%); min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 20px; }
        .login-wrapper { display: grid; grid-template-columns: 1fr 460px; max-width: 880px; width: 100%; border-radius: 20px; overflow: hidden; box-shadow: 0 20px 60px rgba(79,70,229,.15); }
        .login-hero { background: linear-gradient(160deg, #4f46e5 0%, #7c3aed 60%, #2563eb 100%); padding: 48px 40px; display: flex; flex-direction: column; justify-content: center; color: #fff; }
        .hero-icon { font-size: 48px; margin-bottom: 24px; }
        .hero-title { font-size: 26px; font-weight: 800; line-height: 1.2; margin-bottom: 12px; }
        .hero-desc { font-size: 13px; opacity: 0.85; line-height: 1.7; margin-bottom: 28px; }
        .hero-feat { display: flex; align-items: center; gap: 10px; margin-bottom: 11px; font-size: 13px; opacity: 0.9; }
        .hero-feat-dot { background: rgba(255,255,255,.25); width: 20px; height: 20px; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 10px; flex-shrink: 0; }
        .login-card { background: #fff; padding: 44px 40px; }
        .brand-icon { width: 48px; height: 48px; background: #4f46e5; border-radius: 12px; display: flex; align-items: center; justify-content: center; font-size: 20px; font-weight: 800; color: #fff; margin-bottom: 16px; }
        .brand-name { font-size: 22px; font-weight: 800; color: #111827; }
        .brand-sub { font-size: 13px; color: #6b7280; margin-top: 2px; margin-bottom: 28px; }
        .form-group { margin-bottom: 18px; }
        label { display: block; font-size: 13px; font-weight: 600; color: #374151; margin-bottom: 6px; }
        input[type=email], input[type=password] { width: 100%; padding: 11px 14px; border: 1.5px solid #e5e7eb; border-radius: 10px; font-size: 14px; font-family: inherit; outline: none; transition: border-color .2s, box-shadow .2s; color: #111827; }
        input:focus { border-color: #4f46e5; box-shadow: 0 0 0 3px rgba(79,70,229,.1); }
        .btn-login { width: 100%; padding: 12px; background: #4f46e5; color: #fff; border: none; border-radius: 10px; font-size: 15px; font-weight: 700; cursor: pointer; transition: background .2s; font-family: inherit; margin-top: 4px; }
        .btn-login:hover { background: #4338ca; }
        .btn-login:disabled { background: #a5b4fc; cursor: not-allowed; }
        .alert { border-radius: 10px; padding: 12px 16px; font-size: 13px; margin-bottom: 18px; display: none; }
        .alert.show { display: block; }
        .alert-error   { background: #fef2f2; color: #b91c1c; border: 1px solid #fca5a5; }
        .alert-success { background: #f0fdf4; color: #166534; border: 1px solid #86efac; }
        .spinner { display: inline-block; width: 14px; height: 14px; border: 2px solid rgba(255,255,255,.4); border-top-color: #fff; border-radius: 50%; animation: spin .6s linear infinite; margin-right: 6px; vertical-align: middle; }
        @keyframes spin { to { transform: rotate(360deg); } }
        .forgot-link { display: block; text-align: right; font-size: 12px; color: #4f46e5; text-decoration: none; margin-top: -10px; margin-bottom: 18px; }
        .forgot-link:hover { text-decoration: underline; }
        .divider { text-align: center; color: #9ca3af; font-size: 12px; margin: 20px 0; position: relative; }
        .divider::before, .divider::after { content: ''; position: absolute; top: 50%; width: 42%; height: 1px; background: #e5e7eb; }
        .divider::before { left: 0; } .divider::after { right: 0; }
        .link-row { text-align: center; font-size: 13px; color: #6b7280; }
        .link-row a { color: #4f46e5; font-weight: 600; text-decoration: none; }
        .link-row a:hover { text-decoration: underline; }
        @media (max-width: 680px) { .login-wrapper { grid-template-columns: 1fr; } .login-hero { display: none; } }
    </style>
</head>
<body>
<div class="login-wrapper">
    <div class="login-hero">
        <div class="hero-icon">🗂</div>
        <div class="hero-title">Document Management System</div>
        <div class="hero-desc">Securely manage, organise, and collaborate on your organisation's documents with role-based access control.</div>
        <div class="hero-feat"><div class="hero-feat-dot">✓</div> Role-based access & permissions</div>
        <div class="hero-feat"><div class="hero-feat-dot">✓</div> Full-text search & advanced filters</div>
        <div class="hero-feat"><div class="hero-feat-dot">✓</div> Version control & audit trail</div>
        <div class="hero-feat"><div class="hero-feat-dot">✓</div> Bulk upload & document tagging</div>
    </div>
    <div class="login-card">
        <div class="brand-icon">D</div>
        <div class="brand-name">DMS Pro</div>
        <div class="brand-sub">Sign in to your account</div>

        @if(session('success'))
            <div class="alert alert-success show">{{ session('success') }}</div>
        @endif
        @if(session('error'))
            <div class="alert alert-error show">{{ session('error') }}</div>
        @endif
        <div class="alert alert-error" id="error-msg"></div>

        <div class="form-group">
            <label for="email">Email Address</label>
            <input type="email" id="email" placeholder="you@company.com" autocomplete="email">
        </div>
        <div class="form-group">
            <label for="password">Password</label>
            <input type="password" id="password" placeholder="••••••••" autocomplete="current-password">
        </div>
        <a href="{{ route('password.request') }}" class="forgot-link">Forgot your password?</a>
        <button class="btn-login" id="login-btn" onclick="doLogin()">Sign In</button>

        <div class="divider">or</div>
        <div class="link-row">
            Don't have an account? <a href="{{ route('register') }}">Request Access</a>
        </div>
    </div>
</div>
<script>
async function doLogin() {
    const email = document.getElementById('email').value.trim();
    const password = document.getElementById('password').value;
    const errEl = document.getElementById('error-msg');
    const btn = document.getElementById('login-btn');
    errEl.classList.remove('show');
    if (!email || !password) { errEl.textContent = 'Please enter your email and password.'; errEl.classList.add('show'); return; }
    btn.disabled = true; btn.innerHTML = '<span class="spinner"></span>Signing in…';
    try {
        const res = await fetch('/login', { method: 'POST', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content }, credentials: 'same-origin', body: JSON.stringify({ email, password }) });
        const data = await res.json();
        if (!res.ok) { errEl.textContent = data.message || 'Login failed. Check your credentials.'; errEl.classList.add('show'); return; }
        localStorage.removeItem('dms_token');
        window.location.href = data.redirect || '/dashboard';
    } catch (e) { errEl.textContent = 'Network error. Please try again.'; errEl.classList.add('show'); }
    finally { btn.disabled = false; btn.innerHTML = 'Sign In'; }
}
document.addEventListener('keydown', e => { if (e.key === 'Enter') doLogin(); });
</script>
</body>
</html>