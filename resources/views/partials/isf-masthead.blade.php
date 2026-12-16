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
@endphp
{{-- Style header ini ada di resources/css/isf.css (bagian 5. Header saat loading). --}}

<!-- Spacer div: ensures page content is never covered by fixed header -->
<div
    id="isf-ssr-spacer"
    aria-hidden="true"
    class="isf-header-spacer w-full shrink-0"
    style="overflow-anchor: none;"
></div>

<header class="isf-header fixed top-0 left-0 right-0 z-50 w-full bg-isf-navy text-white" style="position: fixed; top: 0; left: 0; right: 0; z-index: 50; background-color: #0B1220; color: #ffffff; overflow-anchor: none;">
    <!-- Masthead Row: Centered brand wordmark with left & right editorial widgets -->
    <!-- Wrapper tanpa border: header Vue tidak punya garis 1px di sini (tinggi shell harus = spacer). -->
    <div>
        <div class="isf-masthead isf-ssr-masthead w-full flex items-center justify-between px-4 sm:px-6 md:px-8 xl:px-12" style="display: flex; align-items: center; justify-content: space-between;">
            <!-- Sisi Kiri: Editorial Date & Location Metadata -->
            <div class="isf-ssr-side flex-col items-start justify-center min-w-[220px] xl:min-w-[260px] text-left font-ui select-none shrink-0" style="flex-direction: column; align-items: flex-start; text-align: left; font-family: 'DINish', 'Helvetica Neue', Helvetica, Arial, sans-serif;">
                <span class="text-[10px] font-bold tracking-[0.12em] text-neutral-300 uppercase whitespace-nowrap" style="font-size: 10px; font-weight: 700; letter-spacing: 0.12em; color: #d4d4d4; text-transform: uppercase; white-space: nowrap;">
                    {{ strtoupper(\Carbon\Carbon::now()->locale('id')->isoFormat('dddd, D MMMM Y')) }}
                </span>
                <span class="text-[10px] tracking-[0.08em] text-neutral-400 mt-0.5 whitespace-nowrap" style="font-size: 10px; letter-spacing: 0.08em; color: #a3a3a3; margin-top: 2px; white-space: nowrap;">
                    Jakarta, Indonesia • Edisi Digital
                </span>
            </div>

            <!-- Tengah: Centered brand wordmark (Row 3 Permanen) -->
            <a href="/beranda" class="isf-wordmark group mx-auto flex items-center justify-center min-w-0 text-center leading-none no-underline" style="display: grid; place-items: center; text-decoration: none; line-height: 1; font-family: 'DINish', 'Helvetica Neue', Helvetica, Arial, sans-serif;">
                <!-- Row 3: ISF di samping Indonesia Strategy Forum inline seukuran ISF -->
                <div id="isf-ssr-row3" class="isf-wordmark-row3 inline-flex items-stretch sm:items-center justify-center gap-x-2.5 sm:gap-x-3.5 md:gap-x-4 xl:gap-x-5 max-w-full select-none">
                    <span class="isf-wordmark-isf isf-ssr-isf text-[65px] font-black text-isf-red font-dinish leading-[0.82] sm:leading-[0.9] tracking-tight shrink-0 flex items-center" style="font-family: 'DINish', 'Helvetica Neue', Helvetica, Arial, sans-serif; color: #E10600;">ISF</span>
                    <span aria-hidden="true" class="isf-wordmark-divider isf-ssr-divider w-px bg-white/30 self-stretch my-[2px] sm:self-auto sm:my-0 sm:h-11 md:h-12 xl:h-[3.2rem] shrink-0" style="width: 1px; background-color: rgba(255, 255, 255, 0.3); flex-shrink: 0;"></span>
                    <span class="isf-wordmark-name isf-ssr-name flex flex-col justify-between text-left font-black sm:font-bold text-[16px] leading-[1.02] sm:text-[2.15rem] md:text-[2.8rem] xl:text-[3.4rem] sm:leading-none text-white font-dinish uppercase sm:normal-case tracking-[1.2px] sm:tracking-[1.5px] sm:flex-row sm:items-center sm:gap-x-2.5 sm:whitespace-nowrap shrink-0 py-[1px] sm:py-0 sm:pt-[0.04em]" style="font-family: 'DINish', 'Helvetica Neue', Helvetica, Arial, sans-serif; color: #ffffff;"><span class="font-dinish">Indonesia</span> <span class="font-dinish">Strategy</span> <span class="font-dinish">Forum</span></span>
                </div>
            </a>

            <!-- Sisi Kanan: Financial & Policy Index Indicator -->
            <div class="isf-ssr-side flex-col items-end justify-center min-w-[220px] xl:min-w-[260px] text-right font-ui select-none shrink-0" style="flex-direction: column; align-items: flex-end; text-align: right; font-family: 'DINish', 'Helvetica Neue', Helvetica, Arial, sans-serif;">
                <div class="flex items-center gap-x-1.5 text-[10px] font-semibold text-neutral-300 tracking-[0.04em] whitespace-nowrap" style="display: flex; align-items: center; gap: 6px; font-size: 10px; font-weight: 600; color: #d4d4d4; white-space: nowrap;">
                    <span>IHSG 7.450 <span class="text-emerald-400 font-bold" style="color: #34d399; font-weight: 700;">(+0.3%)</span></span>
                    <span style="color: #737373;">•</span>
                    <span>USD/IDR 15.620</span>
                </div>
                <div class="flex items-center gap-x-1.5 text-[10px] tracking-[0.06em] text-neutral-400 mt-0.5 whitespace-nowrap" style="display: flex; align-items: center; gap: 6px; font-size: 10px; color: #a3a3a3; margin-top: 2px; white-space: nowrap;">
                    <span>Indeks Stabilitas Kebijakan:</span>
                    <span style="display: inline-flex; align-items: center; gap: 4px; font-weight: 600; color: #fbbf24;">
                        <span style="display: inline-block; width: 6px; height: 6px; border-radius: 9999px; background-color: #fbbf24;"></span>
                        Moderat
                    </span>
                </div>
            </div>
        </div>
    </div>

    <!-- Red Line (2px) -->
    <div class="h-[2px] w-full bg-isf-red shrink-0" style="height: 2px; width: 100%; background-color: #E10600;"></div>

    <!-- Navigation Menu Bar: 3 distinct groups (space-between) -->
    <div class="border-b border-neutral-800 bg-isf-navy" style="border-bottom: 1px solid #262626; background-color: #0B1220;">
        <div class="w-full flex items-center justify-between gap-3 px-4 sm:px-6 md:px-8 xl:px-12 py-1.5" style="display: flex; align-items: center; justify-content: space-between; gap: 0.75rem; padding-top: 0.375rem; padding-bottom: 0.375rem; width: 100%;">
            <!-- Kelompok 1: Hamburger Menu (kiri) -->
            <div class="flex items-center justify-start shrink-0 md:min-w-[140px] xl:min-w-[220px]" style="display: flex; align-items: center; justify-content: flex-start; flex-shrink: 0;">
                <button type="button" aria-label="Buka menu" class="inline-flex h-8 w-8 sm:h-9 sm:w-9 shrink-0 items-center justify-center rounded-md border border-white/10 text-white" style="display: inline-flex; align-items: center; justify-content: center; border-radius: 6px; border: 1px solid rgba(255, 255, 255, 0.1); background: transparent; color: #ffffff; cursor: pointer;">
                    <svg class="h-4 w-4 sm:h-5 sm:w-5 shrink-0" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true" focusable="false">
                        <path d="M3 6h18M3 12h18M3 18h18" />
                    </svg>
                </button>
            </div>

            <!-- Kelompok 2: Nav Menu Links (terpusat di semua viewport bila muat, scrollable start saat overflow) -->
            <nav aria-label="Navigasi utama" class="isf-no-scrollbar min-w-0 flex-1 overflow-x-auto overflow-y-hidden px-1 sm:px-2 flex items-center" style="display: flex; align-items: center; flex: 1 1 0%; min-width: 0;">
                <ul class="mx-auto flex items-center gap-x-3 sm:gap-x-5 xl:gap-x-6 py-1 font-ui text-[12px] sm:text-[13px] font-semibold xl:text-[14px] whitespace-nowrap shrink-0" style="display: flex; align-items: center; padding: 0.25rem 0; margin: 0 auto; list-style: none; font-family: 'DINish', 'Helvetica Neue', Helvetica, Arial, sans-serif; font-weight: 600; white-space: nowrap; color: #d4d4d4;">
                    {{-- = NAV_LINKS di IsfHeader.vue; link aktif mengikuti path (rute Vue datar, jadi cocok persis = router-link-active). --}}
                    @php
                        $isfPath = '/' . trim(request()->path(), '/');
                        if ($isfPath === '/') { $isfPath = '/beranda'; }
                        $isfNavGroups = [
                            [['Beranda', '/beranda'], ['Politik', '/politik'], ['Hukum', '/hukum'], ['Kebijakan Publik', '/kebijakan-publik'], ['Sosok', '/sosok'], ['Opini Publik', '/opini-publik'], ['Survei', '/survei']],
                            [['Portal Anggota', '/anggota']],
                        ];
                        // = NAV_GROUPS di IsfHeader.vue: menu dari CMS Kategori ($isfNavigation di spa.blade.php).
                        if (! empty($isfNavigation ?? null)) {
                            $isfFromCms = [[], []];
                            foreach ($isfNavigation as $isfItem) {
                                if (! is_array($isfItem) || ! isset($isfItem['label'], $isfItem['to'])) {
                                    continue;
                                }
                                $isfGroupKey = ($isfItem['group'] ?? 'rubrik') === 'fitur' ? 1 : 0;
                                $isfFromCms[$isfGroupKey][] = [(string) $isfItem['label'], (string) $isfItem['to']];
                            }
                            if (count($isfFromCms[0]) + count($isfFromCms[1]) > 0) {
                                $isfNavGroups = array_values(array_filter($isfFromCms, fn ($g) => count($g) > 0));
                            }
                        }
                    @endphp
                    @foreach ($isfNavGroups as $isfGroupIndex => $isfGroup)
                        @if ($isfGroupIndex > 0)
                    <li aria-hidden="true" class="mx-1 h-3.5 w-px bg-neutral-700 shrink-0" style="width: 1px; height: 14px; background-color: #404040; margin: 0 4px;"></li>
                        @endif
                        @foreach ($isfGroup as [$isfLabel, $isfTo])
                            @if ($isfTo !== '#' && ($isfTo === $isfPath || str_starts_with($isfPath, $isfTo . '/')))
                    <li class="shrink-0"><a href="{{ $isfTo }}" class="inline-block whitespace-nowrap py-1 border-b-2 !border-isf-red !text-white font-bold" style="color: #ffffff; text-decoration: none; border-bottom: 2px solid #E10600; padding-top: 4px; padding-bottom: 4px; font-weight: 700;">{{ $isfLabel }}</a></li>
                            @else
                    <li class="shrink-0"><a href="{{ $isfTo }}" class="inline-block whitespace-nowrap py-1 border-b-2 border-transparent text-neutral-300" style="color: #d4d4d4; text-decoration: none; border-bottom: 2px solid transparent; padding-top: 4px; padding-bottom: 4px;">{{ $isfLabel }}</a></li>
                            @endif
                        @endforeach
                    @endforeach
                </ul>
            </nav>

            <!-- Kelompok 3: Login, Search (kanan) -->
            <div class="flex items-center gap-2 sm:gap-3 shrink-0 justify-end md:min-w-[140px] xl:min-w-[220px]" style="display: flex; align-items: center; justify-content: flex-end; flex-shrink: 0;">
                @if ($isfShowMemberArea)
                <button type="button" aria-label="Notifikasi" title="Notifikasi" class="inline-flex h-8 w-8 sm:h-9 sm:w-9 shrink-0 items-center justify-center rounded-md border border-white/10 text-white">
                    <svg class="h-4 w-4 sm:h-5 sm:w-5 shrink-0" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true" focusable="false">
                        <path d="M10 5a2 2 0 1 1 4 0a7 7 0 0 1 4 6v3a4 4 0 0 0 2 3h-16a4 4 0 0 0 2 -3v-3a7 7 0 0 1 4 -6" />
                        <path d="M9 17v1a3 3 0 0 0 6 0v-1" />
                    </svg>
                </button>
                {{-- = pemicu IsfProfileMenu (menu nama + Keluar dibuka oleh Vue) --}}
                @php $isfAvatarUrl = $isfAuthUser?->avatar_url ? (string) $isfAuthUser->avatar_url : ''; @endphp
                <button type="button" aria-haspopup="menu" aria-expanded="false" aria-label="Menu akun {{ $isfMemberName }}" title="{{ $isfMemberName }}" class="inline-flex h-7 w-7 sm:h-8 sm:w-8 shrink-0 items-center justify-center overflow-hidden rounded-xs bg-isf-red text-[10px] sm:text-xs font-bold text-white tracking-wider shadow-xs">@if($isfAvatarUrl)<img src="{{ $isfAvatarUrl }}" alt="{{ $isfMemberName }}" class="h-full w-full object-cover" />@else{{ $isfMemberInitials }}@endif</button>
                @else
                <a href="/login" class="isf-ssr-login whitespace-nowrap font-ui text-[10px] md:text-[12px] font-bold uppercase tracking-[0.1em] rounded-md border border-white/30 px-2.5 py-1 text-white sm:inline shadow-2xs" style="font-family: 'DINish', 'Helvetica Neue', Helvetica, Arial, sans-serif; font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.1em; border-radius: 6px; border: 1px solid rgba(255, 255, 255, 0.3); padding: 4px 10px; color: #ffffff; text-decoration: none;">Masuk</a>
                @endif
                <button type="button" aria-label="Buka pencarian" class="inline-flex h-8 w-8 sm:h-9 sm:w-9 shrink-0 items-center justify-center rounded-md border border-white/10 text-white" style="display: inline-flex; align-items: center; justify-content: center; border-radius: 6px; border: 1px solid rgba(255, 255, 255, 0.1); background: transparent; color: #ffffff; cursor: pointer;">
                    <svg class="h-4 w-4 sm:h-5 sm:w-5 shrink-0" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true" focusable="false">
                        <circle cx="11" cy="11" r="6.5" />
                        <path d="m16 16 4.5 4.5" />
                    </svg>
                </button>
            </div>
        </div>
    </div>
</header>
