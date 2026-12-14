<?php

namespace Tests\Feature;

use App\Http\Controllers\Auth\IsfRegisterController;
use App\Http\Requests\Auth\IsfRegisterRequest;
use App\Models\Isf\Briefing;
use App\Models\Isf\LegalGlossary;
use App\Models\Isf\MemberReport;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Mockery;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SecurityLowInfoIssue124Test extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Role::firstOrCreate(['name' => 'member', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        $this->withoutMiddleware(ThrottleRequests::class);
    }

    private function createUserWithRole(string $role, bool $verified = true): User
    {
        $user = User::create([
            'name' => 'LowSec ' . ucfirst($role),
            'email' => 'lowsec-' . $role . '-' . uniqid() . '@example.test',
            'password' => Hash::make('Password123'),
            'allowed_features' => User::defaultFeaturesForRole($role),
            'email_verified_at' => $verified ? now() : null,
        ]);
        $user->assignRole($role);

        return $user;
    }

    public function test_bug19_register_500_does_not_leak_exception_details(): void
    {
        $request = Mockery::mock(IsfRegisterRequest::class);
        $request->shouldReceive('validated')->once()->andReturn([
            'first_name' => 'Budi',
            'last_name' => 'Santoso',
            'whatsapp' => '081234567890',
            'email' => 'budi-' . uniqid() . '@example.test',
            'password' => 'Password123!',
        ]);

        DB::shouldReceive('transaction')
            ->once()
            ->andThrow(new \RuntimeException('SQLSTATE[HY000] secret internal connection string'));

        $response = app(IsfRegisterController::class)->store($request);

        $this->assertSame(500, $response->getStatusCode());
        $payload = $response->getData(true);
        $this->assertFalse($payload['success']);
        $this->assertArrayNotHasKey('error_detail', $payload);
        $this->assertArrayNotHasKey('file', $payload);
        $this->assertStringNotContainsString('SQLSTATE', $payload['message']);
        $this->assertStringNotContainsString('secret internal', $payload['message']);
    }

    public function test_bug19_resend_verification_500_does_not_leak_exception_message(): void
    {
        $user = $this->createUserWithRole('member', false);

        Mail::shouldReceive('to')
            ->once()
            ->with($user->email)
            ->andThrow(new \RuntimeException('SMTP password=supersecret host=internal.mail'));

        $response = $this->postJson('/api/isf/email/resend-verification', [
            'email' => $user->email,
        ]);

        $response->assertStatus(500)
            ->assertJson([
                'success' => false,
            ]);

        $message = (string) $response->json('message');
        $this->assertStringNotContainsString('SMTP', $message);
        $this->assertStringNotContainsString('supersecret', $message);
    }

    public function test_bug20_anggota_routes_require_authentication(): void
    {
        $this->get('/anggota')->assertRedirect();
        $this->get('/anggota/briefing/preview')->assertRedirect();
        $this->getJson('/api/isf/anggota')->assertStatus(401);

        $member = $this->createUserWithRole('member');

        Briefing::create([
            'tanggal' => now()->format('Y-m-d'),
            'penerima' => 'Anggota Uji',
            'organisasi' => 'ISF',
            'ringkasan_judul' => 'Ringkasan Uji Keamanan',
            'ringkasan_catatan' => 'Catatan singkat uji Issue 124.',
            'ringkasan_data' => [],
            'pembuka' => 'Pembuka briefing uji.',
            'poin' => [],
            'penutup' => 'Penutup briefing uji.',
            'cta_url' => '/anggota',
            'tautan' => [],
            'status' => 'terbit',
        ]);

        $this->actingAs($member)->get('/anggota')->assertOk();
        $this->actingAs($member)->get('/anggota/briefing/preview')->assertOk();
        $this->actingAs($member)->getJson('/api/isf/anggota')->assertOk();
    }

    public function test_bug21_cors_disallows_wildcard_and_session_secure_respects_env(): void
    {
        $allowedOrigins = config('cors.allowed_origins');
        $this->assertIsArray($allowedOrigins);
        $this->assertNotContains('*', $allowedOrigins);
        $this->assertNotEmpty($allowedOrigins);

        // Ensure config/session.php stays non-secure in local/testing over HTTP,
        // and defaults to true in staging/production when SESSION_SECURE_COOKIE is unset.
        $this->assertFalse((bool) config('session.secure'));

        $prevAppEnv = $_ENV['APP_ENV'] ?? getenv('APP_ENV');
        $prevServerAppEnv = $_SERVER['APP_ENV'] ?? null;
        $prevSecure = $_ENV['SESSION_SECURE_COOKIE'] ?? getenv('SESSION_SECURE_COOKIE');

        try {
            putenv('APP_ENV=staging');
            $_ENV['APP_ENV'] = 'staging';
            $_SERVER['APP_ENV'] = 'staging';
            putenv('SESSION_SECURE_COOKIE');
            unset($_ENV['SESSION_SECURE_COOKIE'], $_SERVER['SESSION_SECURE_COOKIE']);

            $stagingSessionConfig = require base_path('config/session.php');
            $this->assertTrue($stagingSessionConfig['secure']);
        } finally {
            if ($prevAppEnv === false || $prevAppEnv === null) {
                putenv('APP_ENV');
                unset($_ENV['APP_ENV']);
            } else {
                putenv('APP_ENV=' . $prevAppEnv);
                $_ENV['APP_ENV'] = $prevAppEnv;
            }
            if ($prevServerAppEnv === null) {
                unset($_SERVER['APP_ENV']);
            } else {
                $_SERVER['APP_ENV'] = $prevServerAppEnv;
            }
            if ($prevSecure === false || $prevSecure === null) {
                putenv('SESSION_SECURE_COOKIE');
                unset($_ENV['SESSION_SECURE_COOKIE'], $_SERVER['SESSION_SECURE_COOKIE']);
            } else {
                putenv('SESSION_SECURE_COOKIE=' . $prevSecure);
                $_ENV['SESSION_SECURE_COOKIE'] = $prevSecure;
                $_SERVER['SESSION_SECURE_COOKIE'] = $prevSecure;
            }
        }
    }

    public function test_bug22_like_wildcards_are_escaped_in_public_and_cms_searches(): void
    {
        LegalGlossary::create([
            'istilah' => 'Asas Legalitas Unik',
            'abjad' => 'A',
            'definisi' => 'Definisi uji keamanan issue 124.',
            'status' => 'terbit',
        ]);

        $response = $this->getJson('/api/isf/glosarium-hukum?q=' . urlencode('%'));
        $response->assertOk();
        $items = $response->json('data') ?? [];
        $matchedTitles = array_column($items, 'istilah');
        $this->assertNotContains('Asas Legalitas Unik', $matchedTitles);

        $admin = $this->createUserWithRole('admin');
        MemberReport::create([
            'user_id' => $admin->id,
            'category' => 'bug',
            'subject' => 'Laporan Khusus Issue 124',
            'message' => 'Detail laporan uji keamanan.',
            'status' => 'baru',
        ]);

        $cmsResponse = $this->actingAs($admin)->getJson('/api/cms/laporan-member?search=' . urlencode('____%'));
        $cmsResponse->assertOk();
        $cmsSubjects = array_column($cmsResponse->json('data') ?? [], 'subject');
        $this->assertNotContains('Laporan Khusus Issue 124', $cmsSubjects);
    }
}
