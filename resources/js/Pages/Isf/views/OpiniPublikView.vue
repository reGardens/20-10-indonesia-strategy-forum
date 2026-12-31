<script setup>
/**
 * OpiniPublikView.vue — Halaman Landing Rubrik Opini Publik ISF (/opini-publik & sub-kategori).
 *
 * Mengimplementasikan:
 * - Header Hero bergaya editorial navy konsisten dengan Politik & Hukum:
 *   Breadcrumb responsif, kicker badge, serif heading, dan quick pill tabs.
 * - Subkategori: Op-Ed (tamu/akademisi), Editorial ISF (pandangan resmi redaksi), Surat Pembaca.
 * - Fitur Khusus:
 *   1. Section 1: Sorotan Opini Publik (Headline utama bergaya editorial 12-kolom).
 *   2. Section 2: Reader Poll (Navy frame interaktif isu hangat dengan label non-ilmiah).
 *   3. Section 3: Kutipan Publik (Cream frame kutipan tajam tokoh & netizen).
 *   4. Section 4: Surat Pembaca (Daftar kontribusi masyarakat terkurasi + modal form kirim surat).
 *   5. Section 5: Artikel Terbaru (Grid 2-kolom bergaris pembatas, line-clamp-2 deskripsi, tampil di semua filter).
 * - Skeleton loader desktop dan mobile yang presisi mencerminkan struktur konten.
 * - Identitas visual: Navy #0B1220, Crimson Red #E10600, Cream #FBF9F4, serif editorial headline, Space Grotesk UI.
 */
import { computed, ref, watch, onMounted, onBeforeUnmount } from "vue";
import { useRoute, useRouter, RouterLink } from "vue-router";
import {
    IconArrowLeft,
    IconClock,
    IconUser,
    IconArrowRight,
    IconChevronRight,
    IconFileText,
    IconQuote,
    IconMail,
    IconSend,
    IconCheck,
    IconMapPin,
    IconFlame,
    IconAward,
    IconShieldCheck,
    IconPhoto,
    IconX,
} from "@tabler/icons-vue";
import {
    IsfArticleListGrid,
    IsfLink,
    SectionHeading,
    SectionHeadingSkeleton,
    ReaderPollCard,
    KutipanPublikCard,
    SosokTerkaitLinks,
    CardSaveLikeActions,
} from "@/Components/Isf";
import Pagination from "@/Components/UI/Pagination.vue";
import RubrikSearchDateBar from "@/Components/Isf/RubrikSearchDateBar.vue";
import ErrorMessage from "@/Pages/Cms/components/shared/ErrorMessage.vue";
import { formatDate } from "@/Utils/formatters";
import { getSyncedRubrikTitle, getSyncedRubrikDescription, getSyncedSubkategoriName } from "@/Utils/isfNavigationTitle";
import { getOpiniPublik } from "@/api/services/isfPublicService";
import { useIsfContent } from "@/Composables/useIsfContent";
import { useIsfSession } from "@/Composables/useIsfSession";
import { useMemberInteractions } from "@/Composables/useMemberInteractions";
import { useLandingContentVisibility } from "@/Composables/useLandingContentVisibility";

const route = useRoute();
const router = useRouter();
const { isLoggedIn, ensureLoaded } = useIsfSession();
const { isAdminOrSuperAdmin, ensureLoaded: ensureInteractionsLoaded } = useMemberInteractions();
const { isContentVisible } = useLandingContentVisibility();

const sectionPad = "px-3 lg:px-4 xl:px-[30px]";
const linkClass =
    "focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-isf-red focus-visible:ring-offset-2";

// Subkategori dari URL parameter (op-ed, editorial, surat-pembaca, polling, kutipan)
const currentSubkategori = computed(() => {
    return route.params.subkategori || null;
});

const kutipanFilter = ref("all"); // 'all' | 'tokoh' | 'netizen'
const expandedLetterId = ref(null);
const showingAllArticles = ref(false);
const loadingAllArticles = ref(false);
const loadedAllArticles = ref([]);
const searchQuery = ref(String(route.query.q || ""));
const selectedDate = ref(String(route.query.date || ""));
let searchDebounce = null;

// Fetch data rubrik opini publik
const { data, status, load } = useIsfContent(() => {
    const param = ["polling", "kutipan"].includes(currentSubkategori.value)
        ? null
        : currentSubkategori.value;
    return getOpiniPublik(param, 1, 48, {
        q: searchQuery.value || null,
        date: selectedDate.value || null,
    });
});

// NOTE PENTING (ANTI-BUG REGRESI HEADER KATEGORI): JANGAN PERNAH HARDCODE FALLBACK JUDUL/BREADCRUMB KATEGORI SAAT LOADING.
// Gunakan getSyncedRubrikTitle([basePath, '/opini', '/opini-publik'], 'opini') dari window.__ISF_NAVIGATION__ agar nama & deskripsi hasil edit CMS langsung sinkron.
const syncedTitle = computed(() => getSyncedRubrikTitle([basePath.value, "/opini", "/opini-publik"], "opini"));
const syncedDesc = computed(() => getSyncedRubrikDescription([basePath.value, "/opini", "/opini-publik"], "opini"));
const rubrik = computed(
    () =>
        data.value?.rubrik || {
            title: syncedTitle.value || (status.value === "loading" ? "" : "Opini Publik"),
            label: syncedTitle.value || (status.value === "loading" ? "" : "Opini Publik"),
            description:
                syncedDesc.value ||
                (status.value === "loading"
                    ? ""
                    : "Wadah pemikiran kritis, pandangan resmi redaksi, dan suara kontribusi publik."),
            subkategori: [
                {
                    slug: "politik",
                    name: "Politik",
                    description:
                        "Opini dan diskursus dinamika politik nasional serta tata kelola pemerintahan.",
                },
                {
                    slug: "hukum",
                    name: "Hukum",
                    description:
                        "Analisis opini terkait regulasi, penegakan hukum, dan peradilan.",
                },
                {
                    slug: "korupsi",
                    name: "Korupsi",
                    description:
                        "Opini publik mengenai pemberantasan korupsi dan integritas tata kelola.",
                },
                {
                    slug: "ekonomi",
                    name: "Ekonomi",
                    description:
                        "Gagasan kebijakan ekonomi, APBN, pasar, dan kesejahteraan rakyat.",
                },
                {
                    slug: "pemilu",
                    name: "Pemilu",
                    description:
                        "Pandangan kritis seputar pemilu, pilkada, dan demokrasi elektoral.",
                },
                {
                    slug: "pendidikan",
                    name: "Pendidikan",
                    description:
                        "Pemikiran strategis tentang kurikulum, riset, dan kualitas SDM nasional.",
                },
            ],
        },
);

function formatSubcategoryBadge(slug) {
    if (!slug) return "";
    return String(slug)
        .replace(/^(opini|kebijakan)-/i, "")
        .replace(/-/g, " ")
        .toUpperCase();
}

const subkategoriList = computed(() => rubrik.value?.subkategori || []);

