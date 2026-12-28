<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\IsfRegisterRequest;
use App\Mail\MemberEmailVerificationMail;
use App\Models\User;
use App\Support\SafeRedirect;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Throwable;

class IsfRegisterController extends Controller
{
    /**
     * Handle an incoming registration request from the public landing page.
     *
     * Default role adalah 'user' (Portal Anggota / halaman umum). Jika registrasi dipicu
     * dari CTA Opini Publik (/opini-publik, /cms/artikel) atau Survei (/survei), berikan role 'member'.
     * Sends cryptographic email verification link to user's inbox (Issue #74).
     * Nomor WhatsApp disimpan belum terverifikasi; verifikasi OTP dilakukan setelah login.
     */
    public function store(IsfRegisterRequest $request): JsonResponse
    {
        try {
            $validated = $request->validated();

            $fullName = trim($validated['first_name'] . ' ' . $validated['last_name']);
            $safeRedirect = SafeRedirect::path($validated['redirect'] ?? null);
            $assignedRole = $this->resolveRegistrationRole($safeRedirect);

            $user = DB::transaction(function () use ($validated, $fullName, $assignedRole) {
                $defaultFeatures = User::defaultFeaturesForRole($assignedRole) ?? User::defaultFeatures($assignedRole);

                $newUser = User::create([
                    'name' => $fullName,
                    'first_name' => $validated['first_name'],
                    'last_name' => $validated['last_name'],
                    'whatsapp' => \App\Support\WhatsAppNumber::normalize($validated['whatsapp']),
                    'age_verified' => true,
                    'email' => strtolower($validated['email']),
                    'password' => Hash::make($validated['password']),
                    'allowed_features' => $defaultFeatures,
                ]);

                app(PermissionRegistrar::class)->forgetCachedPermissions();
                $role = Role::firstOrCreate(['name' => $assignedRole, 'guard_name' => 'web']);
                $newUser->assignRole($role);

                return $newUser;
            });

            // Issue #74: Kirim email verifikasi aktivasi akun bertanda tangan kriptografis (signed URL 24 jam)
            try {
                $routeParams = [
                    'id' => $user->id,
                    'hash' => sha1($user->getEmailForVerification()),
                ];
                if ($safeRedirect) {
                    $routeParams['redirect'] = $safeRedirect;
                }

                $verificationUrl = URL::temporarySignedRoute(
                    'isf.verification.verify',
                    now()->addHours(24),
                    $routeParams
                );

                Mail::to($user->email)->send(new MemberEmailVerificationMail($user, $verificationUrl));
            } catch (Throwable $mailErr) {
                Log::error('Registration verification email failure: ' . $mailErr->getMessage(), [
                    'user_id' => $user->id,
                    'email' => $user->email,
                ]);
            }

            return response()->json([
                'success' => true,
                'message' => 'Pendaftaran anggota berhasil! Tautan verifikasi telah dikirimkan ke email Anda. Silakan buka kotak masuk atau spam email Anda untuk mengaktifkan akun.',
                'user' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'email_verified' => false,
                ],
            ], 201);
        } catch (Throwable $e) {
            Log::error('Registration exception: ' . $e->getMessage(), [
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Terjadi kendala saat pendaftaran. Silakan coba lagi beberapa saat.',
            ], 500);
        }
    }

    /**
     * Tentukan role awal berdasar asal CTA registrasi yang aman; selain Opini Publik & Survei menjadi 'user'.
     */
    private function resolveRegistrationRole(?string $safeRedirect): string
    {
        if ($safeRedirect === null) {
            return 'user';
        }

        $path = parse_url($safeRedirect, PHP_URL_PATH);
        if (! is_string($path) || $path === '') {
            return 'user';
        }

        $normalized = '/' . trim($path, '/');

        if (
            $normalized === '/survei'
            || str_starts_with($normalized, '/survei/')
            || $normalized === '/opini-publik'
            || str_starts_with($normalized, '/opini-publik/')
            || $normalized === '/cms/artikel'
            || str_starts_with($normalized, '/cms/artikel/')
        ) {
            return 'member';
        }

        return 'user';
    }
}
