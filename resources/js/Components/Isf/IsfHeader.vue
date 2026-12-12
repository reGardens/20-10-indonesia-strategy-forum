<script setup>
/**
 * IsfHeader — Reusable header component for Indonesia Strategy Forum.
 *
 * Implements:
 * - Brand identity color scheme (Navy #0B1220, Crimson Red #E10600, Crisp White #FFFFFF)
 * - Montserrat geometric bold typography for high authority and readability
 * - Edge-to-edge full width layout without side gaps
 * - Centered text layout without icon/logo in header
 * - 3 Layout Options:
 *     a. Single Row (Row 1): ISF | Indonesia Strategy Forum — inline, two sizes
 *     b. Two Rows  (Row 2): ISF (Extra large in Red) / INDONESIA STRATEGY FORUM below
 *     c. Row 3           : ISF | Indonesia Strategy Forum — inline, same size
 * - Scroll behaviour: sticky header, nav collapses, title fades to compact
 *   - NO Vue <Transition>; both compact & normal title stay in DOM, CSS opacity only
 *   - Hysteresis: collapse at >80px, expand at <=30px  → prevents oscillation
 */
import {
    computed,
    nextTick,
    onBeforeUnmount,
    onMounted,
    ref,
    watch,
} from "vue";
import { useRoute, useRouter } from "vue-router";
import { useIsfHeaderLayout } from "@/Composables/useIsfHeaderLayout";
import { useIsfHeaderFont } from "@/Composables/useIsfHeaderFont";
import { logout } from "@/api/services/isfSessionService";
import { searchContent, getNavigation } from "@/api/services/isfPublicService";
import { useIsfSession } from "@/Composables/useIsfSession";
import IsfProfileMenu from "@/Components/Isf/IsfProfileMenu.vue";
import IsfNotificationMenu from "@/Components/Isf/IsfNotificationMenu.vue";
import WhatsAppVerifyDialog from "@/Components/Isf/WhatsAppVerifyDialog.vue";
import Input from "@/Components/UI/Input.vue";
import Label from "@/Components/UI/Label.vue";

const props = defineProps({
    /** Default layout option: 'single-row' | 'two-rows' | 'row-3' */
    defaultLayout: {
        type: String,
        default: "two-rows",
        validator: (v) => ["single-row", "two-rows", "row-3"].includes(v),
    },
    /** Whether to show the editorial layout switcher pill */
    showLayoutSwitcher: {
        type: Boolean,
        default: false,
    },
});

const route = useRoute();
const router = useRouter();

const isMemberRoute = computed(() => Boolean(route?.path?.startsWith("/anggota")));
/* Status login sebenarnya (sesi Laravel). Login → avatar + nama + Keluar di semua halaman publik. */
// State bersama (useIsfSession): langsung benar dari data server (window.__ISF_SESSION__),
// tidak di-reset saat header di-mount ulang ketika pindah halaman → tidak ada "Login" sekejap.
const { session: sessionUser, isLoggedIn, ensureLoaded: loadSession, updateWhatsApp } = useIsfSession();

// Issue #42: alert & dialog "perbarui Nomor WhatsApp" untuk user login yang nomornya kosong/belum terverifikasi.
const whatsappStatus = computed(() => {
    if (!sessionUser.value.whatsapp) return "missing";
    // Verifikasi OTP dimatikan (default) → nomor terisi dianggap cukup, tidak ada alert.
    if (!sessionUser.value.whatsappVerification) return "verified";
    return sessionUser.value.whatsappVerified ? "verified" : "unverified";
});
const waDialogOpen = ref(false);
const loggingOut = ref(false);

async function handleLogout() {
    if (loggingOut.value) return;
    loggingOut.value = true;
    try {
        await logout();
    } catch {
        // tetap muat ulang: halaman akan menampilkan status sesi terbaru dari server
    }
    // Muat ulang penuh agar shell blade, header, dan data per-sesi (mis. form ulasan) ikut ter-reset.
    window.location.reload();
}

// Inisial avatar = nama akun yang login (tidak ada lagi nama contoh untuk tamu).
const memberInitials = computed(() => {
    const name = (isLoggedIn.value && sessionUser.value.name) || "";
    return (
        name
            .split(" ")
            .filter(Boolean)
            .slice(0, 2)
            .map((p) => p[0].toUpperCase())
            .join("") || "AP"
    );
});

const currentDateStr = computed(() => {
    try {
        const now = new Date();
        return new Intl.DateTimeFormat("id-ID", {
            weekday: "long",
            day: "numeric",
            month: "long",
            year: "numeric",
        })
            .format(now)
            .toUpperCase();
    } catch {
        return "SENIN, 9 NOVEMBER 2026";
    }
});

// ─── Scroll state ────────────────────────────────────────────────────────────
const isScrolled = ref(false);
const isNavHidden = ref(false);
let lastScrollY = 0;
let scrollTicking = false;

