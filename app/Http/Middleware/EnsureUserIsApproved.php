<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserIsApproved
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && strtolower($user->status ?? 'active') !== 'active') {
            $message = strtolower($user->status ?? '') === 'pending'
                ? 'Pendaftaran Anda masih menunggu persetujuan administrator.'
                : 'Akun Anda tidak aktif. Hubungi administrator untuk bantuan.';

            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->withErrors(['username' => $message]);
        }

        return $next($request);
    }
}
