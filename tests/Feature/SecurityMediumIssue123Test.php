<?php

namespace Tests\Feature;

use App\Models\Isf\Article;
use App\Models\Isf\Banner;
use App\Models\Isf\MemberReport;
use App\Models\Isf\ReaderPoll;
use App\Models\Isf\Survey;
use App\Models\Isf\SurveyResponse;
use App\Models\User;
use App\Services\Isf\IsfCacheService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SecurityMediumIssue123Test extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Role::firstOrCreate(['name' => 'member', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'super-admin', 'guard_name' => 'web']);
        IsfCacheService::clearBeranda();
    }

    protected function tearDown(): void
    {
        IsfCacheService::clearBeranda();
        parent::tearDown();
    }

    private function createUser(?string $role = null, ?array $allowedFeatures = null): User
    {
        $user = User::create([
            'name' => 'Issue123 User ' . uniqid(),
            'email' => 'issue123-' . uniqid() . '@example.test',
            'password' => Hash::make('Rahasia123!'),
            'allowed_features' => $allowedFeatures,
        ]);

        if ($role !== null) {
            $user->assignRole($role);
        }

        return $user;
    }

    public function test_bug11_login_is_rate_limited_after_five_failed_attempts(): void
    {
        $user = $this->createUser('member');
        $key = strtolower($user->email) . '|127.0.0.1';
        RateLimiter::clear($key);

        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', [
                'email' => $user->email,
                'password' => 'wrong-password',
            ])->assertSessionHasErrors('email');
        }

        $this->postJson('/login', [
            'email' => $user->email,
            'password' => 'Rahasia123!',
        ])->assertStatus(429)
            ->assertJsonValidationErrors('email');

        RateLimiter::clear($key);
    }

    public function test_bug12_default_features_is_fail_closed_and_roleless_user_has_no_features(): void
    {
        $this->assertSame([], User::defaultFeatures());
        $this->assertSame([], User::defaultFeatures('unknown-role'));
        $this->assertSame(['artikel'], User::defaultFeatures('member'));
        $this->assertSame(User::ISF_FEATURES, User::defaultFeatures('admin'));

        $rolelessUser = $this->createUser(null, null);
        $this->assertFalse($rolelessUser->isStaff());
        $this->assertSame([], $rolelessUser->features());
        $this->assertFalse($rolelessUser->hasFeature('artikel'));

        $this->actingAs($rolelessUser)->getJson('/api/cms/artikel')->assertForbidden();
        $this->actingAs($rolelessUser)->getJson('/api/cms/banner')->assertForbidden();
    }

    public function test_bug13_security_headers_are_attached_to_responses(): void
    {
        $res = $this->get('/');

        $res->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $res->assertHeader('X-Content-Type-Options', 'nosniff');
        $res->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $res->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');
        $this->assertNull($res->headers->get('Content-Security-Policy'));
    }

    public function test_bug15_member_report_counts_are_scoped_per_page_bounded_and_update_requires_staff(): void
    {
        $member1 = $this->createUser('member');
        $member2 = $this->createUser('member');
        $roleless = $this->createUser(null, null);
        $admin = $this->createUser('admin');

        $r1 = MemberReport::create([
            'user_id' => $member1->id,
            'category' => 'teknis',
            'subject' => 'Laporan Member 1',
            'message' => 'Detail 1',
            'status' => 'pending',
        ]);
        MemberReport::create([
            'user_id' => $member2->id,
            'category' => 'teknis',
            'subject' => 'Laporan Member 2',
            'message' => 'Detail 2',
            'status' => 'pending',
        ]);

        // Member1 only sees own counts (1 pending, not 2)
        $resMember = $this->actingAs($member1)->getJson('/api/cms/laporan-member');
        $resMember->assertOk()->assertJsonPath('counts.pending', 1);

        // per_page bounded max:100
        $this->actingAs($admin)->getJson('/api/cms/laporan-member?per_page=500')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('per_page');

        // Roleless user cannot update report status (positive isStaff check)
        $this->actingAs($roleless)->putJson("/api/cms/laporan-member/{$r1->id}", [
            'status' => 'resolved',
        ])->assertForbidden();
    }

    public function test_bug16_member_survey_validates_schema_and_blocks_post_completion_draft(): void
    {
        $member = $this->createUser('member');
        $survey = Survey::create([
            'title' => 'Survei Keamanan ' . uniqid(),
            'slug' => 'survei-sec-' . uniqid(),
            'institution' => 'ISF',
            'is_isf' => true,
            'status' => 'terbit',
            'is_member_active' => true,
            'questions' => [
                ['id' => 'q1', 'type' => 'scale', 'question' => 'Pertanyaan 1', 'required' => true],
            ],
        ]);

        // Invalid nested/oversized answers & step rejected
        $this->actingAs($member)->postJson("/api/isf/member/survei/{$survey->id}/draft", [
            'answers' => ['q1' => ['nested' => ['too_deep' => true]]],
            'current_step' => 999,
        ])->assertUnprocessable();

        // Valid submit
        $this->actingAs($member)->postJson("/api/isf/member/survei/{$survey->id}/submit", [
            'answers' => ['q1' => 8],
            'demographics' => ['age' => '28-43', 'domicile' => 'DKI Jakarta', 'profession' => 'Peneliti'],
        ])->assertOk()->assertJson(['success' => true]);

        // Subsequent draft or double submit blocked
        $this->actingAs($member)->postJson("/api/isf/member/survei/{$survey->id}/draft", [
            'answers' => ['q1' => 1],
        ])->assertUnprocessable();

        $this->actingAs($member)->postJson("/api/isf/member/survei/{$survey->id}/submit", [
            'answers' => ['q1' => 1],
            'demographics' => ['age' => '28-43', 'domicile' => 'DKI Jakarta', 'profession' => 'Peneliti'],
        ])->assertUnprocessable();

        $this->assertSame(1, SurveyResponse::where('survey_id', $survey->id)->where('user_id', $member->id)->count());
    }

    public function test_bug17_reader_poll_cannot_be_bypassed_by_spoofing_ua_or_unsigned_cookie(): void
    {
        $poll = ReaderPoll::create([
            'question' => 'Polling Keamanan ' . uniqid(),
            'slug' => 'poll-sec-' . uniqid(),
            'options' => [
                ['id' => 'opt1', 'label' => 'Setuju', 'votes' => 0],
                ['id' => 'opt2', 'label' => 'Tidak Setuju', 'votes' => 0],
            ],
            'total_votes' => 0,
            'status' => 'aktif',
        ]);

        $this->withServerVariables(['REMOTE_ADDR' => '10.20.30.40'])
            ->withHeaders(['User-Agent' => 'Browser-A'])
            ->postJson("/api/isf/reader-poll/{$poll->id}/vote", ['option_id' => 'opt1'])
            ->assertOk();

        // Changing User-Agent and sending arbitrary cookies from same IP must still be blocked
        $this->withServerVariables(['REMOTE_ADDR' => '10.20.30.40'])
            ->withHeaders(['User-Agent' => 'Browser-Spoofed-B'])
            ->withUnencryptedCookie('isf_voter_id', 'forged-voter-id')
            ->withUnencryptedCookie('isf_voter_token', 'forged.invalidhmac')
            ->postJson("/api/isf/reader-poll/{$poll->id}/vote", ['option_id' => 'opt2'])
            ->assertUnprocessable();

        $this->assertSame(1, $poll->fresh()->total_votes);
    }

    public function test_hero_banner_supports_desktop_and_mobile_images_with_single_alt_and_created_at_recent_articles(): void
    {
        $admin = $this->createUser('admin', ['banner']);
        $created = $this->actingAs($admin)->postJson('/api/cms/banner', [
            'kicker' => 'Sorotan',
            'title' => 'Hero Banner Uji Desktop Mobile',
            'to' => '/beranda',
            'desktop_image_url' => '/images/test/hero-desktop.webp',
            'image_url' => '/images/test/hero-mobile.webp',
            'image_label' => 'Alt Tunggal Hero Banner',
            'status' => 'terbit',
        ])->assertCreated()->json('data');

        $this->assertSame('/images/test/hero-desktop.webp', $created['desktop_image_url']);
        $this->assertSame('/images/test/hero-mobile.webp', $created['image_url']);

        $berandaBanners = collect($this->getJson('/api/isf/beranda')->assertOk()->json('banners'));
        $match = $berandaBanners->firstWhere('title', 'Hero Banner Uji Desktop Mobile');
        $this->assertNotNull($match);
        $this->assertSame('/images/test/hero-desktop.webp', $match['desktopImageUrl']);
        $this->assertSame('/images/test/hero-mobile.webp', $match['mobileImageUrl']);
        $this->assertSame('Alt Tunggal Hero Banner', $match['imageLabel']);

        // Media detail recentArticles sorts by created_at DESC (ignoring older published_at)
        $olderCreated = Article::create([
            'slug' => 'art-older-' . uniqid(),
            'title' => 'Artikel Created Lebih Lama',
            'category' => 'kebijakan',
            'published_at' => '2099-12-31',
            'status' => 'terbit',
        ]);
        $olderCreated->forceFill(['created_at' => '2037-01-01 00:00:00'])->saveQuietly();

        $newerCreated = Article::create([
            'slug' => 'art-newer-' . uniqid(),
            'title' => 'Artikel Created Lebih Baru',
            'category' => 'kebijakan',
            'published_at' => '2020-01-01',
            'status' => 'terbit',
        ]);
        $newerCreated->forceFill(['created_at' => '2037-05-01 00:00:00'])->saveQuietly();

        $mediaId = $this->getJson('/api/isf/media-sorotan')->assertOk()->json('data.0.id');
        $recent = $this->getJson("/api/isf/media/{$mediaId}")->assertOk()->json('recentArticles');
        $this->assertSame('Artikel Created Lebih Baru', $recent[0]['title']);
    }
}
