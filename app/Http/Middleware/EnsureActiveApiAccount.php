<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Traits\ApiResponse;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureActiveApiAccount
{
    use ApiResponse;

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (!$user) {
            throw new AuthenticationException();
        }

        // The persisted account is authoritative, including for a cached/session principal.
        // Keep the authenticated instance (and its current bearer) intact for logout.
        if (!$user instanceof User || $user->fresh()?->isActive() !== true) {
            return $this->errorResponse('Account is not active.', 403);
        }

        return $next($request);
    }
}
