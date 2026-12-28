<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Support\SafeRedirect;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AuthenticatedSessionController extends Controller
{
    /**
     * Display the login view.
     * Redirect to CMS dashboard for super-admin, or landing page for standard users if already authenticated.
     */
    public function create(): Response|\Illuminate\Http\RedirectResponse
    {
        if (Auth::check()) {
            $user = Auth::user();
            if ($user && method_exists($user, 'hasRole') && $user->hasRole('super-admin')) {
                return redirect('/cms');
            }

            return redirect('/beranda');
        }

        return Inertia::render('Auth/Login');
    }

    /**
     * Handle an incoming authentication request.
     * Validate credentials, attempt login, regenerate session, redirect to appropriate destination.
     */
    public function store(Request $request): \Symfony\Component\HttpFoundation\Response
    {
        $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required'],
        ]);

        $throttleKey = Str::transliterate(Str::lower((string) $request->input('email')) . '|' . $request->ip());

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);

            throw ValidationException::withMessages([
                'email' => "Terlalu banyak percobaan login. Silakan coba lagi dalam {$seconds} detik.",
            ])->status(429);
        }

        if (! Auth::attempt($request->only('email', 'password'), $request->boolean('remember'))) {
            RateLimiter::hit($throttleKey, 60);

            return back()->withErrors([
                'email' => 'Email atau password salah',
            ])->onlyInput('email');
        }

        RateLimiter::clear($throttleKey);

        $request->session()->regenerate();

        // Login dari halaman tokoh (tombol "Login untuk memberi ulasan", juga lewat register) membawa ?redirect=
        // → kembali ke halaman tokoh. Inertia::location: tujuan adalah SPA blade (bukan halaman Inertia).
        if ($target = SafeRedirect::path($request->input('redirect'))) {
            return Inertia::location($target);
        }

        // Login murni dari /login atau /register → arahkan ke Portal Anggota (user) atau CMS sesuai peran
        // Pakai Inertia::location karena /anggota adalah rute SPA blade (bukan komponen Inertia).
        $user = Auth::user();
        if ($user && $user->isOnlyUser()) {
            return Inertia::location(route('isf.anggota.dashboard'));
        }
        if ($user && $user->hasRole('member') && ! $user->hasAnyRole(['admin', 'editor', 'super-admin'])) {
            return redirect()->route('cms.isf.artikel.index');
        }

        return redirect()->route('cms.dashboard');
    }

    /**
     * Destroy an authenticated session (logout).
     * Invalidate session, regenerate token, redirect to login.
     */
    public function destroy(Request $request): \Symfony\Component\HttpFoundation\Response
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();

        $request->session()->regenerateToken();

        if ($request->wantsJson() && ! $request->header('X-Inertia')) {
            return response()->json([
                'success' => true,
                'redirect' => '/login',
            ]);
        }

        return redirect('/login');
    }
}
