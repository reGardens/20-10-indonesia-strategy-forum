<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const NEW_CATEGORIES = [
        [
            'nama' => 'Politisi',
            'slug' => 'politisi',
            'deskripsi' => 'Aktor politik, pimpinan dan anggota parlemen, kepala daerah, serta pejabat partai politik.',
            'urutan' => 1,
            'status' => 'terbit',
        ],
        [
            'nama' => 'Akademisi',
            'slug' => 'akademisi',
            'deskripsi' => 'Guru besar, dosen, peneliti universitas, dan ilmuwan kebijakan strategis.',
            'urutan' => 2,
            'status' => 'terbit',
        ],
        [
            'nama' => 'Pengamat',
            'slug' => 'pengamat',
            'deskripsi' => 'Analis politik, ekonomi, hukum, pertahanan, dan pengamat kebijakan publik independen.',
            'urutan' => 3,
            'status' => 'terbit',
        ],
        [
            'nama' => 'Aktivis',
            'slug' => 'aktivis',
            'deskripsi' => 'Pegiat masyarakat sipil, advokasi hak publik, lingkungan, antikorupsi, dan reformasi sosial.',
            'urutan' => 4,
            'status' => 'terbit',
        ],
        [
            'nama' => 'Tokoh Masyarakat',
            'slug' => 'tokoh-masyarakat',
            'deskripsi' => 'Pemuka masyarakat, tokoh agama, budayawan, dan figur publik berpengaruh di tingkat nasional maupun daerah.',
            'urutan' => 5,
            'status' => 'terbit',
        ],
    ];

    public function up(): void
    {
        $allowedSlugs = array_column(self::NEW_CATEGORIES, 'slug');

        if (Schema::hasTable('isf_tokohs') && Schema::hasColumn('isf_tokohs', 'role_category')) {
            DB::table('isf_tokohs')
                ->where(function ($query) use ($allowedSlugs) {
                    $query->whereNull('role_category')
                        ->orWhere('role_category', '')
                        ->orWhereNotIn('role_category', $allowedSlugs);
                })
                ->update(['role_category' => 'politisi']);

            Schema::table('isf_tokohs', function (Blueprint $table) {
                $table->string('role_category', 50)->default('politisi')->change();
            });
        }

        if (Schema::hasTable('isf_kategori_lembagas')) {
            DB::table('isf_kategori_lembagas')
                ->whereIn('slug', ['legislatif', 'eksekutif', 'pakar', 'yudikatif', 'militer', 'pengusaha'])
                ->delete();

            $now = now();
            foreach (self::NEW_CATEGORIES as $item) {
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
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('isf_tokohs') && Schema::hasColumn('isf_tokohs', 'role_category')) {
            Schema::table('isf_tokohs', function (Blueprint $table) {
                $table->string('role_category', 50)->default('legislatif')->change();
            });
        }

        if (Schema::hasTable('isf_kategori_lembagas')) {
            DB::table('isf_kategori_lembagas')
                ->whereIn('slug', array_column(self::NEW_CATEGORIES, 'slug'))
                ->delete();

            $now = now();
            foreach ([
                ['nama' => 'Legislatif', 'slug' => 'legislatif', 'deskripsi' => 'Lembaga perwakilan rakyat dan pembentuk undang-undang (DPR RI, DPD RI, MPR RI).', 'urutan' => 1],
                ['nama' => 'Eksekutif', 'slug' => 'eksekutif', 'deskripsi' => 'Pemerintah dan pelaksana undang-undang (Presiden, Wakil Presiden, Kabinet Kementerian, Lembaga Pemerintah).', 'urutan' => 2],
                ['nama' => 'Pakar & Akademisi', 'slug' => 'pakar', 'deskripsi' => 'Cendekiawan, analis independen, akademisi perguruan tinggi, peneliti, dan dewan pakar strategis.', 'urutan' => 3],
            ] as $item) {
                DB::table('isf_kategori_lembagas')->updateOrInsert(
                    ['slug' => $item['slug']],
                    [
                        'nama' => $item['nama'],
                        'deskripsi' => $item['deskripsi'],
                        'urutan' => $item['urutan'],
                        'status' => 'terbit',
                        'updated_at' => $now,
                        'created_at' => $now,
                    ]
                );
            }
        }
    }
};
