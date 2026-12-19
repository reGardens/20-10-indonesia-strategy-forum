<?php

namespace Tests\Feature;

use App\Models\Isf\Article;
use App\Models\Isf\Category;
use App\Models\Isf\Qris;
use App\Models\User;
use App\Services\Isf\IsfCacheService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class Checkpoint13122026Test extends TestCase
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

    private function makeUser(string $roleName): User
    {
        $user = User::create([
            'name' => 'Test ' . ucfirst($roleName),
            'first_name' => 'Test',
            'last_name' => ucfirst($roleName),
            'email' => 'cp-' . $roleName . '-' . uniqid() . '@example.test',
            'password' => Hash::make('Password123'),
            'allowed_features' => User::defaultFeatures($roleName),
        ]);
        $user->assignRole($roleName);

        return $user;
    }

    public function test_hukum_regulasi_wording_removed_and_cms_category_rename_syncs_beranda_and_breadcrumb(): void
    {
        $hukumRes = $this->getJson('/api/isf/hukum');
        $hukumRes->assertOk();
        $subNames = array_column($hukumRes->json('rubrik.subkategori') ?? [], 'name');
        $this->assertNotContains('Regulasi & Perundang-undangan', $subNames);
        $this->assertContains('Perundang-undangan', $subNames);

        $kebijakan = Category::updateOrCreate(
            ['slug' => 'kebijakan', 'parent_id' => null],
            ['name' => 'Ekonomi Strategis', 'status' => 'terbit', 'order' => 3, 'show_in_menu' => true]
        );
        IsfCacheService::clearAll();

        $article = Article::create([
            'title' => 'Artikel Uji Sync Kategori',
            'slug' => 'artikel-uji-sync-kategori-' . uniqid(),
            'category' => 'kebijakan',
            'summary' => 'Ringkasan uji.',
            'body' => '<p>Isi artikel uji.</p>',
            'status' => 'terbit',
            'published_at' => now(),
        ]);

        $beranda = $this->getJson('/api/isf/beranda');
        $beranda->assertOk();
        $this->assertSame('Ekonomi Strategis', $beranda->json('sections.kebijakan.title'));

        $detail = $this->getJson('/api/isf/artikel/' . $article->slug);
        $detail->assertOk();
        $this->assertSame('Ekonomi Strategis', $detail->json('data.kategori.title'));
        $this->assertSame('Ekonomi Strategis', $detail->json('data.category'));
        $this->assertNotNull($kebijakan->id);
    }

    public function test_subcategory_deactivate_menu_supports_move_and_hide_actions(): void
    {
        $admin = $this->makeUser('super-admin');

        $parent = Category::firstOrCreate(
            ['slug' => 'politik', 'parent_id' => null],
            ['name' => 'Politik', 'status' => 'terbit', 'order' => 1, 'show_in_menu' => true]
        );
        $sourceSub = Category::create([
            'parent_id' => $parent->id,
            'name' => 'Sub Lama ' . uniqid(),
            'slug' => 'sub-lama-' . uniqid(),
            'status' => 'terbit',
            'order' => 10,
            'show_in_menu' => true,
        ]);
        $targetSub = Category::create([
            'parent_id' => $parent->id,
            'name' => 'Sub Baru ' . uniqid(),
            'slug' => 'sub-baru-' . uniqid(),
            'status' => 'terbit',
            'order' => 11,
            'show_in_menu' => true,
        ]);

        $movedArticle = Article::create([
            'title' => 'Artikel Pindah Sub',
            'slug' => 'artikel-pindah-sub-' . uniqid(),
            'category' => 'politik',
            'subcategory' => $sourceSub->slug,
            'status' => 'terbit',
            'published_at' => now(),
        ]);

        $this->actingAs($admin)
            ->postJson("/api/cms/kategori/{$sourceSub->id}/deactivate-menu", [
                'action' => 'move',
                'target_subcategory_id' => $targetSub->id,
            ])
            ->assertOk()
            ->assertJsonPath('affected_articles', 1);

        $this->assertFalse((bool) $sourceSub->fresh()->show_in_menu);
        $this->assertSame($targetSub->slug, $movedArticle->fresh()->subcategory);

        // Now test action = 'hide' on targetSub
        $this->actingAs($admin)
            ->postJson("/api/cms/kategori/{$targetSub->id}/deactivate-menu", [
                'action' => 'hide',
            ])
            ->assertOk()
            ->assertJsonPath('affected_articles', 1);

        $this->assertFalse((bool) $targetSub->fresh()->show_in_menu);
        $this->assertSame('draf', $movedArticle->fresh()->status);
        $this->assertNull($movedArticle->fresh()->deleted_at);
    }

    public function test_users_form_excludes_super_admin_and_accepts_register_style_fields(): void
    {
        $superAdmin = $this->makeUser('super-admin');

        $createPage = $this->actingAs($superAdmin)->get('/cms/users/create');
        $createPage->assertOk();
        $roles = $createPage->original->getData()['page']['props']['roles'] ?? [];
        $roleNames = array_column($roles, 'name');
        $this->assertNotContains('super-admin', $roleNames);
        $this->assertContains('admin', $roleNames);
        $this->assertContains('member', $roleNames);

        $blockedRes = $this->actingAs($superAdmin)->post('/cms/users', [
            'first_name' => 'Forbidden',
            'last_name' => 'Super',
            'email' => 'forbidden-super-' . uniqid() . '@example.test',
            'password' => 'Password123',
            'password_confirmation' => 'Password123',
            'role' => 'super-admin',
        ]);
        $blockedRes->assertSessionHasErrors('role');

        $email = 'cms-register-' . uniqid() . '@example.test';
        $avatar = '/storage/uploads/2026/12/sinta-avatar.webp';
        $this->actingAs($superAdmin)->post('/cms/users', [
            'first_name' => 'Sinta',
            'last_name' => 'Dewi',
            'whatsapp' => '081234567890',
            'avatar_url' => $avatar,
            'email' => $email,
            'password' => 'Password123',
            'password_confirmation' => 'Password123',
            'role' => 'admin',
        ])->assertRedirect(route('cms.users.index'));

        $created = User::where('email', $email)->firstOrFail();
        $this->assertSame('Sinta Dewi', $created->name);
        $this->assertSame($avatar, $created->avatar_url);
        $this->assertTrue($created->hasRole('admin'));

        // Pastikan halaman edit & index menyertakan avatar_url dan update berhasil
        $editPage = $this->actingAs($superAdmin)->get("/cms/users/{$created->id}/edit")->assertOk();
        $this->assertSame($avatar, $editPage->original->getData()['page']['props']['user']['avatar_url'] ?? null);

        $updatedAvatar = 'https://cdn.example.test/avatar-sinta-v2.png';
        $this->actingAs($superAdmin)->put("/cms/users/{$created->id}", [
            'first_name' => 'Sinta',
            'last_name' => 'Dewi',
            'whatsapp' => '081234567890',
            'avatar_url' => $updatedAvatar,
            'email' => $email,
            'role' => 'admin',
        ])->assertRedirect(route('cms.users.index'));

        $this->assertSame($updatedAvatar, $created->fresh()->avatar_url);

        // Tolak scheme tidak aman pada avatar_url
        $this->actingAs($superAdmin)->put("/cms/users/{$created->id}", [
            'first_name' => 'Sinta',
            'last_name' => 'Dewi',
            'avatar_url' => 'javascript:alert(1)',
            'email' => $email,
            'role' => 'admin',
        ])->assertSessionHasErrors('avatar_url');

        $indexPage = $this->actingAs($superAdmin)->get('/cms/users')->assertOk();
        $listed = collect($indexPage->original->getData()['page']['props']['users']['data'] ?? [])->firstWhere('id', $created->id);
        $this->assertSame($updatedAvatar, $listed['avatar_url'] ?? null);
    }

    public function test_acl_role_hierarchy_and_granular_crud_enforcement(): void
    {
        $superAdmin = $this->makeUser('super-admin');
        $admin = $this->makeUser('admin');
        $adminRole = Role::where('name', 'admin')->firstOrFail();
        $memberRole = Role::where('name', 'member')->firstOrFail();

        // Admin only sees member role in ACL props
        $adminAclPage = $this->actingAs($admin)->get('/cms/acl');
        $adminAclPage->assertOk();
        $adminVisibleRoles = array_column($adminAclPage->original->getData()['page']['props']['roles'] ?? [], 'name');
        $this->assertSame(['member'], $adminVisibleRoles);

        // Admin cannot mutate admin role ACL
        $this->actingAs($admin)
            ->post("/cms/acl/roles/{$adminRole->id}/toggle-action", [
                'feature' => 'artikel',
                'action' => 'delete',
            ])
            ->assertStatus(403);

        // Admin CAN mutate member role ACL
        $this->actingAs($admin)
            ->post("/cms/acl/roles/{$memberRole->id}/toggle-action", [
                'feature' => 'artikel',
                'action' => 'create',
            ])
            ->assertRedirect(route('cms.acl.index'));

        // Super admin sees roles ordered alphabetically and can disable DELETE + CREATE on admin's 'artikel'
        $superAclPage = $this->actingAs($superAdmin)->get('/cms/acl');
        $superVisibleRoles = array_column($superAclPage->original->getData()['page']['props']['roles'] ?? [], 'name');
        $this->assertContains('admin', $superVisibleRoles);
        $this->assertContains('member', $superVisibleRoles);
        $expectedSorted = $superVisibleRoles;
        sort($expectedSorted, SORT_STRING);
        $this->assertSame($expectedSorted, $superVisibleRoles);

        $this->actingAs($superAdmin)
            ->post("/cms/acl/roles/{$adminRole->id}/toggle-action", [
                'feature' => 'artikel',
                'action' => 'delete',
            ])
            ->assertRedirect(route('cms.acl.index'));

        $article = Article::create([
            'title' => 'Artikel ACL Test',
            'slug' => 'artikel-acl-test-' . uniqid(),
            'category' => 'politik',
            'status' => 'draf',
            'published_at' => now(),
        ]);

        // Admin still has view/create/edit on artikel, but DELETE is 403
        $adminFresh = $admin->fresh();
        $this->actingAs($adminFresh)->getJson('/api/cms/artikel')->assertOk();
        $this->actingAs($adminFresh)->get('/cms/artikel/create')->assertOk();
        $this->actingAs($adminFresh)->deleteJson("/api/cms/artikel/{$article->id}")->assertStatus(403);

        // Disable CREATE for admin as well
        $this->actingAs($superAdmin)
            ->post("/cms/acl/roles/{$adminRole->id}/toggle-action", [
                'feature' => 'artikel',
                'action' => 'create',
            ])
            ->assertRedirect(route('cms.acl.index'));

        $adminFresh = $admin->fresh();
        $this->actingAs($adminFresh)->get('/cms/artikel/create')->assertStatus(403);
        $this->actingAs($adminFresh)->postJson('/api/cms/artikel', [
            'title' => 'Blocked Create',
            'category' => 'politik',
            'status' => 'draf',
        ])->assertStatus(403);
    }

    public function test_qris_cms_module_crud_and_feature_protection(): void
    {
        $superAdmin = $this->makeUser('super-admin');
        $memberWithoutQris = $this->makeUser('member');

        $this->actingAs($memberWithoutQris)->get('/cms/qris')->assertStatus(403);
        $this->actingAs($memberWithoutQris)->getJson('/api/cms/qris')->assertStatus(403);

        $this->actingAs($superAdmin)->get('/cms/qris')->assertOk();
        $this->actingAs($superAdmin)->get('/cms/qris/create')->assertOk();

        $createRes = $this->actingAs($superAdmin)->postJson('/api/cms/qris', [
            'title' => 'QRIS Donasi Utama',
            'description' => 'Scan QRIS 1:1 untuk dukungan riset.',
            'image_url' => '/images/qris-test.png',
            'status' => 'terbit',
        ]);
        $createRes->assertStatus(201);
        $id = $createRes->json('data.id');

        $this->actingAs($superAdmin)->getJson('/api/cms/qris')
            ->assertOk()
            ->assertJsonFragment(['title' => 'QRIS Donasi Utama']);

        $this->actingAs($superAdmin)->putJson("/api/cms/qris/{$id}", [
            'title' => 'QRIS Donasi Diperbarui',
            'description' => 'Deskripsi baru.',
            'image_url' => '/images/qris-test-v2.png',
            'status' => 'draf',
        ])->assertOk();

        $this->assertDatabaseHas('isf_qris', [
            'id' => $id,
            'title' => 'QRIS Donasi Diperbarui',
            'status' => 'draf',
        ]);

        $this->actingAs($superAdmin)->deleteJson("/api/cms/qris/{$id}")->assertNoContent();
        $this->assertNull(Qris::find($id));
    }

    public function test_dynamic_category_and_subcategory_urls_sync_from_cms(): void
    {
        $parentSlug = 'rubrik-dinamis-' . uniqid();
        $subSlug = 'sub-dinamis-' . uniqid();

        $parent = Category::create([
            'name' => 'Rubrik Dinamis',
            'slug' => $parentSlug,
            'status' => 'terbit',
            'order' => 88,
            'show_in_menu' => true,
        ]);
        Category::create([
            'parent_id' => $parent->id,
            'name' => 'Sub Dinamis',
            'slug' => $subSlug,
            'status' => 'terbit',
            'order' => 1,
            'show_in_menu' => true,
        ]);
        IsfCacheService::clearAll();

        $nav = collect($this->getJson('/api/isf/navigation')->assertOk()->json('data'));
        $parentNav = $nav->firstWhere('label', 'Rubrik Dinamis');
        $this->assertNotNull($parentNav);
        $this->assertSame("/{$parentSlug}", $parentNav['to']);
        $subChild = collect($parentNav['children'] ?? [])->firstWhere('label', 'Sub Dinamis');
        $this->assertSame("/{$parentSlug}/{$subSlug}", $subChild['to'] ?? null);

        $this->get("/{$parentSlug}")->assertOk();
        $this->get("/{$parentSlug}/{$subSlug}")->assertOk();
        $this->get('/hukum/perundang-undangan')->assertOk();
    }
}
