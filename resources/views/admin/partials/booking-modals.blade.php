{{--
    Shared booking UI for every admin page (included by layouts/admin).
    - openBooking(payload)      details drawer with status actions
    - openEditBooking(payload)  edit / reschedule form
    - openNewBooking(date?, time?)
    Data: $bookingServices, $slotOptions (AppServiceProvider composer).
    Payloads come from Appointment::toAdminPayload().
--}}
@php
    $cur = $siteSettings->currency_symbol ?? '₹';
    $formMode = old('_form');               // 'create' | 'edit' after a failed submit
    $editId = old('_id');
    $formAction = $formMode === 'edit' && $editId
        ? route('admin.appointments.update', $editId)
        : route('admin.appointments.manual');
@endphp

{{-- ===================== Details drawer ===================== --}}
<div class="drawer-backdrop" data-drawer="bookingDrawer"></div>
<aside class="drawer" id="bookingDrawer" role="dialog" aria-modal="true" aria-labelledby="bdName">
    <div class="modal-head">
        <div>
            <div class="eyebrow"><span class="dot"></span><span data-b="ref"></span></div>
        </div>
        <button type="button" class="btn btn-ghost btn-icon" data-close-drawer="bookingDrawer" aria-label="Close"><i data-lucide="x"></i></button>
    </div>
    <div class="modal-body">
        <div class="row" style="gap:.9rem;margin-bottom:1.25rem">
            <span class="avatar avatar-lg" data-b="initials"></span>
            <div style="min-width:0">
                <h3 id="bdName" class="serif" style="font-size:1.9rem;line-height:1" data-b="customer_name"></h3>
                <div class="row" style="margin-top:.45rem">
                    <span class="badge" data-b-status></span>
                    <span class="badge" data-b-payment></span>
                </div>
            </div>
        </div>

        <dl class="detail-list">
            <div>
                <i data-lucide="mic"></i>
                <dt>Podcast / service</dt>
                <dd><span data-b="service_name"></span><span class="sub" data-b="service_meta"></span></dd>
            </div>
            <div>
                <i data-lucide="calendar-days"></i>
                <dt>Session</dt>
                <dd><span data-b="date_label"></span><span class="sub" data-b="time_meta"></span></dd>
            </div>
            <div>
                <i data-lucide="user-round"></i>
                <dt>Guest</dt>
                <dd>
                    <a data-b-mail class="row" style="gap:.35rem"><span data-b="customer_email"></span></a>
                    <a data-b-tel class="sub"><span data-b="customer_phone"></span></a>
                    <a data-b-guest class="sub" style="text-decoration:underline;text-underline-offset:3px">View booking history</a>
                </dd>
            </div>
            <div>
                <i data-lucide="sticky-note"></i>
                <dt>Notes</dt>
                <dd><div class="notes-box" data-b="notes"></div></dd>
            </div>
            <div>
                <i data-lucide="history"></i>
                <dt>Requested</dt>
                <dd><span data-b="created_label"></span></dd>
            </div>
        </dl>
    </div>

    <div class="modal-foot" style="justify-content:space-between">
        <div class="row" id="bdActions">
            {{-- status buttons injected by JS --}}
        </div>
        <div class="row">
            <button type="button" class="btn btn-ghost btn-sm" id="bdEdit"><i data-lucide="pencil"></i>Edit</button>
            <form method="POST" id="bdDelete" class="admin-only" data-confirm="This booking will be removed permanently. This cannot be undone.">
                @csrf @method('DELETE')
                <button type="submit" class="btn btn-danger btn-sm btn-icon" title="Delete booking" aria-label="Delete booking"><i data-lucide="trash-2"></i></button>
            </form>
        </div>
    </div>
</aside>

{{-- Hidden forms the drawer submits for status / payment changes --}}
<form method="POST" id="bdStatusForm" class="hidden">@csrf @method('PATCH')<input type="hidden" name="status"></form>
<form method="POST" id="bdPaymentForm" class="hidden">@csrf @method('PATCH')<input type="hidden" name="payment_status"></form>

