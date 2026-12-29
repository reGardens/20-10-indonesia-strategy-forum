<?php

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Cms\IsfPageController;
use App\Http\Controllers\Isf\ArticlePageController;
use App\Http\Controllers\Isf\BriefingPreviewController;
use App\Http\Controllers\Isf\SeoController;
use App\Support\IsfRubrik;
use App\Http\Controllers\SpaController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
*/

// SEO endpoints (environment-aware robots.txt & sitemap.xml)
Route::get('/robots.txt', [SeoController::class, 'robots'])->name('isf.robots');
Route::get('/sitemap.xml', [SeoController::class, 'sitemap'])->name('isf.sitemap');

// ISF (Indonesia Strategy Forum) public pages — Vue SPA, content from the public API (/api/isf/*)
Route::redirect('/', '/beranda');
Route::get('/beranda', [SpaController::class, 'index'])->name('isf.beranda');
Route::get('/register', [SpaController::class, 'index'])->name('isf.register');
Route::get('/verifikasi-email/{id}/{hash}', [\App\Http\Controllers\Auth\IsfEmailVerificationController::class, 'verify'])
    ->name('isf.verification.verify');
Route::get('/infografik', [SpaController::class, 'index'])->name('isf.infografik');
Route::get('/infografik/{slug}', [SpaController::class, 'index'])->name('isf.infografik.show');
Route::get('/insight', [SpaController::class, 'index'])->name('isf.insight');
Route::redirect('/isf-insight', '/insight', 301);
Route::redirect('/tokoh/{slug}', '/sosok/{slug}', 301);
Route::get('/media', [SpaController::class, 'index'])->name('isf.media');
Route::get('/media/{id}', [SpaController::class, 'index'])->name('isf.media.show');
$isValidSubkategori = static function (string $parentKey, string $subkategori): bool {
    $sub = strtolower(trim($subkategori));
    $defaults = [
        'politik' => ['pemilu', 'parlemen', 'pemerintahan', 'partai', 'sorotan', 'eksekutif', 'legislatif', 'dinamika-partai', 'pemilu-pilkada', 'kegiatan-istana'],
        'hukum' => ['regulasi', 'perundang-undangan', 'putusan', 'kasus', 'penegakkan-hukum', 'glosarium'],
        'kebijakan' => ['politik', 'hukum', 'korupsi', 'ekonomi', 'pemilu', 'pendidikan', 'policy-brief', 'monitoring', 'data-statistik', 'isf-insight', 'database-peraturan'],
        'opini' => ['politik', 'hukum', 'korupsi', 'ekonomi', 'pemilu', 'pendidikan', 'op-ed', 'editorial', 'surat-pembaca', 'polling', 'kutipan'],
    ];

    if (in_array($sub, $defaults[$parentKey] ?? [], true)) {
        return true;
    }

    $parent = IsfRubrik::cmsCategory($parentKey);
    $parentSlugs = array_values(array_unique(array_filter([
        $parentKey,
        $parentKey === 'kebijakan' ? 'kebijakan-publik' : null,
        $parentKey === 'opini' ? 'opini-publik' : null,
        $parent?->slug,
    ])));

    $parentIds = \App\Models\Isf\Category::query()
        ->terbit()
        ->whereNull('parent_id')
        ->whereIn('slug', $parentSlugs)
        ->pluck('id');
    if ($parent && ! $parentIds->contains($parent->id)) {
        $parentIds->push($parent->id);
    }

    if ($parentIds->isEmpty()) {
        return false;
    }

    $candidates = [$sub];
    foreach ($parentSlugs as $ps) {
        $candidates[] = "{$ps}-{$sub}";
    }

    return \App\Models\Isf\Category::query()
        ->terbit()
        ->whereIn('parent_id', $parentIds)
        ->whereIn('slug', array_values(array_unique($candidates)))
        ->exists();
};

