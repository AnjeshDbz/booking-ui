{{--
    Studio booking UI for every admin page (included by layouts/admin).
    openStudioBooking(payload) · openEditStudio(payload) · openNewStudio(date?)
    Data: $studioList (AppServiceProvider composer). Payloads: StudioBooking::toAdminPayload().
--}}
@php
    $sMode = old('_sform');           // 'create' | 'edit' after a failed submit
    $sId = old('_sid');
    $sAction = $sMode === 'edit' && $sId ? route('admin.studio.bookings.update', $sId) : route('admin.studio.bookings.store');
@endphp

{{-- Details drawer --}}
<div class="drawer-backdrop" data-drawer="studioDrawer"></div>
<aside class="drawer" id="studioDrawer" role="dialog" aria-modal="true" aria-labelledby="sdName">
    <div class="modal-head">
        <div class="row" style="gap:.5rem"><span class="type-tag type-studio">Studio</span><span class="eyebrow" data-s="ref"></span></div>
        <button type="button" class="btn btn-ghost btn-icon" data-close-drawer="studioDrawer" aria-label="Close"><i data-lucide="x"></i></button>
    </div>
    <div class="modal-body">
        <div class="row" style="gap:.9rem;margin-bottom:1.25rem">
            <span class="avatar avatar-lg" data-s="initials"></span>
            <div style="min-width:0">
                <h3 id="sdName" class="serif" style="font-size:1.9rem;line-height:1" data-s="customer_name"></h3>
                <div class="row" style="margin-top:.45rem"><span class="badge" data-s-status></span><span class="badge" data-s-payment></span></div>
            </div>
        </div>
        <dl class="detail-list">
            <div><i data-lucide="door-open"></i><dt>Studio</dt><dd><span data-s="studio_name"></span><span class="sub" data-s="duration_label"></span></dd></div>
            <div><i data-lucide="calendar-days"></i><dt>Session</dt><dd><span data-s="date_label"></span><span class="sub" data-s="time_label"></span></dd></div>
            <div><i data-lucide="user-round"></i><dt>Guest</dt><dd>
                <a data-s-mail><span data-s="customer_email"></span></a>
                <a data-s-tel class="sub"><span data-s="customer_phone"></span></a>
                <span class="sub" data-s="company"></span>
                <a data-s-guest class="sub" style="text-decoration:underline;text-underline-offset:3px">View booking history</a>
            </dd></div>
            <div><i data-lucide="mic"></i><dt>Recording</dt><dd><div class="notes-box" data-s="recording_requirements"></div></dd></div>
            <div><i data-lucide="cable"></i><dt>Equipment</dt><dd><div class="notes-box" data-s="equipment_requirements"></div></dd></div>
            <div><i data-lucide="sticky-note"></i><dt>Guest notes</dt><dd><div class="notes-box" data-s="notes"></div></dd></div>
            <div><i data-lucide="lock"></i><dt>Internal notes</dt><dd><div class="notes-box" data-s="admin_notes"></div></dd></div>
            <div><i data-lucide="wallet"></i><dt>Estimated total</dt><dd><span data-s="total_label"></span></dd></div>
            <div><i data-lucide="history"></i><dt>Requested</dt><dd><span data-s="created_label"></span></dd></div>
        </dl>
    </div>
    <div class="modal-foot" style="justify-content:space-between">
        <div class="row" id="sdActions"></div>
        <button type="button" class="btn btn-ghost btn-sm" id="sdEdit"><i data-lucide="pencil"></i>Edit / reschedule</button>
    </div>
</aside>
<form method="POST" id="sdStatusForm" class="hidden">@csrf @method('PATCH')<input type="hidden" name="status"></form>
<form method="POST" id="sdPaymentForm" class="hidden">@csrf @method('PATCH')<input type="hidden" name="payment_status"></form>

