<?php

namespace Tests\Feature\Isf;

use App\Models\Isf\Article;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class Issue125CmsWorkflowTest extends TestCase
{
    use DatabaseTransactions;

    protected function makeAdmin(): User
    {
        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        $user = User::create([
            'name' => 'Admin Issue 125',
            'email' => 'admin-issue125@example.com',
            'password' => Hash::make('password123'),
        ]);
        $user->assignRole('admin');

        return $user;
    }

    public function test_rejected_article_cannot_be_published_via_hero_running_text_or_top_rank(): void
    {
        $admin = $this->makeAdmin();

        $article = Article::create([
            'slug' => 'artikel-ditolak-test',
            'title' => 'Artikel Ditolak Test',
            'category' => 'kebijakan',
            'published_at' => '2026-12-10',
            'status' => 'ditolak',
            'is_by_member' => true,
        ]);

        $this->actingAs($admin)
            ->postJson("/api/cms/artikel/{$article->id}/hero")
            ->assertStatus(422);

        $this->actingAs($admin)
            ->postJson("/api/cms/artikel/{$article->id}/toggle-running-text", [])
            ->assertStatus(422);

        $this->actingAs($admin)
            ->postJson("/api/cms/artikel/{$article->id}/toggle-top-rank", [])
            ->assertStatus(422);
    }

    public function test_editing_rejected_member_article_as_admin_converts_it_to_regular_article(): void
    {
        $admin = $this->makeAdmin();

        $article = Article::create([
            'slug' => 'artikel-member-ditolak',
            'title' => 'Artikel Member Ditolak',
            'category' => 'politik',
            'published_at' => '2026-12-10',
            'status' => 'ditolak',
            'is_by_member' => true,
        ]);

        $this->actingAs($admin)
            ->putJson("/api/cms/artikel/{$article->id}", [
                'slug' => 'artikel-member-ditolak',
                'title' => 'Artikel Member Diperbaiki',
                'category' => 'politik',
                'published_at' => '2026-12-10',
                'status' => 'ditolak',
                'is_by_member' => true,
            ])
            ->assertOk();

        $article->refresh();
        $this->assertFalse($article->is_by_member);
        $this->assertSame('draf', $article->status);
        $this->assertSame('Artikel Member Diperbaiki', $article->title);
    }

    public function test_superadmin_password_sync_migration_updates_existing_superadmin_from_config(): void
    {
        Role::firstOrCreate(['name' => 'super-admin', 'guard_name' => 'web']);
        $testEmail = 'superadmin-test-' . uniqid() . '@gmail.com';
        $superAdmin = User::create([
            'name' => 'Super Admin Test',
            'email' => $testEmail,
            'password' => Hash::make('old-password-123'),
        ]);
        $superAdmin->assignRole('super-admin');

        config()->set('app.superadmin_email', $testEmail);
        config()->set('app.superadmin_password', 'NewSuperAdminSecret99');

        $migration = require database_path('migrations/2026_12_11_000001_update_superadmin_password_from_env.php');
        $migration->up();

        $superAdmin->refresh();
        $this->assertTrue(Hash::check('NewSuperAdminSecret99', $superAdmin->password));
        $this->assertFalse(Hash::check('old-password-123', $superAdmin->password));
    }

    public function test_whatsapp_number_enforces_maximum_13_digits(): void
    {
        $this->assertTrue(\App\Support\WhatsAppNumber::isValid('0812345678901'));
        $this->assertFalse(\App\Support\WhatsAppNumber::isValid('08123456789012'));
    }

    public function test_public_survei_endpoint_hides_completed_surveys_for_logged_in_member_and_orders_newest_first(): void
    {
        $member = User::create([
            'name' => 'Member Survei Test',
            'email' => 'member-survei-125@example.com',
            'password' => Hash::make('password123'),
        ]);

        $completedSurvey = \App\Models\Isf\Survey::create([
            'title' => 'Survei Sudah Selesai',
            'slug' => 'survei-sudah-selesai',
            'institution' => 'ISF',
            'topic' => 'politik',
            'region' => 'nasional',
            'release_date' => '2026-12-01',
            'sample_size' => 100,
            'status' => 'terbit',
            'is_member_active' => true,
            'is_featured' => true,
        ]);

        $newestSurvey = \App\Models\Isf\Survey::create([
            'title' => 'Survei Terbaru Belum Diisi',
            'slug' => 'survei-terbaru-belum-diisi',
            'institution' => 'ISF',
            'topic' => 'politik',
            'region' => 'nasional',
            'release_date' => '2026-12-10',
            'sample_size' => 100,
            'status' => 'terbit',
            'is_member_active' => true,
            'is_featured' => false,
        ]);

        \App\Models\Isf\SurveyResponse::create([
            'survey_id' => $completedSurvey->id,
            'user_id' => $member->id,
            'status' => 'completed',
            'answers' => [],
            'demographics' => ['age' => '28-43', 'domicile' => 'DKI Jakarta', 'profession' => 'Lainnya'],
        ]);

        $res = $this->actingAs($member)->getJson('/api/isf/survei');
        $res->assertOk();

        $ids = collect($res->json('surveys'))->pluck('id')->all();
        $this->assertNotContains($completedSurvey->id, $ids);
        $this->assertContains($newestSurvey->id, $ids);
        $this->assertSame($newestSurvey->id, $res->json('featuredSurvey.id'));
    }

    public function test_survey_pdf_endpoint_serves_valid_pdf_even_when_dummy_storage_file_is_missing(): void
    {
        $survey = \App\Models\Isf\Survey::create([
            'title' => 'Survei Laporan PDF Uji',
            'slug' => 'survei-laporan-pdf-uji',
            'institution' => 'ISF',
            'topic' => 'hukum',
            'region' => 'nasional',
            'sample_size' => 500,
            'pdf_path' => '/storage/survei/non-existent-dummy.pdf',
            'pdf_size' => '1.2 MB',
            'status' => 'terbit',
        ]);

        $res = $this->get("/api/isf/survei/{$survey->slug}/pdf");
        $res->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $res->headers->get('content-type'));
        $this->assertStringStartsWith('%PDF-1.4', $res->getContent());
    }

    public function test_participatory_survey_automatically_aggregates_chart_data_when_manual_chart_data_is_empty(): void
    {
        $m1 = User::create([
            'name' => 'Member Agg 1',
            'email' => 'member-agg-1@example.com',
            'password' => Hash::make('password123'),
        ]);
        $m2 = User::create([
            'name' => 'Member Agg 2',
            'email' => 'member-agg-2@example.com',
            'password' => Hash::make('password123'),
        ]);

        $survey = \App\Models\Isf\Survey::create([
            'title' => 'Survei Agregasi Otomatis',
            'slug' => 'survei-agregasi-otomatis',
            'institution' => 'ISF',
            'topic' => 'ekonomi',
            'region' => 'nasional',
            'sample_size' => 2,
            'status' => 'terbit',
            'is_member_active' => true,
            'result_visibility' => 'visible',
            'chart_data' => null,
            'questions' => [
                [
                    'id' => 'q1',
                    'type' => 'radio',
                    'text' => 'Bagaimana prospek ekonomi tahun depan?',
                    'options' => ['Optimis', 'Pesimis'],
                ],
            ],
        ]);

        \App\Models\Isf\SurveyResponse::create([
            'survey_id' => $survey->id,
            'user_id' => $m1->id,
            'status' => 'completed',
            'answers' => ['q1' => 'Optimis'],
            'demographics' => ['age' => '17-27', 'domicile' => 'DKI Jakarta', 'profession' => 'Mahasiswa / Pascasarjana'],
        ]);

        \App\Models\Isf\SurveyResponse::create([
            'survey_id' => $survey->id,
            'user_id' => $m2->id,
            'status' => 'completed',
            'answers' => ['q1' => 'Pesimis'],
            'demographics' => ['age' => '28-43', 'domicile' => 'Jawa Barat', 'profession' => 'Profesional Swasta / Korporasi'],
        ]);

        $res = $this->getJson("/api/isf/survei/{$survey->slug}");
        $res->assertOk();

        $segments = $res->json('survey.chart_data.segments');
        $this->assertNotEmpty($segments);
        $this->assertSame('overall', $segments[0]['key']);
        $this->assertEquals(50, $segments[0]['items'][0]['value']);
        $this->assertEquals(50, $segments[0]['items'][1]['value']);
        $this->assertSame('usia', $segments[1]['key']);
    }
}
