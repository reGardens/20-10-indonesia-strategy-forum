<?php

namespace App\Http\Controllers;

use App\Models\Isf\Category;
use App\Models\Isf\Setting;
use App\Models\User;
use App\Services\Isf\IsfCacheService;
use App\Support\IsfRubrik;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Permission\Models\Role;

class AclController extends Controller
{
    /**
     * Daftar dinamis seluruh blok konten Landing Page & halaman publik.
     * Nama label & routing otomatis mengikuti pengaturan CMS Kategori (IsfRubrik::label & IsfRubrik::rubrikPath).
     *
     * @return list<array{key: string, group: string, group_route: string, label: string, route: string, desc: string, default_visible: bool}>
     */
    public static function landingContentItems(): array
    {
        $politikCat = IsfRubrik::cmsCategory('politik');
        $politikLabel = IsfRubrik::label('politik');
        $politikPath = IsfRubrik::rubrikPath('politik');
        $hukumCat = IsfRubrik::cmsCategory('hukum');
        $hukumLabel = IsfRubrik::label('hukum');
        $hukumPath = IsfRubrik::rubrikPath('hukum');
        $kebijakanCat = IsfRubrik::cmsCategory('kebijakan');
        $kebijakanLabel = IsfRubrik::label('kebijakan');
        $kebijakanPath = IsfRubrik::rubrikPath('kebijakan');
        $opiniCat = IsfRubrik::cmsCategory('opini');
        $opiniLabel = IsfRubrik::label('opini');
        $opiniPath = IsfRubrik::rubrikPath('opini');
        $surveiLabel = IsfRubrik::label('survei');
        $surveiPath = IsfRubrik::rubrikPath('survei');

        $subcategoriesByParent = collect();
        try {
            $subcategoriesByParent = Category::query()
                ->terbit()
                ->whereNotNull('parent_id')
                ->orderBy('order', 'asc')
                ->orderBy('id', 'asc')
                ->get(['id', 'parent_id', 'name', 'slug'])
                ->groupBy('parent_id');
        } catch (\Throwable) {
            $subcategoriesByParent = collect();
        }

        $appendSubcategories = static function (
            array &$target,
            ?int $parentId,
            string $groupName,
            string $groupRoute,
            array $retiredSlugs = [],
        ) use ($subcategoriesByParent): void {
            if (! $parentId) {
                return;
            }
            foreach ($subcategoriesByParent->get($parentId, collect()) as $sub) {
                $subSlug = strtolower(trim((string) $sub->slug));
                if ($subSlug === '' || in_array($subSlug, $retiredSlugs, true)) {
                    continue;
                }
                $routePath = rtrim($groupRoute, '/') . '/' . ltrim($subSlug, '/');
                $target[] = [
                    'key' => "subkategori_{$sub->id}",
                    'group' => $groupName,
                    'group_route' => $groupRoute,
                    'label' => "Subkategori: {$sub->name}",
                    'route' => $routePath,
                    'desc' => "Tampilkan submenu dan filter subkategori {$sub->name} pada {$routePath}.",
                    'default_visible' => true,
                ];
            }
        };

        $items = [
            // Beranda (/beranda)
            [
                'key' => 'running_text',
                'group' => 'Beranda',
                'group_route' => '/beranda',
                'label' => 'Running Text (Sorotan)',
                'route' => '/beranda',
                'desc' => 'Teks berjalan sorotan berita utama di bagian paling atas halaman beranda.',
                'default_visible' => true,
            ],
            [
                'key' => 'banner',
                'group' => 'Beranda',
                'group_route' => '/beranda',
                'label' => 'Hero Banner Carousel',
                'route' => '/beranda',
                'desc' => 'Slider banner utama di bagian atas halaman beranda.',
                'default_visible' => true,
            ],
            [
                'key' => 'hot_news',
                'group' => 'Beranda',
                'group_route' => '/beranda',
                'label' => 'Hot News Ticker',
                'route' => '/beranda',
                'desc' => 'Ticker berita hangat yang tampil di bawah area Hero Banner.',
                'default_visible' => true,
            ],
            [
                'key' => 'isf_insight',
                'group' => 'Beranda',
                'group_route' => '/beranda',
                'label' => 'ISF Insight (Grafik)',
                'route' => '/beranda',
                'desc' => 'Widget grafik dan sintesis data di kolom kiri beranda.',
                'default_visible' => true,
            ],
            [
                'key' => 'top_rank',
                'group' => 'Beranda',
                'group_route' => '/beranda',
                'label' => 'Top Rank Artikel',
                'route' => '/beranda',
                'desc' => 'Daftar peringkat artikel terpopuler pekan ini di kolom kiri beranda.',
                'default_visible' => true,
            ],
            [
                'key' => 'iklan',
                'group' => 'Beranda',
                'group_route' => '/beranda',
                'label' => 'Slot Iklan (Spanduk & Popup)',
                'route' => '/beranda',
                'desc' => 'Slot iklan spanduk sponsor di kolom kiri serta modal iklan popup beranda.',
                'default_visible' => true,
            ],
            [
                'key' => 'top_news',
                'group' => 'Beranda',
                'group_route' => '/beranda',
                'label' => 'Top News (Utama & Sekunder)',
                'route' => '/beranda',
                'desc' => 'Sorotan berita utama dan 2 berita sekunder di kolom tengah beranda.',
                'default_visible' => true,
            ],
            [
                'key' => 'media_sorotan',
                'group' => 'Beranda',
                'group_route' => '/beranda',
                'label' => 'Media Sorotan (Popular & Latest)',
                'route' => '/beranda',
                'desc' => 'Tab media video populer dan terbaru di kolom kanan beranda.',
                'default_visible' => true,
            ],
            [
                'key' => 'infografik',
                'group' => 'Beranda',
                'group_route' => '/beranda',
                'label' => 'Infografik Terbaru',
                'route' => '/beranda',
                'desc' => 'Deretan kartu infografik terbaru pada beranda.',
                'default_visible' => true,
            ],
            [
                'key' => 'politik',
                'group' => 'Beranda',
                'group_route' => '/beranda',
                'label' => "{$politikLabel} (Beranda)",
                'route' => '/beranda',
                'desc' => "Blok konten berita {$politikLabel} di bagian tengah-bawah beranda.",
                'default_visible' => true,
            ],
            [
                'key' => 'hukum',
                'group' => 'Beranda',
                'group_route' => '/beranda',
                'label' => "{$hukumLabel} (Beranda)",
                'route' => '/beranda',
                'desc' => "Blok konten {$hukumLabel} di bagian tengah-bawah beranda.",
                'default_visible' => true,
            ],
            [
                'key' => 'kebijakan',
                'group' => 'Beranda',
                'group_route' => '/beranda',
                'label' => "{$kebijakanLabel} (Beranda)",
                'route' => '/beranda',
                'desc' => "Blok konten {$kebijakanLabel} di bagian tengah-bawah beranda.",
                'default_visible' => true,
            ],
            [
                'key' => 'video',
                'group' => 'Beranda',
                'group_route' => '/beranda',
                'label' => 'Multimedia & Video Investigatif',
                'route' => '/beranda',
                'desc' => 'Blok unggulan multimedia dan daftar video investigatif di beranda.',
                'default_visible' => true,
            ],
            [
                'key' => 'pekan_ini',
                'group' => 'Beranda',
                'group_route' => '/beranda',
                'label' => 'Direktori Sosok',
                'route' => '/beranda',
                'desc' => 'Carousel 4 kartu 1:1 Direktori Sosok acak per kategori di bagian bawah beranda.',
                'default_visible' => true,
            ],

            // Menu Politik (dinamis mengikuti CMS Kategori)
            [
                'key' => 'politik_artikel',
                'group' => $politikLabel,
                'group_route' => $politikPath,
                'label' => "Daftar Artikel {$politikLabel}",
                'route' => $politikPath,
                'desc' => "Grid daftar artikel utama atau tampilan Sorotan di halaman {$politikPath}.",
                'default_visible' => true,
            ],
            [
                'key' => 'politik_peta_kursi',
                'group' => $politikLabel,
                'group_route' => $politikPath,
                'label' => 'Peta Kursi Parlemen',
                'route' => $politikPath,
                'desc' => "Widget komposisi kursi parlemen DPR RI di halaman {$politikPath}.",
                'default_visible' => true,
            ],
            [
                'key' => 'politik_tokoh',
                'group' => $politikLabel,
                'group_route' => $politikPath,
                'label' => 'Profil Tokoh Politik',
                'route' => $politikPath,
                'desc' => "Widget daftar profil tokoh pilihan di halaman {$politikPath}.",
                'default_visible' => true,
            ],

            // Menu Hukum (dinamis mengikuti CMS Kategori)
            [
                'key' => 'hukum_artikel',
                'group' => $hukumLabel,
                'group_route' => $hukumPath,
                'label' => "Sorotan & Daftar Artikel {$hukumLabel}",
                'route' => $hukumPath,
                'desc' => "Grid artikel di halaman {$hukumPath}.",
                'default_visible' => true,
            ],
            [
                'key' => 'hukum_timeline_kasus',
                'group' => $hukumLabel,
                'group_route' => $hukumPath,
                'label' => 'Linimasa / Timeline Kasus Hukum Besar',
                'route' => $hukumPath,
                'desc' => "Section linimasa kronologi kasus hukum besar di halaman {$hukumPath}.",
                'default_visible' => true,
            ],
            [
                'key' => 'hukum_opini_pakar',
                'group' => $hukumLabel,
                'group_route' => $hukumPath,
                'label' => 'Opini & Analisis Pakar Hukum',
                'route' => $hukumPath,
                'desc' => "Section kartu opini dan analisis dewan pakar di halaman {$hukumPath}.",
                'default_visible' => true,
            ],
            [
                'key' => 'hukum_glosarium',
                'group' => $hukumLabel,
                'group_route' => $hukumPath,
                'label' => 'Glosarium Hukum',
                'route' => "{$hukumPath}/glosarium",
                'desc' => "Section kamus istilah hukum interaktif di halaman {$hukumPath}/glosarium.",
                'default_visible' => true,
            ],

            // Menu Kebijakan Publik (dinamis mengikuti CMS Kategori)
            [
                'key' => 'kebijakan_artikel',
                'group' => $kebijakanLabel,
                'group_route' => $kebijakanPath,
                'label' => "Sorotan & Daftar Artikel {$kebijakanLabel}",
                'route' => $kebijakanPath,
                'desc' => "Grid artikel di halaman {$kebijakanPath}.",
                'default_visible' => true,
            ],
            [
                'key' => 'kebijakan_policy_brief',
                'group' => $kebijakanLabel,
                'group_route' => $kebijakanPath,
                'label' => 'Policy Brief & Rekomendasi Kebijakan',
                'route' => "{$kebijakanPath}/policy-brief",
                'desc' => "Section kartu Policy Brief dan rekomendasi kebijakan di {$kebijakanPath}/policy-brief.",
                'default_visible' => true,
            ],
            [
                'key' => 'kebijakan_insight',
                'group' => $kebijakanLabel,
                'group_route' => $kebijakanPath,
                'label' => "ISF Insight (Grafik) — {$kebijakanLabel}",
                'route' => "{$kebijakanPath}/isf-insight",
                'desc' => "Section slider grafik ISF Insight di {$kebijakanPath}/isf-insight.",
                'default_visible' => true,
            ],
            [
                'key' => 'kebijakan_database_peraturan',
                'group' => $kebijakanLabel,
                'group_route' => $kebijakanPath,
                'label' => 'Database Peraturan & Rekomendasi Kebijakan',
                'route' => "{$kebijakanPath}/database-peraturan",
                'desc' => "Section database peraturan JDIH & tautan resmi di {$kebijakanPath}/database-peraturan.",
                'default_visible' => true,
            ],

            // Menu Opini Publik (dinamis mengikuti CMS Kategori)
            [
                'key' => 'opini_sorotan',
                'group' => $opiniLabel,
                'group_route' => $opiniPath,
                'label' => "Sorotan {$opiniLabel}",
                'route' => $opiniPath,
                'desc' => "Section kartu utama Sorotan {$opiniLabel} di halaman {$opiniPath}.",
                'default_visible' => true,
            ],
            [
                'key' => 'opini_reader_poll',
                'group' => $opiniLabel,
                'group_route' => $opiniPath,
                'label' => 'Jajak Pendapat Pembaca (Reader Poll)',
                'route' => "{$opiniPath}/polling",
                'desc' => "Section polling pembaca interaktif di {$opiniPath}/polling.",
                'default_visible' => true,
            ],
            [
                'key' => 'opini_kutipan_publik',
                'group' => $opiniLabel,
                'group_route' => $opiniPath,
                'label' => 'Kutipan Publik Terpilih',
                'route' => "{$opiniPath}/kutipan",
                'desc' => "Section kutipan tokoh dan suara warga di {$opiniPath}/kutipan.",
                'default_visible' => true,
            ],
            [
                'key' => 'opini_member',
                'group' => $opiniLabel,
                'group_route' => $opiniPath,
                'label' => 'Artikel by Member Terkurasi',
                'route' => $opiniPath,
                'desc' => "Section kontribusi artikel member terkurasi di halaman {$opiniPath}.",
                'default_visible' => true,
            ],
            [
                'key' => 'opini_artikel_terbaru',
                'group' => $opiniLabel,
                'group_route' => $opiniPath,
                'label' => "Artikel Terbaru ({$opiniLabel})",
                'route' => $opiniPath,
                'desc' => "Section daftar artikel terbaru di bagian bawah halaman {$opiniPath}.",
                'default_visible' => true,
            ],

            // Menu Sosok (/sosok)
            [
                'key' => 'sosok_direktori',
                'group' => 'Sosok',
                'group_route' => '/sosok',
                'label' => 'Direktori Sosok Nasional',
                'route' => '/sosok',
                'desc' => 'Section daftar kartu direktori tokoh pada halaman /sosok.',
                'default_visible' => true,
            ],
            [
                'key' => 'sosok_biografi',
                'group' => 'Sosok',
                'group_route' => '/sosok',
                'label' => 'Biografi & Perjalanan Karier',
                'route' => '/sosok/{slug}',
                'desc' => 'Section narasi biografi pada halaman profil detail tokoh (/sosok/{slug}).',
                'default_visible' => true,
            ],
            [
                'key' => 'sosok_linimasa',
                'group' => 'Sosok',
                'group_route' => '/sosok',
                'label' => 'Linimasa Karier & Pengabdian Strategis',
                'route' => '/sosok/{slug}',
                'desc' => 'Section linimasa jabatan & pendidikan formal pada profil detail tokoh (/sosok/{slug}).',
                'default_visible' => true,
            ],
            [
                'key' => 'sosok_artikel_terkait',
                'group' => 'Sosok',
                'group_route' => '/sosok',
                'label' => 'Artikel Terkait Tokoh',
                'route' => '/sosok/{slug}',
                'desc' => 'Section daftar artikel tertaut pada tab Profil detail tokoh (/sosok/{slug}).',
                'default_visible' => true,
            ],
            [
                'key' => 'sosok_indeks',
                'group' => 'Sosok',
                'group_route' => '/sosok',
                'label' => 'Indeks Persepsi Publik & Jejak Kebijakan',
                'route' => '/sosok/{slug}/analisis',
                'desc' => 'Section analisis ISF, Policy Matrix, dan rating ulasan pembaca pada detail tokoh.',
                'default_visible' => true,
            ],
            [
                'key' => 'sosok_berita',
                'group' => 'Sosok',
                'group_route' => '/sosok',
                'label' => 'Feed Berita & Liputan Media Terkait',
                'route' => '/sosok/{slug}/berita',
                'desc' => 'Section feed berita pada tab Berita detail tokoh (/sosok/{slug}/berita).',
                'default_visible' => true,
            ],
            [
                'key' => 'sosok_jejaring',
                'group' => 'Sosok',
                'group_route' => '/sosok',
                'label' => 'Tokoh Eksekutif & Tokoh Legislatif',
                'route' => '/sosok/{slug}',
                'desc' => 'Section relasi Tokoh Eksekutif dan Legislatif pada halaman detail tokoh.',
                'default_visible' => true,
            ],
        ];

        $appendSubcategories($items, $politikCat?->id, $politikLabel, $politikPath);
        $appendSubcategories($items, $hukumCat?->id, $hukumLabel, $hukumPath);
        $appendSubcategories($items, $kebijakanCat?->id, $kebijakanLabel, $kebijakanPath, ['kesehatan', 'pertahanan', 'lingkungan', 'kebijakan-kesehatan', 'kebijakan-pertahanan', 'kebijakan-lingkungan']);
        $appendSubcategories($items, $opiniCat?->id, $opiniLabel, $opiniPath, ['op-ed', 'editorial', 'surat-pembaca', 'opini-op-ed', 'opini-editorial', 'opini-surat-pembaca']);

        // Tambahkan kategori induk kustom dari CMS Kategori secara dinamis (mengikuti nama & slug terkini).
        try {
            $builtinSlugs = ['politik', 'hukum', 'kebijakan', 'kebijakan-publik', 'opini', 'opini-publik', 'survei', 'ruu', 'ekonomi'];
            $customCats = Category::query()
                ->terbit()
                ->whereNull('parent_id')
                ->where(function ($q) {
                    $q->whereNull('rubrik_key')
                        ->orWhereNotIn('rubrik_key', IsfRubrik::keys());
                })
                ->orderBy('order', 'asc')
                ->orderBy('id', 'asc')
                ->get(['id', 'name', 'slug']);

            foreach ($customCats as $cat) {
                $slug = strtolower(trim((string) $cat->slug));
                if ($slug === '' || in_array($slug, $builtinSlugs, true)) {
                    continue;
                }
                $routePath = '/' . ltrim($slug, '/');
                $items[] = [
                    'key' => "kategori_{$cat->id}",
                    'group' => $cat->name,
                    'group_route' => $routePath,
                    'label' => "Daftar Artikel {$cat->name}",
                    'route' => $routePath,
                    'desc' => "Grid daftar artikel untuk menu {$cat->name} pada rute {$routePath}.",
                    'default_visible' => true,
                ];
                $appendSubcategories($items, $cat->id, $cat->name, $routePath);
            }
        } catch (\Throwable) {
            // Abaikan saat skema kategori belum siap
        }

        // Halaman Lain & Footer
        $items[] = [
            'key' => 'halaman_infografik',
            'group' => 'Halaman Lain & Footer',
            'group_route' => '/infografik',
            'label' => 'Infografik',
            'route' => '/infografik',
            'desc' => 'Section daftar kartu infografik pada halaman /infografik.',
            'default_visible' => true,
        ];
        $items[] = [
            'key' => 'halaman_media',
            'group' => 'Halaman Lain & Footer',
            'group_route' => '/media',
            'label' => 'Multimedia & Video',
            'route' => '/media',
            'desc' => 'Section daftar tayangan multimedia & video pada halaman /media.',
            'default_visible' => true,
        ];
        $items[] = [
            'key' => 'halaman_insight',
            'group' => 'Halaman Lain & Footer',
            'group_route' => '/insight',
            'label' => 'ISF Insight',
            'route' => '/insight',
            'desc' => 'Section arsip grafik ISF Insight pada halaman /insight.',
            'default_visible' => true,
        ];
        $items[] = [
            'key' => 'halaman_survei',
            'group' => 'Halaman Lain & Footer',
            'group_route' => $surveiPath,
            'label' => $surveiLabel,
            'route' => $surveiPath,
            'desc' => "Section katalog {$surveiLabel} pada halaman {$surveiPath}.",
            'default_visible' => true,
        ];
        $items[] = [
            'key' => 'footer_section',
            'group' => 'Halaman Lain & Footer',
            'group_route' => '/',
            'label' => 'Footer Situs Publik',
            'route' => '/',
            'desc' => 'Tampilkan atau sembunyikan blok footer di seluruh halaman publik.',
            'default_visible' => true,
        ];

        return $items;
    }

