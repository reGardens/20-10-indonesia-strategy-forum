<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\WhatsAppNumber;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Permission\Models\Role;

class UserController extends Controller
{
    /** Role yang boleh dipilih melalui form Tambah/Edit Pengguna (super-admin dikecualikan). */
    private const FORM_ROLES = ['admin', 'member', 'user'];

    /**
     * Aturan validasi bersama untuk atribut avatar_url pengguna (CMS Tambah/Edit).
     */
    private function avatarUrlRules(): array
    {
        return [
            'nullable',
            'string',
            'max:1000',
            fn (string $attr, mixed $value, \Closure $fail) => ($value === null || trim((string) $value) === '' || preg_match('#^(https?://|/storage/|/images/)#i', trim((string) $value)))
                || $fail('URL foto profil harus berupa path unggahan lokal atau URL http(s) yang valid.'),
        ];
    }

    private function normalizeAvatarUrl(?string $value): ?string
    {
        $trimmed = trim((string) ($value ?? ''));

        return $trimmed !== '' ? $trimmed : null;
    }
    private function isSuperAdminRecord(User $user): bool
    {
        return $user->email === 'superadmin@gmail.com' || $user->hasRole('super-admin');
    }

    /**
     * Display a paginated list of users.
     */
    public function index(Request $request): Response
    {
        $perPage = (int) $request->query('per_page', 20);
        if ($perPage < 1 || $perPage > 100) {
            $perPage = 20;
        }

        $users = User::with('roles')
            ->latest()
            ->paginate($perPage)
            ->withQueryString();

        return Inertia::render('Cms/Users/Index', [
            'users' => $users,
            'canEditSuperAdmin' => $request->user()?->hasRole('super-admin') ?? false,
        ]);
    }

    /**
     * Show the form for creating a new user.
     */
    public function create(): Response
    {
        $roles = Role::whereIn('name', self::FORM_ROLES)
            ->where('guard_name', 'web')
            ->get();

        return Inertia::render('Cms/Users/Create', [
            'roles' => $roles,
        ]);
    }

    /**
     * Store a newly created user in the database.
     */
    public function store(Request $request)
    {
        $passwordRules = [
            'required',
            'string',
            'min:8',
            'regex:/^(?=.*[a-zA-Z])(?=.*\d)/',
        ];
        if ($request->has('password_confirmation')) {
            $passwordRules[] = 'confirmed';
        }

        $validated = $request->validate([
            'name' => ['nullable', 'string', 'min:2'],
            'first_name' => ['required_without:name', 'nullable', 'string', 'max:100'],
            'last_name' => ['nullable', 'string', 'max:100'],
            'whatsapp' => ['nullable', 'string', 'max:25', fn (string $attr, mixed $value, \Closure $fail) => ($value === null || $value === '' || WhatsAppNumber::isValid($value)) || $fail('Gunakan nomor seluler Indonesia aktif, contoh 0812xxxxxxxx.')],
            'avatar_url' => $this->avatarUrlRules(),
            'email' => ['required', 'email', 'unique:users,email'],
            'password' => $passwordRules,
            'role' => ['required', 'string', Rule::in(self::FORM_ROLES)],
        ], [
            'first_name.required_without' => 'Nama depan wajib diisi.',
            'email.unique' => 'Email sudah digunakan',
            'password.regex' => 'Password harus mengandung huruf dan angka',
            'password.confirmed' => 'Verifikasi password tidak cocok.',
        ]);

        $name = trim(($validated['first_name'] ?? '') . ' ' . ($validated['last_name'] ?? ''));
        if ($name === '') {
            $name = trim((string) ($validated['name'] ?? ''));
        }
        if ($name === '') {
            $name = $validated['email'];
        }

        $defaultRoleFeatures = User::defaultFeaturesForRole($validated['role']);
        $defaultCrud = User::defaultCrudPermissionsForRole($validated['role']);

        $user = User::create([
            'name' => $name,
            'first_name' => $validated['first_name'] ?? null,
            'last_name' => $validated['last_name'] ?? null,
            'whatsapp' => WhatsAppNumber::normalize($validated['whatsapp'] ?? null),
            'avatar_url' => $this->normalizeAvatarUrl($validated['avatar_url'] ?? null),
            'email' => strtolower(trim($validated['email'])),
            'password' => Hash::make($validated['password']),
            'allowed_features' => $defaultRoleFeatures,
            'crud_permissions' => $defaultCrud,
        ]);

        $user->assignRole($validated['role']);

        return redirect()->route('cms.users.index')
            ->with('success', 'Pengguna berhasil dibuat.');
    }

    /**
     * Show the form for editing a user.
     */
    public function edit(Request $request, User $user)
    {
        $isSuperAdminTarget = $this->isSuperAdminRecord($user);
        if ($isSuperAdminTarget && ! ($request->user()?->hasRole('super-admin') ?? false)) {
            return redirect()->route('cms.users.index')
                ->with('error', 'Super Admin tidak dapat diubah.');
        }

        $user->load('roles');
        $roles = Role::whereIn('name', self::FORM_ROLES)
            ->where('guard_name', 'web')
            ->get();

        return Inertia::render('Cms/Users/Edit', [
            'user' => $user,
            'roles' => $roles,
            'isSuperAdminTarget' => $isSuperAdminTarget,
        ]);
    }