// Fixed Row 3 hysteresis thresholds (~130px): collapse masthead at 65px, reveal nav immediately on upward scroll
const collapseThreshold = 65;
const expandThreshold = 20;

function handleScroll() {
    if (typeof window === "undefined" || scrollTicking) return;
    // Jangan tutup menu hamburger atau ubah header saat drawer menu sedang terbuka
    if (menuOpen.value) return;
    scrollTicking = true;
    window.requestAnimationFrame(() => {
        if (menuOpen.value) {
            scrollTicking = false;
            return;
        }
        const y = Math.max(0, window.scrollY || 0);
        const delta = y - lastScrollY;

        if (!isScrolled.value && y > collapseThreshold) {
            isScrolled.value = true;
            searchOpen.value = false;
        } else if (isScrolled.value && y <= expandThreshold) {
            isScrolled.value = false;
        }

        // Scroll ke bawah menyembunyikan nav row; scroll ke atas memunculkannya kembali
        if (y <= expandThreshold) {
            isNavHidden.value = false;
        } else if (y > collapseThreshold && delta > 4) {
            isNavHidden.value = true;
            searchOpen.value = false;
        } else if (delta < -4) {
            isNavHidden.value = false;
        }

        lastScrollY = y;
        scrollTicking = false;
    });
}

// ─── Layout (Permanently locked to Row 3) & Font Emulator ─────────────────────
const { layout, setLayout } = useIsfHeaderLayout();
const { currentFont, setFont, fontOptions } = useIsfHeaderFont();

// ─── Header ref & dynamic spacer height ──────────────────────────────────────
const headerRef = ref(null);
const spacerHeight = ref(130);

function updateSpacerHeight() {
    // Only update when headerRef is present and NOT scrolled
    if (headerRef.value && !isScrolled.value) {
        const h = headerRef.value.offsetHeight;
        if (h > 60) {
            spacerHeight.value = h;
        }
    }
}

// ─── UI state ────────────────────────────────────────────────────────────────
const searchOpen = ref(false);
const searchInput = ref(null);
const searchPending = ref(false);
const searchQuery = ref("");
const searchId = "isf-public-search";
const menuOpen = ref(false);
const menuId = "isf-menu-panel";
const menuToggle = ref(null);

const quickSuggestions = ref([]);
let suggestionsLoaded = false;

async function loadQuickSuggestions() {
    if (suggestionsLoaded) return;
    suggestionsLoaded = true;
    try {
        const res = await searchContent({ q: "" });
        if (Array.isArray(res?.popularKeywords) && res.popularKeywords.length) {
            quickSuggestions.value = res.popularKeywords.slice(0, 6);
        } else {
            suggestionsLoaded = false;
        }
    } catch {
        suggestionsLoaded = false;
    }
}

const DEFAULT_NAV_LINKS = [
    { label: "Beranda", to: "/beranda", group: "rubrik" },
    {
        label: "Politik",
        to: "/politik",
        group: "rubrik",
        children: [
            { label: "Semua Artikel Politik", to: "/politik" },
            { label: "Sorotan", to: "/politik/sorotan" },
            { label: "Eksekutif", to: "/politik/eksekutif" },
            { label: "Legislatif", to: "/politik/legislatif" },
            { label: "Dinamika Partai", to: "/politik/dinamika-partai" },
            { label: "Pemilu Pilkada", to: "/politik/pemilu-pilkada" },
            { label: "Kegiatan Istana", to: "/politik/kegiatan-istana" },
        ],
    },
    {
        label: "Hukum",
        to: "/hukum",
        group: "rubrik",
        children: [
            { label: "Semua Artikel Hukum", to: "/hukum" },
            { label: "Regulasi & Perundang-undangan", to: "/hukum/regulasi" },
            { label: "Putusan Peradilan", to: "/hukum/putusan" },
            { label: "Kasus Hukum", to: "/hukum/kasus" },
            { label: "Penegakkan Hukum", to: "/hukum/penegakkan-hukum" },
            { label: "Glosarium A–Z", to: "/hukum/glosarium" },
        ],
    },
    {
        label: "Kebijakan Publik",
        to: "/kebijakan-publik",
        group: "rubrik",
        children: [
            { label: "Semua Kebijakan", to: "/kebijakan-publik" },
            { label: "Politik", to: "/kebijakan-publik/politik" },
            { label: "Hukum", to: "/kebijakan-publik/hukum" },
            { label: "Korupsi", to: "/kebijakan-publik/korupsi" },
            { label: "Ekonomi", to: "/kebijakan-publik/ekonomi" },
            { label: "Pemilu", to: "/kebijakan-publik/pemilu" },
            { label: "Pendidikan", to: "/kebijakan-publik/pendidikan" },
            { label: "Policy Brief", to: "/kebijakan-publik/policy-brief" },
            { label: "Monitoring Kebijakan", to: "/kebijakan-publik/monitoring" },
            { label: "ISF Insight", to: "/kebijakan-publik/isf-insight" },
            { label: "Database Peraturan", to: "/kebijakan-publik/database-peraturan" },
        ],
    },
    {
        label: "Sosok",
        to: "/sosok",
        group: "rubrik",
        children: [
            { label: "Semua Tokoh", to: "/sosok" },
            { label: "Politisi", to: "/sosok/politisi" },
            { label: "Akademisi", to: "/sosok/akademisi" },
            { label: "Pengamat", to: "/sosok/pengamat" },
            { label: "Aktivis", to: "/sosok/aktivis" },
            { label: "Tokoh Masyarakat", to: "/sosok/tokoh-masyarakat" },
        ],
    },
    {
        label: "Opini Publik",
        to: "/opini-publik",
        group: "rubrik",
        children: [
            { label: "Semua Opini", to: "/opini-publik" },
            { label: "Politik", to: "/opini-publik/politik" },
            { label: "Hukum", to: "/opini-publik/hukum" },
            { label: "Korupsi", to: "/opini-publik/korupsi" },
            { label: "Ekonomi", to: "/opini-publik/ekonomi" },
            { label: "Pemilu", to: "/opini-publik/pemilu" },
            { label: "Pendidikan", to: "/opini-publik/pendidikan" },
            { label: "Jajak Pendapat", to: "/opini-publik/polling" },
            { label: "Kutipan Publik", to: "/opini-publik/kutipan" },
        ],
    },
    { label: "Survei", to: "/survei", group: "rubrik" },
    { label: "Portal Anggota", to: "/anggota", group: "fitur" },
];

