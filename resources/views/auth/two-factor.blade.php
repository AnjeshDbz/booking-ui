@extends('layouts.app')

@section('title', 'Enter your code — ' . ($siteSettings->business_name ?? 'In A Swank Way!'))

@section('content')
<section style="min-height: 78vh; display: flex; align-items: center; justify-content: center; padding: 3rem 0;">
    <div class="container-app" style="max-width: 440px; width: 100%;">
        <div class="card fade-in" style="padding: clamp(1.75rem, 5vw, 2.75rem); box-shadow: var(--shadow-lg);">
            <div style="text-align: center; margin-bottom: 1.75rem;">
                <span class="brand-mark" style="width:52px;height:52px;margin:0 auto 1.25rem"><i data-lucide="smartphone"></i></span>
                <p class="eyebrow" style="justify-content:center"><span class="dot"></span>Two-factor sign-in</p>
                <h1 class="serif" style="font-size: 2.4rem; line-height: 1; margin-top: .6rem;">One more <em>step.</em></h1>
                <p class="muted" style="font-size: .9rem; margin: .6rem 0 0;">Enter the 6-digit code from your authenticator app, or one of your recovery codes.</p>
            </div>
            <form action="{{ url('/login/two-factor') }}" method="POST" class="form-grid">
                @csrf
                @if($errors->any())
                    <div class="alert alert-error" role="alert" style="margin:0"><i data-lucide="alert-circle"></i><span>{{ $errors->first() }}</span></div>
                @endif
                <div>
                    <label class="label" for="code">Code</label>
                    <input type="text" id="code" name="code" class="input mono" inputmode="numeric" autocomplete="one-time-code" maxlength="20" required autofocus style="font-size:1.2rem;letter-spacing:.2em;text-align:center">
                </div>
                <button type="submit" class="btn btn-primary btn-lg btn-block">Verify <i data-lucide="arrow-right"></i></button>
                <p class="muted small" style="text-align:center;margin:0"><a href="{{ route('login') }}" style="text-decoration:underline">Start again</a></p>
            </form>
        </div>
    </div>
</section>
@endsection