    /**
     * Peta boolean visibilitas konten landing page [key => bool] (default true jika belum diatur).
     *
     * @return array<string, bool>
     */
    public static function landingContentVisibility(): array
    {
        $saved = Setting::get('landing_content_acl', []);
        $map = [];
        foreach (self::landingContentItems() as $item) {
            $key = $item['key'];
            $map[$key] = array_key_exists($key, $saved)
                ? (bool) $saved[$key]
                : (bool) $item['default_visible'];
        }

        return $map;
    }
    /**
     * Show Role-based ACL & Default ACL Role settings (plus legacy users prop for compatibility).
     */
    public function index(Request $request): Response
    {
        $actor = $request->user();
        $isSuperAdmin = $actor?->hasRole('super-admin') ?? false;

        // Hierarki ACL:
        // - Super Admin dapat mengedit Admin & Member
        // - Admin hanya dapat mengedit role di bawahnya (Member)
        // - Role 'user' adalah pembaca non-CMS sehingga tidak memiliki toggle modul CMS
        $rolesQuery = Role::where('guard_name', 'web')
            ->whereNotIn('name', ['super-admin', 'user']);

        if (! $isSuperAdmin) {
            $rolesQuery->where('name', '!=', 'admin');
        }

        $roles = $rolesQuery
            ->withCount('users')
            ->orderBy('name', 'asc')
            ->get()
            ->map(function (Role $role) {
                $roleDefault = User::defaultFeatures($role->name);
                $defaultFeatures = User::decodeRoleFeatures($role->default_features ?? null);
                $effectiveDefault = $defaultFeatures ?? $roleDefault;
                $activeFeatures = User::decodeRoleFeatures($role->active_features ?? null) ?? $effectiveDefault;

                $defaultCrud = User::mergeCrudPermissions(
                    $effectiveDefault,
                    User::decodeCrudPermissions($role->default_crud_permissions ?? null)
                );
                $activeCrud = User::mergeCrudPermissions(
                    $activeFeatures,
                    User::decodeCrudPermissions($role->active_crud_permissions ?? ($role->default_crud_permissions ?? null))
                );

                $sortedActive = $activeFeatures;
                $sortedDefault = $effectiveDefault;
                sort($sortedActive);
                sort($sortedDefault);

                return [
                    'id' => $role->id,
                    'name' => $role->name,
                    'users_count' => $role->users_count,
                    'active_features' => $activeFeatures,
                    'default_features' => $effectiveDefault,
                    'active_crud_permissions' => $activeCrud,
                    'default_crud_permissions' => $defaultCrud,
                    'is_custom_default' => is_array($defaultFeatures),
                    'is_modified_from_default' => $sortedActive !== $sortedDefault || $activeCrud !== $defaultCrud,
                ];
            })
            ->values();

        $users = User::withoutRole('super-admin')
            ->with('roles')
            ->latest()
            ->get()
            ->map(function ($u) {
                return [
                    'id' => $u->id,
                    'name' => $u->name,
                    'email' => $u->email,
                    'roles' => $u->getRoleNames()->values(),
                    'allowed_features' => $u->features(),
                ];
            });

        $visibilityMap = self::landingContentVisibility();
        $landingContents = array_map(function (array $item) use ($visibilityMap) {
            return [
                'key' => $item['key'],
                'group' => $item['group'] ?? 'Lainnya',
                'group_route' => $item['group_route'] ?? '',
                'label' => $item['label'],
                'route' => $item['route'] ?? '',
                'desc' => $item['desc'],
                'visible' => (bool) ($visibilityMap[$item['key']] ?? true),
            ];
        }, self::landingContentItems());

        return Inertia::render('Cms/Acl/Index', [
            'landingContents' => $landingContents,
            'roles' => $roles,
            'users' => $users,
        ]);
    }

