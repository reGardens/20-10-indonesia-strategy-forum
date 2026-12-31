<?php

namespace Tests\Feature;

use App\Models\Isf\Setting;
use App\Models\User;
use App\Services\Isf\IsfCacheService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Mail;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class DefaultAclRoleTest extends TestCase
{
    use DatabaseTransactions;

    protected User $superAdmin;
    protected User $adminUser;
    protected User $memberUser;
    protected Role $superAdminRole;
    protected Role $adminRole;
    protected Role $memberRole;

    protected function setUp(): void
    {
        parent::setUp();

        Setting::query()->where('key', 'landing_content_acl')->delete();
        IsfCacheService::clearAll();

        $this->superAdminRole = Role::firstOrCreate(['name' => 'super-admin', 'guard_name' => 'web']);
        $this->adminRole = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        $this->memberRole = Role::firstOrCreate(['name' => 'member', 'guard_name' => 'web']);

        // Normalize existing dev DB role ACL state within DatabaseTransactions so tests stay deterministic.
        foreach ([$this->adminRole, $this->memberRole] as $role) {
            $role->forceFill([
                'active_features' => null,
                'default_features' => null,
                'active_crud_permissions' => null,
                'default_crud_permissions' => null,
            ])->save();
        }

        $this->superAdmin = User::create([
            'name' => 'Default ACL SuperAdmin',
            'email' => 'acl_sa_' . uniqid() . '@example.com',
            'password' => bcrypt('Password123'),
        ]);
        $this->superAdmin->assignRole('super-admin');

        $this->adminUser = User::create([
            'name' => 'Default ACL Admin',
            'email' => 'acl_adm_' . uniqid() . '@example.com',
            'password' => bcrypt('Password123'),
        ]);
        $this->adminUser->assignRole('admin');

        $this->memberUser = User::create([
            'name' => 'Default ACL Member',
            'email' => 'acl_mem_' . uniqid() . '@example.com',
            'password' => bcrypt('Password123'),
        ]);
        $this->memberUser->assignRole('member');
    }

    public function test_admin_and_super_admin_can_access_acl_while_member_is_forbidden(): void
    {
        $this->actingAs($this->superAdmin)->get(route('cms.acl.index'))->assertOk();
        $this->actingAs($this->adminUser)->get(route('cms.acl.index'))->assertOk();
        $this->actingAs($this->memberUser)->get(route('cms.acl.index'))->assertForbidden();

        // Member cannot toggle or update role defaults
        $this->actingAs($this->memberUser)
            ->post(route('cms.acl.roles.toggle', $this->memberRole), ['feature' => 'artikel'])
            ->assertForbidden();

        $this->actingAs($this->memberUser)
            ->put(route('cms.acl.roles.defaults', $this->memberRole), [
                'features' => ['artikel'],
            ])
            ->assertForbidden();

        $this->actingAs($this->memberUser)
            ->post(route('cms.acl.roles.reset', $this->memberRole))
            ->assertForbidden();
    }

    public function test_super_admin_role_cannot_be_modified(): void
    {
        $this->actingAs($this->adminUser)
            ->post(route('cms.acl.roles.toggle', $this->superAdminRole), ['feature' => 'artikel'])
            ->assertForbidden();

        $this->actingAs($this->superAdmin)
            ->put(route('cms.acl.roles.defaults', $this->superAdminRole), [
                'features' => ['artikel'],
            ])
            ->assertForbidden();

        $this->actingAs($this->superAdmin)
            ->post(route('cms.acl.roles.reset', $this->superAdminRole))
            ->assertForbidden();
    }

    public function test_new_registered_member_inherits_configured_default_acl_role(): void
    {
        Mail::fake();
        Role::firstOrCreate(['name' => 'user', 'guard_name' => 'web']);

        // Admin configures Default ACL for member role
        $this->actingAs($this->adminUser)
            ->put(route('cms.acl.roles.defaults', $this->memberRole), [
                'features' => ['artikel', 'survei'],
            ])
            ->assertRedirect(route('cms.acl.index'));

        // 1. Registrasi publik (/api/isf/register) mendapat role 'user' tanpa akses fitur CMS
        $email = 'new_user_' . uniqid() . '@example.com';

        $response = $this->postJson('/api/isf/register', [
            'first_name' => 'Budi',
            'last_name' => 'Santoso',
            'whatsapp' => '081234567890',
            'age_requirement' => true,
            'email' => $email,
            'password' => 'SecretPass123',
            'password_confirmation' => 'SecretPass123',
            'captcha_key' => 'test-key',
            'captcha_answer' => 'TEST_CAPTCHA',
        ]);

        $response->assertCreated();

        $registeredUser = User::where('email', $email)->firstOrFail();
        $this->assertTrue($registeredUser->hasRole('user'));
        $this->assertSame([], $registeredUser->features());
        $this->assertFalse($registeredUser->hasFeature('artikel'));

        // 2. Akun role 'member' yang dibuat lewat CMS Users mewarisi Default ACL role 'member'
        $memberEmail = 'new_member_' . uniqid() . '@example.com';
        $this->actingAs($this->superAdmin)->post(route('cms.users.store'), [
            'first_name' => 'Siti',
            'last_name' => 'Penulis',
            'email' => $memberEmail,
            'password' => 'SecretPass123',
            'password_confirmation' => 'SecretPass123',
            'role' => 'member',
        ])->assertRedirect(route('cms.users.index'));

        $newMember = User::where('email', $memberEmail)->firstOrFail();
        $this->assertTrue($newMember->hasRole('member'));
        $this->assertEqualsCanonicalizing(['artikel', 'survei'], $newMember->features());
        $this->assertTrue($newMember->hasFeature('artikel'));
        $this->assertTrue($newMember->hasFeature('survei'));
        $this->assertFalse($newMember->hasFeature('banner'));
        $this->assertFalse($newMember->hasFeature('tokoh'));
    }

    public function test_user_created_via_cms_inherits_role_default_acl(): void
    {
        $this->actingAs($this->superAdmin)
            ->put(route('cms.acl.roles.defaults', $this->adminRole), [
                'features' => ['artikel', 'banner', 'kategori'],
            ])
            ->assertRedirect(route('cms.acl.index'));

        $email = 'new_admin_' . uniqid() . '@example.com';

        $this->actingAs($this->superAdmin)
            ->post(route('cms.users.store'), [
                'name' => 'Staff Admin',
                'email' => $email,
                'password' => 'AdminPass123',
                'role' => 'admin',
            ])
            ->assertRedirect(route('cms.users.index'));

        $createdAdmin = User::where('email', $email)->firstOrFail();
        $this->assertTrue($createdAdmin->hasRole('admin'));
        $this->assertEqualsCanonicalizing(['artikel', 'banner', 'kategori'], $createdAdmin->features());
        $this->assertTrue($createdAdmin->hasFeature('kategori'));
        $this->assertFalse($createdAdmin->hasFeature('survei'));
    }

    public function test_toggling_role_feature_updates_role_and_syncs_users_with_that_role(): void
    {
        // Member defaults to ['artikel'] (only active CMS Member module)
        $this->assertEqualsCanonicalizing(['artikel'], $this->memberUser->features());
        $this->assertTrue($this->memberUser->hasFeature('artikel'));
        $this->assertFalse($this->memberUser->hasFeature('banner'));

        // Toggle 'artikel' off for member role
        $this->actingAs($this->adminUser)
            ->post(route('cms.acl.roles.toggle', $this->memberRole), [
                'feature' => 'artikel',
            ])
            ->assertRedirect(route('cms.acl.index'));

        $this->memberUser->refresh();
        $this->assertFalse($this->memberUser->hasFeature('artikel'));
        $this->assertFalse($this->memberUser->hasFeature('banner'));

        // Toggle 'artikel' back on for member role
        $this->actingAs($this->adminUser)
            ->post(route('cms.acl.roles.toggle', $this->memberRole), [
                'feature' => 'artikel',
            ])
            ->assertRedirect(route('cms.acl.index'));

        $this->memberUser->refresh();
        $this->assertTrue($this->memberUser->hasFeature('artikel'));
    }

    public function test_reset_role_restores_active_features_to_configured_default_acl(): void
    {
        // Set Default ACL for member role
        $this->actingAs($this->adminUser)
            ->put(route('cms.acl.roles.defaults', $this->memberRole), [
                'features' => ['artikel', 'survei'],
            ])
            ->assertRedirect(route('cms.acl.index'));

        // Toggle 'artikel' off on active role ACL (without touching default_features)
        $this->actingAs($this->adminUser)
            ->post(route('cms.acl.roles.toggle', $this->memberRole), [
                'feature' => 'artikel',
            ])
            ->assertRedirect(route('cms.acl.index'));

        $this->memberUser->refresh();
        $this->assertFalse($this->memberUser->hasFeature('artikel'));
        $this->assertTrue($this->memberUser->hasFeature('survei'));

        // Reset member role back to configured Default ACL
        $this->actingAs($this->adminUser)
            ->post(route('cms.acl.roles.reset', $this->memberRole))
            ->assertRedirect(route('cms.acl.index'));

        $this->memberUser->refresh();
        $this->assertEqualsCanonicalizing(['artikel', 'survei'], $this->memberUser->features());
        $this->assertTrue($this->memberUser->hasFeature('artikel'));
        $this->assertTrue($this->memberUser->hasFeature('survei'));
        $this->assertFalse($this->memberUser->hasFeature('banner'));
    }

    public function test_admin_and_super_admin_can_toggle_landing_content_visibility_while_member_is_forbidden(): void
    {
        $this->actingAs($this->memberUser)
            ->post(route('cms.acl.landing-content.toggle'), ['key' => 'infografik'])
            ->assertForbidden();

        // Admin can see complete grouped landingContents including Policy Brief and Linimasa without "Rubrik" wording
        $this->actingAs($this->adminUser)
            ->get(route('cms.acl.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('landingContents', function ($items) {
                    $col = collect($items);
                    $keys = $col->pluck('key')->all();
                    $hasNoRubrikWord = $col->every(fn ($i) => ! str_contains(strtolower((string) ($i['group'] ?? '')), 'rubrik')
                        && ! str_contains(strtolower((string) ($i['label'] ?? '')), 'rubrik')
                        && ! str_contains(strtolower((string) ($i['desc'] ?? '')), 'rubrik'));

                    return $hasNoRubrikWord
                        && in_array('kebijakan_policy_brief', $keys, true)
                        && in_array('hukum_timeline_kasus', $keys, true)
                        && in_array('sosok_linimasa', $keys, true)
                        && in_array('politik_peta_kursi', $keys, true);
                })
            );

        // Editing Category name & slug in CMS dynamically updates ACL group, label, and route
        \App\Models\Isf\Category::updateOrCreate(
            ['rubrik_key' => 'politik', 'parent_id' => null],
            ['name' => 'Politik Strategis', 'slug' => 'politik-strategis', 'status' => 'terbit']
        );
        $this->actingAs($this->adminUser)
            ->get(route('cms.acl.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('landingContents', function ($items) {
                    $politikArtikel = collect($items)->firstWhere('key', 'politik_artikel');
                    return $politikArtikel
                        && $politikArtikel['group'] === 'Politik Strategis'
                        && $politikArtikel['group_route'] === '/politik-strategis'
                        && $politikArtikel['route'] === '/politik-strategis'
                        && $politikArtikel['label'] === 'Daftar Artikel Politik Strategis';
                })
            );

        // Toggle infografik & kebijakan_policy_brief off
        $this->actingAs($this->adminUser)
            ->post(route('cms.acl.landing-content.toggle'), ['key' => 'infografik'])
            ->assertRedirect(route('cms.acl.index'));

        $this->actingAs($this->adminUser)
            ->post(route('cms.acl.landing-content.toggle'), ['key' => 'kebijakan_policy_brief'])
            ->assertRedirect(route('cms.acl.index'));

        $this->getJson(route('api.isf.beranda'))
            ->assertOk()
            ->assertJsonPath('contentVisibility.infografik', false)
            ->assertJsonPath('contentVisibility.kebijakan_policy_brief', false)
            ->assertJsonPath('contentVisibility.top_news', true);

        $this->getJson(route('api.isf.landing-visibility'))
            ->assertOk()
            ->assertJsonPath('data.infografik', false)
            ->assertJsonPath('data.kebijakan_policy_brief', false)
            ->assertJsonPath('data.hukum_timeline_kasus', true);

        // Toggle back on with super-admin
        $this->actingAs($this->superAdmin)
            ->post(route('cms.acl.landing-content.toggle'), ['key' => 'infografik'])
            ->assertRedirect(route('cms.acl.index'));

        $this->getJson(route('api.isf.beranda'))
            ->assertOk()
            ->assertJsonPath('contentVisibility.infografik', true);
    }

    public function test_acl_landing_content_syncs_when_subcategory_is_added_edited_toggled_or_deleted(): void
    {
        $politik = \App\Models\Isf\Category::updateOrCreate(
            ['rubrik_key' => 'politik', 'parent_id' => null],
            ['name' => 'Politik', 'slug' => 'politik', 'status' => 'terbit', 'show_in_menu' => true]
        );

        // 1. Tambah subkategori baru
        $sub = \App\Models\Isf\Category::create([
            'parent_id' => $politik->id,
            'name' => 'Pemilu 2029',
            'slug' => 'pemilu-2029',
            'status' => 'terbit',
            'show_in_menu' => true,
        ]);
        $subKey = "subkategori_{$sub->id}";

        $this->actingAs($this->adminUser)
            ->get(route('cms.acl.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('landingContents', function ($items) use ($subKey) {
                    $found = collect($items)->firstWhere('key', $subKey);
                    return $found
                        && $found['group'] === 'Politik'
                        && $found['label'] === 'Subkategori: Pemilu 2029'
                        && $found['route'] === '/politik/pemilu-2029'
                        && $found['visible'] === true;
                })
            );

        // 2. Edit nama & slug subkategori -> ACL & route ikut menyesuaikan
        $sub->update(['name' => 'Pemilu Serentak', 'slug' => 'pemilu-serentak']);

        $this->actingAs($this->adminUser)
            ->get(route('cms.acl.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('landingContents', function ($items) use ($subKey) {
                    $found = collect($items)->firstWhere('key', $subKey);
                    return $found
                        && $found['label'] === 'Subkategori: Pemilu Serentak'
                        && $found['route'] === '/politik/pemilu-serentak';
                })
            );

        // Subkategori aktif muncul di /api/isf/politik & /api/isf/navigation
        $politikSubs = collect($this->getJson(route('api.isf.politik'))->assertOk()->json('rubrik.subkategori'))->pluck('slug')->all();
        $this->assertContains('pemilu-serentak', $politikSubs);

        // 3. Toggle subkategori di ACL menjadi disembunyikan -> hilang dari navigasi & /api/isf/politik
        $this->actingAs($this->adminUser)
            ->post(route('cms.acl.landing-content.toggle'), ['key' => $subKey])
            ->assertRedirect(route('cms.acl.index'));

        $politikSubsAfterHide = collect($this->getJson(route('api.isf.politik'))->assertOk()->json('rubrik.subkategori'))->pluck('slug')->all();
        $this->assertNotContains('pemilu-serentak', $politikSubsAfterHide);

        $politikNavChildren = collect($this->getJson(route('api.isf.navigation'))->assertOk()->json('data'))
            ->firstWhere('rubrikKey', 'politik')['children'] ?? [];
        $this->assertNotContains('/politik/pemilu-serentak', collect($politikNavChildren)->pluck('to')->all());

        // 4. Hapus subkategori dari CMS -> hilang dari ACL
        $sub->delete();

        $this->actingAs($this->adminUser)
            ->get(route('cms.acl.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('landingContents', fn ($items) => collect($items)->firstWhere('key', $subKey) === null)
            );
    }

    public function test_hidden_landing_modules_and_pages_are_excluded_from_navigation(): void
    {
        $hiddenKeys = [
            'hukum_glosarium' => false,
            'kebijakan_policy_brief' => false,
            'kebijakan_insight' => false,
            'kebijakan_database_peraturan' => false,
            'opini_reader_poll' => false,
            'opini_kutipan_publik' => false,
            'halaman_media' => false,
            'halaman_survei' => false,
            'sosok_direktori' => false,
        ];
        Setting::put('landing_content_acl', $hiddenKeys);
        IsfCacheService::clearAll();

        $nav = collect($this->getJson(route('api.isf.navigation'))->assertOk()->json('data'));
        $topPaths = $nav->pluck('to')->all();
        $childPaths = $nav->flatMap(fn ($item) => collect($item['children'] ?? [])->pluck('to'))->all();

        $this->assertNotContains('/media', $topPaths);
        $this->assertNotContains('/survei', $topPaths);
        $this->assertNotContains('/sosok', $topPaths);

        $this->assertNotContains('/hukum/glosarium', $childPaths);
        $this->assertNotContains('/kebijakan-publik/policy-brief', $childPaths);
        $this->assertNotContains('/kebijakan-publik/isf-insight', $childPaths);
        $this->assertNotContains('/kebijakan-publik/database-peraturan', $childPaths);
        $this->assertNotContains('/opini-publik/polling', $childPaths);
        $this->assertNotContains('/opini-publik/kutipan', $childPaths);
    }
}
