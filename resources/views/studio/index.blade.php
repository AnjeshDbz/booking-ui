@extends('layouts.site')

@section('title', 'Book the studio — ' . ($siteSettings->business_name ?? 'In A Swank Way!'))
@section('description', 'Book a podcast recording studio. Choose a studio, pick a date, time and duration, and send your request.')

@php
    $cur = $siteSettings->currency_symbol ?? '₹';
    $fmt = fn ($n) => $cur . number_format((float) $n, ((float) $n == floor((float) $n)) ? 0 : 2);
    $email = $siteSettings->business_email ?? null;
    $tzLabel = \App\Support\StudioAvailability::now()->format('T');
@endphp

@section('hide_footer', '1')

@section('content')
<section class="sec bk-only" id="book">
    <div class="wrap">
        <div class="head bk-head">
            <p class="eyebrow"><span class="dot"></span>Studio booking</p>
            <h1 class="h2">Your room, <em>on air.</em></h1>
            <p class="lede">Book a podcast recording studio in five short steps. Send a request, and we’ll confirm it with you.</p>
            <nav class="bk-switch" aria-label="Booking type">
                <a href="{{ route('booking.index') }}">Podcast session</a>
                <a href="{{ route('studio.index') }}" class="on" aria-current="page">Studio booking</a>
            </nav>
        </div>

        @if($studios->isEmpty())
            <div class="bk-panel"><div class="bk-empty">Studio bookings open soon. In the meantime, @if($email)<a href="mailto:{{ $email }}">email us</a>@else get in touch @endif and we’ll find you a time.</div></div>
        @else
        <form action="{{ route('studio.store') }}" method="POST" id="studioForm" class="bk" novalidate>
            @csrf
            <input type="hidden" name="date" id="fDate">
            <input type="hidden" name="start" id="fStart">
            <input type="hidden" name="duration" id="fDuration">
            <input type="hidden" name="_started" value="{{ $formStamp }}">
            <div aria-hidden="true" style="position:absolute;left:-10000px;width:1px;height:1px;overflow:hidden">
                <label for="company_website">Leave this field empty</label>
                <input type="text" id="company_website" name="company_website" tabindex="-1" autocomplete="off">
            </div>

            <ol class="bk-steps bk-steps-5" aria-label="Booking steps">
                @foreach([1 => 'Studio', 2 => 'Date & time', 3 => 'Your details', 4 => 'Requirements', 5 => 'Review'] as $n => $label)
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

                    {{-- 1. Studio --}}
                    <fieldset class="bk-step" data-step="1">
                        <legend class="bk-h" tabindex="-1">Choose your studio.</legend>
                        <p class="bk-sub">Every studio is ready to record. Pick the one that suits your show.</p>
                        <div class="st-list" role="radiogroup" aria-label="Studios">
                            @foreach($studios as $s)
                                @php $photos = $s->photoUrls(); @endphp
                                <label class="st-card">
                                    <input type="radio" name="studio_id" value="{{ $s->id }}">
                                    <span class="st-photo">
                                        @if($photos)
                                            <img src="{{ $photos[0] }}" alt="{{ $s->name }}" loading="lazy">
                                            @if(count($photos) > 1)<span class="st-more">+{{ count($photos) - 1 }} photos</span>@endif
                                        @else
                                            <span class="st-ph" aria-hidden="true">{{ mb_substr($s->name, 0, 1) }}</span>
                                        @endif
                                    </span>
                                    <span class="st-body">
                                        <span class="tick" aria-hidden="true">✓</span>
                                        <span class="nm">{{ $s->name }}</span>
                                        @if($s->description)<span class="desc">{{ $s->description }}</span>@endif
                                        @if($s->facilities)
                                            <span class="st-facs">@foreach(array_slice($s->facilities, 0, 6) as $f)<span class="bk-chip">{{ $f }}</span>@endforeach</span>
                                        @endif
                                        <span class="st-price">{{ (float) $s->hourly_rate > 0 ? $fmt($s->hourly_rate) . ' / hour' : 'Price on request' }}</span>
                                    </span>
                                    @if(count($photos) > 1)
                                        <span class="st-gallery">@foreach(array_slice($photos, 1, 4) as $p)<img src="{{ $p }}" alt="" loading="lazy">@endforeach</span>
                                    @endif
                                </label>
                            @endforeach
                        </div>
                    </fieldset>

                    {{-- 2. Date, duration, time --}}
                    <fieldset class="bk-step" data-step="2" hidden>
                        <legend class="bk-h" tabindex="-1">When, and for how long?</legend>
                        <p class="bk-sub">Choose a duration first; the calendar shows days with free time for it. All times are studio time ({{ $tzLabel }}).</p>
                        <div class="bk-period" style="margin-top:0">Duration</div>
                        <div class="st-durs" id="durations" role="radiogroup" aria-label="Duration"></div>
                        <div class="bk-when" style="margin-top:24px">
                            <div>
                                <div class="bk-cal-head">
                                    <span class="bk-month" id="calMonth" aria-live="polite"></span>
                                    <span class="bk-arrows">
                                        <button type="button" class="bk-icon" id="prevMonth" aria-label="Previous month">←</button>
                                        <button type="button" class="bk-icon" id="nextMonth" aria-label="Next month">→</button>
                                    </span>
                                </div>
                                <div class="bk-dow" aria-hidden="true"><span>S</span><span>M</span><span>T</span><span>W</span><span>T</span><span>F</span><span>S</span></div>
                                <div class="bk-days" id="calGrid"></div>
                                <div class="bk-legend"><span><i></i>Free time available</span></div>
                            </div>
                            <div>
                                <div class="bk-slots-head"><strong id="slotsTitle">Pick a date</strong><span id="slotsCount"></span></div>
                                <div id="slots"><div class="bk-empty">Choose a day on the calendar to see free start times.</div></div>
                            </div>
                        </div>
                    </fieldset>

                    {{-- 3. Details --}}
                    <fieldset class="bk-step" data-step="3" hidden>
                        <legend class="bk-h" tabindex="-1">Tell us about you.</legend>
                        <p class="bk-sub">We’ll use these to confirm your booking.</p>
                        <div class="bk-fields">
                            <div class="frow">
                                <div class="fld" data-field="full_name">
                                    <label for="fullName">Full name</label>
                                    <input id="fullName" name="full_name" type="text" autocomplete="name" maxlength="100" required>
                                    <p class="err" hidden></p>
                                </div>
                                <div class="fld" data-field="company">
                                    <label for="company">Company <span style="text-transform:none;letter-spacing:0;font-weight:400;color:var(--muted)">(optional)</span></label>
                                    <input id="company" name="company" type="text" autocomplete="organization" maxlength="150">
                                    <p class="err" hidden></p>
                                </div>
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

                    {{-- 4. Requirements --}}
                    <fieldset class="bk-step" data-step="4" hidden>
                        <legend class="bk-h" tabindex="-1">Anything we should prepare?</legend>
                        <p class="bk-sub">All optional, but it helps us set up the room before you arrive.</p>
                        <div class="bk-fields">
                            <div class="fld" data-field="recording_requirements">
                                <label for="rec">Recording requirements</label>
                                <textarea id="rec" name="recording_requirements" maxlength="2000" rows="3" placeholder="e.g. video podcast, 3 people on mic, one remote guest"></textarea>
                                <p class="err" hidden></p>
                            </div>
                            <div class="fld" data-field="equipment_requirements">
                                <label for="equip">Equipment requirements</label>
                                <textarea id="equip" name="equipment_requirements" maxlength="2000" rows="3" placeholder="e.g. 3 cameras, extra headphones, teleprompter"></textarea>
                                <p class="err" hidden></p>
                            </div>
                            <div class="fld" data-field="notes">
                                <label for="notes">Additional notes</label>
                                <textarea id="notes" name="notes" maxlength="2000" rows="3"></textarea>
                                <p class="err" hidden></p>
                            </div>
                        </div>
                    </fieldset>

                    {{-- 5. Review --}}
                    <fieldset class="bk-step" data-step="5" hidden>
                        <legend class="bk-h" tabindex="-1">Looks good?</legend>
                        <p class="bk-sub">Check your request, then send it. We’ll confirm by email.</p>
                        <dl class="bk-review">
                            <div class="bk-rv"><dt>Studio</dt><dd><span class="big-v" data-rv="studio"></span></dd><button type="button" class="bk-edit" data-go="1">Change</button></div>
                            <div class="bk-rv"><dt>When</dt><dd><span class="big-v" data-rv="date"></span><span class="small-v" data-rv="time"></span></dd><button type="button" class="bk-edit" data-go="2">Change</button></div>
                            <div class="bk-rv"><dt>You</dt><dd><span class="big-v" data-rv="name"></span><span class="small-v" data-rv="contact"></span></dd><button type="button" class="bk-edit" data-go="3">Change</button></div>
                            <div class="bk-rv"><dt>Requirements</dt><dd><span class="small-v" data-rv="reqs" style="white-space:pre-wrap"></span></dd><button type="button" class="bk-edit" data-go="4">Change</button></div>
                        </dl>
                        <div class="bk-total"><span>Estimated total</span><strong data-rv="total"></strong></div>
                        <p class="bk-secure">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path></svg>
                            Nothing is charged now. This is a request; we’ll confirm the booking and payment with you.
                        </p>
                        @if(config('services.turnstile.site_key'))
                            <div class="cf-turnstile" data-sitekey="{{ config('services.turnstile.site_key') }}" data-theme="light" style="margin-top:18px"></div>
                        @endif
                        <div class="bk-alert" id="submitError" role="alert" hidden></div>
                    </fieldset>

                    <div class="bk-nav">
                        <button type="button" class="btn btn-ghost" id="backBtn">← Back</button>
                        <span class="bk-count" id="stepCount">Step 1 of 5</span>
                        <button type="button" class="btn" id="nextBtn"><span class="roll"><span>Continue</span><span aria-hidden="true">Continue</span></span><span class="arr">→</span></button>
                        <button type="submit" class="btn btn-pop" id="sendBtn" hidden><span>Send request</span><span class="arr">→</span></button>
                    </div>
                    <p class="bk-hint" id="stepHint" aria-live="polite"></p>
                </div>

                <aside class="bk-sum" aria-label="Your booking">
                    <p class="eyebrow"><span class="dot"></span>Your studio booking</p>
                    <h3 id="sumTitle">Nothing picked yet.</h3>
                    <dl>
                        <div><dt>Studio</dt><dd class="empty" data-sum="studio">Not chosen</dd></div>
                        <div><dt>Date</dt><dd class="empty" data-sum="date">Not chosen</dd></div>
                        <div><dt>Time</dt><dd class="empty" data-sum="time">Not chosen</dd></div>
                        <div><dt>Duration</dt><dd class="empty" data-sum="duration">—</dd></div>
                        <div><dt>Rate</dt><dd class="empty" data-sum="rate">—</dd></div>
                    </dl>
                    <div class="tot"><span>Estimated total</span><strong data-sum="total">—</strong></div>
                    <p class="note">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="flex:none;margin-top:2px"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path></svg>
                        Request only. No payment needed to book.
                    </p>
                </aside>
            </div>
        </form>
        @endif
    </div>
