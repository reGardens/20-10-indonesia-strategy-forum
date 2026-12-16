<?php

namespace Tests\Feature;

use App\Models\Isf\Article;
use App\Models\Isf\MemberInteraction;
use App\Models\Isf\Survey;
use App\Models\Isf\Tokoh;
use App\Models\User;
use App\Services\Isf\IsfCacheService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PortalAnggotaInteractionsTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Role::firstOrCreate(['name' => 'super-admin', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'member', 'guard_name' => 'web']);
        IsfCacheService::clearAll();
    }

    private function makeUser(string $roleName, ?array $features = null, ?array $crud = null): User
    {
        $user = User::create([
            'name' => 'Tester '.ucfirst($roleName),
            'first_name' => 'Tester',
            'last_name' => ucfirst($roleName),
            'email' => 'portal-'.$roleName.'-'.uniqid().'@example.test',
            'password' => Hash::make('Password123'),
            'allowed_features' => $features ?? User::defaultFeatures($roleName),
            'crud_permissions' => $crud,
        ]);
        $user->assignRole($roleName);

        return $user;
    }

    private function makeTokoh(string $slug, string $name, string $roleCategory): Tokoh
    {
        return Tokoh::create([
            'slug' => $slug,
            'name' => $name,
            'position' => 'Pengamat Kebijakan',
            'role_category' => $roleCategory,
            'role_categories' => [$roleCategory],
            'issues' => ['politik'],
            'stats' => [['label' => 'Rapat', 'value' => 5]],
            'skor_value' => 80,
            'skor_period' => 'Pekan 42 / 2026',
            'skor_explanation' => 'Skor indikator.',
            'matrix_columns' => ['Inisiasi'],
            'matrix_rows' => [],
            'related_articles' => [],
            'calendar_year' => 2026,
            'calendar_month' => 12,
            'calendar_events' => [],
            'status' => 'terbit',
        ]);
    }

    public function test_member_can_save_and_like_artikel_sosok_survei_and_view_filtered_list(): void
    {
        $member = $this->makeUser('member');

        $article = Article::create([
            'slug' => 'artikel-uji-'.uniqid(),
            'title' => 'Artikel Uji Interaksi Member',
            'category' => 'politik',
            'summary' => 'Ringkasan artikel uji.',
            'body' => '<p>Konten uji.</p>',
            'status' => 'terbit',
            'published_at' => now(),
        ]);

        $tokoh = $this->makeTokoh('sosok-uji-'.uniqid(), 'Tokoh Uji Interaksi', 'akademisi-pakar');

        $survey = Survey::create([
            'slug' => 'survei-uji-'.uniqid(),
            'title' => 'Survei Uji Interaksi Member',
            'institution' => 'ISF Riset',
            'topic' => 'politik',
            'status' => 'terbit',
            'release_date' => now(),
            'is_member_active' => true,
        ]);

        // Toggle Save by item_id & Like by item_slug
        $this->actingAs($member)->postJson('/api/isf/member/interactions/toggle', [
            'item_type' => 'artikel',
            'action_type' => 'save',
            'item_id' => $article->id,
        ])->assertOk()->assertJson([
            'active' => true,
            'item_type' => 'artikel',
            'item_id' => $article->id,
            'action_type' => 'save',
        ]);

        $this->actingAs($member)->postJson('/api/isf/member/interactions/toggle', [
            'item_type' => 'sosok',
            'action_type' => 'like',
            'item_slug' => $tokoh->slug,
        ])->assertOk()->assertJson([
            'active' => true,
            'item_type' => 'sosok',
            'item_id' => $tokoh->id,
            'action_type' => 'like',
        ]);

        $this->actingAs($member)->postJson('/api/isf/member/interactions/toggle', [
            'item_type' => 'survei',
            'action_type' => 'save',
            'item_id' => $survey->id,
        ])->assertOk()->assertJson(['active' => true]);

        // Summary returns saved/liked IDs and slugs
        $summary = $this->actingAs($member)->getJson('/api/isf/member/interactions/summary')->assertOk();
        $summary->assertJsonPath('is_member', true);
        $this->assertContains($article->id, $summary->json('saved.artikel'));
        $this->assertContains($tokoh->id, $summary->json('liked.sosok'));
        $this->assertContains($survey->id, $summary->json('saved.survei'));

        // List endpoint supports filters
        $allList = $this->actingAs($member)->getJson('/api/isf/member/interactions')->assertOk();
        $this->assertSame(3, $allList->json('counts.all'));
        $this->assertSame(1, $allList->json('counts.artikel'));
        $this->assertSame(1, $allList->json('counts.sosok'));
        $this->assertSame(1, $allList->json('counts.survei'));

        $onlySosok = $this->actingAs($member)->getJson('/api/isf/member/interactions?type=sosok')->assertOk();
        $this->assertCount(1, $onlySosok->json('data'));
        $this->assertSame('Tokoh Uji Interaksi', $onlySosok->json('data.0.title'));

        // Toggling again removes the interaction
        $this->actingAs($member)->postJson('/api/isf/member/interactions/toggle', [
            'item_type' => 'artikel',
            'action_type' => 'save',
            'item_id' => $article->id,
        ])->assertOk()->assertJson(['active' => false]);

        $this->assertDatabaseMissing('isf_member_interactions', [
            'user_id' => $member->id,
            'item_type' => 'artikel',
            'item_id' => $article->id,
            'action_type' => 'save',
        ]);
    }

    public function test_non_member_roles_and_guests_cannot_toggle_member_interactions(): void
    {
        $article = Article::create([
            'slug' => 'artikel-nonmember-'.uniqid(),
            'title' => 'Artikel Non Member',
            'category' => 'hukum',
            'body' => '<p>Isi.</p>',
            'status' => 'terbit',
            'published_at' => now(),
        ]);

        $this->postJson('/api/isf/member/interactions/toggle', [
            'item_type' => 'artikel',
            'action_type' => 'save',
            'item_id' => $article->id,
        ])->assertUnauthorized();

        $admin = $this->makeUser('admin');
        $superAdmin = $this->makeUser('super-admin');

        $this->actingAs($admin)->postJson('/api/isf/member/interactions/toggle', [
            'item_type' => 'artikel',
            'action_type' => 'save',
            'item_id' => $article->id,
        ])->assertForbidden();

        $this->actingAs($superAdmin)->postJson('/api/isf/member/interactions/toggle', [
            'item_type' => 'artikel',
            'action_type' => 'like',
            'item_id' => $article->id,
        ])->assertForbidden();
    }

    public function test_cms_simpan_suka_module_lists_filters_and_enforces_acl(): void
    {
        $member = $this->makeUser('member');
        $admin = $this->makeUser('admin');

        $tokoh = $this->makeTokoh('tokoh-cms-'.uniqid(), 'Tokoh Monitoring CMS', 'eksekutif-birokrat');

        $interaction = MemberInteraction::create([
            'user_id' => $member->id,
            'item_type' => MemberInteraction::ITEM_SOSOK,
            'item_id' => $tokoh->id,
            'action_type' => MemberInteraction::ACTION_SAVE,
        ]);

        // Member is blocked from CMS simpan-suka web & API
        $this->actingAs($member)->get('/cms/simpan-suka')->assertForbidden();
        $this->actingAs($member)->getJson('/api/cms/simpan-suka')->assertForbidden();

        // Admin with simpan_suka feature can view Inertia page & API
        $this->actingAs($admin)->get('/cms/simpan-suka')->assertOk();

        $res = $this->actingAs($admin)->getJson('/api/cms/simpan-suka?item_type=sosok')->assertOk();
        $res->assertJsonFragment([
            'id' => $interaction->id,
            'user_id' => $member->id,
            'item_title' => 'Tokoh Monitoring CMS',
            'action_type' => 'save',
        ]);
        $this->assertGreaterThanOrEqual(1, $res->json('summary.by_type.sosok.save'));

        // Delete permission check
        $adminNoDelete = $this->makeUser('admin', ['simpan_suka'], [
            'simpan_suka' => ['create' => true, 'edit' => true, 'delete' => false],
        ]);
        $this->actingAs($adminNoDelete)->deleteJson("/api/cms/simpan-suka/{$interaction->id}")->assertForbidden();

        $this->actingAs($admin)->deleteJson("/api/cms/simpan-suka/{$interaction->id}")->assertNoContent();
        $this->assertDatabaseMissing('isf_member_interactions', ['id' => $interaction->id]);
    }

    public function test_profile_endpoint_exposes_roles_and_article_crud_permissions_for_portal_anggota(): void
    {
        $admin = $this->makeUser('admin');
        $superAdmin = $this->makeUser('super-admin');

        $this->actingAs($admin)
            ->getJson('/api/isf/profile')
            ->assertOk()
            ->assertJsonPath('data.roles.0', 'admin')
            ->assertJsonPath('data.crud_permissions.artikel.create', true);

        $this->actingAs($superAdmin)
            ->getJson('/api/isf/profile')
            ->assertOk()
            ->assertJsonPath('data.roles.0', 'super-admin');
    }

    public function test_activities_endpoint_works_with_tokoh_reviews_and_returns_articles_for_roles(): void
    {
        $member = $this->makeUser('member');
        $superAdmin = $this->makeUser('super-admin');
        $tokoh = $this->makeTokoh('tokoh-act-'.uniqid(), 'Tokoh Aktifitas', 'politik');

        $article = Article::create([
            'user_id' => null,
            'slug' => 'artikel-act-'.uniqid(),
            'title' => 'Artikel Aktifitas Uji',
            'category' => 'politik',
            'body' => '<p>Konten.</p>',
            'status' => 'terbit',
            'published_at' => now(),
        ]);

        \App\Models\Isf\TokohReview::create([
            'tokoh_id' => $tokoh->id,
            'user_id' => $member->id,
            'rating' => 5,
            'body' => 'Sangat informatif',
            'is_anonymous' => false,
        ]);

        // Member with TokohReview gets 200 OK (no unknown column 'title') and sees review
        $this->actingAs($member)
            ->getJson('/api/isf/member/activities')
            ->assertOk()
            ->assertJsonFragment(['tokoh_name' => 'Tokoh Aktifitas']);

        // Super-admin sees legacy/all articles in Aktifitas tab
        $this->actingAs($superAdmin)
            ->getJson('/api/isf/member/activities')
            ->assertOk()
            ->assertJsonFragment(['title' => 'Artikel Aktifitas Uji']);

        // Detail Artikel public endpoint exposes article id for Save/Like
        $this->getJson('/api/isf/artikel/'.$article->slug)
            ->assertOk()
            ->assertJsonPath('data.id', $article->id);
    }

    public function test_updated_article_appears_first_in_portal_and_cms_activities(): void
    {
        $admin = $this->makeUser('admin');
        $this->actingAs($admin);

        $artOne = Article::create([
            'user_id' => $admin->id,
            'slug' => 'artikel-uji-log-1-'.uniqid(),
            'title' => 'Artikel Uji Log Satu',
            'category' => 'politik',
            'body' => '<p>Konten awal.</p>',
            'status' => 'terbit',
            'published_at' => now(),
        ]);

        $artTwo = Article::create([
            'user_id' => $admin->id,
            'slug' => 'artikel-uji-log-2-'.uniqid(),
            'title' => 'Artikel Uji Log Dua',
            'category' => 'hukum',
            'body' => '<p>Konten kedua.</p>',
            'status' => 'terbit',
            'published_at' => now(),
        ]);

        // Edit 1 & Edit 2 pada artikel yang sama harus tercatat sebagai 2 entri log terpisah
        $artOne->update(['title' => 'Artikel Uji Log Satu Revisi 1']);
        $artOne->update(['title' => 'Artikel Uji Log Satu Revisi 2']);

        // Delete artikel kedua juga harus tetap tercatat sebagai log menghapus artikel
        $artTwo->delete();

        // Portal Anggota Tab Aktifitas
        $portalRes = $this->actingAs($admin)->getJson('/api/isf/member/activities')->assertOk();
        $letters = $portalRes->json('letters');
        $this->assertGreaterThanOrEqual(5, count($letters));

        $this->assertSame('Artikel Uji Log Dua', $letters[0]['title']);
        $this->assertSame('menghapus artikel', $letters[0]['action_label']);

        $this->assertSame('Artikel Uji Log Satu Revisi 2', $letters[1]['title']);
        $this->assertSame('memperbarui artikel', $letters[1]['action_label']);

        $this->assertSame('Artikel Uji Log Satu Revisi 1', $letters[2]['title']);
        $this->assertSame('memperbarui artikel', $letters[2]['action_label']);

        $this->assertSame('Artikel Uji Log Dua', $letters[3]['title']);
        $this->assertSame('membuat artikel terbaru', $letters[3]['action_label']);

        $this->assertSame('Artikel Uji Log Satu', $letters[4]['title']);
        $this->assertSame('membuat artikel terbaru', $letters[4]['action_label']);

        // CMS Aktifitas juga merekam urutan lengkap yang sama
        $cmsRes = $this->actingAs($admin)->getJson('/api/cms/aktifitas?type=artikel')->assertOk();
        $cmsItems = $cmsRes->json('data');
        $this->assertGreaterThanOrEqual(5, count($cmsItems));
        $this->assertSame('Artikel Uji Log Dua', $cmsItems[0]['target_label']);
        $this->assertSame('menghapus artikel', $cmsItems[0]['action_label']);
        $this->assertSame('Artikel Uji Log Satu Revisi 2', $cmsItems[1]['target_label']);
        $this->assertSame('memperbarui artikel', $cmsItems[1]['action_label']);
        $this->assertSame('Artikel Uji Log Satu Revisi 1', $cmsItems[2]['target_label']);
        $this->assertSame('memperbarui artikel', $cmsItems[2]['action_label']);
    }

    public function test_all_roles_can_update_profile_with_avatar_url(): void
    {
        foreach (['super-admin', 'admin', 'member'] as $roleName) {
            $user = $this->makeUser($roleName);
            $avatar = '/storage/uploads/2026/12/avatar-'.$roleName.'.webp';

            $this->actingAs($user)
                ->putJson('/api/isf/profile', [
                    'first_name' => 'Budi',
                    'last_name' => ucfirst($roleName),
                    'whatsapp' => '081234567890',
                    'avatar_url' => $avatar,
                ])
                ->assertOk()
                ->assertJsonPath('data.avatar_url', $avatar)
                ->assertJsonPath('data.name', 'Budi '.ucfirst($roleName));

            $this->actingAs($user)
                ->getJson('/api/isf/me')
                ->assertOk()
                ->assertJsonPath('avatar_url', $avatar);
        }
    }

    public function test_cms_simpan_suka_supports_content_and_member_rankings(): void
    {
        $admin = $this->makeUser('admin', ['simpan_suka']);
        $memberA = $this->makeUser('member');
        $memberB = $this->makeUser('member');
        $memberC = $this->makeUser('member');

        $artPolicy = Article::create([
            'slug' => 'art-policy-'.uniqid(),
            'title' => 'Artikel Kebijakan Populer',
            'category' => 'kebijakan',
            'body' => '<p>Konten kebijakan.</p>',
            'status' => 'terbit',
            'published_at' => now(),
        ]);
        $artPolitik = Article::create([
            'slug' => 'art-politik-'.uniqid(),
            'title' => 'Artikel Politik Disimpan',
            'category' => 'politik',
            'body' => '<p>Konten politik.</p>',
            'status' => 'terbit',
            'published_at' => now(),
        ]);

        // Member A: 2 likes, 0 saves
        MemberInteraction::create(['user_id' => $memberA->id, 'item_type' => 'artikel', 'item_id' => $artPolicy->id, 'action_type' => 'like']);
        MemberInteraction::create(['user_id' => $memberA->id, 'item_type' => 'artikel', 'item_id' => $artPolitik->id, 'action_type' => 'like']);
        // Member B: 1 like on artPolicy + 1 save on artPolitik
        MemberInteraction::create(['user_id' => $memberB->id, 'item_type' => 'artikel', 'item_id' => $artPolicy->id, 'action_type' => 'like']);
        MemberInteraction::create(['user_id' => $memberB->id, 'item_type' => 'artikel', 'item_id' => $artPolitik->id, 'action_type' => 'save']);
        // Member C: 2 saves on artPolitik & artPolicy
        MemberInteraction::create(['user_id' => $memberC->id, 'item_type' => 'artikel', 'item_id' => $artPolitik->id, 'action_type' => 'save']);
        MemberInteraction::create(['user_id' => $memberC->id, 'item_type' => 'artikel', 'item_id' => $artPolicy->id, 'action_type' => 'save']);

        // 1. Tampilan Semua Konten urut paling banyak Like (artPolicy = 2 like di atas artPolitik = 1 like)
        $mostLiked = $this->actingAs($admin)
            ->getJson('/api/cms/simpan-suka?view=content&sort=most_liked')
            ->assertOk();
        $this->assertSame('Artikel Kebijakan Populer', $mostLiked->json('data.0.item_title'));
        $this->assertSame(2, $mostLiked->json('data.0.like_count'));

        // Filter khusus kategori artikel kebijakan
        $this->actingAs($admin)
            ->getJson('/api/cms/simpan-suka?view=content&item_type=artikel&article_category=kebijakan')
            ->assertOk()
            ->assertJsonFragment(['item_title' => 'Artikel Kebijakan Populer'])
            ->assertJsonMissing(['item_title' => 'Artikel Politik Disimpan']);

        // 2. Tampilan Semua Konten urut paling banyak Simpan (artPolitik = 2 save di atas artPolicy = 1 save)
        $mostSaved = $this->actingAs($admin)
            ->getJson('/api/cms/simpan-suka?view=content&sort=most_saved')
            ->assertOk();
        $this->assertSame('Artikel Politik Disimpan', $mostSaved->json('data.0.item_title'));
        $this->assertSame(2, $mostSaved->json('data.0.save_count'));

        // 3. Peringkat Member paling banyak memberi Like (Member A = 2 like di atas Member B = 1 like)
        $topMemberLikes = $this->actingAs($admin)
            ->getJson('/api/cms/simpan-suka?view=activity&member_mode=top_likes')
            ->assertOk();
        $this->assertSame($memberA->id, $topMemberLikes->json('data.0.user_id'));
        $this->assertSame(2, $topMemberLikes->json('data.0.like_count'));

        // 4. Peringkat Member paling banyak memberi Simpan (Member C = 2 save di atas Member B = 1 save)
        $topMemberSaves = $this->actingAs($admin)
            ->getJson('/api/cms/simpan-suka?view=activity&member_mode=top_saves')
            ->assertOk();
        $this->assertSame($memberC->id, $topMemberSaves->json('data.0.user_id'));
        $this->assertSame(2, $topMemberSaves->json('data.0.save_count'));

        // 5. Default Member (top_all tanpa Filter Aksi) menampilkan semua member & default Konten (most_total) + pagination
        $topMemberAll = $this->actingAs($admin)
            ->getJson('/api/cms/simpan-suka?view=activity&member_mode=top_all&per_page=2&page=1')
            ->assertOk();
        $this->assertSame(1, $topMemberAll->json('current_page'));
        $this->assertSame(2, $topMemberAll->json('per_page'));
        $this->assertGreaterThanOrEqual(3, $topMemberAll->json('total'));
        $this->assertCount(2, $topMemberAll->json('data'));

        $topMemberPage2 = $this->actingAs($admin)
            ->getJson('/api/cms/simpan-suka?view=activity&member_mode=top_all&per_page=2&page=2')
            ->assertOk();
        $this->assertSame(2, $topMemberPage2->json('current_page'));
        $this->assertGreaterThanOrEqual(1, count($topMemberPage2->json('data')));

        $contentOnlyLike = $this->actingAs($admin)
            ->getJson('/api/cms/simpan-suka?view=content&action_type=like&sort=most_liked')
            ->assertOk();
        foreach ($contentOnlyLike->json('data') as $item) {
            $this->assertGreaterThan(0, $item['like_count']);
        }
    }
}
