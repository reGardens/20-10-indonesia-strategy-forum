<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const POLITIK_SUBCATEGORIES = [
        [
            'name' => 'Sorotan',
            'slug' => 'sorotan',
            'description' => 'Isu dan laporan khusus sorotan politik nasional.',
            'color' => '#E10600',
            'order' => 1,
        ],
        [
            'name' => 'Eksekutif',
            'slug' => 'eksekutif',
            'description' => 'Kebijakan kementerian, kabinet, dan lembaga eksekutif nasional.',
            'color' => '#2563EB',
            'order' => 2,
        ],
        [
            'name' => 'Legislatif',
            'slug' => 'legislatif',
            'description' => 'Kinerja legislasi, rapat komisi, dan dinamika parlemen DPR, DPD, dan MPR RI.',
            'color' => '#D97706',
            'order' => 3,
        ],
        [
            'name' => 'Dinamika Partai',
            'slug' => 'dinamika-partai',
            'description' => 'Perkembangan internal, suksesi kepemimpinan, dan peta koalisi partai politik.',
            'color' => '#7C3AED',
            'order' => 4,
        ],
        [
            'name' => 'Pemilu Pilkada',
            'slug' => 'pemilu-pilkada',
            'description' => 'Isu dinamika Pemilu, Pilpres, Pilkada serentak, dan kepemiluan nasional.',
            'color' => '#DC2626',
            'order' => 5,
        ],
        [
            'name' => 'Kegiatan Istana',
            'slug' => 'kegiatan-istana',
            'description' => 'Agenda, arahan strategis, dan kegiatan kepresidenan.',
            'color' => '#0F766E',
            'order' => 6,
        ],
    ];

    private const HUKUM_SUBCATEGORIES = [
        'regulasi',
        'putusan',
        'kasus',
        'penegakkan-hukum',
    ];

    public function up(): void
    {
        $now = now();

        if (Schema::hasTable('isf_categories') && Schema::hasColumn('isf_categories', 'parent_id')) {
            $politikId = DB::table('isf_categories')->where('slug', 'politik')->value('id');
            if (! $politikId) {
                $politikId = DB::table('isf_categories')->insertGetId([
                    'name' => 'Politik',
                    'slug' => 'politik',
                    'description' => 'Dinamika parlemen, partai, koalisi, dan arah legislasi nasional.',
                    'color' => '#dc2626',
                    'order' => 1,
                    'status' => 'terbit',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            } else {
                DB::table('isf_categories')
                    ->where('id', $politikId)
                    ->update(['status' => 'terbit', 'updated_at' => $now]);
            }

            // Hapus subkategori lama Politik dari isf_categories agar persis 6 subkategori sesuai landing page /politik
            DB::table('isf_categories')
                ->where('parent_id', $politikId)
                ->whereIn('slug', ['pemilu', 'parlemen', 'pemerintahan', 'partai'])
                ->delete();

            foreach (self::POLITIK_SUBCATEGORIES as $sub) {
                DB::table('isf_categories')->updateOrInsert(
                    ['slug' => $sub['slug']],
                    [
                        'parent_id' => $politikId,
                        'name' => $sub['name'],
                        'description' => $sub['description'],
                        'color' => $sub['color'],
                        'order' => $sub['order'],
                        'status' => 'terbit',
                        'updated_at' => $now,
                        'created_at' => $now,
                    ]
                );
            }
        }

        if (Schema::hasTable('isf_articles')) {
            // Selaraskan kategori legacy ruu -> hukum
            DB::table('isf_articles')->where('category', 'ruu')->update(['category' => 'hukum']);

            // 1. Petakan artikel Politik lama ke 6 slug baru
            $politikAliasMap = [
                'pemerintahan' => 'eksekutif',
                'presiden' => 'eksekutif',
                'parlemen' => 'legislatif',
                'dpr' => 'legislatif',
                'partai' => 'dinamika-partai',
                'pemilu' => 'pemilu-pilkada',
                'istana' => 'kegiatan-istana',
            ];

            foreach ($politikAliasMap as $old => $new) {
                DB::table('isf_articles')
                    ->where('category', 'politik')
                    ->whereIn('subcategory', [$old, "politik-{$old}"])
                    ->update(['subcategory' => $new, 'updated_at' => $now]);
            }

            $validPolitikSlugs = array_column(self::POLITIK_SUBCATEGORIES, 'slug');
            foreach ($validPolitikSlugs as $slug) {
                DB::table('isf_articles')
                    ->where('category', 'politik')
                    ->where('subcategory', "politik-{$slug}")
                    ->update(['subcategory' => $slug, 'updated_at' => $now]);
            }

            $stalePolitik = DB::table('isf_articles')
                ->where('category', 'politik')
                ->where(function ($q) use ($validPolitikSlugs) {
                    $q->whereNull('subcategory')
                        ->orWhere('subcategory', '')
                        ->orWhereNotIn('subcategory', $validPolitikSlugs);
                })
                ->orderBy('id')
                ->get(['id', 'title', 'summary', 'is_hero']);

            $idx = 0;
            foreach ($stalePolitik as $row) {
                $target = $this->inferPolitikSubcategory($row, $idx);
                DB::table('isf_articles')
                    ->where('id', $row->id)
                    ->update(['subcategory' => $target, 'updated_at' => $now]);
                $idx++;
            }

            $fallbackPolitik = [
                'sorotan' => [
                    'slug' => 'politik-sorotan-peta-kekuatan-koalisi-strategis-2026',
                    'title' => 'Laporan Sorotan: Dinamika Peta Kekuatan Koalisi dan Agenda Legislasi 2026',
                    'summary' => 'Penelusuran mendalam mengenai kompromi politik di balik pembahasan RUU prioritas antara blok koalisi dan mitra strategis.',
                    'author_name' => 'Tim Investigasi Politik ISF',
                    'author_role' => 'Redaksi Politik',
                    'image_url' => 'https://images.unsplash.com/photo-1540575467063-178a50c2df87?auto=format&fit=crop&w=1200&q=80',
                ],
                'eksekutif' => [
                    'slug' => 'politik-eksekutif-akselerasi-sinkronisasi-kementerian-strategis',
                    'title' => 'Evaluasi Koordinasi Kebijakan Kementerian Bidang Perekonomian dan Hukum di Kabinet',
                    'summary' => 'Tinjauan kinerja eksekutif dalam menerjemahkan program prioritas nasional ke dalam regulasi teknis antar kementerian.',
                    'author_name' => 'Tim Riset Politik ISF',
                    'author_role' => 'Analis Eksekutif',
                    'image_url' => 'https://images.unsplash.com/photo-1541872703-74c5e44368f9?auto=format&fit=crop&w=1200&q=80',
                ],
                'legislatif' => [
                    'slug' => 'politik-legislatif-capaian-prolegnas-prioritas-dpr-ri',
                    'title' => 'Evaluasi Kinerja Badan Legislasi dan Pembahasan Paket RUU Prioritas DPR RI',
                    'summary' => 'Catatan perkembangan rapat kerja komisi-komisi DPR bersama pemerintah dalam menuntaskan daftar legislasi prioritas tahun berjalan.',
                    'author_name' => 'Tim Riset Parlemen ISF',
                    'author_role' => 'Analis Parlemen',
                    'image_url' => 'https://images.unsplash.com/photo-1529107386315-e1a2ed48a620?auto=format&fit=crop&w=1200&q=80',
                ],
                'dinamika-partai' => [
                    'slug' => 'politik-dinamika-partai-konsolidasi-struktur-dan-kaderisasi-daerah',
                    'title' => 'Peta Konsolidasi Internal Partai Politik Menjelang Agenda Kongres dan Rakernas',
                    'summary' => 'Dinamika pergeseran faksi dan regenerasi kepemimpinan partai dalam menghadapi peta persaingan politik nasional.',
                    'author_name' => 'Tim Riset Politik ISF',
                    'author_role' => 'Pengamat Partai',
                    'image_url' => 'https://images.unsplash.com/photo-1517245386807-bb43f82c33c4?auto=format&fit=crop&w=1200&q=80',
                ],
                'pemilu-pilkada' => [
                    'slug' => 'politik-pemilu-pilkada-evaluasi-ambang-batas-dan-zonasi-dapil',
                    'title' => 'Tinjauan Teknis Revisi UU Pemilu: Ambang Batas Parlemen dan Penataan Dapil',
                    'summary' => 'Analisis usulan reformasi sistem kepemiluan serta simulasi dampaknya terhadap representasi suara pemilih di tingkat pusat dan daerah.',
                    'author_name' => 'Tim Riset Demokrasi ISF',
                    'author_role' => 'Analis Kepemiluan',
                    'image_url' => 'https://images.unsplash.com/photo-1556761175-5973dc0f32e7?auto=format&fit=crop&w=1200&q=80',
                ],
                'kegiatan-istana' => [
                    'slug' => 'politik-kegiatan-istana-arahan-presiden-stabilitas-ekonomi-dan-hukum',
                    'title' => 'Agenda Istana: Arahan Presiden dalam Sidang Kabinet Paripurna Mengenai Stabilitas Nasional',
                    'summary' => 'Rangkuman direktif kepala negara di Istana Negara mengenai percepatan belanja modal, ketahanan energi, dan kepastian hukum investasi.',
                    'author_name' => 'Tim Liputan Istana ISF',
                    'author_role' => 'Koresponden Kebijakan',
                    'image_url' => 'https://images.unsplash.com/photo-1575320181282-9afab399332c?auto=format&fit=crop&w=1200&q=80',
                ],
            ];

            foreach ($fallbackPolitik as $sub => $payload) {
                $exists = DB::table('isf_articles')
                    ->where('category', 'politik')
                    ->where('subcategory', $sub)
                    ->where('status', 'terbit')
                    ->exists();

                if (! $exists) {
                    DB::table('isf_articles')->updateOrInsert(
                        ['slug' => $payload['slug']],
                        [
                            'title' => $payload['title'],
                            'category' => 'politik',
                            'subcategory' => $sub,
                            'published_at' => $now->copy()->subDays(array_search($sub, $validPolitikSlugs, true) + 1),
                            'summary' => $payload['summary'],
                            'body' => '<p>' . $payload['summary'] . '</p><p>Laporan ini merangkum dinamika politik dan tata kelola pemerintahan berdasarkan pemantauan langsung Tim Riset ISF.</p>',
                            'author_name' => $payload['author_name'],
                            'author_role' => $payload['author_role'],
                            'reading_minutes' => 5,
                            'image_url' => $payload['image_url'],
                            'image_alt' => $payload['title'],
                            'status' => 'terbit',
                            'updated_at' => $now,
                            'created_at' => $now,
                        ]
                    );
                }
            }

            // 2. Pastikan artikel Hukum memiliki subkategori valid pada 4 topik Hukum
            foreach (self::HUKUM_SUBCATEGORIES as $sub) {
                DB::table('isf_articles')
                    ->where('category', 'hukum')
                    ->where('subcategory', "hukum-{$sub}")
                    ->update(['subcategory' => $sub, 'updated_at' => $now]);
            }

            $staleHukum = DB::table('isf_articles')
                ->where('category', 'hukum')
                ->where(function ($q) {
                    $q->whereNull('subcategory')
                        ->orWhere('subcategory', '')
                        ->orWhereNotIn('subcategory', self::HUKUM_SUBCATEGORIES);
                })
                ->orderBy('id')
                ->get(['id', 'title', 'summary']);

            $hIdx = 0;
            foreach ($staleHukum as $row) {
                $target = $this->inferHukumSubcategory((string) ($row->title . ' ' . $row->summary), $hIdx);
                DB::table('isf_articles')
                    ->where('id', $row->id)
                    ->update(['subcategory' => $target, 'updated_at' => $now]);
                $hIdx++;
            }

            $fallbackHukum = [
                'regulasi' => [
                    'slug' => 'hukum-regulasi-implikasi-peraturan-pelaksana-kuhp-nasional-2026',
                    'title' => 'Tinjauan Regulasi: Kesiapan Aturan Pelaksana KUHP Baru bagi Sektor Korporasi',
                    'summary' => 'Membedah ketentuan pidana korporasi dan standar kepatuhan internal perusahaan setelah diberlakukannya KUHP Nasional.',
                    'image_url' => 'https://images.unsplash.com/photo-1589829545856-d10d557cf95f?auto=format&fit=crop&w=1200&q=80',
                ],
                'putusan' => [
                    'slug' => 'hukum-putusan-uji-materi-mahkamah-konstitusi-tata-kelola-peradilan',
                    'title' => 'Telaah Putusan Peradilan: Batas Konstitusional Kewenangan Penyidikan dan Praperadilan',
                    'summary' => 'Analisis implikasi putusan terbaru Mahkamah Konstitusi terhadap penguatan perlindungan hak prosedural dalam sistem peradilan pidana.',
                    'image_url' => 'https://images.unsplash.com/photo-1505664194779-8beaceb93744?auto=format&fit=crop&w=1200&q=80',
                ],
                'kasus' => [
                    'slug' => 'hukum-kasus-penelusuran-pembuktian-perkara-korupsi-tata-niaga-komoditas',
                    'title' => 'Bedah Kasus Hukum: Konstruksi Kerugian Perekonomian Negara dalam Perkara Tata Niaga',
                    'summary' => 'Mengurai pertimbangan pembuktian hukum dan pemulihan aset dalam penanganan kasus korupsi sektor sumber daya strategis.',
                    'image_url' => 'https://images.unsplash.com/photo-1450101499163-c8848c66ca85?auto=format&fit=crop&w=1200&q=80',
                ],
                'penegakkan-hukum' => [
                    'slug' => 'hukum-penegakkan-hukum-sinergi-kejaksaan-kpk-dan-polri-pemulihan-aset',
                    'title' => 'Penguatan Penegakkan Hukum Terpadu dalam Pemulihan Aset Tindak Pidana Ekonomi',
                    'summary' => 'Evaluasi efektivitas koordinasi antar aparat penegak hukum dalam mengeksekusi penyitaan aset dan pengembalian kerugian negara.',
                    'image_url' => 'https://images.unsplash.com/photo-1589391886645-d51941baf7fb?auto=format&fit=crop&w=1200&q=80',
                ],
            ];

            foreach ($fallbackHukum as $sub => $payload) {
                $exists = DB::table('isf_articles')
                    ->where('category', 'hukum')
                    ->where('subcategory', $sub)
                    ->where('status', 'terbit')
                    ->exists();

                if (! $exists) {
                    DB::table('isf_articles')->updateOrInsert(
                        ['slug' => $payload['slug']],
                        [
                            'title' => $payload['title'],
                            'category' => 'hukum',
                            'subcategory' => $sub,
                            'published_at' => $now->copy()->subDays(array_search($sub, self::HUKUM_SUBCATEGORIES, true) + 1),
                            'summary' => $payload['summary'],
                            'body' => '<p>' . $payload['summary'] . '</p><p>Kajian yuridis disusun oleh Tim Riset Hukum Indonesia Strategy Forum berdasarkan dokumen resmi peraturan dan putusan peradilan.</p>',
                            'author_name' => 'Tim Riset Hukum ISF',
                            'author_role' => 'Analis Regulasi & Peradilan',
                            'reading_minutes' => 5,
                            'image_url' => $payload['image_url'],
                            'image_alt' => $payload['title'],
                            'status' => 'terbit',
                            'updated_at' => $now,
                            'created_at' => $now,
                        ]
                    );
                }
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('isf_articles')) {
            DB::table('isf_articles')->whereIn('slug', [
                'politik-sorotan-peta-kekuatan-koalisi-strategis-2026',
                'politik-eksekutif-akselerasi-sinkronisasi-kementerian-strategis',
                'politik-legislatif-capaian-prolegnas-prioritas-dpr-ri',
                'politik-dinamika-partai-konsolidasi-struktur-dan-kaderisasi-daerah',
                'politik-pemilu-pilkada-evaluasi-ambang-batas-dan-zonasi-dapil',
                'politik-kegiatan-istana-arahan-presiden-stabilitas-ekonomi-dan-hukum',
                'hukum-regulasi-implikasi-peraturan-pelaksana-kuhp-nasional-2026',
                'hukum-putusan-uji-materi-mahkamah-konstitusi-tata-kelola-peradilan',
                'hukum-kasus-penelusuran-pembuktian-perkara-korupsi-tata-niaga-komoditas',
                'hukum-penegakkan-hukum-sinergi-kejaksaan-kpk-dan-polri-pemulihan-aset',
            ])->delete();
        }
    }

    private function inferPolitikSubcategory(object $row, int $idx): string
    {
        if (! empty($row->is_hero)) {
            return 'sorotan';
        }
        $haystack = mb_strtolower((string) ($row->title . ' ' . $row->summary));
        if (str_contains($haystack, 'istana') || str_contains($haystack, 'presiden')) {
            return 'kegiatan-istana';
        }
        if (str_contains($haystack, 'pemilu') || str_contains($haystack, 'pilkada') || str_contains($haystack, 'pemilih')) {
            return 'pemilu-pilkada';
        }
        if (str_contains($haystack, 'partai') || str_contains($haystack, 'koalisi') || str_contains($haystack, 'fraksi')) {
            return 'dinamika-partai';
        }
        if (str_contains($haystack, 'dpr') || str_contains($haystack, 'dpd') || str_contains($haystack, 'mpr') || str_contains($haystack, 'parlemen') || str_contains($haystack, 'komisi') || str_contains($haystack, 'legislasi')) {
            return 'legislatif';
        }
        if (str_contains($haystack, 'kementerian') || str_contains($haystack, 'kabinet') || str_contains($haystack, 'menteri') || str_contains($haystack, 'pemerintah')) {
            return 'eksekutif';
        }

        $slugs = array_column(self::POLITIK_SUBCATEGORIES, 'slug');
        return $slugs[$idx % count($slugs)];
    }

    private function inferHukumSubcategory(string $text, int $idx): string
    {
        $haystack = mb_strtolower($text);
        if (str_contains($haystack, 'putusan') || str_contains($haystack, 'mahkamah') || str_contains($haystack, 'sidang') || str_contains($haystack, 'hakim')) {
            return 'putusan';
        }
        if (str_contains($haystack, 'penegak') || str_contains($haystack, 'kejaksaan') || str_contains($haystack, 'polri') || str_contains($haystack, 'kpk')) {
            return 'penegakkan-hukum';
        }
        if (str_contains($haystack, 'kasus') || str_contains($haystack, 'perkara') || str_contains($haystack, 'korupsi') || str_contains($haystack, 'tersangka')) {
            return 'kasus';
        }
        if (str_contains($haystack, 'uu ') || str_contains($haystack, 'ruu') || str_contains($haystack, 'kuhp') || str_contains($haystack, 'regulasi') || str_contains($haystack, 'aturan')) {
            return 'regulasi';
        }

        return self::HUKUM_SUBCATEGORIES[$idx % count(self::HUKUM_SUBCATEGORIES)];
    }
};
