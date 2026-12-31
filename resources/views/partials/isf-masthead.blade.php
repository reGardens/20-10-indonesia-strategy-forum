{{--
  Pre-rendered Masthead Header for ISF Public Pages.
  NOTE PENTING: JANGAN UBAH CLASS .isf-masthead, .isf-wordmark-*, ATAU md:min-w-[140px] xl:min-w-[220px] TANPA MENYAMAKANNYA DI IsfHeader.vue DAN BAGIAN 5 resources/css/isf.css. KETIDAKSINKRONAN AKAN MEMBUAT JUDUL HEADER GLITCH / MENU BERGESER SAAT REFRESH.
--}}
@php
    // = isMemberRoute di IsfHeader.vue: /anggota* menampilkan label "Portal Anggota" + notifikasi & avatar (bukan Login).
    $isfMember = request()->is('anggota*');
    // = isLoggedIn di IsfHeader.vue (GET /api/isf/me): user login → avatar + nama + Keluar di semua halaman.
    $isfAuthUser = auth()->user();
    // Avatar & nama hanya untuk user yang benar-benar login (tamu di /anggota → tombol Login, tanpa nama contoh).
    $isfShowMemberArea = (bool) $isfAuthUser;
    $isfMemberName = $isfAuthUser ? trim((string) $isfAuthUser->name) : '';
    // = memberInitials di IsfHeader.vue
    $isfMemberInitials = collect(preg_split('/\s+/', trim($isfMemberName)))->filter()->take(2)
        ->map(fn ($p) => mb_strtoupper(mb_substr($p, 0, 1)))->implode('') ?: 'A';
    $isfIhsgData = $isfIhsg ?? \App\Services\Isf\SectorsIhsgService::defaultData();
    $isfIhsgTrendClass = match ($isfIhsgData['ihsg_trend'] ?? 'up') {
        'down' => 'text-red-400',
        'flat' => 'text-neutral-300',
        default => 'text-emerald-400',
    };
@endphp
{{-- Style header ini ada di resources/css/isf.css (bagian 5. Header saat loading). --}}

<!-- Spacer div: ensures page content is never covered by fixed header -->
<div
    id="isf-ssr-spacer"
    aria-hidden="true"
    class="isf-header-spacer w-full shrink-0"
    style="overflow-anchor: none;"
></div>