// Menu dari CMS Kategori yang disisipkan server (spa.blade.php) → langsung benar saat refresh.
function serverNavLinks() {
    if (typeof window === "undefined") return null;
    const nav = window.__ISF_NAVIGATION__;
    return Array.isArray(nav) && nav.length > 0 ? nav : null;
}
const navLinks = ref(serverNavLinks() || DEFAULT_NAV_LINKS);
async function loadNavigation() {
    try {
        const res = await getNavigation();
        if (Array.isArray(res?.data) && res.data.length > 0) {
            navLinks.value = res.data;
            await nextTick(updateSpacerHeight);
        }
    } catch {
        // Fallback ke DEFAULT_NAV_LINKS
    }
}

const openSubmenus = ref({});

function toggleSubmenu(label) {
    openSubmenus.value = {
        ...openSubmenus.value,
        [label]: !openSubmenus.value[label],
    };
}

function isNavItemActive(link) {
    const path = route?.path || "";
    return path === link.to || path.startsWith(link.to + "/");
}

const NAV_GROUPS = computed(() => [
    navLinks.value.filter((l) => l.group === "rubrik"),
    navLinks.value.filter((l) => l.group === "fitur"),
]);

const focusRing =
    "focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-isf-red focus-visible:ring-offset-2";

// ─── Actions ─────────────────────────────────────────────────────────────────
async function toggleSearch() {
    searchOpen.value = !searchOpen.value;
    searchPending.value = false;
    if (searchOpen.value) {
        menuOpen.value = false;
        loadQuickSuggestions();
        await nextTick();
        searchInput.value?.$el?.focus();
    }
}

function submitSearch() {
    searchPending.value = true;
    if (searchQuery.value && searchQuery.value.trim()) {
        const q = searchQuery.value.trim();
        searchOpen.value = false;
        router.push({ path: "/pencarian", query: { q } });
    }
}

function selectSuggestion(keyword) {
    searchQuery.value = keyword;
    searchPending.value = true;
    searchOpen.value = false;
    router.push({ path: "/pencarian", query: { q: keyword } });
}

function toggleMenu() {
    menuOpen.value = !menuOpen.value;
    if (menuOpen.value) {
        searchOpen.value = false;
        const activeLink = navLinks.value.find((l) => l.children?.length && isNavItemActive(l));
        if (activeLink) {
            openSubmenus.value = { ...openSubmenus.value, [activeLink.label]: true };
        }
    }
}

function closeMenu() {
    menuOpen.value = false;
    menuToggle.value?.focus();
}

function handleGlobalKeydown(e) {
    const tag = e.target?.tagName?.toLowerCase();
    const isTyping = tag === "input" || tag === "textarea" || e.target?.isContentEditable;
    if ((e.key === "k" && (e.ctrlKey || e.metaKey)) || (e.key === "/" && !isTyping)) {
        e.preventDefault();
        if (!searchOpen.value) toggleSearch();
        else searchInput.value?.$el?.focus();
    } else if (e.key === "Escape") {
        if (searchOpen.value) { searchOpen.value = false; searchPending.value = false; }
        if (menuOpen.value) closeMenu();
    }
}

