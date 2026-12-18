@extends('layouts.admin')

@section('title', 'Team')
@section('crumb', 'Setup')
@section('page_title', 'Team & activity')

@php
    $labels = [
        'auth.login' => 'Signed in', 'auth.logout' => 'Signed out', 'auth.failed' => 'Failed sign-in', 'auth.locked_out' => 'Sign-in locked (too many attempts)',
        'access.denied' => 'Blocked: no permission',
        'account.password_changed' => 'Changed own password',
        'team.user_added' => 'Added team member', 'team.user_removed' => 'Removed team member', 'team.role_changed' => 'Changed role', 'team.password_reset' => 'Reset a password',
        'booking.created' => 'Created booking', 'booking.updated' => 'Edited booking', 'booking.status' => 'Changed booking status', 'booking.deleted' => 'Deleted booking',
        'payment.status' => 'Changed payment status',
        'settings.business' => 'Updated business details', 'settings.payment' => 'Updated payment gateway', 'settings.mail' => 'Updated email (SMTP)',
        'service.created' => 'Added service', 'service.updated' => 'Edited service', 'service.deleted' => 'Deleted service',
        'timeslot.created' => 'Added time slot', 'timeslot.toggled' => 'Switched a time slot', 'timeslot.deleted' => 'Deleted time slot',
    ];
    $hide = ['user_id', 'user', 'role', 'ip', 'agent'];
@endphp

