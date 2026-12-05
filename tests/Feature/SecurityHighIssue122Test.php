<?php

namespace Tests\Feature;

use App\Mail\MemberEmailVerificationMail;
use App\Models\Isf\Alert;
use App\Models\Isf\Letter;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SecurityHighIssue122Test extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Role::firstOrCreate(['name' => 'member', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'super-admin', 'guard_name' => 'web']);
        $this->withoutMiddleware(ThrottleRequests::class);
    }

    private function createUserWithRole(string $role): User
    {
        $user = User::create([
            'name' => 'HighSec ' . ucfirst($role),
            'email' => 'highsec-' . $role . '-' . uniqid() . '@example.test',
            'password' => Hash::make('Password123'),
            'allowed_features' => User::defaultFeatures($role),
        ]);
        $user->assignRole($role);

        return $user;
    }

    public function test_guest_push_notifications_does_not_leak_pending_letters_or_cms_urls(): void
    {
        $uniqueTitle = 'Naskah Rahasia Moderasi ' . uniqid();
        Letter::create([
            'sender_name' => 'Pengirim Rahasia',
            'sender_email' => 'rahasia@example.test',
            'title' => $uniqueTitle,
            'slug' => 'naskah-rahasia-' . uniqid(),
            'body' => 'Isi naskah menunggu moderasi.',
            'moderation_status' => 'pending',
            'status' => 'draft',
        ]);

        Alert::create([
            'title' => 'Alert Internal Prioritas Tinggi ' . uniqid(),
            'summary' => 'Ringkasan alert internal prioritas tinggi.',
            'sektor' => 'Regulasi',
            'priority' => 'Tinggi',
            'date' => now()->format('Y-m-d'),
            'status' => 'draf',
        ]);

        // Guest should never see pending moderation items or /cms/ URLs
        $guestRes = $this->getJson(route('api.isf.push.notifications'));
        $guestRes->assertOk();
        $notifications = collect($guestRes->json('notifications'));
        $this->assertFalse($notifications->contains(fn ($n) => str_contains((string) ($n['message'] ?? ''), $uniqueTitle)));
        $this->assertFalse($notifications->contains(fn ($n) => str_starts_with((string) ($n['url'] ?? ''), '/cms/')));

        // Staff (admin) still sees moderation queue
        $admin = $this->createUserWithRole('admin');
        $adminRes = $this->actingAs($admin)->getJson(route('api.isf.push.notifications'));
        $adminRes->assertOk();
        $adminNotifs = collect($adminRes->json('notifications'));
        $this->assertTrue($adminNotifs->contains(fn ($n) => str_contains((string) ($n['message'] ?? ''), $uniqueTitle)));
    }

    public function test_surat_pembaca_rejects_guest_omitting_captcha(): void
    {
        $res = $this->postJson('/api/isf/surat-pembaca', [
            'nama_pengirim' => 'Spammer Bot',
            'email_pengirim' => 'bot@example.test',
            'judul_surat' => 'Judul Surat Tanpa Captcha Sama Sekali',
            'isi_surat' => 'Isi surat cukup panjang untuk lolos min 20 karakter tanpa menyertakan captcha.',
        ]);

        $res->assertStatus(422)
            ->assertJsonValidationErrors(['captcha_answer']);
    }

    public function test_admin_cannot_escalate_own_or_admin_role_acl(): void
    {
        $admin1 = $this->createUserWithRole('admin');
        $admin2 = $this->createUserWithRole('admin');
        $superAdmin = $this->createUserWithRole('super-admin');
        $adminRole = Role::findByName('admin', 'web');
        $memberRole = Role::findByName('member', 'web');

        // Admin cannot modify admin role or self/other admin user ACL
        $this->actingAs($admin1)
            ->post(route('cms.acl.roles.toggle', $adminRole), ['feature' => 'pengaturan_halaman'])
            ->assertForbidden();

        $this->actingAs($admin1)
            ->put(route('cms.acl.roles.defaults', $adminRole), ['features' => ['artikel']])
            ->assertForbidden();

        $this->actingAs($admin1)
            ->post(route('cms.acl.roles.reset', $adminRole))
            ->assertForbidden();

        $this->actingAs($admin1)
            ->post(route('cms.acl.toggle', $admin1), ['feature' => 'pengaturan_halaman'])
            ->assertForbidden();

        $this->actingAs($admin1)
            ->post(route('cms.acl.toggle', $admin2), ['feature' => 'pengaturan_halaman'])
            ->assertForbidden();

        // Admin CAN still configure member role ACL; super-admin CAN modify admin role ACL
        $this->actingAs($admin1)
            ->post(route('cms.acl.roles.toggle', $memberRole), ['feature' => 'artikel'])
            ->assertRedirect(route('cms.acl.index'));

        $this->actingAs($superAdmin)
            ->post(route('cms.acl.roles.toggle', $adminRole), ['feature' => 'artikel'])
            ->assertRedirect(route('cms.acl.index'));
    }

    public function test_member_report_rejects_dangerous_attachment_types(): void
    {
        Storage::fake('public');
        $member = $this->createUserWithRole('member');

        $htmlFile = UploadedFile::fake()->createWithContent('payload.html', '<script>alert(1)</script>');
        $svgFile = UploadedFile::fake()->createWithContent('xss.svg', '<svg onload="alert(1)"></svg>');

        $this->actingAs($member)->postJson('/api/cms/laporan-member', [
            'category' => 'kendala_teknis',
            'subject' => 'Uji lampiran HTML',
            'message' => 'Detail kendala teknis yang dialami.',
            'attachment' => $htmlFile,
        ])->assertStatus(422)->assertJsonValidationErrors(['attachment']);

        $this->actingAs($member)->postJson('/api/cms/laporan-member', [
            'category' => 'kendala_teknis',
            'subject' => 'Uji lampiran SVG',
            'message' => 'Detail kendala teknis yang dialami.',
            'attachment' => $svgFile,
        ])->assertStatus(422)->assertJsonValidationErrors(['attachment']);
    }

    public function test_email_verification_and_registration_block_protocol_relative_open_redirect(): void
    {
        Mail::fake();

        $email = 'redirect_test_' . uniqid() . '@example.com';
        $this->postJson('/api/isf/register', [
            'first_name' => 'Aman',
            'last_name' => 'Redirect',
            'whatsapp' => '081234567890',
            'age_requirement' => true,
            'email' => $email,
            'password' => 'Katasandi123',
            'password_confirmation' => 'Katasandi123',
            'captcha_key' => 'test-key',
            'captcha_answer' => 'TEST_CAPTCHA',
            'redirect' => '//evil.example/phishing',
        ])->assertStatus(201);

        Mail::assertSent(MemberEmailVerificationMail::class, function ($mail) {
            return ! str_contains($mail->verificationUrl, 'evil.example');
        });

        $user = User::where('email', $email)->firstOrFail();
        $signedUrl = URL::temporarySignedRoute(
            'isf.verification.verify',
            now()->addHours(24),
            [
                'id' => $user->id,
                'hash' => sha1($user->getEmailForVerification()),
                'redirect' => '//evil.example/steal',
            ]
        );

        $this->get($signedUrl)->assertRedirect('/anggota?verified=success');
    }

    public function test_cache_heal_is_removed_from_public_and_restricted_to_super_admin(): void
    {
        $admin = $this->createUserWithRole('admin');
        $superAdmin = $this->createUserWithRole('super-admin');

        $this->getJson('/api/isf/cache-heal')->assertStatus(404);
        $this->postJson('/api/cms/cache-heal')->assertStatus(401);
        $this->actingAs($admin)->postJson('/api/cms/cache-heal')->assertStatus(403);
        $this->actingAs($superAdmin)->postJson('/api/cms/cache-heal')->assertOk();
    }
}