// ─── Lifecycle ───────────────────────────────────────────────────────────────
onMounted(() => {
    lastScrollY = Math.max(0, window.scrollY || 0);
    window.addEventListener("keydown", handleGlobalKeydown);
    window.addEventListener("scroll", handleScroll, { passive: true });
    window.addEventListener("resize", updateSpacerHeight, { passive: true });
    nextTick(updateSpacerHeight);
    if (typeof document !== "undefined" && document.fonts?.ready) {
        document.fonts.ready.then(() => {
            nextTick(updateSpacerHeight);
        });
    }
    // Seed initial state without waiting for a scroll event
    handleScroll();
    loadSession();
    if (!serverNavLinks()) loadNavigation();
    loadQuickSuggestions();
});

function setBodyScrollLock(locked) {
    if (typeof document === "undefined") return;
    document.documentElement.style.overflow = locked ? "hidden" : "";
    document.body.style.overflow = locked ? "hidden" : "";
}

watch(menuOpen, (isOpen) => {
    setBodyScrollLock(isOpen);
});

onBeforeUnmount(() => {
    setBodyScrollLock(false);
    window.removeEventListener("keydown", handleGlobalKeydown);
    window.removeEventListener("scroll", handleScroll);
    window.removeEventListener("resize", updateSpacerHeight);
});

watch(() => route?.fullPath, () => {
    menuOpen.value = false;
    isNavHidden.value = false;
});

defineExpose({
    layout,
    setLayout,
    currentFont,
    setFont,
    fontOptions,
    toggleSearch,
    toggleMenu,
    closeMenu,
});
</script>

