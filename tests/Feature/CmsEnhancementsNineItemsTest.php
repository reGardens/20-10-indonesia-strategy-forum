<?php

namespace Tests\Feature;

use App\Models\Isf\Alert;
use App\Models\Isf\Article;
use App\Models\Isf\Category;
use App\Models\Isf\KategoriLembaga;
use App\Models\Isf\Letter;
use App\Models\Isf\PolicySector;
use App\Models\Isf\Survey;
use App\Models\Isf\Tokoh;
use App\Models\User;
use App\Services\Isf\IsfCacheService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CmsEnhancementsNineItemsTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        IsfCacheService::clearAll();
    }

    protected function tearDown(): void
    {
        IsfCacheService::clearAll();
        parent::tearDown();
    }

    private function createSuperAdmin(): User
    {
        Role::firstOrCreate(['name' => 'super-admin', 'guard_name' => 'web']);
        $user = User::create([
            'name' => 'Super Admin Uji',
            'email' => 'super-uji-' . uniqid() . '@example.test',
            'password' => Hash::make('secret123'),
        ]);
        $user->assignRole('super-admin');

        return $user;
    }

    public function test_footer_whatsapp_contact_us_settings_are_saved_and_returned_publicly(): void
    {
        $admin = $this->createSuperAdmin();

        $this->actingAs($admin)
            ->putJson('/api/cms/footer', [
                'contact_phone' => '+62 812-8888-7777',
                'whatsapp_label' => 'Contact Us',
                'whatsapp_message' => 'Halo tim ISF uji.',
            ])
            ->assertOk()
            ->assertJsonPath('data.contact_phone', '+62 812-8888-7777')
            ->assertJsonPath('data.whatsapp_label', 'Contact Us')
            ->assertJsonPath('data.whatsapp_message', 'Halo tim ISF uji.');

        $this->getJson('/api/isf/footer')
            ->assertOk()
            ->assertJsonPath('data.contact_phone', '+62 812-8888-7777')
            ->assertJsonPath('data.whatsapp_label', 'Contact Us');
    }

    public function test_category_subcategory_and_lembaga_usage_cascade_on_edit_and_block_on_delete(): void
    {
        $admin = $this->createSuperAdmin();
        $this->actingAs($admin);

        $parentSlug = 'c-' . substr(uniqid(), -6);
        $subSlug = 's-' . substr(uniqid(), -6);
        $newSubSlug = 'sb-' . substr(uniqid(), -6);

        $parent = Category::create([
            'name' => 'Kategori Uji',
            'slug' => $parentSlug,
            'status' => 'terbit',
            'order' => 1,
        ]);

        $sub = Category::create([
            'parent_id' => $parent->id,
            'name' => 'Sub Uji',
            'slug' => $subSlug,
            'status' => 'terbit',
            'order' => 1,
        ]);

        $article = Article::create([
            'title' => 'Artikel Relasi Uji',
            'slug' => 'artikel-relasi-uji-' . uniqid(),
            'category' => $parentSlug,
            'subcategory' => $subSlug,
            'summary' => 'Ringkasan',
            'body' => 'Isi artikel',
            'image_url' => '/images/test/a.jpg',
            'image_alt' => 'Alt gambar',
            'published_at' => now(),
            'status' => 'terbit',
        ]);

        $this->getJson("/api/cms/kategori/{$sub->id}/usage")
            ->assertOk()
            ->assertJsonPath('data.articles', 1)
            ->assertJsonPath('data.total', 1);

        // Delete blocked while connected article exists
        $this->deleteJson("/api/cms/kategori/{$sub->id}")
            ->assertUnprocessable();

        // Update slug cascades to connected articles
        $this->putJson("/api/cms/kategori/{$sub->id}", [
            'parent_id' => $parent->id,
            'name' => 'Sub Baru',
            'slug' => $newSubSlug,
            'status' => 'terbit',
        ])->assertOk();

        $this->assertSame($newSubSlug, $article->fresh()->subcategory);

        // Kategori Lembaga usage, delete block, and edit cascade
        $lembagaSlug = 'lembaga-uji-' . uniqid();
        $newLembagaSlug = 'lembaga-baru-' . uniqid();
        $lembaga = KategoriLembaga::create([
            'nama' => 'Lembaga Uji',
            'slug' => $lembagaSlug,
            'urutan' => 1,
            'status' => 'terbit',
        ]);

        $tokoh = Tokoh::create([
            'name' => 'Tokoh Relasi Uji',
            'slug' => 'tokoh-relasi-uji-' . uniqid(),
            'position' => 'Pengamat',
            'role_category' => $lembagaSlug,
            'role_categories' => [$lembagaSlug],
            'photo_url' => '/images/test/tokoh.jpg',
            'photo_alt' => 'Foto tokoh',
            'stats' => [],
            'skor_value' => 80,
            'skor_period' => '30 hari',
            'skor_explanation' => 'Kinerja',
            'matrix_columns' => [],
            'matrix_rows' => [],
            'related_articles' => [],
            'calendar_year' => 2026,
            'calendar_month' => 12,
            'calendar_events' => [],
            'status' => 'terbit',
        ]);

        $this->getJson("/api/cms/kategori-lembaga/{$lembaga->id}/usage")
            ->assertOk()
            ->assertJsonPath('data.tokoh', 1);

        $this->deleteJson("/api/cms/kategori-lembaga/{$lembaga->id}")
            ->assertUnprocessable();

        $this->putJson("/api/cms/kategori-lembaga/{$lembaga->id}", [
            'nama' => 'Lembaga Baru',
            'slug' => $newLembagaSlug,
            'status' => 'terbit',
        ])->assertOk();

        $freshTokoh = $tokoh->fresh();
        $this->assertSame($newLembagaSlug, $freshTokoh->role_category);
        $this->assertSame([$newLembagaSlug], $freshTokoh->role_categories);
    }

    public function test_batch_endpoints_move_categories_and_delete_records_safely(): void
    {
        $admin = $this->createSuperAdmin();
        $this->actingAs($admin);

        // 1. Artikel batch move & delete
        $a1 = Article::create([
            'title' => 'Batch Art 1', 'slug' => 'batch-art-1-' . uniqid(),
            'category' => 'politik', 'subcategory' => 'sorotan',
            'summary' => 'S', 'body' => 'B', 'image_url' => '/images/test/1.jpg', 'image_alt' => 'A1', 'published_at' => now(), 'status' => 'terbit',
        ]);
        $this->postJson('/api/cms/artikel/batch', [
            'action' => 'move_category', 'ids' => [$a1->id], 'category' => 'hukum', 'subcategory' => 'kasus',
        ])->assertOk();
        $this->assertSame('hukum', $a1->fresh()->category);
        $this->assertSame('kasus', $a1->fresh()->subcategory);

        $this->postJson('/api/cms/artikel/batch', ['action' => 'delete', 'ids' => [$a1->id]])->assertOk();
        $this->assertNull(Article::find($a1->id));

        // 2. Tokoh batch move & delete
        $t1 = Tokoh::create([
            'name' => 'Batch Tokoh', 'slug' => 'batch-tokoh-' . uniqid(),
            'position' => 'Analis', 'role_category' => 'politisi', 'role_categories' => ['politisi'],
            'photo_url' => '/images/test/t.jpg', 'photo_alt' => 'T',
            'stats' => [], 'skor_value' => 80, 'skor_period' => '30 hari', 'skor_explanation' => 'Kinerja',
            'matrix_columns' => [], 'matrix_rows' => [], 'related_articles' => [],
            'calendar_year' => 2026, 'calendar_month' => 12, 'calendar_events' => [],
            'status' => 'terbit',
        ]);
        $this->postJson('/api/cms/tokoh/batch', [
            'action' => 'move_category', 'ids' => [$t1->id], 'role_categories' => ['akademisi', 'pengamat'],
        ])->assertOk();
        $this->assertSame(['akademisi', 'pengamat'], $t1->fresh()->role_categories);
        $this->postJson('/api/cms/tokoh/batch', ['action' => 'delete', 'ids' => [$t1->id]])->assertOk();
        $this->assertNull(Tokoh::find($t1->id));

        // 3. Letter batch move & delete
        $l1 = Letter::create([
            'sender_name' => 'Member', 'sender_email' => 'member@example.test',
            'title' => 'Batch Letter', 'slug' => 'batch-letter-' . uniqid(),
            'category' => 'opini', 'subcategory' => 'politik', 'body' => 'Isi surat',
            'moderation_status' => 'pending', 'status' => 'terbit',
        ]);
        $this->postJson('/api/cms/surat-pembaca/batch', [
            'action' => 'move_category', 'ids' => [$l1->id], 'category' => 'kebijakan', 'subcategory' => 'pendidikan',
        ])->assertOk();
        $this->assertSame('kebijakan', $l1->fresh()->category);
        $this->postJson('/api/cms/surat-pembaca/batch', ['action' => 'delete', 'ids' => [$l1->id]])->assertOk();
        $this->assertNull(Letter::find($l1->id));

        // 4. Survey batch move & delete
        $s1 = Survey::create([
            'title' => 'Batch Survei', 'slug' => 'batch-survei-' . uniqid(),
            'institution' => 'ISF', 'thumbnail_url' => '/images/test/s.jpg',
            'topic' => 'politik', 'region' => 'nasional', 'sample_size' => 100, 'status' => 'terbit',
        ]);
        $this->postJson('/api/cms/survei/batch', [
            'action' => 'move_category', 'ids' => [$s1->id], 'topic' => 'ekonomi',
        ])->assertOk();
        $this->assertSame('ekonomi', $s1->fresh()->topic);
        $this->postJson('/api/cms/survei/batch', ['action' => 'delete', 'ids' => [$s1->id]])->assertOk();
        $this->assertNull(Survey::find($s1->id));

        // 5. Alert batch move & delete
        $al1 = Alert::create([
            'title' => 'Batch Alert', 'summary' => 'Ringkas', 'priority' => 'merah',
            'date' => '2026-12-01', 'sektor' => 'Keuangan', 'status' => 'terbit',
        ]);
        $this->postJson('/api/cms/alert/batch', [
            'action' => 'move_category', 'ids' => [$al1->id], 'sektor' => 'Energi & Tambang',
        ])->assertOk();
        $this->assertSame('Energi & Tambang', $al1->fresh()->sektor);
        $this->postJson('/api/cms/alert/batch', ['action' => 'delete', 'ids' => [$al1->id]])->assertOk();
        $this->assertNull(Alert::find($al1->id));

        // 6. Users batch delete protects super-admin & deletes regular user
        Role::firstOrCreate(['name' => 'member', 'guard_name' => 'web']);
        $regularUser = User::create([
            'name' => 'Member Batch',
            'email' => 'member-batch-' . uniqid() . '@example.test',
            'password' => Hash::make('secret123'),
        ]);
        $regularUser->assignRole('member');

        $this->postJson('/cms/users/batch', [
            'action' => 'delete',
            'ids' => [$admin->id, $regularUser->id],
        ])->assertOk()->assertJsonPath('affected', 1);

        $this->assertNotNull(User::find($admin->id));
        $this->assertSoftDeleted('users', ['id' => $regularUser->id]);
    }

    public function test_mandatory_image_and_logo_validations_reject_empty_payloads(): void
    {
        $admin = $this->createSuperAdmin();
        $this->actingAs($admin);

        $this->postJson('/api/cms/banner', [
            'title' => 'Banner Tanpa Gambar', 'status' => 'terbit',
        ])->assertUnprocessable()->assertJsonValidationErrors('image_url');

        $this->postJson('/api/cms/kursi-parlemen', [
            'periode' => '2024-2029', 'lembaga' => 'DPR', 'partai' => 'Partai Uji', 'jumlah_kursi' => 10, 'status' => 'terbit',
        ])->assertUnprocessable()->assertJsonValidationErrors('logo');

        $this->postJson('/api/cms/survei', [
            'title' => 'Survei Tanpa Thumbnail', 'institution' => 'ISF', 'topic' => 'politik', 'region' => 'nasional', 'sample_size' => 50, 'status' => 'terbit',
        ])->assertUnprocessable()->assertJsonValidationErrors('thumbnail_url');

        $this->postJson('/api/cms/iklan', [
            'title' => 'Iklan Spanduk Tanpa Gambar', 'placement' => 'spanduk', 'status' => 'active',
        ])->assertUnprocessable()->assertJsonValidationErrors('image_url');

        $this->postJson('/api/cms/media-sorotan', [
            'title' => 'Video Tanpa Thumbnail', 'mediaUrl' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
        ])->assertUnprocessable()->assertJsonValidationErrors('imageUrl');
    }

    public function test_public_navigation_endpoint_and_taxonomy_reorder_endpoints(): void
    {
        $admin = $this->createSuperAdmin();
        $this->actingAs($admin);

        $l1 = KategoriLembaga::create(['nama' => 'Lembaga A', 'slug' => 'lembaga-a-' . uniqid(), 'urutan' => 1, 'status' => 'terbit']);
        $l2 = KategoriLembaga::create(['nama' => 'Lembaga B', 'slug' => 'lembaga-b-' . uniqid(), 'urutan' => 2, 'status' => 'terbit']);
        $this->postJson('/api/cms/kategori-lembaga/reorder', [
            'items' => [['id' => $l2->id, 'urutan' => 1], ['id' => $l1->id, 'urutan' => 2]],
        ])->assertOk();
        $this->assertSame(1, $l2->fresh()->urutan);

        $s1 = PolicySector::create(['nama' => 'Sektor A', 'slug' => 'sektor-a-' . uniqid(), 'urutan' => 1, 'status' => 'terbit']);
        $s2 = PolicySector::create(['nama' => 'Sektor B', 'slug' => 'sektor-b-' . uniqid(), 'urutan' => 2, 'status' => 'terbit']);
        $this->postJson('/api/cms/kategori-sektor/reorder', [
            'items' => [['id' => $s2->id, 'urutan' => 1], ['id' => $s1->id, 'urutan' => 2]],
        ])->assertOk();
        $this->assertSame(1, $s2->fresh()->urutan);

        $navRes = $this->getJson('/api/isf/navigation')->assertOk();
        $navData = $navRes->json('data');
        $this->assertNotEmpty($navData);
        $this->assertTrue(collect($navData)->contains('label', 'Beranda'));
        $this->assertTrue(collect($navData)->contains('label', 'Sosok'));
    }
}
