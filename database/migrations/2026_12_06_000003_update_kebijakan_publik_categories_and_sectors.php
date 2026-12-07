<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const NEW_SECTORS = [
        [
            'nama' => 'Politik',
            'slug' => 'politik',
            'deskripsi' => 'Kebijakan politik nasional, tata kelola pemerintahan, dan kelembagaan negara.',
            'urutan' => 1,
            'status' => 'terbit',
        ],
        [
            'nama' => 'Hukum',
            'slug' => 'hukum',
            'deskripsi' => 'Regulasi publik, penegakan hukum, dan reformasi sistem peradilan.',
            'urutan' => 2,
            'status' => 'terbit',
        ],
        [
            'nama' => 'Korupsi',
            'slug' => 'korupsi',
            'deskripsi' => 'Pemberantasan korupsi, integritas sektor publik, dan transparansi anggaran.',
            'urutan' => 3,
            'status' => 'terbit',
        ],
        [
            'nama' => 'Ekonomi',
            'slug' => 'ekonomi',
            'deskripsi' => 'Kebijakan fiskal, APBN, moneter, inflasi, dan stabilitas makroekonomi.',
            'urutan' => 4,
            'status' => 'terbit',
        ],
        [
            'nama' => 'Pemilu',
            'slug' => 'pemilu',
            'deskripsi' => 'Tata kelola pemilu, regulasi kepemiluan, dan partisipasi demokrasi.',
            'urutan' => 5,
            'status' => 'terbit',
        ],
        [
            'nama' => 'Pendidikan',
            'slug' => 'pendidikan',
            'deskripsi' => 'Kurikulum, alokasi anggaran pendidikan, riset teknologi, dan pengembangan SDM.',
            'urutan' => 6,
            'status' => 'terbit',
        ],
    ];

    public function up(): void
    {
        $now = now();

        if (Schema::hasTable('isf_policy_sectors')) {
            DB::table('isf_policy_sectors')
                ->whereIn('slug', ['kesehatan', 'pertahanan', 'lingkungan'])
                ->delete();

            foreach (self::NEW_SECTORS as $sector) {
                DB::table('isf_policy_sectors')->updateOrInsert(
                    ['slug' => $sector['slug']],
                    [
                        'nama' => $sector['nama'],
                        'deskripsi' => $sector['deskripsi'],
                        'urutan' => $sector['urutan'],
                        'status' => $sector['status'],
                        'updated_at' => $now,
                        'created_at' => $now,
                    ]
                );
            }
        }

        // Hapus subkategori lama Kebijakan Publik di isf_categories agar tidak menimpa 6 kategori baru
        if (Schema::hasTable('isf_categories')) {
            $kebijakanId = DB::table('isf_categories')->where('slug', 'kebijakan')->value('id');
            if ($kebijakanId) {
                DB::table('isf_categories')
                    ->where('parent_id', $kebijakanId)
                    ->whereIn('slug', ['ekonomi', 'kesehatan', 'pendidikan', 'pertahanan', 'lingkungan'])
                    ->delete();
            }
        }

        $sectorMapping = [
            'kesehatan' => 'ekonomi',
            'pertahanan' => 'politik',
            'lingkungan' => 'ekonomi',
        ];

        if (Schema::hasTable('isf_articles')) {
            foreach ($sectorMapping as $old => $new) {
                DB::table('isf_articles')
                    ->whereIn('category', ['kebijakan', 'ekonomi'])
                    ->where('subcategory', $old)
                    ->update(['subcategory' => $new]);
            }
        }

        foreach (['isf_policy_briefs', 'isf_policy_trackers', 'isf_charts'] as $table) {
            if (Schema::hasTable($table) && Schema::hasColumn($table, 'sector')) {
                foreach ($sectorMapping as $old => $new) {
                    DB::table($table)->where('sector', $old)->update(['sector' => $new]);
                }
            }
        }
    }

    public function down(): void
    {
        $now = now();

        if (Schema::hasTable('isf_policy_sectors')) {
            DB::table('isf_policy_sectors')
                ->whereIn('slug', ['politik', 'hukum', 'korupsi', 'pemilu'])
                ->delete();

            $legacySectors = [
                ['nama' => 'Ekonomi & Fiskal', 'slug' => 'ekonomi', 'deskripsi' => 'Kebijakan fiskal, moneter, APBN, dan stabilitas makroekonomi.', 'urutan' => 1],
                ['nama' => 'Kesehatan Masyarakat', 'slug' => 'kesehatan', 'deskripsi' => 'Transformasi sistem kesehatan nasional, BPJS, dan obat.', 'urutan' => 2],
                ['nama' => 'Pendidikan & Riset', 'slug' => 'pendidikan', 'deskripsi' => 'Reformasi kurikulum, pendidikan tinggi, dan riset inovasi.', 'urutan' => 3],
                ['nama' => 'Pertahanan & Keamanan', 'slug' => 'pertahanan', 'deskripsi' => 'Modernisasi alutsista, ketahanan siber, dan diplomasi.', 'urutan' => 4],
                ['nama' => 'Lingkungan & Energi', 'slug' => 'lingkungan', 'deskripsi' => 'Transisi energi terbarukan, dekarbonisasi, dan kehutanan.', 'urutan' => 5],
            ];
            foreach ($legacySectors as $sector) {
                DB::table('isf_policy_sectors')->updateOrInsert(
                    ['slug' => $sector['slug']],
                    [
                        'nama' => $sector['nama'],
                        'deskripsi' => $sector['deskripsi'],
                        'urutan' => $sector['urutan'],
                        'status' => 'terbit',
                        'updated_at' => $now,
                        'created_at' => $now,
                    ]
                );
            }
        }
    }
};