<template>
    <!--
        Placeholder div: memberi ruang tepat di bawah fixed header.
        Tingginya TIDAK pernah berubah saat scroll — hanya berubah saat layout berganti atau resize.
        Ini memastikan running text / konten tidak tertutup header sama sekali.
    -->
    <div
        aria-hidden="true"
        class="isf-header-spacer w-full shrink-0"
        :style="{
            height: `${spacerHeight}px`,
            overflowAnchor: 'none',
        }"
    ></div>

    <div
        v-if="menuOpen"
        aria-hidden="true"
        data-testid="isf-menu-backdrop"
        class="fixed inset-0 z-40 bg-black/50 backdrop-blur-[1px]"
        @click="closeMenu"
        @touchmove.prevent
    ></div>

    <!--
        FIXED header — position: fixed, tidak ikut flow dokumen.
        Kedua title selalu di DOM, hanya opacity CSS yang berubah.
        Tidak ada DOM mutation saat scroll → tidak ada height change di flow → tidak ada oscillation.
    -->
    <header
        ref="headerRef"
        :class="[
            'isf-header fixed top-0 left-0 right-0 z-50 w-full bg-isf-navy text-white',
            'isf-font-' + currentFont,
            { 'isf-header--scrolled': isScrolled, 'isf-header--nav-hidden': isNavHidden },
        ]"
        style="overflow-anchor: none;"
    >
        <!-- ═══ MASTHEAD ════════════════════════════════════════════════════ -->
        <div
            class="isf-masthead isf-masthead--row3 w-full flex items-center justify-between px-4 sm:px-6 md:px-8 xl:px-12"
        >

            <!-- Sisi Kiri -->
            <div
                class="isf-side isf-side--left hidden lg:flex flex-col items-start justify-center min-w-[220px] xl:min-w-[260px] text-left font-ui select-none shrink-0"
            >
                <span class="text-[10px] font-bold tracking-[0.12em] text-neutral-300 uppercase whitespace-nowrap">
                    {{ currentDateStr }}
                </span>
                <span class="text-[10px] tracking-[0.08em] text-neutral-400 mt-0.5 whitespace-nowrap">
                    Jakarta, Indonesia • Edisi Digital
                </span>
            </div>

            <!-- Tengah: wordmark — BOTH versions always rendered, CSS controls opacity -->
            <router-link
                to="/beranda"
                :class="['isf-wordmark group mx-auto flex items-center justify-center min-w-0 text-center leading-none no-underline', focusRing]"
            >
                <!--
                    COMPACT title (shown when scrolled):
                    ISF | Indonesia Strategy Forum — single line, small
                    opacity-0 → 1 when isScrolled via CSS class on <header>
                -->
                <div v-if="isScrolled" class="isf-title isf-title--compact inline-flex items-center justify-center gap-x-2.5 py-0.5 select-none whitespace-nowrap">
                    <span class="text-[1.3rem] sm:text-[1.5rem] font-bold text-isf-red font-dinish leading-none shrink-0">ISF</span>
                    <span aria-hidden="true" class="h-3.5 sm:h-4 w-px bg-white/25 shrink-0"></span>
                    {{ " " }}
                    <span class="text-[11px] sm:text-[12.5px] font-bold text-white font-dinish tracking-[1.5px] uppercase shrink-0" style="letter-spacing:1.5px">Indonesia Strategy Forum</span>
                </div>

                <!--
                    NORMAL title (shown when not scrolled):
                    Permanently locked to Row 3 layout: ISF | Indonesia Strategy Forum
                    opacity-1 → 0 when isScrolled via CSS class on <header>
                -->
                <div v-else class="isf-title isf-title--normal flex items-center justify-center select-none">
                    <div
                        class="inline-flex items-center justify-center gap-x-2.5 sm:gap-x-3 md:gap-x-3.5 xl:gap-x-4 py-0.5 sm:py-1 max-w-full select-none whitespace-nowrap"
                    >
                        <span class="text-[1.3rem] sm:text-[1.65rem] md:text-[2.1rem] xl:text-[2.6rem] font-bold text-isf-red font-dinish leading-none shrink-0">ISF</span>
                        <span aria-hidden="true" class="h-3.5 sm:h-7 md:h-8 xl:h-9 w-px bg-white/25 sm:bg-white/20 shrink-0"></span>
                        {{ " " }}
                        <span
                            class="text-[11px] sm:text-[1.65rem] md:text-[2.1rem] xl:text-[2.6rem] font-bold text-white font-dinish leading-none uppercase sm:normal-case tracking-[1.5px] sm:tracking-[1px] md:tracking-[1.5px] xl:tracking-[2px] shrink-0"
                            style="letter-spacing:1.5px"
                        >Indonesia Strategy Forum</span>
                    </div>
                </div>
            </router-link>

            <!-- Sisi Kanan -->
            <div
                class="isf-side isf-side--right hidden lg:flex flex-col items-end justify-center min-w-[220px] xl:min-w-[260px] text-right font-ui select-none shrink-0"
            >
                <div class="flex items-center gap-x-1.5 text-[10px] font-semibold text-neutral-300 tracking-[0.04em] whitespace-nowrap">
                    <span>IHSG 7.450 <span class="text-emerald-400 font-bold">(+0.3%)</span></span>
                    <span class="text-neutral-500">•</span>
                    <span>USD/IDR 15.620</span>
                </div>
                <div class="flex items-center gap-x-1.5 text-[10px] tracking-[0.06em] text-neutral-400 mt-0.5 whitespace-nowrap">
                    <span>Indeks Stabilitas Kebijakan:</span>
                    <span class="inline-flex items-center gap-1 font-semibold text-amber-400">
                        <span class="h-1.5 w-1.5 rounded-full bg-amber-400 animate-pulse"></span>
                        Moderat
                    </span>
                </div>
            </div>
        </div>

        <!-- Red accent line -->
        <div class="h-[2px] w-full bg-isf-red shrink-0"></div>

        <!-- ═══ NAVIGATION ROW ════════════════════════════════════════════════ -->
        <div class="isf-nav-row border-b border-neutral-800 bg-isf-navy overflow-hidden shrink-0">
            <div class="w-full flex items-center justify-between gap-3 px-4 sm:px-6 md:px-8 xl:px-12 py-1.5">

                <!-- Hamburger (kiri) -->
                <div class="flex items-center justify-start shrink-0 xl:min-w-[220px]">
                    <button
                        ref="menuToggle"
                        type="button"
                        :aria-label="menuOpen ? 'Tutup menu' : 'Buka menu'"
                        :aria-expanded="menuOpen ? 'true' : 'false'"
                        :aria-controls="menuId"
                        :class="['inline-flex h-8 w-8 sm:h-9 sm:w-9 shrink-0 items-center justify-center rounded-md border border-white/10 text-white transition-colors hover:border-white/30 hover:bg-white/10 hover:text-isf-red', focusRing]"
                        @click="toggleMenu"
                        @keydown.esc="closeMenu"
                    >
                        <svg class="h-4 w-4 sm:h-5 sm:w-5 shrink-0" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true" focusable="false">
                            <path v-if="menuOpen" d="M6 6l12 12M18 6 6 18" />
                            <path v-else d="M3 6h18M3 12h18M3 18h18" />
                        </svg>
                    </button>
                </div>

                <!-- Nav links (tengah) - Scrollable start-aligned saat overflow agar Beranda tidak terpotong, terpusat jika muat -->
                <nav
                    aria-label="Navigasi utama"
                    class="isf-no-scrollbar min-w-0 flex-1 overflow-x-auto overflow-y-hidden px-1 sm:px-2 flex items-center justify-start xl:justify-center scroll-smooth overscroll-x-contain"
                >
                    <ul class="flex items-center gap-x-3 sm:gap-x-5 xl:gap-x-6 py-1 font-ui text-[12px] sm:text-[13px] font-semibold xl:text-[14px] whitespace-nowrap shrink-0">
                        <template v-for="(group, groupIndex) in NAV_GROUPS" :key="groupIndex">
                            <li v-if="groupIndex > 0 && group.length > 0" aria-hidden="true" class="mx-1 h-3.5 w-px bg-neutral-700 shrink-0"></li>
                            <li v-for="link in group" :key="link.label" class="shrink-0">
                                <router-link
                                    v-if="link.to.startsWith('/')"
                                    :to="link.to"
                                    :class="['inline-block whitespace-nowrap py-1 border-b-2 border-transparent transition-colors text-neutral-300 hover:text-white', focusRing]"
                                    active-class="!border-isf-red !text-white font-bold"
                                >{{ link.label }}</router-link>
                                <a
                                    v-else
                                    href="#"
                                    aria-disabled="true"
                                    title="Halaman belum tersedia"
                                    :class="['inline-block whitespace-nowrap py-1 border-b-2 border-transparent transition-colors text-neutral-300 hover:text-white', focusRing]"
                                    @click.prevent
                                >{{ link.label }}</a>
                            </li>
                        </template>
                    </ul>
                </nav>

                <!-- Portal Anggota / Login / Search / Member Profile (kanan) -->
                <div class="flex items-center gap-2 sm:gap-3 shrink-0 justify-end xl:min-w-[220px]">
                    <template v-if="isLoggedIn">
                        <!-- Menu Notifikasi Lonceng (Landing Page) -->
                        <IsfNotificationMenu />

                        <!-- User login: ikon avatar saja; klik → menu berisi nama + Keluar (seperti CMS) -->
                        <IsfProfileMenu
                            :name="sessionUser.name"
                            :initials="memberInitials"
                            :logging-out="loggingOut"
                            :whatsapp-status="whatsappStatus"
                            @logout="handleLogout"
                            @verify-whatsapp="waDialogOpen = true"
                        />
                    </template>
                    <template v-else>
                        <a
                            href="/login?redirect=/beranda"
                            :class="['hidden whitespace-nowrap font-ui text-[10px] md:text-[12px] font-bold uppercase tracking-[0.1em] rounded-md border border-white/30 px-2.5 py-1 text-white transition-all hover:border-isf-red hover:bg-isf-red hover:text-white sm:inline shadow-2xs', focusRing]"
                        >Masuk</a>
                    </template>

                    <button
                        type="button"
                        aria-label="Buka pencarian"
                        title="Buka pencarian (Ctrl+K atau /)"
                        :aria-expanded="searchOpen ? 'true' : 'false'"
                        :aria-controls="searchId"
                        :class="['inline-flex h-8 w-8 sm:h-9 sm:w-9 shrink-0 items-center justify-center rounded-md border border-white/10 text-white transition-colors hover:border-white/30 hover:bg-white/10 hover:text-isf-red', focusRing]"
                        @click="toggleSearch"
                    >
                        <svg class="h-4 w-4 sm:h-5 sm:w-5 shrink-0" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true" focusable="false">
                            <circle cx="11" cy="11" r="6.5" />
                            <path d="m16 16 4.5 4.5" />
                        </svg>
                    </button>
                </div>
            </div>
        </div>

        <!-- ═══ HAMBURGER DRAWER ══════════════════════════════════════════════ -->
        <div
            v-show="menuOpen"
            :id="menuId"
            class="w-full max-h-[calc(100vh-4rem)] overflow-y-auto overscroll-contain border-b border-neutral-800 bg-isf-navy text-white shadow-md"
            @keydown.esc="closeMenu"
        >
            <nav aria-label="Menu lengkap" class="w-full px-4 py-4 sm:px-6 md:px-8 xl:px-12">
                <ul class="grid grid-cols-1 gap-x-6 gap-y-1.5 font-ui text-[14px] font-semibold sm:grid-cols-2 lg:grid-cols-4 lg:gap-y-2.5">
                    <li
                        v-for="link in navLinks"
                        :key="link.label"
                        class="border-b border-white/10 pb-1.5 sm:border-b-0 sm:pb-0"
                    >
                        <div class="flex items-center justify-between gap-2">
                            <router-link
                                v-if="link.to.startsWith('/')"
                                :to="link.to"
                                :class="[
                                    'inline-block py-1 hover:text-isf-red transition-colors',
                                    isNavItemActive(link) ? 'text-isf-red font-bold' : 'text-white',
                                    focusRing,
                                ]"
                                active-class="!text-isf-red"
                            >{{ link.label }}</router-link>
                            <a
                                v-else href="#" aria-disabled="true" title="Halaman belum tersedia"
                                :class="['inline-block py-1 hover:text-isf-red transition-colors', focusRing]"
                                @click.prevent
                            >{{ link.label }}</a>

                            <button
                                v-if="link.children?.length"
                                type="button"
                                :aria-expanded="openSubmenus[link.label] ? 'true' : 'false'"
                                :aria-controls="`submenu-${link.label}`"
                                :aria-label="`Tampilkan sub menu ${link.label}`"
                                :class="['inline-flex h-7 w-7 items-center justify-center rounded border border-white/15 text-neutral-300 hover:border-isf-red hover:text-white transition-colors cursor-pointer shrink-0', focusRing]"
                                @click="toggleSubmenu(link.label)"
                            >
                                <svg
                                    class="h-4 w-4 transition-transform duration-200"
                                    :class="openSubmenus[link.label] ? 'rotate-180 text-isf-red' : ''"
                                    viewBox="0 0 24 24"
                                    fill="none"
                                    stroke="currentColor"
                                    stroke-width="2"
                                    aria-hidden="true"
                                >
                                    <polyline points="6 9 12 15 18 9" />
                                </svg>
                            </button>
                        </div>

                        <ul
                            v-if="link.children?.length && openSubmenus[link.label]"
                            :id="`submenu-${link.label}`"
                            class="mt-1 ml-2.5 border-l border-isf-red/50 pl-3 space-y-1 py-1 text-[12px] font-medium text-neutral-300"
                        >
                            <li v-for="sub in link.children" :key="sub.to">
                                <router-link
                                    :to="sub.to"
                                    :class="['block py-0.5 hover:text-white transition-colors', focusRing]"
                                    active-class="text-isf-red font-bold"
                                >
                                    {{ sub.label }}
                                </router-link>
                            </li>
                        </ul>
                    </li>
                </ul>
                <div class="mt-4 flex flex-wrap items-center justify-between gap-4 border-t border-neutral-800 pt-3">
                    <div class="flex items-center gap-4">
                        <template v-if="isLoggedIn">
                            <router-link to="/anggota" :class="['flex items-center gap-2 font-ui text-[12px] font-bold text-white hover:text-isf-red transition-colors', focusRing]">
                                <span class="inline-flex h-6 w-6 items-center justify-center rounded-xs bg-isf-red text-[10px] font-bold text-white">{{ memberInitials }}</span>
                                <span>{{ sessionUser.name || "Portal Anggota" }}</span>
                            </router-link>
                            <template v-if="isLoggedIn">
                                <span class="text-neutral-500">|</span>
                                <button
                                    type="button"
                                    :disabled="loggingOut"
                                    data-testid="menu-logout"
                                    :class="['font-ui text-[10px] font-bold uppercase tracking-[0.12em] hover:text-isf-red transition-colors disabled:opacity-50', focusRing]"
                                    @click="handleLogout"
                                >Keluar</button>
                            </template>
                        </template>
                        <template v-else>
                            <router-link to="/anggota" :class="['font-ui text-[10px] font-bold uppercase tracking-[0.12em] hover:text-isf-red transition-colors', focusRing]">Portal Anggota</router-link>
                            <span class="text-neutral-500">|</span>
                            <a href="/login?redirect=/beranda" :class="['font-ui text-[10px] font-bold uppercase tracking-[0.12em] hover:text-isf-red transition-colors', focusRing]">Masuk</a>
                        </template>
                    </div>
                </div>
            </nav>
        </div>

        <!-- ═══ SEARCH PANEL ══════════════════════════════════════════════════ -->
        <div
            v-show="searchOpen"
            :id="searchId"
            class="w-full border-b border-neutral-800 bg-isf-navy text-white shadow-xl"
        >
            <form role="search" class="w-full flex flex-col gap-2.5 px-4 py-3 sm:px-6 md:px-8 xl:px-12" @submit.prevent="submitSearch">
                <div class="flex items-center gap-3 w-full">
                    <div class="min-w-0 flex-1 relative">
                        <Label for="isf-search-input" class="sr-only">Cari di Indonesia Strategy Forum</Label>
                        <Input
                            id="isf-search-input"
                            ref="searchInput"
                            v-model="searchQuery"
                            type="text"
                            inputmode="search"
                            placeholder="Cari artikel, isu, tokoh, infografik, briefing, atau video..."
                            class="font-ui focus-visible:ring-isf-red !bg-isf-navy border-neutral-700 text-white placeholder:text-neutral-400 w-full pr-8"
                            style="background-color: #0B1220;"
                        />
                        <button
                            v-if="searchQuery"
                            type="button"
                            @click="searchQuery = ''"
                            class="absolute right-2.5 top-1/2 -translate-y-1/2 text-neutral-400 hover:text-white"
                            aria-label="Bersihkan kata kunci"
                        >
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                    </div>
                    <button type="submit" :class="['rounded-md bg-isf-red px-4 py-2 font-ui text-[10px] font-bold uppercase tracking-[0.12em] text-white transition-colors hover:bg-isf-red-dark shadow-2xs shrink-0', focusRing]">Cari</button>
                </div>

                <div v-if="quickSuggestions.length" class="flex flex-wrap items-center gap-2 pt-0.5 text-xs">
                    <span class="text-neutral-400 font-ui text-[10px] font-semibold flex items-center gap-1.5 shrink-0">
                        <span class="h-1.5 w-1.5 rounded-full bg-isf-red"></span>
                        Tren Pencarian:
                    </span>
                    <div class="flex flex-wrap items-center gap-1.5">
                        <button
                            v-for="keyword in quickSuggestions"
                            :key="keyword"
                            type="button"
                            @click="selectSuggestion(keyword)"
                            class="rounded-full bg-white/10 hover:bg-isf-red hover:text-white text-neutral-300 px-2.5 py-0.5 text-[10px] font-ui transition-colors cursor-pointer"
                        >
                            {{ keyword }}
                        </button>
                    </div>
                </div>

                <p v-if="searchPending && !searchQuery?.trim()" class="w-full text-sm font-ui text-neutral-400" aria-live="polite">Pencarian akan segera tersedia.</p>
            </form>
        </div>
        <WhatsAppVerifyDialog
            v-if="isLoggedIn"
            v-model:open="waDialogOpen"
            :whatsapp="sessionUser.whatsapp"
            :verified="sessionUser.whatsappVerified"
            :verification="sessionUser.whatsappVerification"
            @updated="updateWhatsApp"
        />
    </header>
