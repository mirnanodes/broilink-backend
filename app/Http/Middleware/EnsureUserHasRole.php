<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserHasRole
{
    private const ROLE_IDS = [
        'admin' => 1,
        'owner' => 2,
        'peternak' => 3,
    ];

    public function handle(Request $request, Closure $next, string $role): Response
    {
        if ((int) $request->user()?->role_id !== self::ROLE_IDS[$role]) {
            abort(403, 'Anda tidak punya akses ke fitur ini.');
        }

        return $next($request);
    }
}
