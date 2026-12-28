<?php

namespace Tests\Feature;

use App\Models\Isf\Survey;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class IsfSurveiTest extends TestCase
{
    use DatabaseTransactions;

    private function createAdminUser(array $features = ['survei']): User
    {
        return User::create([
            'name' => 'Editor Survei',
            'email' => 'editor-survei-' . uniqid() . '@example.test',
            'password' => Hash::make('secret123'),
            'allowed_features' => $features,
        ]);
    }

    public function test_survei_web_routes_return_ok(): void
    {
        $survey = Survey::create([
            'title' => 'Survei Kepuasan Publik ' . uniqid(),
            'slug' => 'survei-kepuasan-publik-' . uniqid(),
            'institution' => 'ISF Riset Strategis',
            'is_isf' => true,
            'topic' => 'politik',
            'region' => 'nasional',
            'sample_size' => 1200,
            'status' => 'terbit',
        ]);

        $resIndex = $this->get('/survei');
        $resIndex->assertOk();

        $resDetail = $this->get("/survei/{$survey->slug}");
        $resDetail->assertOk();

        $resIsi = $this->get("/survei/{$survey->slug}/isi");
        $resIsi->assertOk();

        $resSelesai = $this->get("/survei/{$survey->slug}/selesai");
        $resSelesai->assertOk();
    }

    public function test_public_survei_api_structure_and_filtering(): void
    {
        $surveyPolitik = Survey::create([
            'title' => 'Survei Politik Nasional ' . uniqid(),
            'slug' => 'survei-politik-nasional-' . uniqid(),
            'institution' => 'Litbang Kebijakan',
            'is_isf' => false,
            'topic' => 'politik',
            'region' => 'nasional',
            'sample_size' => 1200,
            'margin_of_error' => '±2.8%',
            'headline_stat_value' => '72.4%',
            'headline_stat_label' => 'Kepuasan Kabinet',
            'status' => 'terbit',
            'order' => 1,
        ]);

        $surveyEkonomiJawa = Survey::create([
            'title' => 'Survei Daya Beli Jawa ' . uniqid(),
            'slug' => 'survei-daya-beli-jawa-' . uniqid(),
            'institution' => 'ISF Riset',
            'is_isf' => true,
            'topic' => 'ekonomi',
            'region' => 'jawa',
            'sample_size' => 1500,
            'margin_of_error' => '±2.5%',
            'headline_stat_value' => '61.8%',
            'headline_stat_label' => 'Sentimen Konsumen',
            'status' => 'terbit',
            'order' => 2,
        ]);

        // 1. General list
        $res = $this->getJson('/api/isf/survei');
        $res->assertOk();
        $res->assertJsonStructure([
            'rubrik' => [
                'key',
                'title',
                'label',
                'description',
                'topics',
                'regions',
                'activeTopic',
                'activeRegion',
            ],
            'featuredSurvey',
            'surveys',
            'meta' => [
                'currentPage',
                'lastPage',
                'total',
                'perPage',
            ],
        ]);

        // 2. Filter by topic (ekonomi)
        $resEkonomi = $this->getJson('/api/isf/survei?isu=ekonomi');
        $resEkonomi->assertOk();
        $resEkonomi->assertJsonFragment(['slug' => $surveyEkonomiJawa->slug]);
        $resEkonomi->assertJsonMissing(['slug' => $surveyPolitik->slug]);

        // 3. Filter by region (nasional)
        $resNasional = $this->getJson('/api/isf/survei?wilayah=nasional');
        $resNasional->assertOk();
        $resNasional->assertJsonFragment(['slug' => $surveyPolitik->slug]);
        $resNasional->assertJsonMissing(['slug' => $surveyEkonomiJawa->slug]);

        // 4. Search query (q=Daya Beli)
        $resSearch = $this->getJson('/api/isf/survei?q=Daya+Beli');
        $resSearch->assertOk();
        $resSearch->assertJsonFragment(['slug' => $surveyEkonomiJawa->slug]);
        $resSearch->assertJsonMissing(['slug' => $surveyPolitik->slug]);
    }

    public function test_public_survei_detail_api(): void
    {
        $chartData = [
            'segments' => [
                [
                    'key' => 'overall',
                    'label' => 'Keseluruhan',
                    'items' => [
                        ['label' => 'Puas', 'value' => 74.0, 'color' => '#16a34a'],
                        ['label' => 'Tidak Puas', 'value' => 26.0, 'color' => '#dc2626'],
                    ],
                ],
            ],
        ];

        $survey = Survey::create([
            'title' => 'Survei Reformasi Hukum ' . uniqid(),
            'slug' => 'survei-reformasi-hukum-' . uniqid(),
            'institution' => 'ISF Riset Strategis',
            'is_isf' => true,
            'topic' => 'hukum',
            'region' => 'nasional',
            'sample_size' => 1200,
            'margin_of_error' => '±2.8%',
            'confidence_level' => '95%',
            'sampling_method' => 'Multistage Random Sampling',
            'interview_method' => 'Wawancara Tatap Muka',
            'headline_stat_value' => '58.5%',
            'headline_stat_label' => 'Optimisme Reformasi Peradilan',
            'headline_stat_comparison' => '+5.1% YoY',
            'summary' => 'Ringkasan survei hukum.',
            'expert_analysis' => 'Analisis komprehensif oleh peneliti ISF.',
            'chart_data' => $chartData,
            'pdf_path' => '/docs/survei/hukum-2026.pdf',
            'pdf_size' => '2.5 MB',
            'status' => 'terbit',
        ]);

        $res = $this->getJson("/api/isf/survei/{$survey->slug}");
        $res->assertOk();
        $res->assertJsonStructure([
            'survey' => [
                'id',
                'title',
                'slug',
                'institution',
                'is_isf',
                'topic',
                'region',
                'headline_stat_value',
                'headline_stat_label',
                'sample_size',
                'margin_of_error',
                'confidence_level',
                'sampling_method',
                'summary',
                'expert_analysis',
                'chart_data',
                'pdf_path',
                'pdf_size',
            ],
            'relatedSurveys',
        ]);

        $this->assertEquals('58.5%', $res->json('survey.headline_stat_value'));
        $this->assertEquals(1200, $res->json('survey.sample_size'));
        $this->assertEquals('2.5 MB', $res->json('survey.pdf_size'));

        // Non-existent slug returns 404
        $res404 = $this->getJson('/api/isf/survei/slug-palsu-' . uniqid());
        $res404->assertNotFound();
    }

    public function test_cms_survey_acl_and_crud(): void
    {
        $unauthorizedUser = $this->createAdminUser(['artikel']); // No 'survei' feature
        $authorizedUser = $this->createAdminUser(['survei']);

        // 1. Unauthorized user cannot access CMS survei API
        $this->actingAs($unauthorizedUser)
            ->getJson('/api/cms/survei')
            ->assertForbidden();

        // 2. Authorized user can list surveys
        $this->actingAs($authorizedUser)
            ->getJson('/api/cms/survei')
            ->assertOk();

        // 3. Authorized user creates a new survey
        $createPayload = [
            'title' => 'Survei Tata Kelola Baru ' . uniqid(),
            'slug' => 'survei-tata-kelola-' . uniqid(),
            'institution' => 'Lembaga Riset Independen',
            'thumbnail_url' => '/images/survei/survei-politik.jpg',
            'is_isf' => false,
            'topic' => 'politik',
            'region' => 'nasional',
            'survey_period' => '1 - 10 November 2026',
            'release_date' => '2026-11-12',
            'sample_size' => 1200,
            'margin_of_error' => '±2.83%',
            'confidence_level' => '95%',
            'sampling_method' => 'Multistage Random',
            'interview_method' => 'Tatap Muka',
            'headline_stat_value' => '65.2%',
            'headline_stat_label' => 'Tingkat Kepercayaan',
            'headline_stat_comparison' => '+3.0%',
            'summary' => 'Ringkasan temuan',
            'expert_analysis' => 'Analisis mendalam',
            'chart_data' => [
                'segments' => [
                    [
                        'key' => 'overall',
                        'label' => 'Keseluruhan',
                        'items' => [
                            ['label' => 'Percaya', 'value' => 65.2],
                            ['label' => 'Kurang Percaya', 'value' => 34.8],
                        ],
                    ],
                ],
            ],
            'pdf_path' => '/docs/survei/tata-kelola.pdf',
            'pdf_size' => '1.8 MB',
            'order' => 5,
            'is_featured' => true,
            'status' => 'terbit',
        ];

        $createRes = $this->actingAs($authorizedUser)
            ->postJson('/api/cms/survei', $createPayload);
        $createRes->assertCreated();
        $newId = $createRes->json('data.id');
        $this->assertNotNull($newId);

        // 4. Authorized user gets the survey
        $getRes = $this->actingAs($authorizedUser)
            ->getJson("/api/cms/survei/{$newId}");
        $getRes->assertOk();
        $this->assertEquals($createPayload['title'], $getRes->json('data.title'));
        $this->assertEquals('/images/survei/survei-politik.jpg', $getRes->json('data.thumbnail_url'));

        // 5. Authorized user updates the survey
        $updateRes = $this->actingAs($authorizedUser)
            ->putJson("/api/cms/survei/{$newId}", array_merge($createPayload, [
                'title' => 'Survei Tata Kelola Diperbarui',
                'headline_stat_value' => '68.0%',
            ]));
        $updateRes->assertOk();
        $this->assertEquals('Survei Tata Kelola Diperbarui', $updateRes->json('data.title'));

        // 6. Authorized user deletes the survey
        $deleteRes = $this->actingAs($authorizedUser)
            ->deleteJson("/api/cms/survei/{$newId}");
        $deleteRes->assertNoContent();

        $this->assertNull(Survey::find($newId));
    }

    public function test_member_poll_mode_hides_stats_and_enforces_four_pillar_channeling_and_closing(): void
    {
        $pollPolitik = Survey::create([
            'title' => 'Polling Reformasi Parlemen ' . uniqid(),
            'slug' => 'polling-reformasi-parlemen-' . uniqid(),
            'institution' => 'ISF Riset',
            'is_isf' => true,
            'topic' => 'politik',
            'region' => 'jawa',
            'release_date' => now()->addDays(2)->toDateString(),
            'is_member_active' => true,
            'mode_survei' => 'member_poll',
            'result_visibility' => 'hidden_until_closed',
            'is_closed' => false,
            'headline_stat_value' => '81.2%',
            'headline_stat_label' => 'Rahasia Sebelum Ditutup',
            'sample_size' => 500,
            'chart_data' => [
                'segments' => [
                    ['key' => 'overall', 'label' => 'Overall', 'items' => [['label' => 'Setuju', 'value' => 81.2]]],
                ],
            ],
            'questions' => [
                ['id' => 'q1', 'type' => 'scale', 'question' => 'Setuju?', 'required' => true],
            ],
            'status' => 'terbit',
        ]);

        $pollEkonomi = Survey::create([
            'title' => 'Polling Ekonomi Fiskal ' . uniqid(),
            'slug' => 'polling-ekonomi-fiskal-' . uniqid(),
            'institution' => 'ISF Riset',
            'is_isf' => true,
            'topic' => 'ekonomi',
            'region' => 'nasional',
            'release_date' => now()->addDays(2)->toDateString(),
            'is_member_active' => true,
            'mode_survei' => 'member_poll',
            'result_visibility' => 'hidden_until_closed',
            'is_closed' => false,
            'status' => 'terbit',
        ]);

        $detail = $this->getJson("/api/isf/survei/{$pollPolitik->slug}");
        $detail->assertOk();
        $detail->assertJsonPath('can_view_results', false);
        $detail->assertJsonPath('survey.headline_stat_value', null);
        $detail->assertJsonPath('survey.sample_size', null);
        $detail->assertJsonPath('survey.chart_data.segments', []);
        $detail->assertJsonPath('survey.region_label', 'Pulau Jawa');
        $detail->assertJsonPath('survey.channel_key', 'politik');

        // Kanal Politik memuat survei topik politik, Kanal Kebijakan Publik memuat survei topik ekonomi
        $this->getJson('/api/isf/politik')
            ->assertOk()
            ->assertJsonFragment(['slug' => $pollPolitik->slug])
            ->assertJsonMissing(['slug' => $pollEkonomi->slug]);

        $this->getJson('/api/isf/kebijakan-publik')
            ->assertOk()
            ->assertJsonFragment(['slug' => $pollEkonomi->slug]);

        // Saat polling ditutup, pengiriman jawaban baru ditolak
        $pollPolitik->update(['is_closed' => true]);
        $member = $this->createAdminUser([]);
        $this->actingAs($member)
            ->postJson("/api/isf/member/survei/{$pollPolitik->id}/submit", [
                'answers' => ['q1' => 8],
                'demographics' => ['age' => '28-43', 'domicile' => 'DKI Jakarta', 'profession' => 'Lainnya'],
            ])
            ->assertStatus(422);
    }

    public function test_super_admin_only_can_toggle_hide_member_article_and_exclude_from_public(): void
    {
        \Spatie\Permission\Models\Role::firstOrCreate(['name' => 'super-admin', 'guard_name' => 'web']);
        \Spatie\Permission\Models\Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);

        $superAdmin = $this->createAdminUser(['surat_pembaca']);
        $superAdmin->assignRole('super-admin');

        $admin = $this->createAdminUser(['surat_pembaca']);
        $admin->assignRole('admin');

        $pendingLetter = \App\Models\Isf\Letter::create([
            'sender_name' => 'Member Pending',
            'sender_email' => 'pending-' . uniqid() . '@example.test',
            'title' => 'Artikel Pending Belum Disetujui',
            'slug' => 'artikel-pending-' . uniqid(),
            'category' => 'opini',
            'body' => '<p>Konten pending.</p>',
            'moderation_status' => 'pending',
            'status' => 'draft',
            'is_hidden' => false,
        ]);

        // Pending tidak dapat di-toggle hide walau super-admin
        $this->actingAs($superAdmin)
            ->postJson("/api/cms/surat-pembaca/{$pendingLetter->id}/toggle-hide")
            ->assertStatus(422);

        $slug = 'artikel-member-hide-' . uniqid();
        $letter = \App\Models\Isf\Letter::create([
            'sender_name' => 'Anggota Penulis',
            'sender_email' => 'anggota-hide-' . uniqid() . '@example.test',
            'title' => 'Artikel Member Uji Visibilitas Unik',
            'slug' => $slug,
            'category' => 'opini',
            'subcategory' => 'politik',
            'body' => '<p>Isi artikel member.</p>',
            'moderation_status' => 'disetujui',
            'status' => 'terbit',
            'is_hidden' => false,
        ]);

        $article = \App\Models\Isf\Article::create([
            'title' => 'Artikel Member Uji Visibilitas Unik',
            'slug' => $slug,
            'category' => 'opini',
            'subcategory' => 'politik',
            'published_at' => now()->toDateString(),
            'summary' => 'Ringkasan uji.',
            'body' => '<p>Isi artikel member.</p>',
            'status' => 'terbit',
            'is_by_member' => true,
            'is_hidden' => false,
        ]);

        // Role admin biasa tidak boleh toggle hide (403)
        $this->actingAs($admin)
            ->postJson("/api/cms/surat-pembaca/{$letter->id}/toggle-hide")
            ->assertForbidden();

        // Super Admin berhasil menyembunyikan
        $this->actingAs($superAdmin)
            ->postJson("/api/cms/surat-pembaca/{$letter->id}/toggle-hide")
            ->assertOk()
            ->assertJsonPath('data.is_hidden', true);

        $this->assertTrue((bool) $article->fresh()->is_hidden);

        // Artikel berstatus hide dan draft ditolak saat diset ke Top News, Running Text, maupun Top Artikel
        $superAdminArtikel = $this->createAdminUser(['artikel']);
        $superAdminArtikel->assignRole('super-admin');

        $this->actingAs($superAdminArtikel)->postJson("/api/cms/artikel/{$article->id}/hero")->assertStatus(422);
        $this->actingAs($superAdminArtikel)->postJson("/api/cms/artikel/{$article->id}/toggle-running-text")->assertStatus(422);
        $this->actingAs($superAdminArtikel)->postJson("/api/cms/artikel/{$article->id}/toggle-top-rank")->assertStatus(422);

        $draftArticle = \App\Models\Isf\Article::create([
            'title' => 'Artikel Draf Tidak Bisa Tayang',
            'slug' => 'artikel-draf-' . uniqid(),
            'category' => 'politik',
            'published_at' => now()->format('Y-m-d'),
            'status' => 'draf',
        ]);
        $this->actingAs($superAdminArtikel)->postJson("/api/cms/artikel/{$draftArticle->id}/hero")->assertStatus(422);
        $this->actingAs($superAdminArtikel)->postJson("/api/cms/artikel/{$draftArticle->id}/toggle-running-text")->assertStatus(422);
        $this->actingAs($superAdminArtikel)->postJson("/api/cms/artikel/{$draftArticle->id}/toggle-top-rank")->assertStatus(422);

        // Tidak tampil di detail, opini publik, maupun hasil pencarian (/api/isf/search)
        $this->getJson("/api/isf/artikel/{$slug}")->assertNotFound();
        $this->getJson('/api/isf/opini-publik')->assertJsonMissing(['slug' => $slug]);
        $this->getJson('/api/isf/search?q=Visibilitas+Unik')->assertOk()->assertJsonMissing(['title' => 'Artikel Member Uji Visibilitas Unik']);

        // Di CMS Artikel muncul pada filter status=hide dan tidak muncul pada status=terbit
        $this->actingAs($superAdminArtikel)
            ->getJson('/api/cms/artikel?status=hide')
            ->assertOk()
            ->assertJsonFragment(['slug' => $slug]);
        $this->actingAs($superAdminArtikel)
            ->getJson('/api/cms/artikel?status=terbit')
            ->assertOk()
            ->assertJsonMissing(['slug' => $slug]);

        // Super Admin tampilkan kembali
        $this->actingAs($superAdmin)
            ->postJson("/api/cms/surat-pembaca/{$letter->id}/toggle-hide")
            ->assertOk()
            ->assertJsonPath('data.is_hidden', false);

        $this->getJson("/api/isf/artikel/{$slug}")->assertOk();
        $this->getJson('/api/isf/search?q=Visibilitas+Unik')->assertOk()->assertJsonFragment(['title' => 'Artikel Member Uji Visibilitas Unik']);
    }

    public function test_hukum_kebijakan_and_opini_publik_support_search_and_date_filters(): void
    {
        $hukumMatch = \App\Models\Isf\Article::create([
            'title' => 'Analisis Putusan Uji Unik Hukum',
            'slug' => 'analisis-hukum-unik-' . uniqid(),
            'category' => 'hukum',
            'subcategory' => 'putusan',
            'published_at' => '2026-12-10',
            'summary' => 'Ringkasan putusan hukum.',
            'body' => '<p>Konten</p>',
            'status' => 'terbit',
        ]);
        $kebijakanMatch = \App\Models\Isf\Article::create([
            'title' => 'Strategi Fiskal Hijau Unik',
            'slug' => 'strategi-fiskal-unik-' . uniqid(),
            'category' => 'kebijakan',
            'subcategory' => 'ekonomi',
            'published_at' => '2026-12-11',
            'summary' => 'Ringkasan fiskal.',
            'body' => '<p>Konten</p>',
            'status' => 'terbit',
        ]);
        $opiniMatch = \App\Models\Isf\Article::create([
            'title' => 'Opini Korupsi Tata Kelola Unik',
            'slug' => 'opini-korupsi-unik-' . uniqid(),
            'category' => 'opini',
            'subcategory' => 'korupsi',
            'published_at' => '2026-12-12',
            'summary' => 'Ringkasan opini.',
            'body' => '<p>Konten</p>',
            'status' => 'terbit',
        ]);

        $this->getJson('/api/isf/hukum?q=Putusan+Uji+Unik&date=2026-12-10')
            ->assertOk()
            ->assertJsonFragment(['slug' => $hukumMatch->slug]);
        $this->getJson('/api/isf/hukum?date=2026-12-11')
            ->assertOk()
            ->assertJsonMissing(['slug' => $hukumMatch->slug]);

        $this->getJson('/api/isf/kebijakan-publik?q=Fiskal+Hijau+Unik&date=2026-12-11')
            ->assertOk()
            ->assertJsonFragment(['slug' => $kebijakanMatch->slug]);
        $this->getJson('/api/isf/opini-publik?q=Korupsi+Tata+Kelola&date=2026-12-12')
            ->assertOk()
            ->assertJsonFragment(['slug' => $opiniMatch->slug]);
    }

    public function test_completed_survey_is_excluded_from_public_data_survei_for_member(): void
    {
        $member = User::create([
            'name' => 'Member Selesai Survei',
            'email' => 'member-selesai-' . uniqid() . '@example.test',
            'password' => Hash::make('secret123'),
        ]);

        $completedSurvey = Survey::create([
            'title' => 'Survei Sudah Dijawab Unik',
            'slug' => 'survei-sudah-dijawab-' . uniqid(),
            'institution' => 'ISF',
            'topic' => 'politik',
            'region' => 'nasional',
            'is_member_active' => true,
            'mode_survei' => 'member_poll',
            'status' => 'terbit',
        ]);

        $openSurvey = Survey::create([
            'title' => 'Survei Belum Dijawab Unik',
            'slug' => 'survei-belum-dijawab-' . uniqid(),
            'institution' => 'ISF',
            'topic' => 'politik',
            'region' => 'nasional',
            'is_member_active' => true,
            'mode_survei' => 'member_poll',
            'status' => 'terbit',
        ]);

        \App\Models\Isf\SurveyResponse::create([
            'survey_id' => $completedSurvey->id,
            'user_id' => $member->id,
            'status' => 'completed',
            'answers' => [],
            'submitted_at' => now(),
        ]);

        $res = $this->actingAs($member)->getJson('/api/isf/survei');
        $res->assertOk()
            ->assertJsonMissing(['slug' => $completedSurvey->slug])
            ->assertJsonFragment(['slug' => $openSurvey->slug]);
    }
}
