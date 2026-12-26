<?php

namespace App\Http\Controllers\Api\Isf\Cms;

use App\Http\Controllers\Controller;
use App\Models\Isf\Setting;
use App\Services\Isf\IsfCacheService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * CMS API — Pengaturan Footer Dinamis (Issue #99).
 * Mengelola informasi kontak, halaman editorial & legalitas footer,
 * serta tautan navigasi footer ISF.
 */
class FooterSettingController extends Controller
{
    /**
     * Daftar kunci naskah dokumen halaman footer yang dikelola melalui submenu CMS Footer.
     *
     * @var list<string>
     */
    public const CONTENT_FIELDS = [
        'tentang_isf',
        'dewan_pakar',
        'event',
        'policy_brief',
        'terms_conditions',
        'privacy_policy',
        'pedoman_media_siber',
        'cookie_policy',
    ];

    /**
     * Struktur data default footer jika belum pernah disimpan di isf_settings.
     */
    public static function defaultFooter(): array
    {
        return [
            'about_us' => 'Indonesia Strategy Forum (ISF) adalah kanal referensi independen untuk para pembuat kebijakan, eksekutif puncak korporasi, akademisi, dan profesional hukum yang membentuk arah pembangunan Indonesia.',
            'tentang_isf' => '<h2>Visi &amp; Misi ISF</h2><p><strong>Indonesia Strategy Forum (ISF)</strong> adalah kanal referensi independen untuk para pembuat kebijakan, eksekutif puncak korporasi, akademisi, dan profesional hukum yang membentuk arah pembangunan Indonesia.</p><h2>Fokus Kajian Strategis</h2><p>Kajian ISF berfokus pada empat pilar utama: Dinamika Politik &amp; Parlemen, Hukum &amp; Regulasi, Kebijakan Publik &amp; Fiskal, serta Survei &amp; Opini Pakar Terkurasi.</p>',
            'dewan_pakar' => '<h2>Peran Dewan Pakar ISF</h2><p><strong>Dewan Pakar Indonesia Strategy Forum (ISF)</strong> terdiri atas akademisi senior, praktisi hukum tata negara, ekonom, dan mantan pengambil kebijakan yang memberikan telaah mendalam serta menjaga standar integritas riset ISF.</p><h2>Bidang Kepakaran</h2><ul><li>Hukum Tata Negara, Regulasi Korporasi, dan Reformasi Peradilan</li><li>Ekonomi Makro, Kebijakan Fiskal, dan Daya Saing Industri</li><li>Tata Kelola Politik Nasional, Parlemen, dan Kepemiluan</li></ul>',
            'event' => '<h2>Agenda Forum &amp; Diskusi Publik</h2><p><strong>Indonesia Strategy Forum (ISF)</strong> secara berkala menyelenggarakan forum diskusi kebijakan, bedah regulasi nasional, seminar eksekutif, serta dialog lintas pemangku kepentingan.</p><h2>Partisipasi &amp; Kemitraan Acara</h2><p>Informasi jadwal lengkap, pendaftaran peserta, maupun undangan pembicara dapat dikonfirmasikan melalui sekretariat redaksi ISF melalui saluran Contact Us.</p>',
            'policy_brief' => '<h2>Tentang Policy Brief ISF</h2><p><strong>Policy Brief Indonesia Strategy Forum (ISF)</strong> merupakan ringkasan eksekutif berbasis bukti yang dirancang untuk mendukung perumusan kebijakan pemerintah, parlemen, dan pimpinan industri secara cepat dan akurat.</p><h2>Ruang Lingkup Rekomendasi</h2><p>Setiap dokumen menyajikan identifikasi persoalan regulasi, proyeksi dampak implementasi, serta opsi rekomendasi kebijakan jangka pendek maupun menengah.</p>',
            'contact_email' => 'kontak@indonesiastrategyforum.com',
            'contact_phone' => '+62 812-3456-7890',
            'whatsapp_label' => 'Contact Us',
            'whatsapp_message' => 'Halo Tim Indonesia Strategy Forum (ISF), saya ingin menghubungi redaksi / berkonsultasi.',
            'contact_address' => 'Jakarta, Indonesia',
            'terms_conditions' => '<h2>1. Ketentuan Umum</h2><p>Selamat datang di <strong>Indonesia Strategy Forum (ISF)</strong>. Dengan mengakses dan menggunakan portal ini, Anda menyatakan setuju untuk terikat pada Syarat dan Ketentuan penggunaan yang berlaku.</p><h2>2. Hak Kekayaan Intelektual</h2><p>Seluruh materi publikasi, analisis kebijakan, infografik, basis data peraturan, dan dokumentasi di situs ini dilindungi hak cipta. Pengutipan materi untuk kepentingan akademis dan non-komersial wajib menyertakan atribusi sumber resmi ISF.</p><h2>3. Penafian Tanggung Jawab</h2><p>Informasi dan analisis yang disajikan bertujuan sebagai referensi strategis dan edukasi publik, serta bukan merupakan nasihat hukum atau investasi resmi.</p>',
            'privacy_policy' => '<h2>1. Kebijakan Privasi ISF</h2><p><strong>Indonesia Strategy Forum (ISF)</strong> berkomitmen penuh menjaga kerahasiaan dan keamanan data pribadi seluruh pembaca, anggota portal, dan mitra institusi.</p><h2>2. Data yang Dikumpulkan</h2><p>Kami hanya mengumpulkan data yang diberikan secara sadar oleh pengguna, seperti nama, kontak surat elektronik (email), instansi, dan sektor kerja saat melakukan registrasi akun anggota atau berlangganan buletin.</p><h2>3. Penggunaan &amp; Keamanan Informasi</h2><p>Data yang dihimpun digunakan semata-mata untuk kebutuhan autentikasi layanan, pengiriman briefing kebijakan berkala, dan peningkatan kualitas konten analitik. Kami tidak memperjualbelikan data pribadi kepada pihak ketiga.</p>',
            'pedoman_media_siber' => '<h2>1. Ruang Lingkup</h2><p>Media Siber adalah segala bentuk media yang menggunakan wahana internet dan melaksanakan kegiatan jurnalistik, serta memenuhi persyaratan Undang-Undang Pers dan Standar Perusahaan Pers yang ditetapkan Dewan Pers.</p><h2>2. Verifikasi dan Keberimbangan Berita</h2><p>Pada prinsipnya setiap artikel, rilis data, dan analisis kebijakan di portal ISF harus melalui proses verifikasi fakta primer dengan mengedepankan asas praduga tak bersalah dan perimbangan sumber.</p><h2>3. Ralat, Koreksi, dan Hak Jawab</h2><p>Ralat, koreksi, dan hak jawab mengacu pada Undang-Undang Pers. Redaksi ISF menautkan ralat atau hak jawab pada artikel yang bersangkutan disertai keterangan waktu pembaruan yang transparan.</p>',
            'cookie_policy' => '<h2>1. Apa itu Cookie?</h2><p>Cookie adalah berkas teks kecil yang disimpan pada peramban (browser) perangkat Anda saat mengunjungi portal <strong>Indonesia Strategy Forum (ISF)</strong> untuk menyimpan preferensi dan sesi autentikasi.</p><h2>2. Penggunaan Cookie di ISF</h2><p>ISF menggunakan cookie esensial yang diperlukan untuk memastikan fungsi keamanan login anggota, mengingat preferensi tampilan visual, serta menjaga performa layanan portal.</p><h2>3. Mengelola Cookie</h2><p>Anda dapat mengontrol atau menonaktifkan penggunaan cookie melalui pengaturan peramban masing-masing. Menonaktifkan cookie tertentu dapat memengaruhi kelancaran navigasi pada portal anggota.</p>',
            'nav_links' => [
                ['label' => 'Tentang ISF', 'url' => '/tentang-isf', 'is_external' => false],
                ['label' => 'Dewan Pakar', 'url' => '/dewan-pakar', 'is_external' => false],
                ['label' => 'Event', 'url' => '/event', 'is_external' => false],
                ['label' => 'Policy Brief', 'url' => '/policy-brief', 'is_external' => false],
            ],
            'legal_links' => [
                ['label' => 'Syarat & Ketentuan', 'url' => '/syarat-ketentuan', 'is_external' => false],
                ['label' => 'Kebijakan Privasi', 'url' => '/kebijakan-privasi', 'is_external' => false],
                ['label' => 'Kebijakan Cookie', 'url' => '/kebijakan-cookie', 'is_external' => false],
                ['label' => 'Pedoman Pemberitaan Media Siber', 'url' => '/pedoman-media-siber', 'is_external' => false],
            ],
            'social_links' => [
                ['platform' => 'twitter', 'label' => 'X (Twitter)', 'url' => 'https://twitter.com/isf_forum'],
                ['platform' => 'linkedin', 'label' => 'LinkedIn', 'url' => 'https://linkedin.com/company/indonesia-strategy-forum'],
                ['platform' => 'youtube', 'label' => 'YouTube', 'url' => 'https://youtube.com/@indonesiastrategyforum'],
                ['platform' => 'instagram', 'label' => 'Instagram', 'url' => 'https://instagram.com/indonesiastrategyforum'],
            ],
            'copyright' => '© ' . date('Y') . ' Indonesia Strategy Forum. Hak cipta dilindungi.',
            'disclaimer' => 'Seluruh analisis, opini, dan data yang disajikan di Indonesia Strategy Forum (ISF) bertujuan untuk referensi strategis dan edukasi publik, bukan merupakan nasihat investasi atau hukum resmi.',
        ];
    }

    /**
     * Gabungkan data tersimpan dengan struktur default footer terbaru tanpa menghilangkan kustomisasi CMS.
     */
    public static function resolveMerged(?array $stored = null): array
    {
        $default = self::defaultFooter();
        $footer = is_array($stored) ? $stored : Setting::get('footer', $default);
        $merged = array_merge($default, $footer);

        foreach (self::CONTENT_FIELDS as $field) {
            if (! isset($merged[$field]) || trim((string) $merged[$field]) === '') {
                if ($field === 'tentang_isf' && ! empty($footer['about_us'])) {
                    $merged['tentang_isf'] = '<h2>Visi &amp; Misi ISF</h2><p>' . e((string) $footer['about_us']) . '</p>';
                } else {
                    $merged[$field] = $default[$field];
                }
            }
        }

        // Backfill link Policy Brief pada data footer legacy bawaan yang belum menyertakan /policy-brief.
        if (isset($footer['nav_links']) && is_array($footer['nav_links'])) {
            $urls = array_map(fn ($item) => strtolower(trim((string) ($item['url'] ?? ''))), $footer['nav_links']);
            $hasLegacyDefaultsOnly = in_array('/tentang-isf', $urls, true)
                && in_array('/dewan-pakar', $urls, true)
                && in_array('/event', $urls, true)
                && in_array('/kontak', $urls, true)
                && ! in_array('/policy-brief', $urls, true);
            if ($hasLegacyDefaultsOnly) {
                $merged['nav_links'] = $default['nav_links'];
            }
        }

        // Backfill legal_links bawaan Bahasa Inggris ke label dan rute Bahasa Indonesia (Brief Revisi Footer).
        if (isset($footer['legal_links']) && is_array($footer['legal_links'])) {
            $legalUrls = array_map(fn ($item) => strtolower(trim((string) ($item['url'] ?? ''))), $footer['legal_links']);
            if (in_array('/privacy-policy', $legalUrls, true) && in_array('/cookie-policy', $legalUrls, true)) {
                $merged['legal_links'] = $default['legal_links'];
            }
        }

        if (! isset($merged['copyright']) || trim((string) $merged['copyright']) === '') {
            $merged['copyright'] = $default['copyright'];
        }

        return $merged;
    }

    /**
     * Ambil data pengaturan footer (CMS).
     */
    public function show(): JsonResponse
    {
        return response()->json([
            'data' => self::resolveMerged(),
        ]);
    }

    /**
     * Simpan / perbarui pengaturan footer (CMS).
     */
    public function update(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'about_us' => 'nullable|string|max:2000',
            'tentang_isf' => 'nullable|string',
            'dewan_pakar' => 'nullable|string',
            'event' => 'nullable|string',
            'policy_brief' => 'nullable|string',
            'contact_email' => 'nullable|string|email|max:255',
            'contact_phone' => 'nullable|string|max:50',
            'whatsapp_label' => 'nullable|string|max:100',
            'whatsapp_message' => 'nullable|string|max:500',
            'contact_address' => 'nullable|string|max:255',
            'terms_conditions' => 'nullable|string',
            'privacy_policy' => 'nullable|string',
            'pedoman_media_siber' => 'nullable|string',
            'cookie_policy' => 'nullable|string',
            'nav_links' => 'nullable|array',
            'nav_links.*.label' => 'required|string|max:100',
            'nav_links.*.url' => 'required|string|max:255',
            'nav_links.*.is_external' => 'nullable|boolean',
            'legal_links' => 'nullable|array',
            'legal_links.*.label' => 'required|string|max:100',
            'legal_links.*.url' => 'required|string|max:255',
            'legal_links.*.is_external' => 'nullable|boolean',
            'social_links' => 'nullable|array',
            'social_links.*.platform' => 'required|string|max:50',
            'social_links.*.label' => 'required|string|max:100',
            'social_links.*.url' => 'required|string|max:255',
            'copyright' => 'nullable|string|max:255',
            'disclaimer' => 'nullable|string|max:1000',
        ]);

        $existing = Setting::get('footer', self::defaultFooter());
        $default = self::defaultFooter();

        $tentangIsf = array_key_exists('tentang_isf', $validated)
            ? ($validated['tentang_isf'] ?? '')
            : ($existing['tentang_isf'] ?? $default['tentang_isf']);

        $aboutUs = array_key_exists('about_us', $validated)
            ? ($validated['about_us'] ?? '')
            : ($existing['about_us'] ?? $default['about_us']);

        if (array_key_exists('tentang_isf', $validated) && ! array_key_exists('about_us', $validated)) {
            $plain = trim(preg_replace('/\s+/', ' ', strip_tags((string) $tentangIsf)));
            if ($plain !== '') {
                $aboutUs = Str::limit($plain, 300);
            }
        }

        $payload = [
            'about_us' => $aboutUs,
            'tentang_isf' => $tentangIsf,
            'dewan_pakar' => array_key_exists('dewan_pakar', $validated) ? ($validated['dewan_pakar'] ?? '') : ($existing['dewan_pakar'] ?? $default['dewan_pakar']),
            'event' => array_key_exists('event', $validated) ? ($validated['event'] ?? '') : ($existing['event'] ?? $default['event']),
            'policy_brief' => array_key_exists('policy_brief', $validated) ? ($validated['policy_brief'] ?? '') : ($existing['policy_brief'] ?? $default['policy_brief']),
            'contact_email' => array_key_exists('contact_email', $validated) ? ($validated['contact_email'] ?? '') : ($existing['contact_email'] ?? $default['contact_email']),
            'contact_phone' => array_key_exists('contact_phone', $validated) ? ($validated['contact_phone'] ?? '') : ($existing['contact_phone'] ?? $default['contact_phone']),
            'whatsapp_label' => array_key_exists('whatsapp_label', $validated) ? ($validated['whatsapp_label'] ?? $default['whatsapp_label']) : ($existing['whatsapp_label'] ?? $default['whatsapp_label']),
            'whatsapp_message' => array_key_exists('whatsapp_message', $validated) ? ($validated['whatsapp_message'] ?? '') : ($existing['whatsapp_message'] ?? $default['whatsapp_message']),
            'contact_address' => array_key_exists('contact_address', $validated) ? ($validated['contact_address'] ?? '') : ($existing['contact_address'] ?? $default['contact_address']),
            'terms_conditions' => array_key_exists('terms_conditions', $validated) ? ($validated['terms_conditions'] ?? '') : ($existing['terms_conditions'] ?? $default['terms_conditions']),
            'privacy_policy' => array_key_exists('privacy_policy', $validated) ? ($validated['privacy_policy'] ?? '') : ($existing['privacy_policy'] ?? $default['privacy_policy']),
            'pedoman_media_siber' => array_key_exists('pedoman_media_siber', $validated) ? ($validated['pedoman_media_siber'] ?? '') : ($existing['pedoman_media_siber'] ?? $default['pedoman_media_siber']),
            'cookie_policy' => array_key_exists('cookie_policy', $validated) ? ($validated['cookie_policy'] ?? '') : ($existing['cookie_policy'] ?? $default['cookie_policy']),
            'nav_links' => $validated['nav_links'] ?? ($existing['nav_links'] ?? $default['nav_links']),
            'legal_links' => $validated['legal_links'] ?? ($existing['legal_links'] ?? $default['legal_links']),
            'social_links' => $validated['social_links'] ?? ($existing['social_links'] ?? $default['social_links']),
            'copyright' => (array_key_exists('copyright', $validated) && trim((string) $validated['copyright']) !== '')
                ? trim((string) $validated['copyright'])
                : (trim((string) ($existing['copyright'] ?? '')) !== '' ? $existing['copyright'] : $default['copyright']),
            'disclaimer' => $validated['disclaimer'] ?? ($existing['disclaimer'] ?? $default['disclaimer']),
        ];

        Setting::put('footer', $payload);
        IsfCacheService::clearAll();

        return response()->json([
            'message' => 'Pengaturan footer berhasil disimpan.',
            'data' => $payload,
        ]);
    }
}
