<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>DMS Pro — Forgot Password</title>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: 'Plus Jakarta Sans', sans-serif; background: linear-gradient(135deg, #f0f4ff, #f0f9ff); min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 20px; }
        .card { background: #fff; border-radius: 20px; box-shadow: 0 20px 60px rgba(79,70,229,.12); padding: 44px 40px; width: 100%; max-width: 420px; }
        .brand-icon { width: 48px; height: 48px; background: #4f46e5; border-radius: 12px; display: flex; align-items: center; justify-content: center; font-size: 20px; font-weight: 800; color: #fff; margin-bottom: 16px; }
        h1 { font-size: 22px; font-weight: 800; color: #111827; }
        p { color: #6b7280; font-size: 13px; margin-top: 8px; margin-bottom: 24px; line-height: 1.6; }
        label { display: block; font-size: 13px; font-weight: 600; color: #374151; margin-bottom: 6px; }
        input[type=email] { width: 100%; padding: 11px 14px; border: 1.5px solid #e5e7eb; border-radius: 10px; font-size: 14px; font-family: inherit; outline: none; transition: border-color .2s; }
        input:focus { border-color: #4f46e5; box-shadow: 0 0 0 3px rgba(79,70,229,.1); }
        .btn { width: 100%; padding: 12px; background: #4f46e5; color: #fff; border: none; border-radius: 10px; font-size: 15px; font-weight: 700; cursor: pointer; font-family: inherit; margin-top: 8px; }
        .btn:hover { background: #4338ca; }
        .note { background: #eff6ff; border: 1px solid #bfdbfe; border-radius: 10px; padding: 12px 14px; font-size: 13px; color: #1d4ed8; margin-bottom: 20px; }
        .back { text-align: center; margin-top: 18px; font-size: 13px; color: #6b7280; }
        .back a { color: #4f46e5; font-weight: 600; text-decoration: none; }
    </style>
</head>
<body>
<div class="card">
    <div class="brand-icon">D</div>
    <h1>Forgot Password?</h1>
    <p>Enter your registered email address and we'll send you a link to reset your password.</p>

    <div class="note">
        ℹ To reset your password, please contact your system administrator at this time. Self-service reset requires email configuration.
    </div>

    <div style="margin-bottom:16px">
        <label>Email Address</label>
        <input type="email" placeholder="you@company.com" disabled style="background:#f9fafb;color:#9ca3af;cursor:not-allowed">
    </div>

    <div class="back">← <a href="{{ route('login') }}">Back to Sign In</a></div>
</div>
</body>
</html>