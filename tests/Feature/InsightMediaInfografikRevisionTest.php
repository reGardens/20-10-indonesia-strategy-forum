<?php

namespace Tests\Feature;

use App\Models\Isf\Article;
use App\Models\Isf\Chart;
use App\Models\Isf\Infographic;
use App\Models\Isf\Setting;
use App\Models\User;
use App\Services\Isf\IsfCacheService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class InsightMediaInfografikRevisionTest extends TestCase
{
    use DatabaseTransactions;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        IsfCacheService::clearAll();
        $this->admin = User::create([
            'name' => 'Admin Revisi',
            'email' => 'revisi-' . uniqid() . '@example.test',
            'password' => Hash::make('rahasia-123'),
            'allowed_features' => ['data_grafik', 'infografik', 'pengaturan_halaman', 'artikel'],
        ]);
    }

    protected function tearDown(): void
    {
        IsfCacheService::clearAll();
        parent::tearDown();
    }

    private function createArticle(string $title = 'Artikel Uji Insight'): Article
    {
        return Article::create([
            'slug' => 'artikel-uji-' . uniqid(),
            'title' => $title,
            'category' => 'kebijakan',
            'summary' => 'Ringkasan artikel uji.',
            'body' => '<p>Isi artikel lengkap.</p>',
            'author_name' => 'Analis Uji ISF',
            'author_role' => 'Peneliti Senior',
            'published_at' => '2026-12-20',
            'status' => 'terbit',
        ]);
    }

    public function test_new_columns_exist_for_charts_and_infographics(): void
    {
        $this->assertTrue(Schema::hasColumns('isf_charts', ['source_type', 'article_id', 'is_sample']));
        $this->assertTrue(Schema::hasColumns('isf_infographics', ['curator_name', 'show_in_beranda', 'beranda_order']));
    }

    public function test_insight_dual_source_validation_unit_cap_and_sample_isolation(): void
    {
        $article = $this->createArticle('Artikel Podcast Regulasi');

        // Persen (%) tetap dibatasi max 100, sementara sumber Internal ISF tanpa article_id tetap diizinkan (opsional)
        $this->actingAs($this->admin)->postJson('/api/cms/data-grafik', [
            'title' => 'Insight Persen Invalid',
            'source_type' => 'internal',
            'unit' => '%',
            'status' => 'terbit',
            'data' => [['label' => 'A', 'value' => 120]],
        ])->assertUnprocessable()->assertJsonValidationErrors(['data.0.value']);

        $this->actingAs($this->admin)->postJson('/api/cms/data-grafik', [
            'title' => 'Insight Internal Tanpa Artikel',
            'source_type' => 'internal',
            'unit' => '%',
            'status' => 'terbit',
            'data' => [['label' => 'A', 'value' => 75]],
        ])->assertCreated();

        // Eksternal wajib source_url, non-persen boleh > 100
        $externalRes = $this->actingAs($this->admin)->postJson('/api/cms/data-grafik', [
            'title' => 'Anggaran Fiskal Triliun',
            'source_type' => 'eksternal',
            'source_url' => 'https://kemenkeu.go.id/apbn',
            'unit' => 'triliun',
            'sector' => 'ekonomi',
            'status' => 'terbit',
            'is_sample' => false,
            'data' => [['label' => 'Pendidikan', 'value' => 722]],
        ])->assertCreated();

        $this->assertSame('eksternal', $externalRes->json('data.source_type'));

        // Internal valid terhubung ke article_id
        $internalRes = $this->actingAs($this->admin)->postJson('/api/cms/data-grafik', [
            'title' => 'Sintesis Podcast Regulasi',
            'source_type' => 'internal',
            'article_id' => $article->id,
            'unit' => '%',
            'sector' => 'kebijakan',
            'status' => 'terbit',
            'is_sample' => false,
            'data' => [['label' => 'Setuju', 'value' => 68]],
        ])->assertCreated();

        $internalId = $internalRes->json('data.id');

        // Sample insight terisolasi dari publik
        $sampleRes = $this->actingAs($this->admin)->postJson('/api/cms/data-grafik', [
            'title' => 'Sample Rahasia Jangan Tayang',
            'source_type' => 'internal',
            'article_id' => $article->id,
            'unit' => '%',
            'status' => 'terbit',
            'is_sample' => true,
            'data' => [['label' => 'Uji', 'value' => 50]],
        ])->assertCreated();

        $sampleId = $sampleRes->json('data.id');

        // Tidak boleh mengaktifkan sample ke Slider Beranda
        $this->actingAs($this->admin)
            ->postJson("/api/cms/data-grafik/{$sampleId}/toggle-beranda")
            ->assertUnprocessable();

        // Detail artikel mengembalikan insight non-sample yang terhubung ke artikel
        $this->getJson('/api/isf/artikel/' . $article->slug)
            ->assertOk()
            ->assertJsonPath('data.insight.title', 'Sintesis Podcast Regulasi')
            ->assertJsonPath('data.insight.sourceType', 'internal');

        // Arsip /api/isf/insight mengecualikan is_sample = true
        $archive = collect($this->getJson('/api/isf/insight')->assertOk()->json('data'));
        $this->assertTrue($archive->contains('title', 'Sintesis Podcast Regulasi'));
        $this->assertFalse($archive->contains('title', 'Sample Rahasia Jangan Tayang'));

        // Toggle Beranda slider max 3
        Chart::query()->whereKeyNot($internalId)->update(['is_beranda' => false]);
        $extra1 = Chart::create([
            'title' => 'Slider Extra 1', 'source_type' => 'eksternal', 'source_url' => 'https://example.test/1',
            'unit' => '%', 'data' => [['label' => 'X', 'value' => 40]], 'is_beranda' => false, 'is_sample' => false, 'order' => 2, 'status' => 'terbit',
        ]);
        $extra2 = Chart::create([
            'title' => 'Slider Extra 2', 'source_type' => 'eksternal', 'source_url' => 'https://example.test/2',
            'unit' => '%', 'data' => [['label' => 'Y', 'value' => 30]], 'is_beranda' => false, 'is_sample' => false, 'order' => 3, 'status' => 'terbit',
        ]);
        $extra3 = Chart::create([
            'title' => 'Slider Extra 4 Blocked', 'source_type' => 'eksternal', 'source_url' => 'https://example.test/3',
            'unit' => '%', 'data' => [['label' => 'Z', 'value' => 20]], 'is_beranda' => false, 'is_sample' => false, 'order' => 4, 'status' => 'terbit',
        ]);

        $this->actingAs($this->admin)->postJson("/api/cms/data-grafik/{$internalId}/toggle-beranda")->assertOk();
        $this->actingAs($this->admin)->postJson("/api/cms/data-grafik/{$extra1->id}/toggle-beranda")->assertOk();
        $this->actingAs($this->admin)->postJson("/api/cms/data-grafik/{$extra2->id}/toggle-beranda")->assertOk();
        $this->actingAs($this->admin)->postJson("/api/cms/data-grafik/{$extra3->id}/toggle-beranda")->assertUnprocessable();

        $berandaCharts = $this->getJson('/api/isf/beranda')->assertOk()->json('charts');
        $this->assertCount(3, $berandaCharts);
    }

    public function test_infografik_beranda_select_max_6_and_media_sorotan_latest_toggle(): void
    {
        Infographic::query()->update(['show_in_beranda' => false, 'beranda_order' => null]);

        $createdIds = [];
        for ($i = 1; $i <= 7; $i++) {
            $row = Infographic::create([
                'slug' => "info-beranda-{$i}-" . uniqid(),
                'title' => "Infografik Uji Slot {$i}",
                'category' => 'kebijakan',
                'published_at' => '2026-12-22',
                'image_alt' => "Alt {$i}",
                'image_url' => 'https://example.test/img.png',
                'source_name' => 'Kemenkeu RI',
                'credit_team' => 'Tim Editorial ISF',
                'curator_name' => 'Johan Prasetia',
                'status' => 'terbit',
            ]);
            $createdIds[] = $row->id;
        }

        // Pilih 6 infografik via CTA table endpoint
        for ($i = 0; $i < 6; $i++) {
            $this->actingAs($this->admin)
                ->postJson("/api/cms/infografik/{$createdIds[$i]}/toggle-beranda")
                ->assertOk();
        }

        // Item ke-7 ditolak karena maks 6 (2 besar + 4 kecil)
        $this->actingAs($this->admin)
            ->postJson("/api/cms/infografik/{$createdIds[6]}/toggle-beranda")
            ->assertUnprocessable();

        $beranda = $this->getJson('/api/isf/beranda')->assertOk()->json();
        $this->assertCount(6, $beranda['infografik']);
        $this->assertSame('Infografik Uji Slot 1', $beranda['infografik'][0]['title']);
        $this->assertSame('Infografik Uji Slot 6', $beranda['infografik'][5]['title']);

        // Media sorotan: 11 item (1 featured + 6 playlist = 7 total) dan toggle Tab Latest maks 10 sesuai urutan CMS + toggle Popular
        $berandaSetting = Setting::get('beranda', []);
        $berandaSetting['mediaSorotan'] = [];
        Setting::put('beranda', $berandaSetting);

        $mediaIds = [];
        for ($i = 1; $i <= 11; $i++) {
            $res = $this->actingAs($this->admin)->postJson('/api/cms/media-sorotan', [
                'title' => "Video Uji {$i}",
                'imageUrl' => '/images/test/v.jpg',
                'mediaUrl' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
                'category' => 'YouTube',
                'publishedAt' => sprintf('2026-12-%02d', 10 + $i),
                'order' => $i,
                'status' => 'terbit',
            ])->assertCreated();
            $mediaIds[] = $res->json('data.id');
        }

        for ($i = 0; $i < 10; $i++) {
            $this->actingAs($this->admin)
                ->postJson("/api/cms/media-sorotan/{$mediaIds[$i]}/toggle-latest")
                ->assertOk();
        }

        // Pilihan ke-11 untuk Tab Latest ditolak
        $this->actingAs($this->admin)
            ->postJson("/api/cms/media-sorotan/{$mediaIds[10]}/toggle-latest")
            ->assertUnprocessable();

        // Toggle Popular dari tabel CMS: maks 2, mendukung order & action=off
        $popRes1 = $this->actingAs($this->admin)
            ->postJson("/api/cms/media-sorotan/{$mediaIds[0]}/toggle-popular")
            ->assertOk();
        $this->assertTrue((bool) $popRes1->json('data.is_popular'));
        $this->assertSame(1, (int) $popRes1->json('data.popular_order'));

        $popRes2 = $this->actingAs($this->admin)
            ->postJson("/api/cms/media-sorotan/{$mediaIds[1]}/toggle-popular")
            ->assertOk();
        $this->assertTrue((bool) $popRes2->json('data.is_popular'));

        // Pilihan ke-3 Tab Popular ditolak (maks 2)
        $this->actingAs($this->admin)
            ->postJson("/api/cms/media-sorotan/{$mediaIds[2]}/toggle-popular")
            ->assertUnprocessable();

        // Ubah urutan item kedua menjadi posisi 1 via popup payload order
        $reorderPop = $this->actingAs($this->admin)
            ->postJson("/api/cms/media-sorotan/{$mediaIds[1]}/toggle-popular", ['order' => 1])
            ->assertOk();
        $this->assertSame(1, (int) $reorderPop->json('data.popular_order'));

        // Nonaktifkan item pertama via action=off
        $offPop = $this->actingAs($this->admin)
            ->postJson("/api/cms/media-sorotan/{$mediaIds[0]}/toggle-popular", ['action' => 'off'])
            ->assertOk();
        $this->assertFalse((bool) $offPop->json('data.is_popular'));
        $this->assertSame(1, (int) $offPop->json('popular_count'));

        $publicMedia = $this->getJson('/api/isf/media-sorotan')->assertOk()->json('data');
        $this->assertSame('Video Uji 11', $publicMedia[0]['title']);
        $this->assertSame('Video Uji 1', $publicMedia[10]['title']);

        $videoSec = $this->getJson('/api/isf/beranda')->assertOk()->json('sections.video');
        $this->assertNotNull($videoSec['featured']);
        $this->assertCount(6, $videoSec['playlist']);
    }
}
