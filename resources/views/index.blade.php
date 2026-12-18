@extends('layouts.site')

@php
    $brand = $siteSettings->business_name ?? 'In A Swank Way!';
    $cur = $siteSettings->currency_symbol ?? '₹';
    $fmt = fn ($n) => $cur . number_format((float) $n, ((float) $n == floor((float) $n)) ? 0 : 2);
    $email = $siteSettings->business_email ?? null;
    $payOnline = \App\Support\PaymentGateway::enabled(); // Admin → Settings → Payment gateway
@endphp

@section('hide_footer', '1')

@section('content')

{{-- ============================================================ Booking --}}
<section class="sec bk-only" id="book">
    <div class="wrap">
        <div class="head bk-head">
            <p class="eyebrow"><span class="dot"></span>Book a session</p>
            <h1 class="h2">Pull up a <em>chair.</em></h1>
            <p class="lede">Four short steps. You can go back and change anything before you {{ $payOnline ? 'pay' : 'confirm' }}.</p>
            <nav class="bk-switch" aria-label="Booking type">
                <a href="{{ route('booking.index') }}" class="on" aria-current="page">Podcast session</a>
                <a href="{{ route('studio.index') }}">Studio booking</a>
            </nav>
        </div>

        @if(session('error'))
            <div class="bk-alert" role="alert" style="margin:0 0 20px">{{ session('error') }}</div>
        @endif

        @if($services->isEmpty())
            <div class="bk-panel"><div class="bk-empty">Bookings open soon. In the meantime, @if($email)<a href="mailto:{{ $email }}">email us</a>@else get in touch @endif and we'll find you a slot.</div></div>
        @else
        <form action="{{ route('booking.store') }}" method="POST" id="bookingForm" class="bk" novalidate>
            @csrf
            <input type="hidden" name="appointment_date" id="selectedDateInput">
            <input type="hidden" name="appointment_time" id="selectedSlotInput">
            {{-- Anti-spam: signed "form opened" time + a honeypot field people never see or fill --}}
            <input type="hidden" name="_started" value="{{ $formStamp }}">
            <div aria-hidden="true" style="position:absolute;left:-10000px;width:1px;height:1px;overflow:hidden">
                <label for="company_website">Leave this field empty</label>
                <input type="text" id="company_website" name="company_website" tabindex="-1" autocomplete="off">
            </div>

            <ol class="bk-steps" aria-label="Booking steps">
                @foreach([1 => 'Show', 2 => 'Date & time', 3 => 'Your details', 4 => 'Review & pay'] as $n => $label)
                    <li data-step-tab="{{ $n }}">
                        <button type="button" data-go="{{ $n }}" aria-label="Step {{ $n }}: {{ $label }}">
                            <span class="n">0{{ $n }}</span>
                            <span class="lbl"><span class="k">{{ $label }}</span><span class="v" data-tab-value="{{ $n }}">&nbsp;</span></span>
                        </button>
                    </li>
                @endforeach
            </ol>

            <div class="bk-grid">
                <div class="bk-panel">

                    {{-- Step 1: show --}}
                    <fieldset class="bk-step" data-step="1">
                        <legend class="bk-h" tabindex="-1">Which show are you booking?</legend>
                        <p class="bk-sub">Every show has its own format and session length.</p>
                        <div class="bk-svcs" role="radiogroup" aria-label="Shows">
                            @foreach($services as $i => $service)
                                <label class="bk-svc">
                                    <input type="radio" name="service_id" value="{{ $service->id }}"
                                           data-name="{{ $service->name }}" data-price="{{ $service->price }}" data-duration="{{ $service->duration }}">
                                    <span class="tick" aria-hidden="true">✓</span>
                                    <span class="tag">Show {{ str_pad($i + 1, 2, '0', STR_PAD_LEFT) }}</span>
                                    <span class="nm">{{ $service->name }}</span>
                                    @if($service->description)<p class="desc">{{ $service->description }}</p>@endif
                                    <span class="meta">
                                        <span class="bk-chip">{{ $service->duration }} min</span>
                                        <span class="price">{{ $fmt($service->price) }}</span>
                                    </span>
                                </label>
                            @endforeach
                        </div>
                    </fieldset>

                    {{-- Step 2: date & time --}}
                    <fieldset class="bk-step" data-step="2" hidden>
                        <legend class="bk-h" tabindex="-1">When suits you?</legend>
                        <p class="bk-sub">Days with a dot have open slots. Times are shown in the studio’s local time.</p>
                        <div class="bk-when">
                            <div>
                                <div class="bk-cal-head">
                                    <span class="bk-month" id="calMonth" aria-live="polite"></span>
                                    <span class="bk-arrows">
                                        <button type="button" class="bk-icon" id="prevMonth" onclick="changeMonth(-1)" aria-label="Previous month">←</button>
                                        <button type="button" class="bk-icon" onclick="changeMonth(1)" aria-label="Next month">→</button>
                                    </span>
                                </div>
                                <div class="bk-dow" aria-hidden="true"><span>S</span><span>M</span><span>T</span><span>W</span><span>T</span><span>F</span><span>S</span></div>
                                <div class="bk-days" id="calGrid"></div>
                                <div class="bk-legend"><span><i></i>Slots available</span></div>
                            </div>
                            <div>
                                <div class="bk-slots-head"><strong id="slotsTitle">Pick a date</strong><span id="slotsCount"></span></div>
                                <div id="slots"></div>
                            </div>
                        </div>
                    </fieldset>

                    {{-- Step 3: details --}}
                    <fieldset class="bk-step" data-step="3" hidden>
                        <legend class="bk-h" tabindex="-1">Tell us about you.</legend>
                        <p class="bk-sub">We’ll use these to confirm your session and reach you if anything changes.</p>
                        <div class="bk-fields">
                            <div class="fld" data-field="full_name">
                                <label for="fullName">Full name</label>
                                <input id="fullName" name="full_name" type="text" autocomplete="name" maxlength="255" required>
                                <p class="err" hidden></p>
                            </div>
                            <div class="frow">
                                <div class="fld" data-field="email">
                                    <label for="email">Email</label>
                                    <input id="email" name="email" type="email" autocomplete="email" maxlength="255" required>
                                    <p class="err" hidden></p>
                                </div>
                                <div class="fld" data-field="phone">
                                    <label for="phone">Phone / WhatsApp</label>
                                    <input id="phone" name="phone" type="tel" autocomplete="tel" maxlength="20" required>
                                    <p class="err" hidden></p>
                                </div>
                            </div>
                        </div>
                    </fieldset>

                    {{-- Step 4: review --}}
                    <fieldset class="bk-step" data-step="4" hidden>
                        <legend class="bk-h" tabindex="-1">Looks good?</legend>
                        <p class="bk-sub">{{ $payOnline ? 'Check your booking, then pay to lock in your slot.' : 'Check your booking, then send your request.' }}</p>
                        <dl class="bk-review">
                            <div class="bk-rv"><dt>Show</dt><dd><span class="big-v" data-rv="show"></span><span class="small-v" data-rv="duration"></span></dd><button type="button" class="bk-edit" data-go="1">Change</button></div>
                            <div class="bk-rv"><dt>When</dt><dd><span class="big-v" data-rv="date"></span><span class="small-v" data-rv="time"></span></dd><button type="button" class="bk-edit" data-go="2">Change</button></div>
                            <div class="bk-rv"><dt>Guest</dt><dd><span class="big-v" data-rv="name"></span><span class="small-v" data-rv="contact"></span></dd><button type="button" class="bk-edit" data-go="3">Change</button></div>
                        </dl>
                        <div class="bk-total"><span>{{ $payOnline ? 'Total to pay' : 'Session fee' }}</span><strong data-rv="total"></strong></div>
                        <p class="bk-secure">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="10" width="16" height="11" rx="2"></rect><path d="M8 10V7a4 4 0 0 1 8 0v3"></path></svg>
                            @if($payOnline)
                                Secure payment via Razorpay. Your slot is confirmed as soon as payment goes through.
                            @else
                                No payment now. We’ll confirm your session and share payment details with you.
                            @endif
                        </p>
                        @if(config('services.turnstile.site_key'))
                            <div class="cf-turnstile" data-sitekey="{{ config('services.turnstile.site_key') }}" data-theme="light" style="margin-top:18px"></div>
                        @endif
                        <div class="bk-alert" id="submitError" role="alert" hidden></div>
                    </fieldset>

                    <div class="bk-nav">
                        <button type="button" class="btn btn-ghost" id="backBtn">← Back</button>
                        <span class="bk-count" id="stepCount">Step 1 of 4</span>
                        <button type="button" class="btn" id="nextBtn"><span class="roll"><span>Continue</span><span aria-hidden="true">Continue</span></span><span class="arr">→</span></button>
                        <button type="submit" class="btn btn-pop" id="payBtn" hidden>@if($payOnline)<span><span id="payLabel">Pay</span><span class="pay-x">&nbsp;&amp; confirm</span></span>@else<span>Send booking request</span>@endif<span class="arr">→</span></button>
                    </div>
                    <p class="bk-hint" id="stepHint" aria-live="polite"></p>
                </div>

                {{-- Live summary --}}
                <aside class="bk-sum" aria-label="Your booking">
                    <p class="eyebrow"><span class="dot"></span>Your booking</p>
                    <h3 id="sumTitle">Nothing picked yet.</h3>
                    <dl>
                        <div><dt>Show</dt><dd class="empty" data-sum="show">Not chosen</dd></div>
                        <div><dt>Length</dt><dd class="empty" data-sum="duration">—</dd></div>
                        <div><dt>Date</dt><dd class="empty" data-sum="date">Not chosen</dd></div>
                        <div><dt>Time</dt><dd class="empty" data-sum="time">Not chosen</dd></div>
                        <div><dt>Guest</dt><dd class="empty" data-sum="name">—</dd></div>
                    </dl>
                    <div class="tot"><span>Total</span><strong data-sum="total">{{ $cur }}0</strong></div>
                    <p class="note">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="flex:none;margin-top:2px"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path></svg>
                        {{ $payOnline ? 'Nothing is charged until the last step.' : 'No payment needed to book.' }}
                    </p>
                </aside>
            </div>
        </form>
        @endif
    </div>