{{-- ===================== Create / edit modal ===================== --}}
<div class="modal-backdrop {{ $formMode ? 'open' : '' }}" id="bookingModal" role="dialog" aria-modal="true" aria-labelledby="bmTitle">
    <div class="modal">
        <form method="POST" action="{{ $formAction }}" id="bookingForm" novalidate>
            @csrf
            <input type="hidden" name="_method" value="{{ $formMode === 'edit' ? 'PUT' : 'POST' }}" id="bmMethod">
            <input type="hidden" name="_form" value="{{ $formMode ?: 'create' }}" id="bmMode">
            <input type="hidden" name="_id" value="{{ $editId }}" id="bmId">

            <div class="modal-head">
                <h3 id="bmTitle">{{ $formMode === 'edit' ? 'Edit booking' : 'New booking' }}</h3>
                <button type="button" class="btn btn-ghost btn-icon" data-close-modal="bookingModal" aria-label="Close"><i data-lucide="x"></i></button>
            </div>

            <div class="modal-body form-grid">
                @if($formMode && $errors->any() && !session('clash'))
                    <div class="alert alert-error" style="margin:0"><i data-lucide="alert-circle"></i><span>Please check the highlighted fields.</span></div>
                @endif

                <div>
                    <label class="label" for="bmService">Podcast / service</label>
                    <select name="service_id" id="bmService" class="select @error('service_id') is-invalid @enderror" required>
                        @forelse($bookingServices as $s)
                            <option value="{{ $s->id }}" @selected(old('service_id') == $s->id)>{{ $s->name }} · {{ $s->duration }} min · {{ $cur }}{{ number_format($s->price, 0) }}</option>
                        @empty
                            <option value="">Add a service first</option>
                        @endforelse
                    </select>
                    @error('service_id')<p class="field-error">{{ $message }}</p>@enderror
                </div>

                <div>
                    <label class="label" for="bmName">Guest name</label>
                    <input type="text" name="customer_name" id="bmName" class="input @error('customer_name') is-invalid @enderror" value="{{ old('customer_name') }}" required maxlength="255" autocomplete="off">
                    @error('customer_name')<p class="field-error">{{ $message }}</p>@enderror
                </div>

                <div class="form-row">
                    <div>
                        <label class="label" for="bmEmail">Email</label>
                        <input type="email" name="customer_email" id="bmEmail" class="input @error('customer_email') is-invalid @enderror" value="{{ old('customer_email') }}" required maxlength="255" autocomplete="off">
                        @error('customer_email')<p class="field-error">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="label" for="bmPhone">Phone</label>
                        <input type="tel" name="customer_phone" id="bmPhone" class="input @error('customer_phone') is-invalid @enderror" value="{{ old('customer_phone') }}" required maxlength="20" autocomplete="off">
                        @error('customer_phone')<p class="field-error">{{ $message }}</p>@enderror
                    </div>
                </div>

                <div class="form-row">
                    <div>
                        <label class="label" for="bmDate">Date</label>
                        <input type="date" name="appointment_date" id="bmDate" class="input @error('appointment_date') is-invalid @enderror" value="{{ old('appointment_date', now()->toDateString()) }}" required>
                        @error('appointment_date')<p class="field-error">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="label" for="bmTime">Time</label>
                        <select name="appointment_time" id="bmTime" class="select @error('appointment_time') is-invalid @enderror" data-slot-picker data-date-input="#bmDate" data-current="{{ old('appointment_time') }}" required></select>
                        <p class="field-hint" data-slot-hint></p>
                    </div>
                </div>
                @error('appointment_time')
                    <div class="alert alert-error" style="margin:0">
                        <i data-lucide="calendar-x-2"></i>
                        <div>
                            {{ $message }}
                            @if(session('clash'))
                                <label class="check" style="margin-top:.6rem;display:flex"><input type="checkbox" name="allow_clash" value="1"> Book anyway (double-book this slot)</label>
                            @endif
                        </div>
                    </div>
                @enderror

                <div>
                    <label class="label" for="bmStatus">Status</label>
                    <select name="status" id="bmStatus" class="select @error('status') is-invalid @enderror" required>
                        @foreach(\App\Http\Controllers\AdminController::STATUSES as $st)
                            <option value="{{ $st }}" @selected(old('status', 'confirmed') === $st)>{{ ucfirst($st) }}</option>
                        @endforeach
                    </select>
                    @error('status')<p class="field-error">{{ $message }}</p>@enderror
                </div>

                <div>
                    <label class="label" for="bmNotes">Notes <span class="opt">(optional: topic, recording setup, guest bio…)</span></label>
                    <textarea name="notes" id="bmNotes" class="textarea @error('notes') is-invalid @enderror" maxlength="2000" rows="3">{{ old('notes') }}</textarea>
                    @error('notes')<p class="field-error">{{ $message }}</p>@enderror
                </div>

                <label class="check" style="padding:.75rem .9rem;border:1px solid var(--border);border-radius:var(--r-sm)">
                    <input type="checkbox" name="notify_guest" value="1" id="bmNotify" @checked($formMode ? old('notify_guest') : true)>
                    <span><strong>Email the guest about this</strong> <span class="muted small">· booking details, plus a calendar invite when confirmed</span></span>
                </label>
            </div>

            <div class="modal-foot">
                <button type="button" class="btn btn-ghost" data-close-modal="bookingModal">Cancel</button>
                <button type="submit" class="btn btn-primary" id="bmSubmit">{{ $formMode === 'edit' ? 'Save changes' : 'Create booking' }}</button>
            </div>
        </form>
    </div>
</div>

