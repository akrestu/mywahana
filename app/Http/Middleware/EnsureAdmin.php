<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Pemakaian: `admin` (admin modul apa pun) atau `admin:safety`, `admin:hr,system`
 * (admin yang memegang salah satu modul tersebut).
 */
class EnsureAdmin
{
    public function handle(Request $request, Closure $next, string ...$modules): Response
    {
        $user = $request->user();

        if (! $user?->is_admin) {
            return redirect('/home');
        }

        if ($modules !== [] && ! collect($modules)->contains(fn ($m) => $user->hasAdminModule($m))) {
            abort(403, 'Anda tidak memiliki akses ke modul admin ini.');
        }

        return $next($request);
    }
}