    /**
     * Toggle visibilitas (show/hide) salah satu blok konten Landing Page.
     */
    public function toggleLandingContent(Request $request)
    {
        $items = self::landingContentItems();
        $allowedKeys = array_column($items, 'key');
        $validated = $request->validate([
            'key' => ['required', 'string', Rule::in($allowedKeys)],
        ]);

        $key = $validated['key'];
        $visibility = self::landingContentVisibility();
        $nextVisible = ! (bool) ($visibility[$key] ?? true);
        $visibility[$key] = $nextVisible;

        Setting::put('landing_content_acl', $visibility);
        IsfCacheService::clearAll();

        $label = collect($items)->firstWhere('key', $key)['label'] ?? $key;
        $statusText = $nextVisible ? 'ditampilkan' : 'disembunyikan';

        return redirect()->route('cms.acl.index')
            ->with('success', "Konten landing page \"{$label}\" berhasil {$statusText}.");
    }

    /**
     * Toggle a single feature for a Role (updates role active_features & syncs users of that role).
     */
    public function toggleRole(Request $request, Role $role)
    {
        $this->authorizeRoleMutation($request, $role);

        $request->validate([
            'feature' => ['required', 'string', Rule::in(User::ISF_FEATURES)],
        ]);

        $feature = $request->input('feature');
        $current = User::decodeRoleFeatures($role->active_features ?? null)
            ?? User::decodeRoleFeatures($role->default_features ?? null)
            ?? User::defaultFeatures($role->name);
        $currentCrud = User::decodeCrudPermissions($role->active_crud_permissions ?? ($role->default_crud_permissions ?? null));

        if (in_array($feature, $current, true)) {
            $updated = array_values(array_diff($current, [$feature]));
            unset($currentCrud[$feature]);
            $status = 'dinonaktifkan';
        } else {
            $updated = array_values(array_unique(array_merge($current, [$feature])));
            $currentCrud[$feature] = $currentCrud[$feature] ?? ['create' => true, 'edit' => true, 'delete' => true];
            $status = 'diaktifkan';
        }

        $mergedCrud = User::mergeCrudPermissions($updated, $currentCrud);
        $this->persistRoleActiveFeatures($role, $updated, $mergedCrud);

        return redirect()->route('cms.acl.index')
            ->with('success', "Fitur \"{$feature}\" berhasil {$status} untuk role {$role->name}.");
    }

