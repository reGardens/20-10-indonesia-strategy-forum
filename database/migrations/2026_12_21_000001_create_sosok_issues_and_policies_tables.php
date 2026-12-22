<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('isf_sosok_issues')) {
            Schema::create('isf_sosok_issues', function (Blueprint $table) {
                $table->id();
                $table->string('nama', 150);
                $table->string('slug', 150)->unique();
                $table->text('deskripsi')->nullable();
                $table->integer('urutan')->default(0);
                $table->string('status', 20)->default('terbit')->index();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('isf_tokoh_issue')) {
            Schema::create('isf_tokoh_issue', function (Blueprint $table) {
                $table->id();
                $table->foreignId('tokoh_id')->constrained('isf_tokohs')->cascadeOnDelete();
                $table->foreignId('issue_id')->constrained('isf_sosok_issues')->cascadeOnDelete();
                $table->timestamps();

                $table->unique(['tokoh_id', 'issue_id']);
            });
        }

        if (! Schema::hasTable('isf_sosok_policies')) {
            Schema::create('isf_sosok_policies', function (Blueprint $table) {
                $table->id();
                $table->string('nama', 255);
                $table->string('slug', 255)->unique();
                $table->text('deskripsi')->nullable();
                $table->integer('urutan')->default(0);
                $table->string('status', 20)->default('terbit')->index();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('isf_tokoh_policy')) {
            Schema::create('isf_tokoh_policy', function (Blueprint $table) {
                $table->id();
                $table->foreignId('tokoh_id')->constrained('isf_tokohs')->cascadeOnDelete();
                $table->foreignId('policy_id')->constrained('isf_sosok_policies')->cascadeOnDelete();
                $table->timestamps();

                $table->unique(['tokoh_id', 'policy_id']);
            });
        }

        $defaults = [
            ['nama' => 'Politik', 'slug' => 'politik', 'deskripsi' => 'Dinamika politik, parlemen, pemilu, dan koalisi nasional.', 'urutan' => 1],
            ['nama' => 'Hukum', 'slug' => 'hukum', 'deskripsi' => 'Penegakan hukum, peradilan, dan regulasi perundang-undangan.', 'urutan' => 2],
            ['nama' => 'Ekonomi', 'slug' => 'ekonomi', 'deskripsi' => 'Makroekonomi, fiskal, investasi, industri, dan perdagangan.', 'urutan' => 3],
            ['nama' => 'Kebijakan', 'slug' => 'kebijakan', 'deskripsi' => 'Kebijakan publik strategis dan tata kelola pemerintahan.', 'urutan' => 4],
            ['nama' => 'Pertahanan', 'slug' => 'pertahanan', 'deskripsi' => 'Pertahanan negara, alutsista, dan geopolitik kawasan.', 'urutan' => 5],
            ['nama' => 'Sosial', 'slug' => 'sosial', 'deskripsi' => 'Kesejahteraan sosial, ketenagakerjaan, dan kesehatan masyarakat.', 'urutan' => 6],
            ['nama' => 'Energi', 'slug' => 'energi', 'deskripsi' => 'Ketahanan energi, migas, dan transisi energi terbarukan.', 'urutan' => 7],
            ['nama' => 'Pendidikan', 'slug' => 'pendidikan', 'deskripsi' => 'Sistem pendidikan nasional, riset, dan pengembangan SDM.', 'urutan' => 8],
            ['nama' => 'Keamanan', 'slug' => 'keamanan', 'deskripsi' => 'Keamanan nasional, siber, ketertiban umum, dan intelijen.', 'urutan' => 9],
            ['nama' => 'Digital', 'slug' => 'digital', 'deskripsi' => 'Transformasi digital, ekonomi digital, AI, dan perlindungan data.', 'urutan' => 10],
        ];

        $now = now();
        foreach ($defaults as $item) {
            if (! DB::table('isf_sosok_issues')->where('slug', $item['slug'])->exists()) {
                DB::table('isf_sosok_issues')->insert([
                    'nama' => $item['nama'],
                    'slug' => $item['slug'],
                    'deskripsi' => $item['deskripsi'],
                    'urutan' => $item['urutan'],
                    'status' => 'terbit',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }

        // Backfill pivot isf_tokoh_issue from existing JSON isf_tokohs.issues without altering existing data.
        if (Schema::hasTable('isf_tokohs')) {
            $issueIdBySlug = DB::table('isf_sosok_issues')->pluck('id', 'slug')->all();
            $tokohs = DB::table('isf_tokohs')->select(['id', 'issues'])->get();
            foreach ($tokohs as $row) {
                $slugs = is_string($row->issues) ? json_decode($row->issues, true) : $row->issues;
                if (! is_array($slugs)) {
                    continue;
                }
                foreach (array_slice(array_values(array_unique($slugs)), 0, 3) as $slug) {
                    $clean = strtolower(trim((string) $slug));
                    $issueId = $issueIdBySlug[$clean] ?? null;
                    if ($issueId) {
                        DB::table('isf_tokoh_issue')->insertOrIgnore([
                            'tokoh_id' => $row->id,
                            'issue_id' => $issueId,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ]);
                    }
                }
            }
        }

        $this->grantAclFeatureFrom('tokoh', 'isu_sosok');
        $this->grantAclFeatureFrom('tokoh', 'kebijakan_sosok');
    }

    public function down(): void
    {
        $this->removeAclFeature('kebijakan_sosok');
        $this->removeAclFeature('isu_sosok');

        Schema::dropIfExists('isf_tokoh_policy');
        Schema::dropIfExists('isf_sosok_policies');
        Schema::dropIfExists('isf_tokoh_issue');
        Schema::dropIfExists('isf_sosok_issues');
    }

    private function grantAclFeatureFrom(string $sourceFeature, string $newFeature): void
    {
        if (Schema::hasTable('roles') && Schema::hasColumn('roles', 'active_features')) {
            $roles = DB::table('roles')->get();
            foreach ($roles as $role) {
                $update = [];
                foreach ([['active_features', 'active_crud_permissions'], ['default_features', 'default_crud_permissions']] as [$featCol, $crudCol]) {
                    if (! Schema::hasColumn('roles', $featCol)) {
                        continue;
                    }
                    $raw = $role->{$featCol} ?? null;
                    if ($raw === null) {
                        continue;
                    }
                    $features = is_string($raw) ? json_decode($raw, true) : $raw;
                    if (! is_array($features) || ($role->name ?? '') === 'member') {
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
