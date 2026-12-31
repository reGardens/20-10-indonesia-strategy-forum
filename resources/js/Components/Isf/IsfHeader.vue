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
import { searchContent, getNavigation, getIhsg } from "@/api/services/isfPublicService";
import { syncDynamicRubrikRoutes } from "@/router/dynamicRubrikRoutes";
import { useIsfSession } from "@/Composables/useIsfSession";
import { useLandingContentVisibility } from "@/Composables/useLandingContentVisibility";
import { useMemberInteractions } from "@/Composables/useMemberInteractions";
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
const { session: sessionUser, isLoggedIn, ensureLoaded: loadSession, updateWhatsApp, clearSession } = useIsfSession();
const { isContentVisible } = useLandingContentVisibility();
const { reset: resetMemberInteractions } = useMemberInteractions();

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
        // tetap bersihkan status sesi agar halaman mengikuti status terbaru
    } finally {
        loggingOut.value = false;
    }

    if (typeof closeMenu === "function") {
        closeMenu();
    } else if (typeof menuOpen !== "undefined") {
        menuOpen.value = false;
    }

    // Untuk rute ber-middleware auth di Laravel (/anggota, /member/dashboard),
    // reload akan me-redirect ke /login; reset state secara in-place agar tetap di halaman ini.
    const currentPath = route?.path || "";
    if (
        currentPath === "/anggota" ||
        currentPath.startsWith("/anggota/") ||
        currentPath === "/member" ||
        currentPath === "/member/dashboard"
    ) {
        clearSession?.();
        resetMemberInteractions?.();
        return;
    }

    // Muat ulang penuh agar shell blade, header, dan data per-sesi (mis. form ulasan) ikut ter-reset
    // sambil tetap berada di halaman saat ini tanpa redirect.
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
let isTransitioningToExpanded = false;
let expandSettleTimer = null;

// NOTE PENTING: THRESHOLD HARUS MEMENUHI expandThreshold >= (spacerHeight - compactHeight) DAN navHideThreshold >= spacerHeight - 34
// AGAR SAAT SCROLL NAIK ATAU TURUN HEADER TIDAK PERNAH LEBIH PENDEK DARI SISA SPACER (MENCEGAH GAP PUTIH DI BAWAH MENU).
const collapseThreshold = 110;
const navHideThreshold = 120;
const expandThreshold = 56;

function markExpandTransition() {
    isTransitioningToExpanded = true;
    if (expandSettleTimer) clearTimeout(expandSettleTimer);
    expandSettleTimer = setTimeout(() => {
        isTransitioningToExpanded = false;
        expandSettleTimer = null;
        updateSpacerHeight();
    }, 420);
}

