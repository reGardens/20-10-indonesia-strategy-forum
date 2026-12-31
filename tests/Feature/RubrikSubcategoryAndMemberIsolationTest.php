<?php

namespace Tests\Feature;

use App\Models\Isf\Article;
use App\Models\Isf\TokohSurvey;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class RubrikSubcategoryAndMemberIsolationTest extends TestCase
{
    use DatabaseTransactions;

    private function createAdmin(): User
    {
        $user = User::create([
            'name' => 'Admin Test',
            'email' => 'admin-subcat-' . uniqid() . '@example.test',
            'password' => Hash::make('rahasia-123'),
        ]);
        $user->assignRole('admin');
        return $user;
    }

    public function test_opini_publik_isolates_member_articles_by_category_and_filters_subcategory(): void
    {
        $admin = $this->createAdmin();

        $memberPolitik = Article::create([
            'title' => 'Artikel Member Politik Eksekutif Uji',
            'slug' => 'member-politik-' . uniqid(),
            'category' => 'politik',
            'subcategory' => 'eksekutif',
            'summary' => 'Ringkas',
            'body' => '<p>Konten politik member</p>',
            'status' => 'terbit',
            'is_by_member' => true,
            'author_name' => 'Member Politik',
            'published_at' => now(),
        ]);

        $memberOpini = Article::create([
            'title' => 'Artikel Member Opini Ekonomi Uji',
            'slug' => 'member-opini-' . uniqid(),
            'category' => 'opini',
            'subcategory' => 'ekonomi',
            'summary' => 'Ringkas',
            'body' => '<p>Konten opini ekonomi member</p>',
            'status' => 'terbit',
            'is_by_member' => true,
            'author_name' => 'Member Opini',
            'published_at' => now(),
        ]);

        $opiniRes = $this->getJson('/api/isf/opini-publik')->assertOk();
        $opiniSlugs = array_column($opiniRes->json('sorotanMember') ?? [], 'slug');
        $this->assertContains($memberOpini->slug, $opiniSlugs);
        $this->assertNotContains($memberPolitik->slug, $opiniSlugs);

        // Prefixed subkategori CTA pada Opini Publik tetap memfilter dengan benar
        $opiniFiltered = $this->getJson('/api/isf/opini-publik?subkategori=opini-ekonomi')->assertOk();
        $filteredSlugs = array_column($opiniFiltered->json('sorotanMember') ?? [], 'slug');
        $this->assertContains($memberOpini->slug, $filteredSlugs);

        // Artikel member kategori Politik tetap muncul di kanal Politik subkategori Eksekutif
        $politikRes = $this->getJson('/api/isf/politik?subkategori=eksekutif')->assertOk();
        $politikSlugs = array_column($politikRes->json('articles') ?? [], 'slug');
        $this->assertContains($memberPolitik->slug, $politikSlugs);
        $this->assertNotContains($memberOpini->slug, $politikSlugs);

        // Prefixed subkategori CTA pada Kebijakan Publik memfilter tepat
        $kebijakanEko = Article::create([
            'title' => 'Kebijakan Ekonomi Fiskal Uji',
            'slug' => 'kebijakan-eko-' . uniqid(),
            'category' => 'kebijakan',
            'subcategory' => 'ekonomi',
            'summary' => 'Ringkas',
            'body' => '<p>Fiskal</p>',
            'status' => 'terbit',
            'published_at' => now(),
        ]);
        $kebijakanKor = Article::create([
            'title' => 'Kebijakan Korupsi Uji',
            'slug' => 'kebijakan-kor-' . uniqid(),
            'category' => 'kebijakan',
            'subcategory' => 'korupsi',
            'summary' => 'Ringkas',
            'body' => '<p>Korupsi</p>',
            'status' => 'terbit',
            'published_at' => now(),
        ]);

        $kebFiltered = $this->getJson('/api/isf/kebijakan-publik?subkategori=kebijakan-ekonomi')->assertOk();
        $kebSlugs = array_column($kebFiltered->json('articles') ?? [], 'slug');
        $this->assertContains($kebijakanEko->slug, $kebSlugs);
        $this->assertNotContains($kebijakanKor->slug, $kebSlugs);

        // Youtube thumbnail endpoint rejects non-youtube URL
        $this->actingAs($admin)->postJson('/api/cms/media/youtube-thumbnail', [
            'youtube_url' => 'https://example.com/not-youtube',
        ])->assertStatus(422);
    }

    public function test_cms_survey_published_requires_non_empty_ai_data_and_null_insufficient_evidence(): void
    {
        $admin = $this->createAdmin();
        TokohSurvey::ensureDefaultRecords();
        $survey = TokohSurvey::query()->firstOrFail();

        // Kosong total + ai_status published harus ditolak
        $this->actingAs($admin)->putJson("/api/cms/survei-tokoh/{$survey->id}", [
            'survey_status' => 'open',
            'period_label' => 'Q4 2026 (Okt–Des)',
            'ai_status' => 'published',
            'ai_scores' => [],
            'ai_citations' => [],
        ])->assertStatus(422);

        // insufficient_evidence dengan score non-null harus ditolak
        $this->actingAs($admin)->putJson("/api/cms/survei-tokoh/{$survey->id}", [
            'survey_status' => 'open',
            'period_label' => 'Q4 2026 (Okt–Des)',
            'ai_status' => 'editor_checked',
            'ai_scores' => ['popularity' => 7.0],
            'ai_parameter_statuses' => ['popularity' => 'insufficient_evidence'],
            'ai_citations' => [],
        ])->assertStatus(422);
    }
}
