<?php

namespace Tests\Feature;

use App\Models\Isf\Article;
use App\Models\User;
use App\Support\HtmlSanitizer;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SecurityCriticalIssue121Test extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Role::firstOrCreate(['name' => 'member', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'super-admin', 'guard_name' => 'web']);
    }

    private function createUserWithRole(string $role): User
    {
        $user = User::create([
            'name' => 'SecTest ' . ucfirst($role),
            'email' => 'sectest-' . $role . '-' . uniqid() . '@example.test',
            'password' => Hash::make('Password123'),
            'allowed_features' => User::defaultFeatures($role),
        ]);
        $user->assignRole($role);

        return $user;
    }

    public function test_public_media_upload_endpoint_is_disabled(): void
    {
        $file = UploadedFile::fake()->image('photo.png');

        $response = $this->postJson('/api/isf/media/upload', [
            'image' => $file,
        ]);

        $this->assertTrue(in_array($response->status(), [401, 404, 405], true));
    }

    public function test_cms_media_upload_rejects_svg_and_accepts_raster_image(): void
    {
        Storage::fake('public');
        $admin = $this->createUserWithRole('admin');

        $svg = UploadedFile::fake()->createWithContent(
            'xss.svg',
            '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"><script>alert(1)</script></svg>'
        );

        $svgRes = $this->actingAs($admin)->postJson('/api/cms/media/upload', [
            'image' => $svg,
        ]);
        $svgRes->assertStatus(422);

        $png = UploadedFile::fake()->image('valid.png', 100, 100);
        $pngRes = $this->actingAs($admin)->postJson('/api/cms/media/upload', [
            'image' => $png,
        ]);
        $pngRes->assertOk()->assertJson(['success' => true, 'type' => 'image']);
    }

    public function test_push_test_and_status_require_admin_role_and_post_method(): void
    {
        $member = $this->createUserWithRole('member');
        $admin = $this->createUserWithRole('admin');

        // GET /api/isf/push/test must be disallowed
        $this->getJson('/api/isf/push/test')->assertStatus(405);

        // POST /api/isf/push/test & GET /api/isf/push/status require auth & admin role
        $this->postJson('/api/isf/push/test')->assertStatus(401);
        $this->getJson('/api/isf/push/status')->assertStatus(401);

        $this->actingAs($member)->postJson('/api/isf/push/test')->assertStatus(403);
        $this->actingAs($member)->getJson('/api/isf/push/status')->assertStatus(403);

        $this->actingAs($admin)->getJson('/api/isf/push/status')->assertOk();
        $this->actingAs($admin)->postJson('/api/isf/push/test', [
            'title' => 'Uji Notifikasi',
            'body' => 'Pesan uji coba',
            'url' => 'https://evil.example/phish',
        ])->assertOk();
    }

    public function test_cannot_unsubscribe_another_users_push_subscription(): void
    {
        $owner = $this->createUserWithRole('member');
        $other = $this->createUserWithRole('member');
        $endpoint = 'https://fcm.googleapis.com/fcm/send/owned-' . uniqid();

        $owner->pushSubscriptions()->create([
            'endpoint' => $endpoint,
            'public_key' => 'dummy_key',
            'auth_token' => 'dummy_token',
        ]);

        // Guest cannot remove owned subscription
        $this->postJson(route('api.isf.push.unsubscribe'), ['endpoint' => $endpoint])
            ->assertStatus(403);

        // Other user cannot remove owned subscription
        $this->actingAs($other)
            ->postJson(route('api.isf.push.unsubscribe'), ['endpoint' => $endpoint])
            ->assertStatus(403);

        // Owner can remove their own subscription
        $this->actingAs($owner)
            ->postJson(route('api.isf.push.unsubscribe'), ['endpoint' => $endpoint])
            ->assertOk();
    }

    public function test_html_sanitizer_strips_xss_and_preserves_editor_markup(): void
    {
        $dirty = '<p onclick="alert(1)">Paragraf <strong class="font-bold">tebal</strong> '
            . '<a href="https://example.com" target="_blank">tautan</a> '
            . '<a href="javascript:alert(1)">xss</a></p>'
            . '<script>alert(1)</script><svg onload="alert(2)"></svg><iframe src="//evil.com"></iframe>';

        $clean = HtmlSanitizer::clean($dirty);

        $this->assertStringContainsString('<p>Paragraf <strong class="font-bold">tebal</strong>', $clean);
        $this->assertStringContainsString('href="https://example.com"', $clean);
        $this->assertStringContainsString('rel="noopener noreferrer"', $clean);
        $this->assertStringNotContainsString('<script', $clean);
        $this->assertStringNotContainsString('<svg', $clean);
        $this->assertStringNotContainsString('<iframe', $clean);
        $this->assertStringNotContainsString('onclick', $clean);
        $this->assertStringNotContainsString('javascript:', $clean);
    }

    public function test_article_and_letter_requests_sanitize_html_and_reject_unsafe_links(): void
    {
        $member = $this->createUserWithRole('member');
        $slug = 'uji-xss-artikel-' . uniqid();

        $artRes = $this->actingAs($member)->postJson('/api/cms/artikel', [
            'title' => 'Artikel Uji Sanitasi',
            'slug' => $slug,
            'category' => 'kebijakan',
            'published_at' => now()->format('Y-m-d'),
            'status' => 'draf',
            'body' => '<p>Konten sah.</p><script>alert(1)</script><img src="x" onerror="alert(2)">',
        ]);
        $artRes->assertCreated();

        $article = Article::where('slug', $slug)->firstOrFail();
        $this->assertStringContainsString('<p>Konten sah.</p>', $article->body);
        $this->assertStringNotContainsString('<script', $article->body);
        $this->assertStringNotContainsString('onerror', $article->body);

        // Public letter rejects javascript: in link_url
        $captchaKey = 'cap_' . uniqid();
        Cache::put('captcha:' . $captchaKey, 'abcde', now()->addMinutes(5));

        $badLetterRes = $this->postJson('/api/isf/surat-pembaca', [
            'nama_pengirim' => 'Budi Santoso',
            'email_pengirim' => 'budi@example.test',
            'judul_surat' => 'Judul Surat Valid Minimal Lima Kata',
            'isi_surat' => '<p>Isi surat yang cukup panjang untuk validasi dua puluh karakter.</p><script>alert(1)</script>',
            'link_url' => 'javascript:alert(1)',
            'captcha_key' => $captchaKey,
            'captcha_answer' => 'abcde',
        ]);
        $badLetterRes->assertStatus(422);
    }
}
