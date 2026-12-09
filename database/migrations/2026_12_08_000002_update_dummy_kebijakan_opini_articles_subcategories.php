<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const ALLOWED_TOPICS = [
        'politik',
        'hukum',
        'korupsi',
        'ekonomi',
        'pemilu',
        'pendidikan',
    ];

    public function up(): void
    {
        $now = now();

        if (Schema::hasTable('isf_articles')) {
            // 1. Selaraskan kategori legacy 'ekonomi' menjadi 'kebijakan'
            DB::table('isf_articles')
                ->where('category', 'ekonomi')
                ->update(['category' => 'kebijakan']);

            // 2. Hilangkan prefix 'kebijakan-' atau 'opini-' yang mungkin tersisa pada subcategory
            foreach (self::ALLOWED_TOPICS as $topic) {
                DB::table('isf_articles')
                    ->where('category', 'kebijakan')
                    ->where('subcategory', "kebijakan-{$topic}")
                    ->update(['subcategory' => $topic]);

                DB::table('isf_articles')
                    ->where('category', 'opini')
                    ->where('subcategory', "opini-{$topic}")
                    ->update(['subcategory' => $topic]);
            }

            // 3. Pemetaan eksplisit artikel dummy existing agar sesuai 6 topik Kebijakan & Opini
            $explicitArticleMap = [
                // Kebijakan Publik existing dummy articles
                'inflasi-september-terkendali-bi-tahan-suku-bunga-acuan' => ['category' => 'kebijakan', 'subcategory' => 'ekonomi'],
                'kementerian-terbitkan-pedoman-kepatuhan-bagi-umkm' => ['category' => 'kebijakan', 'subcategory' => 'ekonomi'],
                'asosiasi-pengusaha-minta-masa-transisi-sanksi-administratif' => ['category' => 'kebijakan', 'subcategory' => 'hukum'],
                'pedoman-kepatuhan-umkm-apa-saja-kewajibannya' => ['category' => 'kebijakan', 'subcategory' => 'hukum'],
                'arah-kebijakan-suku-bunga-hingga-akhir-2026' => ['category' => 'kebijakan', 'subcategory' => 'ekonomi'],

                // Opini Publik existing dummy articles
                'menjaga-marwah-etika-publik-transisi-demokrasi-2029' => ['category' => 'opini', 'subcategory' => 'pemilu'],
                'mengurai-jebakan-pendapatan-menengah-modal-manusia' => ['category' => 'opini', 'subcategory' => 'ekonomi'],
                'catatan-kritis-warga-aksesibilitas-transportasi-publik-aglomerasi' => ['category' => 'opini', 'subcategory' => 'politik'],
                'tinjauan-teknis-standarisasi-plts-atap-pln' => ['category' => 'opini', 'subcategory' => 'ekonomi'],
                'harapan-guru-honorer-3t-tata-kelola-pppk' => ['category' => 'opini', 'subcategory' => 'pendidikan'],
            ];

            foreach ($explicitArticleMap as $slug => $target) {
                DB::table('isf_articles')
                    ->where('slug', $slug)
                    ->update([
                        'category' => $target['category'],
                        'subcategory' => $target['subcategory'],
                        'updated_at' => $now,
                    ]);
            }

            // 4. Normalisasi artikel dummy 'kebijakan' dan 'opini' lainnya yang masih kosong / belum termasuk 6 topik
            foreach (['kebijakan', 'opini'] as $cat) {
                $staleRows = DB::table('isf_articles')
                    ->where('category', $cat)
                    ->where(function ($q) {
                        $q->whereNull('subcategory')
                            ->orWhere('subcategory', '')
                            ->orWhereNotIn('subcategory', self::ALLOWED_TOPICS);
                    })
                    ->orderBy('id')
                    ->get(['id', 'title', 'summary']);

                $rrIndex = 0;
                foreach ($staleRows as $row) {
                    $topic = $this->inferTopic((string) ($row->title . ' ' . $row->summary), $rrIndex);
                    DB::table('isf_articles')
                        ->where('id', $row->id)
                        ->update([
                            'subcategory' => $topic,
                            'updated_at' => $now,
                        ]);
                    $rrIndex++;
                }
            }

            // 5. Pastikan setiap topik pada Kebijakan Publik & Opini Publik punya minimal 1 artikel dummy yang terbit
            $fallbackKebijakanArticles = [
                'politik' => [
                    'slug' => 'kebijakan-politik-harmonisasi-kewenangan-pusat-daerah-2026',
                    'title' => 'Harmonisasi Kewenangan Pusat dan Daerah dalam Paket Reformasi Tata Kelola Pemerintahan',
                    'summary' => 'Penataan ulang pembagian urusan pemerintahan antara kementerian teknis dan pemerintah daerah guna memangkas tumpang tindih regulasi layanan publik.',
                    'author_name' => 'Tim Riset Kebijakan ISF',
                    'author_role' => 'Analis Tata Kelola',
                    'image_url' => 'https://images.unsplash.com/photo-1529107386315-e1a2ed48a620?auto=format&fit=crop&w=1200&q=80',
                ],
                'hukum' => [
                    'slug' => 'kebijakan-hukum-kepastian-regulasi-pidana-korporasi-2026',
                    'title' => 'Menata Kepatuhan Hukum Dunia Usaha Pasca Pemberlakuan Aturan Turunan KUHP Baru',
                    'summary' => 'Tinjauan kebijakan penegakan hukum administratif dan pidana korporasi untuk memberikan kepastian berusaha bagi sektor riil dan UMKM.',
                    'author_name' => 'Tim Riset Hukum & Kebijakan ISF',
                    'author_role' => 'Analis Regulasi',
                    'image_url' => 'https://images.unsplash.com/photo-1589829545856-d10d557cf95f?auto=format&fit=crop&w=1200&q=80',
                ],
                'korupsi' => [
                    'slug' => 'kebijakan-korupsi-digitalisasi-pengadaan-barang-jasa-pemerintah',
                    'title' => 'Strategi Pencegahan Korupsi melalui Audit Real-Time dan Katalog Pengadaan Terbuka',
                    'summary' => 'Integrasi sistem e-katalog dengan pengawasan berbasis AI untuk menekan celah penyimpangan anggaran di sektor infrastruktur dan pengadaan publik.',
                    'author_name' => 'Tim Riset Integritas Publik ISF',
                    'author_role' => 'Peneliti Antikorupsi',
                    'image_url' => 'https://images.unsplash.com/photo-1450101499163-c8848c66ca85?auto=format&fit=crop&w=1200&q=80',
                ],
                'ekonomi' => [
                    'slug' => 'kebijakan-ekonomi-stabilitas-fiskal-dan-insentif-industri-padat-karya',
                    'title' => 'Evaluasi Stimulus Fiskal dan Stabilitas Nilai Tukar bagi Sektor Manufaktur Padat Karya',
                    'summary' => 'Analisis dampak kebijakan suku bunga dan insentif pajak sektor riil terhadap ketahanan daya beli serta penyerapan tenaga kerja nasional.',
                    'author_name' => 'Tim Riset Ekonomi ISF',
                    'author_role' => 'Ekonom Kebijakan',
                    'image_url' => 'https://images.unsplash.com/photo-1611974789855-9c2a0a7236a3?auto=format&fit=crop&w=1200&q=80',
                ],
                'pemilu' => [
                    'slug' => 'kebijakan-pemilu-tata-kelola-dana-kampanye-dan-rekapitulasi-digital',
                    'title' => 'Pembenahan Regulasi Dana Kampanye dan Audit Infrastruktur Rekapitulasi Pemilu Digital',
                    'summary' => 'Peta rekomendasi perbaikan tata kelola kepemiluan menjelang penyusunan revisi paket undang-undang politik dan penyelenggaraan pemilu.',
                    'author_name' => 'Tim Riset Demokrasi ISF',
                    'author_role' => 'Analis Kepemiluan',
                    'image_url' => 'https://images.unsplash.com/photo-1540910419892-4a36d2c3266c?auto=format&fit=crop&w=1200&q=80',
                ],
                'pendidikan' => [
                    'slug' => 'kebijakan-pendidikan-revitalisasi-vokasi-dan-afirmasi-riset-nasional',
                    'title' => 'Optimalisasi 20% Anggaran Pendidikan untuk Revitalisasi Vokasi Industri dan Riset Kampus',
                    'summary' => 'Evaluasi struktur belanja fungsi pendidikan dalam APBN agar lebih tepat sasaran meningkatkan mutu guru, laboratorium sekolah, dan riset terapan.',
                    'author_name' => 'Tim Riset Pendidikan ISF',
                    'author_role' => 'Analis Kebijakan SDM',
                    'image_url' => 'https://images.unsplash.com/photo-1523050854058-8df90110c9f1?auto=format&fit=crop&w=1200&q=80',
                ],
            ];

            foreach ($fallbackKebijakanArticles as $topic => $payload) {
                $exists = DB::table('isf_articles')
                    ->where('category', 'kebijakan')
                    ->where('subcategory', $topic)
                    ->where('status', 'terbit')
                    ->exists();

                if (! $exists) {
                    DB::table('isf_articles')->updateOrInsert(
                        ['slug' => $payload['slug']],
                        [
                            'title' => $payload['title'],
                            'category' => 'kebijakan',
                            'subcategory' => $topic,
                            'published_at' => $now->copy()->subDays(array_search($topic, self::ALLOWED_TOPICS, true) + 1),
                            'summary' => $payload['summary'],
                            'body' => '<p>' . $payload['summary'] . '</p><p>Rekomendasi kebijakan disusun berdasarkan evaluasi data APBN, regulasi sektoral, serta masukan pemangku kepentingan di tingkat pusat dan daerah.</p>',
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

            $fallbackOpiniArticles = [
                'politik' => [
                    'slug' => 'opini-politik-konsolidasi-koalisi-dan-kualitas-oposisi-parlemen',
                    'title' => 'Menakar Kualitas Oposisi Konstruktif di Tengah Gemuknya Koalisi Parlemen',
                    'summary' => 'Demokrasi perwakilan memerlukan mekanisme check and balances yang bermutu di ruang legislasi agar kebijakan publik tetap akuntabel.',
                    'author_name' => 'Dr. Hendra Kusuma',
                    'author_role' => 'Pengamat Politik ISF',
                    'image_url' => 'https://images.unsplash.com/photo-1541872703-74c5e44368f9?auto=format&fit=crop&w=1200&q=80',
                ],
                'hukum' => [
                    'slug' => 'opini-hukum-reformasi-kuhap-dan-perlindungan-hak-tersangka',
                    'title' => 'Urgensi Pembaruan Hukum Acara Pidana demi Keseimbangan Kewenangan Aparat Penegak Hukum',
                    'summary' => 'Reformasi KUHAP perlu menjamin uji keberatan yang efektif serta perlindungan hak warga negara dalam setiap tahapan proses penyidikan.',
                    'author_name' => 'Prof. Sulistiowati, S.H., LL.M.',
                    'author_role' => 'Guru Besar Hukum Pidana',
                    'image_url' => 'https://images.unsplash.com/photo-1505664194779-8beaceb93744?auto=format&fit=crop&w=1200&q=80',
                ],
                'korupsi' => [
                    'slug' => 'opini-korupsi-perampasan-aset-dan-efek-jera-kejahatan-kerah-putih',
                    'title' => 'Pengesahan Perampasan Aset sebagai Titik Balik Pemberantasan Korupsi Struktural',
                    'summary' => 'Pemulihan kerugian keuangan negara melalui mekanisme pembuktian terbalik yang akuntabel menjadi syarat mutlak memutus mata rantai korupsi.',
                    'author_name' => 'Nadia Maharani',
                    'author_role' => 'Peneliti Tata Kelola & Integritas',
                    'image_url' => 'https://images.unsplash.com/photo-1454165804606-c3d57bc86b40?auto=format&fit=crop&w=1200&q=80',
                ],
                'ekonomi' => [
                    'slug' => 'opini-ekonomi-mengurai-jebakan-pendapatan-menengah-dan-produktivitas',
                    'title' => 'Industrialisasi Bernilai Tambah dan Agenda Penataan Pasar Tenaga Kerja 2026',
                    'summary' => 'Mendorong pertumbuhan ekonomi inklusif mensyaratkan penguatan sektor manufaktur dan peningkatan produktivitas tenaga kerja terampil.',
                    'author_name' => 'Dr. Faisal Rahman',
                    'author_role' => 'Ekonom Senior',
                    'image_url' => 'https://images.unsplash.com/photo-1486406146926-c627a92ad1ab?auto=format&fit=crop&w=1200&q=80',
                ],
                'pemilu' => [
                    'slug' => 'opini-pemilu-evaluasi-ambang-batas-dan-pembiayaan-kampanye-berkeadilan',
                    'title' => 'Desain Ulang Pembiayaan Kampanye untuk Menekan Politik Uang dalam Pemilu Serentak',
                    'summary' => 'Transparansi sumbangan kampanye dan audit elektronik menjadi prasyarat terwujudnya kontestasi elektoral yang setara dan berintegritas.',
                    'author_name' => 'Dimas Pradipta',
                    'author_role' => 'Pegiat Reformasi Pemilu',
                    'image_url' => 'https://images.unsplash.com/photo-1517048676732-d65bc937f952?auto=format&fit=crop&w=1200&q=80',
                ],
                'pendidikan' => [
                    'slug' => 'opini-pendidikan-pemerataan-kualitas-guru-dan-transformasi-pembelajaran',
                    'title' => 'Mengatasi Kesenjangan Mutu Pendidikan Dasar Melalui Pemerataan Kesejahteraan Guru Daerah',
                    'summary' => 'Kualitas pembelajaran nasional tidak cukup dibenahi lewat pergantian kurikulum semata, melainkan penguatan kompetensi dan kepastian karier pendidik.',
                    'author_name' => 'Ratna Widyastuti, M.Pd.',
                    'author_role' => 'Pemerhati Pendidikan Nasional',
                    'image_url' => 'https://images.unsplash.com/photo-1434030216411-0b793f4b4173?auto=format&fit=crop&w=1200&q=80',
                ],
            ];

            foreach ($fallbackOpiniArticles as $topic => $payload) {
                $exists = DB::table('isf_articles')
                    ->where('category', 'opini')
                    ->where('subcategory', $topic)
                    ->where('status', 'terbit')
                    ->exists();

                if (! $exists) {
                    DB::table('isf_articles')->updateOrInsert(
                        ['slug' => $payload['slug']],
                        [
                            'title' => $payload['title'],
                            'category' => 'opini',
                            'subcategory' => $topic,
                            'published_at' => $now->copy()->subDays(array_search($topic, self::ALLOWED_TOPICS, true) + 1),
                            'summary' => $payload['summary'],
                            'body' => '<p>' . $payload['summary'] . '</p><p>Opini ini merupakan bagian dari diskursus publik mengenai arah kebijakan strategis di Indonesia.</p>',
                            'author_name' => $payload['author_name'],
                            'author_role' => $payload['author_role'],
                            'reading_minutes' => 5,
                            'image_url' => $payload['image_url'],
                            'image_alt' => $payload['title'],
                            'is_by_member' => true,
                            'status' => 'terbit',
                            'updated_at' => $now,
                            'created_at' => $now,
                        ]
                    );
                }
            }
        }

        // 6. Selaraskan juga subcategory pada isf_letters yang masih memakai nilai lama
        if (Schema::hasTable('isf_letters') && Schema::hasColumn('isf_letters', 'subcategory')) {
            $explicitLetters = [
                'tinjauan-teknis-standarisasi-plts-atap-pln' => 'ekonomi',
                'harapan-guru-honorer-3t-tata-kelola-pppk' => 'pendidikan',
                'kejelasan-regulasi-pdp-ekosistem-digital-lokal' => 'hukum',
            ];
            foreach ($explicitLetters as $slug => $topic) {
                DB::table('isf_letters')
                    ->where('slug', $slug)
                    ->update(['subcategory' => $topic, 'updated_at' => $now]);
            }

            $staleLetters = DB::table('isf_letters')
                ->where(function ($q) {
                    $q->whereNull('subcategory')
                        ->orWhere('subcategory', '')
                        ->orWhereNotIn('subcategory', self::ALLOWED_TOPICS);
                })
                ->orderBy('id')
                ->get(['id', 'title', 'body']);

            $rrIndex = 0;
            foreach ($staleLetters as $row) {
                $topic = $this->inferTopic((string) ($row->title . ' ' . $row->body), $rrIndex);
                DB::table('isf_letters')
                    ->where('id', $row->id)
                    ->update(['subcategory' => $topic, 'updated_at' => $now]);
                $rrIndex++;
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('isf_articles')) {
            DB::table('isf_articles')->whereIn('slug', [
                'kebijakan-politik-harmonisasi-kewenangan-pusat-daerah-2026',
                'kebijakan-hukum-kepastian-regulasi-pidana-korporasi-2026',
                'kebijakan-korupsi-digitalisasi-pengadaan-barang-jasa-pemerintah',
                'kebijakan-ekonomi-stabilitas-fiskal-dan-insentif-industri-padat-karya',
                'kebijakan-pemilu-tata-kelola-dana-kampanye-dan-rekapitulasi-digital',
                'kebijakan-pendidikan-revitalisasi-vokasi-dan-afirmasi-riset-nasional',
                'opini-politik-konsolidasi-koalisi-dan-kualitas-oposisi-parlemen',
                'opini-hukum-reformasi-kuhap-dan-perlindungan-hak-tersangka',
                'opini-korupsi-perampasan-aset-dan-efek-jera-kejahatan-kerah-putih',
                'opini-ekonomi-mengurai-jebakan-pendapatan-menengah-dan-produktivitas',
                'opini-pemilu-evaluasi-ambang-batas-dan-pembiayaan-kampanye-berkeadilan',
                'opini-pendidikan-pemerataan-kualitas-guru-dan-transformasi-pembelajaran',
            ])->delete();
        }
    }

    private function inferTopic(string $text, int $fallbackIndex): string
    {
        $haystack = mb_strtolower($text);

        if (str_contains($haystack, 'pemilu') || str_contains($haystack, 'elektoral') || str_contains($haystack, 'pilkada')) {
            return 'pemilu';
        }
        if (str_contains($haystack, 'korupsi') || str_contains($haystack, 'kpk') || str_contains($haystack, 'gratifikasi')) {
            return 'korupsi';
        }
        if (str_contains($haystack, 'pendidikan') || str_contains($haystack, 'guru') || str_contains($haystack, 'sekolah') || str_contains($haystack, 'kurikulum') || str_contains($haystack, 'vokasi') || str_contains($haystack, 'pppk')) {
            return 'pendidikan';
        }
        if (str_contains($haystack, 'hukum') || str_contains($haystack, 'kuhp') || str_contains($haystack, 'pidana') || str_contains($haystack, 'regulasi') || str_contains($haystack, 'pdp')) {
            return 'hukum';
        }
        if (str_contains($haystack, 'ekonomi') || str_contains($haystack, 'inflasi') || str_contains($haystack, 'umkm') || str_contains($haystack, 'fiskal') || str_contains($haystack, 'industri') || str_contains($haystack, 'plts')) {
            return 'ekonomi';
        }

        return self::ALLOWED_TOPICS[$fallbackIndex % count(self::ALLOWED_TOPICS)];
    }
};
