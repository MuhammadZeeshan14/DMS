@extends('layouts.guest')
@section('title', 'Protected document link')

@section('content')
{{-- UI-REDESIGN START: password-protected external link unlock --}}
<div class="login-card auth-card">
    <div class="auth-card-header">
        <h1>Protected document</h1>
        <p>Enter the password provided by the DMS Pro sender to continue.</p>
    </div>

    @if(session('error'))
        <div class="alert alert-danger">{{ session('error') }}</div>
    @endif

    <form action="{{ route('external-links.unlock', $token) }}" method="POST">
        @csrf
        <div class="form-group">
            <label class="form-label" for="external-link-password">Link password</label>
            <input class="form-control" id="external-link-password" name="password" type="password" required autofocus>
        </div>
        <button class="btn btn-primary w-100" type="submit">Unlock document</button>
    </form>

    <p class="text-muted small mt-3 mb-0">
        Expires {{ $link->expires_at ? $link->expires_at->format('d M Y H:i') : 'when revoked by the sender' }}.
    </p>
</div>
{{-- UI-REDESIGN END --}}
@endsection
