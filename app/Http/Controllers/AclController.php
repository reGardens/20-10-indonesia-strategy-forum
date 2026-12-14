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
    public function index(Request $request): Response
    {
        $actor = $request->user();
        $isSuperAdmin = $actor?->hasRole('super-admin') ?? false;

        // Hierarki ACL:
        // - Super Admin dapat mengedit Admin & Member
        // - Admin hanya dapat mengedit role di bawahnya (Member)
        $rolesQuery = Role::where('guard_name', 'web')
            ->where('name', '!=', 'super-admin');

        if (! $isSuperAdmin) {
            $rolesQuery->where('name', '!=', 'admin');
        }

        $roles = $rolesQuery
            ->withCount('users')
            ->orderBy('name', 'asc')
            ->get()
            ->map(function (Role $role) {
                $roleDefault = User::defaultFeatures($role->name);
                $defaultFeatures = User::decodeRoleFeatures($role->default_features ?? null);
                $effectiveDefault = $defaultFeatures ?? $roleDefault;
                $activeFeatures = User::decodeRoleFeatures($role->active_features ?? null) ?? $effectiveDefault;

                $defaultCrud = User::mergeCrudPermissions(
                    $effectiveDefault,
                    User::decodeCrudPermissions($role->default_crud_permissions ?? null)
                );
                $activeCrud = User::mergeCrudPermissions(
                    $activeFeatures,
                    User::decodeCrudPermissions($role->active_crud_permissions ?? ($role->default_crud_permissions ?? null))
                );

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
                    'active_crud_permissions' => $activeCrud,
                    'default_crud_permissions' => $defaultCrud,
                    'is_custom_default' => is_array($defaultFeatures),
                    'is_modified_from_default' => $sortedActive !== $sortedDefault || $activeCrud !== $defaultCrud,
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
        $currentCrud = User::decodeCrudPermissions($role->active_crud_permissions ?? ($role->default_crud_permissions ?? null));

        if (in_array($feature, $current, true)) {
            $updated = array_values(array_diff($current, [$feature]));
            unset($currentCrud[$feature]);
            $status = 'dinonaktifkan';
        } else {
            $updated = array_values(array_unique(array_merge($current, [$feature])));
            $currentCrud[$feature] = $currentCrud[$feature] ?? ['create' => true, 'edit' => true, 'delete' => true];
            $status = 'diaktifkan';
        }

        $mergedCrud = User::mergeCrudPermissions($updated, $currentCrud);
        $this->persistRoleActiveFeatures($role, $updated, $mergedCrud);

        return redirect()->route('cms.acl.index')
            ->with('success', "Fitur \"{$feature}\" berhasil {$status} untuk role {$role->name}.");
    }

    /**
     * Toggle a CRUD action ('create' | 'edit' | 'delete') for an active feature on a Role.
     */
    public function toggleRoleAction(Request $request, Role $role)
    {
        $this->authorizeRoleMutation($request, $role);

        $validated = $request->validate([
            'feature' => ['required', 'string', Rule::in(User::ISF_FEATURES)],
            'action' => ['required', 'string', Rule::in(User::CRUD_ACTIONS)],
        ]);

        $feature = $validated['feature'];
        $action = $validated['action'];

        $current = User::decodeRoleFeatures($role->active_features ?? null)
            ?? User::decodeRoleFeatures($role->default_features ?? null)
            ?? User::defaultFeatures($role->name);

        if (! in_array($feature, $current, true)) {
            return redirect()->route('cms.acl.index')
                ->with('error', 'Aktifkan modul terlebih dahulu sebelum mengatur akses Create/Edit/Delete.');
        }

        $currentCrud = User::mergeCrudPermissions(
            $current,
            User::decodeCrudPermissions($role->active_crud_permissions ?? ($role->default_crud_permissions ?? null))
        );

        $nextValue = ! ((bool) ($currentCrud[$feature][$action] ?? true));
        $currentCrud[$feature][$action] = $nextValue;

        $this->persistRoleActiveFeatures($role, $current, $currentCrud);

        $actionLabel = match ($action) {
            'create' => 'Create',
            'edit' => 'Edit',
            'delete' => 'Delete',
        };
        $status = $nextValue ? 'diaktifkan' : 'dinonaktifkan';

        return redirect()->route('cms.acl.index')
            ->with('success', "Akses {$actionLabel} pada \"{$feature}\" berhasil {$status} untuk role {$role->name}.");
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
            'crud_permissions' => ['nullable', 'array'],
        ]);

        $features = array_values(array_unique($validated['features']));
        $existingDefaultCrud = User::decodeCrudPermissions($role->default_crud_permissions ?? null);
        $incomingCrud = is_array($validated['crud_permissions'] ?? null)
            ? User::decodeCrudPermissions($validated['crud_permissions'])
            : $existingDefaultCrud;
        $mergedCrud = User::mergeCrudPermissions($features, $incomingCrud);

        $role->forceFill([
            'default_features' => json_encode($features),
            'default_crud_permissions' => json_encode($mergedCrud),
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
        $rawDefaultCrud = User::decodeCrudPermissions($role->default_crud_permissions ?? null);
        $targetCrud = User::mergeCrudPermissions($targetFeatures, $rawDefaultCrud);

        $role->forceFill([
            'active_features' => is_array($defaultFeatures) ? json_encode($defaultFeatures) : null,
            'active_crud_permissions' => ! empty($rawDefaultCrud) ? json_encode($targetCrud) : null,
        ])->save();

        User::role($role->name)->each(function (User $u) use ($targetFeatures, $targetCrud) {
            if (! $u->hasRole('super-admin')) {
                $u->update([
                    'allowed_features' => $targetFeatures,
                    'crud_permissions' => $targetCrud,
                ]);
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
     * Persist active_features & active_crud_permissions on the Role row and sync users with that role.
     *
     * @param list<string> $features
     * @param array<string, array{create: bool, edit: bool, delete: bool}>|null $crudPermissions
     */
    private function persistRoleActiveFeatures(Role $role, array $features, ?array $crudPermissions = null): void
    {
        $crud = $crudPermissions ?? User::mergeCrudPermissions(
            $features,
            User::decodeCrudPermissions($role->active_crud_permissions ?? ($role->default_crud_permissions ?? null))
        );

        $role->forceFill([
            'active_features' => json_encode($features),
            'active_crud_permissions' => json_encode($crud),
        ])->save();

        User::role($role->name)->each(function (User $u) use ($features, $crud) {
            if (! $u->hasRole('super-admin')) {
                $u->update([
                    'allowed_features' => $features,
                    'crud_permissions' => $crud,
                ]);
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
