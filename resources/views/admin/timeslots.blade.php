@extends('layouts.admin')

@section('title', 'Time Slots')
@section('crumb', 'Setup')
@section('page_title', 'Time slots')

@php $days = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday']; @endphp

@section('content')
<div class="page-head" style="margin-top:-.5rem">
    <p>The weekly start times guests can choose on the booking page. Switching a slot off hides it every {{ $day }}.</p>
</div>

<div class="stack">
    <nav class="segmented" aria-label="Day of week" style="align-self:flex-start;max-width:100%;overflow-x:auto">
        @foreach($days as $d)
            @php $c = $dayCounts[$d] ?? null; @endphp
            <a href="{{ route('admin.timeslots', ['day' => $d]) }}" class="tab {{ $day == $d ? 'active' : '' }}" @if($day == $d) aria-current="true" @endif>
                {{ substr($d, 0, 3) }}<span class="n">{{ $c ? (int) $c->active : 0 }}</span>
            </a>
        @endforeach
    </nav>

    <section class="card" style="overflow:hidden">
        <div class="card-head">
            <div>
                <h3 class="serif" style="font-size:1.6rem;font-weight:400">{{ $day }}</h3>
                <p class="muted small" style="margin:.15rem 0 0">
                    <span id="activeCount">{{ $slots->where('is_active', true)->count() }}</span> of {{ $slots->count() }} slots open for booking
                </p>
            </div>
            <button class="btn btn-primary btn-sm admin-only" onclick="openModal('addSlotModal')"><i data-lucide="plus"></i>Add slot</button>
        </div>

        @if($slots->isEmpty())
            <x-admin.empty icon="clock" title="No slots on {{ $day }}">
                Guests can't book this day until you add at least one start time.
                <x-slot:actions><button class="btn btn-primary btn-sm admin-only" onclick="openModal('addSlotModal')"><i data-lucide="plus"></i>Add slot</button></x-slot:actions>
            </x-admin.empty>
        @else
            <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(230px,1fr))">
                @foreach($slots as $slot)
                    <div class="list-item" style="border-right:1px solid var(--border)" id="slot-{{ $slot->id }}">
                        <label class="toggle" title="Open for booking">
                            <input type="checkbox" {{ $slot->is_active ? 'checked' : '' }} onchange="toggleSlot({{ $slot->id }}, this)" @disabled(!auth()->user()->isAdmin()) aria-label="{{ $slot->time_slot }} open for booking">
                            <span></span>
                        </label>
                        <div class="grow">
                            <div class="title" style="font-variant-numeric:tabular-nums">{{ $slot->time_slot }}</div>
                            <div class="sub" id="status-text-{{ $slot->id }}">{{ $slot->is_active ? 'Open' : 'Closed' }}</div>
                        </div>
                        <form action="{{ route('admin.timeslots.delete', $slot->id) }}" method="POST" class="admin-only" data-confirm="Remove the {{ $slot->time_slot }} slot from every {{ $day }}?">
                            @csrf @method('DELETE')
                            <button type="submit" class="icon-btn warn" title="Delete slot" aria-label="Delete {{ $slot->time_slot }}"><i data-lucide="trash-2"></i></button>
                        </form>
                    </div>
                @endforeach
            </div>
        @endif
    </section>
</div>

<div class="modal-backdrop {{ $errors->has('time') ? 'open' : '' }}" id="addSlotModal" role="dialog" aria-modal="true" aria-labelledby="slotTitle">
    <div class="modal modal-sm">
        <form action="{{ route('admin.timeslots.store') }}" method="POST">
            @csrf
            <input type="hidden" name="day_of_week" value="{{ $day }}">
            <div class="modal-head">
                <h3 id="slotTitle">New {{ $day }} slot</h3>
                <button type="button" class="btn btn-ghost btn-icon" data-close-modal="addSlotModal" aria-label="Close"><i data-lucide="x"></i></button>
            </div>
            <div class="modal-body">
                <label class="label" for="slotTime">Start time</label>
                <div class="row" style="flex-wrap:nowrap">
                    <input type="text" id="slotTime" name="time" class="input @error('time') is-invalid @enderror" required placeholder="10:30"
                           pattern="(0?[1-9]|1[0-2]):[0-5][0-9]" inputmode="numeric" value="{{ old('time') }}" style="flex:2">
                    <select name="ampm" class="select" style="flex:1" aria-label="AM or PM">
                        <option value="AM" @selected(old('ampm') === 'AM')>AM</option>
                        <option value="PM" @selected(old('ampm') === 'PM')>PM</option>
                    </select>
                </div>
                @error('time')<p class="field-error">{{ $message }}</p>@else<p class="field-hint">Use the 12-hour format hh:mm, for example 10:30.</p>@enderror
            </div>
            <div class="modal-foot">
                <button type="button" class="btn btn-ghost" data-close-modal="addSlotModal">Cancel</button>
                <button type="submit" class="btn btn-primary">Add slot</button>
            </div>
        </form>
    </div>
</div>
@endsection

@section('scripts')
<script>
function toggleSlot(id, input) {
    const csrf = document.querySelector('meta[name="csrf-token"]').content;
    const url = @json(route('admin.timeslots.toggle', ['id' => '__ID__'])).replace('__ID__', id);
    input.disabled = true;
    fetch(url, { method: 'POST', headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' } })
        .then((r) => { if (!r.ok) throw new Error(r.status); return r.json(); })
        .then((data) => {
            input.checked = !!data.is_active;
            document.getElementById(`status-text-${id}`).textContent = data.is_active ? 'Open' : 'Closed';
            const n = document.getElementById('activeCount');
            n.textContent = Number(n.textContent) + (data.is_active ? 1 : -1);
        })
        .catch(() => {
            input.checked = !input.checked;
            alert('Could not update the slot. Please refresh the page and try again.');
        })
        .finally(() => { input.disabled = false; });
}
</script>
@endsection
