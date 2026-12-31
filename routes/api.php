<?php

use App\Http\Controllers\Api\Isf\Cms\ActivityController;
use App\Http\Controllers\Api\Isf\Cms\AdController;
use App\Http\Controllers\Api\Isf\Cms\AlertController;
use App\Http\Controllers\Api\Isf\Cms\ArticleController;
use App\Http\Controllers\Api\Isf\Cms\BannerController;
use App\Http\Controllers\Api\Isf\Cms\BriefingController;
use App\Http\Controllers\Api\Isf\Cms\CaseTimelineController;
use App\Http\Controllers\Api\Isf\Cms\CategoryController;
use App\Http\Controllers\Api\Isf\Cms\ChartController;
use App\Http\Controllers\Api\Isf\Cms\DatabasePeraturanController;
use App\Http\Controllers\Api\Isf\Cms\FooterSettingController;
use App\Http\Controllers\Api\Isf\Cms\InfographicController;
use App\Http\Controllers\Api\Isf\Cms\LegalGlossaryController;
use App\Http\Controllers\Api\Isf\Cms\LegalTermController;
use App\Http\Controllers\Api\Isf\Cms\MediaUploadController;
use App\Http\Controllers\Api\Isf\Cms\MemberInteractionController as CmsMemberInteractionController;
use App\Http\Controllers\Api\Isf\Cms\MemberReportController;
use App\Http\Controllers\Api\Isf\Cms\ParliamentSeatController;
use App\Http\Controllers\Api\Isf\Cms\PolicyBriefController;
use App\Http\Controllers\Api\Isf\Cms\QrisController;
use App\Http\Controllers\Api\Isf\Cms\KategoriLembagaController;
use App\Http\Controllers\Api\Isf\Cms\PolicyMonitoringController;
use App\Http\Controllers\Api\Isf\Cms\PolicySectorController;
use App\Http\Controllers\Api\Isf\Cms\ReaderPollController;
use App\Http\Controllers\Api\Isf\Cms\PublicQuoteController;
use App\Http\Controllers\Api\Isf\Cms\LetterController;
use App\Http\Controllers\Api\Isf\Cms\SurveyController;
use App\Http\Controllers\Api\Isf\Cms\TokohSurveyCmsController;
use App\Http\Controllers\Api\Isf\Cms\SettingController;
use App\Http\Controllers\Api\Isf\Cms\SlugCheckController;
use App\Http\Controllers\Api\Isf\Cms\SosokIssueController;
use App\Http\Controllers\Api\Isf\Cms\SosokPolicyController;
use App\Http\Controllers\Api\Isf\Cms\TokohController;
use App\Http\Controllers\Api\Isf\Cms\TagController;
use App\Http\Controllers\Api\Isf\MemberInteractionController;
use App\Http\Controllers\Api\Isf\MemberSurveyController;
use App\Http\Controllers\Api\Isf\PublicAdController;
use App\Http\Controllers\Api\Isf\PublicContentController;
use App\Http\Controllers\Api\Isf\PushNotificationController;
use App\Http\Controllers\Api\Isf\SessionController;
use App\Http\Controllers\Api\Isf\TokohReviewController;
use App\Http\Controllers\Api\Isf\TokohSurveyController;
use App\Http\Controllers\Api\Isf\WhatsAppVerificationController;
use App\Http\Controllers\Auth\IsfCaptchaController;
use App\Http\Controllers\Auth\IsfRegisterController;
use Illuminate\Support\Facades\Route;

