<?php

namespace App\Http\Middleware;

use App\Support\Audit;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** route middleware: ->middleware('role:admin') */
class EnsureRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();
        $role = $user?->role ?? 'staff';

        if (!$user || !in_array($role, $roles, true)) {
            Audit::log('access.denied', ['path' => '/' . ltrim($request->path(), '/'), 'method' => $request->method()]);

            if ($request->expectsJson()) {
                return response()->json(['message' => 'You don’t have permission to do that.'], 403);
            }
            abort(403, 'You don’t have permission to do that.');
        }

        return $next($request);
    }
}