    /**
     * Update the specified user in the database.
     */
    public function update(Request $request, User $user)
    {
        if ($this->isSuperAdminRecord($user)) {
            if (! ($request->user()?->hasRole('super-admin') ?? false)) {
                return redirect()->route('cms.users.index')
                    ->with('error', 'Super Admin tidak dapat diubah.');
            }

            $passwordRules = [
                'nullable',
                'string',
                'min:8',
                'regex:/^(?=.*[a-zA-Z])(?=.*\d)/',
            ];
            if ($request->filled('password') && $request->has('password_confirmation')) {
                $passwordRules[] = 'confirmed';
            }

            $validated = $request->validate([
                'password' => $passwordRules,
            ], [
                'password.regex' => 'Password harus mengandung huruf dan angka',
                'password.confirmed' => 'Verifikasi password tidak cocok.',
            ]);

            if (! empty($validated['password'])) {
                $user->update([
                    'password' => Hash::make($validated['password']),
                ]);
            }

            return redirect()->route('cms.users.index')
                ->with('success', 'Password Super Admin berhasil diperbarui.');
        }

        $passwordRules = [
            'nullable',
            'string',
            'min:8',
            'regex:/^(?=.*[a-zA-Z])(?=.*\d)/',
        ];
        if ($request->filled('password') && $request->has('password_confirmation')) {
            $passwordRules[] = 'confirmed';
        }

        $validated = $request->validate([
            'name' => ['nullable', 'string', 'min:2'],
            'first_name' => ['required_without:name', 'nullable', 'string', 'max:100'],
            'last_name' => ['nullable', 'string', 'max:100'],
            'whatsapp' => ['nullable', 'string', 'max:25', fn (string $attr, mixed $value, \Closure $fail) => ($value === null || $value === '' || WhatsAppNumber::isValid($value)) || $fail('Gunakan nomor seluler Indonesia aktif, contoh 0812xxxxxxxx.')],
            'avatar_url' => $this->avatarUrlRules(),
            'email' => ['required', 'email', Rule::unique('users', 'email')->ignore($user->id)],
            'password' => $passwordRules,
            'role' => ['required', 'string', Rule::in(self::FORM_ROLES)],
        ], [
            'first_name.required_without' => 'Nama depan wajib diisi.',
            'email.unique' => 'Email sudah digunakan',
            'password.regex' => 'Password harus mengandung huruf dan angka',
            'password.confirmed' => 'Verifikasi password tidak cocok.',
        ]);

        $name = '';
        if (array_key_exists('first_name', $validated) || array_key_exists('last_name', $validated)) {
            $name = trim(($validated['first_name'] ?? '') . ' ' . ($validated['last_name'] ?? ''));
        }
        if ($name === '') {
            $name = trim((string) ($validated['name'] ?? ''));
        }
        if ($name === '') {
            $name = $user->name ?: $validated['email'];
        }

        $updateData = [
            'name' => $name,
            'first_name' => $validated['first_name'] ?? $user->first_name,
            'last_name' => $validated['last_name'] ?? $user->last_name,
            'email' => strtolower(trim($validated['email'])),
        ];
        if (array_key_exists('avatar_url', $validated)) {
            $updateData['avatar_url'] = $this->normalizeAvatarUrl($validated['avatar_url']);
        }
        $user->update($updateData);

        // Nomor diubah admin → status verifikasi direset (member memverifikasi ulang via OTP).
        $newWhatsapp = WhatsAppNumber::normalize($validated['whatsapp'] ?? null);
        if ($newWhatsapp !== $user->whatsapp) {
            $user->forceFill(['whatsapp' => $newWhatsapp, 'whatsapp_verified_at' => null])->save();
        }

        if (! empty($validated['password'])) {
            $user->update([
                'password' => Hash::make($validated['password']),
            ]);
        }

        $user->syncRoles([$validated['role']]);

        return redirect()->route('cms.users.index')
            ->with('success', 'Pengguna berhasil diperbarui.');
    }

    /**
     * Soft delete the specified user.
     */
    public function destroy(User $user)
    {
        if ($user->email === 'superadmin@gmail.com' || $user->hasRole('super-admin')) {
            return redirect()->route('cms.users.index')
                ->with('error', 'Super Admin tidak dapat dihapus.');
        }

        $user->delete();

        return redirect()->route('cms.users.index')
            ->with('success', 'Pengguna berhasil dihapus.');
    }

    /**
     * Batch delete selected non-super-admin users.
     */
    public function batch(Request $request)
    {
        $validated = $request->validate([
            'action' => ['required', 'string', 'in:delete'],
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'exists:users,id'],
        ]);

        $currentUserId = $request->user()?->id;
        $users = User::with('roles')->whereIn('id', $validated['ids'])->get();

        $deletable = $users->filter(function (User $u) use ($currentUserId) {
            if ($u->id === $currentUserId) {
                return false;
            }
            if ($u->email === 'superadmin@gmail.com' || $u->hasRole('super-admin')) {
                return false;
            }

            return true;
        });

        if ($deletable->isEmpty()) {
            return response()->json([
                'message' => 'Tidak ada pengguna yang dapat dihapus (Super Admin dan akun sendiri dilindungi).',
            ], 422);
        }

        $count = $deletable->count();
        foreach ($deletable as $u) {
            $u->delete();
        }

        return response()->json([
            'message' => "{$count} pengguna berhasil dihapus.",
            'affected' => $count,
        ]);
    }
}
