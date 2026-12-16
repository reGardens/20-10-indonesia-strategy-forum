<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\IsfResetPasswordNotification;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Role::firstOrCreate(['name' => 'member', 'guard_name' => 'web']);
    }

    private function makeMember(string $email, string $password = 'OldPass123'): User
    {
        $user = User::create([
            'name' => 'User Reset Test',
            'first_name' => 'User',
            'last_name' => 'Reset',
            'email' => $email,
            'password' => Hash::make($password),
            'allowed_features' => User::defaultFeatures('member'),
        ]);
        $user->assignRole('member');

        return $user;
    }

    public function test_forgot_password_screen_can_be_rendered(): void
    {
        $this->get('/forgot-password')->assertOk();
    }

    public function test_reset_password_link_can_be_requested_without_email_enumeration(): void
    {
        Notification::fake();

        $user = $this->makeMember('reset-user-'.uniqid().'@example.test');

        $this->post('/forgot-password', ['email' => $user->email])
            ->assertRedirect()
            ->assertSessionHas('success');

        Notification::assertSentTo($user, IsfResetPasswordNotification::class);

        // Non-existent email still gets generic success message and sends nothing
        Notification::fake();
        $this->post('/forgot-password', ['email' => 'missing-'.uniqid().'@example.test'])
            ->assertRedirect()
            ->assertSessionHas('success');

        Notification::assertNothingSent();
    }

    public function test_password_can_be_reset_with_valid_token_and_strong_password(): void
    {
        Notification::fake();

        $user = $this->makeMember('reset-valid-'.uniqid().'@example.test', 'InitialPass123');
        $token = Password::broker()->createToken($user);

        $this->get('/reset-password/'.$token.'?email='.urlencode($user->email))
            ->assertOk();

        $this->post('/reset-password', [
            'token' => $token,
            'email' => $user->email,
            'password' => 'NewSecurePass99',
            'password_confirmation' => 'NewSecurePass99',
        ])->assertRedirect(route('login', ['reset' => 'success']));

        $user->refresh();
        $this->assertTrue(Hash::check('NewSecurePass99', $user->password));
        $this->assertFalse(Hash::check('InitialPass123', $user->password));
    }

    public function test_password_reset_rejects_invalid_token_and_weak_password(): void
    {
        $user = $this->makeMember('reset-invalid-'.uniqid().'@example.test', 'InitialPass123');
        $token = Password::broker()->createToken($user);

        // Weak password (no digits)
        $this->post('/reset-password', [
            'token' => $token,
            'email' => $user->email,
            'password' => 'onlyletters',
            'password_confirmation' => 'onlyletters',
        ])->assertSessionHasErrors('password');

        // Wrong token
        $this->post('/reset-password', [
            'token' => 'wrong-token-value',
            'email' => $user->email,
            'password' => 'ValidPass123',
            'password_confirmation' => 'ValidPass123',
        ])->assertSessionHasErrors('email');

        $this->assertTrue(Hash::check('InitialPass123', $user->fresh()->password));
    }

    public function test_twilio_email_mailer_sends_to_comms_twilio_endpoint(): void
    {
        Http::fake([
            'https://comms.twilio.com/v1/Emails' => Http::response(['id' => 'EM123'], 202),
        ]);

        config([
            'mail.default' => 'twilio',
            'mail.from.address' => 'noreply@indonesiastrategyforum.com',
            'mail.from.name' => 'Indonesia Strategy Forum',
            'services.twilio_email.account_sid' => 'ACtest123',
            'services.twilio_email.auth_token' => 'tokentest123',
        ]);

        Mail::mailer('twilio')->raw('Isi pesan uji reset password.', function ($msg) {
            $msg->to('member@example.test', 'Member ISF')
                ->subject('Uji Kirim Twilio Email');
        });

        Http::assertSent(function ($request) {
            return $request->url() === 'https://comms.twilio.com/v1/Emails'
                && $request->hasHeader('Authorization')
                && $request['from']['address'] === 'noreply@indonesiastrategyforum.com'
                && $request['to'][0]['address'] === 'member@example.test'
                && $request['content']['subject'] === 'Uji Kirim Twilio Email';
        });
    }
}
