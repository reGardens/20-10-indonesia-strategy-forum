<?php

namespace Tests\Feature;

use App\Models\Isf\Article;
use App\Models\Isf\Infographic;
use App\Models\Isf\Survey;
use App\Models\Isf\Tokoh;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class IsfSeoTest extends TestCase
{
    use DatabaseTransactions;

    public function test_non_production_environment_blocks_indexing_in_robots_and_meta(): void
    {
        $robotsResponse = $this->get('/robots.txt')->assertOk();
        $this->assertStringContainsString('text/plain', (string) $robotsResponse->headers->get('Content-Type'));
        $this->assertStringContainsString('noindex, nofollow', (string) $robotsResponse->headers->get('X-Robots-Tag'));
        $this->assertStringContainsString("User-agent: *\nDisallow: /", str_replace("\r\n", "\n", $robotsResponse->getContent()));

        $berandaResponse = $this->get('/beranda')->assertOk();
        $this->assertStringContainsString('noindex, nofollow', (string) $berandaResponse->headers->get('X-Robots-Tag'));
        $html = $berandaResponse->getContent();
        $this->assertStringContainsString('<meta name="robots" content="noindex, nofollow">', $html);
        $this->assertStringContainsString('<meta name="description"', $html);
        $this->assertStringContainsString('<link rel="canonical" href="', $html);
        $this->assertStringContainsString('application/ld+json', $html);
        $this->assertStringContainsString('"@type":"Organization"', $html);
        $this->assertStringContainsString('"@type":"WebSite"', $html);

        $loginResponse = $this->get('/login')->assertOk();
        $this->assertStringContainsString('noindex, nofollow', (string) $loginResponse->headers->get('X-Robots-Tag'));
        $this->assertStringContainsString('<meta name="robots" content="noindex, nofollow">', $loginResponse->getContent());
    }

    public function test_staging_host_still_blocks_indexing_even_if_app_env_is_production(): void
    {
        $originalUrl = config('app.url');
        config(['app.url' => 'https://staging.indonesiastrategyforum.com']);
        $this->app->detectEnvironment(fn () => 'production');

        try {
            $robotsResponse = $this->get('https://staging.indonesiastrategyforum.com/robots.txt')->assertOk();
            $this->assertStringContainsString('noindex, nofollow', (string) $robotsResponse->headers->get('X-Robots-Tag'));
            $this->assertStringContainsString("User-agent: *\nDisallow: /", str_replace("\r\n", "\n", $robotsResponse->getContent()));

            $berandaResponse = $this->get('https://staging.indonesiastrategyforum.com/beranda')->assertOk();
            $this->assertStringContainsString('noindex, nofollow', (string) $berandaResponse->headers->get('X-Robots-Tag'));
            $this->assertStringContainsString('<meta name="robots" content="noindex, nofollow">', $berandaResponse->getContent());
        } finally {
            config(['app.url' => $originalUrl]);
            $this->app->detectEnvironment(fn () => 'testing');
        }
    }

    public function test_production_environment_enables_indexing_and_exposes_sitemap_directive(): void
    {
        $originalUrl = config('app.url');
        config(['app.url' => 'https://indonesiastrategyforum.com']);
        $this->app->detectEnvironment(fn () => 'production');

        try {
            $robotsResponse = $this->get('https://indonesiastrategyforum.com/robots.txt')->assertOk();
            $this->assertNull($robotsResponse->headers->get('X-Robots-Tag'));
            $robots = str_replace("\r\n", "\n", $robotsResponse->getContent());
            $this->assertStringContainsString('Allow: /', $robots);
            $this->assertStringContainsString('Disallow: /cms/', $robots);
            $this->assertStringContainsString('Disallow: /api/', $robots);
            $this->assertStringContainsString('Sitemap: https://indonesiastrategyforum.com/sitemap.xml', $robots);

            $berandaResponse = $this->get('https://indonesiastrategyforum.com/beranda')->assertOk();
            $this->assertNull($berandaResponse->headers->get('X-Robots-Tag'));
            $this->assertStringContainsString('<meta name="robots" content="index, follow, max-image-preview:large">', $berandaResponse->getContent());

            $registerHtml = $this->get('https://indonesiastrategyforum.com/register')->assertOk()->getContent();
            $this->assertStringContainsString('<meta name="robots" content="noindex, nofollow">', $registerHtml);
        } finally {
            config(['app.url' => $originalUrl]);
            $this->app->detectEnvironment(fn () => 'testing');
        }
    }

    public function test_dynamic_meta_tags_and_json_ld_for_published_content(): void
    {
        $article = Article::create([
            'slug' => 'uji-seo-artikel-' . uniqid(),
            'title' => 'Analisis Kebijakan Energi Terbarukan 2026',
            'category' => 'kebijakan',
            'summary' => 'Ringkasan analisis dampak regulasi transisi energi nasional.',
            'body' => '<p>Isi lengkap artikel uji SEO.</p>',
            'author_name' => 'Tim Riset ISF',
            'image_url' => '/images/isf/ISF-Logo-1.png',
            'published_at' => '2026-11-30',
            'status' => 'terbit',
        ]);

        $tokoh = Tokoh::create([
            'slug' => 'uji-seo-tokoh-' . uniqid(),
            'name' => 'Dr. Hendra Wijaya',
            'position' => 'Ketua Komisi Kebijakan',
            'role_category' => 'legislatif',
            'summary_analysis' => 'Pakar kebijakan fiskal dan tata kelola parlemen.',
            'stats' => [['label' => 'Rapat', 'value' => 10]],
            'skor_value' => 84,
            'skor_period' => 'Pekan 42 / 2026',
            'skor_explanation' => 'Kepemimpinan aktif dalam kebijakan strategis.',
            'matrix_columns' => ['Inisiasi', 'Pembahasan', 'Implementasi'],
            'matrix_rows' => [],
            'related_articles' => [],
            'calendar_year' => 2026,
            'calendar_month' => 11,
            'calendar_events' => [],
            'status' => 'terbit',
        ]);

        $infographic = Infographic::create([
            'slug' => 'uji-seo-info-' . uniqid(),
            'title' => 'Peta Anggaran Transisi Energi',
            'category' => 'kebijakan',
            'image_alt' => 'Infografik alokasi anggaran transisi energi nasional.',
            'image_url' => '/images/isf/ISF-Logo-2.png',
            'published_at' => '2026-11-30',
            'status' => 'terbit',
        ]);

        $survey = Survey::create([
            'slug' => 'uji-seo-survei-' . uniqid(),
            'title' => 'Survei Kepercayaan Publik 2026',
            'institution' => 'ISF Research',
            'summary' => 'Hasil survei nasional persepsi publik terhadap layanan pemerintah.',
            'status' => 'terbit',
        ]);

        $articleHtml = $this->get($article->detailPath())->assertOk()->getContent();
        $this->assertStringContainsString('<title>Analisis Kebijakan Energi Terbarukan 2026 | Indonesia Strategy Forum</title>', $articleHtml);
        $this->assertStringContainsString('Ringkasan analisis dampak regulasi transisi energi nasional.', $articleHtml);
        $this->assertStringContainsString('<meta property="og:type" content="article">', $articleHtml);
        $this->assertStringContainsString('"@type":"Article"', $articleHtml);

        $tokohHtml = $this->get("/sosok/{$tokoh->slug}")->assertOk()->getContent();
        $this->assertStringContainsString('Dr. Hendra Wijaya — Ketua Komisi Kebijakan | Indonesia Strategy Forum', $tokohHtml);
        $this->assertStringContainsString('<meta property="og:type" content="profile">', $tokohHtml);

        $infoHtml = $this->get("/infografik/{$infographic->slug}")->assertOk()->getContent();
        $this->assertStringContainsString('Peta Anggaran Transisi Energi | Infografik ISF', $infoHtml);

        $surveyHtml = $this->get("/survei/{$survey->slug}")->assertOk()->getContent();
        $this->assertStringContainsString('Survei Kepercayaan Publik 2026 | Survei Opini Publik ISF', $surveyHtml);
    }

    public function test_sitemap_endpoint_and_artisan_command_include_published_urls_and_exclude_drafts(): void
    {
        $publishedArticle = Article::create([
            'slug' => 'seo-published-' . uniqid(),
            'title' => 'Artikel Terbit SEO',
            'category' => 'hukum',
            'summary' => 'Ringkasan terbit',
            'published_at' => '2026-11-30',
            'status' => 'terbit',
        ]);

        $draftArticle = Article::create([
            'slug' => 'seo-draft-' . uniqid(),
            'title' => 'Artikel Draf SEO',
            'category' => 'hukum',
            'summary' => 'Ringkasan draf',
            'published_at' => '2026-11-30',
            'status' => 'draf',
        ]);

        $xml = $this->get('/sitemap.xml')->assertOk()->getContent();
        $this->assertStringContainsString('/beranda</loc>', $xml);
        $this->assertStringContainsString('/politik</loc>', $xml);
        $this->assertStringContainsString($publishedArticle->detailPath() . '</loc>', $xml);
        $this->assertStringNotContainsString($draftArticle->detailPath() . '</loc>', $xml);

        $this->artisan('sitemap:generate')->assertExitCode(0);
        $this->assertFileExists(public_path('sitemap.xml'));
        $generated = (string) file_get_contents(public_path('sitemap.xml'));
        $this->assertStringContainsString($publishedArticle->detailPath() . '</loc>', $generated);
        @unlink(public_path('sitemap.xml'));
    }
}
