<?php

namespace Tests\Feature\Isf;

use App\Models\Isf\Article;
use App\Models\User;
use App\Services\Isf\IsfCacheService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class BerandaTopNewsThreeTest extends TestCase
{
    use DatabaseTransactions;

    protected function makeAdmin(): User
    {
        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        $user = User::create([
            'name' => 'Admin Top News Test',
            'email' => 'admin-topnews-' . uniqid() . '@example.com',
            'password' => Hash::make('password123'),
        ]);
        $user->assignRole('admin');

        return $user;
    }

    public function test_cms_can_select_and_order_up_to_three_top_news_articles(): void
    {
        $admin = $this->makeAdmin();

        Article::query()->update([
            'is_hero' => false,
            'hero_order' => null,
        ]);

        $a1 = Article::create([
            'slug' => 'top-news-a1-' . uniqid(),
            'title' => 'Top News Satu',
            'category' => 'politik',
            'published_at' => '2026-12-20',
            'status' => 'terbit',
        ]);
        $a2 = Article::create([
            'slug' => 'top-news-a2-' . uniqid(),
            'title' => 'Top News Dua',
            'category' => 'hukum',
            'published_at' => '2026-12-21',
            'status' => 'terbit',
        ]);
        $a3 = Article::create([
            'slug' => 'top-news-a3-' . uniqid(),
            'title' => 'Top News Tiga',
            'category' => 'kebijakan',
            'published_at' => '2026-12-22',
            'status' => 'terbit',
        ]);
        $a4 = Article::create([
            'slug' => 'top-news-a4-' . uniqid(),
            'title' => 'Top News Keempat Ditolak',
            'category' => 'politik',
            'published_at' => '2026-12-23',
            'status' => 'terbit',
        ]);

        // Pilih 3 berurutan: 1, 2, 3
        $this->actingAs($admin)->postJson("/api/cms/artikel/{$a1->id}/hero")
            ->assertOk()
            ->assertJsonPath('top_news_count', 1)
            ->assertJsonPath('data.hero_order', 1);

        $this->actingAs($admin)->postJson("/api/cms/artikel/{$a2->id}/hero")
            ->assertOk()
            ->assertJsonPath('top_news_count', 2)
            ->assertJsonPath('data.hero_order', 2);

        $this->actingAs($admin)->postJson("/api/cms/artikel/{$a3->id}/hero")
            ->assertOk()
            ->assertJsonPath('top_news_count', 3)
            ->assertJsonPath('data.hero_order', 3);

        // Keempat gagal karena maksimal 3
        $this->actingAs($admin)->postJson("/api/cms/artikel/{$a4->id}/hero")
            ->assertStatus(422);

        // Ubah slot #3 menjadi posisi 1 -> urutan bergeser [a3, a1, a2]
        $this->actingAs($admin)->postJson("/api/cms/artikel/{$a3->id}/hero", ['order' => 1])
            ->assertOk()
            ->assertJsonPath('data.hero_order', 1)
            ->assertJsonPath('live_id', $a3->id);

        $this->assertSame(1, $a3->fresh()->hero_order);
        $this->assertSame(2, $a1->fresh()->hero_order);
        $this->assertSame(3, $a2->fresh()->hero_order);

        // Verifikasi Beranda publik mengembalikan topNews 3 artikel sesuai urutan & hero = slot 1
        IsfCacheService::clearBeranda();
        $beranda = $this->getJson('/api/isf/beranda')->assertOk();
        $beranda->assertJsonPath('hero.slug', $a3->slug);
        $beranda->assertJsonCount(3, 'topNews');
        $beranda->assertJsonPath('topNews.0.slug', $a3->slug);
        $beranda->assertJsonPath('topNews.1.slug', $a1->slug);
        $beranda->assertJsonPath('topNews.2.slug', $a2->slug);

        // Editing article tanpa mengirim is_hero menjaga status & urutan Top News tetap utuh
        $this->actingAs($admin)->putJson("/api/cms/artikel/{$a1->id}", [
            'slug' => $a1->slug,
            'title' => 'Top News Satu Diperbarui',
            'category' => 'politik',
            'published_at' => '2026-12-20',
            'status' => 'terbit',
        ])->assertOk();

        $this->assertTrue((bool) $a1->fresh()->is_hero);
        $this->assertSame(2, $a1->fresh()->hero_order);

        // Lepas slot #1 (a3) -> sisa a1=1, a2=2 otomatis rapat
        $this->actingAs($admin)->postJson("/api/cms/artikel/{$a3->id}/hero", ['action' => 'off'])
            ->assertOk()
            ->assertJsonPath('top_news_count', 2)
            ->assertJsonPath('live_id', $a1->id);

        $this->assertFalse((bool) $a3->fresh()->is_hero);
        $this->assertNull($a3->fresh()->hero_order);
        $this->assertSame(1, $a1->fresh()->hero_order);
        $this->assertSame(2, $a2->fresh()->hero_order);
    }
}