@section('content')
<div class="stack">
    <div class="grid-2" style="align-items:start">
        {{-- Members --}}
        <section class="card" style="overflow:hidden">
            <div class="card-head">
                <div>
                    <h3>Team members</h3>
                    <p class="muted small" style="margin:.2rem 0 0"><strong>Admin</strong>: everything. <strong>Staff</strong>: bookings, calendar and guests only.</p>
                </div>
            </div>
            <div class="table-wrap">
                <table class="tbl">
                    <thead><tr><th>Person</th><th>Role</th><th class="num"><span class="sr-only">Actions</span></th></tr></thead>
                    <tbody>
                    @foreach($users as $u)
                        @php $me = $u->is(auth()->user()); @endphp
                        <tr>
                            <td>
                                <div class="cell-person">
                                    <span class="avatar avatar-sm {{ $u->isAdmin() ? 'avatar-ink' : '' }}">{{ collect(preg_split('/\s+/', trim($u->name)))->filter()->take(2)->map(fn ($n) => mb_strtoupper(mb_substr($n, 0, 1)))->implode('') }}</span>
                                    <div><div class="name">{{ $u->name }} @if($me)<span class="muted small">(you)</span>@endif</div><div class="sub">{{ $u->email }}</div></div>
                                </div>
                            </td>
                            <td>
                                @if($me)
                                    <span class="badge {{ $u->isAdmin() ? 'badge-confirmed' : 'badge-refunded' }}">{{ \App\Models\User::ROLES[$u->role] ?? 'Staff' }}</span>
                                @else
                                    <form action="{{ route('admin.team.update', $u->id) }}" method="POST" class="row" style="gap:.35rem">
                                        @csrf @method('PATCH')
                                        <select name="role" class="select" style="min-height:34px;padding:.2rem .6rem;width:auto" onchange="this.form.submit()" aria-label="Role for {{ $u->name }}">
                                            @foreach(\App\Models\User::ROLES as $value => $label)
                                                <option value="{{ $value }}" @selected($u->role === $value)>{{ $label }}</option>
                                            @endforeach
                                        </select>
                                    </form>
                                @endif
                            </td>
                            <td>
                                <div class="actions">
                                    @if($me)
                                        <a href="{{ route('admin.account') }}" class="btn btn-ghost btn-sm">Change password</a>
                                    @else
                                        <button type="button" class="icon-btn" title="Reset password" aria-label="Reset password for {{ $u->name }}"
                                                onclick="openReset({{ $u->id }}, @js($u->name))"><i data-lucide="key-round"></i></button>
                                        <form action="{{ route('admin.team.delete', $u->id) }}" method="POST" data-confirm="Remove {{ $u->name }}? They will lose access immediately." data-confirm-label="Remove">
                                            @csrf @method('DELETE')
                                            <button type="submit" class="icon-btn warn" title="Remove" aria-label="Remove {{ $u->name }}"><i data-lucide="user-x"></i></button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </section>

        {{-- Add member --}}
        <section class="card">
            <div class="card-head"><h3>Add a team member</h3></div>
            <form action="{{ route('admin.team.store') }}" method="POST" autocomplete="off">
                @csrf
                <div class="card-body form-grid">
                    <div class="form-row">
                        <div>
                            <label class="label" for="tName">Name</label>
                            <input id="tName" name="name" class="input @error('name') is-invalid @enderror" value="{{ old('name') }}" required maxlength="100">
                            @error('name')<p class="field-error">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label class="label" for="tRole">Role</label>
                            <select id="tRole" name="role" class="select">
                                <option value="staff" @selected(old('role', 'staff') === 'staff')>Staff: bookings only</option>
                                <option value="admin" @selected(old('role') === 'admin')>Admin: everything</option>
                            </select>
                        </div>
                    </div>
                    <div>
                        <label class="label" for="tEmail">Email (used to sign in)</label>
                        <input id="tEmail" type="email" name="email" class="input @error('email') is-invalid @enderror" value="{{ old('email') }}" required>
                        @error('email')<p class="field-error">{{ $message }}</p>@enderror
                    </div>
                    <div class="form-row">
                        <div>
                            <label class="label" for="tPass">Temporary password</label>
                            <input id="tPass" type="password" name="password" class="input @error('password') is-invalid @enderror" autocomplete="new-password" minlength="10" required>
                            @error('password')<p class="field-error">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label class="label" for="tPass2">Repeat password</label>
                            <input id="tPass2" type="password" name="password_confirmation" class="input" autocomplete="new-password" minlength="10" required>
                        </div>
                    </div>
                    <p class="field-hint" style="margin:0">At least 10 characters with letters and numbers. Ask them to change it in “My account” after signing in.</p>
                </div>
                <div class="card-foot" style="justify-content:flex-end">
                    <button type="submit" class="btn btn-primary"><i data-lucide="user-plus"></i>Add member</button>
                </div>
            </form>
        </section>
    </div>

    {{-- Activity --}}
    <section class="card" style="overflow:hidden">
        <div class="card-head">
            <div>
                <h3>Recent activity</h3>
                <p class="muted small" style="margin:.2rem 0 0">Sign-ins and changes made in the dashboard. Full log: <span class="mono">storage/logs/audit-*.log</span> (kept 180 days).</p>
            </div>
        </div>
        @if(empty($activity))
            <x-admin.empty icon="history" title="No activity yet" compact>Actions will appear here as the team uses the dashboard.</x-admin.empty>
        @else
            <div class="table-wrap scrollbar-thin">
                <table class="tbl">
                    <thead><tr><th>When</th><th>Who</th><th>What</th><th>Details</th><th>IP</th></tr></thead>
                    <tbody>
                    @foreach($activity as $row)
                        @php $c = $row['context']; $details = collect($c)->except($hide)->map(fn ($v, $k) => $k . ': ' . (is_scalar($v) || $v === null ? var_export($v, true) : json_encode($v)))->implode(' · '); @endphp
                        <tr>
                            <td class="nowrap muted small">{{ $row['time'] ? \Carbon\Carbon::parse($row['time'])->format('j M, H:i') : '' }}</td>
                            <td class="small">{{ $c['user'] ?? 'Not signed in' }}</td>
                            <td class="small" style="{{ in_array($row['action'], ['auth.failed', 'auth.locked_out', 'access.denied']) ? 'color:var(--danger)' : '' }}">{{ $labels[$row['action']] ?? $row['action'] }}</td>
                            <td class="small muted" style="max-width:420px">{{ \Illuminate\Support\Str::limit(str_replace("'", '', $details), 160) }}</td>
                            <td class="small muted mono">{{ $c['ip'] ?? '' }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
</div>

{{-- Reset password modal --}}
<div class="modal-backdrop {{ $errors->has('password') && old('_reset') ? 'open' : '' }}" id="resetModal" role="dialog" aria-modal="true" aria-labelledby="resetTitle">
    <div class="modal modal-sm">
        <form method="POST" id="resetForm" action="{{ old('_reset') ? route('admin.team.update', old('_reset')) : '#' }}" autocomplete="off">
            @csrf @method('PATCH')
            <input type="hidden" name="_reset" id="resetId" value="{{ old('_reset') }}">
            <div class="modal-head">
                <h3 id="resetTitle">Reset password</h3>
                <button type="button" class="btn btn-ghost btn-icon" data-close-modal="resetModal" aria-label="Close"><i data-lucide="x"></i></button>
            </div>
            <div class="modal-body form-grid">
                <p class="muted small" style="margin:0" id="resetFor"></p>
                <div>
                    <label class="label" for="rPass">New password</label>
                    <input type="password" id="rPass" name="password" class="input" autocomplete="new-password" minlength="10" required>
                </div>
                <div>
                    <label class="label" for="rPass2">Repeat password</label>
                    <input type="password" id="rPass2" name="password_confirmation" class="input" autocomplete="new-password" minlength="10" required>
                </div>
            </div>
            <div class="modal-foot">
                <button type="button" class="btn btn-ghost" data-close-modal="resetModal">Cancel</button>
                <button type="submit" class="btn btn-primary">Set password</button>
            </div>
        </form>
    </div>
</div>
@endsection

@section('scripts')
<script>
function openReset(id, name) {
    document.getElementById('resetForm').action = @json(route('admin.team.update', ['id' => '__ID__'])).replace('__ID__', id);
    document.getElementById('resetId').value = id;
    document.getElementById('resetFor').textContent = 'Set a new password for ' + name + '. They will be signed out of other devices on their next request.';
    openModal('resetModal');
}
</script>
@endsection
