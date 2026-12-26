<?php

namespace Tests\Feature;

use App\Models\Isf\Setting;
use App\Models\User;
use App\Services\Isf\IsfCacheService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class IsfFooterSettingTest extends TestCase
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

    private function superAdmin(): User
    {
        Role::firstOrCreate(['name' => 'super-admin', 'guard_name' => 'web']);

        $user = User::create([
            'name' => 'Admin Footer',
            'email' => 'admin-footer-' . uniqid() . '@example.com',
            'password' => Hash::make('secret123'),
        ]);
        $user->assignRole('super-admin');

        return $user;
    }

    public function test_public_footer_api_returns_structured_default_data(): void
    {
        $response = $this->getJson(route('api.isf.footer'));

        $response->assertOk()
            ->assertJsonStructure([
                'data' => [
                    'about_us',
                    'tentang_isf',
                    'dewan_pakar',
                    'event',
                    'policy_brief',
                    'contact_email',
                    'contact_phone',
                    'contact_address',
                    'terms_conditions',
                    'privacy_policy',
                    'pedoman_media_siber',
                    'cookie_policy',
                    'nav_links',
                    'legal_links',
                    'social_links',
                    'copyright',
                    'disclaimer',
                ],
            ]);

        $data = $response->json('data');
        $this->assertNotEmpty($data['about_us']);
        $this->assertNotEmpty($data['tentang_isf']);
        $this->assertNotEmpty($data['dewan_pakar']);
        $this->assertNotEmpty($data['event']);
        $this->assertNotEmpty($data['policy_brief']);
        $this->assertNotEmpty($data['pedoman_media_siber']);
        $this->assertNotEmpty($data['cookie_policy']);
        $this->assertNotEmpty($data['nav_links']);
        $this->assertNotEmpty($data['legal_links']);
        $this->assertNotEmpty($data['social_links']);
        $this->assertContains('/policy-brief', array_column($data['nav_links'], 'url'));
    }

    public function test_guest_cannot_access_cms_footer_api(): void
    {
        $response = $this->getJson(route('api.cms.footer.show'));
        $response->assertUnauthorized();
    }

    public function test_admin_can_view_cms_footer_settings(): void
    {
        $admin = $this->superAdmin();

        $response = $this->actingAs($admin)->getJson(route('api.cms.footer.show'));

        $response->assertOk()
            ->assertJsonStructure([
                'data' => [
                    'about_us',
                    'nav_links',
                    'legal_links',
                    'social_links',
                    'copyright',
                    'disclaimer',
                ],
            ]);
    }

    public function test_admin_can_update_footer_settings_and_public_api_reflects_changes(): void
    {
        $admin = $this->superAdmin();

        $payload = [
            'about_us' => 'Indonesia Strategy Forum (ISF) versi kustom pembaruan footer.',
            'contact_email' => 'redaksi@indonesiastrategyforum.com',
            'contact_phone' => '+62 811-999-000',
            'contact_address' => 'Gedung ISF Lantai 10, Jakarta Pusat',
            'terms_conditions' => '<h2>Syarat Uji</h2><p>Ketentuan yang diperbarui.</p>',
            'privacy_policy' => '<h2>Privasi Uji</h2><p>Kebijakan privasi yang diperbarui.</p>',
            'nav_links' => [
                ['label' => 'Tentang ISF', 'url' => '/tentang-isf', 'is_external' => false],
                ['label' => 'Pedoman Riset', 'url' => '/pedoman-riset', 'is_external' => false],
            ],
            'legal_links' => [
                ['label' => 'Syarat & Ketentuan', 'url' => '/syarat-ketentuan', 'is_external' => false],
                ['label' => 'Pedoman Media Siber', 'url' => '/pedoman-media-siber', 'is_external' => false],
            ],
            'social_links' => [
                ['platform' => 'twitter', 'label' => 'X', 'url' => 'https://x.com/isf_official'],
                ['platform' => 'linkedin', 'label' => 'LinkedIn ISF', 'url' => 'https://linkedin.com/company/isf'],
            ],
            'copyright' => '© 2026 ISF Media Nusantara. All rights reserved.',
            'disclaimer' => 'Klausul penafian hukum yang telah disesuaikan melalui panel CMS.',
        ];

        $updateResponse = $this->actingAs($admin)->putJson(route('api.cms.footer.update'), $payload);

        $updateResponse->assertOk()
            ->assertJsonPath('data.about_us', $payload['about_us'])
            ->assertJsonPath('data.contact_email', $payload['contact_email'])
            ->assertJsonPath('data.terms_conditions', $payload['terms_conditions'])
            ->assertJsonPath('data.copyright', $payload['copyright']);

        // Pastikan API publik langsung menampilkan data yang telah diupdate
        $publicResponse = $this->getJson(route('api.isf.footer'));
        $publicResponse->assertOk()
            ->assertJsonPath('data.about_us', $payload['about_us'])
            ->assertJsonPath('data.contact_phone', $payload['contact_phone'])
            ->assertJsonPath('data.terms_conditions', $payload['terms_conditions'])
            ->assertJsonPath('data.copyright', $payload['copyright']);
    }

    public function test_cms_footer_inertia_page_renders_for_admin(): void
    {
        $admin = $this->superAdmin();

        $this->actingAs($admin)->get(route('cms.isf.footer.index'))->assertOk();

        foreach ([
            'tentang-isf',
            'dewan-pakar',
            'event',
            'policy-brief',
            'syarat-ketentuan',
            'privacy-policy',
            'pedoman-media-siber',
            'cookie-policy',
            'kebijakan-cookie',
            'contact-us',
            'hak-cipta',
        ] as $section) {
            $this->actingAs($admin)
                ->get(route('cms.isf.footer.index', ['section' => $section]))
                ->assertOk();
        }

        $this->actingAs($admin)
            ->get(route('cms.isf.footer.index', ['section' => 'tidak-valid']))
            ->assertNotFound();
    }

    public function test_admin_can_update_all_footer_submenu_documents_and_public_routes_render(): void
    {
        $admin = $this->superAdmin();

        $payload = [
            'tentang_isf' => '<h2>Tentang Kami</h2><p>Profil terbaru ISF.</p>',
            'dewan_pakar' => '<h2>Dewan Pakar</h2><p>Daftar pakar ISF.</p>',
            'event' => '<h2>Event ISF</h2><p>Agenda seminar kebijakan.</p>',
            'policy_brief' => '<h2>Policy Brief</h2><p>Rekomendasi kebijakan terbaru.</p>',
            'pedoman_media_siber' => '<h2>Pedoman Media Siber</h2><p>Standar Dewan Pers.</p>',
            'cookie_policy' => '<h2>Cookie Policy</h2><p>Informasi cookie portal.</p>',
        ];

        $this->actingAs($admin)
            ->putJson(route('api.cms.footer.update'), $payload)
            ->assertOk()
            ->assertJsonPath('data.tentang_isf', $payload['tentang_isf'])
            ->assertJsonPath('data.dewan_pakar', $payload['dewan_pakar'])
            ->assertJsonPath('data.event', $payload['event'])
            ->assertJsonPath('data.policy_brief', $payload['policy_brief'])
            ->assertJsonPath('data.pedoman_media_siber', $payload['pedoman_media_siber'])
            ->assertJsonPath('data.cookie_policy', $payload['cookie_policy']);

        $this->getJson(route('api.isf.footer'))
            ->assertOk()
            ->assertJsonPath('data.tentang_isf', $payload['tentang_isf'])
            ->assertJsonPath('data.dewan_pakar', $payload['dewan_pakar'])
            ->assertJsonPath('data.event', $payload['event'])
            ->assertJsonPath('data.policy_brief', $payload['policy_brief'])
            ->assertJsonPath('data.pedoman_media_siber', $payload['pedoman_media_siber'])
            ->assertJsonPath('data.cookie_policy', $payload['cookie_policy']);

        foreach ([
            '/tentang-isf',
            '/dewan-pakar',
            '/event',
            '/policy-brief',
            '/syarat-ketentuan',
            '/privacy-policy',
            '/kebijakan-privasi',
            '/pedoman-media-siber',
            '/cookie-policy',
            '/kebijakan-cookie',
        ] as $publicRoute) {
            $this->get($publicRoute)->assertOk();
        }
    }

    public function test_footer_default_and_legacy_legal_links_are_localized_to_indonesian(): void
    {
        Setting::put('footer', [
            'legal_links' => [
                ['label' => 'Syarat & Ketentuan', 'url' => '/syarat-ketentuan', 'is_external' => false],
                ['label' => 'Privacy Policy', 'url' => '/privacy-policy', 'is_external' => false],
                ['label' => 'Pedoman Media Siber', 'url' => '/pedoman-media-siber', 'is_external' => false],
                ['label' => 'Cookie Policy', 'url' => '/cookie-policy', 'is_external' => false],
            ],
        ]);

        $public = $this->getJson(route('api.isf.footer'))->assertOk()->json('data');
        $labels = array_column($public['legal_links'], 'label');
        $urls = array_column($public['legal_links'], 'url');

        $this->assertSame([
            'Syarat & Ketentuan',
            'Kebijakan Privasi',
            'Kebijakan Cookie',
            'Pedoman Pemberitaan Media Siber',
        ], $labels);
        $this->assertSame([
            '/syarat-ketentuan',
            '/kebijakan-privasi',
            '/kebijakan-cookie',
            '/pedoman-media-siber',
        ], $urls);
    }
}
