@extends('layouts.admin')

@section('title', 'Settings')
@section('crumb', 'Setup')
@section('page_title', 'Settings')

@section('content')
<nav class="segmented" aria-label="Settings sections" style="margin-bottom:1.25rem;max-width:100%;overflow-x:auto">
    <a href="#business" class="tab"><i data-lucide="store" style="width:15px;height:15px"></i>Business</a>
    <a href="#payment" class="tab"><i data-lucide="credit-card" style="width:15px;height:15px"></i>Payment gateway</a>
    <a href="#email" class="tab"><i data-lucide="mail" style="width:15px;height:15px"></i>Email (SMTP)</a>
</nav>
<style>#business, #payment, #email { scroll-margin-top: 96px }</style>

<form action="{{ route('admin.settings.update') }}" method="POST" class="grid-2" style="align-items:start" id="business">
    @csrf
    <section class="card">
        <div class="card-head">
            <div>
                <h3>Business details</h3>
                <p class="muted small" style="margin:.2rem 0 0">Shown in the admin, on the booking page and in confirmations.</p>
            </div>
        </div>
        <div class="card-body form-grid">
            <div>
                <label class="label" for="business_name">Business name</label>
                <input type="text" id="business_name" name="business_name" class="input @error('business_name') is-invalid @enderror" value="{{ old('business_name', $settings->business_name ?? '') }}" required maxlength="255">
                @error('business_name')<p class="field-error">{{ $message }}</p>@enderror
            </div>
            <div class="form-row">
                <div>
                    <label class="label" for="business_email">Contact email</label>
                    <input type="email" id="business_email" name="business_email" class="input @error('business_email') is-invalid @enderror" value="{{ old('business_email', $settings->business_email ?? '') }}" required maxlength="255">
                    @error('business_email')<p class="field-error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="label" for="business_phone">Contact phone</label>
                    <input type="tel" id="business_phone" name="business_phone" class="input @error('business_phone') is-invalid @enderror" value="{{ old('business_phone', $settings->business_phone ?? '') }}" required maxlength="20">
                    @error('business_phone')<p class="field-error">{{ $message }}</p>@enderror
                </div>
            </div>
            <div style="max-width:180px">
                <label class="label" for="currency_symbol">Currency symbol</label>
                <input type="text" id="currency_symbol" name="currency_symbol" class="input @error('currency_symbol') is-invalid @enderror" value="{{ old('currency_symbol', $settings->currency_symbol ?? '₹') }}" required maxlength="5">
                @error('currency_symbol')<p class="field-error">{{ $message }}</p>@enderror
            </div>
        </div>
    </section>

    <div class="stack">
        <section class="card">
            <div class="card-head">
                <div>
                    <h3>Business hours</h3>
                    <p class="muted small" style="margin:.2rem 0 0">Shown for reference. Bookable times come from Time Slots.</p>
                </div>
            </div>
            <div class="card-body form-grid">
                <div class="form-row">
                    <div>
                        <label class="label" for="opening_time">Opens</label>
                        <select id="opening_time" name="opening_time" class="select" required>
                            @foreach(['06:00 AM', '07:00 AM', '08:00 AM', '09:00 AM', '10:00 AM', '11:00 AM', '12:00 PM'] as $time)
                                <option value="{{ $time }}" @selected(old('opening_time', $settings->opening_time ?? '') == $time)>{{ $time }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="label" for="closing_time">Closes</label>
                        <select id="closing_time" name="closing_time" class="select" required>
                            @foreach(['04:00 PM', '05:00 PM', '06:00 PM', '07:00 PM', '08:00 PM', '09:00 PM', '10:00 PM', '11:00 PM'] as $time)
                                <option value="{{ $time }}" @selected(old('closing_time', $settings->closing_time ?? '') == $time)>{{ $time }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="alert alert-info" style="margin:0">
                    <i data-lucide="info"></i>
                    <span>To change which start times guests can pick, edit the weekly schedule in <a href="{{ route('admin.timeslots') }}" style="text-decoration:underline;text-underline-offset:3px">Time Slots</a>.</span>
                </div>
            </div>
        </section>

        <section class="card">
            <div class="card-head"><h3>Booking preferences</h3></div>
            <div class="list">
                <a href="{{ route('admin.services') }}" class="list-item">
                    <span class="stat-icon"><i data-lucide="mic"></i></span>
                    <span class="grow"><span class="title" style="display:block">Services &amp; pricing</span><span class="sub" style="display:block">Podcasts, durations and prices guests can book</span></span>
                    <i data-lucide="chevron-right" class="muted" style="width:16px"></i>
                </a>
                <a href="{{ route('admin.timeslots') }}" class="list-item">
                    <span class="stat-icon"><i data-lucide="clock"></i></span>
                    <span class="grow"><span class="title" style="display:block">Weekly time slots</span><span class="sub" style="display:block">Open or close start times for each day</span></span>
                    <i data-lucide="chevron-right" class="muted" style="width:16px"></i>
                </a>
                <button type="button" class="list-item" onclick="toggleTheme()">
                    <span class="stat-icon"><i data-lucide="moon"></i></span>
                    <span class="grow"><span class="title" style="display:block">Dark mode</span><span class="sub" style="display:block">Switch between cream and ink themes (saved in this browser)</span></span>
                </button>
            </div>
        </section>

        <div class="row" style="justify-content:flex-end">
            <button type="submit" class="btn btn-primary btn-lg"><i data-lucide="save"></i>Save settings</button>
        </div>
    </div>
</form>

{{-- ===================== Payment gateway ===================== --}}
@php
    $p = $payment;
    $statusTone = !$p['enabled'] ? 'neutral' : ($p['configured'] ? ($p['mode'] === 'live' ? 'completed' : 'pending') : 'cancelled');
    $statusText = !$p['enabled'] ? 'Off: bookings arrive unpaid' : ($p['configured'] ? ($p['mode'] === 'live' ? 'Live: taking real payments' : 'Test mode: no real money') : 'On, but keys missing');
@endphp
<section class="card" id="payment" style="margin-top:1.5rem">
    <div class="card-head">
        <div class="row" style="gap:.85rem">
            <span class="stat-icon" style="width:42px;height:42px;background:var(--pop);color:var(--ink)"><i data-lucide="credit-card"></i></span>
            <div>
                <h3>Payment gateway</h3>
                <p class="muted small" style="margin:.2rem 0 0">How guests pay when they book from the public page.</p>
            </div>
        </div>
        <span class="badge" style="background:var(--st-{{ $statusTone }}-bg);color:var(--st-{{ $statusTone }}-fg)">{{ $statusText }}</span>
    </div>

    @if(!$p['storable'])
        <div class="card-body">
            <div class="alert alert-info" style="margin:0">
                <i data-lucide="database"></i>
                <span>Run <code class="kbd">php artisan migrate</code> to manage payment settings here.
                Until then, online payments use the Razorpay keys in the server’s <code class="kbd">.env</code> file
                ({{ $p['configured'] ? 'found, ' . ($p['mode'] ?? 'unknown') . ' mode' : 'not set' }}).</span>
            </div>
        </div>
    @else
    <form action="{{ route('admin.settings.payment') }}" method="POST" autocomplete="off">
        @csrf
        <div class="card-body form-grid" style="gap:1.35rem">
            @if($errors->has('payment'))
                <div class="alert alert-error" style="margin:0"><i data-lucide="alert-circle"></i><span>{{ $errors->first('payment') }}</span></div>
            @endif

            {{-- On / off --}}
            <label class="row" style="justify-content:space-between;gap:1rem;padding:1rem 1.1rem;border:1px solid var(--border);border-radius:var(--r-sm);cursor:pointer">
                <span>
                    <strong style="display:block">Accept online payments</strong>
                    <span class="muted small">On: guests pay at the last booking step. Off: the booking is saved as pending and you collect payment yourself.</span>
                </span>
                <span class="toggle">
                    <input type="hidden" name="payment_enabled" value="0">
                    <input type="checkbox" name="payment_enabled" value="1" @checked(old('payment_enabled', $p['enabled']))>
                    <span></span>
                </span>
            </label>

            {{-- Provider --}}
            <div>
                <span class="label">Provider</span>
                <div class="row" style="padding:.85rem 1.1rem;border:1px solid var(--text);border-radius:var(--r-sm);justify-content:space-between">
                    <span class="row" style="gap:.6rem">
                        <span class="avatar avatar-sm avatar-ink" aria-hidden="true">R</span>
                        <span><strong>Razorpay</strong> <span class="muted small">· UPI, cards, netbanking, wallets (INR)</span></span>
                    </span>
                    @if($p['mode'])
                        <span class="badge {{ $p['mode'] === 'live' ? 'badge-completed' : 'badge-pending' }}">{{ $p['mode'] === 'live' ? 'Live keys' : 'Test keys' }}</span>
                    @endif
                </div>
            </div>

            {{-- Keys --}}
            <div class="form-row">
                <div>
                    <label class="label" for="rzpKey">Key ID</label>
                    <input type="text" id="rzpKey" name="razorpay_key_id" class="input mono @error('razorpay_key_id') is-invalid @enderror"
                           value="{{ old('razorpay_key_id', $p['saved_key_id']) }}" placeholder="{{ $p['source'] === 'env' ? $p['key_id'] . ' (from .env)' : 'rzp_live_…' }}" spellcheck="false">
                    @error('razorpay_key_id')<p class="field-error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="label" for="rzpSecret">Key secret</label>
                    <input type="password" id="rzpSecret" name="razorpay_key_secret" class="input mono @error('razorpay_key_secret') is-invalid @enderror"
                           placeholder="{{ $p['masked_secret'] ? 'Saved ' . $p['masked_secret'] . '. Leave blank to keep' : 'Paste your key secret' }}" autocomplete="new-password" spellcheck="false">
                    @error('razorpay_key_secret')<p class="field-error">{{ $message }}</p>@enderror
                </div>
            </div>
            <p class="field-hint" style="margin:-.5rem 0 0">
                Find these in Razorpay Dashboard → Account &amp; Settings → API Keys
                (<a href="https://dashboard.razorpay.com/app/keys" target="_blank" rel="noopener" style="text-decoration:underline">open</a>).
                Use <span class="mono">rzp_test_</span> keys to try bookings without real money.
                The secret is stored encrypted and never shown again.
                @if($p['source'] === 'env') Right now the keys from the server’s <span class="mono">.env</span> file are in use; keys saved here take priority. @endif
            </p>

            {{-- Webhook --}}
            @php $whSet = (bool) \App\Support\PaymentGateway::webhookSecret(); @endphp
            <div style="padding:1rem 1.1rem;border:1px dashed var(--border-strong);border-radius:var(--r-sm)">
                <div class="row" style="justify-content:space-between">
                    <strong>Payment webhook <span class="muted small" style="font-weight:400">· recommended</span></strong>
                    <span class="badge {{ $whSet ? 'badge-completed' : 'badge-pending' }}">{{ $whSet ? 'Secret saved' : 'Not set up' }}</span>
                </div>
                <p class="muted small" style="margin:.4rem 0 .8rem">Confirms a booking even if the guest closes the tab right after paying. In Razorpay Dashboard → Account &amp; Settings → Webhooks, add this URL, choose a secret, and tick <span class="mono">payment.captured</span> and <span class="mono">order.paid</span>.</p>
                <div class="form-row">
                    <div>
                        <label class="label" for="whUrl">Webhook URL</label>
                        <input type="text" id="whUrl" class="input mono" value="{{ route('webhooks.razorpay') }}" readonly onclick="this.select()">
                    </div>
                    <div>
                        <label class="label" for="whSecret">Webhook secret</label>
                        <input type="password" id="whSecret" name="razorpay_webhook_secret" class="input mono" placeholder="{{ $whSet ? 'Saved. Leave blank to keep' : 'The secret you chose in Razorpay' }}" autocomplete="new-password">
                    </div>
                </div>
            </div>

            @if($p['saved_key_id'])
                <label class="check"><input type="checkbox" name="clear_keys" value="1"> Remove saved keys{{ config('services.razorpay.key') ? ' (fall back to .env keys)' : '' }}</label>
            @endif
        </div>
        <div class="card-foot">
            <div class="row">
                <button type="button" class="btn btn-ghost btn-sm" id="testPayBtn" @disabled(!$p['configured'])><i data-lucide="plug-zap"></i>Test connection</button>
                <span class="small" id="testPayResult" role="status"></span>
            </div>
            <button type="submit" class="btn btn-primary"><i data-lucide="save"></i>Save payment settings</button>
        </div>
    </form>
    @endif
</section>

{{-- ===================== Email (SMTP) ===================== --}}
@php
    $mailOn = \App\Support\BookingMailer::delivering();
    $mailer = config('mail.default');
    $from = config('mail.from.address');
    $mailStorable = \App\Support\MailSettings::storable();
    $smtpActive = $mailStorable && \App\Support\MailSettings::active($settings);
    $presets = \App\Support\MailSettings::PRESETS;
    try { $hasMailPassword = $mailStorable && filled($settings->mail_password); } catch (\Throwable $e) { $hasMailPassword = false; }
    $enc = old('mail_encryption', $settings->mail_encryption ?? 'ssl');
@endphp
<section class="card" id="email" style="margin-top:1.5rem">
    <div class="card-head">
        <div class="row" style="gap:.85rem">
            <span class="stat-icon" style="width:42px;height:42px;background:var(--pop);color:var(--ink)"><i data-lucide="mail"></i></span>
            <div>
                <h3>Email (SMTP)</h3>
                <p class="muted small" style="margin:.2rem 0 0">The mailbox that sends booking emails to guests and new-booking alerts to you.</p>
            </div>
        </div>
        <span class="badge {{ $mailOn ? 'badge-completed' : 'badge-pending' }}">
            {{ $mailOn ? 'Sending via ' . ($smtpActive ? $settings->mail_host : strtoupper($mailer) . ' (.env)') : 'Not sending yet' }}
        </span>
    </div>

    @if(!$mailStorable)
        <div class="card-body">
            <div class="alert alert-info" style="margin:0"><i data-lucide="database"></i>
                <span>Run <code class="kbd">php artisan migrate</code> to manage SMTP settings here. Until then the server’s <code class="kbd">.env</code> mail settings are used (<code class="kbd">MAIL_MAILER={{ $mailer }}</code>).</span>
            </div>
        </div>
    @else
    <form action="{{ route('admin.settings.mail') }}" method="POST" autocomplete="off" id="smtpForm">
        @csrf
        <div class="card-body form-grid" style="gap:1.35rem">
            @if($errors->has('mail'))
                <div class="alert alert-error" style="margin:0"><i data-lucide="alert-circle"></i><span>{{ $errors->first('mail') }}</span></div>
            @endif

            <label class="row" style="justify-content:space-between;gap:1rem;padding:1rem 1.1rem;border:1px solid var(--border);border-radius:var(--r-sm);cursor:pointer">
                <span>
                    <strong style="display:block">Send emails with these SMTP settings</strong>
                    <span class="muted small">Off: the server’s <span class="mono">.env</span> mail settings are used ({{ $smtpActive ? 'currently overridden' : 'currently ' . $mailer }}).</span>
                </span>
                <span class="toggle">
                    <input type="hidden" name="mail_enabled" value="0">
                    <input type="checkbox" name="mail_enabled" value="1" @checked(old('mail_enabled', $settings->mail_enabled ?? false))>
                    <span></span>
                </span>
            </label>

            <div>
                <span class="label">Quick setup</span>
                <div class="row">
                    @foreach($presets as $key => [$label, $host, $port, $secure])
                        <button type="button" class="tab" data-preset data-host="{{ $host }}" data-port="{{ $port }}" data-enc="{{ $secure }}">{{ $label }}</button>
                    @endforeach
                </div>
                <p class="field-hint">Fills in the server, port and security for common providers. You still add your own username and password.</p>
            </div>

            <div class="form-row form-row-smtp">
                <div>
                    <label class="label" for="mailHost">SMTP server</label>
                    <input type="text" id="mailHost" name="mail_host" class="input mono @error('mail_host') is-invalid @enderror" value="{{ old('mail_host', $settings->mail_host) }}" placeholder="smtp.hostinger.com" spellcheck="false">
                    @error('mail_host')<p class="field-error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="label" for="mailPort">Port</label>
                    <input type="number" id="mailPort" name="mail_port" class="input mono @error('mail_port') is-invalid @enderror" value="{{ old('mail_port', $settings->mail_port) }}" placeholder="465" min="1" max="65535">
                    @error('mail_port')<p class="field-error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="label" for="mailEnc">Security</label>
                    <select id="mailEnc" name="mail_encryption" class="select">
                        <option value="ssl" @selected($enc === 'ssl')>SSL (usually 465)</option>
                        <option value="tls" @selected($enc === 'tls')>TLS / STARTTLS (587)</option>
                        <option value="none" @selected($enc === 'none')>None (not recommended)</option>
                    </select>
                </div>
            </div>

            <div class="form-row">
                <div>
                    <label class="label" for="mailUser">Username</label>
                    <input type="text" id="mailUser" name="mail_username" class="input @error('mail_username') is-invalid @enderror" value="{{ old('mail_username', $settings->mail_username) }}" placeholder="bookings@yourdomain.com" autocomplete="off" spellcheck="false">
                    @error('mail_username')<p class="field-error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="label" for="mailPass">Password</label>
                    <input type="password" id="mailPass" name="mail_password" class="input @error('mail_password') is-invalid @enderror" placeholder="{{ $hasMailPassword ? 'Saved. Leave blank to keep' : 'Mailbox or app password' }}" autocomplete="new-password">
                    @error('mail_password')<p class="field-error">{{ $message }}</p>@enderror
                </div>
            </div>

            <div class="form-row">
                <div>
                    <label class="label" for="mailFrom">Send from (email)</label>
                    <input type="email" id="mailFrom" name="mail_from_address" class="input @error('mail_from_address') is-invalid @enderror" value="{{ old('mail_from_address', $settings->mail_from_address) }}" placeholder="bookings@yourdomain.com">
                    @error('mail_from_address')<p class="field-error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="label" for="mailFromName">Send from (name) <span class="opt">(optional)</span></label>
                    <input type="text" id="mailFromName" name="mail_from_name" class="input" value="{{ old('mail_from_name', $settings->mail_from_name) }}" placeholder="{{ $settings->business_name }}">
                </div>
            </div>

            <p class="field-hint" style="margin:-.4rem 0 0">
                Use the same address for “Username” and “Send from”: most providers refuse to send from other addresses.
                <strong>Gmail:</strong> turn on 2-step verification and use an <a href="https://myaccount.google.com/apppasswords" target="_blank" rel="noopener" style="text-decoration:underline">App password</a>, not your normal password.
                The password is stored encrypted and never shown again. Guest replies go to {{ $settings->business_email ?: 'your contact email' }}.
            </p>

            @if($hasMailPassword)
                <label class="check"><input type="checkbox" name="clear_mail_password" value="1"> Remove saved password</label>
            @endif
        </div>
        <div class="card-foot" style="justify-content:flex-end">
            <button type="submit" class="btn btn-primary"><i data-lucide="save"></i>Save email settings</button>
        </div>
    </form>
    @endif

    {{-- Test --}}
    <div class="card-body" style="border-top:1px solid var(--border)">
        <span class="label">Send a test email</span>
        <div class="row" style="flex-wrap:wrap">
            <input type="email" id="testMailTo" class="input" style="max-width:320px" value="{{ $settings->business_email }}" placeholder="you@example.com" aria-label="Send test email to">
            <button type="button" class="btn btn-ghost" id="testMailBtn"><i data-lucide="send"></i>Send test email</button>
        </div>
        <p class="small" id="testMailResult" role="status" style="margin:.6rem 0 0"></p>
        <p class="field-hint">Uses the saved settings, so save first. Sent from <strong>{{ $from }}</strong>.
            @if(!$mailOn) Right now emails are only written to <span class="mono">storage/logs/laravel.log</span>.@endif
        </p>
    </div>

    {{-- What gets sent --}}
    <details class="card-body" style="border-top:1px solid var(--border)">
        <summary style="cursor:pointer;font-weight:600">Which emails are sent?</summary>
        <div class="list" style="margin-top:.75rem">
            @foreach([
                ['inbox', 'Booking request received', 'To the guest, when online payments are off'],
                ['calendar-check', 'You’re booked (with calendar invite)', 'To the guest, after payment, or when you approve a request'],
                ['calendar-x-2', 'Session cancelled', 'To the guest, when you reject or cancel'],
                ['sparkles', 'Thanks for being on the show', 'To the guest, when you mark a session completed'],
                ['pencil', 'Booking updated', 'To the guest, when you edit a booking and tick “Email the guest”'],
                ['bell', 'New booking alert', 'To you at ' . ($settings->business_email ?: 'your contact email') . ', for every new booking'],
            ] as [$icon, $title, $sub])
                <div class="list-item" style="padding-left:0;padding-right:0">
                    <span class="stat-icon"><i data-lucide="{{ $icon }}"></i></span>
                    <span class="grow"><span class="title" style="display:block">{{ $title }}</span><span class="sub" style="display:block">{{ $sub }}</span></span>
                </div>
            @endforeach
        </div>
    </details>
</section>
@endsection

@section('scripts')
<script>
// Email (SMTP): provider presets, port follows security, test send.
document.querySelectorAll('[data-preset]').forEach((b) => b.addEventListener('click', () => {
    document.getElementById('mailHost').value = b.dataset.host;
    document.getElementById('mailPort').value = b.dataset.port;
    document.getElementById('mailEnc').value = b.dataset.enc;
    document.querySelectorAll('[data-preset]').forEach((x) => x.classList.toggle('active', x === b));
    const toggle = document.querySelector('#smtpForm input[type=checkbox][name=mail_enabled]');
    if (toggle) toggle.checked = true;
    document.getElementById('mailUser').focus();
}));
document.getElementById('mailEnc')?.addEventListener('change', (e) => {
    const port = document.getElementById('mailPort');
    const defaults = { ssl: '465', tls: '587', none: '25' };
    if (!port.value || Object.values(defaults).includes(port.value)) port.value = defaults[e.target.value];
});
document.getElementById('testMailBtn')?.addEventListener('click', async (e) => {
    const btn = e.currentTarget, out = document.getElementById('testMailResult');
    btn.disabled = true; out.textContent = 'Sending… (can take up to 15 seconds)'; out.style.color = '';
    try {
        const res = await fetch(@json(route('admin.settings.mail.test')), {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content, 'Accept': 'application/json', 'Content-Type': 'application/json' },
            body: JSON.stringify({ to: document.getElementById('testMailTo').value }),
        });
        const data = await res.json();
        out.textContent = data.message || (data.errors ? Object.values(data.errors).flat().join(' ') : (data.ok ? 'Sent.' : 'Could not send.'));
        out.style.color = data.ok ? 'var(--success)' : 'var(--danger)';
    } catch (err) {
        out.textContent = 'Could not reach the server.'; out.style.color = 'var(--danger)';
    } finally { btn.disabled = false; }
});
document.getElementById('testPayBtn')?.addEventListener('click', async (e) => {
    const btn = e.currentTarget, out = document.getElementById('testPayResult');
    btn.disabled = true; out.textContent = 'Checking…'; out.style.color = '';
    try {
        const res = await fetch(@json(route('admin.settings.payment.test')), {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content, 'Accept': 'application/json' },
        });
        const data = await res.json();
        out.textContent = data.message || (data.ok ? 'Connected.' : 'Could not connect.');
        out.style.color = data.ok ? 'var(--success)' : 'var(--danger)';
    } catch (err) {
        out.textContent = 'Could not reach the server.'; out.style.color = 'var(--danger)';
    } finally { btn.disabled = false; }
});
</script>
@endsection
