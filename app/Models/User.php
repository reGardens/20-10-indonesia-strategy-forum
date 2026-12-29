<?php

namespace App\Models;

use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use NotificationChannels\WebPush\HasPushSubscriptions;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable implements MustVerifyEmail
{
    use HasFactory, HasRoles, HasPushSubscriptions, Notifiable, SoftDeletes;

    /**
     * ISF CMS feature keys (one per content module). Used by the ACL page,
     * the `feature:<key>` middleware and the CMS sidebar.
     */
    public const ISF_FEATURES = [
        'banner',
        'artikel',
        'infografik',
        'tokoh',
        'kategori_sosok',
        'isu_sosok',
        'kebijakan_sosok',
        'data_grafik',
        'alert',
        'email_briefing',
        'pengaturan_halaman',
        'kategori',
        'kursi_parlemen',
        'glosarium_hukum',
        'timeline_kasus',
        'policy_brief',
        'monitoring_kebijakan',
        'reader_poll',
        'kutipan_publik',
        'surat_pembaca',
        'survei',
        'tags',
        'qris',
        'simpan_suka',
    ];

    public const CRUD_ACTIONS = ['create', 'edit', 'delete'];

    /**
     * Role yang bisa dipilih di Kelola Pengguna (Issue #42: user → member, tambah admin; lalu tambah role user non-CMS).
     * Semua role selain super-admin aksesnya mengikuti ACL fitur.
     */
    public const ASSIGNABLE_ROLES = ['super-admin', 'admin', 'member', 'user'];

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'first_name',
        'last_name',
        'whatsapp',
        'avatar_url',
        'age_verified',
        'is_member',
        'email',
        'email_verified_at',
        'password',
        'allowed_features',
        'crud_permissions',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'allowed_features' => 'array',
            'crud_permissions' => 'array',
            'age_verified' => 'boolean',
            'is_member' => 'boolean',
            'whatsapp_verified_at' => 'datetime',
        ];
    }

    /**
     * Features granted when no custom ACL is stored for a specific role.
     * User defaults to [] (public reader/portal only); member defaults to ['artikel']; staff roles default to all ISF_FEATURES.
     *
     * @return list<string>
     */
    public static function defaultFeatures(?string $roleName = null): array
    {
        if ($roleName === 'user') {
            return [];
        }

        if ($roleName === 'member') {
            return ['artikel'];
        }

        if (in_array($roleName, ['super-admin', 'admin', 'editor'], true)) {
            return self::ISF_FEATURES;
        }

        return [];
    }

    /**
     * Positive staff check (explicit role whitelist instead of negated member role).
     */
    public function isStaff(): bool
    {
        return $this->hasAnyRole(['super-admin', 'admin', 'editor']);
    }

    /**
     * Cek apakah akun hanya berperan sebagai 'user' publik (registrasi umum, tanpa role member/staff).
     */
    public function isOnlyUser(): bool
    {
        return $this->hasRole('user')
            && ! $this->hasAnyRole(['member', 'admin', 'editor', 'super-admin']);
    }

    /**
     * Akun dengan role 'user' murni tidak diizinkan mengisi survei (khusus member/staff).
     */
    public function canFillSurvey(): bool
    {
        return ! $this->isOnlyUser();
    }

    /**
     * Decode a role's stored default_features JSON value into a valid feature list (or null if unset).
     *
     * @return list<string>|null
     */
    public static function decodeRoleFeatures(mixed $raw): ?array
    {
        if (is_null($raw)) {
            return null;
        }

        $decoded = is_string($raw) ? json_decode($raw, true) : $raw;
        if (! is_array($decoded)) {
            return null;
        }

        return array_values(array_intersect($decoded, self::ISF_FEATURES));
    }

    /**
     * Return configured default features for a specific role name, or null if not customized.
     *
     * @return list<string>|null
     */
    public static function defaultFeaturesForRole(string $roleName): ?array
    {
        if ($roleName === 'super-admin') {
            return self::ISF_FEATURES;
        }

        try {
            $raw = \Spatie\Permission\Models\Role::query()
                ->where('name', $roleName)
                ->where('guard_name', 'web')
                ->value('default_features');

            return self::decodeRoleFeatures($raw);
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Return configured default CRUD permissions for a specific role name, or null if unset.
     *
     * @return array<string, array{create: bool, edit: bool, delete: bool}>|null
     */
    public static function defaultCrudPermissionsForRole(string $roleName): ?array
    {
        if ($roleName === 'super-admin') {
            return self::mergeCrudPermissions(self::ISF_FEATURES);
        }

        try {
            $role = \Spatie\Permission\Models\Role::query()
                ->where('name', $roleName)
                ->where('guard_name', 'web')
                ->first(['active_features', 'default_features', 'default_crud_permissions']);

            if (! $role) {
                return null;
            }

            $features = self::decodeRoleFeatures($role->default_features ?? null)
                ?? self::defaultFeatures($roleName);
            $decodedCrud = self::decodeCrudPermissions($role->default_crud_permissions ?? null);

            return empty($decodedCrud) ? null : self::mergeCrudPermissions($features, $decodedCrud);
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Resolve inherited default features from this user's assigned roles.
     *
     * @return list<string>|null
     */
    public function resolveRoleDefaultFeatures(): ?array
    {
        try {
            $roles = $this->relationLoaded('roles') ? $this->roles : $this->roles()->get();
        } catch (\Throwable) {
            return null;
        }

        $hasConfiguredRole = false;
        $merged = [];
        $roleNames = [];

        foreach ($roles as $role) {
            $roleNames[] = $role->name;
            $roleFeatures = self::decodeRoleFeatures($role->active_features ?? null)
                ?? self::decodeRoleFeatures($role->default_features ?? null);
            if (is_array($roleFeatures)) {
                $hasConfiguredRole = true;
                $merged = array_merge($merged, $roleFeatures);
            }
        }

        if ($hasConfiguredRole) {
            return array_values(array_unique($merged));
        }

        if (in_array('user', $roleNames, true) && count($roleNames) === 1) {
            return self::defaultFeatures('user');
        }

        if (in_array('member', $roleNames, true) && count($roleNames) === 1) {
            return self::defaultFeatures('member');
        }

        if (! empty(array_intersect($roleNames, ['super-admin', 'admin', 'editor']))) {
            return self::defaultFeatures('admin');
        }

        return null;
    }

    /**
     * Features this user can use (super-admin always has all of them).
     *
     * @return list<string>
     */
    public function features(): array
    {
        if ($this->hasRole('super-admin')) {
            return self::ISF_FEATURES;
        }

        $features = $this->allowed_features;
        if (is_array($features)) {
            return array_values($features);
        }

        return $this->resolveRoleDefaultFeatures() ?? self::defaultFeatures();
    }

    /**
     * Check if the user has access to a specific feature.
     */
    public function hasFeature(string $feature): bool
    {
        if ($this->hasRole('super-admin')) {
            return true;
        }

        return in_array($feature, $this->features(), true);
    }

    /**
     * Normalize stored CRUD permissions map: ['artikel' => ['create' => true, 'edit' => true, 'delete' => false]].
     *
     * @return array<string, array{create: bool, edit: bool, delete: bool}>
     */
    public static function decodeCrudPermissions(mixed $raw): array
    {
        if (is_null($raw)) {
            return [];
        }

        $decoded = is_string($raw) ? json_decode($raw, true) : $raw;
        if (! is_array($decoded)) {
            return [];
        }

        $out = [];
        foreach ($decoded as $feature => $actions) {
            if (! in_array($feature, self::ISF_FEATURES, true) || ! is_array($actions)) {
                continue;
            }
            $out[$feature] = [
                'create' => array_key_exists('create', $actions) ? (bool) $actions['create'] : true,
                'edit' => array_key_exists('edit', $actions) ? (bool) $actions['edit'] : true,
                'delete' => array_key_exists('delete', $actions) ? (bool) $actions['delete'] : true,
            ];
        }

        return $out;
    }

    /**
     * Build effective CRUD permissions map for a feature list merged with stored overrides.
     *
     * @param list<string> $features
     * @param array<string, array{create: bool, edit: bool, delete: bool}> $overrides
     * @return array<string, array{create: bool, edit: bool, delete: bool}>
     */
    public static function mergeCrudPermissions(array $features, array $overrides = []): array
    {
        $result = [];
        foreach ($features as $feature) {
            if (! in_array($feature, self::ISF_FEATURES, true)) {
                continue;
            }
            $cfg = $overrides[$feature] ?? [];
            $result[$feature] = [
                'create' => array_key_exists('create', $cfg) ? (bool) $cfg['create'] : true,
                'edit' => array_key_exists('edit', $cfg) ? (bool) $cfg['edit'] : true,
                'delete' => array_key_exists('delete', $cfg) ? (bool) $cfg['delete'] : true,
            ];
        }

        return $result;
    }

    /**
     * Effective CRUD permissions map from this user's assigned roles.
     *
     * @return array<string, array{create: bool, edit: bool, delete: bool}>
     */
    public function resolveRoleCrudPermissions(): array
    {
        try {
            $roles = $this->relationLoaded('roles') ? $this->roles : $this->roles()->get();
        } catch (\Throwable) {
            return [];
        }

        $merged = [];
        foreach ($roles as $role) {
            $raw = $role->active_crud_permissions ?? $role->default_crud_permissions ?? null;
            foreach (self::decodeCrudPermissions($raw) as $feature => $actions) {
                if (! isset($merged[$feature])) {
                    $merged[$feature] = $actions;
                } else {
                    foreach (self::CRUD_ACTIONS as $action) {
                        $merged[$feature][$action] = $merged[$feature][$action] || $actions[$action];
                    }
                }
            }
        }

        return $merged;
    }

    /**
     * Resolved per-feature CRUD permissions for this user.
     *
     * @return array<string, array{create: bool, edit: bool, delete: bool}>
     */
    public function featurePermissions(): array
    {
        $enabled = $this->features();
        if ($this->hasRole('super-admin')) {
            return self::mergeCrudPermissions(self::ISF_FEATURES);
        }

        $roleCrud = $this->resolveRoleCrudPermissions();
        $userCrud = self::decodeCrudPermissions($this->crud_permissions ?? null);

        $merged = [];
        foreach ($enabled as $feature) {
            $cfg = $userCrud[$feature] ?? $roleCrud[$feature] ?? [];
            $merged[$feature] = [
                'create' => array_key_exists('create', $cfg) ? (bool) $cfg['create'] : true,
                'edit' => array_key_exists('edit', $cfg) ? (bool) $cfg['edit'] : true,
                'delete' => array_key_exists('delete', $cfg) ? (bool) $cfg['delete'] : true,
            ];
        }

        return $merged;
    }

    /**
     * Check if the user can perform a specific CRUD action ('create' | 'edit' | 'delete') on a feature.
     */
    public function hasFeatureAction(string $feature, string $action): bool
    {
        if (! $this->hasFeature($feature)) {
            return false;
        }
        if ($this->hasRole('super-admin')) {
            return true;
        }
        if (! in_array($action, self::CRUD_ACTIONS, true)) {
            return true;
        }

        return (bool) ($this->featurePermissions()[$feature][$action] ?? true);
    }

    /**
     * Artikel yang ditulis oleh user ini.
     */
    public function articles(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(\App\Models\Isf\Article::class, 'user_id');
    }

    /**
     * Kirim notifikasi email reset kata sandi dengan template bermerek ISF.
     */
    public function sendPasswordResetNotification(#[\SensitiveParameter] $token): void
    {
        $this->notify(new \App\Notifications\IsfResetPasswordNotification($token));
    }
}
