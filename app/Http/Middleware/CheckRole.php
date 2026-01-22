<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Illuminate\Support\Facades\Auth;

class CheckRole
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next, ...$roles): Response
    {
        // 1. Cek apakah user sudah Login
        if (!Auth::check()) {
            return redirect()->route('login');
        }

        $user = Auth::user();

        // 2. Cek apakah Akun Aktif (Fitur Ban User)
        // Jika is_active = 0 (false), paksa logout
        if (!$user->is_active) {
            Auth::logout();
            return redirect()->route('login')->with('error', 'Akun Anda telah dinonaktifkan oleh Administrator.');
        }

        // 3. SUPERADMIN PASS (Jalur Khusus)
        // Jika user adalah superadmin, izinkan akses ke MANA SAJA tanpa syarat
        if ($user->role === 'superadmin') {
            return $next($request);
        }

        // 4. Cek Role Sesuai Izin Route
        // Contoh: middleware('role:admin,operator') -> $roles = ['admin', 'operator']
        // Apakah role user saat ini ada di dalam daftar yang diizinkan?
        if (in_array($user->role, $roles)) {
            return $next($request);
        }

        // 5. Jika Tidak Lolos Semuanya -> TENDANG KELUAR (Error 403)
        abort(403, 'AKSES DITOLAK: Anda tidak memiliki izin untuk mengakses halaman ini.');
    }
}