</section>
@endsection

@section('scripts')
@if(config('services.turnstile.site_key'))<script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>@endif
<script>
(function () {
    const form = document.getElementById('studioForm');
    if (!form) return;

    const STUDIOS = @json($studioData);
    const CUR = @json($cur);
    const AVAIL_URL = @json(route('studio.availability'));
    const TOTAL = 5;
    const $ = (s, r = document) => r.querySelector(s);
    const $$ = (s, r = document) => Array.from(r.querySelectorAll(s));
    const esc = (v) => String(v).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const money = (v) => CUR + Number(v).toLocaleString('en-IN', { maximumFractionDigits: 2 });
    const pad = (n) => String(n).padStart(2, '0');
    const ymd = (d) => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;
    const longDate = (s) => new Date(s + 'T00:00:00').toLocaleDateString('en-GB', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });
    const shortDate = (s) => new Date(s + 'T00:00:00').toLocaleDateString('en-GB', { weekday: 'short', day: 'numeric', month: 'short' });

    const state = { step: 1, studio: null, duration: null, date: null, start: null, startLabel: null, endLabel: null, month: null, days: {} };
    const today = new Date(); today.setHours(0, 0, 0, 0);

    // ---------------------------------------------------------- data (server decides availability)
    async function getJSON(params) {
        const res = await fetch(AVAIL_URL + '?' + new URLSearchParams(params), { headers: { 'Accept': 'application/json' } });
        if (res.status === 429) throw new Error('slow');
        if (!res.ok) throw new Error('fail');
        return res.json();
    }

    async function loadMonth() {
        if (!state.studio || !state.duration) return;
        const key = state.month;
        $('#calGrid').setAttribute('aria-busy', 'true');
        try {
            const data = await getJSON({ studio: state.studio.id, duration: state.duration.minutes, month: key });
            if (key !== state.month) return; // user moved on
            state.days = data.days || {};
        } catch (e) {
            state.days = {};
            $('#stepHint').textContent = e.message === 'slow' ? 'Too many requests. Please wait a moment.' : 'Couldn’t load availability. Please try again.';
        }
        $('#calGrid').removeAttribute('aria-busy');
        renderCalendar();
    }

    async function loadTimes() {
        const box = $('#slots');
        if (!state.date) { box.innerHTML = '<div class="bk-empty">Choose a day on the calendar to see free start times.</div>'; return; }
        $('#slotsTitle').textContent = longDate(state.date).replace(/ \d{4}$/, '');
        box.innerHTML = '<div class="bk-empty">Checking free times…</div>';
        try {
            const data = await getJSON({ studio: state.studio.id, duration: state.duration.minutes, date: state.date });
            const times = data.times || [];
            $('#slotsCount').textContent = times.length ? `${times.length} free` : '';
            if (!times.length) { box.innerHTML = '<div class="bk-empty">No free times for this length on this day. Try a shorter duration or another date.</div>'; return; }
            const groups = [['Morning', (t) => t < '12:00'], ['Afternoon', (t) => t >= '12:00' && t < '17:00'], ['Evening', (t) => t >= '17:00']];
            box.innerHTML = groups.map(([label, test]) => {
                const items = times.filter((t) => test(t.value));
                if (!items.length) return '';
                return `<p class="bk-period">${label}</p><div class="bk-slot-grid">` + items.map((t) =>
                    `<button type="button" class="bk-slot ${state.start === t.value ? 'sel' : ''}" data-start="${esc(t.value)}" data-label="${esc(t.label)}" data-end="${esc(t.end)}" aria-pressed="${state.start === t.value}">${esc(t.label)}</button>`
                ).join('') + '</div>';
            }).join('');
        } catch (e) {
            box.innerHTML = '<div class="bk-empty">Couldn’t load times. Please try again.</div>';
        }
    }

    // ---------------------------------------------------------- step 1: studio
    $$('input[name="studio_id"]').forEach((r) => r.addEventListener('change', () => {
        state.studio = STUDIOS.find((s) => String(s.id) === r.value);
        state.duration = null; state.date = null; state.start = null; state.days = {};
        renderDurations(); sync();
    }));

    // ---------------------------------------------------------- step 2: duration + calendar + times
    function renderDurations() {
        const box = $('#durations');
        if (!state.studio) { box.innerHTML = ''; return; }
        box.innerHTML = state.studio.durations.map((d) =>
            `<button type="button" class="st-dur ${state.duration && state.duration.minutes === d.minutes ? 'sel' : ''}" data-min="${d.minutes}" aria-pressed="${state.duration && state.duration.minutes === d.minutes}">
                <span class="l">${esc(d.label)}</span>${d.price > 0 ? `<span class="p">${esc(money(d.price))}</span>` : ''}
            </button>`).join('');
    }
    $('#durations').addEventListener('click', (e) => {
        const b = e.target.closest('[data-min]');
        if (!b) return;
        state.duration = state.studio.durations.find((d) => d.minutes === Number(b.dataset.min));
        state.start = null;
        if (!state.month) state.month = `${today.getFullYear()}-${pad(today.getMonth() + 1)}`;
        renderDurations(); sync(); loadMonth();
        if (state.date) loadTimes();
    });

    function renderCalendar() {
        const [y, m] = (state.month || `${today.getFullYear()}-${pad(today.getMonth() + 1)}`).split('-').map(Number);
        const first = new Date(y, m - 1, 1);
        $('#calMonth').textContent = first.toLocaleDateString('en-GB', { month: 'long', year: 'numeric' });
        $('#prevMonth').disabled = first <= new Date(today.getFullYear(), today.getMonth(), 1);
        const maxDate = new Date(today); maxDate.setDate(maxDate.getDate() + (state.studio ? state.studio.max_days : 90));
        $('#nextMonth').disabled = new Date(y, m, 1) > maxDate;
        let html = '';
        for (let i = 0; i < first.getDay(); i++) html += '<span></span>';
        const n = new Date(y, m, 0).getDate();
        for (let d = 1; d <= n; d++) {
            const key = `${y}-${pad(m)}-${pad(d)}`;
            const open = !!state.days[key];
            const sel = state.date === key;
            const isToday = key === ymd(today);
            html += `<button type="button" class="bk-day ${isToday ? 'today' : ''} ${sel ? 'sel' : ''}" data-date="${key}" ${open ? '' : 'disabled'} aria-pressed="${sel}" aria-label="${longDate(key)}${open ? '' : ', unavailable'}">${d}</button>`;
        }
        $('#calGrid').innerHTML = html;
    }
    $('#prevMonth').addEventListener('click', () => shiftMonth(-1));
    $('#nextMonth').addEventListener('click', () => shiftMonth(1));
    function shiftMonth(delta) {
        const [y, m] = state.month.split('-').map(Number);
        const d = new Date(y, m - 1 + delta, 1);
        state.month = `${d.getFullYear()}-${pad(d.getMonth() + 1)}`;
        state.days = {}; renderCalendar(); loadMonth();
    }
    $('#calGrid').addEventListener('click', (e) => {
        const b = e.target.closest('button[data-date]');
        if (!b || b.disabled) return;
        state.date = b.dataset.date; state.start = null;
        renderCalendar(); sync(); loadTimes();
    });
    $('#slots').addEventListener('click', (e) => {
        const b = e.target.closest('button[data-start]');
        if (!b) return;
        state.start = b.dataset.start; state.startLabel = b.dataset.label; state.endLabel = b.dataset.end;
        $$('#slots .bk-slot').forEach((x) => { x.classList.toggle('sel', x === b); x.setAttribute('aria-pressed', x === b); });
        sync();
    });

    // ---------------------------------------------------------- step 3: details
    const fields = {
        full_name: { el: $('#fullName'), test: (v) => v.trim().length >= 2 && !/[<>]/.test(v), msg: 'Please enter your name.' },
        email: { el: $('#email'), test: (v) => /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(v.trim()), msg: 'Please enter a valid email address.' },
        phone: { el: $('#phone'), test: (v) => /^\+?[0-9 ().\-]{7,20}$/.test(v.trim()), msg: 'Please enter a valid phone number.' },
        company: { el: $('#company'), test: (v) => !/[<>]/.test(v), msg: 'Please use only letters and normal punctuation.' },
    };
    function setFieldError(name, msg) {
        const wrap = $(`.fld[data-field="${name}"]`);
        if (!wrap) return;
        wrap.classList.toggle('invalid', !!msg);
        const p = $('.err', wrap); p.textContent = msg || ''; p.hidden = !msg;
    }
    Object.entries(fields).forEach(([name, f]) => {
        f.el.addEventListener('input', () => { if (f.test(f.el.value)) setFieldError(name, ''); sync(); });
        f.el.addEventListener('blur', () => { if (f.el.value && !f.test(f.el.value)) setFieldError(name, f.msg); });
    });

    // ---------------------------------------------------------- steps
    const complete = (n) => (n === 1 && !!state.studio)
        || (n === 2 && !!state.duration && !!state.date && !!state.start)
        || (n === 3 && Object.values(fields).every((f) => f.test(f.el.value)))
        || n === 4;
    function problem(n) {
        if (n === 1 && !state.studio) return 'Choose a studio to continue.';
        if (n === 2 && !state.duration) return 'Choose how long you need the studio.';
        if (n === 2 && !state.date) return 'Pick a date to continue.';
        if (n === 2 && !state.start) return 'Pick a start time to continue.';
        if (n === 3) {
            let bad = null;
            Object.entries(fields).forEach(([name, f]) => { if (!f.test(f.el.value)) { setFieldError(name, f.msg); bad = bad || f.el; } });
            if (bad) { bad.focus(); return 'Please check your details.'; }
        }
        return null;
    }
    function goTo(n, focus = true) {
        for (let i = 1; i < n; i++) if (!complete(i)) { n = i; break; }
        state.step = n;
        $$('.bk-step').forEach((fs) => { const on = Number(fs.dataset.step) === n; fs.hidden = !on; fs.classList.toggle('enter', on); });
        $('#stepHint').textContent = ''; $('#submitError').hidden = true;
        sync();
        if (focus) {
            const top = $('.bk-steps').getBoundingClientRect().top;
            if (top < 0 || top > window.innerHeight * .6) $('.bk-steps').scrollIntoView({ behavior: 'smooth', block: 'start' });
            setTimeout(() => $(`.bk-step[data-step="${n}"] .bk-h`).focus({ preventScroll: true }), 50);
        }
    }
    $('#nextBtn').addEventListener('click', () => { const p = problem(state.step); if (p) { $('#stepHint').textContent = p; return; } goTo(state.step + 1); });
    $('#backBtn').addEventListener('click', () => goTo(Math.max(1, state.step - 1)));
    form.addEventListener('click', (e) => { const b = e.target.closest('[data-go]'); if (b && !b.disabled) goTo(Number(b.dataset.go)); });
    form.addEventListener('keydown', (e) => { if (e.key === 'Enter' && e.target.matches('input') && state.step < TOTAL) { e.preventDefault(); $('#nextBtn').click(); } });

    function setSum(k, text, empty) { const el = $(`[data-sum="${k}"]`); el.textContent = text; el.classList.toggle('empty', !!empty); }
    function sync() {
        const s = state.studio, d = state.duration;
        $('#fDate').value = state.date || ''; $('#fStart').value = state.start || ''; $('#fDuration').value = d ? d.minutes : '';
        const when = state.start ? `${state.startLabel} – ${state.endLabel}` : '';
        const total = d && d.price > 0 ? money(d.price) : (s ? 'On request' : '—');
        setSum('studio', s ? s.name : 'Not chosen', !s);
        setSum('date', state.date ? shortDate(state.date) : 'Not chosen', !state.date);
        setSum('time', when || 'Not chosen', !when);
        setSum('duration', d ? d.label : '—', !d);
        setSum('rate', s ? (s.rate > 0 ? money(s.rate) + ' / hour' : 'On request') : '—', !s);
        setSum('total', total, false);
        $('#sumTitle').textContent = s ? s.name : 'Nothing picked yet.';

        const name = fields.full_name.el.value.trim();
        const tabs = { 1: s ? s.name : '', 2: state.date ? `${shortDate(state.date)}${state.start ? ' · ' + state.startLabel : ''}` : '', 3: name, 4: '', 5: d && d.price > 0 ? money(d.price) : '' };
        $$('[data-step-tab]').forEach((li) => {
            const n = Number(li.dataset.stepTab);
            let reachable = true; for (let i = 1; i < n; i++) if (!complete(i)) reachable = false;
            li.classList.toggle('is-current', n === state.step);
            li.classList.toggle('is-done', n !== state.step && n < TOTAL && complete(n) && (n !== 4 || state.step > 4));
            const btn = li.querySelector('button'); btn.disabled = !reachable;
            n === state.step ? btn.setAttribute('aria-current', 'step') : btn.removeAttribute('aria-current');
            $(`[data-tab-value="${n}"]`).textContent = tabs[n] || '\u00a0';
        });

        $('[data-rv="studio"]').textContent = s ? s.name : '';
        $('[data-rv="date"]').textContent = state.date ? longDate(state.date) : '';
        $('[data-rv="time"]').textContent = when ? `${when} · ${d.label}` : '';
        $('[data-rv="name"]').textContent = name + (fields.company.el.value.trim() ? ' · ' + fields.company.el.value.trim() : '');
        $('[data-rv="contact"]').textContent = [fields.email.el.value.trim(), fields.phone.el.value.trim()].filter(Boolean).join(' · ');
        const reqs = [['Recording', '#rec'], ['Equipment', '#equip'], ['Notes', '#notes']].map(([k, sel]) => $(sel).value.trim() ? `${k}: ${$(sel).value.trim()}` : '').filter(Boolean).join('\n');
        $('[data-rv="reqs"]').textContent = reqs || 'None';
        $('[data-rv="total"]').textContent = total;

        $('#stepCount').textContent = `Step ${state.step} of ${TOTAL}`;
        $('#backBtn').classList.toggle('is-hidden', state.step === 1);
        $('#nextBtn').hidden = state.step === TOTAL;
        $('#sendBtn').hidden = state.step !== TOTAL;
    }
    ['#rec', '#equip', '#notes'].forEach((sel) => $(sel).addEventListener('input', sync));

    // ---------------------------------------------------------- submit
    const FIELD_STEP = { studio_id: 1, duration: 2, date: 2, start: 2, full_name: 3, email: 3, phone: 3, company: 3, recording_requirements: 4, equipment_requirements: 4, notes: 4 };
    function showError(msg) { const b = $('#submitError'); b.textContent = msg; b.hidden = false; }
    function setLoading(on) {
        const b = $('#sendBtn'); b.classList.toggle('is-loading', on); b.disabled = on; $('#backBtn').disabled = on;
        if (!on && window.turnstile) { try { window.turnstile.reset(); } catch (e) {} }
    }
    form.addEventListener('submit', (e) => {
        e.preventDefault();
        for (let i = 1; i < TOTAL; i++) if (!complete(i)) { goTo(i); $('#stepHint').textContent = problem(i) || ''; return; }
        setLoading(true);
        fetch(form.action, { method: 'POST', body: new FormData(form), headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } })
            .then(async (res) => ({ ok: res.ok, status: res.status, data: await res.json().catch(() => ({})) }))
            .then(({ ok, status, data }) => {
                if (ok && data.redirect) { window.location.href = data.redirect; return; }
                setLoading(false);
                if (status === 429) { showError('Too many attempts. Please wait a minute and try again.'); return; }
                if (data.errors) {
                    const keys = Object.keys(data.errors);
                    keys.forEach((k) => setFieldError(k, data.errors[k][0]));
                    if (data.errors.start) { state.start = null; loadMonth(); loadTimes(); }
                    const target = Math.min(...keys.map((k) => FIELD_STEP[k] || TOTAL));
                    if (target < TOTAL) { goTo(target); $('#stepHint').textContent = keys.filter((k) => FIELD_STEP[k] === target).map((k) => data.errors[k][0]).join(' '); }
                    else showError(Object.values(data.errors).flat().join(' '));
                    return;
                }
                showError(data.message || 'Something went wrong. Please try again.');
            })
            .catch(() => { setLoading(false); showError('Something went wrong. Please check your connection and try again.'); });
    });

    // ---------------------------------------------------------- init
    const radios = $$('input[name="studio_id"]');
    const pre = new URLSearchParams(location.search).get('studio');
    const preRadio = radios.find((r) => r.value === pre) || (radios.length === 1 ? radios[0] : null);
    if (preRadio) { preRadio.checked = true; preRadio.dispatchEvent(new Event('change')); }
    state.month = `${today.getFullYear()}-${pad(today.getMonth() + 1)}`;
    renderCalendar(); goTo(1, false);
})();
</script>
@endsection
