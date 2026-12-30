<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Members must accept the current Terms and Privacy notice before using the
 * app. Admins are exempt because they do not have a member profile.
 */
class EnsureConsent
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null || $user->hasAcceptedConsent()) {
            return $next($request);
        }

        if ($request->routeIs('consent.*', 'legal.*', 'logout', 'verification.*')) {
            return $next($request);
        }

        return redirect()->guest(route('consent.show'));
    }
}