<header class="isf-header fixed top-0 left-0 right-0 z-50 w-full bg-isf-navy text-white flex flex-col" style="background-color: #0B1220; color: #ffffff; overflow-anchor: none;">
    <!-- Masthead Row: identik 1:1 dengan IsfHeader.vue agar tidak glitch/geser saat refresh -->
    <div class="isf-masthead isf-masthead--row3 isf-ssr-masthead mx-auto w-full max-w-[1920px] flex items-center justify-between gap-2.5 sm:gap-4 lg:gap-5 px-4 sm:px-6 md:px-8 xl:px-12 shrink-0">
        <!-- Sisi Kiri (tablet/desktop >= sm): Icon ISF dekat divider kiri + MENCERDASKAN INDONESIA -->
        <div class="isf-side isf-side--left hidden sm:flex flex-col items-end justify-center sm:w-[145px] lg:w-[205px] xl:w-[240px] text-right font-ui select-none shrink-0">
            <div class="isf-side-date-group flex flex-col items-end">
                <a href="/beranda" aria-label="Indonesia Strategy Forum" class="inline-flex items-center shrink-0">
                    <img src="/images/isf/ISF-Logo-Header.png" alt="ISF" class="isf-masthead-icon h-7 lg:h-8 xl:h-9 w-auto object-contain" />
                </a>
                <span class="mt-1 text-[9px] lg:text-[10px] font-bold tracking-[0.08em] text-neutral-300 uppercase whitespace-nowrap leading-tight">
                    MENCERDASKAN INDONESIA
                </span>
            </div>
        </div>

        <!-- Divider Kiri Branding (lg+) -->
        <span aria-hidden="true" class="isf-masthead-divider hidden lg:block w-px self-stretch my-1.5 bg-white/10 shrink-0"></span>

        <!-- Tengah: Mobile (<sm) tampil [Logo ISF | Indonesia / Strategy / Forum]; Desktop (>=sm) 4.35rem UPPERCASE -->
        <a href="/beranda" class="isf-wordmark group mx-auto flex flex-1 items-center justify-center min-w-0 text-center leading-none no-underline">
            <div class="isf-title flex items-center justify-center select-none max-w-full min-w-0">
                <div class="isf-wordmark-row3 flex items-center justify-center gap-x-2.5 sm:gap-x-0 max-w-full min-w-0">
                    <img src="/images/isf/ISF-Logo-Header.png" alt="ISF" class="isf-mobile-wordmark-icon sm:hidden h-10 w-auto object-contain shrink-0" />
                    <span aria-hidden="true" class="sm:hidden w-px self-stretch my-0.5 bg-white/10 shrink-0"></span>
                    <span class="isf-wordmark-name flex flex-col justify-between text-left sm:text-center font-black sm:font-bold text-[16px] leading-[1.02] sm:text-[1.6rem] md:text-[2.05rem] lg:text-[2.55rem] xl:text-[3.15rem] 2xl:text-[3.8rem] sm:leading-[0.78] sm:pt-0 sm:pb-[0.08em] text-white font-dinish uppercase tracking-[1.2px] sm:tracking-[1.5px] sm:flex-row sm:items-center sm:justify-center sm:gap-x-3 sm:whitespace-nowrap"><span class="font-dinish">Indonesia</span> <span class="font-dinish">Strategy</span> <span class="font-dinish">Forum</span></span>
                </div>
            </div>
        </a>

        <!-- Divider Kanan Branding (lg+) -->
        <span aria-hidden="true" class="isf-masthead-divider hidden lg:block w-px self-stretch my-1.5 bg-white/10 shrink-0"></span>

        <!-- Sisi Kanan Masthead (sm+): USD/IDR di atas IHSG rata kiri; saat scroll IHSG tetap tampil -->
        <div class="isf-masthead-right isf-side isf-side--right hidden sm:flex flex-col items-start justify-center sm:w-[145px] lg:w-[205px] xl:w-[240px] text-left font-ui select-none shrink-0">
            <div class="isf-side-subrow text-[10px] sm:text-[11px] lg:text-[12px] font-semibold text-neutral-300 tracking-[0.04em] whitespace-nowrap leading-tight">
                USD/IDR {{ $isfIhsgData['usd_idr_value'] ?? '15.620' }}
            </div>
            <div class="text-[10px] sm:text-[11px] lg:text-[12px] font-semibold text-neutral-200 tracking-[0.04em] whitespace-nowrap leading-tight mt-0.5">
                IHSG {{ $isfIhsgData['ihsg_value'] ?? '7.450' }} <span class="{{ $isfIhsgTrendClass }} font-bold">({{ $isfIhsgData['ihsg_change'] ?? '+0.3%' }})</span>
            </div>
        </div>
    </div>

    <!-- Red Line (4px) -->
    <div class="h-[4px] w-full bg-isf-red shrink-0"></div>

    <!-- Navigation Menu Bar -->
    <div class="isf-nav-row border-b border-neutral-800 bg-isf-navy shrink-0">
        <!-- Tanggal di bawah garis merah pada tablet (< lg), disembunyikan di mobile (< sm) -->
        <div class="hidden sm:block lg:hidden border-b border-white/10 px-4 sm:px-6 py-1 text-center font-ui text-[10px] font-bold tracking-[0.08em] text-neutral-300 uppercase">
            {{ strtoupper(\Carbon\Carbon::now()->locale('id')->isoFormat('dddd, D MMMM Y')) }}
        </div>
        <div class="mx-auto w-full max-w-[1920px] flex items-center justify-between gap-3 lg:gap-5 px-4 sm:px-6 md:px-8 xl:px-12 py-1.5">
            <!-- Hamburger HANYA di mobile (< lg) -->
            <div class="isf-ssr-burger flex lg:hidden items-center justify-start shrink-0">
                <button type="button" aria-label="Buka menu" class="inline-flex h-8 w-8 sm:h-9 sm:w-9 shrink-0 items-center justify-center rounded-md border border-white/10 text-white">
                    <svg class="h-4 w-4 sm:h-5 sm:w-5 shrink-0" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true" focusable="false">
                        <path d="M3 6h18M3 12h18M3 18h18" />
                    </svg>
                </button>
            </div>

            <!-- Tanggal di bawah garis merah sisi kiri desktop (lg+): kanan rata dengan Logo ISF & MENCERDASKAN INDONESIA -->
            <div class="isf-ssr-side hidden lg:flex items-center justify-end lg:w-[205px] xl:w-[240px] text-right shrink-0">
                <span class="font-ui text-[10px] font-bold tracking-[0.08em] text-neutral-300 uppercase whitespace-nowrap">
                    {{ strtoupper(\Carbon\Carbon::now()->locale('id')->isoFormat('dddd, D MMMM Y')) }}
                </span>
            </div>

            <!-- Spacer penyeimbang lebar divider kiri -->
            <span aria-hidden="true" class="hidden lg:block w-px shrink-0"></span>

            <!-- Kelompok 2: Nav Menu Links -->
            <nav aria-label="Navigasi utama" class="isf-no-scrollbar min-w-0 flex-1 overflow-x-auto overflow-y-hidden lg:overflow-visible px-1 sm:px-2 flex items-center">
                <ul class="mx-auto flex items-center gap-x-3 sm:gap-x-4 xl:gap-x-5 py-0.5 font-ui text-[12px] sm:text-[13px] font-semibold xl:text-[14px] uppercase tracking-[0.04em] whitespace-nowrap shrink-0">
                    @php
                        $isfPath = '/' . trim(request()->path(), '/');
                        if ($isfPath === '/') { $isfPath = '/beranda'; }
                        $isfNavGroups = [
                            [
                                ['label' => 'Beranda', 'to' => '/beranda', 'hasChildren' => false],
                                ['label' => 'Politik', 'to' => '/politik', 'hasChildren' => true],
                                ['label' => 'Hukum', 'to' => '/hukum', 'hasChildren' => true],
                                ['label' => 'Kebijakan Publik', 'to' => '/kebijakan-publik', 'hasChildren' => true],
                                ['label' => 'Sosok', 'to' => '/sosok', 'hasChildren' => true],
                                ['label' => 'Media', 'to' => '/media', 'hasChildren' => true],
                                ['label' => 'Opini Publik', 'to' => '/opini-publik', 'hasChildren' => true],
                                ['label' => 'Survei', 'to' => '/survei', 'hasChildren' => false],
                            ],
                            [['label' => 'Member', 'to' => '/anggota', 'hasChildren' => false]],
                        ];
                        if (! empty($isfNavigation ?? null)) {
                            $isfFromCms = [[], []];
                            foreach ($isfNavigation as $isfItem) {
                                if (! is_array($isfItem) || ! isset($isfItem['label'], $isfItem['to'])) {
                                    continue;
                                }
                                $isfGroupKey = ($isfItem['group'] ?? 'rubrik') === 'fitur' ? 1 : 0;
                                $isfFromCms[$isfGroupKey][] = [
                                    'label' => (string) $isfItem['label'],
                                    'to' => (string) $isfItem['to'],
                                    'hasChildren' => ! empty($isfItem['children']),
                                ];
                            }
                            if (count($isfFromCms[0]) + count($isfFromCms[1]) > 0) {
                                $isfNavGroups = array_values(array_filter($isfFromCms, fn ($g) => count($g) > 0));
                            }
                        }
                    @endphp
                    @foreach ($isfNavGroups as $isfGroupIndex => $isfGroup)
                        @if ($isfGroupIndex > 0)
                    <li aria-hidden="true" class="mx-1 h-3.5 w-px bg-neutral-700 shrink-0"></li>
                        @endif
                        @foreach ($isfGroup as $isfNavItem)
                            @php
                                $isfLabel = $isfNavItem['label'];
                                $isfTo = $isfNavItem['to'];
                                $isfHasChildren = $isfNavItem['hasChildren'];
                                $isfIsActive = $isfTo !== '#' && ($isfTo === $isfPath || str_starts_with($isfPath, $isfTo . '/'));
                            @endphp
                    <li class="relative flex items-center shrink-0">
                        <a href="{{ $isfTo }}" class="inline-flex items-center gap-1 whitespace-nowrap py-1 leading-none border-b-2 {{ $isfIsActive ? '!border-isf-red !text-white font-bold' : 'border-transparent text-neutral-300' }}">
                            <span>{{ $isfLabel }}</span>
                            @if ($isfHasChildren)
                            <svg class="hidden lg:inline-block h-3.5 w-3.5 opacity-90 shrink-0" width="14" height="14" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.25" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M5.5 8 10 12.5 14.5 8" />
                            </svg>
                            @endif
                        </a>
                    </li>
                        @endforeach
                    @endforeach
                </ul>
            </nav>

            <!-- Spacer penyeimbang lebar divider kanan -->
            <span aria-hidden="true" class="hidden lg:block w-px shrink-0"></span>

            <!-- Sisi Kanan Nav Row: Lonceng, Profil/Masuk & Search sejajar kiri dengan USD/IDR & IHSG -->
            <div class="flex items-center justify-end lg:justify-start gap-1.5 sm:gap-2.5 lg:w-[205px] xl:w-[240px] shrink-0">
                @if ($isfShowMemberArea)
                <button type="button" aria-label="Notifikasi" title="Notifikasi" class="inline-flex h-8 w-8 sm:h-9 sm:w-9 shrink-0 items-center justify-center rounded-md border border-white/10 text-white">
                    <svg class="h-4 w-4 sm:h-5 sm:w-5 shrink-0" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true" focusable="false">
                        <path d="M10 5a2 2 0 1 1 4 0a7 7 0 0 1 4 6v3a4 4 0 0 0 2 3h-16a4 4 0 0 0 2 -3v-3a7 7 0 0 1 4 -6" />
                        <path d="M9 17v1a3 3 0 0 0 6 0v-1" />
                    </svg>
                </button>
                @php $isfAvatarUrl = $isfAuthUser?->avatar_url ? (string) $isfAuthUser->avatar_url : ''; @endphp
                <button type="button" aria-haspopup="menu" aria-expanded="false" aria-label="Menu akun {{ $isfMemberName }}" title="{{ $isfMemberName }}" class="inline-flex h-7 w-7 sm:h-8 sm:w-8 shrink-0 items-center justify-center overflow-hidden rounded-xs bg-isf-red text-[10px] sm:text-xs font-bold text-white tracking-wider shadow-xs">@if($isfAvatarUrl)<img src="{{ $isfAvatarUrl }}" alt="{{ $isfMemberName }}" class="h-full w-full object-cover" />@else{{ $isfMemberInitials }}@endif</button>
                @else
                <a href="/login?redirect=/beranda" class="isf-ssr-login whitespace-nowrap font-ui text-[10px] md:text-[12px] font-bold uppercase tracking-[0.1em] rounded-md border border-white/30 px-2.5 py-1 text-white shadow-2xs">Masuk</a>
                @endif
                <button type="button" aria-label="Buka pencarian" class="inline-flex h-8 w-8 sm:h-9 sm:w-9 shrink-0 items-center justify-center rounded-md border border-white/10 text-white">
                    <svg class="h-4 w-4 sm:h-5 sm:w-5 shrink-0" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true" focusable="false">
                        <circle cx="11" cy="11" r="6.5" />
                        <path d="m16 16 4.5 4.5" />
                    </svg>
                </button>
            </div>
        </div>
    </div>
</header>
