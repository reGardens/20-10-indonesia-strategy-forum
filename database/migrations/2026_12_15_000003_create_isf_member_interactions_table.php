<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('isf_member_interactions')) {
            Schema::create('isf_member_interactions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->string('item_type', 32); // artikel | sosok | survei
                $table->unsignedBigInteger('item_id');
                $table->string('action_type', 16); // save | like
                $table->timestamps();

                $table->unique(
                    ['user_id', 'item_type', 'item_id', 'action_type'],
                    'isf_mi_user_item_action_unique'
                );
                $table->index(
                    ['item_type', 'item_id', 'action_type'],
                    'isf_mi_item_action_idx'
                );
                $table->index(['user_id', 'created_at'], 'isf_mi_user_created_idx');
            });
        }

        $this->syncAclFeature('tokoh', 'simpan_suka');
    }

    public function down(): void
    {
        $this->removeAclFeature('simpan_suka');
        Schema::dropIfExists('isf_member_interactions');
    }

    private function syncAclFeature(string $sourceFeature, string $newFeature): void
    {
        if (Schema::hasTable('roles') && Schema::hasColumn('roles', 'active_features')) {
            $roles = DB::table('roles')->get();
            foreach ($roles as $role) {
                $update = [];

                foreach (['active_features' => 'active_crud_permissions', 'default_features' => 'default_crud_permissions'] as $featCol => $crudCol) {
                    if (! Schema::hasColumn('roles', $featCol)) {
                        continue;
                    }
                    $raw = $role->{$featCol} ?? null;
                    if ($raw === null) {
                        continue;
                    }
                    $features = is_string($raw) ? json_decode($raw, true) : $raw;
                    if (! is_array($features)) {
                        continue;
                    }
                    if (in_array($sourceFeature, $features, true) && ! in_array($newFeature, $features, true)) {
                        $features[] = $newFeature;
                        $update[$featCol] = json_encode(array_values($features));

                        if (Schema::hasColumn('roles', $crudCol)) {
                            $rawCrud = $role->{$crudCol} ?? null;
                            $crud = is_string($rawCrud) ? json_decode($rawCrud, true) : $rawCrud;
                            if (is_array($crud)) {
                                $crud[$newFeature] = $crud[$sourceFeature] ?? ['create' => true, 'edit' => true, 'delete' => true];
                                $update[$crudCol] = json_encode($crud);
                            }
                        }
                    }
                }

                if (! empty($update)) {
                    DB::table('roles')->where('id', $role->id)->update($update);
                }
            }
        }

        if (Schema::hasTable('users') && Schema::hasColumn('users', 'allowed_features')) {
            $users = DB::table('users')->whereNotNull('allowed_features')->get(['id', 'allowed_features', 'crud_permissions']);
            foreach ($users as $user) {
                $features = is_string($user->allowed_features) ? json_decode($user->allowed_features, true) : $user->allowed_features;
                if (! is_array($features)) {
                    continue;
                }
                if (in_array($sourceFeature, $features, true) && ! in_array($newFeature, $features, true)) {
                    $features[] = $newFeature;
                    $update = ['allowed_features' => json_encode(array_values($features))];

                    if (Schema::hasColumn('users', 'crud_permissions') && $user->crud_permissions !== null) {
                        $crud = is_string($user->crud_permissions) ? json_decode($user->crud_permissions, true) : $user->crud_permissions;
                        if (is_array($crud)) {
                            $crud[$newFeature] = $crud[$sourceFeature] ?? ['create' => true, 'edit' => true, 'delete' => true];
                            $update['crud_permissions'] = json_encode($crud);
                        }
                    }

                    DB::table('users')->where('id', $user->id)->update($update);
                }
            }
        }
    }

    private function removeAclFeature(string $feature): void
    {
        if (Schema::hasTable('roles') && Schema::hasColumn('roles', 'active_features')) {
            $roles = DB::table('roles')->get();
            foreach ($roles as $role) {
                $update = [];
                foreach (['active_features', 'default_features'] as $featCol) {
                    if (! Schema::hasColumn('roles', $featCol) || ($role->{$featCol} ?? null) === null) {
                        continue;
                    }
                    $features = is_string($role->{$featCol}) ? json_decode($role->{$featCol}, true) : $role->{$featCol};
                    if (is_array($features) && in_array($feature, $features, true)) {
                        $update[$featCol] = json_encode(array_values(array_diff($features, [$feature])));
                    }
                }
                if (! empty($update)) {
                    DB::table('roles')->where('id', $role->id)->update($update);
                }
            }
        }

        if (Schema::hasTable('users') && Schema::hasColumn('users', 'allowed_features')) {
            $users = DB::table('users')->whereNotNull('allowed_features')->get(['id', 'allowed_features']);
            foreach ($users as $user) {
                $features = is_string($user->allowed_features) ? json_decode($user->allowed_features, true) : $user->allowed_features;
                if (is_array($features) && in_array($feature, $features, true)) {
                    DB::table('users')->where('id', $user->id)->update([
                        'allowed_features' => json_encode(array_values(array_diff($features, [$feature]))),
                    ]);
                }
            }
        }
    }
};
