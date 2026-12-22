<?php

namespace Tests\Feature;

use App\Models\Isf\Article;
use App\Models\Isf\Infographic;
use App\Models\Isf\SosokIssue;
use App\Models\Isf\SosokPolicy;
use App\Models\Isf\Tokoh;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SosokModulesAndInfografisRevTest extends TestCase
{
    use DatabaseTransactions;

    private function createStaffUser(array $features): User
    {
        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        $user = User::create([
            'name' => 'Staff Uji '.uniqid(),
            'email' => 'staff_'.uniqid().'@example.test',
            'password' => bcrypt('Password123!'),
            'email_verified_at' => now(),
            'allowed_features' => $features,
        ]);
        $user->assignRole('admin');

        return $user;
    }

    public function test_schema_tables_and_columns_exist(): void
    {
        $this->assertTrue(Schema::hasTable('isf_sosok_issues'));
        $this->assertTrue(Schema::hasTable('isf_tokoh_issue'));
        $this->assertTrue(Schema::hasTable('isf_sosok_policies'));
        $this->assertTrue(Schema::hasTable('isf_tokoh_policy'));

        foreach ([
            'thumbnail_url',
            'caption',
            'summary_body',
            'source_name',
            'data_period',
            'methodology_note',
            'credit_team',
            'visual_type',
            'issues',
            'related_article_ids',
            'related_tokoh_ids',
            'meta_title',
            'meta_description',
            'mockup_data',
        ] as $col) {
            $this->assertTrue(Schema::hasColumn('isf_infographics', $col), "Missing column isf_infographics.{$col}");
        }
        $this->assertTrue(Schema::hasColumn('isf_tokohs', 'photo_focal'));
    }

    public function test_isu_sosok_crud_options_and_usage_protection(): void
    {
        $user = $this->createStaffUser(['isu_sosok', 'tokoh']);

        // Store new issue with minimal fields (status & urutan default automatically)
        $slug = 'isu-maritim-'.uniqid();
        $res = $this->actingAs($user)->postJson('/api/cms/isu-sosok', [
            'nama' => 'Kemaritiman Strategis',
            'slug' => $slug,
        ])->assertCreated();

        $issueId = (int) $res->json('data.id');
        $this->assertGreaterThan(0, $issueId);
        $this->assertSame('terbit', $res->json('data.status'));

        // Options endpoint accessible
        $this->actingAs($user)->getJson('/api/cms/options/isu-sosok?q=Kemaritiman')
            ->assertOk()
            ->assertJsonFragment(['slug' => $slug]);

        // Attach issue to Tokoh -> usage blocks destroy & slug update syncs
        $tokoh = Tokoh::create([
            'slug' => 'tokoh-isu-'.uniqid(),
            'name' => 'Dr. Maritim',
            'position' => 'Peneliti',
            'role_category' => 'akademisi-pakar',
            'role_categories' => ['akademisi-pakar'],
            'issues' => [$slug],
            'stats' => [],
            'skor_value' => 80,
            'skor_period' => 'Pekan Ini',
            'skor_explanation' => '-',
            'matrix_columns' => [],
            'matrix_rows' => [],
            'related_articles' => [],
            'calendar_year' => 2026,
            'calendar_month' => 12,
            'calendar_events' => [],
            'status' => 'terbit',
        ]);
        $tokoh->syncIssuesPivot([$slug]);

        $this->actingAs($user)->deleteJson("/api/cms/isu-sosok/{$issueId}")
            ->assertStatus(422);

        $newSlug = 'isu-kelautan-'.uniqid();
        $this->actingAs($user)->putJson("/api/cms/isu-sosok/{$issueId}", [
            'nama' => 'Kelautan & Perikanan',
            'slug' => $newSlug,
            'status' => 'terbit',
        ])->assertOk();

        $this->assertContains($newSlug, $tokoh->fresh()->issues);
    }

    public function test_kebijakan_sosok_crud_and_unlimited_assignment_on_tokoh_tab2(): void
    {
        $user = $this->createStaffUser(['kebijakan_sosok', 'tokoh', 'isu_sosok']);

        $policyIds = [];
        for ($i = 1; $i <= 5; $i++) {
            $p = SosokPolicy::create([
                'nama' => "RUU Uji Nomor {$i}",
                'slug' => "ruu-uji-{$i}-".uniqid(),
                'deskripsi' => "Pembahasan RUU {$i}",
                'urutan' => $i,
                'status' => 'terbit',
            ]);
            $policyIds[] = $p->id;
        }

        // Options endpoint
        $this->actingAs($user)->getJson('/api/cms/options/kebijakan-sosok?q=RUU')
            ->assertOk();

        // Issue max 3 enforcement (>3 rejected)
        $this->actingAs($user)->postJson('/api/cms/tokoh', [
            'slug' => 'tokoh-max-issue-'.uniqid(),
            'name' => 'Tokoh Max Issue',
            'position' => 'Anggota DPR',
            'role_category' => 'legislatif-politisi',
            'role_categories' => ['legislatif-politisi'],
            'issues' => ['politik', 'hukum', 'ekonomi', 'energi'],
            'status' => 'terbit',
        ])->assertStatus(422)->assertJsonValidationErrors(['issues']);

        // Store Tokoh with 3 issues, 5 policies (no max limit), editable slug, focal point, and month/day timeline
        $customSlug = 'budi-custom-slug-'.uniqid();
        $createRes = $this->actingAs($user)->postJson('/api/cms/tokoh', [
            'slug' => $customSlug,
            'name' => 'Prof. Budi Nusantara',
            'position' => 'Anggota Komisi III',
            'role_category' => 'legislatif-politisi',
            'role_categories' => ['legislatif-politisi'],
            'photo_url' => 'https://example.test/budi.webp',
            'photo_focal' => ['x' => 48, 'y' => 14],
            'issues' => ['politik', 'hukum', 'energi'],
            'policy_ids' => $policyIds,
            'career_timeline' => [
                ['year' => 'Februari 2023 - Sekarang', 'title' => 'Komisaris Utama', 'description' => 'Menjabat sejak Feb 2023'],
                ['year' => '15 Mei 2020 - 10 Januari 2023', 'title' => 'Direktur Riset', 'description' => ''],
            ],
            'status' => 'terbit',
        ])->assertCreated();

        $tokohId = (int) $createRes->json('data.id');

        // CMS show returns policy_ids and photo_focal
        $this->actingAs($user)->getJson("/api/cms/tokoh/{$tokohId}")
            ->assertOk()
            ->assertJsonPath('data.slug', $customSlug)
            ->assertJsonPath('data.photo_focal.x', 48)
            ->assertJsonPath('data.photo_focal.y', 14)
            ->assertJsonCount(5, 'data.policy_ids');

        // Public detail returns policies + photo_focal under tokoh
        $this->getJson("/api/isf/sosok/{$customSlug}")
            ->assertOk()
            ->assertJsonPath('tokoh.photo_focal.x', 48)
            ->assertJsonPath('tokoh.photo_focal.y', 14)
            ->assertJsonCount(5, 'tabs.analisis.policies')
            ->assertJsonPath('tabs.profil.career_timeline.0.year', 'Februari 2023 - Sekarang')
            ->assertJsonStructure([
                'tabs' => [
                    'analisis' => ['policies', 'policyMatrix', 'policyBriefs', 'ratingSummary'],
                ],
            ]);

        // Usage blocks delete while linked
        $this->actingAs($user)->deleteJson("/api/cms/kebijakan-sosok/{$policyIds[0]}")
            ->assertStatus(422);
    }

    public function test_infografik_revision_normalizes_category_and_hydrates_detail_metadata(): void
    {
        $admin = $this->createStaffUser(['infografik', 'artikel', 'tokoh']);

        $article = Article::create([
            'slug' => 'art-info-'.uniqid(),
            'title' => 'Artikel Pendukung Infografik',
            'summary' => 'Ringkasan artikel',
            'body' => '<p>Isi</p>',
            'category' => 'kebijakan',
            'status' => 'terbit',
            'published_at' => now(),
            'reading_time' => 3,
        ]);

        $tokoh = Tokoh::create([
            'slug' => 'tk-info-'.uniqid(),
            'name' => 'Dr. Sosok Infografik',
            'position' => 'Analis Senior',
            'role_category' => 'akademisi-pakar',
            'role_categories' => ['akademisi-pakar'],
            'stats' => [],
            'skor_value' => 80,
            'skor_period' => 'Pekan Ini',
            'skor_explanation' => '-',
            'matrix_columns' => [],
            'matrix_rows' => [],
            'related_articles' => [],
            'calendar_year' => 2026,
            'calendar_month' => 12,
            'calendar_events' => [],
            'status' => 'terbit',
        ]);

        $slug = 'apbn-pendidikan-'.uniqid();
        $res = $this->actingAs($admin)->postJson('/api/cms/infografik', [
            'slug' => $slug,
            'title' => 'Postur Anggaran Pendidikan 2026',
            'category' => 'ekonomi', // legacy alias normalized to kebijakan -> Kebijakan Publik
            'published_at' => '2026-12-20',
            'image_alt' => 'Grafik Postur APBN 2026',
            'image_url' => 'https://example.test/full-poster.png',
            'thumbnail_url' => 'https://example.test/thumb-4-3.png',
            'caption' => 'Proporsi anggaran pendidikan mencapai 20 persen belanja negara.',
            'summary_body' => '<p>Poin pertama anggaran.</p>',
            'source_name' => 'Kementerian Keuangan RI',
            'data_period' => 'TA 2026',
            'methodology_note' => 'Diolah dari Nota Keuangan RAPBN 2026.',
            'credit_team' => 'Tim Riset Fiskal ISF',
            'visual_type' => 'data-angka',
            'issues' => ['politik', 'ekonomi', 'pendidikan'],
            'related_article_ids' => [$article->id],
            'related_tokoh_ids' => [$tokoh->id],
            'meta_title' => 'SEO Infografis Pendidikan',
            'meta_description' => 'Deskripsi SEO singkat',
            'mockup_data' => [
                'subtitle' => 'Pemetaan kewenangan pidana korporasi',
                'columns' => [
                    [
                        'header' => 'PENGAWASAN & PENYELIDIKAN',
                        'accent' => 'blue',
                        'featured' => false,
                        'items' => [['icon' => 'bank', 'title' => 'Kementerian Teknis', 'subtitle' => '']],
                        'keyNote' => 'Deteksi awal',
                    ],
                ],
            ],
            'status' => 'terbit',
        ])->assertCreated();

        $this->assertSame('kebijakan', $res->json('data.category'));

        $this->getJson("/api/isf/infografik/{$slug}")
            ->assertOk()
            ->assertJsonPath('data.category', 'kebijakan')
            ->assertJsonPath('data.categoryLabel', 'Kebijakan Publik')
            ->assertJsonPath('data.mockupData.columns.0.header', 'PENGAWASAN & PENYELIDIKAN')
            ->assertJsonPath('data.thumbnailUrl', 'https://example.test/thumb-4-3.png')
            ->assertJsonPath('data.imageUrl', 'https://example.test/full-poster.png')
            ->assertJsonPath('data.sourceName', 'Kementerian Keuangan RI')
            ->assertJsonPath('data.dataPeriod', 'TA 2026')
            ->assertJsonPath('data.creditTeam', 'Tim Riset Fiskal ISF')
            ->assertJsonPath('data.visualType', 'data-angka')
            ->assertJsonPath('data.relatedArticles.0.slug', $article->slug)
            ->assertJsonPath('data.relatedTokohs.0.slug', $tokoh->slug);
    }
}
