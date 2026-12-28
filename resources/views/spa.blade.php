<!DOCTYPE html>
<html lang="id">

@php
    $seo = $seo ?? app(\App\Services\Isf\IsfSeoService::class)->forRequest(request());
@endphp

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $seo['title'] }}</title>
    <meta name="description" content="{{ $seo['description'] }}">
    <meta name="keywords" content="{{ $seo['keywords'] }}">
    <meta name="robots" content="{{ $seo['robots'] }}">
    <link rel="canonical" href="{{ $seo['canonical'] }}">

    <!-- Open Graph / Social Preview -->
    <meta property="og:locale" content="id_ID">
    <meta property="og:type" content="{{ $seo['ogType'] }}">
    <meta property="og:site_name" content="{{ $seo['siteName'] }}">
    <meta property="og:title" content="{{ $seo['title'] }}">
    <meta property="og:description" content="{{ $seo['description'] }}">
    <meta property="og:url" content="{{ $seo['canonical'] }}">
    <meta property="og:image" content="{{ $seo['image'] }}">

    <!-- Twitter Card -->
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="{{ $seo['title'] }}">
    <meta name="twitter:description" content="{{ $seo['description'] }}">
    <meta name="twitter:image" content="{{ $seo['image'] }}">

    @foreach ($seo['jsonLd'] ?? [] as $schema)
        <script type="application/ld+json">{!! json_encode($schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}</script>
    @endforeach

    <link rel="icon" type="image/png" href="{{ asset('images/isf/ISF-Logo-2.png') }}?v=2">
    <link rel="apple-touch-icon" href="{{ asset('icons/icon-180x180.png') }}">
    <link rel="manifest" href="{{ asset('manifest.json') }}">
    <meta name="theme-color" content="#0B1220">
    <meta name="application-name" content="Indonesia Strategy Forum">
    <meta name="apple-mobile-web-app-title" content="ISF">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="mobile-web-app-capable" content="yes">
    @php
        // Status login untuk header publik (dibaca sinkron oleh useIsfSession) → tidak tampil "Login" sekejap.
        // Hanya nama + status Nomor WhatsApp milik user sendiri (Issue #42).
        $isfSessionUser = auth()->user();
        // Menu header dari CMS Kategori; gagal (mis. DB/cache bermasalah) → null, header memakai menu bawaan.
        try {
            $isfNavigation = app(\App\Http\Controllers\Api\Isf\PublicContentController::class)->navigationResult()['data']['data'] ?? null;
        } catch (\Throwable $e) {
            report($e);
            $isfNavigation = null;
        }
        $isfNavigation = is_array($isfNavigation) && count($isfNavigation) > 0 ? array_values($isfNavigation) : null;
        try {
            $isfLandingVisibility = \App\Http\Controllers\AclController::landingContentVisibility();
        } catch (\Throwable $e) {
            report($e);
            $isfLandingVisibility = null;
        }
        try {
            $isfIhsg = app(\App\Services\Isf\SectorsIhsgService::class)->getLatest();
        } catch (\Throwable $e) {
            report($e);
            $isfIhsg = \App\Services\Isf\SectorsIhsgService::defaultData();
        }
        $isfSessionPayload = $isfSessionUser
            ? array_filter([
                'authenticated' => true,
                'name' => (string) $isfSessionUser->name,
            ] + \App\Http\Controllers\Api\Isf\SessionController::whatsapp($isfSessionUser) + [
                'avatar_url' => $isfSessionUser->avatar_url ? (string) $isfSessionUser->avatar_url : null,
            ], fn ($v, $k) => $k !== 'avatar_url' || $v !== null, ARRAY_FILTER_USE_BOTH)
            : ['authenticated' => false, 'name' => null];
    @endphp
    <script>
        {{-- Directive json Blade meng-escape <, >, &, ' dan " → aman di dalam <script>. --}}
        window.__ISF_SESSION__ = @json($isfSessionPayload);
        {{-- Menu header dari CMS Kategori (cache yang sama dengan /api/isf/navigation) → tidak menunggu fetch saat refresh. --}}
        window.__ISF_NAVIGATION__ = @json($isfNavigation);
        {{-- Visibilitas blok konten Landing Page dari ACL → langsung akurat saat refresh tanpa kedip. --}}
        window.__ISF_LANDING_VISIBILITY__ = @json($isfLandingVisibility);
        {{-- Data IHSG real dari Sectors API → langsung akurat saat refresh tanpa bergeser. --}}
        window.__ISF_IHSG__ = @json($isfIhsg);
        (function() {
            try {
                var font = 'montserrat';
                document.documentElement.setAttribute('data-isf-font', font);
                // Font header Roboto (pilihan pengguna) ikut di-preload agar tidak tampil sebagai font sistem dulu.
                if (font === 'roboto') {
                    var preload = document.createElement('link');
                    preload.rel = 'preload';
                    preload.as = 'font';
                    preload.type = 'font/woff2';
                    preload.crossOrigin = 'anonymous';
                    preload.href = "{{ asset('fonts/roboto-latin.woff2') }}";
                    document.head.appendChild(preload);
                }
                document.documentElement.setAttribute('data-isf-layout', 'row-3');
            } catch(e) {}
        })();
    </script>
    <!-- Preload font lokal; @font-face & semua style landing ada di resources/css/isf.css -->
    <link rel="preload" as="font" type="font/woff2" crossorigin
        href="{{ asset('fonts/dinish-400.woff2') }}">
    <link rel="preload" as="font" type="font/woff2" crossorigin
        href="{{ asset('fonts/dinish-600.woff2') }}">
    <link rel="preload" as="font" type="font/woff2" crossorigin
        href="{{ asset('fonts/dinish-700.woff2') }}">
    <link rel="preload" as="font" type="font/woff2" crossorigin
        href="{{ asset('fonts/dinish-800.woff2') }}">
    {{-- NOTE PENTING: JANGAN HAPUS PRELOAD dinish-900.woff2 (UNTUK ISF font-black) DAN INLINE CRITICAL CSS BAGIAN 5 DI BAWAH INI. MENGHAPUSNYA MENYEBABKAN JUDUL HEADER GLITCH / BERGESER SAAT REFRESH. --}}
    <link rel="preload" as="font" type="font/woff2" crossorigin
        href="{{ asset('fonts/dinish-900.woff2') }}">
    <link rel="preload" as="font" type="font/woff2" crossorigin
        href="{{ asset('fonts/zilla-slab-600-latin.woff2') }}">
    <link rel="preload" as="font" type="font/woff2" crossorigin
        href="{{ asset('fonts/montserrat-latin.woff2') }}">
    <link rel="preload" as="font" type="font/woff2" crossorigin
        href="{{ asset('fonts/space-grotesk-latin.woff2') }}">
    <link rel="preload" as="font" type="font/woff2" crossorigin
        href="{{ asset('fonts/anton-latin.woff2') }}">
    <link rel="preload" as="font" type="font/woff2" crossorigin
        href="{{ asset('fonts/pinyon-script-400.woff2') }}">
    @php
        $isfCss = (string) @file_get_contents(resource_path('css/isf.css'));
        $isfPart3 = strpos($isfCss, '/* ── 3. ');
        $isfPart5 = strpos($isfCss, '/* ── 5. ');
    @endphp
    @if (\Illuminate\Support\Facades\Vite::isRunningHot())
        {{-- Saat npm run dev: font, skeleton, dan header loading disisipkan agar layout tidak bergeser saat refresh. --}}
        @if ($isfPart3 !== false && $isfPart5 !== false)
            <style>{!! substr($isfCss, 0, $isfPart3) . substr($isfCss, $isfPart5) !!}</style>
        @endif
    @elseif ($isfPart5 !== false)
        {{-- Produksi: inline critical CSS masthead SSR agar refresh selalu 0ms identik tanpa flash mobile/menu geser. --}}
        <style>{!! substr($isfCss, $isfPart5) !!}</style>
    @endif
    @vite(['resources/js/spa.js'])
</head>

<body class="bg-white antialiased">
    <div id="app">
        <div class="isf-initial-shell isf-theme">
            @if (request()->is('anggota*'))
                @include('partials.isf-member-masthead')
            @else
                @include('partials.isf-masthead')
            @endif
        </div>
    </div>
</body>

</html>
