<?php

namespace Tests\Feature;

use App\Models\Isf\Article;
use App\Models\Isf\Tokoh;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class ArticleSosokTwoWayLinkTest extends TestCase
{
    use DatabaseTransactions;

    private function createStaffUser(array $features = ['artikel']): User
    {
        $user = User::create([
            'name' => 'Editor Relasi ' . uniqid(),
            'email' => 'editor-link-' . uniqid() . '@example.test',
            'password' => bcrypt('password'),
            'allowed_features' => $features,
        ]);
        $user->assignRole('admin');

        return $user;
    }

    private function makeTokoh(string $slug, string $name, string $status = 'terbit'): Tokoh
    {
        return Tokoh::create([
            'slug' => $slug,
            'name' => $name,
            'position' => 'Pimpinan Lembaga Strategis',
            'role_category' => 'eksekutif-birokrat',
            'role_categories' => ['eksekutif-birokrat'],
            'issues' => ['politik', 'hukum'],
            'stats' => [['label' => 'Rapat', 'value' => 10]],
            'skor_value' => 84,
            'skor_period' => 'Pekan 42 / 2026',
            'skor_explanation' => 'Skor indikator peran.',
            'matrix_columns' => ['Inisiasi', 'Pembahasan'],
            'matrix_rows' => [['kebijakan' => 'RUU Uji', 'tahap' => 'Pembahasan', 'involvement' => [true, false]]],
            'related_articles' => [],
            'calendar_year' => 2026,
            'calendar_month' => 12,
            'calendar_events' => [],
            'status' => $status,
        ]);
    }

    public function test_cms_article_tokoh_options_returns_master_sosok_with_search_and_ids(): void
    {
        $editor = $this->createStaffUser(['artikel']);

        $t1 = $this->makeTokoh('tokoh-alpha-' . uniqid(), 'Dr. Alpha Strategis', 'terbit');
        $t2 = $this->makeTokoh('tokoh-beta-' . uniqid(), 'Prof. Beta Ekonomi', 'draf');

        // User hanya dengan akses 'artikel' (tanpa 'tokoh') tetap dapat mengambil daftar master Sosok
        $resList = $this->actingAs($editor)->getJson('/api/cms/artikel/tokoh-options?per_page=10');
        $resList->assertStatus(200)
            ->assertJsonStructure(['data', 'current_page', 'last_page', 'total']);

        $resSearch = $this->actingAs($editor)->getJson('/api/cms/artikel/tokoh-options?q=' . urlencode('Dr. Alpha Strategis'));
        $resSearch->assertStatus(200)
            ->assertJsonFragment(['id' => $t1->id, 'slug' => $t1->slug])
            ->assertJsonMissing(['id' => $t2->id]);

        $resIds = $this->actingAs($editor)->getJson('/api/cms/artikel/tokoh-options?ids=' . $t1->id . ',' . $t2->id);
        $resIds->assertStatus(200)
            ->assertJsonFragment(['id' => $t1->id, 'slug' => $t1->slug])
            ->assertJsonFragment(['id' => $t2->id, 'slug' => $t2->slug]);
    }

    public function test_publishing_article_with_related_tokoh_links_both_ways_automatically(): void
    {
        $editor = $this->createStaffUser(['artikel', 'tokoh']);

        $tokohTerbit = $this->makeTokoh('figur-publik-' . uniqid(), 'Ir. Nadia Prakarsa', 'terbit');
        $tokohDraf = $this->makeTokoh('figur-draf-' . uniqid(), 'Raka Draft', 'draf');

        $slug = 'kebijakan-fiskal-energi-' . uniqid();

        // 1. Simpan sebagai draf lebih dulu -> relasi tersimpan di CMS, belum tampil di publik
        $resDraft = $this->actingAs($editor)->postJson('/api/cms/artikel', [
            'slug' => $slug,
            'title' => 'Peta Jalan Transisi Energi Nasional 2026',
            'category' => 'politik',
            'subcategory' => 'eksekutif',
            'published_at' => '2026-12-15',
            'summary' => 'Pembahasan kebijakan energi bersih tanpa menyebut nama lengkap di teks.',
            'body' => '<p>Konten kebijakan strategis tingkat tinggi.</p>',
            'status' => 'draf',
            'related_tokoh_ids' => [$tokohTerbit->id, $tokohDraf->id],
        ]);
        $resDraft->assertStatus(201);
        $articleId = $resDraft->json('data.id');

        $this->assertDatabaseHas('isf_article_tokoh', [
            'article_id' => $articleId,
            'tokoh_id' => $tokohTerbit->id,
        ]);

        // CMS show mengembalikan related_tokoh_ids & related_tokohs
        $this->actingAs($editor)->getJson("/api/cms/artikel/{$articleId}")
            ->assertStatus(200)
            ->assertJsonPath('data.related_tokoh_ids', [$tokohTerbit->id, $tokohDraf->id]);

        // Publik /sosok/{slug} belum menampilkan artikel draf
        $this->getJson("/api/isf/sosok/{$tokohTerbit->slug}")
            ->assertStatus(200)
            ->assertJsonMissing(['slug' => $slug]);

        // 2. Publish artikel -> otomatis terhubung dua arah di semua endpoint publik & CMS Tokoh
        $resPublish = $this->actingAs($editor)->putJson("/api/cms/artikel/{$articleId}", [
            'slug' => $slug,
            'title' => 'Peta Jalan Transisi Energi Nasional 2026',
            'category' => 'politik',
            'subcategory' => 'eksekutif',
            'published_at' => '2026-12-15',
            'summary' => 'Pembahasan kebijakan energi bersih tanpa menyebut nama lengkap di teks.',
            'body' => '<p>Konten kebijakan strategis tingkat tinggi.</p>',
            'status' => 'terbit',
            'related_tokoh_ids' => [$tokohTerbit->id, $tokohDraf->id],
        ]);
        $resPublish->assertStatus(200);

        // Detail Sosok publik otomatis menarik artikel yang menautkan nama tokoh tersebut
        $sosokRes = $this->getJson("/api/isf/sosok/{$tokohTerbit->slug}");
        $sosokRes->assertStatus(200);
        $feedSlugs = array_column($sosokRes->json('tabs.berita.articles') ?? [], 'slug');
        $this->assertContains($slug, $feedSlugs);

        // CMS Tokoh show langsung ikut terisi tanpa perlu edit manual di form Tokoh
        $tokohCmsRes = $this->actingAs($editor)->getJson("/api/cms/tokoh/{$tokohTerbit->id}");
        $tokohCmsRes->assertStatus(200);
        $cmsRelatedTitles = array_column($tokohCmsRes->json('data.related_articles') ?? [], 'title');
        $this->assertContains('Peta Jalan Transisi Energi Nasional 2026', $cmsRelatedTitles);

        // Card Artikel di rubrik Politik & Detail Artikel memunculkan Sosok Terkait (hanya tokoh berstatus terbit!)
        $politikRes = $this->getJson('/api/isf/politik');
        $politikRes->assertStatus(200);
        $politikMatch = collect($politikRes->json('articles') ?? [])->firstWhere('slug', $slug);
        $this->assertNotNull($politikMatch);
        $this->assertEquals(
            [['id' => $tokohTerbit->id, 'name' => $tokohTerbit->name, 'slug' => $tokohTerbit->slug, 'position' => $tokohTerbit->position, 'photoUrl' => null, 'to' => '/sosok/' . $tokohTerbit->slug]],
            $politikMatch['relatedTokoh']
        );

        $detailArtikelRes = $this->getJson("/api/isf/artikel/{$slug}");
        $detailArtikelRes->assertStatus(200)
            ->assertJsonPath('data.relatedTokoh.0.slug', $tokohTerbit->slug)
            ->assertJsonMissing(['slug' => $tokohDraf->slug]);

        $searchRes = $this->getJson('/api/isf/search?q=' . urlencode('Peta Jalan Transisi Energi Nasional 2026'));
        $searchRes->assertStatus(200);
        $searchArt = collect($searchRes->json('data') ?? [])->firstWhere('type', 'artikel');
        $this->assertNotNull($searchArt);
        $this->assertEquals($tokohTerbit->slug, $searchArt['relatedTokoh'][0]['slug'] ?? null);

        // 3. Lepas tautan tokoh dari Form Artikel -> otomatis terlepas di halaman Sosok
        $this->actingAs($editor)->putJson("/api/cms/artikel/{$articleId}", [
            'slug' => $slug,
            'title' => 'Peta Jalan Transisi Energi Nasional 2026',
            'category' => 'politik',
            'subcategory' => 'eksekutif',
            'published_at' => '2026-12-15',
            'summary' => 'Pembahasan kebijakan energi bersih tanpa menyebut nama lengkap di teks.',
            'body' => '<p>Konten kebijakan strategis tingkat tinggi.</p>',
            'status' => 'terbit',
            'related_tokoh_ids' => [],
        ])->assertStatus(200);

        $this->assertDatabaseMissing('isf_article_tokoh', [
            'article_id' => $articleId,
            'tokoh_id' => $tokohTerbit->id,
        ]);

        $afterDetachFeed = array_column($this->getJson("/api/isf/sosok/{$tokohTerbit->slug}")->json('tabs.berita.articles') ?? [], 'slug');
        $this->assertNotContains($slug, $afterDetachFeed);
    }

    public function test_linking_article_from_tokoh_cms_syncs_reverse_link_to_article_cards(): void
    {
        $editor = $this->createStaffUser(['artikel', 'tokoh']);

        $tokoh = $this->makeTokoh('tokoh-reverse-' . uniqid(), 'Prof. Dimas Reverse', 'terbit');
        $articleSlug = 'artikel-reverse-sync-' . uniqid();
        $article = Article::create([
            'slug' => $articleSlug,
            'title' => 'Analisis Tata Kelola Energi Daerah',
            'category' => 'kebijakan',
            'published_at' => '2026-12-15',
            'summary' => 'Ringkasan analisis kebijakan daerah.',
            'body' => '<p>Naskah kebijakan.</p>',
            'link_url' => '/artikel/kebijakan/' . $articleSlug,
            'status' => 'terbit',
        ]);

        $this->actingAs($editor)->putJson("/api/cms/tokoh/{$tokoh->id}", [
            'slug' => $tokoh->slug,
            'name' => $tokoh->name,
            'position' => $tokoh->position,
            'role_categories' => ['akademisi-pakar'],
            'issues' => ['kebijakan'],
            'matrix_columns' => ['Inisiasi'],
            'matrix_rows' => [['kebijakan' => 'Perda Energi', 'tahap' => 'Implementasi', 'involvement' => [true]]],
            'related_articles' => [[
                'title' => $article->title,
                'to' => '/artikel/kebijakan/' . $articleSlug,
                'publishedAt' => '2026-12-15',
                'relativeLabel' => '',
            ]],
            'status' => 'terbit',
        ])->assertStatus(200);

        $this->assertDatabaseHas('isf_article_tokoh', [
            'article_id' => $article->id,
            'tokoh_id' => $tokoh->id,
        ]);

        $this->getJson("/api/isf/artikel/{$articleSlug}")
            ->assertStatus(200)
            ->assertJsonPath('data.relatedTokoh.0.slug', $tokoh->slug);
    }
}