</template>

<style scoped>
/* ── Typography Emulator Variants ────────────────────────────────────────── */
.isf-header.isf-font-montserrat,
.isf-header.isf-font-montserrat :where(.font-space-grotesk, .font-ui, .font-dinish, span, a, button, nav, p, input):not(.isf-wordmark):not(.isf-wordmark *) {
    font-family: "DINish", "Helvetica Neue", Helvetica, Arial, sans-serif !important;
}

.isf-header.isf-font-montserrat :where(.isf-wordmark, .isf-wordmark *) {
    font-family: "DINish", "Helvetica Neue", Helvetica, Arial, sans-serif !important;
}

.isf-header.isf-font-arial,
.isf-header.isf-font-arial :where(.font-space-grotesk, span, a, button, nav, p, input) {
    font-family: Arial, 'Arial Rounded MT Bold', sans-serif !important;
}

.isf-header.isf-font-roboto,
.isf-header.isf-font-roboto :where(.font-space-grotesk, span, a, button, nav, p, input) {
    font-family: 'Roboto', sans-serif !important;
}

/* ── Masthead: padding collapses when scrolled ───────────────────────────── */
.isf-masthead {
    transition: padding 0.3s cubic-bezier(0.4, 0, 0.2, 1);
    padding-top: 0.875rem;
    padding-bottom: 0.875rem;
}

