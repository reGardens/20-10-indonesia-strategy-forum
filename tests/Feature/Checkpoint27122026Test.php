<?php

namespace Tests\Feature;

use App\Models\Isf\Article;
use App\Models\Isf\Chart;
use App\Models\Isf\Letter;
use App\Models\Isf\Tokoh;
use App\Models\User;
use App\Support\HtmlSanitizer;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class Checkpoint27122026Test extends TestCase
{
    use DatabaseTransactions;

    private function createSuperAdmin(): User
    {
        $role = Role::firstOrCreate(['name' => 'super-admin', 'guard_name' => 'web']);
        $user = User::create([
            'name' => 'Super Admin Checkpoint',
            'email' => 'sa-cp27-' . uniqid() . '@example.test',
            'password' => Hash::make('secret123'),
            'allowed_features' => ['artikel', 'data_grafik', 'pengaturan_halaman'],
        ]);
        $user->assignRole($role);

        return $user;
    }

    public function test_editing_article_slug_updates_letter_without_duplicating_old_article(): void
    {
        $admin = $this->createSuperAdmin();
        $oldSlug = 'artikel-awal-' . uniqid();
        $newSlug = 'artikel-baru-' . uniqid();

        $letter = Letter::create([
            'user_id' => $admin->id,
            'sender_name' => 'Member Pengirim',
            'sender_email' => 'member-' . uniqid() . '@example.test',
            'title' => 'Judul Awal Member',
            'category' => 'opini',
            'subcategory' => 'surat-pembaca',
            'body' => '<p>Isi awal</p>',
            'slug' => $oldSlug,
            'moderation_status' => 'ditolak',
            'status' => 'draft',
        ]);

        $article = Article::create([
            'user_id' => $admin->id,
            'slug' => $oldSlug,
            'title' => 'Judul Awal Member',
            'category' => 'opini',
            'subcategory' => 'surat-pembaca',
            'published_at' => now()->format('Y-m-d'),
            'summary' => 'Ringkasan',
            'body' => '<p>Isi awal</p>',
            'status' => 'ditolak',
            'is_by_member' => true,
        ]);

        // Edit judul & slug sekaligus (simulasi admin mengubah slug artikel)
        $res = $this->actingAs($admin)->putJson("/api/cms/artikel/{$article->id}", [
            'title' => 'Judul Sudah Diedit',
            'slug' => $newSlug,
            'category' => 'opini',
            'subcategory' => 'surat-pembaca',
            'published_at' => now()->format('Y-m-d'),
            'summary' => 'Ringkasan baru',
            'body' => '<p>Isi baru</p>',
            'status' => 'terbit',
        ]);

        $res->assertOk()->assertJsonPath('data.slug', $newSlug);
        $this->assertSame($newSlug, $letter->fresh()->slug);

        // Panggil index artikel (yang menjalankan syncRejectedLetters) -> tidak boleh menduplikasi artikel lama!
        $this->actingAs($admin)->getJson('/api/cms/artikel?per_page=100')->assertOk();

        $this->assertNull(Article::where('slug', $oldSlug)->first());
        $this->assertSame(1, Article::where('slug', $newSlug)->count());
    }

    public function test_baca_juga_articles_saved_and_returned_on_cms_and_public_artikel_endpoint(): void
    {
        $admin = $this->createSuperAdmin();

        $refArticle = Article::create([
            'slug' => 'ref-baca-juga-' . uniqid(),
            'title' => 'Referensi Kebijakan Fiskal',
            'category' => 'kebijakan',
            'published_at' => now()->format('Y-m-d'),
            'summary' => 'Ringkasan ref',
            'body' => '<p>Isi ref</p>',
            'status' => 'terbit',
        ]);

        $mainSlug = 'artikel-utama-bj-' . uniqid();
        $storeRes = $this->actingAs($admin)->postJson('/api/cms/artikel', [
            'title' => 'Artikel Utama dengan Baca Juga',
            'slug' => $mainSlug,
            'category' => 'politik',
            'published_at' => now()->format('Y-m-d'),
            'summary' => 'Ringkasan utama',
            'body' => '<p>P1</p><p>P2</p><p>P3</p>',
            'baca_juga_article_ids' => [$refArticle->id],
            'status' => 'terbit',
        ]);

        $storeRes->assertCreated();
        $createdId = $storeRes->json('data.id');

        $showRes = $this->actingAs($admin)->getJson("/api/cms/artikel/{$createdId}");
        $showRes->assertOk()
            ->assertJsonPath('data.baca_juga_article_ids.0', $refArticle->id)
            ->assertJsonPath('data.baca_juga_articles.0.title', 'Referensi Kebijakan Fiskal');

        $pubRes = $this->getJson("/api/isf/artikel/{$mainSlug}");
        $pubRes->assertOk()
            ->assertJsonPath('data.bacaJuga.0.id', $refArticle->id)
            ->assertJsonPath('data.bacaJuga.0.title', 'Referensi Kebijakan Fiskal');
    }

    public function test_html_sanitizer_preserves_dinish_and_georgia_font_family(): void
    {
        $html = '<p><span style="font-family: DINish, Helvetica Neue, sans-serif">Teks DINish</span> '
            . '<span style="font-family: Georgia, serif">Teks Georgia</span></p>'
            . '<div data-baca-juga="true" class="isf-baca-juga-marker" contenteditable="false">SISIPAN</div>';

        $cleaned = HtmlSanitizer::clean($html);
        $this->assertStringContainsString('font-family: DINish, Helvetica Neue, sans-serif', $cleaned);
        $this->assertStringContainsString('font-family: Georgia, serif', $cleaned);
        $this->assertStringContainsString('data-baca-juga="true"', $cleaned);
    }

    public function test_chart_cms_uses_unified_three_layer_flat_format(): void
    {
        $admin = $this->createSuperAdmin();

        $res = $this->actingAs($admin)->postJson('/api/cms/data-grafik', [
            'title' => 'Evaluasi Kabinet & Komunikasi Terstandar',
            'aspek_evaluasi' => 'Kinerja',
            'source_type' => 'internal',
            'unit' => '%',
            'verdict_mode' => 'auto',
            'verdict_basis' => 'Rata-rata persepsi kepuasan pada empat dimensi kerja.',
            'status' => 'terbit',
            'data' => [
                ['label' => 'Kinerja Kabinet', 'role_label' => 'Efektivitas Eksekusi', 'row_verdict' => 'Baik', 'value' => 58],
                ['label' => 'Komunikasi Publik', 'role_label' => 'Kejelasan Narasi', 'row_verdict' => 'Biasa Saja', 'value' => 43],
            ],
        ]);

        $res->assertCreated()
            ->assertJsonPath('data.data.0.label', 'Kinerja Kabinet')
            ->assertJsonPath('data.data.0.row_verdict', 'Baik')
            ->assertJsonPath('data.data.1.label', 'Komunikasi Publik');
    }

    public function test_baca_juga_rejects_more_than_one_article(): void
    {
        $admin = $this->createSuperAdmin();
        $a1 = Article::create([
            'slug' => 'ref-bj-1-' . uniqid(),
            'title' => 'Ref 1',
            'category' => 'politik',
            'published_at' => now()->format('Y-m-d'),
            'status' => 'terbit',
        ]);
        $a2 = Article::create([
            'slug' => 'ref-bj-2-' . uniqid(),
            'title' => 'Ref 2',
            'category' => 'hukum',
            'published_at' => now()->format('Y-m-d'),
            'status' => 'terbit',
        ]);

        $res = $this->actingAs($admin)->postJson('/api/cms/artikel', [
            'title' => 'Uji Max 1 Baca Juga',
            'slug' => 'uji-max-1-' . uniqid(),
            'category' => 'politik',
            'published_at' => now()->format('Y-m-d'),
            'baca_juga_article_ids' => [$a1->id, $a2->id],
            'status' => 'terbit',
        ]);

        $res->assertStatus(422)->assertJsonValidationErrors(['baca_juga_article_ids']);
    }

    public function test_insight_three_layer_multi_sosok_hierarchical_rating_and_aspek_filter(): void
    {
        $admin = $this->createSuperAdmin();

        $tokohDefaults = [
            'role_category' => 'eksekutif-birokrat',
            'role_categories' => ['eksekutif-birokrat'],
            'stats' => [['label' => 'Kajian', 'value' => 5]],
            'skor_value' => 80,
            'skor_period' => 'Pekan 52 / 2026',
            'skor_explanation' => 'Indikator uji.',
            'matrix_columns' => ['Kebijakan'],
            'matrix_rows' => [],
            'related_articles' => [],
            'calendar_year' => 2026,
            'calendar_month' => 12,
            'calendar_events' => [],
        ];

        $sosok1 = Tokoh::create($tokohDefaults + [
            'slug' => 'budi-teknokrat-' . uniqid(),
            'name' => 'Budi Teknokrat',
            'position' => 'Kepala BGN',
            'status' => 'terbit',
        ]);
        $sosok2 = Tokoh::create($tokohDefaults + [
            'slug' => 'sri-fiskal-' . uniqid(),
            'name' => 'Sri Fiskal',
            'position' => 'Menteri Keuangan',
            'status' => 'terbit',
        ]);
        $sosokDraft = Tokoh::create($tokohDefaults + [
            'slug' => 'tokoh-draft-' . uniqid(),
            'name' => 'Tokoh Draft Rahasia',
            'position' => 'Deputi',
            'status' => 'draf',
        ]);

        // 1. Endpoint tokoh-options dapat diakses oleh pengguna dengan fitur data_grafik
        $this->actingAs($admin)
            ->getJson('/api/cms/data-grafik/tokoh-options?per_page=10')
            ->assertOk()
            ->assertJsonStructure(['data']);

        // 2. Persen mode komposisi (is_share_mode=true) tetap cap 100, non-share (is_share_mode=false) boleh > 100
        $this->actingAs($admin)->postJson('/api/cms/data-grafik', [
            'title' => 'Growth Rate > 100%',
            'source_type' => 'internal',
            'unit' => '%',
            'is_share_mode' => false,
            'status' => 'terbit',
            'data' => [['label' => 'Ekspansi', 'value' => 145]],
        ])->assertCreated()->assertJsonPath('data.is_share_mode', false);

        // 3. Simpan Insight 3 Lapis + Multi-Sosok (insight_sosok) + Hierarchical Rating Auto (rata-rata 4.5 -> 5 Sangat Baik)
        $article = Article::create([
            'slug' => 'kajian-mbg-' . uniqid(),
            'title' => 'Kajian Kesiapan Program Strategis Nasional',
            'category' => 'kebijakan',
            'published_at' => now()->format('Y-m-d'),
            'status' => 'terbit',
        ]);

        $storeRes = $this->actingAs($admin)->postJson('/api/cms/data-grafik', [
            'title' => 'Kesiapan Koordinasi Program Strategis',
            'aspek_evaluasi' => 'Program Strategis',
            'description' => 'Pemetaan kesiapan lintas kementerian.',
            'source_type' => 'internal',
            'article_id' => $article->id,
            'sosok_ids' => [$sosok1->id, $sosok2->id, $sosokDraft->id],
            'unit' => '%',
            'is_share_mode' => true,
            'verdict_mode' => 'auto',
            'verdict_basis' => 'Survei panel ahli ISF Kuartal I.',
            'is_sample' => false,
            'status' => 'terbit',
            'data' => [
                [
                    'label' => 'Budi Teknokrat',
                    'role_label' => 'Kesiapan Teknis',
                    'sosok_id' => $sosok1->id,
                    'row_verdict' => 'Sangat Baik',
                    'row_note' => 'SOP teknis paling siap diuji coba.',
                    'value' => 82,
                ],
                [
                    'label' => 'Sri Fiskal',
                    'role_label' => 'Skema Anggaran',
                    'sosok_id' => $sosok2->id,
                    'row_verdict' => 'Baik',
                    'row_note' => 'Alokasi anggaran sudah terpetakan.',
                    'value' => 76,
                ],
            ],
        ])->assertCreated();

        $chartId = (int) $storeRes->json('data.id');
        $this->assertSame('Program Strategis', $storeRes->json('data.aspek_evaluasi'));
        $this->assertSame('Sangat Baik', $storeRes->json('data.overall_verdict'));
        $this->assertDatabaseHas('insight_sosok', ['insight_id' => $chartId, 'sosok_id' => $sosok1->id]);

        // 4. Publik artikel & arsip /insight memuat 3 lapis, hanya tokoh terbit, dan filter aspek bekerja
        $pubArticle = $this->getJson("/api/isf/artikel/{$article->slug}")->assertOk();
        $pubArticle->assertJsonPath('data.insight.aspekEvaluasi', 'Program Strategis')
            ->assertJsonPath('data.insight.verdict.label', 'Sangat Baik')
            ->assertJsonPath('data.insight.verdict.basis', 'Survei panel ahli ISF Kuartal I.')
            ->assertJsonPath('data.insight.data.0.sosok.slug', $sosok1->slug)
            ->assertJsonPath('data.insight.data.0.row_verdict', 'Sangat Baik');

        $publicSosokSlugs = collect($pubArticle->json('data.insight.sosoks'))->pluck('slug')->all();
        $this->assertContains($sosok1->slug, $publicSosokSlugs);
        $this->assertContains($sosok2->slug, $publicSosokSlugs);
        $this->assertNotContains($sosokDraft->slug, $publicSosokSlugs);

        // 5. Mode Manual Override + isolasi is_sample=true
        $this->actingAs($admin)->putJson("/api/cms/data-grafik/{$chartId}", [
            'title' => 'Kesiapan Koordinasi Program Strategis',
            'aspek_evaluasi' => 'Program Strategis',
            'source_type' => 'internal',
            'article_id' => $article->id,
            'sosok_ids' => [$sosok1->id],
            'unit' => '%',
            'is_share_mode' => true,
            'verdict_mode' => 'manual',
            'overall_verdict' => 'Biasa Saja',
            'verdict_basis' => 'Penetapan redaksi karena kendala koordinasi.',
            'status' => 'terbit',
            'data' => [
                ['label' => 'Budi Teknokrat', 'row_verdict' => 'Sangat Baik', 'value' => 82],
            ],
        ])->assertOk()->assertJsonPath('data.overall_verdict', 'Biasa Saja');

        $insightApi = $this->getJson('/api/isf/insight?aspek=' . urlencode('Program Strategis'))->assertOk();
        $this->assertTrue(collect($insightApi->json('data'))->contains(fn ($c) => (int) $c['id'] === $chartId));
        $this->assertContains('Program Strategis', $insightApi->json('aspekOptions'));

        // Tandai is_sample=true -> terisolasi dari /api/isf/insight & /api/isf/artikel/{slug}
        Chart::query()->whereKey($chartId)->update(['is_sample' => true]);
        $this->getJson('/api/isf/insight?aspek=' . urlencode('Program Strategis'))
            ->assertOk()
            ->assertJsonMissing(['id' => (string) $chartId]);
    }

    public function test_internal_insight_without_article_id_ignores_stale_read_more_url(): void
    {
        $chart = Chart::create([
            'title' => 'Insight Tanpa Artikel Tertaut',
            'description' => 'Harus menuju halaman /insight, bukan artikel lama.',
            'source_type' => 'internal',
            'article_id' => null,
            'read_more_url' => '/artikel/politik/artikel-tidak-nyambung',
            'unit' => '%',
            'sector' => 'nasional',
            'data' => [['label' => 'Setuju', 'value' => 60]],
            'is_beranda' => true,
            'is_sample' => false,
            'order' => 1,
            'status' => 'terbit',
        ]);

        $this->getJson('/api/isf/insight')
            ->assertOk()
            ->assertJsonPath('data.0.id', (string) $chart->id)
            ->assertJsonPath('data.0.readMoreUrl', '');
    }

    public function test_article_status_draf_or_hide_auto_detaches_priority_slots(): void
    {
        $admin = $this->createSuperAdmin();

        $article = Article::create([
            'user_id' => $admin->id,
            'slug' => 'uji-detach-' . uniqid(),
            'title' => 'Artikel Uji Auto Detach',
            'category' => 'politik',
            'published_at' => now()->format('Y-m-d'),
            'status' => 'terbit',
            'is_hidden' => false,
            'is_hero' => true,
            'hero_order' => 1,
            'show_in_running_text' => true,
            'running_text_order' => 1,
            'show_in_top_rank' => true,
            'top_rank_order' => 1,
        ]);

        // 1. Ubah status menjadi draf -> otomatis melepaskan Top News, Running Text, dan Top Artikel
        $article->update(['status' => 'draf']);
        $fresh = $article->fresh();
        $this->assertFalse($fresh->is_hero);
        $this->assertNull($fresh->hero_order);
        $this->assertFalse($fresh->show_in_running_text);
        $this->assertNull($fresh->running_text_order);
        $this->assertFalse($fresh->show_in_top_rank);
        $this->assertNull($fresh->top_rank_order);

        // 2. Terbitkan ulang dan pasang slot lagi, lalu set is_hidden = true -> juga otomatis terlepas
        $article->update([
            'status' => 'terbit',
            'is_hidden' => false,
            'is_hero' => true,
            'hero_order' => 1,
            'show_in_running_text' => true,
            'running_text_order' => 1,
            'show_in_top_rank' => true,
            'top_rank_order' => 1,
        ]);

        $article->update(['is_hidden' => true]);
        $hiddenFresh = $article->fresh();
        $this->assertFalse($hiddenFresh->is_hero);
        $this->assertFalse($hiddenFresh->show_in_running_text);
        $this->assertFalse($hiddenFresh->show_in_top_rank);
    }

    public function test_cms_artikel_index_filters_by_category_for_baca_juga_dropdown(): void
    {
        $admin = $this->createSuperAdmin();

        $hukumArt = Article::create([
            'slug' => 'uji-cat-hukum-' . uniqid(),
            'title' => 'Artikel Kategori Hukum Uji',
            'category' => 'hukum',
            'published_at' => now()->format('Y-m-d'),
            'status' => 'terbit',
        ]);
        $politikArt = Article::create([
            'slug' => 'uji-cat-politik-' . uniqid(),
            'title' => 'Artikel Kategori Politik Uji',
            'category' => 'politik',
            'published_at' => now()->format('Y-m-d'),
            'status' => 'terbit',
        ]);

        $res = $this->actingAs($admin)
            ->getJson('/api/cms/artikel?category=hukum&status=terbit&per_page=100')
            ->assertOk();

        $ids = collect($res->json('data'))->pluck('id')->all();
        $this->assertContains($hukumArt->id, $ids);
        $this->assertNotContains($politikArt->id, $ids);
    }

    public function test_sectors_ihsg_endpoint_parses_daily_response(): void
    {
        \Illuminate\Support\Facades\Cache::forget(\App\Services\Isf\SectorsIhsgService::CACHE_KEY);
        \Illuminate\Support\Facades\Cache::forget(\App\Services\Isf\SectorsIhsgService::CACHE_KEY . ':stale');

        $tsPrev = strtotime('2026-12-24 16:00:00 Asia/Jakarta');
        $tsCurr = strtotime('2026-12-26 16:00:00 Asia/Jakarta');

        \Illuminate\Support\Facades\Http::fake([
            'https://query1.finance.yahoo.com/v8/finance/chart/%5EJKSE*' => \Illuminate\Support\Facades\Http::response([
                'chart' => [
                    'result' => [[
                        'meta' => [
                            'symbol' => '^JKSE',
                            'regularMarketPrice' => 7585.35,
                            'regularMarketTime' => $tsCurr,
                            'chartPreviousClose' => 7400.00,
                        ],
                        'timestamp' => [$tsPrev, $tsCurr],
                        'indicators' => [
                            'quote' => [[
                                'close' => [7510.25, 7585.35],
                            ]],
                        ],
                    ]],
                ],
            ], 200),
            'https://query1.finance.yahoo.com/v8/finance/chart/IDR%3DX*' => \Illuminate\Support\Facades\Http::response([
                'chart' => [
                    'result' => [[
                        'meta' => [
                            'symbol' => 'IDR=X',
                            'regularMarketPrice' => 16245.50,
                            'regularMarketTime' => $tsCurr,
                            'chartPreviousClose' => 16180.00,
                        ],
                        'timestamp' => [$tsPrev, $tsCurr],
                        'indicators' => [
                            'quote' => [[
                                'close' => [16200.00, 16245.50],
                            ]],
                        ],
                    ]],
                ],
            ], 200),
        ]);

        $res = $this->getJson('/api/isf/ihsg');
        $res->assertOk()
            ->assertJsonPath('data.is_live', true)
            ->assertJsonPath('data.ihsg_trend', 'up')
            ->assertJsonPath('data.ihsg_value', '7.585')
            ->assertJsonPath('data.ihsg_change', '+1.0%')
            ->assertJsonPath('data.usd_idr_value', '16.246')
            ->assertJsonPath('data.updated_date', '2026-12-26');

        // Bersihkan cache agar nilai uji palsu tidak tersisa di runtime aplikasi lokal.
        \Illuminate\Support\Facades\Cache::forget(\App\Services\Isf\SectorsIhsgService::CACHE_KEY);
        \Illuminate\Support\Facades\Cache::forget(\App\Services\Isf\SectorsIhsgService::CACHE_KEY . ':stale');
    }

    public function test_user_role_cannot_access_cms_or_fill_survey_but_can_rate_sosok_save_like_and_use_portal(): void
    {
        \Spatie\Permission\Models\Role::firstOrCreate(['name' => 'user', 'guard_name' => 'web']);
        \Spatie\Permission\Models\Role::firstOrCreate(['name' => 'member', 'guard_name' => 'web']);

        $regularUser = \App\Models\User::create([
            'name' => 'Pembaca Biasa',
            'email' => 'user_only_' . uniqid() . '@example.com',
            'password' => \Illuminate\Support\Facades\Hash::make('Password123'),
            'email_verified_at' => now(),
            'allowed_features' => [],
        ]);
        $regularUser->assignRole('user');

        $memberUser = \App\Models\User::create([
            'name' => 'Member Resmi',
            'email' => 'member_ok_' . uniqid() . '@example.com',
            'password' => \Illuminate\Support\Facades\Hash::make('Password123'),
            'email_verified_at' => now(),
            'allowed_features' => ['artikel'],
        ]);
        $memberUser->assignRole('member');

        $article = Article::create([
            'slug' => 'artikel-user-test-' . uniqid(),
            'title' => 'Artikel Uji Role User',
            'category' => 'politik',
            'body' => '<p>Konten artikel uji.</p>',
            'published_at' => now()->format('Y-m-d'),
            'status' => 'terbit',
        ]);

        $tokoh = Tokoh::create([
            'slug' => 'tokoh-user-test-' . uniqid(),
            'name' => 'Tokoh Uji Role User',
            'position' => 'Analis Senior',
            'role_category' => 'eksekutif-birokrat',
            'role_categories' => ['eksekutif-birokrat'],
            'stats' => [['label' => 'Kajian', 'value' => 3]],
            'skor_value' => 75,
            'skor_period' => 'Pekan 52 / 2026',
            'skor_explanation' => 'Kinerja stabil.',
            'matrix_columns' => ['Kebijakan'],
            'matrix_rows' => [],
            'related_articles' => [],
            'calendar_year' => 2026,
            'calendar_month' => 12,
            'calendar_events' => [],
            'status' => 'terbit',
        ]);

        $survey = \App\Models\Isf\Survey::create([
            'slug' => 'survei-user-block-' . uniqid(),
            'title' => 'Survei Uji Khusus Member',
            'institution' => 'ISF Riset',
            'topic' => 'politik',
            'status' => 'terbit',
            'release_date' => now(),
            'is_member_active' => true,
            'mode_survei' => 'member_poll',
            'questions' => [
                ['id' => 'q1', 'type' => 'radio', 'question' => 'Pilihan 1?', 'required' => true, 'options' => ['Ya', 'Tidak']],
            ],
        ]);

        // 1. Role 'user' ditolak (403) pada modul CMS & laporan & survei
        $this->actingAs($regularUser)->get('/cms')->assertRedirect('/anggota');
        $this->actingAs($regularUser)->get('/cms/dashboard')->assertForbidden();
        $this->actingAs($regularUser)->get('/cms/artikel')->assertForbidden();
        $this->actingAs($regularUser)->get('/cms/laporan-member')->assertForbidden();
        $this->actingAs($regularUser)->getJson('/api/cms/artikel')->assertForbidden();
        $this->actingAs($regularUser)->getJson('/api/cms/aktifitas')->assertForbidden();
        $this->actingAs($regularUser)->getJson('/api/cms/laporan-member')->assertForbidden();

        // 2. Role 'user' TIDAK BOLEH isi survei (draft maupun submit -> 403), sedangkan 'member' BOLEH
        $this->actingAs($regularUser)->getJson("/api/isf/member/survei/{$survey->id}")
            ->assertOk()
            ->assertJsonPath('can_participate', false);

        $this->actingAs($regularUser)->postJson("/api/isf/member/survei/{$survey->id}/draft", [
            'answers' => ['q1' => 'Ya'],
            'demographics' => ['age' => '25-34', 'domicile' => 'DKI Jakarta', 'profession' => 'Swasta'],
        ])->assertForbidden();

        $this->actingAs($regularUser)->postJson("/api/isf/member/survei/{$survey->id}/submit", [
            'answers' => ['q1' => 'Ya'],
            'demographics' => ['age' => '25-34', 'domicile' => 'DKI Jakarta', 'profession' => 'Swasta'],
        ])->assertForbidden();

        $this->actingAs($memberUser)->postJson("/api/isf/member/survei/{$survey->id}/draft", [
            'answers' => ['q1' => 'Ya'],
            'demographics' => ['age' => '25-34', 'domicile' => 'DKI Jakarta', 'profession' => 'Swasta'],
        ])->assertOk();

        // 3. Role 'user' BISA memberi rating/ulasan sosok, like & simpan konten, dan akses Portal Anggota (aktivitas & profil)
        $this->actingAs($regularUser)->postJson("/api/isf/sosok/{$tokoh->slug}/ulasan", [
            'rating' => 5,
            'body' => 'Ulasan positif dari pengguna umum terdaftar.',
            'is_anonymous' => false,
        ])->assertStatus(201);

        $this->actingAs($regularUser)->postJson('/api/isf/member/interactions/toggle', [
            'item_type' => 'artikel',
            'action_type' => 'save',
            'item_id' => $article->id,
        ])->assertOk()->assertJsonPath('active', true);

        $this->actingAs($regularUser)->postJson('/api/isf/member/interactions/toggle', [
            'item_type' => 'sosok',
            'action_type' => 'like',
            'item_id' => $tokoh->id,
        ])->assertOk()->assertJsonPath('active', true);

        $this->actingAs($regularUser)->getJson('/api/isf/member/interactions/summary')
            ->assertOk()
            ->assertJsonPath('is_member', false)
            ->assertJsonPath('can_save_like', true)
            ->assertJsonPath('can_fill_survey', false);

        $this->actingAs($regularUser)->getJson('/api/isf/profile')->assertOk()->assertJsonPath('data.roles.0', 'user');
        $this->actingAs($regularUser)->getJson('/api/isf/member/activities')->assertOk();
        $this->actingAs($regularUser)->getJson('/api/isf/anggota')->assertOk();
    }

    public function test_user_role_inertia_login_redirects_via_inertia_location_instead_of_blank_302_html(): void
    {
        \Spatie\Permission\Models\Role::firstOrCreate(['name' => 'user', 'guard_name' => 'web']);

        $regularUser = \App\Models\User::create([
            'name' => 'User Login Redirect Test',
            'email' => 'user_login_redirect_' . uniqid() . '@example.com',
            'password' => \Illuminate\Support\Facades\Hash::make('Password123'),
            'email_verified_at' => now(),
            'allowed_features' => [],
        ]);
        $regularUser->assignRole('user');

        // Login murni dari /login (mengirim header X-Inertia: true seperti Login.vue) -> harus 409 X-Inertia-Location ke /anggota
        $res = $this->post('/login', [
            'email' => $regularUser->email,
            'password' => 'Password123',
        ], [
            'X-Inertia' => 'true',
        ]);

        $res->assertStatus(409);
        $this->assertStringEndsWith('/anggota', (string) $res->headers->get('X-Inertia-Location'));

        // Browser mengikuti X-Inertia-Location dengan navigasi GET penuh tanpa header X-Inertia -> /anggota harus 200
        $this->get('/anggota')->assertOk();

        // Logout lalu login dengan query ?redirect=/beranda -> harus 409 X-Inertia-Location ke /beranda
        $this->post('/logout');
        $resWithRedirect = $this->post('/login?redirect=/beranda', [
            'email' => $regularUser->email,
            'password' => 'Password123',
        ], [
            'X-Inertia' => 'true',
        ]);

        $resWithRedirect->assertStatus(409);
        $this->assertStringEndsWith('/beranda', (string) $resWithRedirect->headers->get('X-Inertia-Location'));
    }
}
