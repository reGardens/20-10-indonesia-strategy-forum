<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('roles', function (Blueprint $table) {
            if (! Schema::hasColumn('roles', 'active_crud_permissions')) {
                $table->json('active_crud_permissions')->nullable()->after('active_features');
            }
            if (! Schema::hasColumn('roles', 'default_crud_permissions')) {
                $table->json('default_crud_permissions')->nullable()->after('default_features');
            }
        });

        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'crud_permissions')) {
                $table->json('crud_permissions')->nullable()->after('allowed_features');
            }
        });
    }

    public function down(): void
    {
        Schema::table('roles', function (Blueprint $table) {
            foreach (['active_crud_permissions', 'default_crud_permissions'] as $col) {
                if (Schema::hasColumn('roles', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::table('users', function (Blueprint $table) {
            if (Schema::hasColumn('users', 'crud_permissions')) {
                $table->dropColumn('crud_permissions');
            }
        });
    }
};