// Public ISF content API (read-only, published content only)
Route::middleware(['web'])->prefix('isf')->group(function () {
    Route::get('/beranda', [PublicContentController::class, 'beranda'])->name('api.isf.beranda');
    // Iklan Beranda (tabel isf_ads): spanduk acak berbobot / antrean popup + statistik tayangan & klik.
    Route::get('/ads', [PublicAdController::class, 'index'])->name('api.isf.ads');
    Route::middleware('throttle:120,1')->group(function () {
        Route::post('/ads/{id}/impression', [PublicAdController::class, 'impression'])->whereNumber('id')->name('api.isf.ads.impression');
        Route::post('/ads/{id}/click', [PublicAdController::class, 'click'])->whereNumber('id')->name('api.isf.ads.click');
    });
    // Status login untuk header publik (nama & inisial saja, no-store).
    Route::get('/me', [SessionController::class, 'me'])->name('api.isf.me');
    // Detail Profil & Pembaruan Akun Pengguna (Issue #93).
    Route::middleware(['auth'])->prefix('/profile')->group(function () {
        Route::get('/', [SessionController::class, 'profile'])->name('api.isf.profile');
        Route::put('/', [SessionController::class, 'updateProfile'])->name('api.isf.profile.update');
    });
    // Riwayat Kegiatan Member (Artikel/Naskah, Rating Tokoh, Survei, Laporan)
    Route::middleware(['auth'])->get('/member/activities', [SessionController::class, 'activities'])->name('api.isf.member.activities');
    // Save & Like Member pada Artikel, Sosok, Survei
    Route::middleware(['auth'])->prefix('/member/interactions')->group(function () {
        Route::get('/summary', [MemberInteractionController::class, 'summary'])->name('api.isf.member.interactions.summary');
        Route::get('/', [MemberInteractionController::class, 'index'])->name('api.isf.member.interactions.index');
        Route::post('/toggle', [MemberInteractionController::class, 'toggle'])->middleware('throttle:60,1')->name('api.isf.member.interactions.toggle');
    });
    // Nomor WhatsApp Aktif milik user login + verifikasi OTP (Issue #42).
    Route::middleware(['auth', 'throttle:10,1'])->prefix('/me/whatsapp')->group(function () {
        Route::put('/', [WhatsAppVerificationController::class, 'update'])->name('api.isf.me.whatsapp.update');
        Route::post('/kirim-kode', [WhatsAppVerificationController::class, 'resend'])->name('api.isf.me.whatsapp.resend');
        Route::post('/verifikasi', [WhatsAppVerificationController::class, 'verify'])->name('api.isf.me.whatsapp.verify');
    });

    // Area Survei Member ISF (Katalog, Widget, Form Pengisian, Draf, dan Hasil)
    Route::prefix('member/survei')->group(function () {
        Route::get('/', [MemberSurveyController::class, 'index'])->name('api.isf.member.survei.index');
        Route::get('/widget', [MemberSurveyController::class, 'widget'])->name('api.isf.member.survei.widget');
        Route::get('/{id}', [MemberSurveyController::class, 'show'])->name('api.isf.member.survei.show');
        Route::get('/{id}/results', [MemberSurveyController::class, 'results'])->name('api.isf.member.survei.results');

        Route::middleware(['auth'])->group(function () {
            Route::post('/{id}/draft', [MemberSurveyController::class, 'saveDraft'])->name('api.isf.member.survei.draft');
            Route::post('/{id}/submit', [MemberSurveyController::class, 'submit'])->middleware('throttle:15,1')->name('api.isf.member.survei.submit');
        });
    });

    Route::get('/search', [PublicContentController::class, 'search'])->name('api.isf.search');
    Route::get('/tokoh/{slug}', [PublicContentController::class, 'tokoh'])->name('api.isf.tokoh');
    // Indeks Tokoh (rating & ulasan): baca publik, kirim wajib login akun ISF.
    Route::get('/tokoh/{slug}/ulasan', [TokohReviewController::class, 'index'])->name('api.isf.tokoh.ulasan');
    Route::post('/tokoh/{slug}/ulasan', [TokohReviewController::class, 'store'])
        ->middleware(['auth', 'throttle:10,1'])
        ->name('api.isf.tokoh.ulasan.store');

    // Rubrik Sosok (/sosok)
    Route::get('/sosok', [PublicContentController::class, 'sosok'])->name('api.isf.sosok');
    Route::get('/sosok/{slug}', [PublicContentController::class, 'sosokDetail'])->name('api.isf.sosok.show');
    Route::get('/sosok/{slug}/ulasan', [TokohReviewController::class, 'index'])->name('api.isf.sosok.ulasan');
    Route::post('/sosok/{slug}/ulasan', [TokohReviewController::class, 'store'])
        ->middleware(['auth', 'throttle:10,1'])
        ->name('api.isf.sosok.ulasan.store');
    Route::get('/media/{id}', [PublicContentController::class, 'mediaDetail'])->name('api.isf.media');
    Route::get('/media-sorotan', [PublicContentController::class, 'mediaSorotan'])->name('api.isf.media-sorotan');
    Route::get('/insight', [PublicContentController::class, 'insight'])->name('api.isf.insight');
    Route::get('/artikel/{slug}', [PublicContentController::class, 'artikel'])->name('api.isf.artikel');
    Route::get('/politik', [PublicContentController::class, 'politik'])->name('api.isf.politik');
    Route::get('/peta-kursi', [PublicContentController::class, 'petaKursi'])->name('api.isf.peta-kursi');
    Route::get('/hukum', [PublicContentController::class, 'hukum'])->name('api.isf.hukum');
    Route::get('/glosarium-hukum', [PublicContentController::class, 'glosariumHukum'])->name('api.isf.glosarium-hukum');
    Route::get('/timeline-kasus', [PublicContentController::class, 'timelineKasus'])->name('api.isf.timeline-kasus');
    Route::get('/kebijakan-publik', [PublicContentController::class, 'kebijakanPublik'])->name('api.isf.kebijakan-publik');
    Route::get('/policy-brief', [PublicContentController::class, 'policyBrief'])->name('api.isf.policy-brief');
    Route::get('/monitoring-kebijakan', [PublicContentController::class, 'monitoringKebijakan'])->name('api.isf.monitoring-kebijakan');
    Route::get('/opini-publik', [PublicContentController::class, 'opiniPublik'])->name('api.isf.opini-publik');
    Route::get('/penulis/{slug}', [PublicContentController::class, 'penulis'])->name('api.isf.penulis');
    Route::get('/reader-poll', [PublicContentController::class, 'readerPoll'])->name('api.isf.reader-poll');
    Route::post('/reader-poll/{id}/vote', [PublicContentController::class, 'voteReaderPoll'])->middleware('throttle:10,1')->name('api.isf.reader-poll.vote');
    Route::get('/kutipan-publik', [PublicContentController::class, 'kutipanPublik'])->name('api.isf.kutipan-publik');
    Route::get('/surat-pembaca', [PublicContentController::class, 'suratPembaca'])->name('api.isf.surat-pembaca');
    Route::post('/surat-pembaca', [PublicContentController::class, 'submitSuratPembaca'])->middleware('throttle:6,1')->name('api.isf.surat-pembaca.submit');
    Route::get('/survei', [PublicContentController::class, 'survei'])->name('api.isf.survei');
    Route::get('/survei-tokoh', [TokohSurveyController::class, 'index'])->name('api.isf.survei-tokoh.index');
    Route::get('/survei-tokoh/by-tokoh/{slug}', [TokohSurveyController::class, 'byTokoh'])->name('api.isf.survei-tokoh.by-tokoh');
    Route::get('/survei-tokoh/{slug}/export-csv', [TokohSurveyController::class, 'exportCsv'])->name('api.isf.survei-tokoh.export-csv');
    Route::post('/survei-tokoh/{slug}/vote', [TokohSurveyController::class, 'vote'])
        ->middleware(['auth', 'throttle:20,1'])
        ->name('api.isf.survei-tokoh.vote');
    Route::get('/survei/{slug}/pdf', [PublicContentController::class, 'surveiPdf'])->name('api.isf.survei.pdf');
    Route::get('/survei/{slug}', [PublicContentController::class, 'surveiDetail'])->name('api.isf.survei.show');
    Route::get('/kategori/{kategori}', [PublicContentController::class, 'kategori'])->name('api.isf.kategori');
    Route::get('/footer', [PublicContentController::class, 'footer'])->name('api.isf.footer');
    Route::get('/landing-visibility', [PublicContentController::class, 'landingVisibility'])->name('api.isf.landing-visibility');
    Route::get('/ihsg', [PublicContentController::class, 'ihsg'])->name('api.isf.ihsg');
    Route::get('/navigation', [PublicContentController::class, 'navigation'])->name('api.isf.navigation');
    Route::get('/infografik', [PublicContentController::class, 'infografik'])->name('api.isf.infografik');
    Route::get('/infografik/{slug}', [PublicContentController::class, 'infografikDetail'])->name('api.isf.infografik.show');
    Route::get('/anggota', [PublicContentController::class, 'anggota'])
        ->middleware('auth')
        ->name('api.isf.anggota');
    Route::get('/captcha', [IsfCaptchaController::class, 'generate'])->name('api.isf.captcha');
    Route::get('/captcha/puzzle', [IsfCaptchaController::class, 'generatePuzzle'])->name('api.isf.captcha.puzzle');
    Route::post('/captcha/puzzle/verify', [IsfCaptchaController::class, 'verifyPuzzle'])
        ->middleware('throttle:30,1')
        ->name('api.isf.captcha.puzzle.verify');
    Route::post('/email/resend-verification', [\App\Http\Controllers\Auth\IsfEmailVerificationController::class, 'resend'])
        ->middleware('throttle:6,1')
        ->name('api.isf.email.resend');
    Route::post('/register', [IsfRegisterController::class, 'store'])
        ->middleware('throttle:6,1')
        ->name('api.isf.register');

    // Web Push Notifications
    Route::prefix('push')->group(function () {
        Route::get('/vapid-key', [PushNotificationController::class, 'vapidKey'])->name('api.isf.push.vapid-key');
        Route::post('/subscribe', [PushNotificationController::class, 'subscribe'])
            ->middleware('throttle:30,1')
            ->name('api.isf.push.subscribe');
        Route::post('/unsubscribe', [PushNotificationController::class, 'unsubscribe'])
            ->middleware('throttle:30,1')
            ->name('api.isf.push.unsubscribe');
        Route::middleware(['auth', 'role:super-admin|admin'])->group(function () {
            Route::post('/test', [PushNotificationController::class, 'sendTest'])
                ->middleware('throttle:10,1')
                ->name('api.isf.push.test');
            Route::get('/status', [PushNotificationController::class, 'status'])->name('api.isf.push.status');
        });
        Route::get('/notifications', [PushNotificationController::class, 'notifications'])->name('api.isf.push.notifications');
        Route::post('/notifications/read', [PushNotificationController::class, 'markRead'])->name('api.isf.push.notifications.read');
    });
});

