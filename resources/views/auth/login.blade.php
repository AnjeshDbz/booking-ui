@extends('layouts.app')

@section('title', 'Admin sign in — ' . ($siteSettings->business_name ?? 'In A Swank Way!'))

@section('content')
<section style="min-height: 78vh; display: flex; align-items: center; justify-content: center; padding: 3rem 0;">
    <div class="container-app" style="max-width: 440px; width: 100%;">
        <div class="card fade-in" style="padding: clamp(1.75rem, 5vw, 2.75rem); box-shadow: var(--shadow-lg);">
            <div style="text-align: center; margin-bottom: 2rem;">
                <span class="brand-mark" style="width:52px;height:52px;margin:0 auto 1.25rem"><i data-lucide="mic-vocal"></i></span>
                <p class="eyebrow" style="justify-content:center"><span class="dot"></span>Studio admin</p>
                <h1 class="serif" style="font-size: 2.6rem; line-height: 1; margin-top: .6rem;">Welcome <em>back.</em></h1>
                <p class="muted" style="font-size: .9rem; margin: .6rem 0 0;">Sign in to manage podcast bookings.</p>
            </div>

            <form action="{{ route('login') }}" method="POST" class="form-grid">
                @csrf

                @if($errors->any())
                    <div class="alert alert-error" role="alert" style="margin:0"><i data-lucide="alert-circle"></i><span>{{ $errors->first() }}</span></div>
                @endif

                <div>
                    <label class="label" for="email">Email address</label>
                    <input type="email" id="email" name="email" class="input @error('email') is-invalid @enderror" value="{{ old('email') }}" required autofocus autocomplete="username">
                </div>

                <div>
                    <label class="label" for="password">Password</label>
                    <input type="password" id="password" name="password" class="input @error('password') is-invalid @enderror" required autocomplete="current-password">
                </div>

                <label class="check" for="remember">
                    <input type="checkbox" id="remember" name="remember"> Keep me signed in
                </label>

                <button type="submit" class="btn btn-primary btn-lg btn-block">
                    Sign in <i data-lucide="arrow-right"></i>
                </button>
                <p class="muted small" style="text-align:center;margin:0">Forgot your password? Ask the site owner to reset it.</p>
            </form>

            {{-- Test login: shown only on a local copy (APP_ENV=local), never in production. --}}
            @if(app()->environment('local'))
                <div style="margin-top:1.5rem;padding:1rem 1.1rem;border:1px dashed var(--border-strong);border-radius:var(--r-sm);background:var(--surface-2)">
                    <p class="eyebrow" style="margin-bottom:.6rem"><span class="dot"></span>Test login (local only)</p>
                    <div class="small" style="display:grid;grid-template-columns:auto 1fr;gap:.3rem .8rem">
                        <span class="muted">Email:</span><span class="mono" style="color:var(--text)">admin@gmail.com</span>
                        <span class="muted">Password:</span><span class="mono" style="color:var(--text)">password</span>
                    </div>
                    <button type="button" class="btn btn-ghost btn-sm" style="margin-top:.8rem"
                            onclick="document.getElementById('email').value='admin@gmail.com';document.getElementById('password').value='password';document.getElementById('password').focus();">
                        Use these details
                    </button>
                </div>
            @endif
        </div>

        <p style="text-align: center; margin-top: 1.5rem; font-size: .85rem;" class="muted">
            <a href="{{ route('booking.index') }}" style="text-decoration:underline;text-underline-offset:3px">← Back to the booking page</a>
        </p>
    </div>
</section>
@endsection
