<?php

namespace App\Http\Controllers\Cms;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Renders the ISF CMS Inertia page shells. The pages read and write their
 * data through the CMS JSON API (/api/cms/*), so no data props are passed
 * except the record id on edit pages.
 */
class IsfPageController extends Controller
{
    /**
     * URL segment => Inertia page folder under Pages/Cms/Isf/.
     */
    private const MODULES = [
        'banner' => 'Banner',
        'artikel' => 'Artikel',
        'infografik' => 'Infografik',
        'tokoh' => 'Tokoh',
        'kategori-sosok' => 'KategoriLembaga',
        'kategori-lembaga' => 'KategoriLembaga',
        'isu-sosok' => 'IsuSosok',
        'kebijakan-sosok' => 'KebijakanSosok',
        'data-grafik' => 'DataGrafik',
        'alert' => 'Alert',
        'email-briefing' => 'EmailBriefing',
        'media-sorotan' => 'MediaSorotan',
        'hot-news' => 'HotNews',
        'iklan' => 'Iklan',
        'kategori' => 'Kategori',
        'kursi-parlemen' => 'KursiParlemen',
        'glosarium-hukum' => 'GlosariumHukum',
        'istilah-hukum' => 'IstilahHukum',
        'timeline-kasus' => 'TimelineKasus',
        'policy-brief' => 'PolicyBrief',
        'kategori-sektor' => 'KategoriSektor',
        'database-peraturan' => 'DatabasePeraturan',
        'monitoring-kebijakan' => 'MonitoringKebijakan',
        'reader-poll' => 'ReaderPoll',
        'kutipan-publik' => 'PublicQuote',
        'surat-pembaca' => 'Letter',
        'survei' => 'Survey',
        'tags' => 'Tags',
        'qris' => 'Qris',
        'simpan-suka' => 'SimpanSuka',
        'laporan-member' => 'MemberReport',
        'aktifitas' => 'Activity',
        'test-notifikasi' => 'TestNotifikasi',
        'footer' => 'Footer',
    ];

    public function index(Request $request): Response
    {
        return Inertia::render('Cms/Isf/'.$this->folder($request).'/Index');
    }

    public function create(Request $request): Response
    {
        return Inertia::render('Cms/Isf/'.$this->folder($request).'/Form', ['id' => null]);
    }

    public function edit(Request $request, string $id): Response|\Illuminate\Http\RedirectResponse
    {
        abort_unless(ctype_digit($id), 404);

        $module = $this->folder($request);
        $user = $request->user();
        if ($module === 'Artikel' && $user && $user->hasRole('member') && ! $user->hasAnyRole(['admin', 'editor', 'super-admin'])) {
            return redirect('/cms/artikel/' . $id);
        }

        return Inertia::render('Cms/Isf/'.$module.'/Form', ['id' => (int) $id]);
    }

    public function show(Request $request, string $id): Response
    {
        abort_unless(ctype_digit($id), 404);

        return Inertia::render('Cms/Isf/'.$this->folder($request).'/Detail', ['id' => (int) $id]);
    }

    public function settings(): Response
    {
        return Inertia::render('Cms/Isf/RunningText/Index');
    }

    public function runningText(): Response
    {
        return Inertia::render('Cms/Isf/RunningText/Index');
    }

    public function mediaSorotan(): Response
    {
        return Inertia::render('Cms/Isf/MediaSorotan/Index');
    }

    public function surveyThreshold(): Response
    {
        return Inertia::render('Cms/Isf/Survey/Threshold');
    }

    public function footer(?string $section = null): Response
    {
        $allowedSections = [
            'tentang-isf',
            'dewan-pakar',
            'event',
            'policy-brief',
            'syarat-ketentuan',
            'privacy-policy',
            'kebijakan-privasi',
            'pedoman-media-siber',
            'cookie-policy',
            'kebijakan-cookie',
            'contact-us',
            'hak-cipta',
        ];
        $resolved = $section ? strtolower(trim($section)) : 'tentang-isf';
        abort_unless(in_array($resolved, $allowedSections, true), 404);
        if ($resolved === 'kebijakan-privasi') {
            $resolved = 'privacy-policy';
        } elseif ($resolved === 'kebijakan-cookie') {
            $resolved = 'cookie-policy';
        }

        return Inertia::render('Cms/Isf/Footer/Index', [
            'section' => $resolved,
        ]);
    }

    /**
     * The module comes from the route default "module" (see routes/web.php).
     */
    private function folder(Request $request): string
    {
        $module = (string) $request->route('module');
        abort_unless(isset(self::MODULES[$module]), 404);

        return self::MODULES[$module];
    }
}