Route::get('/politik', [SpaController::class, 'index'])->name('isf.politik');
Route::get('/politik/{subkategori}', fn (string $subkategori) => $isValidSubkategori('politik', $subkategori) ? app(SpaController::class)->index() : abort(404))
    ->where('subkategori', '[a-z0-9-]+')
    ->name('isf.politik.subkategori');
Route::get('/hukum', [SpaController::class, 'index'])->name('isf.hukum');
Route::get('/hukum/{subkategori}', fn (string $subkategori) => $isValidSubkategori('hukum', $subkategori) ? app(SpaController::class)->index() : abort(404))
    ->where('subkategori', '[a-z0-9-]+')
    ->name('isf.hukum.subkategori');
Route::get('/kebijakan', [SpaController::class, 'index'])->name('isf.kebijakan');
Route::get('/kebijakan/{subkategori}', fn (string $subkategori) => $isValidSubkategori('kebijakan', $subkategori) ? app(SpaController::class)->index() : abort(404))
    ->where('subkategori', '[a-z0-9-]+')
    ->name('isf.kebijakan.subkategori');
Route::get('/kebijakan-publik', [SpaController::class, 'index'])->name('isf.kebijakan-publik');
Route::get('/kebijakan-publik/{subkategori}', fn (string $subkategori) => $isValidSubkategori('kebijakan', $subkategori) ? app(SpaController::class)->index() : abort(404))
    ->where('subkategori', '[a-z0-9-]+')
    ->name('isf.kebijakan-publik.subkategori');
Route::get('/sosok', [SpaController::class, 'index'])->name('isf.sosok');
Route::get('/sosok/{kategori}', [SpaController::class, 'index'])->whereIn('kategori', [
    'eksekutif-birokrat',
    'legislatif-politisi',
    'hukum-yudikatif',
    'akademisi-pakar',
    'ekonom-pelaku-usaha',
    'aktivis-masyarakat-sipil',
    'tokoh-masyarakat-agama',
    'politisi',
    'akademisi',
    'pengamat',
    'aktivis',
    'tokoh-masyarakat',
])->name('isf.sosok.kategori');
Route::get('/sosok/{slug}', [SpaController::class, 'index'])->name('isf.sosok.show');
Route::get('/sosok/{slug}/{tab}', [SpaController::class, 'index'])->whereIn('tab', ['profil', 'analisis', 'survei', 'jejaring', 'berita', 'kontroversi'])->name('isf.sosok.tab');
Route::get('/opini', [SpaController::class, 'index'])->name('isf.opini');
Route::get('/opini/{subkategori}', fn (string $subkategori) => $isValidSubkategori('opini', $subkategori) ? app(SpaController::class)->index() : abort(404))
    ->where('subkategori', '[a-z0-9-]+')
    ->name('isf.opini.subkategori');
Route::get('/opini-publik', [SpaController::class, 'index'])->name('isf.opini-publik');
Route::get('/opini-publik/{subkategori}', fn (string $subkategori) => $isValidSubkategori('opini', $subkategori) ? app(SpaController::class)->index() : abort(404))
    ->where('subkategori', '[a-z0-9-]+')
    ->name('isf.opini-publik.subkategori');
Route::get('/penulis/{slug}', [SpaController::class, 'index'])->name('isf.penulis.show');
Route::get('/survei', [SpaController::class, 'index'])->name('isf.survei');
Route::get('/survei/{slug}/{action}', [SpaController::class, 'index'])
    ->whereIn('action', ['isi', 'selesai'])
    ->name('isf.survei.action');