    /**
     * Toggle a CRUD action ('create' | 'edit' | 'delete') for an active feature on a Role.
     */
    public function toggleRoleAction(Request $request, Role $role)
    {
        $this->authorizeRoleMutation($request, $role);

        $validated = $request->validate([
            'feature' => ['required', 'string', Rule::in(User::ISF_FEATURES)],
            'action' => ['required', 'string', Rule::in(User::CRUD_ACTIONS)],
        ]);

        $feature = $validated['feature'];
        $action = $validated['action'];

        $current = User::decodeRoleFeatures($role->active_features ?? null)
            ?? User::decodeRoleFeatures($role->default_features ?? null)
            ?? User::defaultFeatures($role->name);

        if (! in_array($feature, $current, true)) {
            return redirect()->route('cms.acl.index')
                ->with('error', 'Aktifkan modul terlebih dahulu sebelum mengatur akses Create/Edit/Delete.');
        }

        $currentCrud = User::mergeCrudPermissions(
            $current,
            User::decodeCrudPermissions($role->active_crud_permissions ?? ($role->default_crud_permissions ?? null))
        );

        $nextValue = ! ((bool) ($currentCrud[$feature][$action] ?? true));
        $currentCrud[$feature][$action] = $nextValue;

        $this->persistRoleActiveFeatures($role, $current, $currentCrud);

        $actionLabel = match ($action) {
            'create' => 'Create',
            'edit' => 'Edit',
            'delete' => 'Delete',
        };
        $status = $nextValue ? 'diaktifkan' : 'dinonaktifkan';

        return redirect()->route('cms.acl.index')
            ->with('success', "Akses {$actionLabel} pada \"{$feature}\" berhasil {$status} untuk role {$role->name}.");
    }