</section>

@endsection

@section('scripts')
@if($payOnline)<script src="https://checkout.razorpay.com/v1/checkout.js"></script>@endif
@if(config('services.turnstile.site_key'))<script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>@endif
<script>
(function () {
    const form = document.getElementById('bookingForm');
    if (!form) return;

    const BLOCKED_DATA = @json($blockedSlots);
    const WEEKLY_SCHEDULE = @json($weeklySchedule);
    const CUR = @json($cur);
    const BRAND = @json($brand);
    const PAY_ONLINE = @json($payOnline);
    const TOTAL_STEPS = 4;

    const $ = (s, r = document) => r.querySelector(s);
    const $$ = (s, r = document) => Array.from(r.querySelectorAll(s));
    const money = (v) => CUR + Number(v).toLocaleString('en-IN', { maximumFractionDigits: 2 });
    const ymd = (d) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
    const longDate = (d) => d.toLocaleDateString('en-GB', { weekday: 'long', day: 'numeric', month: 'long' });
    const shortDate = (d) => d.toLocaleDateString('en-GB', { weekday: 'short', day: 'numeric', month: 'short' });
    const esc = (v) => String(v).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const toMinutes = (t) => {
        const m = /^(\d{1,2}):(\d{2})\s*(AM|PM)$/i.exec(String(t).trim());
        if (!m) return 0;
        let h = Number(m[1]) % 12; if (m[3].toUpperCase() === 'PM') h += 12;
        return h * 60 + Number(m[2]);
    };

    const today = new Date(); today.setHours(0, 0, 0, 0);
    const state = { step: 1, service: null, date: null, slot: null };
    let viewMonth = new Date(today.getFullYear(), today.getMonth(), 1);

    // ------------------------------------------------------------ availability
    function slotsFor(date) {
        const day = date.toLocaleDateString('en-US', { weekday: 'long' });
        const blocked = (BLOCKED_DATA[ymd(date)] || []).map((s) => s.time_slot);
        const isToday = date.getTime() === today.getTime();
        const now = new Date(); const nowMin = now.getHours() * 60 + now.getMinutes();
        return (WEEKLY_SCHEDULE[day] || [])
            .filter((s) => s.is_active)
            .map((s) => ({ time: s.time_slot, min: toMinutes(s.time_slot), taken: blocked.includes(s.time_slot) || (isToday && toMinutes(s.time_slot) <= nowMin) }))
            .sort((a, b) => a.min - b.min);
    }
    const hasOpen = (date) => date >= today && slotsFor(date).some((s) => !s.taken);

    // ------------------------------------------------------------ calendar
    function renderCalendar() {
        $('#calMonth').textContent = viewMonth.toLocaleDateString('en-GB', { month: 'long', year: 'numeric' });
        $('#prevMonth').disabled = viewMonth <= new Date(today.getFullYear(), today.getMonth(), 1);
        const startWeekday = viewMonth.getDay();
        const days = new Date(viewMonth.getFullYear(), viewMonth.getMonth() + 1, 0).getDate();
        let html = '';
        for (let i = 0; i < startWeekday; i++) html += '<span></span>';
        for (let d = 1; d <= days; d++) {
            const date = new Date(viewMonth.getFullYear(), viewMonth.getMonth(), d);
            const open = hasOpen(date);
            const sel = state.date && date.getTime() === state.date.getTime();
            const cls = ['bk-day', date.getTime() === today.getTime() ? 'today' : '', sel ? 'sel' : ''].join(' ');
            html += `<button type="button" class="${cls}" data-day="${d}" ${open ? '' : 'disabled'} aria-pressed="${sel}" aria-label="${longDate(date)}${open ? '' : ', unavailable'}">${d}</button>`;
        }
        $('#calGrid').innerHTML = html;
    }
    window.changeMonth = function (n) {
        viewMonth = new Date(viewMonth.getFullYear(), viewMonth.getMonth() + n, 1);
        renderCalendar();
    };
    $('#calGrid').addEventListener('click', (e) => {
        const b = e.target.closest('button[data-day]');
        if (!b || b.disabled) return;
        state.date = new Date(viewMonth.getFullYear(), viewMonth.getMonth(), Number(b.dataset.day));
        state.slot = null;
        renderCalendar(); renderSlots(); sync();
    });

    function renderSlots() {
        const box = $('#slots');
        if (!state.date) {
            $('#slotsTitle').textContent = 'Pick a date';
            $('#slotsCount').textContent = '';
            box.innerHTML = '<div class="bk-empty">Choose a day on the calendar to see open times.</div>';
            return;
        }
        const list = slotsFor(state.date);
        const free = list.filter((s) => !s.taken).length;
        $('#slotsTitle').textContent = longDate(state.date);
        $('#slotsCount').textContent = free ? `${free} open` : '';
        if (!free) { box.innerHTML = '<div class="bk-empty">No open times on this day. Try another date.</div>'; return; }
        const groups = [['Morning', (m) => m < 720], ['Afternoon', (m) => m >= 720 && m < 1020], ['Evening', (m) => m >= 1020]];
        box.innerHTML = groups.map(([label, test]) => {
            const items = list.filter((s) => test(s.min));
            if (!items.length) return '';
            return `<p class="bk-period">${label}</p><div class="bk-slot-grid">` + items.map((s) =>
                `<button type="button" class="bk-slot ${state.slot === s.time ? 'sel' : ''}" data-slot="${esc(s.time)}" ${s.taken ? 'disabled aria-label="' + esc(s.time) + ', unavailable"' : ''} aria-pressed="${state.slot === s.time}">${esc(s.time)}</button>`
            ).join('') + '</div>';
        }).join('');
    }
    $('#slots').addEventListener('click', (e) => {
        const b = e.target.closest('button[data-slot]');
        if (!b || b.disabled) return;
        state.slot = b.dataset.slot;
        renderSlots(); sync();
    });

    // ------------------------------------------------------------ service
    $$('input[name="service_id"]').forEach((r) => r.addEventListener('change', () => {
        state.service = { id: r.value, name: r.dataset.name, price: r.dataset.price, duration: r.dataset.duration };
        sync();
    }));

    // ------------------------------------------------------------ details validation
    const fields = {
        full_name: { el: $('#fullName'), test: (v) => v.trim().length >= 2, msg: 'Please enter your name.' },
        email: { el: $('#email'), test: (v) => /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(v.trim()), msg: 'Please enter a valid email address.' },
        phone: { el: $('#phone'), test: (v) => v.replace(/\D/g, '').length >= 7 && v.length <= 20, msg: 'Please enter a phone number we can reach you on.' },
    };
    function setFieldError(name, msg) {
        const wrap = $(`.fld[data-field="${name}"]`);
        if (!wrap) return;
        wrap.classList.toggle('invalid', !!msg);
        const p = $('.err', wrap); p.textContent = msg || ''; p.hidden = !msg;
        fields[name]?.el.setAttribute('aria-invalid', msg ? 'true' : 'false');
    }
    Object.entries(fields).forEach(([name, f]) => {
        f.el.addEventListener('input', () => { if (f.el.closest('.invalid') && f.test(f.el.value)) setFieldError(name, ''); sync(); });
        f.el.addEventListener('blur', () => { if (f.el.value && !f.test(f.el.value)) setFieldError(name, f.msg); });
    });

    // ------------------------------------------------------------ steps
    function stepProblem(n) {
        if (n === 1 && !state.service) return 'Choose a show to continue.';
        if (n === 2 && !state.date) return 'Pick a date to continue.';
        if (n === 2 && !state.slot) return 'Pick a time to continue.';
        if (n === 3) {
            let bad = null;
            Object.entries(fields).forEach(([name, f]) => { if (!f.test(f.el.value)) { setFieldError(name, f.msg); bad = bad || f.el; } });
            if (bad) { bad.focus(); return 'Please check your details.'; }
        }
        return null;
    }
    const isComplete = (n) => (n === 1 && !!state.service) || (n === 2 && !!state.date && !!state.slot)
        || (n === 3 && Object.values(fields).every((f) => f.test(f.el.value)));

    function goTo(n, { focus = true } = {}) {
        // Can't jump past an incomplete step.
        for (let i = 1; i < n; i++) if (!isComplete(i)) { n = i; break; }
        state.step = n;
        $$('.bk-step').forEach((fs) => {
            const on = Number(fs.dataset.step) === n;
            fs.hidden = !on;
            fs.classList.toggle('enter', on);
        });
        $('#stepHint').textContent = '';
        $('#submitError').hidden = true;
        sync();
        if (focus) {
            const top = $('.bk-steps').getBoundingClientRect().top;
            if (top < 0 || top > window.innerHeight * .6) $('.bk-steps').scrollIntoView({ behavior: 'smooth', block: 'start' });
            setTimeout(() => $(`.bk-step[data-step="${n}"] .bk-h`).focus({ preventScroll: true }), 50);
        }
    }

    $('#nextBtn').addEventListener('click', () => {
        const problem = stepProblem(state.step);
        if (problem) { $('#stepHint').textContent = problem; return; }
        goTo(state.step + 1);
    });
    $('#backBtn').addEventListener('click', () => goTo(Math.max(1, state.step - 1)));
    form.addEventListener('click', (e) => {
        const b = e.target.closest('[data-go]');
        if (b && !b.disabled) goTo(Number(b.dataset.go));
    });
    // Enter in a text field moves forward instead of submitting early.
    form.addEventListener('keydown', (e) => {
        if (e.key === 'Enter' && e.target.matches('input') && state.step < TOTAL_STEPS) { e.preventDefault(); $('#nextBtn').click(); }
    });

    // ------------------------------------------------------------ summary + UI sync
    function setSum(key, text, empty) {
        const el = $(`[data-sum="${key}"]`); el.textContent = text; el.classList.toggle('empty', !!empty);
    }
    function sync() {
        const s = state.service;
        $('#selectedDateInput').value = state.date ? ymd(state.date) : '';
        $('#selectedSlotInput').value = state.slot || '';

        setSum('show', s ? s.name : 'Not chosen', !s);
        setSum('duration', s ? `${s.duration} min` : '—', !s);
        setSum('date', state.date ? shortDate(state.date) : 'Not chosen', !state.date);
        setSum('time', state.slot || 'Not chosen', !state.slot);
        const name = fields.full_name.el.value.trim();
        setSum('name', name || '—', !name);
        setSum('total', s ? money(s.price) : CUR + '0', false);
        $('#sumTitle').textContent = s ? s.name : 'Nothing picked yet.';

        // Step tabs
        const tabVals = {
            1: s ? s.name : '',
            2: state.date ? `${shortDate(state.date)}${state.slot ? ' · ' + state.slot : ''}` : '',
            3: name,
            4: s ? money(s.price) : '',
        };
        $$('[data-step-tab]').forEach((li) => {
            const n = Number(li.dataset.stepTab);
            let reachable = true; for (let i = 1; i < n; i++) if (!isComplete(i)) reachable = false;
            li.classList.toggle('is-current', n === state.step);
            li.classList.toggle('is-done', n !== state.step && n < TOTAL_STEPS && isComplete(n));
            li.querySelector('button').disabled = !reachable;
            if (n === state.step) li.querySelector('button').setAttribute('aria-current', 'step'); else li.querySelector('button').removeAttribute('aria-current');
            $(`[data-tab-value="${n}"]`).textContent = tabVals[n] || '\u00a0';
        });

        // Review
        if (s) {
            $('[data-rv="show"]').textContent = s.name;
            $('[data-rv="duration"]').textContent = `${s.duration} minute session`;
            $('[data-rv="total"]').textContent = money(s.price);
            if ($('#payLabel')) $('#payLabel').textContent = `Pay ${money(s.price)}`;
        }
        $('[data-rv="date"]').textContent = state.date ? longDate(state.date) : '';
        $('[data-rv="time"]').textContent = state.slot ? `${state.slot}${s ? ' · ' + s.duration + ' min' : ''}` : '';
        $('[data-rv="name"]').textContent = name;
        $('[data-rv="contact"]').textContent = [fields.email.el.value.trim(), fields.phone.el.value.trim()].filter(Boolean).join(' · ');

        // Nav buttons
        $('#stepCount').textContent = `Step ${state.step} of ${TOTAL_STEPS}`;
        $('#backBtn').classList.toggle('is-hidden', state.step === 1);
        $('#nextBtn').hidden = state.step === TOTAL_STEPS;
        $('#payBtn').hidden = state.step !== TOTAL_STEPS;
    }

    // ------------------------------------------------------------ submit (unchanged flow: JSON → Razorpay → /payment/verify)
    const FIELD_STEP = { service_id: 1, appointment_date: 2, appointment_time: 2, full_name: 3, email: 3, phone: 3 };
    function showSubmitError(msg) { const b = $('#submitError'); b.textContent = msg; b.hidden = false; if (window.turnstile) { try { window.turnstile.reset(); } catch (e) {} } }
    function setLoading(on) {
        const b = $('#payBtn'); b.classList.toggle('is-loading', on); b.disabled = on;
        $('#backBtn').disabled = on;
        if (!on && window.turnstile) { try { window.turnstile.reset(); } catch (e) {} } // tokens are single-use
    }

    form.addEventListener('submit', function (e) {
        e.preventDefault();
        for (let i = 1; i < TOTAL_STEPS; i++) if (!isComplete(i)) { goTo(i); $('#stepHint').textContent = stepProblem(i) || ''; return; }
        if (PAY_ONLINE && typeof Razorpay === 'undefined') { showSubmitError('The payment window could not load. Check your connection and try again.'); return; }

        setLoading(true);
        fetch(form.action, {
            method: 'POST',
            body: new FormData(form),
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
        })
        .then(async (res) => ({ ok: res.ok, status: res.status, data: await res.json().catch(() => ({})) }))
        .then(({ ok, status, data }) => {
            if (status === 429) {
                setLoading(false);
                showSubmitError('Too many attempts. Please wait a minute and try again.');
                return;
            }
            if (data.errors) {
                setLoading(false);
                const keys = Object.keys(data.errors);
                // A time the server says is gone: mark it taken here too and ask for another.
                if (data.errors.appointment_time && state.date && state.slot) {
                    const key = ymd(state.date);
                    (BLOCKED_DATA[key] = BLOCKED_DATA[key] || []).push({ date: key, time_slot: state.slot });
                    state.slot = null;
                    renderCalendar(); renderSlots(); sync();
                }
                keys.forEach((k) => setFieldError(k, data.errors[k][0]));
                const target = Math.min(...keys.map((k) => FIELD_STEP[k] || TOTAL_STEPS));
                if (target < TOTAL_STEPS) {
                    goTo(target);
                    $('#stepHint').textContent = keys.filter((k) => FIELD_STEP[k] === target).map((k) => data.errors[k][0]).join(' ');
                } else {
                    showSubmitError(Object.values(data.errors).flat().join(' '));
                }
                return;
            }
            if (ok && data.redirect) { window.location.href = data.redirect; return; } // payments off: no checkout
            if (!ok || !data.razorpay_order_id) {
                setLoading(false);
                showSubmitError(data.message || 'We couldn’t start the payment just now. Please try again in a moment, or contact us to book.');
                return;
            }
            const rzp = new Razorpay({
                key: data.key,
                amount: data.amount,
                currency: 'INR',
                name: BRAND,
                description: 'Podcast session: ' + data.service_name,
                order_id: data.razorpay_order_id,
                handler: function (response) {
                    window.location.href = "{{ route('payment.verify') }}?appointment_id=" + data.appointment_id +
                        '&razorpay_payment_id=' + encodeURIComponent(response.razorpay_payment_id) +
                        '&razorpay_order_id=' + encodeURIComponent(response.razorpay_order_id) +
                        '&razorpay_signature=' + encodeURIComponent(response.razorpay_signature);
                },
                prefill: { name: data.customer_name, email: data.customer_email, contact: data.customer_phone },
                theme: { color: '#35322E' },
                modal: { ondismiss: () => { setLoading(false); showSubmitError('Payment was cancelled. Your details are saved here. Press pay to try again.'); } },
            });
            rzp.on('payment.failed', function (response) {
                setLoading(false);
                showSubmitError('Payment failed: ' + response.error.description);
            });
            rzp.open();
        })
        .catch(() => {
            setLoading(false);
            showSubmitError('Something went wrong. Please check your connection and try again.');
        });
    });

    // ------------------------------------------------------------ init
    // Pre-select a show when there is only one, or when linked with ?show=ID.
    const pre = new URLSearchParams(location.search).get('show');
    const radios = $$('input[name="service_id"]');
    const preRadio = radios.find((r) => r.value === pre) || (radios.length === 1 ? radios[0] : null);
    if (preRadio) { preRadio.checked = true; preRadio.dispatchEvent(new Event('change')); }

    // Start on the first day with open slots (look ahead ~2 months).
    for (let i = 0; i < 62; i++) {
        const d = new Date(today); d.setDate(d.getDate() + i);
        if (hasOpen(d)) { state.date = d; viewMonth = new Date(d.getFullYear(), d.getMonth(), 1); break; }
    }
    renderCalendar(); renderSlots(); goTo(1, { focus: false });
})();
</script>
@endsection
