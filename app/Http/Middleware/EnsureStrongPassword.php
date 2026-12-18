<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Someone who signed in with a weak password may only use "My account"
 * (and sign out) until they choose a strong one.
 */
class EnsureStrongPassword
{
    public function handle(Request $request, Closure $next): Response
    {
        if (!app()->environment('local') && $request->session()->get('must_change_password') && !$request->routeIs('admin.account', 'admin.account.*', 'logout')) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Please change your password first.'], 403);
            }

            return redirect()->route('admin.account')
                ->with('error', 'Please choose a stronger password before continuing.');
        }

        return $next($request);
    }
}
