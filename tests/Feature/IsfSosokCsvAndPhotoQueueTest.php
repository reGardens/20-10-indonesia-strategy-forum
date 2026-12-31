<?php

namespace Tests\Feature;

use App\Models\Isf\Tokoh;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class IsfSosokCsvAndPhotoQueueTest extends TestCase
{
    use DatabaseTransactions;

    private function createTokohEditor(array $features = ['tokoh']): User
    {
        return User::create([
            'name' => 'Editor Sosok CSV',
            'email' => 'editor-sosok-' . uniqid() . '@example.test',
            'password' => Hash::make('secret123'),
            'allowed_features' => $features,
        ]);
    }

    private function createTokoh(array $overrides = []): Tokoh
    {
        return Tokoh::create(array_merge([
            'slug' => 'tokoh-uji-' . uniqid(),
            'name' => 'Tokoh Uji',
            'position' => 'Analis',
            'role_category' => 'akademisi-pakar',
            'role_categories' => ['akademisi-pakar'],
            'stats' => [],
            'skor_value' => 75,
            'skor_period' => 'Pekan Ini',
            'skor_explanation' => '-',
            'matrix_columns' => [],
            'matrix_rows' => [],
            'related_articles' => [],
            'calendar_year' => (int) date('Y'),
            'calendar_month' => (int) date('n'),
            'calendar_events' => [],
            'status' => 'draf',
        ], $overrides));
    }

    public function test_slug_normalizer_strips_titles_and_handles_collisions(): void
    {
        $this->assertSame(
            'andi-amran-sulaiman',
            Tokoh::normalizePersonSlug('Dr. Ir. H. Andi Amran Sulaiman, M.P.')
        );
        $this->assertSame(
            'muhammad-tito-karnavian',
            Tokoh::normalizePersonSlug('Jenderal Pol. (Purn.) Prof. Drs. H. Muhammad Tito Karnavian, M.A., Ph.D.')
        );
        $this->assertSame(
            'ova-emilia',
            Tokoh::normalizePersonSlug('Prof. dr. Ova Emilia, M.Med.Ed., Sp.OG(K)., Ph.D.')
        );
        $this->assertSame(
            'mohammad-mahfud-md',
            Tokoh::normalizePersonSlug('Prof. Dr. H. Mohammad Mahfud MD, S.H., S.U., M.IP.')
        );
        $this->assertSame(
            'faisal-basri',
            Tokoh::normalizePersonSlug('Faisal Basri (arsip/legasi)')
        );

        $existingSlug = 'tokoh-tabrakan-' . uniqid();
        $this->createTokoh([
            'slug' => $existingSlug,
            'name' => 'Budi Santoso',
            'position' => 'Analis',
            'role_category' => 'akademisi-pakar',
            'role_categories' => ['akademisi-pakar'],
            'status' => 'draf',
        ]);

        $res = Tokoh::uniqueSlugFromName($existingSlug);
        $this->assertTrue($res['collided']);
        $this->assertSame("{$existingSlug}-2", $res['slug']);
    }

    public function test_export_csv_returns_12_column_schema_and_template(): void
    {
        $editor = $this->createTokohEditor();

        $slug = 'tokoh-export-' . uniqid();
        $this->createTokoh([
            'slug' => $slug,
            'name' => 'Dr. Siti Aminah, S.H., M.H.',
            'position' => 'Hakim Konstitusi',
            'role_category' => 'hukum-yudikatif',
            'role_categories' => ['hukum-yudikatif', 'akademisi-pakar'],
            'issues' => ['hukum', 'politik'],
            'summary_analysis' => 'Pakar hukum tata negara dan konstitusi.',
            'bio' => 'Biografi ringkas tokoh.',
            'catatan_validasi' => 'Sudah diverifikasi SK.',
            'status' => 'terbit',
            'is_featured' => false,
            'show_in_politik' => false,
        ]);

        // Guest & wrong ACL blocked
        $this->get('/api/cms/tokoh/export-csv')->assertStatus(302);
        $noAclUser = $this->createTokohEditor(['artikel']);
        $this->actingAs($noAclUser)->getJson('/api/cms/tokoh/export-csv')->assertForbidden();

        // Data export
        $res = $this->actingAs($editor)->get("/api/cms/tokoh/export-csv?q={$slug}");
        $res->assertOk();
        $this->assertStringContainsString('text/csv', (string) $res->headers->get('content-type'));

        $content = $res->getContent();
        $lines = preg_split('/\r\n|\n|\r/', trim($content));
        $this->assertSame('sep=,', $lines[0]);
        $this->assertGreaterThanOrEqual(3, count($lines));

        $headers = str_getcsv($lines[1], ',');
        $this->assertSame([
            'slug',
            'nama_lengkap_gelar',
            'primary_category',
            'secondary_tag',
            'jabatan_formal',
            'status_publikasi',
            'sosok_pekan_ini',
            'tampilkan_widget_politik',
            'isu_sektor',
            'profil_singkat',
            'biografi_singkat',
            'catatan_validasi',
        ], $headers);

        $row = str_getcsv($lines[2], ',');
        $this->assertSame($slug, $row[0]);
        $this->assertSame('Dr. Siti Aminah, S.H., M.H.', $row[1]);
        $this->assertSame('Hukum & Yudikatif', $row[2]);
        $this->assertSame('Akademisi & Pakar', $row[3]);
        $this->assertSame('Terbit', $row[5]);
        $this->assertStringContainsString('Hukum', $row[8]);
        $this->assertSame('Sudah diverifikasi SK.', $row[11]);

        // Template CSV export
        $tplRes = $this->actingAs($editor)->get('/api/cms/tokoh/export-csv?template=1');
        $tplRes->assertOk();
        $tplLines = preg_split('/\r\n|\n|\r/', trim($tplRes->getContent()));
        $this->assertSame('sep=,', $tplLines[0]);
        $this->assertCount(3, $tplLines);

        // Template XLSX export (dengan lebar kolom lebar & terformat)
        $xlsxRes = $this->actingAs($editor)->get('/api/cms/tokoh/export-csv?template=1&format=xlsx');
        $xlsxRes->assertOk();
        $this->assertStringContainsString(
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            (string) $xlsxRes->headers->get('content-type')
        );
        $tmpXlsx = tempnam(sys_get_temp_dir(), 'test_sosok_') . '.xlsx';
        file_put_contents($tmpXlsx, $xlsxRes->getContent());
        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($tmpXlsx) === true);
        $sheetXml = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
        $workbookXml = (string) $zip->getFromName('xl/workbook.xml');
        $zip->close();
        $this->assertStringContainsString('width="56"', $sheetXml);
        $this->assertStringContainsString('catatan_validasi', $sheetXml);
        $this->assertStringContainsString('sri-mulyani-indrawati', $sheetXml);
        $this->assertStringContainsString('template_sosok_master', $workbookXml);

        // Upload kembali file .xlsx template tanpa menambah data: baris contoh Sri Mulyani otomatis diabaikan
        $xlsxUpload = new UploadedFile($tmpXlsx, 'template-sosok-master.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
        $xlsxPreview = $this->actingAs($editor)->postJson('/api/cms/tokoh/import-csv/preview', [
            'file' => $xlsxUpload,
        ]);
        $xlsxPreview->assertOk()
            ->assertJsonPath('valid', false)
            ->assertJsonPath('summary.total', 0);
        $this->assertNull(Tokoh::where('slug', 'sri-mulyani-indrawati')->first());
        @unlink($tmpXlsx);

        // Uji edit/hapus baris langsung via JSON payload rows (setelah preview popup mengedit & memperbaiki baris error)
        $rowsPreview = $this->actingAs($editor)->postJson('/api/cms/tokoh/import-csv/preview', [
            'rows' => [
                [
                    'row_number' => 2,
                    'slug' => 'sri-mulyani-indrawati',
                    'nama_lengkap_gelar' => 'Dr. Sri Mulyani Indrawati, S.E., M.Sc., Ph.D.',
                    'primary_category' => 'Eksekutif & Birokrat',
                    'secondary_tag' => 'Ekonom & Pelaku Usaha',
                    'jabatan_formal' => 'Tokoh Fiskal & Kebijakan Ekonomi',
                    'status_publikasi' => 'Draf',
                    'sosok_pekan_ini' => 'Tidak',
                    'tampilkan_widget_politik' => 'Tidak',
                    'isu_sektor' => 'Ekonomi|Kebijakan Publik|Politik',
                    'profil_singkat' => 'Ekonom dan teknokrat kebijakan fiskal.',
                    'biografi_singkat' => 'Draf awal.',
                    'catatan_validasi' => 'Cek SK.',
                ],
            ],
        ]);
        $rowsPreview->assertOk()
            ->assertJsonPath('valid', true)
            ->assertJsonPath('summary.total', 1)
            ->assertJsonPath('rows.0.slug', 'sri-mulyani-indrawati');

        $rowsExec = $this->actingAs($editor)->postJson('/api/cms/tokoh/import-csv', [
            'rows' => $rowsPreview->json('rows'),
        ]);
        $rowsExec->assertOk()->assertJsonPath('created', 1);
        $this->assertNotNull(Tokoh::where('slug', 'sri-mulyani-indrawati')->first());
    }

    public function test_dry_run_preview_detects_validation_errors_without_writing_to_db(): void
    {
        $editor = $this->createTokohEditor();

        $csv = implode("\n", [
            'slug,nama_lengkap_gelar,primary_category,secondary_tag,jabatan_formal,status_publikasi,sosok_pekan_ini,tampilkan_widget_politik,isu_sektor,profil_singkat,biografi_singkat,catatan_validasi',
            // Valid row
            'uji-valid-1,Dr. Uji Valid Satu,"Eksekutif & Birokrat",-,Menteri Uji,Draf,Tidak,Tidak,Politik|Hukum,"Profil singkat yang valid.",Biografi,Catatan 1',
            // Invalid primary_category (case mismatch) & invalid secondary_tag (Issue name instead of taxonomy)
            'uji-error-1,Dr. Uji Error Satu,"eksekutif & birokrat","Digital & Teknologi",Pejabat,Draf,Tidak,Tidak,Politik|Hukum|Ekonomi|Sosial,"Profil singkat.",Biografi,Catatan 2',
        ]);

        $file = UploadedFile::fake()->createWithContent('sosok_master.csv', $csv);

        $previewRes = $this->actingAs($editor)->postJson('/api/cms/tokoh/import-csv/preview', [
            'file' => $file,
        ]);

        $previewRes->assertOk()
            ->assertJsonPath('valid', false)
            ->assertJsonPath('summary.total', 2)
            ->assertJsonPath('summary.create', 1)
            ->assertJsonPath('summary.errors', 1);

        $this->assertNull(Tokoh::where('slug', 'uji-valid-1')->first());

        // Attempting import execute with errors must return 422 and keep DB untouched
        $execRes = $this->actingAs($editor)->postJson('/api/cms/tokoh/import-csv', [
            'file' => UploadedFile::fake()->createWithContent('sosok_master.csv', $csv),
        ]);
        $execRes->assertStatus(422);
        $this->assertNull(Tokoh::where('slug', 'uji-valid-1')->first());
    }

    public function test_bulk_import_upserts_by_slug_and_preserves_existing_photo_and_nested_data(): void
    {
        $editor = $this->createTokohEditor();

        $existingSlug = 'tokoh-upsert-' . uniqid();
        $existing = $this->createTokoh([
            'slug' => $existingSlug,
            'name' => 'Nama Lama',
            'position' => 'Jabatan Lama',
            'role_category' => 'legislatif-politisi',
            'role_categories' => ['legislatif-politisi'],
            'photo_url' => '/storage/isf/tokoh/existing-photo.webp',
            'photo_alt' => 'Foto Eksisting',
            'photo_focal' => ['x' => 50, 'y' => 15],
            'career_timeline' => [['year' => '2020 - Sekarang', 'title' => 'Jabatan Penting']],
            'education' => [['degree' => 'S.H.', 'institution' => 'UI', 'year' => '2000']],
            'matrix_columns' => ['Inisiasi', 'Implementasi'],
            'matrix_rows' => [['kebijakan' => 'UU A', 'tahap' => 'Sah', 'involvement' => [true, false]]],
            'status' => 'terbit',
        ]);

        $newSlug = 'tokoh-baru-' . uniqid();

        $csv = implode("\n", [
            'slug,nama_lengkap_gelar,primary_category,secondary_tag,jabatan_formal,status_publikasi,sosok_pekan_ini,tampilkan_widget_politik,isu_sektor,profil_singkat,biografi_singkat,catatan_validasi',
            "{$existingSlug},\"Prof. Nama Diperbarui, S.H.\",\"Hukum & Yudikatif\",\"Akademisi & Pakar\",Ketua Lembaga Baru,Terbit,Tidak,Tidak,Hukum|Kebijakan Publik,\"Ringkasan terbaru yang netral.\",Biografi baru,Catatan verifikasi baru",
            "{$newSlug},\"Sri Uji Baru, S.E.\",\"Ekonom & Pelaku Usaha\",-,Ekonom Nasional,,Tidak,Tidak,Ekonomi|Energi & SDA,\"Ekonom senior fokus pada fiskal.\",Draf biografi,Perlu foto",
        ]);

        $res = $this->actingAs($editor)->postJson('/api/cms/tokoh/import-csv', [
            'file' => UploadedFile::fake()->createWithContent('sosok_master.csv', $csv),
        ]);

        $res->assertOk()
            ->assertJsonPath('executed', true)
            ->assertJsonPath('created', 1)
            ->assertJsonPath('updated', 1);

        $existingFresh = $existing->fresh();
        $this->assertSame('Prof. Nama Diperbarui, S.H.', $existingFresh->name);
        $this->assertSame('hukum-yudikatif', $existingFresh->role_category);
        $this->assertSame('/storage/isf/tokoh/existing-photo.webp', $existingFresh->photo_url);
        $this->assertNotEmpty($existingFresh->career_timeline);
        $this->assertNotEmpty($existingFresh->education);
        $this->assertNotEmpty($existingFresh->matrix_rows);
        $this->assertSame('Catatan verifikasi baru', $existingFresh->catatan_validasi);

        $createdTokoh = Tokoh::where('slug', $newSlug)->first();
        $this->assertNotNull($createdTokoh);
        $this->assertSame('draf', $createdTokoh->status); // Default when status_publikasi blank
        $this->assertNull($createdTokoh->photo_url);
        $this->assertSame('Perlu foto', $createdTokoh->catatan_validasi);
    }

    public function test_photo_queue_filters_belum_ada_foto_and_perlu_review(): void
    {
        $editor = $this->createTokohEditor();

        $missingPhoto = $this->createTokoh([
            'slug' => 'queue-no-photo-' . uniqid(),
            'name' => 'Tokoh Tanpa Foto',
            'position' => 'Direktur',
            'role_category' => 'akademisi-pakar',
            'role_categories' => ['akademisi-pakar'],
            'photo_url' => null,
            'status' => 'draf',
        ]);

        $needsReview = $this->createTokoh([
            'slug' => 'queue-review-' . uniqid(),
            'name' => 'Tokoh Perlu Review',
            'position' => 'Ketua',
            'role_category' => 'legislatif-politisi',
            'role_categories' => ['legislatif-politisi'],
            'photo_url' => '/storage/isf/tokoh/review.webp',
            'photo_alt' => 'Review',
            'status' => 'draf',
        ]);

        $published = $this->createTokoh([
            'slug' => 'queue-terbit-' . uniqid(),
            'name' => 'Tokoh Sudah Terbit',
            'position' => 'Menteri',
            'role_category' => 'eksekutif-birokrat',
            'role_categories' => ['eksekutif-birokrat'],
            'photo_url' => '/storage/isf/tokoh/terbit.webp',
            'photo_alt' => 'Terbit',
            'status' => 'terbit',
        ]);

        $resMissing = $this->actingAs($editor)->getJson('/api/cms/tokoh?photo_queue=belum_ada_foto');
        $resMissing->assertOk()
            ->assertJsonFragment(['slug' => $missingPhoto->slug])
            ->assertJsonMissing(['slug' => $needsReview->slug])
            ->assertJsonMissing(['slug' => $published->slug]);

        $resReview = $this->actingAs($editor)->getJson('/api/cms/tokoh?photo_queue=perlu_review');
        $resReview->assertOk()
            ->assertJsonFragment(['slug' => $needsReview->slug])
            ->assertJsonMissing(['slug' => $missingPhoto->slug])
            ->assertJsonMissing(['slug' => $published->slug]);
    }

    public function test_sosok_pekan_ini_allows_maximum_two_selections_and_syncs_beranda(): void
    {
        $editor = $this->createTokohEditor();

        // Reset existing featured flags
        Tokoh::query()->update(['is_featured' => false, 'is_influential_weekly' => false]);

        $t1 = $this->createTokoh(['slug' => 'pekan-1-' . uniqid(), 'name' => 'Sosok Pekan Satu', 'status' => 'terbit']);
        $t2 = $this->createTokoh(['slug' => 'pekan-2-' . uniqid(), 'name' => 'Sosok Pekan Dua', 'status' => 'terbit']);
        $t3 = $this->createTokoh(['slug' => 'pekan-3-' . uniqid(), 'name' => 'Sosok Pekan Tiga', 'status' => 'terbit']);

        $this->actingAs($editor)->postJson("/api/cms/tokoh/{$t1->id}/set-featured")
            ->assertOk()
            ->assertJsonPath('featured_count', 1);

        $this->actingAs($editor)->postJson("/api/cms/tokoh/{$t2->id}/set-featured")
            ->assertOk()
            ->assertJsonPath('featured_count', 2);

        // Ke-3 ditolak karena maks 2
        $this->actingAs($editor)->postJson("/api/cms/tokoh/{$t3->id}/set-featured")
            ->assertStatus(422);

        // Beranda Direktori Sosok mengembalikan tokoh terbit dengan tautan ke Detail Tokoh (/sosok/{slug}) dan badge kategori
        $beranda = $this->getJson('/api/isf/beranda');
        $beranda->assertOk();
        $pekanIniItems = $beranda->json('pekanIni.items');
        $this->assertGreaterThanOrEqual(2, count($pekanIniItems));
        $this->assertLessThanOrEqual(12, count($pekanIniItems));
        foreach ($pekanIniItems as $item) {
            $this->assertStringStartsWith('/sosok/', (string) ($item['to'] ?? ''));
            $this->assertArrayHasKey('categoryLabel', $item);
            $this->assertArrayHasKey('position', $item);
        }

        // Toggle OFF salah satu lalu pilih ke-3
        $this->actingAs($editor)->postJson("/api/cms/tokoh/{$t1->id}/set-featured")
            ->assertOk()
            ->assertJsonPath('featured_count', 1);
        $this->actingAs($editor)->postJson("/api/cms/tokoh/{$t3->id}/set-featured")
            ->assertOk()
            ->assertJsonPath('featured_count', 2);
    }
}
