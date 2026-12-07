<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RoleMiddleware
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if ($user && in_array($user->role, $roles, true)) {
            return $next($request);
        }

        if ($request->is('api/*') || $request->expectsJson()) {
            return response()->json(['message' => 'Anda tidak memiliki akses ke fitur ini.'], $user ? 403 : 401);
        }

        return $user
            ? redirect('/home')->with('error', 'Anda tidak memiliki akses ke halaman tersebut.')
            : redirect('/');
    }
}
