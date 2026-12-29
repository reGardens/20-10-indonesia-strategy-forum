<?php

namespace Tests\Feature;

use App\Models\Isf\Setting;
use App\Models\Isf\Tokoh;
use App\Models\Isf\TokohSurvey;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class TokohPoliticalSurveyTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Role::firstOrCreate(['name' => 'member', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'user', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
    }

    private function createUserWithRole(string $role, bool $memberAccess = false): User
    {
        $user = User::create([
            'name' => 'Uji ' . ucfirst($role),
            'email' => 'tokoh_survey_' . $role . '_' . uniqid() . '@example.test',
            'password' => Hash::make('Password123'),
            'allowed_features' => User::defaultFeaturesForRole($role) ?? User::defaultFeatures($role),
            'email_verified_at' => now(),
            'is_member' => $memberAccess,
        ]);
        $user->assignRole($role);

        return $user;
    }

    public function test_public_survei_includes_sosok_leftmost_then_article_categories_without_semua(): void
    {
        $res = $this->getJson('/api/isf/survei');
        $res->assertOk();

        $categories = $res->json('rubrik.categories');
        $this->assertIsArray($categories);
        $this->assertNotEmpty($categories);
        $this->assertSame('sosok', $categories[0]['slug']);
        $this->assertSame('Sosok', $categories[0]['name']);

        $slugs = array_column($categories, 'slug');
        $this->assertNotContains('semua', $slugs);
        $this->assertContains('politik', $slugs);
        $this->assertContains('hukum', $slugs);
    }

    public function test_survei_tokoh_endpoint_separates_member_and_ai_tracks_with_insufficient_evidence(): void
    {
        TokohSurvey::ensureDefaultRecords();
        TokohSurvey::syncFromTokohs();
        TokohSurvey::query()->where('survey_status', 'open')->update(['ai_status' => 'editor_checked']);

        Setting::query()->updateOrCreate(
            ['key' => 'survei_tokoh_config'],
            ['value' => ['paywall_enabled' => false, 'default_min_respondents_threshold' => 0]]
        );

        $res = $this->getJson('/api/isf/survei-tokoh');
        $res->assertOk();

        $params = $res->json('parameters');
        $this->assertCount(7, $params);
        foreach ($params as $p) {
            $this->assertArrayHasKey('question_template', $p);
            $this->assertStringContainsString('[Nama Tokoh]', $p['question_template']);
        }

        $this->assertIsArray($res->json('categories'));
        $this->assertNotEmpty($res->json('categories'));

        $quarterly = TokohSurvey::defaultQuarterlyPeriod();
        $this->assertMatchesRegularExpression('/^Q[1-4]\s+\d{4}/', $quarterly['label']);
        $this->assertSame(
            2,
            (int) round(\Carbon\Carbon::parse($quarterly['start'])->diffInMonths(\Carbon\Carbon::parse($quarterly['end'])->startOfMonth()))
        );

        $candidates = $res->json('candidates');
        $this->assertNotEmpty($candidates);

        $first = $candidates[0];
        $this->assertArrayHasKey('member_track', $first);
        $this->assertArrayHasKey('ai_track', $first);
        $this->assertArrayHasKey('role_category_label', $first);
        $this->assertStringStartsWith('/sosok/', $first['tokoh_url']);
        $this->assertIsArray($first['ai_track']['scores']);
    }

    public function test_cms_survei_tokoh_syncs_all_tokoh_records_with_kpi_stats_and_show_endpoint(): void
    {
        $admin = $this->createUserWithRole('admin');

        $incompleteTokoh = Tokoh::create([
            'slug' => 'tokoh-cepat-artikel-' . uniqid(),
            'name' => 'Tokoh Input Cepat',
            'position' => 'Pengamat',
            'role_category' => 'akademisi-pakar',
            'role_categories' => ['akademisi-pakar'],
            'status' => 'draf',
            'is_quick_created' => true,
            'stats' => [],
            'matrix_columns' => [],
            'matrix_rows' => [],
            'related_articles' => [],
            'calendar_year' => (int) date('Y'),
            'calendar_month' => (int) date('n'),
            'calendar_events' => [],
            'skor_value' => 75,
            'skor_period' => 'Pekan Ini',
            'skor_explanation' => '-',
        ]);

        $res = $this->actingAs($admin)->getJson('/api/cms/survei-tokoh');
        $res->assertOk();
        $this->assertArrayHasKey('stats', $res->json());
        $this->assertGreaterThanOrEqual(1, $res->json('stats.sosok_belum_lengkap'));

        $filtered = $this->actingAs($admin)->getJson('/api/cms/survei-tokoh?completeness=incomplete&role_category=akademisi-pakar');
        $filtered->assertOk();
        $tokohIds = array_column($filtered->json('data'), 'tokoh_id');
        $this->assertContains($incompleteTokoh->id, $tokohIds);

        $matched = collect($filtered->json('data'))->firstWhere('tokoh_id', $incompleteTokoh->id);
        $this->assertTrue($matched['is_incomplete']);

        $showRes = $this->actingAs($admin)->getJson('/api/cms/survei-tokoh/' . $matched['id']);
        $showRes->assertOk()
            ->assertJsonPath('data.tokoh_id', $incompleteTokoh->id)
            ->assertJsonPath('data.is_incomplete', true);
    }

    public function test_member_can_vote_once_per_period_while_user_role_is_forbidden(): void
    {
        TokohSurvey::ensureDefaultRecords();
        $survey = TokohSurvey::query()->where('survey_status', 'open')->firstOrFail();

        $payload = [
            'scores' => [
                'popularity' => 8,
                'public_likability' => 8,
                'public_trust' => 9,
                'electability' => 7,
                'honesty' => 8,
                'character' => 8,
                'leadership' => 9,
            ],
        ];

        $this->postJson("/api/isf/survei-tokoh/{$survey->slug}/vote", $payload)->assertStatus(401);

        $standardUser = $this->createUserWithRole('user');
        $this->actingAs($standardUser)
            ->postJson("/api/isf/survei-tokoh/{$survey->slug}/vote", $payload)
            ->assertForbidden();

        $memberUser = $this->createUserWithRole('member');
        $beforeCount = $survey->computedMemberBreakdown()['count'];

        $voteRes = $this->actingAs($memberUser)
            ->postJson("/api/isf/survei-tokoh/{$survey->slug}/vote", $payload);
        $voteRes->assertCreated();
        $this->assertSame($beforeCount + 1, $voteRes->json('candidate.member_track.count'));
        $this->assertTrue($voteRes->json('candidate.user_has_voted'));

        // Kebijakan 1 akun = 1 suara per periode
        $this->actingAs($memberUser)
            ->postJson("/api/isf/survei-tokoh/{$survey->slug}/vote", $payload)
            ->assertStatus(422);
    }

    public function test_paywall_flag_gates_detailed_scores_citations_history_and_csv_export(): void
    {
        TokohSurvey::ensureDefaultRecords();
        TokohSurvey::query()->where('survey_status', 'open')->update(['ai_status' => 'editor_checked']);
        $survey = TokohSurvey::query()->where('survey_status', 'open')->firstOrFail();

        Setting::query()->updateOrCreate(
            ['key' => 'survei_tokoh_config'],
            ['value' => ['paywall_enabled' => true, 'default_min_respondents_threshold' => 0]]
        );

        $standardUser = $this->createUserWithRole('user', false);
        $lockedRes = $this->actingAs($standardUser)->getJson('/api/isf/survei-tokoh');
        $lockedRes->assertOk();
        $this->assertTrue($lockedRes->json('config.paywall_locked'));
        $this->assertNull($lockedRes->json('candidates.0.member_track.scores'));
        $this->assertNull($lockedRes->json('candidates.0.ai_track.scores'));
        $this->assertSame([], $lockedRes->json('candidates.0.ai_track.citations'));
        $this->assertSame([], $lockedRes->json('candidates.0.history'));

        $this->actingAs($standardUser)
            ->get("/api/isf/survei-tokoh/{$survey->slug}/export-csv")
            ->assertForbidden();

        $memberUser = $this->createUserWithRole('member', true);
        $unlockedRes = $this->actingAs($memberUser)->getJson('/api/isf/survei-tokoh');
        $unlockedRes->assertOk();
        $this->assertFalse($unlockedRes->json('config.paywall_locked'));
        $this->assertIsArray($unlockedRes->json('candidates.0.member_track.scores'));
        $this->assertIsArray($unlockedRes->json('candidates.0.ai_track.scores'));

        $xlsxRes = $this->actingAs($memberUser)
            ->get("/api/isf/survei-tokoh/{$survey->slug}/export-csv");
        $xlsxRes->assertOk();
        $this->assertStringContainsString('spreadsheetml.sheet', (string) $xlsxRes->headers->get('Content-Type'));
        $this->assertStringStartsWith("PK\x03\x04", (string) $xlsxRes->getContent());

        $csvRes = $this->actingAs($memberUser)
            ->get("/api/isf/survei-tokoh/{$survey->slug}/export-csv?format=csv");
        $csvRes->assertOk();
    }

    public function test_cms_can_manage_tokoh_surveys_and_paywall_config(): void
    {
        $admin = $this->createUserWithRole('admin');
        $member = $this->createUserWithRole('member');

        $this->actingAs($member)->getJson('/api/cms/survei-tokoh')->assertForbidden();

        $this->actingAs($admin)
            ->putJson('/api/cms/survei-tokoh-config', [
                'paywall_enabled' => false,
                'default_min_respondents_threshold' => 15,
            ])
            ->assertOk()
            ->assertJsonPath('data.default_min_respondents_threshold', 15);

        $createRes = $this->actingAs($admin)->postJson('/api/cms/survei-tokoh', [
            'name' => 'Tokoh Uji CMS',
            'slug' => 'tokoh-uji-cms-' . uniqid(),
            'role_label' => 'Akademisi',
            'bio' => 'Ringkasan tokoh uji.',
            'survey_status' => 'open',
            'period_label' => 'Desember 2026',
            'min_respondents_threshold' => 0,
            'ai_status' => 'editor_checked',
            'ai_scores' => [
                'popularity' => 7.5,
                'electability' => null,
            ],
            'ai_citations' => [],
        ]);
        $createRes->assertCreated();
        $id = $createRes->json('data.id');

        $this->actingAs($admin)->putJson("/api/cms/survei-tokoh/{$id}", [
            'name' => 'Tokoh Uji CMS',
            'slug' => $createRes->json('data.slug'),
            'role_label' => 'Akademisi',
            'survey_status' => 'hidden',
            'period_label' => 'Desember 2026',
            'min_respondents_threshold' => 0,
            'ai_status' => 'published',
        ])->assertOk();

        // Hidden status tidak tampil di public API
        $public = $this->getJson('/api/isf/survei-tokoh');
        $slugs = array_column($public->json('candidates'), 'slug');
        $this->assertNotContains($createRes->json('data.slug'), $slugs);

        $this->actingAs($admin)->deleteJson("/api/cms/survei-tokoh/{$id}")->assertNoContent();
    }

    public function test_detail_sosok_survey_tab_is_unlocked_only_for_member_who_completed_survey_and_nav_shows_member(): void
    {
        TokohSurvey::ensureDefaultRecords();
        $survey = TokohSurvey::query()->where('survey_status', 'open')->firstOrFail();
        $survey->update(['ai_status' => 'editor_checked']);

        // Guest, User, dan Member yang belum mengisi survei tidak boleh membuka tab Survei & Evaluasi Parameter
        $this->getJson("/api/isf/survei-tokoh/by-tokoh/{$survey->slug}")
            ->assertOk()
            ->assertJsonPath('eligible_tab', false)
            ->assertJsonPath('candidate', null);

        $userOnly = $this->createUserWithRole('user');
        $this->actingAs($userOnly)
            ->getJson("/api/isf/survei-tokoh/by-tokoh/{$survey->slug}")
            ->assertOk()
            ->assertJsonPath('eligible_tab', false);

        $member = $this->createUserWithRole('member', false);
        $this->actingAs($member)
            ->getJson("/api/isf/survei-tokoh/by-tokoh/{$survey->slug}")
            ->assertOk()
            ->assertJsonPath('eligible_tab', false);

        // Setelah Member selesai mengisi survei -> tab terbuka dengan skor & sitasi
        $payload = [
            'scores' => [
                'popularity' => 9,
                'public_likability' => 8,
                'public_trust' => 8,
                'electability' => 7,
                'honesty' => 8,
                'character' => 8,
                'leadership' => 9,
            ],
        ];
        $this->actingAs($member)
            ->postJson("/api/isf/survei-tokoh/{$survey->slug}/vote", $payload)
            ->assertCreated();

        $afterVote = $this->actingAs($member)
            ->getJson("/api/isf/survei-tokoh/by-tokoh/{$survey->slug}")
            ->assertOk();
        $afterVote->assertJsonPath('eligible_tab', true);
        $afterVote->assertJsonPath('user_has_voted', true);
        $this->assertIsArray($afterVote->json('candidate.member_track.scores'));
        $this->assertIsArray($afterVote->json('candidate.ai_track.scores'));

        // Navigasi landing memakai "Member" (bukan "Portal Anggota") dan memuat menu "Media" di antara Sosok & Survei
        \App\Services\Isf\IsfCacheService::clearAll();
        $navRes = $this->getJson('/api/isf/navigation')->assertOk();
        $labels = array_column($navRes->json('data'), 'label');
        $this->assertContains('Member', $labels);
        $this->assertNotContains('Portal Anggota', $labels);
        $sosokIdx = array_search('Sosok', $labels, true);
        $mediaIdx = array_search('Media', $labels, true);
        $surveiIdx = array_search('Survei', $labels, true);
        $this->assertNotFalse($mediaIdx);
        $this->assertSame($sosokIdx + 1, $mediaIdx);
        $this->assertSame($mediaIdx + 1, $surveiIdx);

        // Multi-entry discovery Survei Sosok muncul di Politik & Sosok
        $this->getJson('/api/isf/politik')->assertOk()->assertJsonStructure(['surveiSosok']);
        $this->getJson('/api/isf/sosok')->assertOk()->assertJsonStructure(['surveiSosok']);
    }

    public function test_auto_draft_ai_status_is_hidden_from_public_while_published_and_editor_checked_show_in_staging(): void
    {
        Setting::query()->updateOrCreate(
            ['key' => 'survei_tokoh_config'],
            ['value' => ['paywall_enabled' => false, 'default_min_respondents_threshold' => 0]]
        );

        TokohSurvey::ensureDefaultRecords();
        $survey = TokohSurvey::query()->where('survey_status', 'open')->firstOrFail();
        $survey->update([
            'ai_status' => 'auto_draft',
            'ai_scores' => ['popularity' => 8.5, 'leadership' => 8.0],
            'ai_citations' => [['source' => 'Kompas.com', 'title' => 'Uji']],
        ]);

        $draftRes = $this->getJson('/api/isf/survei-tokoh?q=' . urlencode($survey->name))->assertOk();
        $draftCand = collect($draftRes->json('candidates'))->firstWhere('slug', $survey->slug);
        $this->assertNotNull($draftCand);
        $this->assertFalse($draftCand['ai_track']['public_visible']);
        $this->assertNull($draftCand['ai_track']['average']);
        $this->assertNull($draftCand['ai_track']['scores']);
        $this->assertSame([], $draftCand['ai_track']['citations']);

        $survey->update(['ai_status' => 'editor_checked']);
        $checkedRes = $this->getJson('/api/isf/survei-tokoh?q=' . urlencode($survey->name))->assertOk();
        $checkedCand = collect($checkedRes->json('candidates'))->firstWhere('slug', $survey->slug);
        $this->assertTrue($checkedCand['ai_track']['public_visible']);
        $this->assertNotNull($checkedCand['ai_track']['average']);
        $this->assertIsArray($checkedCand['ai_track']['scores']);
    }
}