Route::get('/survei/{slug}', [SpaController::class, 'index'])->name('isf.survei.show');
// Kategori lama yang digabung (ruu → hukum, ekonomi → kebijakan): 301 ke URL kanonis.
Route::get('/artikel/{lama}/{slug}', [ArticlePageController::class, 'legacyCategory'])->whereIn('lama', array_keys(IsfRubrik::LEGACY))->name('isf.artikel.legacy-category');
// Artikel per kategori: /artikel/{kategori} = daftar (mis. /artikel/ruu), /artikel/{kategori}/{slug} = detail (mendukung kategori kustom CMS).
Route::get('/artikel/{kategori}', [SpaController::class, 'index'])->whereIn('kategori', IsfRubrik::keys())->name('isf.kategori');
Route::get('/artikel/{kategori}/{slug}', [ArticlePageController::class, 'show'])->where('kategori', '[a-z0-9-]+')->name('isf.artikel.show');
// Tautan lama /artikel/{slug} (tanpa kategori) dialihkan (301) ke URL kategori kanonis.
Route::get('/artikel/{slug}', [ArticlePageController::class, 'plain'])->name('isf.artikel.plain');
// Tautan lama Anatomi Isu (/isu/{slug}, dihapus di #34) diarahkan ke detail artikel.
Route::get('/isu/{slug}', [ArticlePageController::class, 'legacyIsu'])->name('isf.isu.legacy');
Route::get('/pencarian', [SpaController::class, 'index'])->name('isf.pencarian');
Route::get('/search', [SpaController::class, 'index'])->name('isf.search');
// Halaman Footer & Legalitas ISF (SPA routes eksplisit agar refresh langsung tampil tanpa fallback kategori)
Route::get('/tentang-isf', [SpaController::class, 'index'])->name('isf.tentang-isf');
Route::get('/dewan-pakar', [SpaController::class, 'index'])->name('isf.dewan-pakar');
Route::get('/event', [SpaController::class, 'index'])->name('isf.event');
Route::get('/policy-brief', [SpaController::class, 'index'])->name('isf.policy-brief');
Route::get('/syarat-ketentuan', [SpaController::class, 'index'])->name('isf.syarat-ketentuan');
Route::get('/privacy-policy', [SpaController::class, 'index'])->name('isf.privacy-policy');
Route::get('/kebijakan-privasi', [SpaController::class, 'index'])->name('isf.kebijakan-privasi');
Route::get('/pedoman-media-siber', [SpaController::class, 'index'])->name('isf.pedoman-media-siber');
Route::get('/cookie-policy', [SpaController::class, 'index'])->name('isf.cookie-policy');
Route::get('/kebijakan-cookie', [SpaController::class, 'index'])->name('isf.kebijakan-cookie');
Route::get('/kontak', [SpaController::class, 'index'])->name('isf.kontak');
// ISF Member Area, Anggota Portal & Survei (Auth Guard: Wajib Login)
Route::middleware(['auth'])->group(function () {
    Route::get('/anggota', [SpaController::class, 'index'])->name('isf.anggota.dashboard');
    Route::get('/anggota/briefing/preview', [BriefingPreviewController::class, 'show'])->name('isf.anggota.briefing.preview');
    Route::get('/member', [SpaController::class, 'index'])->name('isf.member');
    Route::get('/member/dashboard', [SpaController::class, 'index'])->name('isf.member.dashboard');
    Route::get('/member/survei', [SpaController::class, 'index'])->name('isf.member.survei');
    Route::get('/member/survei/{id}', [SpaController::class, 'index'])->name('isf.member.survei.show');
    Route::get('/member/survei/{id}/selesai', [SpaController::class, 'index'])->name('isf.member.survei.selesai');
});

// Guest Authentication Routes (using the template's Inertia authentication system)
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('/login', [AuthenticatedSessionController::class, 'store']);

    Route::get('/forgot-password', [PasswordResetController::class, 'create'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'store'])
        ->middleware('throttle:5,1')
        ->name('password.email');
    Route::get('/reset-password/{token}', [PasswordResetController::class, 'edit'])->name('password.reset');
    Route::post('/reset-password', [PasswordResetController::class, 'update'])
        ->middleware('throttle:6,1')
        ->name('password.store');
});

