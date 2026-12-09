<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Pintu masuk area admin. Akses per halaman dijaga middleware `permission:`
 * (izin fitur dari config/admin-features.php).
 */
class EnsureAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user()?->is_admin) {
            return redirect('/home');
        }

        return $next($request);
    }
}