const activeSubkategoriName = computed(() => {
    if (!currentSubkategori.value) return null;
    if (currentSubkategori.value === "polling") return "Jajak Pendapat Pembaca";
    if (currentSubkategori.value === "kutipan") return "Kutipan Publik";
    if (!data.value?.rubrik) {
        const navSub = getSyncedSubkategoriName([basePath.value, "/opini", "/opini-publik"], currentSubkategori.value, "opini");
        if (navSub) return navSub;
        if (status.value === "loading") return null;
    }
    const found = subkategoriList.value.find(
        (s) => s.slug === currentSubkategori.value,
    );
    if (found?.name) return found.name;
    const ctaMatch = ctaList.value.find((c) => c.slug === currentSubkategori.value);
    if (ctaMatch) return ctaMatch.name;
    return currentSubkategori.value;
});

const headline = computed(() => data.value?.headline || null);
const articles = computed(() => {
    const list = data.value?.articles || [];
    if (headline.value && list.length === 11) {
        const isDup = list.some(
            (a) =>
                (a.id && a.id === headline.value.id) ||
                (a.slug && a.slug === headline.value.slug),
        );
        if (!isDup) {
            return [...list, headline.value];
        }
    }
    return list;
});
const allLatestArticles = computed(() =>
    loadedAllArticles.value.length > 0
        ? loadedAllArticles.value
        : articles.value,
);
const displayedLatestArticles = computed(() =>
    showingAllArticles.value
        ? allLatestArticles.value
        : allLatestArticles.value.slice(0, 4),
);
const meta = computed(
    () =>
        data.value?.meta || {
            currentPage: 1,
            lastPage: 1,
            total: 0,
            perPage: 12,
        },
);
const activePollIndex = ref(0);
const readerPolls = computed(() => {
    if (data.value?.readerPolls && data.value.readerPolls.length > 0) {
        return data.value.readerPolls;
    }
    return data.value?.readerPoll ? [data.value.readerPoll] : [];
});
const readerPoll = computed(() => data.value?.readerPoll || null);
const selectedPoll = computed(() => {
    return (
        readerPolls.value[activePollIndex.value] ||
        data.value?.readerPoll ||
        null
    );
});
const kutipanPublik = computed(() => data.value?.kutipanPublik || []);
const suratPembacaList = computed(() => data.value?.suratPembaca || []);

function generateAuthorSlug(name) {
    if (!name) return "member-isf";
    return (
        String(name)
            .toLowerCase()
            .trim()
            .replace(/[^\w\s-]/g, "")
            .replace(/[\s_-]+/g, "-")
            .replace(/^-+|-+$/g, "") || "member-isf"
    );
}

// Sorotan Opini Publik Berisi Artikel Kontribusi Member (Grid 4x3 = 12 Cards per Page + Pagination)
const sorotanCurrentPage = ref(1);
const sorotanPerPage = 12;

const sorotanMemberCards = computed(() => {
    const combined = [...(articles.value || [])];
    const seenKeys = new Set(
        combined.map((item) => item?.slug || (item?.id != null ? `id:${item.id}` : "")).filter(Boolean),
    );

    if (Array.isArray(data.value?.sorotanMember)) {
        for (const memberItem of data.value.sorotanMember) {
            const key = memberItem?.slug || (memberItem?.id != null ? `id:${memberItem.id}` : "");
            if (key && seenKeys.has(key)) continue;
            if (key) seenKeys.add(key);
            combined.push(memberItem);
        }
    }

    if (combined.length > 0) {
        return combined;
    }

    if (
        (!currentSubkategori.value && !searchQuery.value && !selectedDate.value) ||
        currentSubkategori.value === "surat-pembaca"
    ) {
        const fromLetters = (data.value?.suratPembaca || []).map((l) => ({
            title: l.title,
            slug: l.slug,
            category: l.category || "Opini",
            subcategory: l.subcategory || null,
            summary: l.summary || (l.body ? l.body.slice(0, 130) : ""),
            author: l.sender_name,
            author_name: l.sender_name,
            author_slug: generateAuthorSlug(l.sender_name),
            author_affiliation:
                l.author_role || l.sender_city || "Member Terverifikasi",
            author_avatar: l.author_avatar,
            imageUrl: l.image_url,
            readingMinutes: l.reading_minutes || 5,
            to: `/artikel/${l.slug}`,
            publishedAt: l.published_at_formatted || l.published_at,
            is_by_member: true,
        }));
        if (fromLetters.length > 0) {
            return fromLetters;
        }
    }
    return [];
});

const paginatedSorotanCards = computed(() => {
    const start = (sorotanCurrentPage.value - 1) * sorotanPerPage;
    return sorotanMemberCards.value.slice(start, start + sorotanPerPage);
});

const sorotanTotalPages = computed(() => {
    return Math.max(
        1,
        Math.ceil(sorotanMemberCards.value.length / sorotanPerPage),
    );
});

function onSorotanPageChange(page) {
    sorotanCurrentPage.value = page;
    if (typeof window !== "undefined") {
        const el = document.getElementById("headline-opini");
        if (el) {
            el.scrollIntoView({ behavior: "smooth", block: "start" });
        } else {
            window.scrollTo({ top: 380, behavior: "smooth" });
        }
    }
}

const filteredQuotes = computed(() => {
    const list = kutipanPublik.value || [];
    if (kutipanFilter.value === "tokoh") {
        return list.filter(
            (q) =>
                q.author_type === "tokoh" ||
                q.tokoh_tipe === "tokoh" ||
                q.tokoh_id ||
                q.tokoh,
        );
    }
    if (kutipanFilter.value === "netizen") {
        return list.filter(
            (q) =>
                q.author_type === "netizen" ||
                q.tokoh_tipe === "netizen" ||
                (!q.tokoh_id && !q.tokoh),
        );
    }
    return list;
});

// Daftar CTA filter kategori Opini Publik sinkron dengan sub-kategori CMS (fallback bila belum ada topik CMS)
const ctaList = computed(() => {
    const subs = (subkategoriList.value || []).filter(
        (s) => !["op-ed", "editorial", "surat-pembaca"].includes(s.slug),
    );
    if (subs.length > 0) return subs;
    return [
        { slug: "politik", name: "Politik" },
        { slug: "hukum", name: "Hukum" },
        { slug: "korupsi", name: "Korupsi" },
        { slug: "ekonomi", name: "Ekonomi" },
        { slug: "pemilu", name: "Pemilu" },
        { slug: "pendidikan", name: "Pendidikan" },
    ];
});

function handleBuatArtikelClick() {
    if (isLoggedIn.value) {
        window.location.href = "/cms/artikel";
    }
}

onMounted(async () => {
    await Promise.all([ensureLoaded(), ensureInteractionsLoaded()]);
    if (typeof localStorage !== "undefined") {
        localStorage.removeItem("isf_popup_buat_artikel_open");
    }
});

const basePath = computed(() => {
    const firstSeg = (route.path || "").split("/").filter(Boolean)[0];
    return firstSeg ? `/${firstSeg}` : rubrik.value?.to || "/opini-publik";
});

function onSearchQueryChange(val) {
    searchQuery.value = val;
    clearTimeout(searchDebounce);
    searchDebounce = setTimeout(() => {
        sorotanCurrentPage.value = 1;
        showingAllArticles.value = false;
        loadedAllArticles.value = [];
        const query = { ...route.query };
        delete query.page;
        if (val) {
            query.q = val;
        } else {
            delete query.q;
        }
        router.push({ query });
        load();
    }, 350);
}

