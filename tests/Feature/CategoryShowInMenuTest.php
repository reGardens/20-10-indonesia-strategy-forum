<?php

namespace Tests\Feature;

use App\Models\Isf\Category;
use App\Models\User;
use App\Services\Isf\IsfCacheService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Checkbox CMS Kategori "Tampilkan di menu landing page" (show_in_menu):
 * kategori/sub-kategori yang tidak dicentang tidak muncul di /api/isf/navigation
 * (menu header + side menu) maupun data menu yang disisipkan ke HTML landing page.
 */
class CategoryShowInMenuTest extends TestCase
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

    private function navLabels(): array
    {
        IsfCacheService::clearAll();

        return collect($this->getJson('/api/isf/navigation')->assertOk()->json('data'))->pluck('label')->all();
    }

    public function test_new_category_defaults_to_visible_and_can_be_hidden_from_menu_via_cms(): void
    {
        Role::firstOrCreate(['name' => 'super-admin', 'guard_name' => 'web']);
        $admin = User::create(['name' => 'Admin Menu', 'email' => 'menu-' . uniqid() . '@example.test', 'password' => Hash::make('secret123')]);
        $admin->assignRole('super-admin');
        $this->actingAs($admin);

        $created = $this->postJson('/api/cms/kategori', ['name' => 'Rubrik Uji Menu', 'slug' => 'rubrik-uji-menu-' . uniqid()])
            ->assertCreated()->json('data');
        $this->assertTrue((bool) $created['show_in_menu']);
        $this->assertContains('Rubrik Uji Menu', $this->navLabels());

        $this->putJson("/api/cms/kategori/{$created['id']}", [
            'name' => 'Rubrik Uji Menu',
            'slug' => $created['slug'],
            'show_in_menu' => false,
        ])->assertOk()->assertJsonPath('data.show_in_menu', false);

        $this->assertNotContains('Rubrik Uji Menu', $this->navLabels());
        // Kategori tetap ada (hanya disembunyikan dari menu).
        $this->assertNotNull(Category::find($created['id']));

        $list = collect($this->getJson('/api/cms/kategori?per_page=500')->assertOk()->json('data'));
        $this->assertFalse((bool) $list->firstWhere('id', $created['id'])['show_in_menu']);
    }

    public function test_hidden_subcategory_is_removed_from_parent_submenu_only(): void
    {
        $parent = Category::create(['name' => 'Induk Uji Menu', 'slug' => 'induk-uji-menu-' . uniqid(), 'order' => 90]);
        Category::create(['parent_id' => $parent->id, 'name' => 'Sub Tampil', 'slug' => 'sub-tampil-' . uniqid(), 'order' => 1]);
        Category::create(['parent_id' => $parent->id, 'name' => 'Sub Tersembunyi', 'slug' => 'sub-sembunyi-' . uniqid(), 'order' => 2, 'show_in_menu' => false]);

        IsfCacheService::clearAll();
        $item = collect($this->getJson('/api/isf/navigation')->json('data'))->firstWhere('label', 'Induk Uji Menu');

        $this->assertNotNull($item);
        $children = collect($item['children'])->pluck('label');
        $this->assertContains('Sub Tampil', $children);
        $this->assertNotContains('Sub Tersembunyi', $children);
    }

    public function test_landing_page_html_injects_the_same_filtered_menu(): void
    {
        $hidden = Category::create(['name' => 'Rubrik Tersembunyi', 'slug' => 'rubrik-sembunyi-' . uniqid(), 'order' => 91, 'show_in_menu' => false]);
        Category::create(['name' => 'Rubrik Tampil', 'slug' => 'rubrik-tampil-' . uniqid(), 'order' => 92]);

        IsfCacheService::clearAll();
        $html = $this->get('/beranda')->assertOk()->getContent();

        $this->assertStringContainsString('window.__ISF_NAVIGATION__ = ', $html);
        $this->assertStringContainsString('Rubrik Tampil', $html);
        $this->assertStringNotContainsString('Rubrik Tersembunyi', $html);
        $this->assertNotNull($hidden->fresh());
    }
}