<script>
window.SLOT_OPTIONS = @json($slotOptions);
(function () {
    const CUR = @json($cur);
    const STATUS_LABEL = { pending: 'Pending', confirmed: 'Confirmed', completed: 'Completed', cancelled: 'Cancelled' };
    const PAY_LABEL = { unpaid: 'Unpaid', paid: 'Paid', refunded: 'Refunded' };
    const fmtMoney = (v) => v == null ? '' : CUR + Number(v).toLocaleString('en-IN', { maximumFractionDigits: 2 });
    const urls = { manual: @json(route('admin.appointments.manual')) };
    const IS_ADMIN = @json((bool) auth()->user()?->isAdmin());
    let current = null;

    function set(key, text) {
        document.querySelectorAll(`#bookingDrawer [data-b="${key}"]`).forEach((el) => { el.textContent = text ?? ''; });
    }

    function actionButton(label, icon, cls, onClick) {
        const b = document.createElement('button');
        b.type = 'button';
        b.className = 'btn btn-sm ' + cls;
        b.innerHTML = `<i data-lucide="${icon}"></i>${label}`;
        b.addEventListener('click', onClick);
        return b;
    }
    function submitStatus(status) {
        const f = document.getElementById('bdStatusForm');
        f.action = current.urls.status; f.status.value = status; f.submit();
    }
    function submitPayment(ps) {
        const f = document.getElementById('bdPaymentForm');
        f.action = current.urls.payment; f.payment_status.value = ps; f.submit();
    }

    window.openBooking = function (b) {
        current = b;
        ['ref', 'initials', 'customer_name', 'service_name', 'date_label', 'customer_email', 'customer_phone', 'created_label'].forEach((k) => set(k, b[k]));
        set('service_meta', [b.duration ? b.duration + ' min' : null, fmtMoney(b.price)].filter(Boolean).join(' · '));
        set('time_meta', b.appointment_time + (b.duration ? ` · ${b.duration} min` : ''));
        set('notes', b.notes || 'No notes yet.');
        const st = document.querySelector('#bookingDrawer [data-b-status]');
        st.className = 'badge badge-' + b.status; st.textContent = STATUS_LABEL[b.status] || b.status;
        const pay = document.querySelector('#bookingDrawer [data-b-payment]');
        pay.className = 'badge badge-' + b.payment_status; pay.textContent = PAY_LABEL[b.payment_status] || b.payment_status;
        document.querySelector('#bookingDrawer [data-b-mail]').href = 'mailto:' + b.customer_email;
        document.querySelector('#bookingDrawer [data-b-tel]').href = 'tel:' + b.customer_phone;
        document.querySelector('#bookingDrawer [data-b-guest]').href = b.urls.guest;
        document.getElementById('bdDelete').action = b.urls.delete;

        const box = document.getElementById('bdActions');
        box.innerHTML = '';
        if (b.status === 'pending') {
            box.append(actionButton('Approve', 'check', 'btn-primary', () => submitStatus('confirmed')));
            box.append(actionButton('Reject', 'x', 'btn-danger', () => submitStatus('cancelled')));
        } else if (b.status === 'confirmed') {
            box.append(actionButton('Mark completed', 'check-check', 'btn-primary', () => submitStatus('completed')));
            box.append(actionButton('Cancel', 'x', 'btn-danger', () => submitStatus('cancelled')));
        } else if (b.status === 'cancelled') {
            box.append(actionButton('Reopen', 'rotate-ccw', 'btn-ghost', () => submitStatus('pending')));
        }
        if (IS_ADMIN && b.payment_status === 'unpaid' && b.status !== 'cancelled') {
            box.append(actionButton('Mark paid', 'indian-rupee', 'btn-ghost', () => submitPayment('paid')));
        }
        document.getElementById('bdEdit').onclick = () => { closeDrawer('bookingDrawer'); openEditBooking(b); };
        openDrawer('bookingDrawer');
    };

    function resetFormErrors(form) {
        form.querySelectorAll('.is-invalid').forEach((el) => el.classList.remove('is-invalid'));
        form.querySelectorAll('.field-error, .modal-body > .alert').forEach((el) => el.remove());
    }

    function fillForm(mode, b) {
        const f = document.getElementById('bookingForm');
        resetFormErrors(f);
        document.getElementById('bmMode').value = mode;
        document.getElementById('bmId').value = b ? b.id : '';
        document.getElementById('bmMethod').value = mode === 'edit' ? 'PUT' : 'POST';
        f.action = mode === 'edit' ? b.urls.update : urls.manual;
        document.getElementById('bmTitle').textContent = mode === 'edit' ? `Edit booking ${b.ref}` : 'New booking';
        document.getElementById('bmSubmit').textContent = mode === 'edit' ? 'Save changes' : 'Create booking';
        f.service_id.value = b ? b.service_id : (f.service_id.options[0]?.value || '');
        f.customer_name.value = b ? b.customer_name : '';
        f.customer_email.value = b ? b.customer_email : '';
        f.customer_phone.value = b ? b.customer_phone : '';
        const d = new Date();
        const today = `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
        f.appointment_date.value = b ? b.appointment_date : (window.__newDate || today);
        f.status.value = b ? b.status : 'confirmed';
        f.notes.value = b ? (b.notes || '') : '';
        document.getElementById('bmNotify').checked = mode !== 'edit'; // new: on, edit: off
        const time = document.getElementById('bmTime');
        time.dataset.current = b ? b.appointment_time : (window.__newTime || '');
        fillSlotPicker(time);
        openModal('bookingModal');
    }

    window.openEditBooking = (b) => fillForm('edit', b);
    window.openNewBooking = function (date, time) {
        window.__newDate = date || null; window.__newTime = time || null;
        fillForm('create', null);
    };
})();
</script>
