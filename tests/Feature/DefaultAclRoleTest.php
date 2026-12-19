<?php

namespace Tests\Feature;

use App\Models\User;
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

        // Admin configures Default ACL for member role
        $this->actingAs($this->adminUser)
            ->put(route('cms.acl.roles.defaults', $this->memberRole), [
                'features' => ['artikel', 'survei'],
            ])
            ->assertRedirect(route('cms.acl.index'));

        $email = 'new_member_' . uniqid() . '@example.com';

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

        $newUser = User::where('email', $email)->firstOrFail();
        $this->assertTrue($newUser->hasRole('member'));
        $this->assertEqualsCanonicalizing(['artikel', 'survei'], $newUser->features());
        $this->assertTrue($newUser->hasFeature('artikel'));
        $this->assertTrue($newUser->hasFeature('survei'));
        $this->assertFalse($newUser->hasFeature('banner'));
        $this->assertFalse($newUser->hasFeature('tokoh'));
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
}