function onSelectedDateChange(val) {
    selectedDate.value = val || "";
    sorotanCurrentPage.value = 1;
    showingAllArticles.value = false;
    loadedAllArticles.value = [];
    const query = { ...route.query };
    delete query.page;
    if (selectedDate.value) {
        query.date = selectedDate.value;
    } else {
        delete query.date;
    }
    router.push({ query });
    load();
}

function resetSearchFilters() {
    searchQuery.value = "";
    selectedDate.value = "";
    sorotanCurrentPage.value = 1;
    showingAllArticles.value = false;
    loadedAllArticles.value = [];
    const query = { ...route.query };
    delete query.q;
    delete query.date;
    delete query.page;
    router.push({ query });
    load();
}

function navigateSubkategori(slug) {
    sorotanCurrentPage.value = 1;
    showingAllArticles.value = false;
    loadedAllArticles.value = [];
    const query = { ...route.query };
    delete query.page;
    if (!slug) {
        router.push({ path: basePath.value, query });
    } else {
        router.push({ path: `${basePath.value}/${slug}`, query });
    }
}

async function handleLihatSemuaArticles() {
    if (loadingAllArticles.value) return;
    showingAllArticles.value = true;

    const param = ["polling", "kutipan"].includes(currentSubkategori.value)
        ? null
        : currentSubkategori.value;

    if (
        meta.value.total > articles.value.length &&
        loadedAllArticles.value.length === 0
    ) {
        loadingAllArticles.value = true;
        try {
            const firstRes = await getOpiniPublik(param, 1, 48, {
                q: searchQuery.value || null,
                date: selectedDate.value || null,
            });
            const collected = [...(firstRes?.articles || [])];
            const lastPage = Math.min(
                Number(firstRes?.meta?.lastPage || 1),
                10,
            );
            for (let p = 2; p <= lastPage; p += 1) {
                const nextRes = await getOpiniPublik(param, p, 48, {
                    q: searchQuery.value || null,
                    date: selectedDate.value || null,
                });
                collected.push(...(nextRes?.articles || []));
            }
            if (collected.length > 0) {
                const seen = new Set();
                loadedAllArticles.value = collected.filter((item) => {
                    const key = item.slug || item.id;
                    if (!key || seen.has(key)) return false;
                    seen.add(key);
                    return true;
                });
            }
        } catch {
            // Tetap tampilkan seluruh artikel yang sudah dimuat pada halaman pertama
        } finally {
            loadingAllArticles.value = false;
        }
    }
}

function toggleLetter(id) {
    expandedLetterId.value = expandedLetterId.value === id ? null : id;
}

// Reset dan reload saat subkategori berganti (tanpa click-to-scroll sesuai instruksi)
watch(
    () => route.params?.subkategori,
    () => {
        sorotanCurrentPage.value = 1;
        showingAllArticles.value = false;
        loadingAllArticles.value = false;
        loadedAllArticles.value = [];
        load();
    },
    { immediate: true },
);

// Update document title
watch(
    [() => rubrik.value?.title, activeSubkategoriName],
    ([title, subName]) => {
        if (typeof document !== "undefined" && title) {
            const pageTitle = subName
                ? `${subName} · ${title} · Indonesia Strategy Forum`
                : `${title} · Indonesia Strategy Forum`;
            document.title = pageTitle;
        }
    },
    { immediate: true },
);
</script>