// ISF CMS API (authenticated session + per-module feature access)
Route::middleware(['web', 'auth'])->prefix('cms')->name('api.cms.')->group(function () {
    Route::post('banner/reorder', [BannerController::class, 'reorder'])
        ->middleware('feature:banner')->name('banner.reorder');
    Route::apiResource('banner', BannerController::class)
        ->parameters(['banner' => 'banner'])->middleware('feature:banner');
    Route::get('artikel/tokoh-options', [ArticleController::class, 'tokohOptions'])
        ->middleware('feature:artikel')->name('artikel.tokoh-options');
    Route::post('artikel/quick-tokoh', [ArticleController::class, 'quickTokohStore'])
        ->middleware('feature:artikel')->name('artikel.quick-tokoh.store');
    Route::put('artikel/quick-tokoh/{tokoh}', [ArticleController::class, 'quickTokohUpdate'])
        ->middleware('feature:artikel')->name('artikel.quick-tokoh.update');
    Route::delete('artikel/quick-tokoh/{tokoh}', [ArticleController::class, 'quickTokohDestroy'])
        ->middleware('feature:artikel')->name('artikel.quick-tokoh.destroy');
    Route::get('artikel/tag-options', [TagController::class, 'options'])
        ->middleware('feature:artikel')->name('artikel.tag-options');
    Route::post('artikel/batch', [ArticleController::class, 'batch'])
        ->middleware('feature:artikel')->name('artikel.batch');
    Route::post('artikel/{article}/hero', [ArticleController::class, 'setHero'])
        ->middleware('feature:artikel')->name('artikel.hero');
    Route::post('artikel/{article}/toggle-running-text', [ArticleController::class, 'toggleRunningText'])
        ->middleware('feature:artikel')->name('artikel.toggle-running-text');
    Route::post('artikel/{article}/toggle-top-rank', [ArticleController::class, 'toggleTopRank'])
        ->middleware('feature:artikel')->name('artikel.toggle-top-rank');
    Route::apiResource('artikel', ArticleController::class)
        ->parameters(['artikel' => 'article'])->middleware('feature:artikel');
    Route::post('infografik/{infographic}/toggle-beranda', [InfographicController::class, 'toggleBeranda'])
        ->middleware('feature:infografik')->name('infografik.toggle-beranda');
    Route::apiResource('infografik', InfographicController::class)
        ->parameters(['infografik' => 'infographic'])->middleware('feature:infografik');
    Route::get('tokoh/export-csv', [TokohController::class, 'exportCsv'])
        ->middleware('feature:tokoh')->name('tokoh.export-csv');
    Route::post('tokoh/import-csv/preview', [TokohController::class, 'previewImportCsv'])
        ->middleware('feature:tokoh')->name('tokoh.import-csv.preview');
    Route::post('tokoh/import-csv', [TokohController::class, 'importCsv'])
        ->middleware('feature:tokoh')->name('tokoh.import-csv');
    Route::post('tokoh/batch', [TokohController::class, 'batch'])
        ->middleware('feature:tokoh')->name('tokoh.batch');
    Route::post('tokoh/{tokoh}/set-featured', [TokohController::class, 'setFeatured'])
        ->middleware('feature:tokoh')->name('tokoh.set-featured');
    Route::post('tokoh/{tokoh}/toggle-politik', [TokohController::class, 'togglePolitik'])
        ->middleware('feature:tokoh')->name('tokoh.toggle-politik');
    Route::apiResource('tokoh', TokohController::class)
        ->parameters(['tokoh' => 'tokoh'])->middleware('feature:tokoh');
    Route::post('kategori-sosok/reorder', [KategoriLembagaController::class, 'reorder'])
        ->middleware('feature:kategori_sosok')->name('kategori-sosok.reorder');
    Route::get('kategori-sosok/{kategoriLembaga}/usage', [KategoriLembagaController::class, 'usage'])
        ->middleware('feature:kategori_sosok')->name('kategori-sosok.usage');
    Route::apiResource('kategori-sosok', KategoriLembagaController::class)
        ->parameters(['kategori-sosok' => 'kategoriLembaga'])->middleware('feature:kategori_sosok');
    Route::post('kategori-lembaga/reorder', [KategoriLembagaController::class, 'reorder'])
        ->middleware('feature:kategori_sosok')->name('kategori-lembaga.reorder');
    Route::get('kategori-lembaga/{kategoriLembaga}/usage', [KategoriLembagaController::class, 'usage'])
        ->middleware('feature:kategori_sosok')->name('kategori-lembaga.usage');
    Route::apiResource('kategori-lembaga', KategoriLembagaController::class)
        ->parameters(['kategori-lembaga' => 'kategoriLembaga'])->middleware('feature:kategori_sosok');
    Route::post('isu-sosok/reorder', [SosokIssueController::class, 'reorder'])
        ->middleware('feature:isu_sosok')->name('isu-sosok.reorder');
    Route::get('isu-sosok/{isuSosok}/usage', [SosokIssueController::class, 'usage'])
        ->middleware('feature:isu_sosok')->name('isu-sosok.usage');
    Route::apiResource('isu-sosok', SosokIssueController::class)
        ->parameters(['isu-sosok' => 'isuSosok'])->middleware('feature:isu_sosok');
    Route::post('kebijakan-sosok/reorder', [SosokPolicyController::class, 'reorder'])
        ->middleware('feature:kebijakan_sosok')->name('kebijakan-sosok.reorder');
    Route::get('kebijakan-sosok/{kebijakanSosok}/usage', [SosokPolicyController::class, 'usage'])
        ->middleware('feature:kebijakan_sosok')->name('kebijakan-sosok.usage');
    Route::apiResource('kebijakan-sosok', SosokPolicyController::class)
        ->parameters(['kebijakan-sosok' => 'kebijakanSosok'])->middleware('feature:kebijakan_sosok');
    Route::get('data-grafik/tokoh-options', [ArticleController::class, 'tokohOptions'])
        ->middleware('feature:data_grafik')->name('data-grafik.tokoh-options');
    Route::post('data-grafik/{chart}/toggle-beranda', [ChartController::class, 'toggleBeranda'])
        ->middleware('feature:data_grafik')->name('data-grafik.toggle-beranda');
    Route::post('data-grafik/{chart}/toggle-status', [ChartController::class, 'toggleStatus'])
        ->middleware('feature:data_grafik')->name('data-grafik.toggle-status');
    Route::post('data-grafik/reorder', [ChartController::class, 'reorder'])
        ->middleware('feature:data_grafik')->name('data-grafik.reorder');
    Route::apiResource('data-grafik', ChartController::class)
        ->parameters(['data-grafik' => 'chart'])->middleware('feature:data_grafik');
    Route::post('alert/batch', [AlertController::class, 'batch'])
        ->middleware('feature:alert')->name('alert.batch');
    Route::apiResource('alert', AlertController::class)
        ->parameters(['alert' => 'alert'])->middleware('feature:alert');
    Route::apiResource('email-briefing', BriefingController::class)
        ->parameters(['email-briefing' => 'briefing'])->middleware('feature:email_briefing');
    Route::get('kategori/{category}/usage', [CategoryController::class, 'usage'])
        ->middleware('feature:kategori')->name('kategori.usage');
    Route::post('kategori/{category}/deactivate-menu', [CategoryController::class, 'deactivateMenu'])
        ->middleware('feature:kategori')->name('kategori.deactivate-menu');
    Route::apiResource('kategori', CategoryController::class)
        ->parameters(['kategori' => 'category'])->middleware('feature:kategori');
    Route::post('kursi-parlemen/reorder', [ParliamentSeatController::class, 'reorder'])
        ->middleware('feature:kursi_parlemen')->name('kursi-parlemen.reorder');
    Route::apiResource('kursi-parlemen', ParliamentSeatController::class)
        ->parameters(['kursi-parlemen' => 'parliamentSeat'])->middleware('feature:kursi_parlemen');
    Route::apiResource('glosarium-hukum', LegalGlossaryController::class)
        ->parameters(['glosarium-hukum' => 'legalGlossary'])->middleware('feature:glosarium_hukum');
    Route::apiResource('istilah-hukum', LegalTermController::class)
        ->parameters(['istilah-hukum' => 'legalTerm'])->middleware('feature:glosarium_hukum');
    Route::apiResource('timeline-kasus', CaseTimelineController::class)
        ->parameters(['timeline-kasus' => 'caseTimeline'])->middleware('feature:timeline_kasus');
    Route::apiResource('policy-brief', PolicyBriefController::class)
        ->parameters(['policy-brief' => 'policyBrief'])->middleware('feature:policy_brief');
    Route::post('kategori-sektor/reorder', [PolicySectorController::class, 'reorder'])
        ->middleware('feature:policy_brief')->name('kategori-sektor.reorder');
    Route::apiResource('kategori-sektor', PolicySectorController::class)
        ->parameters(['kategori-sektor' => 'kategoriSektor'])->middleware('feature:policy_brief');
    Route::apiResource('database-peraturan', DatabasePeraturanController::class)
        ->parameters(['database-peraturan' => 'databasePeraturan'])->middleware('feature:policy_brief');
    Route::apiResource('monitoring-kebijakan', PolicyMonitoringController::class)
        ->parameters(['monitoring-kebijakan' => 'policyMonitoring'])->middleware('feature:monitoring_kebijakan');
    Route::apiResource('reader-poll', ReaderPollController::class)
        ->parameters(['reader-poll' => 'readerPoll'])->middleware('feature:reader_poll');
    Route::apiResource('kutipan-publik', PublicQuoteController::class)
        ->parameters(['kutipan-publik' => 'kutipanPublik'])->middleware('feature:kutipan_publik');
    Route::post('surat-pembaca/batch', [LetterController::class, 'batch'])
        ->middleware('feature:surat_pembaca')->name('api.cms.surat-pembaca.batch');
    Route::apiResource('surat-pembaca', LetterController::class)
        ->parameters(['surat-pembaca' => 'suratPembaca'])->middleware('feature:surat_pembaca');
    Route::post('/surat-pembaca/{suratPembaca}/approve', [LetterController::class, 'approve'])
        ->middleware('feature:surat_pembaca')->name('api.cms.surat-pembaca.approve');
    Route::post('/surat-pembaca/{suratPembaca}/reject', [LetterController::class, 'reject'])
        ->middleware('feature:surat_pembaca')->name('api.cms.surat-pembaca.reject');
    Route::post('/surat-pembaca/{suratPembaca}/toggle-hide', [LetterController::class, 'toggleHide'])
        ->middleware('feature:surat_pembaca')->name('api.cms.surat-pembaca.toggle-hide');
    Route::post('survei/batch', [SurveyController::class, 'batch'])
        ->middleware('feature:survei')->name('survei.batch');
    Route::get('survei-tokoh', [TokohSurveyCmsController::class, 'index'])
        ->middleware('feature:survei')->name('survei-tokoh.index');
    Route::get('survei-tokoh/{id}', [TokohSurveyCmsController::class, 'show'])
        ->middleware('feature:survei')->whereNumber('id')->name('survei-tokoh.show');
    Route::post('survei-tokoh', [TokohSurveyCmsController::class, 'store'])
        ->middleware('feature:survei')->name('survei-tokoh.store');
    Route::put('survei-tokoh/{id}', [TokohSurveyCmsController::class, 'update'])
        ->middleware('feature:survei')->whereNumber('id')->name('survei-tokoh.update');
    Route::delete('survei-tokoh/{tokohSurvey}', [TokohSurveyCmsController::class, 'destroy'])
        ->middleware('feature:survei')->name('survei-tokoh.destroy');
    Route::put('survei-tokoh-config', [TokohSurveyCmsController::class, 'updateConfig'])
        ->middleware('feature:survei')->name('survei-tokoh.config');
    Route::apiResource('survei', SurveyController::class)
        ->parameters(['survei' => 'survei'])->middleware('feature:survei');
    Route::apiResource('tags', TagController::class)
        ->parameters(['tags' => 'tag'])->middleware('feature:tags');
    Route::apiResource('qris', QrisController::class)
        ->parameters(['qris' => 'qris'])->middleware('feature:qris');
    Route::get('simpan-suka', [CmsMemberInteractionController::class, 'index'])
        ->middleware('feature:simpan_suka')->name('simpan-suka.index');
    Route::delete('simpan-suka/{memberInteraction}', [CmsMemberInteractionController::class, 'destroy'])
        ->whereNumber('memberInteraction')->middleware('feature:simpan_suka')->name('simpan-suka.destroy');

    Route::get('/pengaturan-halaman', [SettingController::class, 'show'])
        ->middleware('feature:pengaturan_halaman')->name('pengaturan-halaman.show');
    Route::put('/pengaturan-halaman', [SettingController::class, 'update'])
        ->middleware('feature:pengaturan_halaman')->name('pengaturan-halaman.update');

    Route::get('/footer', [FooterSettingController::class, 'show'])
        ->middleware('feature:pengaturan_halaman')->name('footer.show');
    Route::put('/footer', [FooterSettingController::class, 'update'])
        ->middleware('feature:pengaturan_halaman')->name('footer.update');

    Route::middleware('feature:pengaturan_halaman')->group(function () {
        Route::get('/running-text', [SettingController::class, 'getRunningText'])->name('running-text.index');
        Route::post('/running-text', [SettingController::class, 'createRunningText'])->name('running-text.store');
        Route::get('/running-text/{id}', [SettingController::class, 'showRunningText'])->whereNumber('id')->name('running-text.show');
        Route::put('/running-text/{id}', [SettingController::class, 'updateRunningTextItem'])->whereNumber('id')->name('running-text.update-item');
        Route::delete('/running-text/{id}', [SettingController::class, 'deleteRunningTextItem'])->whereNumber('id')->name('running-text.destroy');
        Route::put('/running-text', [SettingController::class, 'updateRunningText'])->name('running-text.update');

        Route::get('/media-sorotan', [SettingController::class, 'getMediaSorotan'])->name('media-sorotan.index');
        Route::post('/media-sorotan', [SettingController::class, 'createMediaSorotan'])->name('media-sorotan.store');
        Route::get('/media-sorotan/{id}', [SettingController::class, 'showMediaSorotan'])->whereNumber('id')->name('media-sorotan.show');
        Route::post('/media-sorotan/{id}/toggle-latest', [SettingController::class, 'toggleMediaSorotanLatest'])
            ->whereNumber('id')->name('media-sorotan.toggle-latest');
        Route::post('/media-sorotan/{id}/toggle-popular', [SettingController::class, 'toggleMediaSorotanPopular'])
            ->whereNumber('id')->name('media-sorotan.toggle-popular');
        Route::put('/media-sorotan/{id}', [SettingController::class, 'updateMediaSorotanItem'])->whereNumber('id')->name('media-sorotan.update-item');
        Route::delete('/media-sorotan/{id}', [SettingController::class, 'deleteMediaSorotanItem'])->whereNumber('id')->name('media-sorotan.destroy');
        Route::put('/media-sorotan', [SettingController::class, 'updateMediaSorotan'])->name('media-sorotan.update');

        Route::get('/hot-news/article-options', [SettingController::class, 'getHotNewsArticleOptions'])->name('hot-news.article-options');
        Route::post('/hot-news/sync-articles', [SettingController::class, 'syncHotNewsArticles'])->name('hot-news.sync-articles');
        Route::get('/hot-news', [SettingController::class, 'getHotNews'])->name('hot-news.index');
        Route::post('/hot-news', [SettingController::class, 'createHotNews'])->name('hot-news.store');
        Route::get('/hot-news/{id}', [SettingController::class, 'showHotNews'])->whereNumber('id')->name('hot-news.show');
        Route::put('/hot-news/{id}', [SettingController::class, 'updateHotNewsItem'])->whereNumber('id')->name('hot-news.update-item');
        Route::delete('/hot-news/{id}', [SettingController::class, 'deleteHotNewsItem'])->whereNumber('id')->name('hot-news.destroy');
        Route::put('/hot-news', [SettingController::class, 'updateHotNews'])->name('hot-news.update');

        Route::get('/iklan', [AdController::class, 'index'])->name('iklan.index');
        Route::post('/iklan', [AdController::class, 'store'])->name('iklan.store');
        Route::post('/iklan/reorder', [AdController::class, 'reorder'])->name('iklan.reorder');
        Route::post('/iklan/{id}/toggle', [AdController::class, 'toggle'])->whereNumber('id')->name('iklan.toggle');
        Route::get('/iklan/{id}', [AdController::class, 'show'])->whereNumber('id')->name('iklan.show');
        Route::put('/iklan/{id}', [AdController::class, 'update'])->whereNumber('id')->name('iklan.update-item');
        Route::delete('/iklan/{id}', [AdController::class, 'destroy'])->whereNumber('id')->name('iklan.destroy');
    });

    Route::middleware('feature:artikel')->group(function () {
        Route::get('/top-rank/article-options', [SettingController::class, 'getTopRankArticleOptions'])->name('top-rank.article-options');
        Route::get('/top-rank', [SettingController::class, 'getTopRank'])->name('top-rank.index');
        Route::put('/top-rank', [SettingController::class, 'updateTopRank'])->name('top-rank.update');
    });

    // Media image upload for CMS modules
    Route::post('/media/upload', [MediaUploadController::class, 'upload'])
        ->middleware(['role:super-admin|admin|editor|member', 'throttle:30,1'])
        ->name('media.upload');

    Route::post('/media/youtube-thumbnail', [MediaUploadController::class, 'importYoutubeThumbnail'])
        ->middleware(['role:super-admin|admin|editor|member', 'throttle:30,1'])
        ->name('media.youtube-thumbnail');

    Route::post('/media/tiktok-thumbnail', [MediaUploadController::class, 'importTiktokThumbnail'])
        ->middleware(['role:super-admin|admin|editor|member', 'throttle:30,1'])
        ->name('media.tiktok-thumbnail');

    // Aktifitas Pengguna (Role-scoped: member=own, admin=own+members, super-admin=all; ditolak untuk role user)
    Route::middleware('role:super-admin|admin|editor|member')->group(function () {
        Route::get('/aktifitas', [ActivityController::class, 'index'])->name('cms.aktifitas.index');
        Route::get('/aktifitas/users', [ActivityController::class, 'users'])->name('cms.aktifitas.users');

        // Laporan / Pengaduan Member ISF
        Route::prefix('laporan-member')->group(function () {
            Route::get('/', [MemberReportController::class, 'index'])->name('cms.laporan-member.index');
            Route::post('/', [MemberReportController::class, 'store'])->name('cms.laporan-member.store');
            Route::get('/{id}', [MemberReportController::class, 'show'])->whereNumber('id')->name('cms.laporan-member.show');
            Route::put('/{id}', [MemberReportController::class, 'update'])->whereNumber('id')->name('cms.laporan-member.update');
        });
    });

    // Category & Tag options for dropdown pickers across CMS modules
    Route::get('/options/categories', [CategoryController::class, 'options'])->name('options.categories');
    Route::get('/options/tags', [TagController::class, 'options'])->name('options.tags');
    Route::get('/options/isu-sosok', [SosokIssueController::class, 'options'])->name('options.isu-sosok');
    Route::get('/options/kebijakan-sosok', [SosokPolicyController::class, 'options'])->name('options.kebijakan-sosok');
    Route::get('/slug-check', SlugCheckController::class)->name('slug-check');

    // Diagnostic cache heal restricted to authenticated super-admin
    Route::post('/cache-heal', [PublicContentController::class, 'cacheHeal'])
        ->middleware(['role:super-admin', 'throttle:5,1'])
        ->name('cache-heal');
});
