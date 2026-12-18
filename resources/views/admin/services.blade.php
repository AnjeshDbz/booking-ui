@extends('layouts.admin')

@section('title', 'Services')
@section('crumb', 'Setup')
@section('page_title', 'Services')

@php $cur = $siteSettings->currency_symbol ?? '₹'; @endphp

@section('content')
<div class="page-head" style="margin-top:-.5rem">
    <p>The podcasts and session types guests can book on your public page.</p>
    <button class="btn btn-primary admin-only" onclick="openCreateModal()"><i data-lucide="plus"></i>Add service</button>
</div>

@if($services->isEmpty())
    <section class="card">
        <x-admin.empty icon="mic" title="No services yet">
            Add your first podcast or session type so guests can start booking.
            <x-slot:actions><button class="btn btn-primary btn-sm admin-only" onclick="openCreateModal()"><i data-lucide="plus"></i>Add service</button></x-slot:actions>
        </x-admin.empty>
    </section>
@else
    <div style="display:grid;gap:1rem;grid-template-columns:repeat(auto-fill,minmax(270px,1fr))">
        @foreach($services as $service)
            <article class="card" style="padding:1.35rem;display:flex;flex-direction:column;gap:1rem">
                <div class="row" style="justify-content:space-between;align-items:flex-start">
                    <span class="stat-icon" style="width:42px;height:42px;background:var(--pop);color:var(--ink)"><i data-lucide="mic-vocal"></i></span>
                    <span class="price">{{ $cur }}{{ number_format($service->price, $service->price == floor($service->price) ? 0 : 2) }}</span>
                </div>
                <div>
                    <h3 class="serif" style="font-size:1.6rem;line-height:1.05">{{ $service->name }}</h3>
                    <div class="row muted small" style="margin-top:.5rem;gap:.9rem">
                        <span class="row" style="gap:.3rem"><i data-lucide="clock" style="width:14px;height:14px"></i>{{ $service->duration }} min</span>
                        <span class="row" style="gap:.3rem"><i data-lucide="calendar-check" style="width:14px;height:14px"></i>{{ $service->appointments_count }} {{ \Illuminate\Support\Str::plural('booking', $service->appointments_count) }}</span>
                    </div>
                    <p class="muted" style="font-size:.86rem;margin:.75rem 0 0">{{ $service->description ? \Illuminate\Support\Str::limit($service->description, 120) : 'No description yet.' }}</p>
                </div>
                <div class="row admin-only" style="margin-top:auto;padding-top:1rem;border-top:1px solid var(--border)">
                    <button class="btn btn-ghost btn-sm" style="flex:1" onclick="openEditModal({{ json_encode($service->only(['id', 'name', 'duration', 'price', 'description'])) }})">
                        <i data-lucide="pencil"></i>Edit
                    </button>
                    @if($service->appointments_count)
                        <button class="btn btn-danger btn-sm btn-icon" disabled title="Services with bookings can't be deleted" aria-label="Delete disabled: service has bookings"><i data-lucide="trash-2"></i></button>
                    @else
                        <form action="{{ route('admin.services.delete', $service->id) }}" method="POST" data-confirm="Delete “{{ $service->name }}”? Guests will no longer be able to book it.">
                            @csrf @method('DELETE')
                            <button type="submit" class="btn btn-danger btn-sm btn-icon" title="Delete service" aria-label="Delete {{ $service->name }}"><i data-lucide="trash-2"></i></button>
                        </form>
                    @endif
                </div>
            </article>
        @endforeach
    </div>
@endif

<div class="modal-backdrop" id="svcModal" role="dialog" aria-modal="true" aria-labelledby="modalTitle">
    <div class="modal">
        <form id="svcForm" action="{{ route('admin.services.store') }}" method="POST">
            @csrf
            <input type="hidden" name="_method" value="POST" id="svcMethod">
            <div class="modal-head">
                <h3 id="modalTitle">Add service</h3>
                <button type="button" class="btn btn-ghost btn-icon" data-close-modal="svcModal" aria-label="Close"><i data-lucide="x"></i></button>
            </div>
            <div class="modal-body form-grid">
                <div>
                    <label class="label" for="svcName">Name</label>
                    <input id="svcName" name="name" class="input" placeholder="e.g. Startup Stories — guest episode" required maxlength="255">
                </div>
                <div class="form-row">
                    <div>
                        <label class="label" for="svcDuration">Duration (minutes)</label>
                        <input id="svcDuration" name="duration" class="input" type="number" min="1" step="1" value="30" required>
                    </div>
                    <div>
                        <label class="label" for="svcPrice">Price ({{ $cur }})</label>
                        <input id="svcPrice" name="price" class="input" type="number" min="0" step="0.01" value="0" required>
                    </div>
                </div>
                <div>
                    <label class="label" for="svcDesc">Description <span class="opt">(shown to guests)</span></label>
                    <textarea id="svcDesc" name="description" class="textarea" rows="3" placeholder="What the session covers, format, where it's recorded…"></textarea>
                </div>
            </div>
            <div class="modal-foot">
                <button type="button" class="btn btn-ghost" data-close-modal="svcModal">Cancel</button>
                <button type="submit" class="btn btn-primary" id="svcSubmit">Save service</button>
            </div>
        </form>
    </div>
</div>
@endsection

@section('scripts')
<script>
const SVC_STORE = @json(route('admin.services.store'));
const SVC_UPDATE = @json(route('admin.services.update', ['id' => '__ID__']));

function openCreateModal() {
    document.getElementById('modalTitle').textContent = 'Add service';
    document.getElementById('svcForm').action = SVC_STORE;
    document.getElementById('svcMethod').value = 'POST';
    document.getElementById('svcName').value = '';
    document.getElementById('svcDuration').value = '30';
    document.getElementById('svcPrice').value = '0';
    document.getElementById('svcDesc').value = '';
    document.getElementById('svcSubmit').textContent = 'Add service';
    openModal('svcModal');
}

function openEditModal(service) {
    document.getElementById('modalTitle').textContent = 'Edit service';
    document.getElementById('svcForm').action = SVC_UPDATE.replace('__ID__', service.id);
    document.getElementById('svcMethod').value = 'PUT';
    document.getElementById('svcName').value = service.name;
    document.getElementById('svcDuration').value = service.duration;
    document.getElementById('svcPrice').value = service.price;
    document.getElementById('svcDesc').value = service.description || '';
    document.getElementById('svcSubmit').textContent = 'Save changes';
    openModal('svcModal');
}
</script>
@endsection
