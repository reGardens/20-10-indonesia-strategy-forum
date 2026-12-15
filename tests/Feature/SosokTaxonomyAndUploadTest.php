<?php

namespace Tests\Feature;

use App\Models\Isf\Article;
use App\Models\Isf\Category;
use App\Models\Isf\Infographic;
use App\Models\Isf\KategoriLembaga;
use App\Models\Isf\Tokoh;
use App\Models\User;
use App\Services\Isf\IsfCacheService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SosokTaxonomyAndUploadTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Role::firstOrCreate(['name' => 'super-admin', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'member', 'guard_name' => 'web']);
        IsfCacheService::clearAll();
    }

    private function makeUser(string $roleName, ?array $features = null): User
    {
        $user = User::create([
            'name' => 'Uji ' . ucfirst($roleName),
            'first_name' => 'Uji',
            'last_name' => ucfirst($roleName),
            'email' => 'sosok-tax-' . $roleName . '-' . uniqid() . '@example.test',
            'password' => Hash::make('Password123'),
            'allowed_features' => $features ?? User::defaultFeatures($roleName),
        ]);
        $user->assignRole($roleName);

        return $user;
    }

    public function test_public_sosok_returns_new_taxonomy_order_and_filters_primary_and_secondary(): void
    {
        $uniqueName = 'Tokoh Ganda Tax ' . uniqid();
        $tokoh = Tokoh::create([
            'slug' => 'tokoh-ganda-tax-' . uniqid(),
            'name' => $uniqueName,
            'position' => 'Ketua Komisi DPR & Mantan Menko PMK',
            'role_category' => 'legislatif-politisi',
            'role_categories' => ['legislatif-politisi', 'eksekutif-birokrat', 'akademisi-pakar'],
            'photo_url' => '/images/test/tokoh.jpg',
            'photo_alt' => 'Foto Tokoh',
            'stats' => [],
            'skor_value' => 85,
            'skor_period' => '30 hari',
            'skor_explanation' => 'Kinerja',
            'matrix_columns' => ['Inisiasi'],
            'matrix_rows' => [],
            'related_articles' => [],
            'calendar_year' => 2026,
            'calendar_month' => 12,
            'calendar_events' => [],
            'status' => 'terbit',
        ]);

        // 1. Daftar Tab Filter Utama berurutan sesuai pilar ISF
        $allRes = $this->getJson('/api/isf/sosok')->assertOk();
        $tabSlugs = array_column($allRes->json('rubrik.kategoriOptions') ?? [], 'slug');
        $this->assertSame([
            'semua',
            'eksekutif-birokrat',
            'legislatif-politisi',
            'hukum-yudikatif',
            'akademisi-pakar',
            'ekonom-pelaku-usaha',
            'aktivis-masyarakat-sipil',
            'tokoh-masyarakat-agama',
        ], array_slice($tabSlugs, 0, 8));

        // 2. Filter menggunakan Kategori Utama -> muncul & label dibatasi maksimal 2
        $primaryRes = $this->getJson('/api/isf/sosok?kategori=legislatif-politisi')->assertOk();
        $foundPrimary = collect($primaryRes->json('items'))->firstWhere('id', $tokoh->id);
        $this->assertNotNull($foundPrimary);
        $this->assertCount(2, $foundPrimary['role_category_labels']);
        $this->assertSame(['Legislatif & Politisi', 'Eksekutif & Birokrat'], $foundPrimary['role_category_labels']);

        // 3. Filter menggunakan Kategori Tambahan -> tetap muncul
        $secondaryRes = $this->getJson('/api/isf/sosok?kategori=eksekutif-birokrat')->assertOk();
        $foundSecondary = collect($secondaryRes->json('items'))->firstWhere('id', $tokoh->id);
        $this->assertNotNull($foundSecondary);

        // 4. Route web /sosok/{kategori} untuk kategori baru merespons 200
        $this->get('/sosok/eksekutif-birokrat')->assertOk();
        $this->get('/sosok/ekonom-pelaku-usaha')->assertOk();
    }

    public function test_tokoh_cms_validation_enforces_primary_and_optional_single_secondary_category(): void
    {
        $admin = $this->makeUser('super-admin');
        $this->actingAs($admin);

        // Menolak > 2 kategori via array role_categories
        $this->postJson('/api/cms/tokoh', [
            'slug' => 'tokoh-lebih-dari-dua-' . uniqid(),
            'name' => 'Tokoh Tiga Kategori',
            'position' => 'Pengamat',
            'role_category' => 'eksekutif-birokrat',
            'role_categories' => ['eksekutif-birokrat', 'legislatif-politisi', 'akademisi-pakar'],
            'matrix_columns' => ['Inisiasi'],
            'matrix_rows' => [],
            'related_articles' => [],
            'status' => 'terbit',
        ])->assertUnprocessable()->assertJsonValidationErrors(['role_categories']);

        // Menerima 1 Kategori Utama + 1 Kategori Tambahan
        $res = $this->postJson('/api/cms/tokoh', [
            'slug' => 'tokoh-dua-sah-' . uniqid(),
            'name' => 'Tokoh Peran Ganda',
            'position' => 'Ekonom & Mantan Menteri',
            'role_category' => 'ekonom-pelaku-usaha',
            'secondary_role_category' => 'eksekutif-birokrat',
            'matrix_columns' => ['Inisiasi'],
            'matrix_rows' => [],
            'related_articles' => [],
            'status' => 'terbit',
        ])->assertCreated();

        $this->assertSame('ekonom-pelaku-usaha', $res->json('data.role_category'));
        $this->assertSame(['ekonom-pelaku-usaha', 'eksekutif-birokrat'], $res->json('data.role_categories'));
    }

    public function test_kategori_sosok_has_dedicated_acl_feature_and_routes(): void
    {
        $onlyTokohAdmin = $this->makeUser('admin', ['tokoh']);
        $kategoriSosokAdmin = $this->makeUser('admin', ['kategori_sosok']);
        $member = $this->makeUser('member');

        // User dengan fitur 'tokoh' saja tidak otomatis dapat mengakses 'kategori_sosok'
        $this->actingAs($onlyTokohAdmin)->get('/cms/kategori-sosok')->assertForbidden();
        $this->actingAs($onlyTokohAdmin)->getJson('/api/cms/kategori-sosok')->assertForbidden();

        // User dengan fitur 'kategori_sosok' dapat mengakses halaman & API Kategori Sosok
        $this->actingAs($kategoriSosokAdmin)->get('/cms/kategori-sosok')->assertOk();
        $this->actingAs($kategoriSosokAdmin)->getJson('/api/cms/kategori-sosok')->assertOk();

        // Member tanpa fitur ditolak
        $this->actingAs($member)->getJson('/api/cms/kategori-sosok')->assertForbidden();

        $kat = KategoriLembaga::first();
        $this->assertNotNull($kat);
    }

    public function test_cms_image_upload_enforces_3mb_max_and_returns_filename_and_size(): void
    {
        Storage::fake('public');
        $admin = $this->makeUser('super-admin');
        $this->actingAs($admin);

        $validImage = UploadedFile::fake()->image('sampul-artikel.png', 1200, 800);
        $okRes = $this->postJson('/api/cms/media/upload', [
            'image' => $validImage,
        ])->assertOk();

        $okRes->assertJsonStructure(['success', 'url', 'filename', 'original_name', 'size', 'size_bytes', 'type']);
        $this->assertSame('sampul-artikel.png', $okRes->json('original_name'));

        $oversized = UploadedFile::fake()->create('terlalu-besar.jpg', 3500, 'image/jpeg');
        $this->postJson('/api/cms/media/upload', [
            'image' => $oversized,
        ])->assertUnprocessable()->assertJsonValidationErrors(['image']);
    }

    public function test_subcategory_usage_and_deactivate_detect_articles_across_prefixed_and_unprefixed_slugs(): void
    {
        $admin = $this->makeUser('super-admin');
        $this->actingAs($admin);

        $parent = Category::firstOrCreate(
            ['slug' => 'hukum', 'parent_id' => null],
            ['name' => 'Hukum', 'status' => 'terbit', 'order' => 2, 'show_in_menu' => true]
        );
        $subPrefixed = Category::updateOrCreate(
            ['slug' => 'hukum-regulasi', 'parent_id' => $parent->id],
            ['name' => 'Perundang-undangan', 'status' => 'terbit', 'order' => 1, 'show_in_menu' => true]
        );

        $beforeUsage = (int) ($this->getJson("/api/cms/kategori/{$subPrefixed->id}/usage")->assertOk()->json('data.articles') ?? 0);

        $article = Article::create([
            'title' => 'Artikel Sub Unprefixed Uji',
            'slug' => 'artikel-sub-unprefixed-' . uniqid(),
            'category' => 'hukum',
            'subcategory' => 'regulasi',
            'summary' => 'Ringkasan uji.',
            'body' => '<p>Isi</p>',
            'status' => 'terbit',
            'published_at' => now(),
        ]);

        $this->getJson("/api/cms/kategori/{$subPrefixed->id}/usage")
            ->assertOk()
            ->assertJsonPath('data.articles', $beforeUsage + 1);

        $this->postJson("/api/cms/kategori/{$subPrefixed->id}/deactivate-menu", [
            'action' => 'hide',
        ])->assertOk();

        $this->assertFalse((bool) $subPrefixed->fresh()->show_in_menu);
        $this->assertSame('draf', $article->fresh()->status);
    }

    public function test_cms_infografik_list_includes_image_url_for_table_preview(): void
    {
        $admin = $this->makeUser('super-admin');
        $this->actingAs($admin);

        $info = Infographic::create([
            'title' => 'Infografik Tabel Uji',
            'slug' => 'infografik-tabel-uji-' . uniqid(),
            'category' => 'politik',
            'image_url' => '/images/test/infografik-uji.webp',
            'image_alt' => 'Alt infografik',
            'published_at' => now(),
            'status' => 'terbit',
        ]);

        $res = $this->getJson('/api/cms/infografik?per_page=100')->assertOk();
        $found = collect($res->json('data'))->firstWhere('id', $info->id);
        $this->assertNotNull($found);
        $this->assertSame('/images/test/infografik-uji.webp', $found['image_url']);
    }
}