// Authenticated Admin Routes (super-admin only)
Route::middleware(['auth', 'role:super-admin'])->group(function () {

    // Roles CRUD
    Route::prefix('cms/roles')->group(function () {
        Route::get('/', [\App\Http\Controllers\RoleController::class, 'index'])->name('cms.roles.index');
        Route::get('/create', [\App\Http\Controllers\RoleController::class, 'create'])->name('cms.roles.create');
        Route::post('/', [\App\Http\Controllers\RoleController::class, 'store'])->name('cms.roles.store');
        Route::get('/{role}/edit', [\App\Http\Controllers\RoleController::class, 'edit'])->name('cms.roles.edit');
        Route::put('/{role}', [\App\Http\Controllers\RoleController::class, 'update'])->name('cms.roles.update');
        Route::delete('/{role}', [\App\Http\Controllers\RoleController::class, 'destroy'])->name('cms.roles.destroy');
    });

    // Users CRUD
    Route::prefix('cms/users')->group(function () {
        Route::get('/', [\App\Http\Controllers\UserController::class, 'index'])->name('cms.users.index');
        Route::get('/create', [\App\Http\Controllers\UserController::class, 'create'])->name('cms.users.create');
        Route::post('/', [\App\Http\Controllers\UserController::class, 'store'])->name('cms.users.store');
        Route::post('/batch', [\App\Http\Controllers\UserController::class, 'batch'])->name('cms.users.batch');
        Route::get('/{user}/edit', [\App\Http\Controllers\UserController::class, 'edit'])->name('cms.users.edit');
        Route::put('/{user}', [\App\Http\Controllers\UserController::class, 'update'])->name('cms.users.update');
        Route::delete('/{user}', [\App\Http\Controllers\UserController::class, 'destroy'])->name('cms.users.destroy');
    });
});

// ACL & Set Default ACL Role (Hanya super-admin dan admin; member diblokir 403)
Route::middleware(['auth', 'role:super-admin|admin'])->prefix('cms/acl')->group(function () {
    Route::get('/', [\App\Http\Controllers\AclController::class, 'index'])->name('cms.acl.index');
    Route::post('/landing-content/toggle', [\App\Http\Controllers\AclController::class, 'toggleLandingContent'])->name('cms.acl.landing-content.toggle');
    Route::post('/roles/{role}/toggle', [\App\Http\Controllers\AclController::class, 'toggleRole'])->name('cms.acl.roles.toggle');
    Route::post('/roles/{role}/toggle-action', [\App\Http\Controllers\AclController::class, 'toggleRoleAction'])->name('cms.acl.roles.toggle-action');
    Route::put('/roles/{role}/defaults', [\App\Http\Controllers\AclController::class, 'updateRoleDefaults'])->name('cms.acl.roles.defaults');
    Route::post('/roles/{role}/reset', [\App\Http\Controllers\AclController::class, 'resetRole'])->name('cms.acl.roles.reset');
    Route::post('/{user}/toggle', [\App\Http\Controllers\AclController::class, 'toggle'])->name('cms.acl.toggle');
});