    /**
     * Save Default ACL Role configuration (inherited by newly created/registered users of that role).
     */
    public function updateRoleDefaults(Request $request, Role $role)
    {
        $this->authorizeRoleMutation($request, $role);

        $validated = $request->validate([
            'features' => ['present', 'array'],
            'features.*' => ['string', Rule::in(User::ISF_FEATURES)],
            'crud_permissions' => ['nullable', 'array'],
        ]);

        $features = array_values(array_unique($validated['features']));
        $existingDefaultCrud = User::decodeCrudPermissions($role->default_crud_permissions ?? null);
        $incomingCrud = is_array($validated['crud_permissions'] ?? null)
            ? User::decodeCrudPermissions($validated['crud_permissions'])
            : $existingDefaultCrud;
        $mergedCrud = User::mergeCrudPermissions($features, $incomingCrud);

        $role->forceFill([
            'default_features' => json_encode($features),
            'default_crud_permissions' => json_encode($mergedCrud),
        ])->save();

        return redirect()->route('cms.acl.index')
            ->with('success', "Default ACL untuk role \"{$role->name}\" berhasil disimpan.");
    }

    /**
     * Reset a Role's active ACL back to its configured Default ACL Role (and sync users of that role).
     */
    public function resetRole(Request $request, Role $role)
    {
        $this->authorizeRoleMutation($request, $role);

        $defaultFeatures = User::decodeRoleFeatures($role->default_features ?? null);
        $targetFeatures = $defaultFeatures ?? User::defaultFeatures($role->name);
        $rawDefaultCrud = User::decodeCrudPermissions($role->default_crud_permissions ?? null);
        $targetCrud = User::mergeCrudPermissions($targetFeatures, $rawDefaultCrud);

        $role->forceFill([
            'active_features' => is_array($defaultFeatures) ? json_encode($defaultFeatures) : null,
            'active_crud_permissions' => ! empty($rawDefaultCrud) ? json_encode($targetCrud) : null,
        ])->save();

        User::role($role->name)->each(function (User $u) use ($targetFeatures, $targetCrud) {
            if (! $u->hasRole('super-admin')) {
                $u->update([
                    'allowed_features' => $targetFeatures,
                    'crud_permissions' => $targetCrud,
                ]);
            }
        });

        return redirect()->route('cms.acl.index')
            ->with('success', "ACL role \"{$role->name}\" berhasil direset ke Default ACL.");
    }