function handleScroll() {
    if (typeof window === "undefined") return;
    // Jangan tutup menu hamburger atau ubah header saat drawer menu sedang terbuka
    if (menuOpen.value) return;

    const immediateY = Math.max(0, window.scrollY || 0);
    // Saat scroll cepat hingga mentok ke atas, langsung kembalikan state header tanpa menunggu frame rAF berikutnya
    if (immediateY <= expandThreshold && (isScrolled.value || isNavHidden.value)) {
        markExpandTransition();
        isScrolled.value = false;
        isNavHidden.value = false;
        lastScrollY = immediateY;
    }

    if (scrollTicking) return;
    scrollTicking = true;
    window.requestAnimationFrame(() => {
        if (menuOpen.value) {
            scrollTicking = false;
            return;
        }
        const y = Math.max(0, window.scrollY || 0);
        const delta = y - lastScrollY;

        if (!isScrolled.value && y > collapseThreshold) {
            if (expandSettleTimer) {
                clearTimeout(expandSettleTimer);
                expandSettleTimer = null;
            }
            isTransitioningToExpanded = false;
            isScrolled.value = true;
            searchOpen.value = false;
        } else if (isScrolled.value && y <= expandThreshold) {
            markExpandTransition();
            isScrolled.value = false;
        }

        // Scroll ke bawah menyembunyikan nav row (setelah y > navHideThreshold agar tidak ada gap putih);
        // scroll ke atas memunculkannya kembali seketika
        if (y <= expandThreshold) {
            if (isNavHidden.value) markExpandTransition();
            isNavHidden.value = false;
        } else if (y > navHideThreshold && delta > 4) {
            isNavHidden.value = true;
            searchOpen.value = false;
        } else if (delta < -4) {
            if (isNavHidden.value) markExpandTransition();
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
const mastheadRef = ref(null);
const navRowRef = ref(null);
// NOTE PENTING: JANGAN KEMBALIKAN <style scoped> DI KOMPONEN INI. SEMUA CSS HEADER (.isf-header, .isf-masthead, .isf-wordmark-*) HARUS TETAP DI resources/css/isf.css BAGIAN 5 AGAR TIDAK SPLIT KE CHUNK ASINKRON DAN TIDAK GLITCH SAAT REFRESH.
// NOTE PENTING: GUNAKAN Math.floor(headerRef.getBoundingClientRect().height) AGAR SPACER TIDAK MELEBIHI TINGGI HEADER DAN TIDAK MUNCUL GAP PUTIH DI BAWAH MENU.
const spacerHeight = ref(
    typeof window !== "undefined"
        ? window.innerWidth >= 1536
            ? 139
            : window.innerWidth >= 1280
              ? 128
              : window.innerWidth >= 1024
                ? 124
                : window.innerWidth >= 768
                  ? 118
                  : window.innerWidth >= 640
                    ? 118
                    : 114
        : 114,
);
let headerResizeObserver = null;

function updateSpacerHeight() {
    if (
        isScrolled.value ||
        isNavHidden.value ||
        isTransitioningToExpanded ||
        menuOpen.value ||
        searchOpen.value
    ) {
        return;
    }
    if (headerRef.value) {
        const rectHeight = Math.floor(headerRef.value.getBoundingClientRect().height);
        if (rectHeight > 60) {
            spacerHeight.value = rectHeight;
            return;
        }
    }
    if (mastheadRef.value && navRowRef.value) {
        const h = mastheadRef.value.offsetHeight + 2 + navRowRef.value.offsetHeight;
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
        label: "Kebijakan",
        to: "/kebijakan",
        group: "rubrik",
        children: [
            { label: "Semua Kebijakan", to: "/kebijakan" },
            { label: "Politik", to: "/kebijakan/kebijakan-politik" },
            { label: "Hukum", to: "/kebijakan/kebijakan-hukum" },
            { label: "Korupsi", to: "/kebijakan/kebijakan-korupsi" },
            { label: "Ekonomi", to: "/kebijakan/kebijakan-ekonomi" },
            { label: "Pemilu", to: "/kebijakan/kebijakan-pemilu" },
            { label: "Pendidikan", to: "/kebijakan/kebijakan-pendidikan" },
            { label: "Policy Brief", to: "/kebijakan/policy-brief" },
            { label: "Monitoring Kebijakan", to: "/kebijakan/monitoring" },
            { label: "ISF Insight", to: "/kebijakan/isf-insight" },
            { label: "Database Peraturan", to: "/kebijakan/database-peraturan" },
        ],
    },
    {
        label: "Hukum",
        to: "/hukum",
        group: "rubrik",
        children: [
            { label: "Semua Artikel Hukum", to: "/hukum" },
            { label: "Perundang-undangan", to: "/hukum/regulasi" },
            { label: "Putusan Peradilan", to: "/hukum/putusan" },
            { label: "Kasus Hukum", to: "/hukum/kasus" },
            { label: "Penegakkan Hukum", to: "/hukum/penegakkan-hukum" },
            { label: "Glosarium A–Z", to: "/hukum/glosarium" },
        ],
    },
    {
        label: "Opini Publik",
        to: "/opini",
        group: "rubrik",
        children: [
            { label: "Semua Opini", to: "/opini" },
            { label: "Politik", to: "/opini/opini-politik" },
            { label: "Hukum", to: "/opini/opini-hukum" },
            { label: "Korupsi", to: "/opini/opini-korupsi" },
            { label: "Ekonomi", to: "/opini/opini-ekonomi" },
            { label: "Pemilu", to: "/opini/opini-pemilu" },
            { label: "Pendidikan", to: "/opini/opini-pendidikan" },
            { label: "Jajak Pendapat", to: "/opini/polling" },
            { label: "Kutipan Publik", to: "/opini/kutipan" },
        ],
    },
    {
        label: "Sosok",
        to: "/sosok",
        group: "rubrik",
        children: [
            { label: "Semua Tokoh", to: "/sosok" },
            { label: "Eksekutif & Birokrat", to: "/sosok/eksekutif-birokrat" },
            { label: "Legislatif & Politisi", to: "/sosok/legislatif-politisi" },
            { label: "Hukum & Yudikatif", to: "/sosok/hukum-yudikatif" },
            { label: "Akademisi & Pakar", to: "/sosok/akademisi-pakar" },
            { label: "Ekonom & Pelaku Usaha", to: "/sosok/ekonom-pelaku-usaha" },
            { label: "Aktivis & Masyarakat Sipil", to: "/sosok/aktivis-masyarakat-sipil" },
            { label: "Tokoh Masyarakat & Agama", to: "/sosok/tokoh-masyarakat-agama" },
        ],
    },
    {
        label: "Media",
        to: "/media",
        group: "rubrik",
        children: [
            { label: "YouTube", to: "/media?platform=youtube" },
            { label: "Instagram", to: "/media?platform=instagram" },
            { label: "TikTok", to: "/media?platform=tiktok" },
        ],
    },
    { label: "Survei", to: "/survei", group: "rubrik" },
    { label: "Member", to: "/anggota", group: "fitur" },
];

// Menu dari CMS Kategori yang disisipkan server (spa.blade.php) → langsung benar saat refresh.
const SUBMENU_ROUTE_ACL_MAP = {
    "/politik": "politik_artikel",
    "/hukum": "hukum_artikel",
    "/hukum/glosarium": "hukum_glosarium",
    "/kebijakan": "kebijakan_artikel",
    "/kebijakan-publik": "kebijakan_artikel",
    "/kebijakan/policy-brief": "kebijakan_policy_brief",
    "/kebijakan-publik/policy-brief": "kebijakan_policy_brief",
    "/kebijakan/isf-insight": "kebijakan_insight",
    "/kebijakan-publik/isf-insight": "kebijakan_insight",
    "/kebijakan/database-peraturan": "kebijakan_database_peraturan",
    "/kebijakan-publik/database-peraturan": "kebijakan_database_peraturan",
    "/opini": "opini_sorotan",
    "/opini-publik": "opini_sorotan",
    "/opini/polling": "opini_reader_poll",
    "/opini-publik/polling": "opini_reader_poll",
    "/opini/kutipan": "opini_kutipan_publik",
    "/opini-publik/kutipan": "opini_kutipan_publik",
};

const TOP_LEVEL_ROUTE_ACL_MAP = {
    "/sosok": "sosok_direktori",
    "/media": "halaman_media",
    "/survei": "halaman_survei",
};

function sanitizeNavigationLinks(links) {
    if (!Array.isArray(links)) return [];
    return links
        .filter((item) => {
            if (!item || typeof item !== "object") return false;
            const to = String(item.to || "").trim().toLowerCase().split("?")[0];
            if (item.id && !isContentVisible(`kategori_${item.id}`)) return false;
            const topAcl = TOP_LEVEL_ROUTE_ACL_MAP[to];
            if (topAcl && !isContentVisible(topAcl)) return false;
            return true;
        })
        .map((item) => {
            if (!Array.isArray(item.children)) return item;
            const parentTo = String(item.to || "").trim().toLowerCase();
            const filteredChildren = item.children.filter((c) => {
                if (!c || typeof c !== "object") return false;
                const lbl = String(c.label || "").trim().toLowerCase();
                const childToRaw = String(c.to || "").trim().toLowerCase();
                const childPath = childToRaw.split("?")[0];
                if (parentTo === "/media" && (lbl === "semua media" || childToRaw === "/media")) {
                    return false;
                }
                if (c.id && !isContentVisible(`subkategori_${c.id}`)) {
                    return false;
                }
                const subAcl = SUBMENU_ROUTE_ACL_MAP[childPath];
                if (subAcl && !isContentVisible(subAcl)) {
                    return false;
                }
                return true;
            });
            return {
                ...item,
                children: filteredChildren,
            };
        });
}
function serverNavLinks() {
    if (typeof window === "undefined") return null;
    const nav = window.__ISF_NAVIGATION__;
    return Array.isArray(nav) && nav.length > 0 ? nav : null;
}
const rawNavLinks = ref(serverNavLinks() || DEFAULT_NAV_LINKS);
const navLinks = computed(() => sanitizeNavigationLinks(rawNavLinks.value));
async function loadNavigation() {
    try {
        const res = await getNavigation();
        if (Array.isArray(res?.data) && res.data.length > 0) {
            rawNavLinks.value = res.data;
            syncDynamicRubrikRoutes(router, res.data);
            await nextTick(updateSpacerHeight);
        }
    } catch {
        // Fallback ke DEFAULT_NAV_LINKS
    }
}

const openSubmenus = ref({});
const hoveredDesktopMenu = ref(null);
let desktopHoverTimer = null;

function onDesktopMenuEnter(label) {
    if (desktopHoverTimer) {
        clearTimeout(desktopHoverTimer);
        desktopHoverTimer = null;
    }
    hoveredDesktopMenu.value = label;
}

function onDesktopMenuLeave() {
    if (desktopHoverTimer) {
        clearTimeout(desktopHoverTimer);
    }
    desktopHoverTimer = setTimeout(() => {
        hoveredDesktopMenu.value = null;
        desktopHoverTimer = null;
    }, 110);
}

function closeDesktopMenu() {
    if (desktopHoverTimer) {
        clearTimeout(desktopHoverTimer);
        desktopHoverTimer = null;
    }
    hoveredDesktopMenu.value = null;
}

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

function isSubmenuActive(to) {
    if (!to || !String(to).startsWith("/")) return false;
    const [targetPath, targetSearch] = String(to).split("?");
    if ((route?.path || "") !== targetPath) return false;
    if (!targetSearch) {
        return !route?.query?.platform;
    }
    const params = new URLSearchParams(targetSearch);
    for (const [k, v] of params.entries()) {
        if (String(route?.query?.[k] || "") !== v) return false;
    }
    return true;
}

const DEFAULT_IHSG = {
    ihsg_value: "7.450",
    ihsg_change: "+0.3%",
    ihsg_trend: "up",
    usd_idr_value: "15.620",
    usd_idr_change: "0.0%",
    usd_idr_trend: "flat",
};

function serverIhsg() {
    if (typeof window === "undefined") return null;
    const raw = window.__ISF_IHSG__;
    return raw && typeof raw === "object" && raw.ihsg_value
        ? { ...DEFAULT_IHSG, ...raw }
        : null;
}

const ihsg = ref(serverIhsg() || DEFAULT_IHSG);
const ihsgChangeClass = computed(() => {
    const trend = ihsg.value?.ihsg_trend || "up";
    if (trend === "down") return "text-red-400";
    if (trend === "flat") return "text-neutral-300";
    return "text-emerald-400";
});

async function loadIhsg() {
    try {
        const res = await getIhsg();
        if (res?.data && res.data.ihsg_value) {
            ihsg.value = { ...DEFAULT_IHSG, ...res.data };
        }
    } catch {
        // Pertahankan fallback bawaan / data SSR jika Sectors API tidak tersedia
    }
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
        closeDesktopMenu();
    } else {
        openSubmenus.value = {};
    }
}

function closeMenu() {
    menuOpen.value = false;
    openSubmenus.value = {};
    menuToggle.value?.focus({ preventScroll: true });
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
        closeDesktopMenu();
    }
}

// ─── Lifecycle ───────────────────────────────────────────────────────────────
onMounted(() => {
    lastScrollY = Math.max(0, window.scrollY || 0);
    isScrolled.value = lastScrollY > collapseThreshold;
    window.addEventListener("keydown", handleGlobalKeydown);
    window.addEventListener("scroll", handleScroll, { passive: true });
    window.addEventListener("resize", updateSpacerHeight, { passive: true });
    updateSpacerHeight();
    nextTick(updateSpacerHeight);
    if (typeof ResizeObserver !== "undefined") {
        headerResizeObserver = new ResizeObserver(() => updateSpacerHeight());
        if (headerRef.value) headerResizeObserver.observe(headerRef.value);
        if (mastheadRef.value) headerResizeObserver.observe(mastheadRef.value);
        if (navRowRef.value) headerResizeObserver.observe(navRowRef.value);
    }
    if (typeof document !== "undefined" && document.fonts?.ready) {
        document.fonts.ready.then(() => {
            nextTick(updateSpacerHeight);
        });
    }
    // Seed initial state without waiting for a scroll event
    handleScroll();
    loadSession();
    if (!serverNavLinks()) loadNavigation();
    if (!serverIhsg()) loadIhsg();
    loadQuickSuggestions();
});

function setBodyScrollLock(locked) {
    if (typeof document === "undefined") return;
    document.documentElement.style.overflow = locked ? "hidden" : "";
    document.body.style.overflow = locked ? "hidden" : "";
}

watch(menuOpen, (isOpen) => {
    setBodyScrollLock(isOpen);
    if (!isOpen) {
        openSubmenus.value = {};
    }
});

onBeforeUnmount(() => {
    if (desktopHoverTimer) {
        clearTimeout(desktopHoverTimer);
        desktopHoverTimer = null;
    }
    if (expandSettleTimer) {
        clearTimeout(expandSettleTimer);
        expandSettleTimer = null;
    }
    setBodyScrollLock(false);
    headerResizeObserver?.disconnect();
    headerResizeObserver = null;
    window.removeEventListener("keydown", handleGlobalKeydown);
    window.removeEventListener("scroll", handleScroll);
    window.removeEventListener("resize", updateSpacerHeight);
});

watch(() => route?.fullPath, () => {
    menuOpen.value = false;
    openSubmenus.value = {};
    closeDesktopMenu();
    isNavHidden.value = false;
    nextTick(updateSpacerHeight);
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
        class="isf-header-spacer w-full shrink-0 bg-isf-navy"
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
            'isf-header fixed top-0 left-0 right-0 z-50 w-full bg-isf-navy text-white flex flex-col',
            'isf-font-' + currentFont,
            { 'isf-header--scrolled': isScrolled, 'isf-header--nav-hidden': isNavHidden },
        ]"
        style="overflow-anchor: none;"
    >
        <!-- ═══ MASTHEAD ════════════════════════════════════════════════════ -->
        <div
            ref="mastheadRef"
            class="isf-masthead isf-masthead--row3 mx-auto w-full max-w-[1920px] flex items-center justify-between gap-2.5 sm:gap-4 lg:gap-5 px-4 sm:px-6 md:px-8 xl:px-12 shrink-0"
        >

            <!-- Sisi Kiri (tablet/desktop >= sm): Icon ISF dekat divider kiri + MENCERDASKAN INDONESIA -->
            <div
                class="isf-side isf-side--left hidden sm:flex flex-col items-end justify-center sm:w-[145px] lg:w-[205px] xl:w-[240px] text-right font-ui select-none shrink-0"
            >
                <div class="isf-side-date-group flex flex-col items-end">
                    <router-link
                        to="/beranda"
                        aria-label="Indonesia Strategy Forum"
                        class="inline-flex items-center focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-isf-red shrink-0"
                    >
                        <img
                            src="/images/isf/ISF-Logo-Header.png"
                            alt="ISF"
                            class="isf-masthead-icon h-7 lg:h-8 xl:h-9 w-auto object-contain"
                        />
                    </router-link>
                    <span
                        :class="[
                            'text-[9px] lg:text-[10px] font-bold tracking-[0.08em] text-neutral-300 uppercase whitespace-nowrap leading-tight transition-all duration-300',
                            isScrolled ? 'mt-0' : 'mt-1',
                        ]"
                    >
                        MENCERDASKAN INDONESIA
                    </span>
                </div>
            </div>

            <!-- Divider Kiri Branding -->
            <span
                aria-hidden="true"
                class="isf-masthead-divider hidden lg:block w-px self-stretch my-1.5 bg-white/10 shrink-0"
            ></span>

            <!-- Tengah: Mobile (<sm) [Logo ISF | Indonesia / Strategy / Forum]; Desktop (>=sm) 4.35rem UPPERCASE -->
            <router-link
                to="/beranda"
                :class="['isf-wordmark group mx-auto flex flex-1 items-center justify-center min-w-0 text-center leading-none no-underline', focusRing]"
            >
                <div class="isf-title flex items-center justify-center select-none max-w-full min-w-0">
                    <div
                        :class="[
                            'isf-wordmark-row3 flex items-center justify-center sm:gap-x-0 max-w-full min-w-0 transition-all duration-300 ease-out',
                            isScrolled ? 'gap-x-2' : 'gap-x-2.5',
                        ]"
                    >
                        <img
                            src="/images/isf/ISF-Logo-Header.png"
                            alt="ISF"
                            :class="[
                                'isf-mobile-wordmark-icon sm:hidden w-auto object-contain shrink-0',
                                isScrolled ? 'h-4' : 'h-10',
                            ]"
                        />
                        <span
                            aria-hidden="true"
                            :class="[
                                'sm:hidden w-px shrink-0 transition-all duration-300',
                                isScrolled ? 'h-3.5 bg-white/30' : 'self-stretch my-0.5 bg-white/10',
                            ]"
                        ></span>
                        <span
                            :class="[
                                'isf-wordmark-name justify-between text-left sm:text-center font-black sm:font-bold text-[16px] leading-[1.02] sm:text-[1.6rem] md:text-[2.05rem] lg:text-[2.55rem] xl:text-[3.15rem] 2xl:text-[3.8rem] sm:leading-[0.78] sm:pt-0 sm:pb-[0.08em] text-white font-dinish uppercase tracking-[1.2px] sm:tracking-[1.5px] sm:flex-row sm:items-center sm:justify-center sm:gap-x-3 sm:whitespace-nowrap',
                                isScrolled ? 'flex flex-row items-center gap-x-1 whitespace-nowrap' : 'flex flex-col',
                            ]"
                        ><span class="font-dinish">Indonesia</span>{{ " " }}<span class="font-dinish">Strategy</span>{{ " " }}<span class="font-dinish">Forum</span></span>
                    </div>
                </div>
            </router-link>

            <!-- Divider Kanan Branding -->
            <span
                aria-hidden="true"
                class="isf-masthead-divider hidden lg:block w-px self-stretch my-1.5 bg-white/10 shrink-0"
            ></span>

            <!-- Spacer penyeimbang tablet dihapus; diganti IHSG/USD agar tetap tampil saat scroll di sm+ maupun mobile (< sm) -->
            <div class="isf-masthead-right isf-side isf-side--right hidden sm:flex flex-col items-start justify-center sm:w-[145px] lg:w-[205px] xl:w-[240px] text-left font-ui select-none shrink-0">
                <div
                    :class="[
                        'isf-side-subrow text-[10px] sm:text-[11px] lg:text-[12px] font-semibold text-neutral-300 tracking-[0.04em] whitespace-nowrap leading-tight',
                    ]"
                >
                    USD/IDR {{ ihsg.usd_idr_value }}
                </div>
                <div
                    :class="[
                        'text-[10px] sm:text-[11px] lg:text-[12px] font-semibold text-neutral-200 tracking-[0.04em] whitespace-nowrap leading-tight',
                        isScrolled ? 'mt-0' : 'mt-0.5',
                    ]"
                >
                    IHSG {{ ihsg.ihsg_value }}
                    <span :class="[ihsgChangeClass, 'font-bold']">({{ ihsg.ihsg_change }})</span>
                </div>
            </div>

        </div>

        <!-- Red accent line (4px normal -> 2px saat scroll & mengecil) -->
        <div
            data-testid="isf-header-red-border"
            :class="['w-full bg-isf-red shrink-0 transition-[height] duration-200', isScrolled ? 'h-[2px]' : 'h-[4px]']"
        ></div>

        <!-- ═══ NAVIGATION ROW ════════════════════════════════════════════════ -->
        <div ref="navRowRef" class="isf-nav-row border-b border-neutral-800 bg-isf-navy overflow-hidden lg:overflow-visible shrink-0">
            <!-- Tanggal di bawah garis merah pada tablet (< lg), disembunyikan di mobile (< sm) -->
            <div class="hidden sm:block lg:hidden border-b border-white/10 px-4 sm:px-6 py-1 text-center font-ui text-[10px] font-bold tracking-[0.08em] text-neutral-300 uppercase">
                {{ currentDateStr }}
            </div>
            <div class="mx-auto w-full max-w-[1920px] flex items-center justify-between gap-3 lg:gap-5 px-4 sm:px-6 md:px-8 xl:px-12 py-1.5">

                <!-- Hamburger (HANYA tampil di mobile/tablet < lg; di-hide di desktop) -->
                <div class="flex lg:hidden items-center justify-start shrink-0">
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

                <!-- Tanggal di bawah garis merah sisi kiri desktop (lg+): kanan rata dengan Logo ISF & MENCERDASKAN INDONESIA -->
                <div class="hidden lg:flex items-center justify-end lg:w-[205px] xl:w-[240px] text-right shrink-0">
                    <span class="font-ui text-[10px] font-bold tracking-[0.08em] text-neutral-300 uppercase whitespace-nowrap">
                        {{ currentDateStr }}
                    </span>
                </div>

                <!-- Spacer penyeimbang lebar divider kiri agar menu tengah tetap simetris -->
                <span aria-hidden="true" class="hidden lg:block w-px shrink-0"></span>

                <!-- Nav links (tengah) - Desktop: hover dropdown chevron smooth iOS spring; Mobile: horizontal scrollable -->
                <nav
                    aria-label="Navigasi utama"
                    class="isf-no-scrollbar min-w-0 flex-1 overflow-x-auto overflow-y-hidden lg:overflow-visible px-1 sm:px-2 flex items-center scroll-smooth overscroll-x-contain"
                >
                    <ul class="mx-auto flex items-center gap-x-3 sm:gap-x-4 xl:gap-x-5 py-1 font-ui text-[12px] sm:text-[13px] font-semibold xl:text-[14px] uppercase tracking-[0.04em] whitespace-nowrap shrink-0">
                        <template v-for="(group, groupIndex) in NAV_GROUPS" :key="groupIndex">
                            <li v-if="groupIndex > 0 && group.length > 0" aria-hidden="true" class="mx-1 h-3.5 w-px bg-neutral-700 shrink-0"></li>
                            <li
                                v-for="link in group"
                                :key="link.label"
                                class="relative flex items-center shrink-0"
                                @mouseenter="link.children?.length ? onDesktopMenuEnter(link.label) : undefined"
                                @mouseleave="link.children?.length ? onDesktopMenuLeave() : undefined"
                            >
                                <router-link
                                    v-if="link.to.startsWith('/')"
                                    :to="link.to"
                                    :class="[
                                        'inline-flex items-center gap-1 whitespace-nowrap py-1 border-y-2 border-transparent transition-colors text-neutral-300 hover:text-white',
                                        focusRing,
                                    ]"
                                    active-class="!border-b-isf-red !text-white font-bold"
                                    @click="closeDesktopMenu"
                                >
                                    <span class="inline-flex items-center leading-none">{{ link.label }}</span>
                                    <span
                                        v-if="link.children?.length"
                                        class="hidden lg:inline-flex items-center justify-center self-center opacity-90 transition-transform duration-200 ease-out shrink-0"
                                        :class="hoveredDesktopMenu === link.label ? 'rotate-180 text-isf-red opacity-100' : ''"
                                        aria-hidden="true"
                                    >
                                        <svg class="w-3.5 h-3.5 block" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.25" stroke-linecap="round" stroke-linejoin="round">
                                            <path d="M5.5 8 10 12.5 14.5 8" />
                                        </svg>
                                    </span>
                                </router-link>
                                <a
                                    v-else
                                    href="#"
                                    aria-disabled="true"
                                    title="Halaman belum tersedia"
                                    :class="['inline-flex items-center gap-1.5 whitespace-nowrap py-1 leading-normal border-b-2 border-transparent transition-colors text-neutral-300 hover:text-white', focusRing]"
                                    @click.prevent
                                >
                                    <span class="leading-none">{{ link.label }}</span>
                                </a>

                                <!-- Desktop Apple/iOS Spring Hover Submenu Dropdown (hidden until hovered) -->
                                <Transition
                                    enter-active-class="transition duration-200 ease-out"
                                    enter-from-class="opacity-0 -translate-y-1.5 scale-95"
                                    enter-to-class="opacity-100 translate-y-0 scale-100"
                                    leave-active-class="transition duration-150 ease-in"
                                    leave-from-class="opacity-100 translate-y-0 scale-100"
                                    leave-to-class="opacity-0 -translate-y-1 scale-95"
                                >
                                    <div
                                        v-if="link.children?.length"
                                        v-show="hoveredDesktopMenu === link.label"
                                        :data-testid="`desktop-dropdown-${link.label}`"
                                        :aria-hidden="hoveredDesktopMenu === link.label ? 'false' : 'true'"
                                        class="hidden lg:block absolute left-0 top-full pt-1.5 z-50"
                                    >
                                        <div
                                            class="min-w-[215px] max-w-[270px] rounded-xl border border-white/15 bg-isf-navy/95 backdrop-blur-md p-1.5 shadow-[0_20px_45px_-10px_rgba(0,0,0,0.65)] origin-top"
                                        >
                                            <ul class="space-y-0.5 max-h-[65vh] overflow-y-auto overscroll-contain">
                                                <li v-for="sub in link.children" :key="sub.to">
                                                    <router-link
                                                        :to="sub.to"
                                                        :class="[
                                                            'block px-3 py-1.5 rounded-lg text-[12px] font-medium transition-colors truncate',
                                                            isSubmenuActive(sub.to)
                                                                ? 'bg-isf-red/20 text-white font-bold'
                                                                : 'text-neutral-200 hover:bg-white/10 hover:text-white',
                                                        ]"
                                                        @click="closeDesktopMenu"
                                                    >
                                                        {{ sub.label }}
                                                    </router-link>
                                                </li>
                                            </ul>
                                        </div>
                                    </div>
                                </Transition>
                            </li>
                        </template>
                    </ul>
                </nav>

                <!-- Spacer penyeimbang lebar divider kanan agar kolom aksi sejajar presisi dengan USD/IDR & IHSG -->
                <span aria-hidden="true" class="hidden lg:block w-px shrink-0"></span>

                <!-- Sisi Kanan Nav Row: Lonceng, Profil/Masuk & Search di bawah garis merah sejajar kiri dengan USD/IDR & IHSG -->
                <div class="flex items-center justify-end lg:justify-start gap-1.5 sm:gap-2.5 lg:w-[205px] xl:w-[240px] shrink-0">
                    <template v-if="isLoggedIn">
                        <IsfNotificationMenu />
                        <IsfProfileMenu
                            :name="sessionUser.name"
                            :initials="memberInitials"
                            :avatar-url="sessionUser.avatar_url"
                            :logging-out="loggingOut"
                            :whatsapp-status="whatsappStatus"
                            @logout="handleLogout"
                            @verify-whatsapp="waDialogOpen = true"
                        />
                    </template>
                    <template v-else>
                        <a
                            href="/login?redirect=/beranda"
                            :class="['whitespace-nowrap font-ui text-[10px] md:text-[12px] font-bold uppercase tracking-[0.1em] rounded-md border border-white/30 px-2.5 py-1 text-white transition-all hover:border-isf-red hover:bg-isf-red hover:text-white shadow-2xs', focusRing]"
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

        <!-- ═══ HAMBURGER DRAWER (MOBILE/TABLET VIEW, Smooth Slide) ═══════════════ -->
        <Transition
            enter-active-class="transition-all duration-300 ease-out overflow-hidden"
            enter-from-class="opacity-0 max-h-0 -translate-y-2"
            enter-to-class="opacity-100 max-h-[85dvh] translate-y-0"
            leave-active-class="transition-all duration-200 ease-in overflow-hidden"
            leave-from-class="opacity-100 max-h-[85dvh] translate-y-0"
            leave-to-class="opacity-0 max-h-0 -translate-y-2"
        >
        <div
            v-show="menuOpen"
            :id="menuId"
            class="lg:hidden absolute left-0 right-0 top-full z-50 w-full overflow-y-auto overscroll-y-contain touch-pan-y border-b border-neutral-800 bg-isf-navy text-white shadow-xl"
            :style="{
                maxHeight: `calc(100dvh - ${spacerHeight}px)`,
                WebkitOverflowScrolling: 'touch',
            }"
            @keydown.esc="closeMenu"
        >
            <nav aria-label="Menu lengkap" class="mx-auto w-full max-w-[1920px] px-4 py-4 sm:px-6 md:px-8 xl:px-12">
                <ul class="grid grid-cols-1 gap-x-6 gap-y-1.5 font-ui text-[14px] font-semibold uppercase sm:grid-cols-2 lg:grid-cols-4 lg:gap-y-2.5">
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
                                    class="h-3.5 w-3.5 transition-transform duration-200"
                                    :class="openSubmenus[link.label] ? 'rotate-180 text-isf-red' : ''"
                                    viewBox="0 0 20 20"
                                    fill="none"
                                    stroke="currentColor"
                                    stroke-width="2.25"
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                    aria-hidden="true"
                                >
                                    <path d="M5.5 8 10 12.5 14.5 8" />
                                </svg>
                            </button>
                        </div>

                        <div
                            v-if="link.children?.length"
                            :class="[
                                'grid transition-[grid-template-rows,opacity] duration-250 ease-out',
                                openSubmenus[link.label] ? 'grid-rows-[1fr] opacity-100' : 'grid-rows-[0fr] opacity-0',
                            ]"
                        >
                            <ul
                                :id="`submenu-${link.label}`"
                                class="overflow-hidden mt-1 ml-2.5 border-l border-isf-red/50 pl-3 space-y-1 text-[12px] font-medium text-neutral-300"
                                :class="openSubmenus[link.label] ? 'py-1' : 'py-0'"
                            >
                                <li v-for="sub in link.children" :key="sub.to">
                                    <router-link
                                        :to="sub.to"
                                        :class="[
                                            'block py-0.5 hover:text-white transition-colors',
                                            isSubmenuActive(sub.to) ? 'text-isf-red font-bold' : '',
                                            focusRing,
                                        ]"
                                    >
                                        {{ sub.label }}
                                    </router-link>
                                </li>
                            </ul>
                        </div>
                    </li>
                </ul>
                <div class="mt-4 flex flex-wrap items-center justify-between gap-4 border-t border-neutral-800 pt-3">
                    <div class="flex items-center gap-4">
                        <template v-if="isLoggedIn">
                            <router-link :to="{ path: '/anggota', query: { tab: 'profil' } }" :class="['flex items-center gap-2 font-ui text-[12px] font-bold text-white hover:text-isf-red transition-colors', focusRing]">
                                <span class="inline-flex h-6 w-6 items-center justify-center overflow-hidden rounded-xs bg-isf-red text-[10px] font-bold text-white">
                                    <img v-if="sessionUser.avatar_url" :src="sessionUser.avatar_url" :alt="sessionUser.name" class="h-full w-full object-cover" />
                                    <span v-else>{{ memberInitials }}</span>
                                </span>
                                <span>{{ sessionUser.name || "Member" }}</span>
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
                            <router-link to="/anggota" :class="['font-ui text-[10px] font-bold uppercase tracking-[0.12em] hover:text-isf-red transition-colors', focusRing]">Member</router-link>
                            <span class="text-neutral-500">|</span>
                            <a href="/login?redirect=/beranda" :class="['font-ui text-[10px] font-bold uppercase tracking-[0.12em] hover:text-isf-red transition-colors', focusRing]">Masuk</a>
                        </template>
                    </div>
                </div>
            </nav>
        </div>
        </Transition>

        <!-- ═══ SEARCH PANEL ══════════════════════════════════════════════════ -->
        <div
            v-show="searchOpen"
            :id="searchId"
            class="w-full border-b border-neutral-800 bg-isf-navy text-white shadow-xl"
        >
            <form role="search" class="mx-auto w-full max-w-[1920px] flex flex-col gap-2.5 px-4 py-3 sm:px-6 md:px-8 xl:px-12" @submit.prevent="submitSearch">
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
