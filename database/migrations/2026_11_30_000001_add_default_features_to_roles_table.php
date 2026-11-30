<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * - `default_features`: Default ACL template for newly created/registered users of this role.
     * - `active_features`: Currently active ACL toggled on the role panel (can be reset to `default_features`).
     */
    public function up(): void
    {
        Schema::table('roles', function (Blueprint $table) {
            if (! Schema::hasColumn('roles', 'default_features')) {
                $table->json('default_features')->nullable()->after('guard_name');
            }
            if (! Schema::hasColumn('roles', 'active_features')) {
                $table->json('active_features')->nullable()->after('default_features');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('roles', function (Blueprint $table) {
            $columns = [];
            if (Schema::hasColumn('roles', 'active_features')) {
                $columns[] = 'active_features';
            }
            if (Schema::hasColumn('roles', 'default_features')) {
                $columns[] = 'default_features';
            }
            if ($columns !== []) {
                $table->dropColumn($columns);
            }
        });
    }
};
