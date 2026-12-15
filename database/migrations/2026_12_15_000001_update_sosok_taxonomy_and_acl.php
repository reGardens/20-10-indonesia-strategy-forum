<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TAXONOMY_CATEGORIES = [
        [
            'nama' => 'Eksekutif & Birokrat',
            'slug' => 'eksekutif-birokrat',
            'deskripsi' => 'Presiden, Wakil Presiden, Menteri, Kepala Lembaga, Kepala Daerah, serta pejabat tinggi birokrasi dan ASN.',
            'urutan' => 1,
            'status' => 'terbit',
        ],
        [
            'nama' => 'Legislatif & Politisi',
            'slug' => 'legislatif-politisi',
            'deskripsi' => 'Pimpinan dan anggota DPR RI, DPD RI, MPR RI, DPRD, serta elite dan pengurus partai politik.',
            'urutan' => 2,
            'status' => 'terbit',
        ],
        [
            'nama' => 'Hukum & Yudikatif',
            'slug' => 'hukum-yudikatif',
            'deskripsi' => 'Hakim Agung/MK, Jaksa, Kepolisian, KPK, advokat, dan aktor utama penegakan hukum serta peradilan.',
            'urutan' => 3,
            'status' => 'terbit',
        ],
        [
            'nama' => 'Akademisi & Pakar',
            'slug' => 'akademisi-pakar',
            'deskripsi' => 'Guru besar, dosen, peneliti universitas, pengamat independen, dan analis kebijakan strategis.',
            'urutan' => 4,
            'status' => 'terbit',
        ],
        [
            'nama' => 'Ekonom & Pelaku Usaha',
            'slug' => 'ekonom-pelaku-usaha',
            'deskripsi' => 'Ekonom, bankir, pimpinan asosiasi bisnis, pemimpin BUMN, dan pelaku usaha strategis nasional.',
            'urutan' => 5,
            'status' => 'terbit',
        ],
        [
            'nama' => 'Aktivis & Masyarakat Sipil',
            'slug' => 'aktivis-masyarakat-sipil',
            'deskripsi' => 'Pegiat NGO, advokasi hak publik, lingkungan, antikorupsi, buruh, dan gerakan masyarakat sipil.',
            'urutan' => 6,
            'status' => 'terbit',
        ],
        [
            'nama' => 'Tokoh Masyarakat & Agama',
            'slug' => 'tokoh-masyarakat-agama',
            'deskripsi' => 'Pemuka agama, ulama, tokoh adat, budayawan, dan figur publik berpengaruh di masyarakat.',
            'urutan' => 7,
            'status' => 'terbit',
        ],
    ];

    private const LEGACY_SLUG_MAP = [
        'eksekutif' => 'eksekutif-birokrat',
        'politisi' => 'legislatif-politisi',
        'legislatif' => 'legislatif-politisi',
        'yudikatif' => 'hukum-yudikatif',
        'hukum' => 'hukum-yudikatif',
        'akademisi' => 'akademisi-pakar',
        'pakar' => 'akademisi-pakar',
        'pengamat' => 'akademisi-pakar',
        'ekonom' => 'ekonom-pelaku-usaha',
        'pengusaha' => 'ekonom-pelaku-usaha',
        'aktivis' => 'aktivis-masyarakat-sipil',
        'tokoh-masyarakat' => 'tokoh-masyarakat-agama',
    ];

    public function up(): void
    {
        $now = now();

        if (Schema::hasTable('isf_kategori_lembagas')) {
            DB::table('isf_kategori_lembagas')
                ->whereIn('slug', array_keys(self::LEGACY_SLUG_MAP))
                ->orWhereIn('slug', ['militer'])
                ->delete();

            foreach (self::TAXONOMY_CATEGORIES as $item) {
                DB::table('isf_kategori_lembagas')->updateOrInsert(
                    ['slug' => $item['slug']],
                    [
                        'nama' => $item['nama'],
                        'deskripsi' => $item['deskripsi'],
                        'urutan' => $item['urutan'],
                        'status' => $item['status'],
                        'updated_at' => $now,
                        'created_at' => $now,
                    ]
                );
            }

            $canonicalSlugs = array_column(self::TAXONOMY_CATEGORIES, 'slug');
            DB::table('isf_kategori_lembagas')
                ->whereNotIn('slug', $canonicalSlugs)
                ->where('urutan', '<', 8)
                ->update(['urutan' => 8]);
        }

        if (Schema::hasTable('isf_tokohs')) {
            $rows = DB::table('isf_tokohs')->get(['id', 'role_category', 'role_categories']);
            foreach ($rows as $row) {
                $rawList = [];
                if (! empty($row->role_categories)) {
                    $decoded = is_string($row->role_categories)
                        ? json_decode($row->role_categories, true)
                        : $row->role_categories;
                    if (is_array($decoded)) {
                        $rawList = $decoded;
                    }
                }
                $rawPrimary = strtolower(trim((string) ($row->role_category ?? '')));
                if ($rawPrimary !== '' && ! in_array($rawPrimary, $rawList, true)) {
                    array_unshift($rawList, $rawPrimary);
                }

                $mapped = [];
                foreach ($rawList as $slug) {
                    $norm = strtolower(trim((string) $slug));
                    if ($norm === '') {
                        continue;
                    }
                    $resolved = self::LEGACY_SLUG_MAP[$norm] ?? $norm;
                    if (! in_array($resolved, $mapped, true)) {
                        $mapped[] = $resolved;
                    }
                    if (count($mapped) >= 2) {
                        break;
                    }
                }

                if (empty($mapped)) {
                    $mapped = ['legislatif-politisi'];
                }

                DB::table('isf_tokohs')
                    ->where('id', $row->id)
                    ->update([
                        'role_category' => $mapped[0],
                        'role_categories' => json_encode($mapped),
                    ]);
            }
        }

        $this->syncAclFeature('tokoh', 'kategori_sosok');
    }

    public function down(): void
    {
        $this->removeAclFeature('kategori_sosok');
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