<template>
    <div
        class="isf-content-layer font-ui min-h-screen bg-white text-neutral-900 antialiased pb-20"
    >
        <!-- ═══ 1. HEADER HERO RUBRIK OPINI PUBLIK (Gaya Editorial Navy Ringkas) ═══ -->
        <header
            class="bg-isf-navy text-white border-b border-neutral-800 pt-2.5 sm:pt-6 lg:pt-8 pb-3.5 sm:pb-6"
        >
            <div class="isf-mobile-gutter mx-auto w-full max-w-[1920px] px-4 sm:px-6 md:px-8 xl:px-12">
                <!-- Breadcrumb Nav -->
                <nav
                    aria-label="Breadcrumb"
                    class="flex flex-wrap items-center gap-x-1.5 gap-y-1 text-[10px] sm:text-xs text-neutral-400 mb-1.5 sm:mb-3 select-none min-w-0 leading-none"
                >
                    <RouterLink
                        to="/beranda"
                        class="whitespace-nowrap shrink-0 hover:text-white transition-colors"
                        >Beranda</RouterLink
                    >
                    <IconChevronRight class="w-3.5 h-3.5 opacity-60 shrink-0" />
                    <RouterLink
                        :to="basePath"
                        :class="[
                            'whitespace-nowrap shrink-0 transition-colors',
                            !currentSubkategori
                                ? 'text-white font-bold'
                                : 'hover:text-white',
                        ]"
                    >
                        <template v-if="rubrik.title">{{ rubrik.title }}</template>
                        <span v-else class="inline-block h-3 w-20 bg-neutral-700/70 rounded animate-pulse align-middle"></span>
                    </RouterLink>
                    <template v-if="activeSubkategoriName">
                        <IconChevronRight
                            class="w-3.5 h-3.5 opacity-60 shrink-0"
                        />
                        <span
                            class="text-white font-bold whitespace-nowrap shrink-0 truncate max-w-[160px] sm:max-w-none"
                            >{{ activeSubkategoriName }}</span
                        >
                    </template>
                </nav>

                <!-- Rubrik Title & Deskripsi + Filter Pills -->
                <div>
                    <div
                        class="flex items-center gap-2 text-[10px] sm:text-xs font-ui tabular-nums font-bold tracking-widest text-isf-red uppercase mb-1"
                    >
                        <span class="isf-dot-outline" aria-hidden="true"></span>
                        <span>RUBRIK DISKURSUS, OPINI &amp; SUARA PUBLIK</span>
                    </div>
                    <h1
                        class="isf-rubrik-hero-title font-headline text-2xl sm:text-4xl lg:text-[42px] font-black tracking-[0.04em] leading-none text-white uppercase"
                    >
                        <template v-if="rubrik.title">{{ rubrik.title.toUpperCase() }}</template>
                        <span v-else class="inline-block h-8 sm:h-10 w-44 bg-neutral-700/70 rounded animate-pulse"></span>
                    </h1>
                    <p
                        v-if="rubrik.description"
                        class="text-xs sm:text-sm text-neutral-300 mt-1 sm:mt-1.5 max-w-3xl leading-snug sm:leading-relaxed line-clamp-3"
                    >
                        {{ rubrik.description }}
                    </p>
                    <div
                        v-else-if="status === 'loading'"
                        class="mt-1.5 sm:mt-2 space-y-1.5 max-w-xl"
                        aria-hidden="true"
                    >
                        <div class="h-3.5 w-full bg-neutral-700/70 rounded animate-pulse"></div>
                        <div class="h-3.5 w-2/3 bg-neutral-700/70 rounded animate-pulse"></div>
                    </div>

                    <!-- Filter Pills Kategori Opini Publik & CTA Buat Artikel -->
                    <div
                        class="mt-3 sm:mt-4 flex flex-wrap items-center justify-between gap-2 sm:gap-3"
                    >
                        <div
                            class="flex items-center gap-1.5 sm:gap-2 overflow-x-auto isf-no-scrollbar -mx-1 px-1 py-0.5"
                            role="tablist"
                            aria-label="Filter Subkategori Opini Publik"
                        >
                            <button
                                type="button"
                                @click="navigateSubkategori(null)"
                                :class="[
                                    'px-3 py-1.5 rounded text-[10px] sm:text-xs font-ui font-bold transition-all shrink-0 cursor-pointer',
                                    !currentSubkategori
                                        ? 'bg-isf-red text-white border border-isf-red'
                                        : 'bg-[#1a2333] text-neutral-300 hover:bg-[#253247] hover:text-white border border-neutral-700/60',
                                ]"
                            >
                                Semua Artikel
                            </button>
                            <button
                                v-for="cta in ctaList"
                                :key="cta.slug"
                                type="button"
                                @click="navigateSubkategori(cta.slug)"
                                :class="[
                                    'px-3 py-1.5 rounded text-[10px] sm:text-xs font-ui font-bold transition-all shrink-0 cursor-pointer',
                                    currentSubkategori === cta.slug
                                        ? 'bg-isf-red text-white border border-isf-red'
                                        : 'bg-[#1a2333] text-neutral-300 hover:bg-[#253247] hover:text-white border border-neutral-700/60',
                                ]"
                            >
                                {{ cta.name }}
                            </button>
                        </div>

                        <!-- CTA Buat Artikel (hanya tampil bagi member yang sudah login) -->
                        <button
                            v-if="isLoggedIn && !isAdminOrSuperAdmin"
                            type="button"
                            @click="handleBuatArtikelClick"
                            class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded text-[10px] sm:text-xs font-ui font-bold bg-isf-red hover:bg-red-700 text-white transition-all shrink-0 shadow-xs cursor-pointer"
                        >
                            <IconFileText class="w-3.5 h-3.5" />
                            <span>Buat Artikel</span>
                        </button>
                    </div>
                </div>
            </div>
        </header>

        <!-- ═══ FILTER PENCARIAN & TANGGAL ═════════════════════ -->
        <RubrikSearchDateBar
            :search-query="searchQuery"
            :selected-date="selectedDate"
            placeholder="Cari artikel opini publik..."
            @update:search-query="onSearchQueryChange"
            @update:selected-date="onSelectedDateChange"
            @reset="resetSearchFilters"
        />

        <!-- ═══ 2. SKELETON LOADER (Presisi 1:1 mencerminkan bentuk asli setiap section di Desktop & Mobile) ═══ -->
        <main
            v-if="status === 'loading'"
            class="isf-mobile-gutter mx-auto w-full max-w-[1920px] px-4 sm:px-6 md:px-8 xl:px-12 mt-2 sm:mt-4 space-y-5 sm:space-y-12 animate-pulse"
            aria-busy="true"
            aria-label="Memuat konten rubrik Opini Publik"
        >
            <!-- Section 1 Skeleton: Sorotan Utama (List Mobile / Grid 4 Kolom Desktop) -->
            <div
                class="bg-white border border-neutral-300 border-t border-t-isf-red shadow-xs overflow-hidden"
            >
                <SectionHeadingSkeleton
                    title-width="w-40 sm:w-52"
                    eyebrow-width="w-28 sm:w-40"
                    :class="sectionPad"
                />

                <!-- Mobile List Skeleton -->
                <div class="divide-y divide-neutral-200 lg:hidden">
                    <div
                        v-for="i in 4"
                        :key="`mob-${i}`"
                        class="flex items-start gap-3 px-3 py-3"
                    >
                        <div
                            class="w-20 aspect-square bg-neutral-200 shrink-0"
                        ></div>
                        <div class="flex-1 space-y-1.5 min-w-0">
                            <div class="flex justify-between">
                                <div class="h-2.5 w-14 bg-neutral-200"></div>
                                <div class="h-2.5 w-12 bg-neutral-200"></div>
                            </div>
                            <div class="h-[18px] w-full bg-neutral-300"></div>
                            <div class="h-[18px] w-4/5 bg-neutral-300"></div>
                            <div class="flex items-center justify-between pt-1">
                                <div class="h-2.5 w-20 bg-neutral-200"></div>
                                <div class="h-2.5 w-14 bg-neutral-200"></div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Desktop Grid Skeleton -->
                <div class="hidden lg:block p-5 lg:p-6">
                    <div class="grid grid-cols-4 gap-5 lg:gap-6">
                        <div
                            v-for="i in 4"
                            :key="i"
                            class="flex flex-col justify-between bg-neutral-50 border border-neutral-200/90 overflow-hidden"
                        >
                            <div
                                class="relative aspect-[16/10] bg-neutral-200"
                            ></div>
                            <div
                                class="p-4 flex-1 flex flex-col justify-between space-y-3"
                            >
                                <div class="space-y-2">
                                    <div
                                        class="flex items-center justify-between"
                                    >
                                        <div
                                            class="h-3 w-14 bg-neutral-200"
                                        ></div>
                                        <div
                                            class="h-3 w-12 bg-neutral-200"
                                        ></div>
                                    </div>
                                    <div
                                        class="h-5 w-full bg-neutral-300"
                                    ></div>
                                    <div class="h-5 w-4/5 bg-neutral-300"></div>
                                </div>
                                <div
                                    class="pt-2 border-t border-neutral-200 flex items-center gap-2 mt-auto"
                                >
                                    <div
                                        class="w-6 h-6 isf-dot-round bg-neutral-300 shrink-0"
                                    ></div>
                                    <div class="h-3 w-20 bg-neutral-300"></div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Section 2 Skeleton: Jajak Pendapat Pembaca -->
            <div
                class="bg-isf-navy border border-neutral-800 border-t border-t-isf-red shadow-sm overflow-hidden"
            >
                <SectionHeadingSkeleton
                    :is-dark="true"
                    title-width="w-44 sm:w-56"
                    eyebrow-width="w-28 sm:w-40"
                    :class="sectionPad"
                />
                <div class="p-3 sm:p-6">
                    <div
                        class="bg-[#0E1726] border border-neutral-800 p-4 sm:p-5 space-y-3"
                    >
                        <div class="h-5 w-4/5 bg-neutral-700"></div>
                        <div
                            v-for="opt in 3"
                            :key="opt"
                            class="h-10 w-full bg-neutral-900/70 border border-neutral-800"
                        ></div>
                    </div>
                </div>
            </div>

            <!-- Section 3 Skeleton: Kutipan Publik -->
            <div
                class="bg-white border border-neutral-300 border-t border-t-isf-red shadow-xs overflow-hidden"
            >
                <SectionHeadingSkeleton
                    title-width="w-40 sm:w-52"
                    eyebrow-width="w-28 sm:w-40"
                    :class="sectionPad"
                />
                <div
                    class="p-3 sm:p-6 grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-3 sm:gap-4"
                >
                    <div
                        v-for="q in 3"
                        :key="q"
                        class="border border-neutral-200 p-3.5 space-y-2.5"
                    >
                        <div class="h-3.5 w-full bg-neutral-300"></div>
                        <div class="h-3.5 w-4/5 bg-neutral-300"></div>
                        <div
                            class="pt-2 border-t border-neutral-100 flex items-center gap-2"
                        >
                            <div
                                class="w-8 h-8 isf-dot-round bg-neutral-300 shrink-0"
                            ></div>
                            <div class="h-3 w-24 bg-neutral-200"></div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Section 4 Skeleton: Artikel by Member Terkurasi -->
            <div
                class="bg-white border border-neutral-300 border-t border-t-isf-red shadow-xs overflow-hidden"
            >
                <SectionHeadingSkeleton
                    title-width="w-48 sm:w-64"
                    eyebrow-width="w-28 sm:w-40"
                    :class="sectionPad"
                />
                <div class="divide-y divide-neutral-200 px-4 sm:px-6">
                    <div v-for="l in 2" :key="l" class="py-3 space-y-2">
                        <div class="h-3 w-40 bg-neutral-200"></div>
                        <div class="h-4 w-3/4 bg-neutral-300"></div>
                        <div class="h-3 w-full bg-neutral-200"></div>
                    </div>
                </div>
            </div>

            <!-- Section 5 Skeleton: Artikel Terbaru (List Mobile / Grid 4 Kolom Desktop) -->
            <div
                class="bg-white border border-neutral-300 border-t border-t-isf-red shadow-xs overflow-hidden"
            >
                <SectionHeadingSkeleton
                    title-width="w-36 sm:w-48"
                    eyebrow-width="w-24 sm:w-32"
                    :class="sectionPad"
                />
                <div class="divide-y divide-neutral-200 lg:hidden">
                    <div
                        v-for="n in 4"
                        :key="`mob-art-${n}`"
                        class="flex items-start gap-3 px-3 py-3"
                    >
                        <div
                            class="w-20 aspect-square bg-neutral-200 shrink-0"
                        ></div>
                        <div class="flex-1 space-y-2 min-w-0">
                            <div class="h-2.5 w-20 bg-neutral-200"></div>
                            <div class="h-[18px] w-full bg-neutral-300"></div>
                            <div class="h-[18px] w-4/5 bg-neutral-300"></div>
                            <div class="flex items-center justify-between pt-1">
                                <div class="h-2.5 w-24 bg-neutral-200"></div>
                                <div class="h-2.5 w-16 bg-neutral-200"></div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="hidden lg:block p-6 lg:p-8">
                    <div class="grid grid-cols-4 gap-6">
                        <div
                            v-for="n in 4"
                            :key="`desk-art-${n}`"
                            class="flex flex-col justify-between bg-white border border-neutral-200/90 overflow-hidden"
                        >
                            <div class="aspect-[4/3] bg-neutral-200"></div>
                            <div
                                class="p-4 lg:p-5 flex-1 flex flex-col justify-between space-y-3"
                            >
                                <div class="space-y-2">
                                    <div class="h-3 w-20 bg-neutral-200"></div>
                                    <div
                                        class="h-5 w-full bg-neutral-300"
                                    ></div>
                                    <div class="h-5 w-4/5 bg-neutral-300"></div>
                                </div>
                                <div
                                    class="pt-3 border-t border-neutral-100 flex items-center justify-between mt-auto"
                                >
                                    <div
                                        class="h-2.5 w-24 bg-neutral-200"
                                    ></div>
                                    <div
                                        class="h-2.5 w-16 bg-neutral-200"
                                    ></div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </main>

        <!-- Error state -->
        <div
            v-else-if="status === 'error' && !data"
            class="mx-auto max-w-3xl py-16 px-4"
        >
            <ErrorMessage
                title="Gagal Memuat Opini Publik"
                message="Gagal memuat konten rubrik Opini Publik. Periksa koneksi Anda lalu coba lagi."
                action-label="Coba Lagi"
                @retry="load"
            />
        </div>

        <!-- ═══ 3. LOADED CONTENT VIEW ═════════════════════════════════════════ -->
        <main
            v-else
            class="isf-mobile-gutter mx-auto w-full max-w-[1920px] px-4 sm:px-6 md:px-8 xl:px-12 mt-2 sm:mt-4 space-y-5 sm:space-y-12"
        >
            <!-- ═══ SECTION 1: SOROTAN UTAMA (GRID 2 KOLOM MOBILE / 4 KOLOM DESKTOP) ═════════════════════ -->
            <section
                v-if="
                    isContentVisible('opini_sorotan') &&
                    ((!currentSubkategori && sorotanMemberCards.length > 0) ||
                        (currentSubkategori &&
                            !['polling', 'kutipan', 'surat-pembaca'].includes(
                                currentSubkategori,
                            )))
                "
                aria-labelledby="headline-opini"
                class="bg-white border border-neutral-300 border-t border-t-isf-red shadow-xs overflow-hidden"
            >
                <div class="border-b border-neutral-200">
                    <SectionHeading
                        id="headline-opini"
                        :title="
                            activeSubkategoriName
                                ? `Daftar Artikel ${activeSubkategoriName}`
                                : 'Sorotan Opini Publik'
                        "
                        size="lg"
                        :class="sectionPad"
                    >
                        <template #eyebrow>
                            <span class="sm:hidden"
                                >({{ sorotanMemberCards.length }})</span
                            >
                            <span class="hidden sm:inline"
                                >{{ sorotanMemberCards.length }} Total Artikel{{
                                    activeSubkategoriName
                                        ? ` (${activeSubkategoriName})`
                                        : ""
                                }}</span
                            >
                        </template>
                    </SectionHeading>
                </div>

                <!-- Empty state jika subkategori artikel tidak memiliki artikel -->
                <div
                    v-if="sorotanMemberCards.length === 0"
                    class="py-12 text-center"
                    :class="sectionPad"
                >
                    <p class="text-neutral-500 text-sm font-ui">
                        Belum ada artikel yang diterbitkan untuk kategori ini.
                    </p>
                </div>

                <!-- Mobile (< lg): Layout List dengan thumbnail kotak di kiri -->
                <div v-else class="divide-y divide-neutral-200 lg:hidden">
                    <article
                        v-for="(card, cIdx) in paginatedSorotanCards"
                        :key="`mob-${card.slug || cIdx}`"
                        class="isf-card-hover group px-3 py-3 bg-white"
                    >
                        <div class="flex items-start gap-3">
                            <IsfLink
                                :to="card.to || `/artikel/${card.slug}`"
                                class="block relative w-20 shrink-0 aspect-square overflow-hidden bg-neutral-200"
                            >
                                <img
                                    v-if="
                                        card.imageUrl ||
                                        card.thumbnail ||
                                        card.cover_image
                                    "
                                    :src="
                                        card.imageUrl ||
                                        card.thumbnail ||
                                        card.cover_image
                                    "
                                    :alt="card.imageAlt || card.title"
                                    class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-500"
                                />
                                <div
                                    v-else
                                    class="w-full h-full flex items-center justify-center bg-neutral-200 text-neutral-400"
                                >
                                    <IconPhoto class="w-7 h-7 stroke-[1.25]" />
                                </div>
                            </IsfLink>
                            <div class="min-w-0 flex-1 flex flex-col">
                                <div
                                    class="flex items-center justify-between text-[9px] text-neutral-500 font-ui tabular-nums leading-none gap-1"
                                >
                                    <span
                                        v-if="card.subcategory"
                                        class="text-isf-red font-bold uppercase tracking-wide truncate"
                                    >
                                        {{
                                            formatSubcategoryBadge(
                                                card.subcategory,
                                            )
                                        }}
                                    </span>
                                </div>
                                <h3
                                    class="isf-headline isf-headline--bold text-[17px] leading-[1.2] text-neutral-900 group-hover:text-isf-red transition-colors line-clamp-3 mt-0.5"
                                >
                                    <IsfLink
                                        :to="card.to || `/artikel/${card.slug}`"
                                    >
                                        {{ card.title }}
                                    </IsfLink>
                                </h3>
                                <div
                                    class="isf-byline isf-byline--compact mt-2.5 flex flex-wrap items-center justify-between gap-x-2 gap-y-0.5 text-neutral-600"
                                >
                                    <IsfLink
                                        :to="`/penulis/${card.author_slug || generateAuthorSlug(card.author || card.author_name)}`"
                                        class="flex items-center gap-1.5 max-w-full min-w-0 hover:opacity-85"
                                    >
                                        <span
                                            class="truncate font-semibold text-neutral-700"
                                        >
                                            {{
                                                card.author ||
                                                card.author_name ||
                                                "Member ISF"
                                            }}
                                        </span>
                                    </IsfLink>
                                    <div class="flex items-center gap-1.5 shrink-0">
                                        <time
                                            v-if="card.publishedAt"
                                            :datetime="card.publishedAt"
                                            class="isf-date shrink-0 font-semibold text-neutral-600"
                                        >
                                            {{ formatDate(card.publishedAt) }}
                                        </time>
                                        <SosokTerkaitLinks
                                            :items="card.relatedTokoh"
                                            mode="icon"
                                        />
                                        <CardSaveLikeActions
                                            item-type="artikel"
                                            :item-id="card.id"
                                            :item-slug="card.slug"
                                            :item-to="card.to"
                                            size="xs"
                                        />
                                    </div>
                                </div>
                            </div>
                        </div>
                    </article>
                </div>

                <!-- Desktop (lg+): Grid 4 Kolom -->
                <div :class="[sectionPad, 'hidden lg:block py-6']">
                    <div class="grid grid-cols-4 gap-5 lg:gap-6">
                        <article
                            v-for="(card, cIdx) in paginatedSorotanCards"
                            :key="card.slug || cIdx"
                            class="isf-card-hover group flex flex-col justify-between bg-neutral-50 border border-neutral-200/90 overflow-hidden"
                        >
                            <!-- Card Image / Thumbnail (Aspect 16:10) -->
                            <IsfLink
                                :to="card.to || `/artikel/${card.slug}`"
                                class="block relative aspect-[16/10] overflow-hidden bg-neutral-200"
                            >
                                <img
                                    v-if="
                                        card.imageUrl ||
                                        card.thumbnail ||
                                        card.cover_image
                                    "
                                    :src="
                                        card.imageUrl ||
                                        card.thumbnail ||
                                        card.cover_image
                                    "
                                    :alt="card.imageAlt || card.title"
                                    class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-500"
                                />
                                <div
                                    v-else
                                    class="w-full h-full flex flex-col items-center justify-center bg-neutral-200 text-neutral-400 group-hover:bg-neutral-300/60 transition-colors select-none"
                                >
                                    <IconPhoto
                                        class="w-10 h-10 stroke-[1.25] text-neutral-400 group-hover:text-neutral-500 transition-colors"
                                    />
                                </div>
                            </IsfLink>

                            <!-- Card Content -->
                            <div
                                class="p-4 flex-1 flex flex-col justify-between space-y-3"
                            >
                                <div class="space-y-1.5">
                                    <div
                                        class="flex items-center justify-between text-[10px] text-neutral-500 font-ui tabular-nums gap-1"
                                    >
                                        <span
                                            v-if="card.subcategory"
                                            class="text-isf-red font-bold uppercase tracking-wide truncate"
                                        >
                                            {{
                                                formatSubcategoryBadge(
                                                    card.subcategory,
                                                )
                                            }}
                                        </span>
                                    </div>

                                    <h3
                                        class="isf-headline isf-headline--bold text-[17px] leading-snug text-neutral-900 group-hover:text-isf-red transition-colors line-clamp-3"
                                    >
                                        <IsfLink
                                            :to="
                                                card.to ||
                                                `/artikel/${card.slug}`
                                            "
                                        >
                                            {{ card.title }}
                                        </IsfLink>
                                    </h3>
                                    <SosokTerkaitLinks
                                        :items="card.relatedTokoh"
                                        variant="card"
                                        :max-items="2"
                                        class="pt-1"
                                    />
                                </div>

                                <!-- Author Profile Footer -->
                                <div
                                    class="pt-3 border-t border-neutral-200/80 flex items-center justify-between gap-1.5 mt-auto"
                                >
                                    <IsfLink
                                        :to="`/penulis/${card.author_slug || generateAuthorSlug(card.author || card.author_name)}`"
                                        class="group/author flex items-center gap-2 min-w-0 hover:opacity-85 transition-opacity"
                                        :title="`Kunjungi profil ${card.author || card.author_name || 'penulis'}`"
                                    >
                                        <div
                                            class="w-7 h-7 isf-dot-round overflow-hidden bg-neutral-200 shrink-0 border border-neutral-300"
                                        >
                                            <img
                                                v-if="card.author_avatar"
                                                :src="card.author_avatar"
                                                :alt="
                                                    card.author ||
                                                    card.author_name
                                                "
                                                class="w-full h-full object-cover"
                                            />
                                            <div
                                                v-else
                                                class="w-full h-full flex items-center justify-center bg-neutral-800 text-white font-bold text-[10px]"
                                            >
                                                {{
                                                    (card.author ||
                                                        card.author_name ||
                                                        "M")[0]
                                                }}
                                            </div>
                                        </div>
                                        <div class="min-w-0">
                                            <p
                                                class="text-xs font-semibold text-neutral-900 truncate font-ui group-hover/author:text-isf-red transition-colors"
                                            >
                                                {{
                                                    card.author ||
                                                    card.author_name ||
                                                    (card.is_by_member
                                                        ? "Member ISF"
                                                        : "Tim Redaksi ISF")
                                                }}
                                            </p>
                                            <p
                                                class="text-[10px] text-neutral-500 truncate"
                                            >
                                                {{
                                                    card.author_affiliation ||
                                                    (card.is_by_member
                                                        ? "Member Terverifikasi"
                                                        : "Redaksi ISF")
                                                }}
                                            </p>
                                        </div>
                                    </IsfLink>

                                    <div class="flex items-center gap-1.5 shrink-0">
                                        <CardSaveLikeActions
                                            item-type="artikel"
                                            :item-id="card.id"
                                            :item-slug="card.slug"
                                            :item-to="card.to"
                                            size="xs"
                                        />
                                        <IsfLink
                                            :to="`/penulis/${card.author_slug || generateAuthorSlug(card.author || card.author_name)}`"
                                            class="w-7 h-7 isf-dot-round flex items-center justify-center text-isf-red hover:bg-isf-red/10 transition-colors shrink-0"
                                            :title="`Kunjungi profil ${card.author || card.author_name || 'penulis'}`"
                                            :aria-label="`Kunjungi profil ${card.author || card.author_name || 'penulis'}`"
                                        >
                                            <IconArrowRight class="w-4 h-4" />
                                        </IsfLink>
                                    </div>
                                </div>
                            </div>
                        </article>
                    </div>
                </div>

                <!-- Pagination Sorotan Opini Publik -->
                <div
                    v-if="sorotanMemberCards.length > 0"
                    :class="[
                        'py-3 sm:py-5 flex justify-center border-t border-neutral-200',
                        sectionPad,
                    ]"
                >
                    <Pagination
                        :current-page="sorotanCurrentPage"
                        :total-pages="sorotanTotalPages"
                        @update:current-page="onSorotanPageChange"
                    />
                </div>
            </section>

            <!-- ═══ SECTION 2: FITUR KHUSUS: JAJAK PENDAPAT PEMBACA (NAVY FRAME RINGKAS) ════════════ -->
            <section
                v-if="
                    isContentVisible('opini_reader_poll') &&
                    selectedPoll &&
                    (!currentSubkategori || currentSubkategori === 'polling')
                "
                id="isf-reader-poll-section"
                aria-labelledby="jajak-pendapat-heading"
                class="isf-full-layer-section isf-full-layer-section--navy isf-full-layer-section--accent text-white border border-neutral-800 shadow-sm overflow-hidden scroll-mt-20"
            >
                <div class="border-b border-neutral-800">
                    <SectionHeading
                        id="jajak-pendapat-heading"
                        title="Jajak Pendapat Pembaca"
                        size="lg"
                        :class="sectionPad"
                    >
                        <template #eyebrow>
                            <span class="sm:hidden"
                                >({{ readerPolls.length }})</span
                            >
                            <span class="hidden sm:inline"
                                >{{ readerPolls.length }} Polling</span
                            >
                        </template>
                        <template v-if="readerPolls.length > 1" #action>
                            <div
                                class="flex items-center gap-1.5 overflow-x-auto isf-no-scrollbar"
                            >
                                <button
                                    v-for="(p, idx) in readerPolls"
                                    :key="p.id"
                                    type="button"
                                    @click="activePollIndex = idx"
                                    :class="[
                                        'px-2.5 py-1 rounded text-[10px] font-ui font-bold transition-all shrink-0 cursor-pointer flex items-center gap-1',
                                        activePollIndex === idx
                                            ? 'bg-isf-red text-white shadow-xs'
                                            : 'bg-white/10 text-neutral-300 hover:bg-white/20 hover:text-white',
                                    ]"
                                >
                                    <span>Isu {{ idx + 1 }}</span>
                                    <span
                                        v-if="p.status === 'aktif'"
                                        class="w-1.5 h-1.5 isf-dot-round bg-emerald-400"
                                    ></span>
                                </button>
                            </div>
                        </template>
                    </SectionHeading>
                </div>

                <div :class="[sectionPad, 'py-4 sm:py-5']">
                    <ReaderPollCard
                        :poll="selectedPoll"
                        :embedded="true"
                        :is-dark="true"
                    />
                </div>
            </section>

            <!-- ═══ SECTION 3: FITUR KHUSUS: KUTIPAN PUBLIK (RINGKAS) ═════════ -->
            <section
                v-if="
                    isContentVisible('opini_kutipan_publik') &&
                    kutipanPublik &&
                    kutipanPublik.length > 0 &&
                    (!currentSubkategori || currentSubkategori === 'kutipan')
                "
                id="isf-kutipan-publik-section"
                aria-labelledby="kutipan-publik-heading"
                class="bg-white border border-neutral-300 border-t border-t-isf-red shadow-xs overflow-hidden scroll-mt-20"
            >
                <div class="border-b border-neutral-200">
                    <SectionHeading
                        id="kutipan-publik-heading"
                        title="Kutipan Publik Terpilih"
                        size="lg"
                        :class="sectionPad"
                    >
                        <template #eyebrow>
                            <span class="sm:hidden"
                                >({{ filteredQuotes.length }})</span
                            >
                            <span class="hidden sm:inline"
                                >{{ filteredQuotes.length }} Kutipan</span
                            >
                        </template>
                    </SectionHeading>
                </div>

                <div :class="[sectionPad, 'py-4 sm:py-5 space-y-4']">
                    <!-- Filter Tokoh vs Netizen -->
                    <div
                        class="inline-flex flex-wrap items-center gap-1 bg-neutral-50 border border-neutral-200 p-1 text-[10px] sm:text-xs font-semibold"
                    >
                        <button
                            type="button"
                            @click="kutipanFilter = 'all'"
                            :class="[
                                'px-2.5 py-1 rounded transition-colors cursor-pointer',
                                kutipanFilter === 'all'
                                    ? 'bg-neutral-900 text-white'
                                    : 'text-neutral-600 hover:text-neutral-900',
                            ]"
                        >
                            Semua ({{ kutipanPublik.length }})
                        </button>
                        <button
                            type="button"
                            @click="kutipanFilter = 'tokoh'"
                            :class="[
                                'px-2.5 py-1 rounded transition-colors cursor-pointer',
                                kutipanFilter === 'tokoh'
                                    ? 'bg-amber-600 text-white'
                                    : 'text-neutral-600 hover:text-neutral-900',
                            ]"
                        >
                            Tokoh Publik
                        </button>
                        <button
                            type="button"
                            @click="kutipanFilter = 'netizen'"
                            :class="[
                                'px-2.5 py-1 rounded transition-colors cursor-pointer',
                                kutipanFilter === 'netizen'
                                    ? 'bg-sky-600 text-white'
                                    : 'text-neutral-600 hover:text-neutral-900',
                            ]"
                        >
                            Suara Warga
                        </button>
                    </div>

                    <!-- Quotes Grid -->
                    <div
                        class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-3 sm:gap-4 items-start"
                    >
                        <KutipanPublikCard
                            v-for="quote in filteredQuotes"
                            :key="quote.id"
                            :quote="quote"
                            theme="light"
                        />
                    </div>
                </div>
            </section>

            <!-- ═══ SECTION 4: KONTRIBUSI ANGGOTA & KOMUNITAS (ARTIKEL BY MEMBER TERKURASI, RINGKAS) ═══ -->
            <section
                v-if="
                    isContentVisible('opini_member') &&
                    (!currentSubkategori ||
                        currentSubkategori === 'surat-pembaca')
                "
                id="isf-surat-pembaca-section"
                aria-labelledby="surat-pembaca-heading"
                class="bg-white border border-neutral-300 border-t border-t-isf-red shadow-xs overflow-hidden scroll-mt-20"
            >
                <div class="border-b border-neutral-200">
                    <SectionHeading
                        id="surat-pembaca-heading"
                        title="Artikel by Member Terkurasi"
                        size="lg"
                        :class="sectionPad"
                    >
                        <template #eyebrow>
                            <span class="sm:hidden"
                                >({{ suratPembacaList.length }})</span
                            >
                            <span class="hidden sm:inline"
                                >{{ suratPembacaList.length }} Artikel Member</span
                            >
                        </template>
                        <template #action>
                            <button
                                v-if="isLoggedIn && !isAdminOrSuperAdmin"
                                type="button"
                                @click="handleBuatArtikelClick"
                                class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded bg-neutral-900 hover:bg-neutral-800 text-white text-[10px] sm:text-xs font-bold font-ui transition-colors shrink-0 cursor-pointer"
                            >
                                <IconFileText
                                    class="w-3.5 h-3.5 text-isf-red"
                                />
                                <span>Buat Artikel</span>
                            </button>
                        </template>
                    </SectionHeading>
                </div>

                <div :class="[sectionPad, 'py-4 sm:py-5 space-y-3']">
                    <p
                        class="text-neutral-600 text-xs leading-relaxed line-clamp-3"
                    >
                        Gagasan, analisis mendalam, dan refleksi pemikiran
                        member yang telah melalui proses kurasi dan penyuntingan
                        Dewan Redaksi ISF.
                    </p>

                    <!-- Letters Compact List -->
                    <div
                        v-if="suratPembacaList && suratPembacaList.length > 0"
                        class="divide-y divide-neutral-200 border border-neutral-200 bg-white"
                    >
                        <article
                            v-for="letter in suratPembacaList"
                            :key="letter.id"
                            class="isf-card-hover p-3 sm:p-4 bg-white"
                        >
                            <div
                                class="flex items-start justify-between gap-2.5"
                            >
                                <div
                                    class="flex items-start gap-2.5 min-w-0 flex-1"
                                >
                                    <div
                                        v-if="letter.author_avatar"
                                        class="w-8 h-8 isf-dot-round overflow-hidden border border-neutral-300 bg-neutral-200 shrink-0 mt-0.5"
                                    >
                                        <img
                                            :src="letter.author_avatar"
                                            :alt="letter.sender_name"
                                            class="w-full h-full object-cover"
                                        />
                                    </div>
                                    <div class="min-w-0 flex-1">
                                        <div
                                            class="flex items-center gap-x-1.5 gap-y-0.5 text-[10px] sm:text-[10px] font-ui tabular-nums text-neutral-500 flex-wrap"
                                        >
                                            <span
                                                class="font-bold text-neutral-800"
                                                >{{ letter.sender_name }}</span
                                            >
                                            <span
                                                v-if="letter.sender_city"
                                                class="inline-flex items-center gap-0.5"
                                            >
                                                · {{ letter.sender_city }}
                                            </span>
                                            <span
                                                >·
                                                <time class="isf-date">{{
                                                    formatDate(
                                                        letter.published_at,
                                                    )
                                                }}</time></span
                                            >
                                        </div>
                                        <h3
                                            class="font-headline text-sm sm:text-base font-bold text-neutral-950 leading-snug mt-0.5"
                                        >
                                            {{ letter.title }}
                                        </h3>
                                    </div>
                                </div>

                                <span
                                    class="inline-flex items-center gap-1 px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wider bg-emerald-500/10 text-emerald-700 border border-emerald-500/30 shrink-0"
                                >
                                    <IconShieldCheck
                                        class="w-3 h-3 text-emerald-600"
                                    />
                                    <span class="hidden sm:inline"
                                        >Diverifikasi Redaksi</span
                                    >
                                    <span class="sm:hidden">Terverifikasi</span>
                                </span>
                            </div>

                            <!-- Letter Body with Expand/Collapse -->
                            <div
                                class="mt-1.5 text-xs text-neutral-700 leading-relaxed font-serif"
                            >
                                <p
                                    v-if="expandedLetterId === letter.id"
                                    class="whitespace-pre-line"
                                >
                                    {{ letter.body }}
                                </p>
                                <p v-else class="line-clamp-3">
                                    {{ letter.body }}
                                </p>
                            </div>

                            <div
                                class="mt-2 flex items-center justify-between text-[10px]"
                            >
                                <button
                                    type="button"
                                    @click="toggleLetter(letter.id)"
                                    class="font-bold font-ui text-isf-red hover:underline cursor-pointer"
                                >
                                    {{
                                        expandedLetterId === letter.id
                                            ? "Tutup"
                                            : "Baca Artikel Lengkap →"
                                    }}
                                </button>
                            </div>
                        </article>
                    </div>

                    <!-- Empty Letters State -->
                    <div
                        v-else
                        class="text-center py-6 px-4 bg-neutral-50 border border-dashed border-neutral-300"
                    >
                        <h4
                            class="font-bold text-neutral-800 text-xs sm:text-sm font-ui"
                        >
                            Belum Ada Artikel by Member yang Ditayangkan
                        </h4>
                        <p
                            class="text-xs text-neutral-500 mt-1 max-w-sm mx-auto line-clamp-3"
                        >
                            Jadilah yang pertama mengirimkan analisis dan
                            gagasan Anda untuk dipublikasikan di ISF.
                        </p>
                        <button
                            v-if="isLoggedIn && !isAdminOrSuperAdmin"
                            type="button"
                            @click="handleBuatArtikelClick"
                            class="mt-3 px-3.5 py-1.5 rounded bg-isf-red text-white text-xs font-bold font-ui hover:bg-red-700 transition-colors cursor-pointer"
                        >
                            Buat Artikel
                        </button>
                    </div>
                </div>
            </section>

            <!-- ═══ SECTION 5: DAFTAR ARTIKEL TERBARU (HANYA TAMPIL SAAT SEMUA ARTIKEL) ═══ -->
            <section
                v-if="isContentVisible('opini_artikel_terbaru') && !currentSubkategori"
                aria-labelledby="daftar-artikel-opini"
                class="bg-white border border-neutral-300 border-t border-t-isf-red shadow-xs overflow-hidden"
            >
                <div class="border-b border-neutral-200">
                    <SectionHeading
                        id="daftar-artikel-opini"
                        title="Artikel Terbaru"
                        size="lg"
                        :class="sectionPad"
                    >
                        <template #eyebrow>
                            <span class="sm:hidden">({{ meta.total }})</span>
                            <span class="hidden sm:inline"
                                >{{ meta.total }} Total Artikel</span
                            >
                        </template>
                        <template #action>
                            <button
                                v-if="
                                    articles.length > 0 && !showingAllArticles
                                "
                                type="button"
                                :disabled="loadingAllArticles"
                                @click="handleLihatSemuaArticles"
                                :class="[
                                    linkClass,
                                    'font-ui text-[12px] font-bold uppercase tracking-[0.12em] text-isf-red hover:text-isf-red-dark cursor-pointer disabled:opacity-60',
                                ]"
                            >
                                {{
                                    loadingAllArticles
                                        ? "Memuat..."
                                        : "Lihat semua"
                                }}
                            </button>
                        </template>
                    </SectionHeading>
                </div>

                <!-- Empty state jika benar-benar tidak ada artikel -->
                <div
                    v-if="articles.length === 0 && !headline"
                    class="py-12 text-center"
                    :class="sectionPad"
                >
                    <p class="text-neutral-500 text-sm font-ui">
                        Belum ada artikel yang diterbitkan untuk kategori ini.
                    </p>
                </div>

                <!-- List Mobile / Grid 4 Kolom Desktop Artikel -->
                <IsfArticleListGrid
                    v-else
                    :items="displayedLatestArticles"
                    default-author="Tim Riset ISF"
                />
            </section>
        </main>
    </div>
</template>
