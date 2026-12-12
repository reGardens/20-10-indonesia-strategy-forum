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
    ];

    /**
     * Role yang bisa dipilih di Kelola Pengguna (Issue #42: user → member, tambah admin).
     * Semua role selain super-admin aksesnya mengikuti ACL fitur.
     */
    public const ASSIGNABLE_ROLES = ['super-admin', 'admin', 'member'];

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
        'age_verified',
        'email',
        'email_verified_at',
        'password',
        'allowed_features',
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
            'age_verified' => 'boolean',
            'whatsapp_verified_at' => 'datetime',
        ];
    }

    /**
     * Features granted when no custom ACL is stored for a specific role.
     * Member defaults to ['artikel']; staff roles default to all ISF_FEATURES; null/unknown role is fail-closed ([]).
     *
     * @return list<string>
     */
    public static function defaultFeatures(?string $roleName = null): array
    {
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
     * Artikel yang ditulis oleh user ini.
     */
    public function articles(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(\App\Models\Isf\Article::class, 'user_id');
    }
}
