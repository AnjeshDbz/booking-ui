<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\Audit;
use App\Support\Totp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class AccountController extends Controller
{
    /** Own account: change password (any signed-in user). */
    public function show(Request $request)
    {
        return view('admin.account', ['user' => $request->user()]);
    }

    public function updatePassword(Request $request)
    {
        $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', Password::defaults(), 'different:current_password'],
        ], [
            'current_password.current_password' => 'Your current password is not correct.',
            'password.different' => 'Choose a password different from the current one.',
        ]);

        $user = $request->user();
        $user->forceFill(['password' => Hash::make($request->input('password'))])->save();
        // Sign out other browsers/devices that used the old password.
        auth()->logoutOtherDevices($request->input('password'));
        $request->session()->forget('must_change_password');
        Audit::log('account.password_changed');

        return back()->with('success', 'Password updated. Other devices have been signed out.');
    }

    // ---------------------------------------------------------------- Two-factor sign-in

    public function startTwoFactor(Request $request)
    {
        $request->session()->put('two_factor.pending', Totp::generateSecret());

        return redirect()->to(route('admin.account') . '#two-factor');
    }

    public function confirmTwoFactor(Request $request)
    {
        $secret = $request->session()->get('two_factor.pending');
        if (!$secret) {
            return redirect()->to(route('admin.account') . '#two-factor')->withErrors(['code' => 'Start the setup again.']);
        }
        $request->validate(['code' => ['required', 'string', 'max:10']]);
        if (!Totp::verify($secret, $request->input('code'))) {
            return redirect()->to(route('admin.account') . '#two-factor')->withErrors(['code' => 'That code didn’t match. Make sure your phone’s time is correct and try the newest code.']);
        }

        $codes = Totp::recoveryCodes();
        $request->user()->forceFill([
            'two_factor_secret' => $secret,
            'two_factor_recovery_codes' => $codes,
            'two_factor_confirmed_at' => now(),
        ])->save();
        $request->session()->forget('two_factor.pending');
        Audit::log('account.2fa_enabled');

        return redirect()->to(route('admin.account') . '#two-factor')
            ->with('success', 'Two-factor sign-in is on.')
            ->with('recovery_codes', $codes);
    }

    public function disableTwoFactor(Request $request)
    {
        $request->validate(['current_password' => ['required', 'current_password']], [
            'current_password.current_password' => 'Your current password is not correct.',
        ]);
        $request->user()->forceFill(['two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null])->save();
        Audit::log('account.2fa_disabled');

        return redirect()->to(route('admin.account') . '#two-factor')->with('success', 'Two-factor sign-in is off.');
    }

    // ---------------------------------------------------------------- Team (admins only, see routes)

    public function team()
    {
        $users = User::orderByRaw("CASE WHEN role = 'admin' THEN 0 ELSE 1 END")->orderBy('name')->get();
        $activity = Audit::recent(60);

        return view('admin.team', compact('users', 'activity'));
    }

    public function storeUser(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', 'regex:/^[^<>\r\n]+$/u'],
            'email' => ['required', 'email:rfc', 'max:255', 'unique:users,email'],
            'role' => ['required', Rule::in(array_keys(User::ROLES))],
            'password' => ['required', 'confirmed', Password::defaults()],
        ]);

        $user = new User(['name' => $data['name'], 'email' => $data['email'], 'password' => $data['password']]);
        $user->forceFill(['role' => $data['role']])->save();
        Audit::log('team.user_added', ['target' => $user->email, 'target_role' => $user->role]);

        return back()->with('success', "{$user->name} can now sign in as " . strtolower(User::ROLES[$user->role]) . '.');
    }

    public function updateUser(Request $request, $id)
    {
        $target = User::findOrFail($id);
        $data = $request->validate([
            'role' => ['nullable', Rule::in(array_keys(User::ROLES))],
            'password' => ['nullable', 'confirmed', Password::defaults()],
        ]);

        if (!empty($data['role']) && $data['role'] !== $target->role) {
            if ($target->is($request->user())) {
                return back()->withErrors(['role' => 'You can’t change your own role.']);
            }
            if ($target->role === 'admin' && User::where('role', 'admin')->count() <= 1) {
                return back()->withErrors(['role' => 'There must always be at least one admin.']);
            }
            $from = $target->role;
            $target->forceFill(['role' => $data['role']])->save();
            Audit::log('team.role_changed', ['target' => $target->email, 'from' => $from, 'to' => $data['role']]);
        }

        if (!empty($data['password'])) {
            $target->forceFill(['password' => Hash::make($data['password']), 'remember_token' => null])->save();
            Audit::log('team.password_reset', ['target' => $target->email]);
        }

        return back()->with('success', "Updated {$target->name}.");
    }

    public function deleteUser(Request $request, $id)
    {
        $target = User::findOrFail($id);
        if ($target->is($request->user())) {
            return back()->withErrors(['user' => 'You can’t remove your own account.']);
        }
        if ($target->role === 'admin' && User::where('role', 'admin')->count() <= 1) {
            return back()->withErrors(['user' => 'There must always be at least one admin.']);
        }

        $target->delete();
        Audit::log('team.user_removed', ['target' => $target->email]);

        return back()->with('success', "{$target->name} no longer has access.");
    }
}
