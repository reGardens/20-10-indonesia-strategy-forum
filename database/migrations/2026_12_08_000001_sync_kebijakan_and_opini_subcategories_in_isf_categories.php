<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TOPIC_SUBCATEGORIES = [
        [
            'name' => 'Politik',
            'slug' => 'politik',
            'description' => 'Kebijakan politik nasional, tata kelola pemerintahan, dan kelembagaan negara.',
            'order' => 1,
        ],
        [
            'name' => 'Hukum',
            'slug' => 'hukum',
            'description' => 'Regulasi publik, penegakan hukum, dan reformasi sistem peradilan.',
            'order' => 2,
        ],
        [
            'name' => 'Korupsi',
            'slug' => 'korupsi',
            'description' => 'Pemberantasan korupsi, integritas sektor publik, dan transparansi anggaran.',
            'order' => 3,
        ],
        [
            'name' => 'Ekonomi',
            'slug' => 'ekonomi',
            'description' => 'Kebijakan fiskal, APBN, moneter, inflasi, dan stabilitas makroekonomi.',
            'order' => 4,
        ],
        [
            'name' => 'Pemilu',
            'slug' => 'pemilu',
            'description' => 'Tata kelola pemilu, regulasi kepemiluan, dan partisipasi demokrasi.',
            'order' => 5,
        ],
        [
            'name' => 'Pendidikan',
            'slug' => 'pendidikan',
            'description' => 'Kurikulum, alokasi anggaran pendidikan, riset teknologi, dan pengembangan SDM.',
            'order' => 6,
        ],
    ];

    public function up(): void
    {
        if (! Schema::hasTable('isf_categories') || ! Schema::hasColumn('isf_categories', 'parent_id')) {
            return;
        }

        $now = now();

        $parents = [
            'kebijakan' => [
                'name' => 'Kebijakan',
                'description' => 'Perumusan dan implementasi kebijakan publik serta regulasi sektoral.',
                'color' => '#16a34a',
                'order' => 3,
            ],
            'opini' => [
                'name' => 'Opini Publik',
                'description' => 'Wadah pemikiran kritis, pandangan resmi redaksi, dan suara kontribusi publik.',
                'color' => '#8B5CF6',
                'order' => 4,
            ],
        ];

        $parentIds = [];
        foreach ($parents as $slug => $meta) {
            $lookupSlugs = $slug === 'opini' ? ['opini', 'opini-publik'] : [$slug];
            $parentId = DB::table('isf_categories')->whereIn('slug', $lookupSlugs)->value('id');
            if (! $parentId) {
                $parentId = DB::table('isf_categories')->insertGetId([
                    'name' => $meta['name'],
                    'slug' => $slug,
                    'description' => $meta['description'],
                    'color' => $meta['color'],
                    'order' => $meta['order'],
                    'status' => 'terbit',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            } else {
                DB::table('isf_categories')
                    ->where('id', $parentId)
                    ->update([
                        'slug' => $slug,
                        'name' => $meta['name'],
                        'status' => 'terbit',
                        'updated_at' => $now,
                    ]);
            }
            $parentIds[$slug] = $parentId;
        }

        // Hapus subkategori lama Opini Publik (Op-Ed/Editorial/Surat Pembaca) & Kebijakan lama dari tree isf_categories
        DB::table('isf_categories')
            ->where('parent_id', $parentIds['opini'])
            ->whereIn('slug', ['op-ed', 'editorial', 'surat-pembaca'])
            ->delete();
        DB::table('isf_categories')
            ->where('parent_id', $parentIds['kebijakan'])
            ->whereIn('slug', ['kesehatan', 'pertahanan', 'lingkungan'])
            ->delete();

        // Sinkronkan 6 subkategori identik untuk Kebijakan Publik & Opini Publik
        foreach (['kebijakan' => '#16a34a', 'opini' => '#8B5CF6'] as $parentSlug => $color) {
            $parentId = $parentIds[$parentSlug];
            foreach (self::TOPIC_SUBCATEGORIES as $topic) {
                $prefixedSlug = "{$parentSlug}-{$topic['slug']}";
                DB::table('isf_categories')->updateOrInsert(
                    ['slug' => $prefixedSlug],
                    [
                        'parent_id' => $parentId,
                        'name' => $topic['name'],
                        'description' => $topic['description'],
                        'color' => $color,
                        'order' => $topic['order'],
                        'status' => 'terbit',
                        'updated_at' => $now,
                        'created_at' => $now,
                    ]
                );
            }
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('isf_categories')) {
            return;
        }

        $prefixedSlugs = [];
        foreach (['kebijakan', 'opini'] as $prefix) {
            foreach (self::TOPIC_SUBCATEGORIES as $topic) {
                $prefixedSlugs[] = "{$prefix}-{$topic['slug']}";
            }
        }

        DB::table('isf_categories')->whereIn('slug', $prefixedSlugs)->delete();

        $opiniId = DB::table('isf_categories')->where('slug', 'opini')->value('id');
        if ($opiniId) {
            $now = now();
            foreach ([
                ['name' => 'Op-Ed & Analisis Pakar', 'slug' => 'op-ed', 'description' => 'Tulisan gagasan dan analisis mendalam dari akademisi, intelektual, dan pakar independen.', 'order' => 1],
                ['name' => 'Editorial ISF', 'slug' => 'editorial', 'description' => 'Sikap, refleksi, dan pandangan resmi Dewan Redaksi Indonesia Strategy Forum terhadap isu strategis bangsa.', 'order' => 2],
                ['name' => 'Surat Pembaca', 'slug' => 'surat-pembaca', 'description' => 'Kontribusi pemikiran, catatan kritis, tanggapan, dan aspirasi masyarakat dari berbagai penjuru tanah air.', 'order' => 3],
            ] as $legacy) {
                DB::table('isf_categories')->updateOrInsert(
                    ['slug' => $legacy['slug']],
                    [
                        'parent_id' => $opiniId,
                        'name' => $legacy['name'],
                        'description' => $legacy['description'],
                        'color' => '#8B5CF6',
                        'order' => $legacy['order'],
                        'status' => 'terbit',
                        'updated_at' => $now,
                        'created_at' => $now,
                    ]
                );
            }
        }
    }
};
