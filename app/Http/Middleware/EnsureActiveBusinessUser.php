<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureActiveBusinessUser
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || ! $user->is_active || ! in_array($user->role, ['admin', 'employee'], true)) {
            return response()->json(['message' => 'Accès réservé aux utilisateurs actifs.'], 403);
        }

        return $next($request);
    }
}
