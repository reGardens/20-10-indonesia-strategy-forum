<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Sinkronisasi password akun Super Admin dari environment variable (SUPERADMIN_PASSWORD).
     */
    public function up(): void
    {
        if (! Schema::hasTable('users')) {
            return;
        }

        $password = config('app.superadmin_password') ?: env('SUPERADMIN_PASSWORD');
        if (empty($password)) {
            return;
        }

        $email = config('app.superadmin_email') ?: env('SUPERADMIN_EMAIL', 'superadmin@gmail.com');
        $user = User::withTrashed()->where('email', $email)->first();

        if ($user) {
            $user->forceFill(['password' => Hash::make($password)])->save();
            return;
        }

        if (Schema::hasTable('roles') && Schema::hasTable('model_has_roles')) {
            User::withTrashed()
                ->whereHas('roles', fn ($q) => $q->where('name', 'super-admin'))
                ->get()
                ->each(function (User $superAdmin) use ($password) {
                    $superAdmin->forceFill(['password' => Hash::make($password)])->save();
                });
        }
    }

    public function down(): void
    {
        // Password hash update from environment variable is not reversible.
    }
};
