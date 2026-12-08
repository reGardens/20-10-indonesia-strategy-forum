<?php

namespace Tests\Feature;

use App\Models\Isf\Article;
use App\Models\Isf\Tokoh;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class IsfSearchTest extends TestCase
{
    // Sama dengan test lain: data uji dibuat di dalam transaksi lalu di-rollback,
    // jadi test tidak bergantung pada isi database (CI kosong) dan tidak mengubah data lokal.
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        Article::create([
            'slug' => 'uji-pencarian-kuhp-' . uniqid(),
            'title' => 'Uji pencarian: dampak KUHP baru bagi pelaku usaha',
            'category' => 'Hukum',
            'summary' => 'Ringkasan uji tentang penerapan KUHP nasional.',
            'body' => '<p>Isi uji pencarian terpadu.</p>',
            'author_name' => 'Tim Uji',
            'published_at' => now()->addMinute(),
            'is_popular' => true,
            'status' => 'terbit',
        ]);

        Tokoh::create([
            'slug' => 'puan-maharani-uji-' . uniqid(),
            'name' => 'Dr. (H.C.) Puan Maharani, S.Sos.',
            'position' => 'Ketua DPR RI',
            'role_category' => 'politisi',
            'teaser' => 'Ketua DPR RI dalam dinamika legislasi nasional.',
            'stats' => [],
            'skor_value' => 82,
            'skor_period' => '30 hari',
            'skor_explanation' => 'Profil tokoh uji pencarian terpadu.',
            'matrix_columns' => [],
            'matrix_rows' => [],
            'related_articles' => [],
            'calendar_year' => 2026,
            'calendar_month' => 12,
            'calendar_events' => [],
            'is_featured' => true,
            'is_influential_weekly' => true,
            'influence_score' => 999,
            'status' => 'terbit',
        ]);
    }

    public function test_search_endpoint_returns_suggestions_and_popular_keywords(): void
    {
        $response = $this->getJson('/api/isf/search');

        $response->assertStatus(200);
        $response->assertJsonStructure([
            'query',
            'type',
            'total',
            'counts' => ['semua', 'artikel', 'tokoh', 'infografik', 'briefing', 'video', 'survei'],
            'data',
            'suggestions' => ['Politik', 'Hukum', 'Kebijakan', 'Opini Publik', 'Tokoh'],
            'popularKeywords',
        ]);

        $json = $response->json();
        $this->assertNotEmpty($json['popularKeywords']);
        $this->assertContains('Uji pencarian', $json['suggestions']['Hukum']);
        $this->assertContains('Puan Maharani', $json['suggestions']['Tokoh']);
    }

    public function test_search_finds_tokoh_with_multiword_lowercase_query(): void
    {
        $response = $this->getJson('/api/isf/search?q=puan+maharani');

        $response->assertStatus(200);
        $json = $response->json();
        $this->assertGreaterThan(0, $json['total']);
        $this->assertStringContainsStringIgnoringCase('Puan Maharani', json_encode($json['data']));
    }

    public function test_search_with_query_returns_relevant_aggregated_results(): void
    {
        $response = $this->getJson('/api/isf/search?q=kuhp');

        $response->assertStatus(200);
        $json = $response->json();
        $this->assertSame('kuhp', $json['query']);
        $this->assertGreaterThan(0, $json['total']);

        // Check each result structure
        $first = $json['data'][0];
        $this->assertArrayHasKey('id', $first);
        $this->assertArrayHasKey('type', $first);
        $this->assertArrayHasKey('typeLabel', $first);
        $this->assertArrayHasKey('title', $first);
        $this->assertArrayHasKey('summary', $first);
        $this->assertArrayHasKey('snippet', $first);
        $this->assertArrayHasKey('to', $first);
    }

    public function test_search_filter_by_content_type(): void
    {
        $response = $this->getJson('/api/isf/search?q=kuhp&type=artikel');

        $response->assertStatus(200);
        $json = $response->json();
        $this->assertSame('artikel', $json['type']);

        $this->assertNotEmpty($json['data']);
        foreach ($json['data'] as $item) {
            $this->assertSame('artikel', $item['type']);
        }
    }

    public function test_search_treats_like_wildcards_as_literal_text(): void
    {
        // Sebelum di-escape, "_" adalah wildcard LIKE sehingga cocok dengan hampir semua konten.
        $json = $this->getJson('/api/isf/search?q=' . urlencode('__'))->assertStatus(200)->json();

        $this->assertSame(0, $json['total']);
    }

    public function test_search_query_is_limited_to_100_characters(): void
    {
        $json = $this->getJson('/api/isf/search?q=' . str_repeat('a', 300))->assertStatus(200)->json();

        $this->assertSame(100, mb_strlen($json['query']));
    }

    public function test_search_with_curated_strategic_keyword(): void
    {
        $response = $this->getJson('/api/isf/search?q=nikel');

        $response->assertStatus(200);
        $json = $response->json();
        $this->assertGreaterThan(0, $json['total']);
        $this->assertStringContainsStringIgnoringCase('nikel', json_encode($json['data']));
    }
}

