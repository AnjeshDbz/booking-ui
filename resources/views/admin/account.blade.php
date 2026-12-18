@extends('layouts.admin')

@section('title', 'My account')
@section('crumb', 'Account')
@section('page_title', 'My account')

@section('content')
<div class="grid-2" style="align-items:start">
    <section class="card">
        <div class="card-head">
            <div>
                <h3>Change password</h3>
                <p class="muted small" style="margin:.2rem 0 0">At least 10 characters, with letters and numbers. Other signed-in devices will be signed out.</p>
            </div>
        </div>
        <form action="{{ route('admin.account.password') }}" method="POST" autocomplete="off">
            @csrf @method('PUT')
            <div class="card-body form-grid">
                <div>
                    <label class="label" for="current_password">Current password</label>
                    <input type="password" id="current_password" name="current_password" class="input @error('current_password') is-invalid @enderror" autocomplete="current-password" required>
                    @error('current_password')<p class="field-error">{{ $message }}</p>@enderror
                </div>
                <div class="form-row">
                    <div>
                        <label class="label" for="password">New password</label>
                        <input type="password" id="password" name="password" class="input @error('password') is-invalid @enderror" autocomplete="new-password" minlength="10" required>
                        @error('password')<p class="field-error">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="label" for="password_confirmation">Repeat new password</label>
                        <input type="password" id="password_confirmation" name="password_confirmation" class="input" autocomplete="new-password" minlength="10" required>
                    </div>
                </div>
            </div>
            <div class="card-foot" style="justify-content:flex-end">
                <button type="submit" class="btn btn-primary"><i data-lucide="key-round"></i>Update password</button>
            </div>
        </form>
    </section>

    <section class="card">
        <div class="card-head"><h3>Signed in as</h3></div>
        <div class="card-body">
            <div class="row" style="gap:.9rem">
                <span class="avatar avatar-lg avatar-ink">{{ collect(preg_split('/\s+/', trim($user->name)))->filter()->take(2)->map(fn ($n) => mb_strtoupper(mb_substr($n, 0, 1)))->implode('') }}</span>
                <div>
                    <div style="font-weight:600">{{ $user->name }}</div>
                    <div class="muted small">{{ $user->email }}</div>
                    <span class="badge {{ $user->isAdmin() ? 'badge-confirmed' : 'badge-refunded' }}" style="margin-top:.4rem">{{ \App\Models\User::ROLES[$user->role ?? 'staff'] ?? 'Staff' }}</span>
                </div>
            </div>
            <p class="muted small" style="margin:1rem 0 0">
                {{ $user->isAdmin() ? 'Admins can manage everything, including settings, payments and the team.' : 'Staff can view and manage bookings. Settings, payments, services, time slots and the team are managed by an admin.' }}
            </p>
        </div>
    </section>
</div>

{{-- Two-factor sign-in --}}
@php
    $pending = session('two_factor.pending');
    $codes = session('recovery_codes');
    $issuer = $siteSettings->business_name ?? config('app.name');
@endphp
<section class="card" id="two-factor" style="margin-top:1.5rem;scroll-margin-top:96px">
    <div class="card-head">
        <div class="row" style="gap:.85rem">
            <span class="stat-icon" style="width:42px;height:42px;background:var(--pop);color:var(--ink)"><i data-lucide="smartphone"></i></span>
            <div>
                <h3>Two-factor sign-in</h3>
                <p class="muted small" style="margin:.2rem 0 0">After your password, also enter a 6-digit code from an authenticator app (Google Authenticator, Microsoft Authenticator, 1Password…).</p>
            </div>
        </div>
        <span class="badge {{ $user->hasTwoFactor() ? 'badge-completed' : 'badge-pending' }}">{{ $user->hasTwoFactor() ? 'On' : 'Off' }}</span>
    </div>
    <div class="card-body form-grid">
        @if($codes)
            <div class="alert alert-info" style="margin:0;display:block">
                <strong>Save these recovery codes now.</strong> Each works once if you lose your phone. They won’t be shown again.
                <div class="mono" style="display:grid;grid-template-columns:repeat(4,max-content);gap:.4rem 1.5rem;margin-top:.6rem;font-size:.9rem">
                    @foreach($codes as $c)<span>{{ $c }}</span>@endforeach
                </div>
            </div>
        @endif

        @if($user->hasTwoFactor())
            <p class="muted small" style="margin:0">On since {{ $user->two_factor_confirmed_at->format('j M Y') }} · {{ count($user->two_factor_recovery_codes ?? []) }} recovery codes left.</p>
            <form action="{{ route('admin.account.2fa.disable') }}" method="POST" class="row" style="align-items:flex-end">
                @csrf @method('DELETE')
                <div style="flex:1;max-width:320px">
                    <label class="label" for="dis_pw">Current password (to turn off)</label>
                    <input type="password" id="dis_pw" name="current_password" class="input @error('current_password') is-invalid @enderror" autocomplete="current-password" required>
                </div>
                <button type="submit" class="btn btn-danger">Turn off two-factor</button>
            </form>
        @elseif($pending)
            <ol class="muted small" style="margin:0;padding-left:1.1rem;line-height:1.8">
                <li>In your authenticator app choose <strong>Add account → Enter a setup key</strong> (or tap the link below on your phone).</li>
                <li>Account: <span class="mono">{{ $user->email }}</span> · Key: <strong class="mono" style="letter-spacing:.08em;color:var(--text)">{{ trim(chunk_split($pending, 4, ' ')) }}</strong> · Type: time-based</li>
                <li>Enter the 6-digit code the app shows.</li>
            </ol>
            <a href="{{ \App\Support\Totp::uri($pending, $user->email, $issuer) }}" class="small" style="text-decoration:underline">Open in authenticator app (on this phone)</a>
            <form action="{{ route('admin.account.2fa.confirm') }}" method="POST" class="row" style="align-items:flex-end">
                @csrf
                <div style="max-width:200px">
                    <label class="label" for="tf_code">6-digit code</label>
                    <input type="text" id="tf_code" name="code" class="input mono @error('code') is-invalid @enderror" inputmode="numeric" autocomplete="one-time-code" maxlength="7" required>
                </div>
                <button type="submit" class="btn btn-primary">Confirm and turn on</button>
            </form>
            @error('code')<p class="field-error">{{ $message }}</p>@enderror
        @else
            <form action="{{ route('admin.account.2fa.start') }}" method="POST">
                @csrf
                <button type="submit" class="btn btn-primary"><i data-lucide="shield-plus"></i>Set up two-factor sign-in</button>
            </form>
        @endif
    </div>
</section>
@endsection
