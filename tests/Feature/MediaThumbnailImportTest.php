<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class MediaThumbnailImportTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'user', 'guard_name' => 'web']);
    }

    private function createUserWithRole(string $role): User
    {
        $user = User::create([
            'name' => 'Thumb User ' . $role,
            'email' => 'thumb-' . $role . '-' . uniqid() . '@example.test',
            'password' => Hash::make('Password123'),
            'allowed_features' => $role === 'user' ? [] : User::defaultFeatures($role),
        ]);
        $user->assignRole($role);

        return $user;
    }

    private function sampleJpegBytes(): string
    {
        $img = imagecreatetruecolor(120, 160);
        $bg = imagecolorallocate($img, 18, 28, 48);
        imagefill($img, 0, 0, $bg);
        ob_start();
        imagejpeg($img, null, 85);
        $bytes = (string) ob_get_clean();
        imagedestroy($img);

        return $bytes;
    }

    public function test_admin_can_import_tiktok_thumbnail_via_oembed_to_local_storage(): void
    {
        Storage::fake('public');
        $admin = $this->createUserWithRole('admin');
        $jpegBytes = $this->sampleJpegBytes();

        Http::fake([
            'https://www.tiktok.com/oembed*' => Http::response([
                'version' => '1.0',
                'type' => 'video',
                'title' => 'Sorotan Kebijakan TikTok ISF',
                'thumbnail_url' => 'https://p16-sign-sg.tiktokcdn.com/obj/tos-maliva-p-0068/sample-cover.jpg',
            ], 200),
            'https://p16-sign-sg.tiktokcdn.com/*' => Http::response($jpegBytes, 200, [
                'Content-Type' => 'image/jpeg',
            ]),
        ]);

        $res = $this->actingAs($admin)->postJson('/api/cms/media/tiktok-thumbnail', [
            'url' => 'https://www.tiktok.com/@indonesiastrategyforum/video/7200000000000000000',
        ]);

        $res->assertOk()
            ->assertJson([
                'success' => true,
                'type' => 'image',
                'title' => 'Sorotan Kebijakan TikTok ISF',
            ]);

        $url = (string) $res->json('url');
        $this->assertStringStartsWith('/storage/uploads/' . now()->format('Y/m') . '/', $url);
        $this->assertStringEndsWith('.webp', $url);

        $relativePath = ltrim(substr($url, strlen('/storage/')), '/');
        Storage::disk('public')->assertExists($relativePath);
    }

    public function test_tiktok_import_rejects_non_tiktok_url_and_untrusted_cdn_hosts(): void
    {
        $admin = $this->createUserWithRole('admin');

        // 1. Non-TikTok URL harus ditolak 422 (mencegah SSRF ke host lain)
        Http::fake();
        $badDomainRes = $this->actingAs($admin)->postJson('/api/cms/media/tiktok-thumbnail', [
            'url' => 'http://127.0.0.1/internal-secret',
        ]);
        $badDomainRes->assertStatus(422);
        Http::assertNothingSent();

        // 2. oEmbed yang mengembalikan thumbnail_url dari host bukan CDN TikTok juga ditolak 422
        Http::fake([
            'https://www.tiktok.com/oembed*' => Http::response([
                'thumbnail_url' => 'https://evil-ssrf.example.test/secret.jpg',
            ], 200),
        ]);

        $untrustedCdnRes = $this->actingAs($admin)->postJson('/api/cms/media/tiktok-thumbnail', [
            'url' => 'https://www.tiktok.com/@indonesiastrategyforum/video/7200000000000000001',
        ]);
        $untrustedCdnRes->assertStatus(422);
    }

    public function test_tiktok_import_falls_back_to_opengraph_when_oembed_omits_thumbnail_url(): void
    {
        Storage::fake('public');
        $admin = $this->createUserWithRole('admin');
        $jpegBytes = $this->sampleJpegBytes();

        Http::fake([
            'https://www.tiktok.com/oembed*' => Http::response([
                'version' => '1.0',
                'type' => 'video',
                'html' => '<iframe src="https://www.tiktok.com/player/v1/6718335390845095173"></iframe>',
                'embed_product_id' => '6718335390845095173',
                'embed_type' => 'video',
            ], 200),
            'https://www.tiktok.com/@scout2015/video/*' => Http::response(
                '<!DOCTYPE html><head><meta property="og:title" content="Scout TikTok Demo" />'
                . '<meta property="og:image" content="https://p19-common-sign.tiktokcdn.com/tos-maliva-p-0068/demo.jpeg?dr=14555&amp;x-signature=abc" /></head>',
                200,
                ['Content-Type' => 'text/html']
            ),
            'https://p19-common-sign.tiktokcdn.com/*' => Http::response($jpegBytes, 200, [
                'Content-Type' => 'image/jpeg',
            ]),
        ]);

        $res = $this->actingAs($admin)->postJson('/api/cms/media/tiktok-thumbnail', [
            'url' => 'www.tiktok.com/@scout2015/video/6718335390845095173',
        ]);

        $res->assertOk()
            ->assertJson([
                'success' => true,
                'type' => 'image',
                'title' => 'Scout TikTok Demo',
            ]);

        $url = (string) $res->json('url');
        $this->assertStringStartsWith('/storage/uploads/' . now()->format('Y/m') . '/', $url);
        $this->assertStringEndsWith('.webp', $url);
    }

    public function test_tiktok_preview_mode_returns_data_uri_without_storing_local_file(): void
    {
        Storage::fake('public');
        $admin = $this->createUserWithRole('admin');
        $jpegBytes = $this->sampleJpegBytes();

        Http::fake([
            'https://www.tiktok.com/oembed*' => Http::response([
                'version' => '1.0',
                'type' => 'video',
                'embed_product_id' => '6718335390845095173',
            ], 200),
            'https://www.tiktok.com/@scout2015/video/*' => Http::response(
                '<!DOCTYPE html><head><meta property="og:title" content="Scout Preview" />'
                . '<meta property="og:image" content="https://p19-common-sign.tiktokcdn.com/tos-maliva-p-0068/preview.jpeg" /></head>',
                200,
                ['Content-Type' => 'text/html']
            ),
            'https://p19-common-sign.tiktokcdn.com/*' => Http::response($jpegBytes, 200, [
                'Content-Type' => 'image/jpeg',
            ]),
        ]);

        $res = $this->actingAs($admin)->postJson('/api/cms/media/tiktok-thumbnail', [
            'url' => 'https://www.tiktok.com/@scout2015/video/6718335390845095173',
            'preview' => true,
        ]);

        $res->assertOk()
            ->assertJson([
                'success' => true,
                'preview' => true,
                'title' => 'Scout Preview',
            ]);

        $this->assertStringStartsWith('data:image/jpeg;base64,', (string) $res->json('preview_url'));
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_tiktok_import_rejects_generic_tiktok_logo_placeholder(): void
    {
        $admin = $this->createUserWithRole('admin');

        Http::fake([
            'https://www.tiktok.com/oembed*' => Http::response([
                'version' => '1.0',
                'type' => 'video',
                'embed_product_id' => '7200000000000000000',
            ], 200),
            'https://www.tiktok.com/@indonesiastrategyforum/video/*' => Http::response(
                '<!DOCTYPE html><head><meta property="og:title" content="Visit TikTok to discover videos!" />'
                . '<meta property="og:image" content="https://lf16-tiktok-common.ibytedtos.com/obj/tiktok-web-common-sg/mtact/static/images/tiktok-logo/poster-square.png" /></head>',
                200,
                ['Content-Type' => 'text/html']
            ),
        ]);

        $res = $this->actingAs($admin)->postJson('/api/cms/media/tiktok-thumbnail', [
            'url' => 'https://www.tiktok.com/@indonesiastrategyforum/video/7200000000000000000',
        ]);

        $res->assertStatus(422);
    }

    public function test_user_role_cannot_import_tiktok_thumbnail(): void
    {
        $user = $this->createUserWithRole('user');

        $res = $this->actingAs($user)->postJson('/api/cms/media/tiktok-thumbnail', [
            'url' => 'https://www.tiktok.com/@indonesiastrategyforum/video/7200000000000000000',
        ]);

        $res->assertForbidden();
    }
}
