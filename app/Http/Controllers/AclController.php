<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Permission\Models\Role;

class AclController extends Controller
{
    /**
     * Show Role-based ACL & Default ACL Role settings (plus legacy users prop for compatibility).
     */
    public function index(): Response
    {
        $roles = Role::where('guard_name', 'web')
            ->where('name', '!=', 'super-admin')
            ->withCount('users')
            ->orderBy('id')
            ->get()
            ->map(function (Role $role) {
                $roleDefault = User::defaultFeatures($role->name);
                $defaultFeatures = User::decodeRoleFeatures($role->default_features ?? null);
                $effectiveDefault = $defaultFeatures ?? $roleDefault;
                $activeFeatures = User::decodeRoleFeatures($role->active_features ?? null) ?? $effectiveDefault;

                $sortedActive = $activeFeatures;
                $sortedDefault = $effectiveDefault;
                sort($sortedActive);
                sort($sortedDefault);

                return [
                    'id' => $role->id,
                    'name' => $role->name,
                    'users_count' => $role->users_count,
                    'active_features' => $activeFeatures,
                    'default_features' => $effectiveDefault,
                    'is_custom_default' => is_array($defaultFeatures),
                    'is_modified_from_default' => $sortedActive !== $sortedDefault,
                ];
            })
            ->values();

        $users = User::withoutRole('super-admin')
            ->with('roles')
            ->latest()
            ->get()
            ->map(function ($u) {
                return [
                    'id' => $u->id,
                    'name' => $u->name,
                    'email' => $u->email,
                    'roles' => $u->getRoleNames()->values(),
                    'allowed_features' => $u->features(),
                ];
            });

        return Inertia::render('Cms/Acl/Index', [
            'roles' => $roles,
            'users' => $users,
        ]);
    }

    /**
     * Toggle a single feature for a Role (updates role active_features & syncs users of that role).
     */
    public function toggleRole(Request $request, Role $role)
    {
        $this->authorizeRoleMutation($request, $role);

        $request->validate([
            'feature' => ['required', 'string', Rule::in(User::ISF_FEATURES)],
        ]);

        $feature = $request->input('feature');
        $current = User::decodeRoleFeatures($role->active_features ?? null)
            ?? User::decodeRoleFeatures($role->default_features ?? null)
            ?? User::defaultFeatures($role->name);

        if (in_array($feature, $current, true)) {
            $updated = array_values(array_diff($current, [$feature]));
            $status = 'dinonaktifkan';
        } else {
            $updated = array_values(array_unique(array_merge($current, [$feature])));
            $status = 'diaktifkan';
        }

        $this->persistRoleActiveFeatures($role, $updated);

        return redirect()->route('cms.acl.index')
            ->with('success', "Fitur \"{$feature}\" berhasil {$status} untuk role {$role->name}.");
    }

    /**
     * Save Default ACL Role configuration (inherited by newly created/registered users of that role).
     */
    public function updateRoleDefaults(Request $request, Role $role)
    {
        $this->authorizeRoleMutation($request, $role);

        $validated = $request->validate([
            'features' => ['present', 'array'],
            'features.*' => ['string', Rule::in(User::ISF_FEATURES)],
        ]);

        $features = array_values(array_unique($validated['features']));

        $role->forceFill([
            'default_features' => json_encode($features),
        ])->save();

        return redirect()->route('cms.acl.index')
            ->with('success', "Default ACL untuk role \"{$role->name}\" berhasil disimpan.");
    }

    /**
     * Reset a Role's active ACL back to its configured Default ACL Role (and sync users of that role).
     */
    public function resetRole(Request $request, Role $role)
    {
        $this->authorizeRoleMutation($request, $role);

        $defaultFeatures = User::decodeRoleFeatures($role->default_features ?? null);
        $targetFeatures = $defaultFeatures ?? User::defaultFeatures($role->name);

        $role->forceFill([
            'active_features' => is_array($defaultFeatures) ? json_encode($defaultFeatures) : null,
        ])->save();

        User::role($role->name)->each(function (User $u) use ($targetFeatures) {
            if (! $u->hasRole('super-admin')) {
                $u->update(['allowed_features' => $targetFeatures]);
            }
        });

        return redirect()->route('cms.acl.index')
            ->with('success', "ACL role \"{$role->name}\" berhasil direset ke Default ACL.");
    }

    /**
     * Toggle a specific feature for a standard user (kept for backward compatibility).
     */
    public function toggle(Request $request, User $user)
    {
        $actor = $request->user();
        if ($user->hasRole('super-admin')) {
            abort(403, 'Hak akses super-admin tidak dapat diubah.');
        }
        if (! $actor || (! $actor->hasRole('super-admin') && ($user->hasRole('admin') || (int) $user->id === (int) $actor->id))) {
            abort(403, 'Hanya Super Admin yang berwenang mengubah ACL akun Admin atau akun sendiri.');
        }

        $request->validate([
            'feature' => ['required', 'string', Rule::in(User::ISF_FEATURES)],
        ]);

        $feature = $request->input('feature');
        $features = $user->features();

        if (in_array($feature, $features, true)) {
            $features = array_values(array_diff($features, [$feature]));
            $status = 'dinonaktifkan';
        } else {
            $features[] = $feature;
            $status = 'diaktifkan';
        }

        $user->update(['allowed_features' => $features]);

        return redirect()->route('cms.acl.index')
            ->with('success', "Fitur \"{$feature}\" berhasil {$status} untuk pengguna {$user->name}.");
    }

    /**
     * Persist active_features on the Role row and sync users with that role.
     *
     * @param list<string> $features
     */
    private function persistRoleActiveFeatures(Role $role, array $features): void
    {
        $role->forceFill([
            'active_features' => json_encode($features),
        ])->save();

        User::role($role->name)->each(function (User $u) use ($features) {
            if (! $u->hasRole('super-admin')) {
                $u->update(['allowed_features' => $features]);
            }
        });
    }

    /**
     * Cegah non-super-admin (termasuk role admin) mengubah ACL role super-admin atau admin.
     */
    private function authorizeRoleMutation(Request $request, Role $role): void
    {
        if ($role->name === 'super-admin') {
            abort(403, 'Hak akses super-admin tidak dapat diubah.');
        }

        if ($role->name === 'admin' && ! $request->user()?->hasRole('super-admin')) {
            abort(403, 'Hanya Super Admin yang berwenang mengubah ACL role Admin.');
        }
    }
}
