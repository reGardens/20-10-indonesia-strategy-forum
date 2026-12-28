<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $role = Role::firstOrCreate([
            'name' => 'user',
            'guard_name' => 'web',
        ]);

        // Role 'user' adalah pembaca publik tanpa akses modul CMS apa pun.
        if ($role->wasRecentlyCreated) {
            $role->forceFill([
                'default_features' => [],
                'active_features' => [],
            ])->save();
        }
    }

    public function down(): void
    {
        // Pertahankan role agar data pengguna existing tidak rusak.
    }
};
