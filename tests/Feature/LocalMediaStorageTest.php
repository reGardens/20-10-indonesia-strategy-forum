<?php

namespace Tests\Feature;

use App\Models\Isf\Article;
use App\Models\Isf\Letter;
use App\Models\Isf\Tokoh;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class LocalMediaStorageTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
    }

    private function createAdmin(): User
    {
        $user = User::create([
            'name' => 'Media Opt Admin',
            'email' => 'media-opt-' . uniqid() . '@example.test',
            'password' => Hash::make('Password123'),
            'allowed_features' => User::defaultFeatures('admin'),
        ]);
        $user->assignRole('admin');

        return $user;
    }

    public function test_image_upload_partitions_by_year_month_resizes_and_converts_to_webp(): void
    {
        Storage::fake('public');
        $admin = $this->createAdmin();

        $largePng = UploadedFile::fake()->image('banner-wide.png', 2400, 1200);
        $res = $this->actingAs($admin)->postJson('/api/cms/media/upload', [
            'image' => $largePng,
        ]);

        $res->assertOk()
            ->assertJson([
                'success' => true,
                'type' => 'image',
            ]);

        $url = (string) $res->json('url');
        $expectedPrefix = '/storage/uploads/' . now()->format('Y/m') . '/';
        $this->assertStringStartsWith($expectedPrefix, $url);
        $this->assertStringEndsWith('.webp', $url);

        $relativePath = ltrim(substr($url, strlen('/storage/')), '/');
        Storage::disk('public')->assertExists($relativePath);

        if (function_exists('getimagesizefromstring')) {
            $bytes = Storage::disk('public')->get($relativePath);
            $info = getimagesizefromstring($bytes);
            $this->assertIsArray($info);
            $this->assertSame(1600, $info[0]);
            $this->assertSame(800, $info[1]);
        }
    }

    public function test_replacing_or_deleting_model_cleans_up_unreferenced_local_upload_only(): void
    {
        Storage::fake('public');

        $sharedPath = 'uploads/' . now()->format('Y/m') . '/shared_' . uniqid() . '.webp';
        $replacedPath = 'uploads/' . now()->format('Y/m') . '/old_' . uniqid() . '.webp';
        $newPath = 'uploads/' . now()->format('Y/m') . '/new_' . uniqid() . '.webp';

        Storage::disk('public')->put($sharedPath, 'shared-bytes');
        Storage::disk('public')->put($replacedPath, 'old-bytes');
        Storage::disk('public')->put($newPath, 'new-bytes');

        $slug = 'media-cleanup-' . uniqid();
        $article = Article::create([
            'slug' => $slug,
            'title' => 'Artikel Uji Pembersihan Media',
            'category' => 'politik',
            'subcategory' => 'sorotan',
            'published_at' => now(),
            'summary' => 'Ringkasan',
            'body' => '<p>Body awal</p>',
            'image_url' => '/storage/' . $replacedPath,
            'status' => 'terbit',
        ]);

        // Ganti gambar artikel: file lama harus terhapus, file baru tetap ada
        $article->update([
            'image_url' => '/storage/' . $newPath,
        ]);

        Storage::disk('public')->assertMissing($replacedPath);
        Storage::disk('public')->assertExists($newPath);

        // Buat artikel & surat pembaca yang berbagi file sama
        $article->update(['image_url' => '/storage/' . $sharedPath]);
        Storage::disk('public')->assertMissing($newPath);

        $letter = Letter::create([
            'sender_name' => 'Pengirim Uji',
            'sender_email' => 'pengirim-uji@example.test',
            'title' => 'Surat Pembaca Berbagi Gambar',
            'slug' => 'letter-' . $slug,
            'category' => 'opini',
            'subcategory' => 'politik',
            'image_url' => '/storage/' . $sharedPath,
            'body' => 'Isi surat uji',
            'moderation_status' => 'disetujui',
            'status' => 'terbit',
        ]);

        // Menghapus letter tidak boleh menghapus sharedPath karena masih dipakai Article
        $letter->delete();
        Storage::disk('public')->assertExists($sharedPath);

        // Setelah Article juga dihapus, sharedPath tidak lagi direferensikan → harus terhapus
        $article->delete();
        Storage::disk('public')->assertMissing($sharedPath);
    }

    public function test_orphan_cleanup_command_preserves_embedded_and_recent_files_and_deletes_stale_orphans(): void
    {
        Storage::fake('public');

        $embeddedPath = 'uploads/' . now()->format('Y/m') . '/embedded_' . uniqid() . '.webp';
        $tokohPath = 'uploads/' . now()->format('Y/m') . '/tokoh_' . uniqid() . '.webp';
        $staleOrphanPath = 'uploads/' . now()->format('Y/m') . '/orphan_' . uniqid() . '.webp';

        Storage::disk('public')->put($embeddedPath, 'embedded-bytes');
        Storage::disk('public')->put($tokohPath, 'tokoh-bytes');
        Storage::disk('public')->put($staleOrphanPath, 'orphan-bytes');

        Article::create([
            'slug' => 'artikel-embedded-' . uniqid(),
            'title' => 'Artikel dengan Gambar Inline',
            'category' => 'hukum',
            'subcategory' => 'regulasi',
            'published_at' => now(),
            'summary' => 'Ringkasan',
            'body' => '<p>Konten <img src="/storage/' . $embeddedPath . '" alt="inline"></p>',
            'status' => 'terbit',
        ]);

        Tokoh::create([
            'slug' => 'tokoh-media-' . uniqid(),
            'name' => 'Tokoh Media Uji',
            'position' => 'Pengamat Kebijakan Publik',
            'role_category' => 'politisi',
            'role_categories' => ['politisi'],
            'summary_analysis' => 'Ringkasan analisis tokoh uji.',
            'influence_score' => 75,
            'stats' => [['label' => 'Metrik', 'value' => 10]],
            'skor_value' => 80,
            'skor_period' => 'Pekan 42',
            'skor_explanation' => 'Penjelasan skor uji',
            'matrix_columns' => ['Inisiasi'],
            'matrix_rows' => [['kebijakan' => 'UU Uji', 'tahap' => 'Draft', 'involvement' => [true]]],
            'related_articles' => [],
            'calendar_year' => 2026,
            'calendar_month' => 12,
            'calendar_events' => [],
            'photo_url' => '/storage/' . $tokohPath,
            'status' => 'terbit',
        ]);

        // Dengan min-age-minutes=60, orphan yang baru saja dibuat harus dilewati
        $this->artisan('isf:cleanup-orphan-uploads', ['--min-age-minutes' => 60])
            ->assertExitCode(0);
        Storage::disk('public')->assertExists($staleOrphanPath);

        // Dry run dengan min-age-minutes=0 tidak menghapus file apa pun
        $this->artisan('isf:cleanup-orphan-uploads', ['--dry-run' => true, '--min-age-minutes' => 0])
            ->assertExitCode(0);
        Storage::disk('public')->assertExists($staleOrphanPath);

        // Eksekusi cleanup dengan min-age-minutes=0: orphan terhapus, embedded & tokoh tetap aman
        $this->artisan('isf:cleanup-orphan-uploads', ['--min-age-minutes' => 0])
            ->assertExitCode(0);

        Storage::disk('public')->assertExists($embeddedPath);
        Storage::disk('public')->assertExists($tokohPath);
        Storage::disk('public')->assertMissing($staleOrphanPath);
    }
}
