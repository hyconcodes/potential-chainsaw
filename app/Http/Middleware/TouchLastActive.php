<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class TouchLastActive
{
    /**
     * Record member activity for the discovery tie-break, at most every five minutes.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user !== null && ($user->last_active_at === null || $user->last_active_at->lt(now()->subMinutes(5)))) {
            User::query()->whereKey($user->getKey())->update(['last_active_at' => now()]);
            $user->setAttribute('last_active_at', now());
        }

        return $next($request);
    }
}
