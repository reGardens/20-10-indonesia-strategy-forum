<?php

namespace Tests\Feature;

use App\Models\Isf\Article;
use App\Models\Isf\Category;
use App\Models\Isf\Letter;
use App\Models\Isf\Setting;
use App\Models\Isf\Tag;
use App\Models\Isf\Tokoh;
use App\Models\User;
use App\Services\Isf\IsfCacheService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class Checkpoint19122026Test extends TestCase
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

    protected function tearDown(): void
    {
        IsfCacheService::clearAll();
        parent::tearDown();
    }

    private function makeUser(string $roleName, array $overrides = []): User
    {
        $user = User::create(array_merge([
            'name' => 'Test '.ucfirst($roleName),
            'first_name' => 'Test',
            'last_name' => ucfirst($roleName),
            'email' => 'cp19-'.$roleName.'-'.uniqid().'@example.test',
            'password' => Hash::make('Password123'),
            'allowed_features' => User::defaultFeatures($roleName),
        ], $overrides));
        $user->assignRole($roleName);

        return $user;
    }

    public function test_tags_cms_crud_and_acl_enforcement(): void
    {
        $admin = $this->makeUser('admin');
        $member = $this->makeUser('member');

        // Member cannot access CMS Tags
        $this->actingAs($member)->getJson('/api/cms/tags')->assertForbidden();

        // Admin can create, list, update, delete tags and fetch options
        $slug = 'uji-tag-'.uniqid();
        $created = $this->actingAs($admin)->postJson('/api/cms/tags', [
            'name' => 'Uji Kebijakan Energi',
            'slug' => $slug,
            'description' => 'Tag uji untuk kebijakan energi.',
            'status' => 'terbit',
        ])->assertCreated()->json('data');

        $this->assertSame($slug, $created['slug']);

        $this->actingAs($admin)->getJson('/api/cms/tags?q=Energi')
            ->assertOk()
            ->assertJsonFragment(['slug' => $slug]);

        $this->actingAs($admin)->getJson('/api/cms/artikel/tag-options?q=Energi')
            ->assertOk()
            ->assertJsonFragment(['slug' => $slug]);

        $this->actingAs($admin)->putJson("/api/cms/tags/{$created['id']}", [
            'name' => 'Kebijakan Energi Baru',
            'slug' => $slug,
            'status' => 'terbit',
        ])->assertOk()->assertJsonPath('data.name', 'Kebijakan Energi Baru');

        $this->actingAs($admin)->deleteJson("/api/cms/tags/{$created['id']}")
            ->assertNoContent();
    }

    public function test_article_seo_metadata_and_tags_sync_and_public_search(): void
    {
        $admin = $this->makeUser('admin');
        $tag = Tag::create([
            'name' => 'Reformasi Pajak '.uniqid(),
            'slug' => 'reformasi-pajak-'.uniqid(),
            'status' => 'terbit',
        ]);

        $slug = 'artikel-seo-tag-'.uniqid();
        $res = $this->actingAs($admin)->postJson('/api/cms/artikel', [
            'title' => 'Analisis Kebijakan Fiskal Terbaru',
            'slug' => $slug,
            'category' => 'kebijakan',
            'summary' => 'Ringkasan kebijakan fiskal.',
            'body' => '<p>Naskah lengkap kebijakan fiskal.</p>',
            'meta_title' => 'SEO Title Khusus Fiskal',
            'meta_description' => 'Meta deskripsi khusus SEO artikel.',
            'meta_keywords' => 'fiskal, pajak, apbn',
            'tag_ids' => [$tag->id],
            'status' => 'terbit',
            'published_at' => now()->toDateString(),
        ])->assertCreated();

        $articleId = $res->json('data.id');
        $this->assertSame('SEO Title Khusus Fiskal', $res->json('data.meta_title'));
        $this->assertSame($tag->id, $res->json('data.tags.0.id'));

        // Public detail returns tags
        $this->getJson("/api/isf/artikel/{$slug}")
            ->assertOk()
            ->assertJsonPath('data.tags.0.slug', $tag->slug);

        // SEO service prioritizes custom meta_title & meta_description and derives keywords from article tags
        $articleModel = Article::findOrFail($articleId);
        $this->assertNotNull($articleModel);
        $html = $this->get("/artikel/kebijakan/{$slug}")->assertOk()->getContent();
        $this->assertStringContainsString('SEO Title Khusus Fiskal', $html);
        $this->assertStringContainsString('Meta deskripsi khusus SEO artikel.', $html);
        $this->assertStringContainsString($tag->name, $html);

        // Public search finds article by tag query and ?tag=
        $this->getJson('/api/isf/search?q='.urlencode($tag->name))
            ->assertOk()
            ->assertJsonFragment(['to' => "/artikel/kebijakan/{$slug}"])
            ->assertJsonFragment(['slug' => $tag->slug]);

        $this->getJson('/api/isf/search?tag='.urlencode($tag->slug))
            ->assertOk()
            ->assertJsonFragment(['to' => "/artikel/kebijakan/{$slug}"]);
    }

    public function test_member_article_uses_profile_avatar_and_hides_admin_only_controls(): void
    {
        $avatar = '/storage/isf/avatars/member-dp-test.png';
        $member = $this->makeUser('member', [
            'avatar_url' => $avatar,
            'author_avatar' => $avatar,
        ]);

        $created = $this->actingAs($member)->postJson('/api/cms/artikel', [
            'title' => 'Opini Member Uji DP '.uniqid(),
            'category' => 'opini',
            'summary' => 'Ringkasan opini member.',
            'body' => '<p>Isi opini member.</p>',
            'author_avatar' => '/storage/isf/fake-custom.png',
        ])->assertCreated()->json('data');

        $this->assertSame($avatar, $created['author_avatar']);
        $this->assertSame('draf', $created['status']);
        $this->assertNotEmpty($created['slug']);
    }

    public function test_quick_create_tokoh_from_article_form_requires_only_name_and_primary_category(): void
    {
        $admin = $this->makeUser('admin');

        $res = $this->actingAs($admin)->postJson('/api/cms/tokoh', [
            'quick_create' => true,
            'name' => 'Dr. Siti Amanah '.uniqid(),
            'role_category' => 'akademisi-pakar',
        ])->assertCreated();

        $data = $res->json('data');
        $this->assertSame('terbit', $data['status']);
        $this->assertSame('-', $data['position']);
        $this->assertSame('akademisi-pakar', $data['role_category']);
        $this->assertNotEmpty($data['slug']);
        $this->assertNotNull(Tokoh::find($data['id']));
    }

    public function test_slug_check_endpoint_detects_duplicates_across_modules(): void
    {
        $admin = $this->makeUser('admin');
        $slug = 'slug-ganda-uji-'.uniqid();

        $article = Article::create([
            'title' => 'Artikel Slug Ganda',
            'slug' => $slug,
            'category' => 'politik',
            'summary' => 'Ringkasan',
            'body' => '<p>Isi</p>',
            'status' => 'terbit',
            'published_at' => now(),
        ]);

        $this->actingAs($admin)
            ->getJson('/api/cms/slug-check?module=artikel&slug='.urlencode($slug))
            ->assertOk()
            ->assertJsonPath('exists', true)
            ->assertJsonPath('available', false);

        $this->actingAs($admin)
            ->getJson('/api/cms/slug-check?module=artikel&slug='.urlencode($slug).'&exclude_id='.$article->id)
            ->assertOk()
            ->assertJsonPath('exists', false)
            ->assertJsonPath('available', true);
    }

    public function test_hot_news_supports_tag_search_and_multi_article_selection(): void
    {
        $superAdmin = $this->makeUser('super-admin');
        $tag = Tag::create([
            'name' => 'Energi Hijau '.uniqid(),
            'slug' => 'energi-hijau-'.uniqid(),
            'status' => 'terbit',
        ]);

        $article = Article::create([
            'title' => 'Transisi Energi Nasional',
            'slug' => 'transisi-energi-'.uniqid(),
            'category' => 'kebijakan',
            'summary' => 'Ringkasan energi.',
            'body' => '<p>Konten energi.</p>',
            'status' => 'terbit',
            'published_at' => now(),
        ]);
        $article->tags()->sync([$tag->id]);

        // Options endpoint filters by tag and returns tags array
        $this->actingAs($superAdmin)
            ->getJson('/api/cms/hot-news/article-options?q='.urlencode($tag->name))
            ->assertOk()
            ->assertJsonFragment(['id' => $article->id, 'slug' => $tag->slug]);

        // Multi-create hot news from article_ids
        $res = $this->actingAs($superAdmin)
            ->postJson('/api/cms/hot-news', [
                'article_ids' => [$article->id],
                'status' => 'terbit',
            ])->assertCreated();

        $createdItem = $res->json('data.0');
        $this->assertSame($article->id, $createdItem['article_id']);
        $this->assertSame($tag->name, $createdItem['tags'][0]['name']);
        $this->assertNotNull(Setting::get('beranda'));
    }

    public function test_edited_subcategory_preserves_exact_cms_slug_in_navigation_and_rubrik_urls(): void
    {
        $admin = $this->makeUser('super-admin');

        $hukumParent = Category::firstOrCreate(
            ['slug' => 'hukum', 'parent_id' => null],
            ['name' => 'Hukum', 'status' => 'terbit', 'order' => 2, 'show_in_menu' => true]
        );
        $subSlug = 'hukum-pidana-uji';
        $sub = Category::create([
            'parent_id' => $hukumParent->id,
            'name' => 'Hukum Pidana Awal',
            'slug' => 'pidana-awal-'.uniqid(),
            'status' => 'terbit',
            'order' => 98,
            'show_in_menu' => true,
        ]);

        // Edit sub-menu kategori di CMS menjadi "Hukum Pidana Uji" -> slug "hukum-pidana-uji"
        $this->actingAs($admin)->putJson("/api/cms/kategori/{$sub->id}", [
            'parent_id' => $hukumParent->id,
            'name' => 'Hukum Pidana Uji',
            'slug' => $subSlug,
            'status' => 'terbit',
        ])->assertOk()->assertJsonPath('data.slug', $subSlug);

        IsfCacheService::clearAll();

        // Navigasi landing page tidak memotong prefix "hukum-" -> "/hukum/hukum-pidana-uji" (persis CMS)
        $nav = collect($this->getJson('/api/isf/navigation')->assertOk()->json('data'));
        $hukumNav = $nav->firstWhere('to', '/hukum');
        $child = collect($hukumNav['children'] ?? [])->firstWhere('label', 'Hukum Pidana Uji');
        $this->assertNotNull($child);
        $this->assertSame('/hukum/hukum-pidana-uji', $child['to']);

        // Kebijakan Publik juga memakai slug persis CMS ("kebijakan-ekonomi"), bukan dipotong ("ekonomi")
        $kebijakanNav = $nav->firstWhere('to', '/kebijakan');
        $ekonomiChild = collect($kebijakanNav['children'] ?? [])->firstWhere('label', 'Ekonomi');
        $this->assertSame('/kebijakan/kebijakan-ekonomi', $ekonomiChild['to'] ?? null);

        $this->getJson('/api/isf/kebijakan-publik')
            ->assertOk()
            ->assertJsonFragment(['slug' => 'kebijakan-ekonomi']);
    }

    public function test_article_new_tags_auto_create_and_tag_options_prioritize_top_10_usage(): void
    {
        $admin = $this->makeUser('admin');
        $popularSlug = 'tag-populer-'.uniqid();
        $popularTag = Tag::create([
            'name' => 'Tag Populer '.uniqid(),
            'slug' => $popularSlug,
            'status' => 'terbit',
        ]);
        $unusedTag = Tag::create([
            'name' => 'Tag Jarang '.uniqid(),
            'slug' => 'tag-jarang-'.uniqid(),
            'status' => 'terbit',
        ]);

        // Hubungkan 2 artikel ke $popularTag dan sisipkan 1 new_tag baru
        $newTagName = 'Inovasi Energi '.uniqid();
        $res1 = $this->actingAs($admin)->postJson('/api/cms/artikel', [
            'title' => 'Artikel Tag Populer 1 '.uniqid(),
            'slug' => 'artikel-tag-1-'.uniqid(),
            'category' => 'kebijakan',
            'summary' => 'Ringkasan',
            'body' => '<p>Body</p>',
            'tag_ids' => [$popularTag->id],
            'new_tags' => [$newTagName],
            'status' => 'terbit',
            'published_at' => now()->toDateString(),
        ])->assertCreated();

        $tagNames = collect($res1->json('data.tags'))->pluck('name')->all();
        $this->assertContains($popularTag->name, $tagNames);
        $this->assertContains($newTagName, $tagNames);
        $this->assertDatabaseHas('isf_tags', ['name' => $newTagName]);

        $options = collect($this->actingAs($admin)->getJson('/api/cms/artikel/tag-options')
            ->assertOk()
            ->json('data'));
        $this->assertLessThanOrEqual(10, $options->count());
        $popularIdx = $options->search(fn ($t) => $t['id'] === $popularTag->id);
        $unusedIdx = $options->search(fn ($t) => $t['id'] === $unusedTag->id);
        if ($unusedIdx !== false) {
            $this->assertLessThan($unusedIdx, $popularIdx);
        }
    }

    public function test_renaming_main_category_slug_preserves_rubrik_key_and_modern_routes(): void
    {
        $superAdmin = $this->makeUser('super-admin');
        $politikCat = Category::query()->whereNull('parent_id')->where('slug', 'politik')->firstOrFail();

        $this->actingAs($superAdmin)->putJson("/api/cms/kategori/{$politikCat->id}", [
            'name' => 'Politik Test',
            'slug' => 'politik-test',
            'description' => 'Deskripsi politik baru',
            'status' => 'terbit',
            'show_in_menu' => true,
        ])->assertOk()
            ->assertJsonPath('data.slug', 'politik-test')
            ->assertJsonPath('data.rubrik_key', 'politik');

        IsfCacheService::clearAll();

        $nav = collect($this->getJson('/api/isf/navigation')->assertOk()->json('data'));
        $politikNav = $nav->firstWhere('rubrikKey', 'politik');
        $this->assertNotNull($politikNav);
        $this->assertSame('/politik-test', $politikNav['to']);
        $this->assertSame('Politik Test', $politikNav['label']);
        $this->assertSame('Deskripsi politik baru', $politikNav['description']);

        $this->get('/politik-test')->assertOk();
        $this->getJson('/api/isf/politik')
            ->assertOk()
            ->assertJsonPath('rubrik.title', 'Politik Test')
            ->assertJsonPath('rubrik.to', '/politik-test')
            ->assertJsonPath('rubrik.key', 'politik');
    }

    public function test_tags_support_up_to_500_characters(): void
    {
        $admin = $this->makeUser('admin');
        $longTagName = str_repeat('a', 490).'-'.uniqid();
        $longTagName = substr($longTagName, 0, 500);

        $created = $this->actingAs($admin)->postJson('/api/cms/tags', [
            'name' => $longTagName,
        ])->assertCreated()->json('data');

        $this->assertSame($longTagName, $created['name']);
        $this->assertSame(500, strlen($created['name']));
    }

    public function test_quick_tokoh_can_only_be_edited_or_deleted_from_article_when_created_from_article(): void
    {
        $admin = $this->makeUser('admin');

        $quickCreated = $this->actingAs($admin)->postJson('/api/cms/artikel/quick-tokoh', [
            'name' => 'Tokoh Artikel '.uniqid(),
            'role_category' => 'ekonom-pelaku-usaha',
        ])->assertCreated()->json('data');

        $this->assertTrue((bool) $quickCreated['is_quick_created']);

        // Update & delete quick-created tokoh succeeds
        $this->actingAs($admin)->putJson("/api/cms/artikel/quick-tokoh/{$quickCreated['id']}", [
            'name' => 'Tokoh Artikel Diubah',
            'role_category' => 'akademisi-pakar',
        ])->assertOk()->assertJsonPath('data.name', 'Tokoh Artikel Diubah');

        $this->actingAs($admin)->deleteJson("/api/cms/artikel/quick-tokoh/{$quickCreated['id']}")
            ->assertNoContent();

        // Tokoh created from regular Direktori Sosok cannot be edited/deleted via article quick endpoints
        $normalTokoh = Tokoh::create([
            'slug' => 'tokoh-normal-'.uniqid(),
            'name' => 'Tokoh Normal Direktori',
            'position' => 'Ketua Lembaga',
            'role_category' => 'eksekutif-birokrat',
            'stats' => [],
            'matrix_columns' => ['Inisiasi'],
            'matrix_rows' => [],
            'related_articles' => [],
            'calendar_year' => 2026,
            'calendar_month' => 12,
            'calendar_events' => [],
            'skor_value' => 75,
            'skor_period' => 'Pekan Ini',
            'skor_explanation' => '-',
            'status' => 'terbit',
            'is_quick_created' => false,
        ]);

        $this->actingAs($admin)->putJson("/api/cms/artikel/quick-tokoh/{$normalTokoh->id}", [
            'name' => 'Coba Ubah Paksa',
            'role_category' => 'eksekutif-birokrat',
        ])->assertForbidden();

        $this->actingAs($admin)->deleteJson("/api/cms/artikel/quick-tokoh/{$normalTokoh->id}")
            ->assertForbidden();
    }

    public function test_activity_endpoint_filters_by_action(): void
    {
        $superAdmin = $this->makeUser('super-admin');

        \App\Models\Isf\ActivityLog::create([
            'user_id' => $superAdmin->id,
            'user_name' => $superAdmin->name,
            'user_role' => 'super-admin',
            'type' => 'artikel',
            'type_label' => 'Artikel',
            'action' => 'created',
            'action_label' => 'membuat artikel terbaru',
            'target_label' => 'Artikel Filter Tambah '.uniqid(),
            'category' => 'politik',
            'status' => 'terbit',
        ]);

        \App\Models\Isf\ActivityLog::create([
            'user_id' => $superAdmin->id,
            'user_name' => $superAdmin->name,
            'user_role' => 'super-admin',
            'type' => 'interaksi',
            'type_label' => 'Save & Like',
            'action' => 'created',
            'action_label' => 'menyukai',
            'target_label' => 'Artikel Filter Suka '.uniqid(),
            'category' => 'artikel',
            'status' => 'like',
        ]);

        $resTambah = $this->actingAs($superAdmin)
            ->getJson("/api/cms/aktifitas?action=tambah&user_id={$superAdmin->id}&content=artikel")
            ->assertOk();
        $this->assertNotEmpty($resTambah->json('users'));
        foreach ($resTambah->json('data') as $row) {
            $this->assertSame('created', $row['action']);
            $this->assertSame('artikel', $row['type']);
        }

        $resSukaSimpan = $this->actingAs($superAdmin)->getJson('/api/cms/aktifitas?action=suka_simpan&content=artikel')->assertOk();
        $this->assertNotEmpty($resSukaSimpan->json('data'));

        $this->actingAs($superAdmin)
            ->getJson('/api/cms/aktifitas/users?page=1&per_page=10')
            ->assertOk()
            ->assertJsonStructure(['data', 'current_page', 'last_page', 'total']);
    }
}
