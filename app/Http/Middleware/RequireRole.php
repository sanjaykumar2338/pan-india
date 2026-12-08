<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireRole
{
    public function handle(Request $request, Closure $next, string $role): Response
    {
        abort_unless($request->user()?->role === $role, 403);
        if ($role === 'agent') {
            abort_unless($request->user()->status === 'active', 403, 'Your account is awaiting approval or is inactive.');
        }

        return $next($request);
    }
}
