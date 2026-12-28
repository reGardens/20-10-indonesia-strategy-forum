<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class IsfRegistrationTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        // Ensure 'user' role exists for public registrations
        Role::firstOrCreate(['name' => 'user', 'guard_name' => 'web']);

        // Bypass rate limiting during test executions
        $this->withoutMiddleware(ThrottleRequests::class);
    }

    /**
     * Test captcha generation endpoint.
     */
    public function test_captcha_endpoint_generates_valid_svg_challenge(): void
    {
        $response = $this->getJson('/api/isf/captcha');

        $response->assertStatus(200)
            ->assertJsonStructure(['key', 'image']);

        $key = $response->json('key');
        $this->assertNotEmpty($key);
        $this->assertStringStartsWith('data:image/svg+xml;base64,', $response->json('image'));
        $this->assertTrue(Cache::has('captcha:' . $key));
    }

    /**
     * Test registration validation fails when required fields are missing.
     */
    public function test_registration_validation_fails_on_empty_request(): void
    {
        $response = $this->postJson('/api/isf/register', []);

        $response->assertStatus(422)
            ->assertJsonValidationErrors([
                'first_name',
                'last_name',
                'whatsapp',
                'age_requirement',
                'email',
                'password',
                'password_confirmation',
                'captcha_key',
                'captcha_answer',
            ]);
    }

    /**
     * Test registration validation fails when captcha is incorrect.
     */
    public function test_registration_fails_when_captcha_is_wrong(): void
    {
        $response = $this->postJson('/api/isf/register', [
            'first_name' => 'Budi',
            'last_name' => 'Santoso',
            'whatsapp' => '081234567890',
            'age_requirement' => true,
            'email' => 'budi_' . uniqid() . '@example.com',
            'password' => 'Rahasia123',
            'password_confirmation' => 'Rahasia123',
            'captcha_key' => 'invalid-key',
            'captcha_answer' => 'WRONG',
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['captcha_answer']);
    }

    /**
     * Test registration validation fails when age requirement is false.
     */
    public function test_registration_fails_when_age_not_accepted(): void
    {
        $response = $this->postJson('/api/isf/register', [
            'first_name' => 'Budi',
            'last_name' => 'Santoso',
            'whatsapp' => '081234567890',
            'age_requirement' => false,
            'email' => 'budi_' . uniqid() . '@example.com',
            'password' => 'Rahasia123',
            'password_confirmation' => 'Rahasia123',
            'captcha_key' => 'test-key',
            'captcha_answer' => 'TEST_CAPTCHA',
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['age_requirement']);
    }

    /**
     * Test successful registration creates user in DB, validates captcha, and assigns role 'user'.
     */
    public function test_user_can_register_with_valid_captcha_and_gets_user_role(): void
    {
        // 1. Fetch real captcha
        $captchaRes = $this->getJson('/api/isf/captcha');
        $captchaKey = $captchaRes->json('key');
        $expectedCode = Cache::get('captcha:' . $captchaKey);

        $email = 'member_' . uniqid() . '@example.com';

        // 2. Submit with valid captcha code
        $response = $this->postJson('/api/isf/register', [
            'first_name' => 'Ahmad',
            'last_name' => 'Hidayat',
            'whatsapp' => '+62 812-3456-7891',
            'age_requirement' => true,
            'email' => $email,
            'password' => 'Katasandi123',
            'password_confirmation' => 'Katasandi123',
            'captcha_key' => $captchaKey,
            'captcha_answer' => $expectedCode,
        ]);

        $response->assertStatus(201)
            ->assertJson([
                'success' => true,
            ]);

        // Captcha should be invalidated
        $this->assertFalse(Cache::has('captcha:' . $captchaKey));

        // User should be created
        $user = User::where('email', $email)->first();
        $this->assertNotNull($user);
        $this->assertSame('Ahmad Hidayat', $user->name);
        $this->assertSame('Ahmad', $user->first_name);
        $this->assertSame('Hidayat', $user->last_name);
        // Nomor dinormalisasi ke 62xxx dan belum terverifikasi (verifikasi OTP setelah login)
        $this->assertSame('6281234567891', $user->whatsapp);
        $this->assertNull($user->whatsapp_verified_at);
        $this->assertTrue((bool) $user->age_verified);

        // Verify Spatie role 'user' is automatically assigned (not 'member') with zero CMS features
        $this->assertTrue($user->hasRole('user'));
        $this->assertFalse($user->hasRole('member'));
        $this->assertSame([], $user->features());
    }

    /**
     * Test registration rejects common webmail domain typos such as gmail.cm or gmail.con.
     */
    public function test_registration_rejects_typo_and_invalid_email_domains(): void
    {
        foreach ([
            'test.member@gmail.cm',
            'test.member@gmail.con',
            'test.member@gamil.com',
            'test.member@yahoo.cm',
            'test.member@company.cmo',
        ] as $invalidEmail) {
            $response = $this->postJson('/api/isf/register', [
                'first_name' => 'Test',
                'last_name' => 'Member',
                'whatsapp' => '081234567890',
                'age_requirement' => true,
                'email' => $invalidEmail,
                'password' => 'Rahasia123',
                'password_confirmation' => 'Rahasia123',
                'captcha_key' => 'test-key',
                'captcha_answer' => 'TEST_CAPTCHA',
            ]);

            $response->assertStatus(422)
                ->assertJsonValidationErrors(['email']);
            $this->assertDatabaseMissing('users', ['email' => $invalidEmail]);
        }
    }

    /**
     * Registrasi dari CTA Opini Publik & Survei mendapat role 'member',
     * sedangkan registrasi dari Portal Anggota atau halaman landing umum mendapat role 'user'.
     */
    public function test_registration_assigns_member_only_for_opini_publik_and_survei_triggers(): void
    {
        Mail::fake();
        Role::firstOrCreate(['name' => 'user', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'member', 'guard_name' => 'web']);

        $cases = [
            '/anggota' => 'user',
            '/tokoh/budi-santoso' => 'user',
            '/survei' => 'member',
            '/survei/evaluasi-kinerja/isi' => 'member',
            '/opini-publik' => 'member',
            '/cms/artikel' => 'member',
        ];

        foreach ($cases as $redirectPath => $expectedRole) {
            $email = 'role_check_' . md5($redirectPath . uniqid()) . '@example.com';

            $response = $this->postJson('/api/isf/register', [
                'first_name' => 'Uji',
                'last_name' => 'Peran',
                'whatsapp' => '081234567890',
                'age_requirement' => true,
                'email' => $email,
                'password' => 'Katasandi123',
                'password_confirmation' => 'Katasandi123',
                'captcha_key' => 'test-key',
                'captcha_answer' => 'TEST_CAPTCHA',
                'redirect' => $redirectPath,
            ]);

            $response->assertStatus(201);

            $user = User::where('email', $email)->firstOrFail();
            $this->assertTrue(
                $user->hasRole($expectedRole),
                "Expected role '{$expectedRole}' for redirect '{$redirectPath}'"
            );
            $otherRole = $expectedRole === 'member' ? 'user' : 'member';
            $this->assertFalse($user->hasRole($otherRole));
        }
    }
}
