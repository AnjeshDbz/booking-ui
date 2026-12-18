@extends('layouts.admin')

@section('title', 'Studios & Availability')
@section('crumb', 'Setup')
@section('page_title', 'Studios & availability')

@php
    $cur = $siteSettings->currency_symbol ?? '₹';
    $tz = \App\Support\StudioAvailability::tz();
@endphp

@section('content')
<div class="studio-setup">
    {{-- Studio list --}}
    <aside class="stack" style="gap:1rem">
        <section class="card" style="overflow:hidden">
            <div class="card-head"><h3>Studios</h3></div>
            <div class="list">
                @forelse($studios as $s)
                    <a href="{{ route('admin.studios', ['studio' => $s->id]) }}" class="list-item" @if($current && $current->id === $s->id) style="background:var(--surface-2)" aria-current="true" @endif>
                        <span class="stat-icon" style="{{ $s->is_active ? 'background:var(--khaki);color:var(--ink)' : '' }}"><i data-lucide="door-open"></i></span>
                        <span class="grow">
                            <span class="title" style="display:block">{{ $s->name }}</span>
                            <span class="sub" style="display:block">{{ $s->is_active ? 'Taking bookings' : 'Switched off' }} · {{ $s->upcoming_count }} upcoming</span>
                        </span>
                    </a>
                @empty
                    <x-admin.empty icon="door-open" title="No studios" compact>Add your first studio below.</x-admin.empty>
                @endforelse
            </div>
            <form action="{{ route('admin.studios.store') }}" method="POST" class="card-foot" style="gap:.5rem">
                @csrf
                <input name="name" class="input" style="flex:1;min-height:38px" placeholder="New studio name" maxlength="100" required aria-label="New studio name">
                <button type="submit" class="btn btn-primary btn-sm"><i data-lucide="plus"></i>Add</button>
            </form>
        </section>
        <p class="muted small" style="margin:0">Times are in studio time ({{ $tz }}). Guests elsewhere see the same studio times, clearly labelled.</p>
    </aside>

    @if($current)
    @php $hours = $current->hours->keyBy('weekday'); $photos = $current->photos ?: []; @endphp
    <div class="stack">
        {{-- Details --}}
        <form action="{{ route('admin.studios.update', $current) }}" method="POST" class="stack">
            @csrf @method('PUT')
            <section class="card">
                <div class="card-head">
                    <div>
                        <h3>{{ $current->name }}</h3>
                        <p class="muted small" style="margin:.2rem 0 0">What guests see on the studio booking page.</p>
                    </div>
                    <label class="row" style="gap:.6rem;cursor:pointer">
                        <span class="small" style="font-weight:600">Taking bookings</span>
                        <span class="toggle"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $current->is_active))><span></span></span>
                    </label>
                </div>
                <div class="card-body form-grid">
                    <div class="form-row" style="grid-template-columns:2fr 1fr">
                        <div><label class="label" for="sName">Name</label><input id="sName" name="name" class="input @error('name') is-invalid @enderror" value="{{ old('name', $current->name) }}" maxlength="100" required></div>
                        <div><label class="label" for="sSort">Order <span class="opt">(lower shows first)</span></label><input id="sSort" type="number" name="sort" class="input" value="{{ old('sort', $current->sort) }}" min="0" max="999"></div>
                    </div>
                    <div><label class="label" for="sDesc">Description</label><textarea id="sDesc" name="description" class="textarea" rows="3" maxlength="2000">{{ old('description', $current->description) }}</textarea></div>
                    <div><label class="label" for="sFac">Facilities <span class="opt">(one per line)</span></label><textarea id="sFac" name="facilities" class="textarea" rows="4" maxlength="2000" placeholder="Soundproof booth&#10;4 × Shure SM7B&#10;3-camera video">{{ old('facilities', implode("\n", $current->facilities ?: [])) }}</textarea></div>
                </div>
            </section>

            <section class="card">
                <div class="card-head"><div><h3>Pricing &amp; durations</h3><p class="muted small" style="margin:.2rem 0 0">Total = hourly rate × hours. Set 0 to show “price on request”.</p></div></div>
                <div class="card-body form-grid">
                    <div style="max-width:220px"><label class="label" for="sRate">Hourly rate ({{ $cur }})</label><input id="sRate" type="number" name="hourly_rate" class="input @error('hourly_rate') is-invalid @enderror" value="{{ old('hourly_rate', (float) $current->hourly_rate) }}" min="0" step="0.01" required></div>
                    <div>
                        <span class="label">Durations guests can choose</span>
                        <div class="row">
                            @foreach(\App\Models\Studio::DURATION_CHOICES as $m)
                                <label class="tab" style="cursor:pointer"><input type="checkbox" name="durations[]" value="{{ $m }}" @checked(in_array($m, old('durations', $current->allowedDurations()))) style="accent-color:var(--ink)"> {{ \App\Models\Studio::durationLabel($m) }}</label>
                            @endforeach
                        </div>
                        @error('durations')<p class="field-error">Choose at least one duration.</p>@enderror
                    </div>
                </div>
            </section>

            <section class="card">
                <div class="card-head"><div><h3>Booking rules</h3><p class="muted small" style="margin:.2rem 0 0">Applied to guests and to bookings made by the team.</p></div></div>
                <div class="card-body">
                    <div class="form-row" style="grid-template-columns:repeat(4,1fr)">
                        <div><label class="label" for="sBuf">Buffer between sessions (min)</label><input id="sBuf" type="number" name="buffer_minutes" class="input" value="{{ old('buffer_minutes', $current->buffer_minutes) }}" min="0" max="240" required></div>
                        <div>
                            <label class="label" for="sInt">Start times every</label>
                            <select id="sInt" name="slot_interval" class="select">@foreach([15, 30, 60] as $i)<option value="{{ $i }}" @selected(old('slot_interval', $current->slot_interval) == $i)>{{ $i }} min</option>@endforeach</select>
                        </div>
                        <div><label class="label" for="sNotice">Minimum notice (hours)</label><input id="sNotice" type="number" name="min_notice_hours" class="input" value="{{ old('min_notice_hours', $current->min_notice_hours) }}" min="0" max="720" required></div>
                        <div><label class="label" for="sAhead">Book up to (days ahead)</label><input id="sAhead" type="number" name="max_days_ahead" class="input" value="{{ old('max_days_ahead', $current->max_days_ahead) }}" min="1" max="365" required></div>
                    </div>
                </div>
            </section>

            <section class="card" style="overflow:hidden">
                <div class="card-head"><div><h3>Opening hours</h3><p class="muted small" style="margin:.2rem 0 0">Sessions must start and finish inside these hours.</p></div></div>
                <div class="table-wrap">
                    <table class="tbl">
                        <thead><tr><th>Day</th><th>Open</th><th>From</th><th>Until</th></tr></thead>
                        <tbody>
                        @foreach(\App\Models\StudioHour::DAYS as $day => $label)
                            @php $h = $hours->get($day); $open = old("hours.$day.open", (bool) $h); @endphp
                            <tr>
                                <td style="font-weight:600">{{ $label }}</td>
                                <td><span class="toggle"><input type="checkbox" name="hours[{{ $day }}][open]" value="1" @checked($open) aria-label="{{ $label }} open"><span></span></span></td>
                                <td><input type="time" name="hours[{{ $day }}][opens_at]" class="input" style="min-height:36px;max-width:140px" value="{{ old("hours.$day.opens_at", $h ? substr($h->opens_at, 0, 5) : '09:00') }}" aria-label="{{ $label }} opens"></td>
                                <td><input type="time" name="hours[{{ $day }}][closes_at]" class="input" style="min-height:36px;max-width:140px" value="{{ old("hours.$day.closes_at", $h ? substr($h->closes_at, 0, 5) : '21:00') }}" aria-label="{{ $label }} closes">
                                    @error("hours.$day")<p class="field-error">{{ $message }}</p>@enderror</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="card-foot" style="justify-content:flex-end">
                    <button type="submit" class="btn btn-primary"><i data-lucide="save"></i>Save studio</button>
                </div>
            </section>
        </form>

        {{-- Photos --}}
        <section class="card">
            <div class="card-head"><div><h3>Photos</h3><p class="muted small" style="margin:.2rem 0 0">JPG, PNG or WebP, up to 4 MB each, max 8 photos. The first photo is the cover.</p></div></div>
            <div class="card-body">
                @if($photos)
                    <div class="photo-grid">
                        @foreach($photos as $i => $f)
                            <figure>
                                <img src="{{ route('studio.photo', ['studio' => $current->id, 'file' => $f]) }}" alt="Photo {{ $i + 1 }} of {{ $current->name }}" loading="lazy">
                                @if($i === 0)<span class="badge badge-confirmed" style="position:absolute;left:8px;top:8px">Cover</span>@endif
                                <form action="{{ route('admin.studios.photos.delete', ['studio' => $current->id, 'file' => $f]) }}" method="POST" data-confirm="Remove this photo?" data-confirm-label="Remove">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="icon-btn warn" style="background:var(--surface)" aria-label="Remove photo {{ $i + 1 }}"><i data-lucide="trash-2"></i></button>
                                </form>
                            </figure>
                        @endforeach
                    </div>
                @else
                    <p class="muted small" style="margin:0 0 1rem">No photos yet.</p>
                @endif
                @if(count($photos) < 8)
                    <form action="{{ route('admin.studios.photos', $current) }}" method="POST" enctype="multipart/form-data" class="row" style="margin-top:1rem">
                        @csrf
                        <input type="file" name="photos[]" accept="image/jpeg,image/png,image/webp" multiple required class="input" style="max-width:360px;padding:.45rem">
                        <button type="submit" class="btn btn-ghost"><i data-lucide="upload"></i>Upload</button>
                    </form>
                    @error('photos')<p class="field-error">{{ $message }}</p>@enderror
                    @error('photos.*')<p class="field-error">{{ $message }}</p>@enderror
                @endif
            </div>
        </section>

        {{-- Closures --}}
        <section class="card" style="overflow:hidden">
            <div class="card-head"><div><h3>Closures</h3><p class="muted small" style="margin:.2rem 0 0">Holidays, maintenance or private use. Guests can’t book inside these.</p></div></div>
            @if($current->closures->isNotEmpty())
                <div class="list">
                    @foreach($current->closures as $c)
                        @php $cs = $c->starts_at->copy()->setTimezone($tz); $ce = $c->ends_at->copy()->setTimezone($tz); @endphp
                        <div class="list-item">
                            <span class="stat-icon" style="background:var(--st-cancelled-bg);color:var(--st-cancelled-fg)"><i data-lucide="calendar-off"></i></span>
                            <span class="grow">
                                <span class="title" style="display:block">{{ $cs->format('D j M Y, g:i A') }} → {{ $ce->format('D j M Y, g:i A') }}</span>
                                <span class="sub" style="display:block">{{ $c->reason ?: 'No reason given' }}</span>
                            </span>
                            <form action="{{ route('admin.studios.closures.delete', ['studio' => $current->id, 'closure' => $c->id]) }}" method="POST" data-confirm="Remove this closure? Those times become bookable again." data-confirm-label="Remove">
                                @csrf @method('DELETE')
                                <button type="submit" class="icon-btn warn" aria-label="Remove closure"><i data-lucide="trash-2"></i></button>
                            </form>
                        </div>
                    @endforeach
                </div>
            @endif
            <form action="{{ route('admin.studios.closures', $current) }}" method="POST" class="card-body" style="border-top:1px solid var(--border)">
                @csrf
                <div class="form-row" style="grid-template-columns:repeat(4,1fr) auto">
                    <div><label class="label" for="cFrom">From date</label><input type="date" id="cFrom" name="from_date" class="input" value="{{ old('from_date') }}" required></div>
                    <div><label class="label" for="cFromT">From time</label><input type="time" id="cFromT" name="from_time" class="input" value="{{ old('from_time', '09:00') }}"></div>
                    <div><label class="label" for="cTo">To date</label><input type="date" id="cTo" name="to_date" class="input" value="{{ old('to_date') }}" required></div>
                    <div><label class="label" for="cToT">To time</label><input type="time" id="cToT" name="to_time" class="input" value="{{ old('to_time', '21:00') }}"></div>
                    <div style="align-self:end"><button type="submit" class="btn btn-ghost"><i data-lucide="plus"></i>Add closure</button></div>
                </div>
                <div class="row" style="margin-top:.75rem;gap:1rem">
                    <label class="check"><input type="checkbox" name="all_day" value="1" @checked(old('all_day'))> Whole days (ignore times)</label>
                    <input name="reason" class="input" style="max-width:320px;min-height:38px" placeholder="Reason (optional, team only)" maxlength="150" value="{{ old('reason') }}">
                </div>
                @error('to_time')<p class="field-error">{{ $message }}</p>@enderror
            </form>
        </section>

        <form action="{{ route('admin.studios.delete', $current) }}" method="POST" data-confirm="Delete “{{ $current->name }}” and its photos? This can’t be undone." style="align-self:flex-start">
            @csrf @method('DELETE')
            <button type="submit" class="btn btn-danger btn-sm"><i data-lucide="trash-2"></i>Delete studio</button>
            <span class="muted small" style="margin-left:.5rem">Only possible when it has no bookings. Otherwise switch it off.</span>
        </form>
    </div>
    @endif
</div>

<style>
.studio-setup { display: grid; grid-template-columns: 300px minmax(0, 1fr); gap: 1.5rem; align-items: start }
.photo-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(150px, 1fr)); gap: .75rem }
.photo-grid figure { position: relative; margin: 0; border-radius: var(--r-sm); overflow: hidden; border: 1px solid var(--border); aspect-ratio: 4 / 3; background: var(--surface-2) }
.photo-grid img { width: 100%; height: 100%; object-fit: cover; display: block }
.photo-grid form { position: absolute; right: 6px; top: 6px }
@media (max-width: 1000px) { .studio-setup { grid-template-columns: 1fr } }
@media (max-width: 700px) { .studio-setup .form-row { grid-template-columns: 1fr !important } }
</style>
@endsection