{{-- Create / edit --}}
<div class="modal-backdrop {{ $sMode ? 'open' : '' }}" id="studioModal" role="dialog" aria-modal="true" aria-labelledby="smTitle">
    <div class="modal" style="max-width:620px">
        <form method="POST" action="{{ $sAction }}" id="studioBookingForm" novalidate>
            @csrf
            <input type="hidden" name="_method" value="{{ $sMode === 'edit' ? 'PUT' : 'POST' }}" id="smMethod">
            <input type="hidden" name="_sform" value="{{ $sMode ?: 'create' }}" id="smMode">
            <input type="hidden" name="_sid" value="{{ $sId }}" id="smId">
            <div class="modal-head">
                <h3 id="smTitle">{{ $sMode === 'edit' ? 'Edit studio booking' : 'New studio booking' }}</h3>
                <button type="button" class="btn btn-ghost btn-icon" data-close-modal="studioModal" aria-label="Close"><i data-lucide="x"></i></button>
            </div>
            <div class="modal-body form-grid">
                @if($sMode && $errors->any())
                    <div class="alert alert-error" style="margin:0"><i data-lucide="alert-circle"></i><span>{{ $errors->first() }}</span></div>
                @endif
                @if($studioList->isEmpty())
                    <div class="alert alert-info" style="margin:0"><i data-lucide="info"></i><span>Add a studio in Studios &amp; Availability first.</span></div>
                @endif
                <div class="form-row">
                    <div>
                        <label class="label" for="smStudio">Studio</label>
                        <select name="studio_id" id="smStudio" class="select">
                            @foreach($studioList as $st)
                                <option value="{{ $st['id'] }}" @selected(old('studio_id') == $st['id'])>{{ $st['name'] }}{{ $st['active'] ? '' : ' (off)' }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="label" for="smDuration">Duration</label>
                        <select name="duration" id="smDuration" class="select @error('duration') is-invalid @enderror" data-current="{{ old('duration') }}"></select>
                    </div>
                </div>
                <div class="form-row">
                    <div>
                        <label class="label" for="smDate">Date</label>
                        <input type="date" name="date" id="smDate" class="input" value="{{ old('date', now(config('booking.timezone'))->toDateString()) }}">
                    </div>
                    <div>
                        <label class="label" for="smStart">Start time <span class="opt">(free times only)</span></label>
                        <select name="start" id="smStart" class="select @error('start') is-invalid @enderror" data-current="{{ old('start') }}"></select>
                        <p class="field-hint" id="smStartHint"></p>
                    </div>
                </div>
                @error('start')<p class="field-error" style="margin-top:-.5rem">{{ $message }}</p>@enderror
                <div class="form-row">
                    <div><label class="label" for="smName">Guest name</label><input name="customer_name" id="smName" class="input @error('customer_name') is-invalid @enderror" value="{{ old('customer_name') }}" maxlength="100" required></div>
                    <div><label class="label" for="smCompany">Company <span class="opt">(optional)</span></label><input name="company" id="smCompany" class="input" value="{{ old('company') }}" maxlength="150"></div>
                </div>
                <div class="form-row">
                    <div><label class="label" for="smEmail">Email</label><input type="email" name="customer_email" id="smEmail" class="input @error('customer_email') is-invalid @enderror" value="{{ old('customer_email') }}" required></div>
                    <div><label class="label" for="smPhone">Phone</label><input type="tel" name="customer_phone" id="smPhone" class="input @error('customer_phone') is-invalid @enderror" value="{{ old('customer_phone') }}" maxlength="20" required></div>
                </div>
                <div class="form-row">
                    <div><label class="label" for="smRec">Recording requirements</label><textarea name="recording_requirements" id="smRec" class="textarea" rows="2" maxlength="2000">{{ old('recording_requirements') }}</textarea></div>
                    <div><label class="label" for="smEquip">Equipment requirements</label><textarea name="equipment_requirements" id="smEquip" class="textarea" rows="2" maxlength="2000">{{ old('equipment_requirements') }}</textarea></div>
                </div>
                <div class="form-row">
                    <div><label class="label" for="smNotes">Guest notes</label><textarea name="notes" id="smNotes" class="textarea" rows="2" maxlength="2000">{{ old('notes') }}</textarea></div>
                    <div><label class="label" for="smAdmin">Internal notes <span class="opt">(team only)</span></label><textarea name="admin_notes" id="smAdmin" class="textarea" rows="2" maxlength="2000">{{ old('admin_notes') }}</textarea></div>
                </div>
                <div class="form-row">
                    <div>
                        <label class="label" for="smStatus">Status</label>
                        <select name="status" id="smStatus" class="select">
                            @foreach(\App\Models\StudioBooking::STATUSES as $st)<option value="{{ $st }}" @selected(old('status', 'confirmed') === $st)>{{ ucfirst($st) }}</option>@endforeach
                        </select>
                    </div>
                    <label class="check" style="align-self:end;padding:.6rem .8rem;border:1px solid var(--border);border-radius:var(--r-sm)">
                        <input type="checkbox" name="notify_guest" value="1" id="smNotify" @checked($sMode ? old('notify_guest') : true)> Email the guest about this
                    </label>
                </div>
            </div>
            <div class="modal-foot">
                <button type="button" class="btn btn-ghost" data-close-modal="studioModal">Cancel</button>
                <button type="submit" class="btn btn-primary" id="smSubmit">{{ $sMode === 'edit' ? 'Save changes' : 'Create booking' }}</button>
            </div>
        </form>
    </div>
</div>

<script>
(function () {
    const STUDIOS = @json($studioList);
    const SLOTS_URL = @json(route('admin.studio.bookings.slots'));
    const STORE_URL = @json(route('admin.studio.bookings.store'));
    const IS_ADMIN = @json((bool) auth()->user()?->isAdmin());
    const LABEL = { pending: 'Pending', confirmed: 'Confirmed', completed: 'Completed', cancelled: 'Cancelled', unpaid: 'Unpaid', paid: 'Paid', refunded: 'Refunded' };
    const $ = (s) => document.querySelector(s);
    let current = null, editingId = null;

    const fmt12 = (t) => { const [h, m] = t.split(':').map(Number); return `${((h + 11) % 12) + 1}:${String(m).padStart(2, '0')} ${h < 12 ? 'AM' : 'PM'}`; };
    const set = (k, v) => document.querySelectorAll(`#studioDrawer [data-s="${k}"]`).forEach((el) => { el.textContent = v ?? ''; });

    function btn(label, icon, cls, fn) {
        const b = document.createElement('button'); b.type = 'button'; b.className = 'btn btn-sm ' + cls;
        b.innerHTML = `<i data-lucide="${icon}"></i>${label}`; b.addEventListener('click', fn); return b;
    }
    function submitStatus(s) { const f = $('#sdStatusForm'); f.action = current.urls.status; f.status.value = s; f.submit(); }
    function submitPayment(s) { const f = $('#sdPaymentForm'); f.action = current.urls.payment; f.payment_status.value = s; f.submit(); }

    window.openStudioBooking = function (b) {
        current = b;
        ['ref', 'initials', 'customer_name', 'studio_name', 'duration_label', 'date_label', 'time_label', 'customer_email', 'customer_phone', 'total_label', 'created_label'].forEach((k) => set(k, b[k]));
        set('company', b.company || '');
        set('recording_requirements', b.recording_requirements || '—');
        set('equipment_requirements', b.equipment_requirements || '—');
        set('notes', b.notes || '—');
        set('admin_notes', b.admin_notes || '—');
        const st = $('#studioDrawer [data-s-status]'); st.className = 'badge badge-' + b.status; st.textContent = LABEL[b.status];
        const pay = $('#studioDrawer [data-s-payment]'); pay.className = 'badge badge-' + b.payment_status; pay.textContent = LABEL[b.payment_status];
        $('#studioDrawer [data-s-mail]').href = 'mailto:' + b.customer_email;
        $('#studioDrawer [data-s-tel]').href = 'tel:' + b.customer_phone;
        $('#studioDrawer [data-s-guest]').href = b.urls.guest;
        const box = $('#sdActions'); box.innerHTML = '';
        if (b.status === 'pending') { box.append(btn('Approve', 'check', 'btn-primary', () => submitStatus('confirmed'))); box.append(btn('Reject', 'x', 'btn-danger', () => submitStatus('cancelled'))); }
        else if (b.status === 'confirmed') { box.append(btn('Mark completed', 'check-check', 'btn-primary', () => submitStatus('completed'))); box.append(btn('Cancel', 'x', 'btn-danger', () => submitStatus('cancelled'))); }
        else if (b.status === 'cancelled') { box.append(btn('Reopen', 'rotate-ccw', 'btn-ghost', () => submitStatus('pending'))); }
        if (IS_ADMIN && b.payment_status === 'unpaid' && b.status !== 'cancelled') box.append(btn('Mark paid', 'indian-rupee', 'btn-ghost', () => submitPayment('paid')));
        $('#sdEdit').onclick = () => { closeDrawer('studioDrawer'); openEditStudio(b); };
        openDrawer('studioDrawer');
    };

    // ---- form: durations + free start times come from the server
    function fillDurations(keep) {
        const s = STUDIOS.find((x) => String(x.id) === $('#smStudio').value);
        const sel = $('#smDuration'); const cur = keep || sel.dataset.current || sel.value;
        sel.innerHTML = '';
        (s ? s.durations : []).forEach((d) => sel.add(new Option(d.label, d.minutes, false, String(d.minutes) === String(cur))));
        if (cur && ![...sel.options].some((o) => o.value === String(cur))) sel.add(new Option(`${cur} min (not offered)`, cur, true, true));
    }
    async function fillStarts(keep) {
        const sel = $('#smStart'); const cur = keep ?? sel.dataset.current ?? sel.value;
        const hint = $('#smStartHint');
        sel.innerHTML = ''; hint.textContent = 'Checking free times…';
        const params = new URLSearchParams({ studio: $('#smStudio').value, date: $('#smDate').value, duration: $('#smDuration').value });
        if (editingId) params.set('ignore', editingId);
        try {
            const res = await fetch(SLOTS_URL + '?' + params, { headers: { Accept: 'application/json' } });
            const times = res.ok ? (await res.json()).times : [];
            const list = [...times];
            if (cur && !list.includes(cur)) list.unshift(cur);
            list.forEach((t) => sel.add(new Option(fmt12(t) + (times.includes(t) ? '' : ' (current; not free)'), t, false, t === cur)));
            if (!list.length) sel.add(new Option('No free times this day', ''));
            hint.textContent = times.length ? `${times.length} free start times (buffer and opening hours applied).` : 'No free times for this length on this day.';
        } catch (e) { hint.textContent = 'Couldn’t load free times.'; }
    }
    ['#smStudio', '#smDuration', '#smDate'].forEach((s) => document.addEventListener('change', (e) => {
        if (!e.target.matches(s)) return;
        if (s === '#smStudio') fillDurations();
        $('#smStart').dataset.current = ''; fillStarts('');
    }));

    function fillForm(mode, b, date) {
        const f = $('#studioBookingForm');
        f.querySelectorAll('.is-invalid').forEach((el) => el.classList.remove('is-invalid'));
        f.querySelectorAll('.field-error, .modal-body > .alert-error').forEach((el) => el.remove());
        editingId = b ? b.id : null;
        $('#smMode').value = mode; $('#smId').value = b ? b.id : '';
        $('#smMethod').value = mode === 'edit' ? 'PUT' : 'POST';
        f.action = mode === 'edit' ? b.urls.update : STORE_URL;
        $('#smTitle').textContent = mode === 'edit' ? `Edit studio booking ${b.ref}` : 'New studio booking';
        $('#smSubmit').textContent = mode === 'edit' ? 'Save changes' : 'Create booking';
        if (b) $('#smStudio').value = b.studio_id;
        fillDurations(b ? b.duration : null);
        $('#smDate').value = b ? b.date : (date || $('#smDate').value);
        f.customer_name.value = b ? b.customer_name : ''; f.company.value = b ? (b.company || '') : '';
        f.customer_email.value = b ? b.customer_email : ''; f.customer_phone.value = b ? b.customer_phone : '';
        f.recording_requirements.value = b ? (b.recording_requirements || '') : ''; f.equipment_requirements.value = b ? (b.equipment_requirements || '') : '';
        f.notes.value = b ? (b.notes || '') : ''; f.admin_notes.value = b ? (b.admin_notes || '') : '';
        f.status.value = b ? b.status : 'confirmed';
        $('#smNotify').checked = mode !== 'edit';
        fillStarts(b ? b.start : '');
        openModal('studioModal');
    }
    window.openEditStudio = (b) => fillForm('edit', b);
    window.openNewStudio = (date) => fillForm('create', null, date);

    // Re-opened after a failed submit: rebuild selects with the old values.
    window.addEventListener('DOMContentLoaded', () => {
        if ($('#studioModal').classList.contains('open')) { editingId = $('#smId').value || null; fillDurations(); fillStarts(); }
    });
})();
</script>