    /**
     * Toggle a specific feature for a standard user (kept for backward compatibility).
     */
    public function toggle(Request $request, User $user)
    {
        $actor = $request->user();
        if ($user->hasRole('super-admin')) {
            abort(403, 'Hak akses super-admin tidak dapat diubah.');
        }
        if (! $actor || (! $actor->hasRole('super-admin') && ($user->hasRole('admin') || (int) $user->id === (int) $actor->id))) {
            abort(403, 'Hanya Super Admin yang berwenang mengubah ACL akun Admin atau akun sendiri.');
        }

        $request->validate([
            'feature' => ['required', 'string', Rule::in(User::ISF_FEATURES)],
        ]);

        $feature = $request->input('feature');
        $features = $user->features();

        if (in_array($feature, $features, true)) {
            $features = array_values(array_diff($features, [$feature]));
            $status = 'dinonaktifkan';
        } else {
            $features[] = $feature;
            $status = 'diaktifkan';
        }

        $user->update(['allowed_features' => $features]);

        return redirect()->route('cms.acl.index')
            ->with('success', "Fitur \"{$feature}\" berhasil {$status} untuk pengguna {$user->name}.");
    }

    /**
     * Persist active_features & active_crud_permissions on the Role row and sync users with that role.
     *
     * @param list<string> $features
     * @param array<string, array{create: bool, edit: bool, delete: bool}>|null $crudPermissions
     */
    private function persistRoleActiveFeatures(Role $role, array $features, ?array $crudPermissions = null): void
    {
        $crud = $crudPermissions ?? User::mergeCrudPermissions(
            $features,
            User::decodeCrudPermissions($role->active_crud_permissions ?? ($role->default_crud_permissions ?? null))
        );

        $role->forceFill([
            'active_features' => json_encode($features),
            'active_crud_permissions' => json_encode($crud),
        ])->save();

        User::role($role->name)->each(function (User $u) use ($features, $crud) {
            if (! $u->hasRole('super-admin')) {
                $u->update([
                    'allowed_features' => $features,
                    'crud_permissions' => $crud,
                ]);
            }
        });
    }

    /**
     * Cegah non-super-admin (termasuk role admin) mengubah ACL role super-admin atau admin.
     */
    private function authorizeRoleMutation(Request $request, Role $role): void
    {
        if ($role->name === 'super-admin') {
            abort(403, 'Hak akses super-admin tidak dapat diubah.');
        }

        if ($role->name === 'admin' && ! $request->user()?->hasRole('super-admin')) {
            abort(403, 'Hanya Super Admin yang berwenang mengubah ACL role Admin.');
        }
    }
}
