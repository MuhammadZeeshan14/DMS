@extends('layouts.guest')

@section('title', 'Forgot Password')

@section('content')
{{-- UI-REDESIGN START: consistent password recovery information page --}}
<section class="auth-frame is-compact">
    <div class="auth-card">
        <header class="auth-card-header">
            <div class="auth-brand-mark"><i class="bi bi-key"></i></div>
            <h1 class="auth-card-title">Reset your password</h1>
            <p class="auth-card-copy">Password recovery is currently managed by your system administrator.</p>
        </header>
        <div class="auth-note">
            <i class="bi bi-info-circle-fill" aria-hidden="true"></i>
            <span>Contact your administrator and provide your registered email address to request a secure password reset.</span>
        </div>
        <div class="form-group">
            <label class="form-label" for="recovery-email">Registered email address</label>
            <input class="form-control" id="recovery-email" type="email" placeholder="you@company.com" disabled>
        </div>
        <a href="{{ route('login') }}" class="btn btn-primary w-100"><i class="bi bi-arrow-left"></i> Back to sign in</a>
    </div>
</section>
{{-- UI-REDESIGN END --}}
@endsection