/* When scrolled: minimal padding so the whole masthead collapses to ~40px */
.isf-header--scrolled .isf-masthead {
    padding-top: 0.35rem;
    padding-bottom: 0.35rem;
}

/* ── Side widgets: fade out and collapse when scrolled ──────────────────── */
.isf-side {
    max-height: 50px;
    min-height: 0;
    overflow: hidden;
    transition: opacity 0.2s ease, max-height 0.3s cubic-bezier(0.4, 0, 0.2, 1);
}
.isf-header--scrolled .isf-side {
    opacity: 0;
    max-height: 0;
    min-height: 0;
    pointer-events: none;
}

/* On mobile in Row 3: title is already compact identical to scrolled, no scale jump */
@media (max-width: 639px) {
    .isf-masthead--row3 .isf-title {
        transform: none !important;
    }
}

/* ── Wordmark: stack both titles, only one visible at a time ────────────── */
.isf-wordmark {
    position: relative;
    /* Use a grid so both children occupy same cell */
    display: grid;
    place-items: center;
    min-height: 0;
}

.isf-title {
    grid-area: 1 / 1; /* Both in same grid cell */
    min-height: 0;
    will-change: opacity, transform, max-height;
}

/* Normal title: visible by default */
.isf-title--normal {
    opacity: 1;
    max-height: 70px; /* Tailored for Row 1 & Row 3 so max-height collapse starts immediately */
    min-height: 0;
    overflow: hidden;
    transform: scale(1);
    transition: opacity 0.2s ease, max-height 0.3s cubic-bezier(0.4, 0, 0.2, 1), transform 0.25s ease;
}

/* Compact title: hidden by default */
.isf-title--compact {
    opacity: 0;
    transform: scale(0.96);
    pointer-events: none;
    transition: opacity 0.25s ease 0.05s, transform 0.25s ease 0.05s;
}

/* When scrolled: swap visibility & collapse normal title so header shrinks */
.isf-header--scrolled .isf-title--normal {
    opacity: 0;
    max-height: 0 !important;
    min-height: 0;
    overflow: hidden;
    transform: scale(0.96);
    pointer-events: none;
}
.isf-header--scrolled .isf-title--compact {
    opacity: 1;
    transform: scale(1);
    pointer-events: auto;
}

/* ── Nav row: hide only while scrolling down, reveal when scrolling up ────── */
.isf-nav-row {
    max-height: 3.25rem; /* ~52px matches nav row exactly */
    opacity: 1;
    transition: max-height 0.3s cubic-bezier(0.4, 0, 0.2, 1), opacity 0.2s ease;
}
.isf-header--nav-hidden .isf-nav-row {
    max-height: 0;
    opacity: 0;
    pointer-events: none;
    border-color: transparent;
}
</style>