// Authenticated General Routes (Accessible by all roles)
Route::middleware('auth')->group(function () {
    // Dashboard (dilarang untuk role 'user' non-CMS)
    Route::get('/cms/dashboard', [\App\Http\Controllers\Admin\AdminDashboardController::class, 'index'])
        ->middleware('role:super-admin|admin|editor|member')
        ->name('cms.dashboard');

    // /cms root redirects to dashboard (atau /anggota untuk role user, /cms/artikel untuk role member)
    Route::get('/cms', function () {
        $user = auth()->user();
        if ($user && $user->isOnlyUser()) {
            return redirect('/anggota');
        }
        if ($user && $user->hasRole('member') && ! $user->hasAnyRole(['admin', 'editor', 'super-admin'])) {
            return redirect()->route('cms.isf.artikel.index');
        }
        return redirect('/cms/dashboard');
    });

    // ISF content modules (Inertia page shells; data via /api/cms/*), gated per feature (ACL)
    $isfModules = [
        'banner' => 'banner',
        'artikel' => 'artikel',
        'infografik' => 'infografik',
        'tokoh' => 'tokoh',
        'kategori-sosok' => 'kategori_sosok',
        'kategori-lembaga' => 'kategori_sosok',
        'isu-sosok' => 'isu_sosok',
        'kebijakan-sosok' => 'kebijakan_sosok',
        'data-grafik' => 'data_grafik',
        'alert' => 'alert',
        'email-briefing' => 'email_briefing',
        'kategori' => 'kategori',
        'kursi-parlemen' => 'kursi_parlemen',
        'glosarium-hukum' => 'glosarium_hukum',
        'istilah-hukum' => 'glosarium_hukum',
        'timeline-kasus' => 'timeline_kasus',
        'policy-brief' => 'policy_brief',
        'kategori-sektor' => 'policy_brief',
        'database-peraturan' => 'policy_brief',
        'monitoring-kebijakan' => 'monitoring_kebijakan',
        'reader-poll' => 'reader_poll',
        'kutipan-publik' => 'kutipan_publik',
        'surat-pembaca' => 'surat_pembaca',
        'survei' => 'survei',
        'tags' => 'tags',
        'qris' => 'qris',
    ];
    foreach ($isfModules as $segment => $feature) {
        Route::middleware("feature:{$feature}")->prefix("cms/{$segment}")->group(function () use ($segment) {
            Route::get('/', [IsfPageController::class, 'index'])->defaults('module', $segment)->name("cms.isf.{$segment}.index");
            Route::get('/create', [IsfPageController::class, 'create'])->defaults('module', $segment)->name("cms.isf.{$segment}.create");
            Route::get('/{id}', [IsfPageController::class, 'show'])->defaults('module', $segment)->whereNumber('id')->name("cms.isf.{$segment}.show");
            Route::get('/{id}/edit', [IsfPageController::class, 'edit'])->defaults('module', $segment)->whereNumber('id')->name("cms.isf.{$segment}.edit");
        });
    }

    Route::get('/cms/email-briefing/{briefing}/preview', [BriefingPreviewController::class, 'cmsPreview'])
        ->middleware('feature:email_briefing')->whereNumber('briefing')->name('cms.isf.email-briefing.preview');

    Route::prefix('cms/survei')->middleware('feature:survei')->group(function () {
        Route::get('/threshold', [IsfPageController::class, 'surveyThreshold'])->name('cms.isf.survei.threshold');
    });

    Route::prefix('cms/media-sorotan')->middleware('feature:pengaturan_halaman')->group(function () {
        Route::get('/', [IsfPageController::class, 'index'])->defaults('module', 'media-sorotan')->name('cms.isf.media-sorotan.index');
        Route::get('/create', [IsfPageController::class, 'create'])->defaults('module', 'media-sorotan')->name('cms.isf.media-sorotan.create');
        Route::get('/{id}/edit', [IsfPageController::class, 'edit'])->defaults('module', 'media-sorotan')->whereNumber('id')->name('cms.isf.media-sorotan.edit');
    });

    Route::prefix('cms/hot-news')->middleware('feature:pengaturan_halaman')->group(function () {
        Route::get('/', [IsfPageController::class, 'index'])->defaults('module', 'hot-news')->name('cms.isf.hot-news.index');
        Route::get('/create', [IsfPageController::class, 'create'])->defaults('module', 'hot-news')->name('cms.isf.hot-news.create');
        Route::get('/{id}/edit', [IsfPageController::class, 'edit'])->defaults('module', 'hot-news')->whereNumber('id')->name('cms.isf.hot-news.edit');
    });

    // Menu Aktifitas di CMS (Role-scoped: member=sendiri, admin=sendiri+member, super-admin=semua; ditolak untuk role user)
    Route::get('cms/aktifitas', [IsfPageController::class, 'index'])
        ->middleware('role:super-admin|admin|editor|member')
        ->defaults('module', 'aktifitas')
        ->name('cms.isf.aktifitas.index');

    // Modul CMS Simpan & Suka Member (feature: simpan_suka)
    Route::get('cms/simpan-suka', [IsfPageController::class, 'index'])
        ->middleware('feature:simpan_suka')
        ->defaults('module', 'simpan-suka')
        ->name('cms.isf.simpan-suka.index');

    // Menu Report / Laporan Member (Bisa diisi oleh member, dikelola oleh admin/editor/super-admin; ditolak untuk role user)
    Route::prefix('cms/laporan-member')->middleware('role:super-admin|admin|editor|member')->group(function () {
        Route::get('/', [IsfPageController::class, 'index'])->defaults('module', 'laporan-member')->name('cms.isf.laporan-member.index');
        Route::get('/create', [IsfPageController::class, 'create'])->defaults('module', 'laporan-member')->name('cms.isf.laporan-member.create');
        Route::get('/{id}', [IsfPageController::class, 'show'])->defaults('module', 'laporan-member')->whereNumber('id')->name('cms.isf.laporan-member.show');
        Route::get('/{id}/edit', [IsfPageController::class, 'edit'])->defaults('module', 'laporan-member')->whereNumber('id')->name('cms.isf.laporan-member.edit');
    });
    Route::redirect('/cms/reports', '/cms/laporan-member');
    Route::redirect('/cms/reports/create', '/cms/laporan-member/create');

    // Menu Test Push Notification di CMS (hanya staf admin/super-admin/member, bukan role user)
    Route::get('/cms/test-notifikasi', [IsfPageController::class, 'index'])
        ->middleware('role:super-admin|admin')
        ->defaults('module', 'test-notifikasi')
        ->name('cms.isf.test-notifikasi.index');

    Route::prefix('cms/iklan')->middleware('feature:pengaturan_halaman')->group(function () {
        Route::get('/', [IsfPageController::class, 'index'])->defaults('module', 'iklan')->name('cms.isf.iklan.index');
        Route::get('/create', [IsfPageController::class, 'create'])->defaults('module', 'iklan')->name('cms.isf.iklan.create');
        Route::get('/{id}/edit', [IsfPageController::class, 'edit'])->defaults('module', 'iklan')->whereNumber('id')->name('cms.isf.iklan.edit');
    });

    Route::prefix('cms/footer')->middleware('feature:pengaturan_halaman')->group(function () {
        Route::get('/{section?}', [IsfPageController::class, 'footer'])
            ->where('section', '[a-z-]+')
            ->name('cms.isf.footer.index');
    });

    Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');
});

// Fallback rubrik dinamis mengikuti slug kategori & sub-kategori yang diedit/dibuat dari CMS
Route::get('/{kategori}/{subkategori?}', function (string $kategori, ?string $subkategori = null) {
    $parent = \App\Models\Isf\Category::query()
        ->terbit()
        ->whereNull('parent_id')
        ->where('slug', strtolower(trim($kategori)))
        ->first();
    if (! $parent) {
        abort(404);
    }

    if ($subkategori !== null && $subkategori !== '') {
        $sub = strtolower(trim($subkategori));
        $subExists = \App\Models\Isf\Category::query()
            ->terbit()
            ->where('parent_id', $parent->id)
            ->whereIn('slug', [$sub, "{$parent->slug}-{$sub}"])
            ->exists();
        if (! $subExists) {
            abort(404);
        }
    }

    return app(SpaController::class)->index();
})->where([
    'kategori' => '(?!cms|api|storage|build|fonts|icons|images|login|logout|register|up|robots\.txt|sitemap\.xml)[a-z0-9-]+',
    'subkategori' => '[a-z0-9-]+',
])->name('isf.dynamic-category');
