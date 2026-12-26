<script setup>
/**
 * PolitikView.vue — Halaman Landing Rubrik Politik ISF (/politik/ dan sub-kategori).
 *
 * Mengimplementasikan:
 * - Header Hero bergaya editorial navy konsisten dengan rubrik ISF:
 *   Breadcrumb, kicker badge, serif heading, dan deskripsi rubrik.
 * - Filter Bar di LUAR background hitam / dipindahkan ke bawah header:
 *   CTA filter lengkap (Semua Artikel, Sorotan, Eksekutif, Legislatif, Dinamika Partai, Pemilu Pilkada, Kegiatan Istana).
 *   Filter tanggal (full date YYYY-MM-DD) dan kotak pencarian (search) berdasarkan kategori yang dipilih.
 * - Desain Dual Layout:
 *   1. Kategori 'Sorotan': Layout Multimedia & Video Investigatif (Featured 16:9 + Playlist Queue + grid).
 *   2. Kategori Lainnya (Semua Artikel, Eksekutif, Legislatif, Dinamika Partai, Pemilu Pilkada, Kegiatan Istana):
 *      Layout 4-kolom bergaris seperti section Politik di Beranda dengan penulis between sejajar tanggal,
 *      serta pagination "klik more" (Load More).
 * - Widget Khusus 1: Peta Kursi Parlemen DPR RI (2024-2029).
 * - Widget Khusus 2: Profil Tokoh Politik pilihan dengan tautan aktif ke rubrik Sosok.
 */
import { computed, ref, watch } from "vue";
import { useRoute, useRouter } from "vue-router";
import {
    IconArrowLeft,
    IconClock,
    IconUser,
    IconArrowRight,
    IconChevronRight,
    IconBuildingBank,
    IconSearch,
    IconCalendar,
    IconX,
    IconChevronDown,
    IconPlayerPlay,
} from "@tabler/icons-vue";
import {
    ImagePlaceholder,
    IsfArticleListGrid,
    IsfLink,
    PetaKursiParlemen,
    SectionHeading,
    SectionHeadingSkeleton,
    SosokTerkaitLinks,
    CardSaveLikeActions,
} from "@/Components/Isf";
import Pagination from "@/Components/UI/Pagination.vue";
import DatePicker from "@/Components/UI/DatePicker.vue";
import ChannelSurveyStrip from "@/Components/Isf/Survey/ChannelSurveyStrip.vue";
import ErrorMessage from "@/Pages/Cms/components/shared/ErrorMessage.vue";
import { formatDate } from "@/Utils/formatters";
import { tokohFocalPosition } from "@/Utils/tokohFocal";
import { getSyncedRubrikTitle, getSyncedRubrikDescription, getSyncedSubkategoriName } from "@/Utils/isfNavigationTitle";
import { getPolitik } from "@/api/services/isfPublicService";
import { useLandingContentVisibility } from "@/Composables/useLandingContentVisibility";

const { isContentVisible } = useLandingContentVisibility();

const route = useRoute();
const router = useRouter();

const sectionPad = "px-3 lg:px-4 xl:px-[30px]";
const linkClass =
    "focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-isf-red focus-visible:ring-offset-2";

// Daftar CTA filter lengkap sesuai kebutuhan rubrik Politik ISF
const filterTabs = [
    { slug: null, name: "Semua Artikel" },
    { slug: "sorotan", name: "Sorotan" },
    { slug: "eksekutif", name: "Eksekutif" },
    { slug: "legislatif", name: "Legislatif" },
    { slug: "dinamika-partai", name: "Dinamika Partai" },
    { slug: "pemilu-pilkada", name: "Pemilu Pilkada" },
    { slug: "kegiatan-istana", name: "Kegiatan Istana" },
];

// Filter tabs: gunakan daftar subkategori CMS terkini bila tersedia (mengikuti tambah/edit/hapus & ACL),
// fallback ke daftar bawaan saat inisialisasi atau mock pengujian tanpa id subkategori DB.
const displayFilterTabs = computed(() => {
    const subs = data.value?.rubrik?.subkategori;
    if (Array.isArray(subs) && subs.some((s) => s?.id != null)) {
        return [{ slug: null, name: "Semua Artikel" }, ...subs];
    }
    if (!isCustomKategori.value) {
        if (data.value?.rubrik && Array.isArray(subs) && subs.length === 0) {
            return [{ slug: null, name: "Semua Artikel" }];
        }
        return filterTabs;
    }
    if (Array.isArray(subs) && subs.length > 0) {
        return [{ slug: null, name: "Semua Artikel" }, ...subs];
    }
    return [{ slug: null, name: "Semua Artikel" }];
});
const currentSubkategori = computed(() => {
    return route.params.subkategori || null;
});

// Search & Date filter state
const searchQuery = ref(route.query.q || "");
const selectedDate = ref(route.query.date || "");
let searchDebounce = null;

const currentPage = ref(1);
const loading = ref(false);
const loadingMore = ref(false);
const error = ref(null);
const data = ref(null);
const accumulatedArticles = ref([]);

// NOTE PENTING (ANTI-BUG REGRESI HEADER KATEGORI): JANGAN PERNAH HARDCODE FALLBACK JUDUL/BREADCRUMB KATEGORI SAAT LOADING.
// Gunakan getSyncedRubrikTitle([basePath, '/politik'], 'politik') dari window.__ISF_NAVIGATION__ agar nama & deskripsi hasil edit CMS langsung sinkron.
const isCustomKategori = computed(() => {
    const key = String(route.meta?.rubrikKey || "politik").toLowerCase();
    return Boolean(route.meta?.dynamicKategori) && key !== "politik";
});
const artikelVisibilityKey = computed(() => {
    if (isCustomKategori.value && data.value?.rubrik?.id) {
        return `kategori_${data.value.rubrik.id}`;
    }
    return "politik_artikel";
});
const syncedTitle = computed(() =>
    getSyncedRubrikTitle(
        isCustomKategori.value ? [basePath.value] : [basePath.value, "/politik"],
        isCustomKategori.value ? route.meta?.dynamicKategori : "politik",
    ),
);
const syncedDesc = computed(() =>
    getSyncedRubrikDescription(
        isCustomKategori.value ? [basePath.value] : [basePath.value, "/politik"],
        isCustomKategori.value ? route.meta?.dynamicKategori : "politik",
    ),
);
const rubrik = computed(
    () =>
        data.value?.rubrik || {
            title: syncedTitle.value || (loading.value ? "" : (isCustomKategori.value ? "" : "Politik")),
            label: syncedTitle.value || (loading.value ? "" : (isCustomKategori.value ? "" : "Politik")),
            description:
                syncedDesc.value ||
                (loading.value || isCustomKategori.value
                    ? ""
                    : "Dinamika politik nasional, parlemen, partai, pemilu, dan lembaga negara."),
            subkategori: [
                {
                    slug: "sorotan",
                    name: "Sorotan",
                    description:
                        "Isu dan laporan khusus sorotan politik nasional.",
                },
                {
                    slug: "eksekutif",
                    name: "Eksekutif",
                    description:
                        "Kebijakan kementerian, kabinet, dan lembaga eksekutif.",
                },
                {
                    slug: "legislatif",
                    name: "Legislatif",
                    description:
                        "Kinerja legislasi, rapat komisi, dan dinamika parlemen DPR RI.",
                },
                {
                    slug: "dinamika-partai",
                    name: "Dinamika Partai",
                    description:
                        "Perkembangan internal, suksesi, dan peta koalisi partai politik.",
                },
                {
                    slug: "pemilu-pilkada",
                    name: "Pemilu Pilkada",
                    description:
                        "Isu dinamika Pemilu, Pilpres, Pilkada, dan kepemiluan.",
                },
                {
                    slug: "kegiatan-istana",
                    name: "Kegiatan Istana",
                    description:
                        "Agenda, arahan strategis, dan kegiatan kepresidenan.",
                },
            ],
        },
);

function isTabActive(tabSlug) {
    if (!tabSlug && !currentSubkategori.value) return true;
    if (!tabSlug || !currentSubkategori.value) return false;
    const cur = currentSubkategori.value;
    if (tabSlug === cur) return true;
    if (tabSlug === "pemilu-pilkada" && cur === "pemilu") return true;
    if (tabSlug === "legislatif" && (cur === "parlemen" || cur === "dpr"))
        return true;
    if (
        tabSlug === "eksekutif" &&
        (cur === "pemerintahan" || cur === "presiden")
    )
        return true;
    if (tabSlug === "dinamika-partai" && cur === "partai") return true;
    return false;
}

const activeSubkategoriName = computed(() => {
    if (!currentSubkategori.value) return null;
    const cur = currentSubkategori.value;
    if (!data.value?.rubrik) {
        const navSub = getSyncedSubkategoriName([basePath.value, "/politik"], cur, "politik");
        if (navSub) return navSub;
        if (loading.value) return null;
    }
    const foundFromApi = (data.value?.rubrik?.subkategori || []).find((s) => s.slug === cur);
    if (foundFromApi?.name) return foundFromApi.name;
    const found = filterTabs.find(
        (s) =>
            s.slug === cur ||
            (s.slug === "pemilu-pilkada" && cur === "pemilu") ||
            (s.slug === "legislatif" &&
                (cur === "parlemen" || cur === "dpr")) ||
            (s.slug === "eksekutif" &&
                (cur === "pemerintahan" || cur === "presiden")) ||
            (s.slug === "dinamika-partai" && cur === "partai"),
    );
    return found?.name || currentSubkategori.value;
});

const headline = computed(() => data.value?.headline || null);
const meta = computed(
    () =>
        data.value?.meta || {
            currentPage: 1,
            lastPage: 1,
            total: 0,
            perPage: 12,
        },
);
const petaKursi = computed(() => data.value?.petaKursi || {});
const tokohPolitik = computed(() => data.value?.tokohPolitik || []);

// Gabungan artikel untuk tampilan 4 kolom (termasuk headline jika ada agar urutan tetap komprehensif)
const allListArticles = computed(() => {
    const isDuplicate = (item) => {
        return accumulatedArticles.value.some(
            (a) =>
                (a.id != null && item.id != null && a.id === item.id) ||
                (a.slug && item.slug && a.slug === item.slug),
        );
    };

    if (
        headline.value &&
        currentPage.value === 1 &&
        !isDuplicate(headline.value)
    ) {
        return [headline.value, ...accumulatedArticles.value];
    }
    return accumulatedArticles.value;
});

async function fetchData(page = 1) {
    loading.value = true;
    error.value = null;

    try {
        const res = await getPolitik(currentSubkategori.value, page, 12, {
            q: searchQuery.value || null,
            date: selectedDate.value || null,
            kategori: isCustomKategori.value ? route.meta?.dynamicKategori : null,
        });
        data.value = res;
        accumulatedArticles.value = res.articles || [];
    } catch (err) {
        error.value = err;
    } finally {
        loading.value = false;
    }
}

const basePath = computed(() => {
    const firstSeg = (route.path || "").split("/").filter(Boolean)[0];
    return firstSeg ? `/${firstSeg}` : rubrik.value?.to || "/politik";
});

function navigateSubkategori(slug) {
    currentPage.value = 1;
    accumulatedArticles.value = [];
    const query = { ...route.query };
    delete query.page;
    if (!slug) {
        router.push({ path: basePath.value, query });
    } else {
        router.push({ path: `${basePath.value}/${slug}`, query });
    }
}

function onSearchInput(e) {
    searchQuery.value = e.target.value;
    clearTimeout(searchDebounce);
    searchDebounce = setTimeout(() => {
        currentPage.value = 1;
        const query = { ...route.query };
        delete query.page;
        if (searchQuery.value) {
            query.q = searchQuery.value;
        } else {
            delete query.q;
        }
        router.push({ query });
        fetchData(1);
    }, 400);
}

function onDateChange() {
    currentPage.value = 1;
    const query = { ...route.query };
    delete query.page;
    if (selectedDate.value) {
        query.date = selectedDate.value;
    } else {
        delete query.date;
    }
    router.push({ query });
    fetchData(1);
}

function resetFilters() {
    searchQuery.value = "";
    selectedDate.value = "";
    currentPage.value = 1;
    const query = { ...route.query };
    delete query.q;
    delete query.date;
    delete query.page;
    router.push({ query });
    fetchData(1);
}

function onPageChange(page) {
    currentPage.value = page;
    const query = { ...route.query };
    if (page > 1) {
        query.page = String(page);
    } else {
        delete query.page;
    }
    router.push({ query });
    fetchData(page);
    if (typeof window !== "undefined") {
        const el = document.getElementById("daftar-artikel-politik-heading");
        if (el) {
            el.scrollIntoView({ behavior: "smooth", block: "start" });
        } else {
            window.scrollTo({ top: 380, behavior: "smooth" });
        }
    }
}

// Reset dan reload saat subkategori atau route query berubah
watch(
    () => [
        basePath.value,
        route.params.subkategori,
        route.query.q,
        route.query.date,
        route.query.page,
    ],
    () => {
        accumulatedArticles.value = [];
        searchQuery.value = route.query.q || "";
        selectedDate.value = route.query.date || "";
        currentPage.value = Math.max(1, parseInt(route.query.page) || 1);
        fetchData(currentPage.value);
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
        class="isf-theme font-ui min-h-screen bg-white text-neutral-900 antialiased pb-20"
    >
        <!-- ═══ 1. HEADER HERO RUBRIK POLITIK (Gaya Editorial Navy Ringkas) ═══ -->
        <header
            class="bg-isf-navy text-white border-b border-neutral-800 pt-2.5 sm:pt-6 lg:pt-8 pb-3.5 sm:pb-6"
        >
            <div class="isf-mobile-gutter w-full px-4 sm:px-6 md:px-8 xl:px-12">
                <!-- Breadcrumb Nav -->
                <nav
                    aria-label="Breadcrumb"
                    class="flex flex-wrap items-center gap-x-1.5 gap-y-1 text-[10px] sm:text-xs text-neutral-400 mb-1.5 sm:mb-3 select-none min-w-0 leading-none"
                >
                    <router-link
                        to="/beranda"
                        class="whitespace-nowrap shrink-0 hover:text-white transition-colors"
                        >Beranda</router-link
                    >
                    <IconChevronRight class="w-3.5 h-3.5 opacity-60 shrink-0" />
                    <router-link
                        :to="basePath"
                        :class="[
                            'whitespace-nowrap shrink-0 transition-colors',
                            !currentSubkategori
                                ? 'text-white font-bold'
                                : 'hover:text-white',
                        ]"
                    >
                        <template v-if="rubrik.title">{{ rubrik.title }}</template>
                        <span v-else class="inline-block h-3 w-16 bg-neutral-700/70 rounded animate-pulse align-middle"></span>
                    </router-link>
                    <template v-if="activeSubkategoriName">
                        <IconChevronRight
                            class="w-3.5 h-3.5 opacity-60 shrink-0"
                        />
                        <span
                            class="text-white font-bold whitespace-nowrap shrink-0"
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
                        <span>RUBRIK DINAMIKA POLITIK & PARLEMEN</span>
                    </div>
                    <h1
                        class="isf-rubrik-hero-title font-headline text-2xl sm:text-4xl lg:text-[42px] font-black tracking-[0.04em] leading-none text-white uppercase"
                    >
                        <template v-if="rubrik.title">{{ rubrik.title.toUpperCase() }}</template>
                        <span v-else class="inline-block h-8 sm:h-10 w-40 bg-neutral-700/70 rounded animate-pulse"></span>
                    </h1>
                    <p
                        v-if="rubrik.description"
                        class="text-xs sm:text-sm text-neutral-300 mt-1 sm:mt-1.5 max-w-3xl leading-snug sm:leading-relaxed line-clamp-3"
                    >
                        {{ rubrik.description }}
                    </p>
                    <div
                        v-else-if="loading"
                        class="mt-1.5 sm:mt-2 space-y-1.5 max-w-xl"
                        aria-hidden="true"
                    >
                        <div class="h-3.5 w-full bg-neutral-700/70 rounded animate-pulse"></div>
                        <div class="h-3.5 w-2/3 bg-neutral-700/70 rounded animate-pulse"></div>
                    </div>

                    <!-- Filter Pills Kategori Politik (Di dalam hero header navy di bawah deskripsi) -->
                    <div
                        class="mt-3 sm:mt-4 flex items-center gap-1.5 sm:gap-2 overflow-x-auto isf-no-scrollbar -mx-1 px-1 py-0.5"
                        role="tablist"
                        aria-label="Filter Subkategori Politik"
                    >
                        <button
                            v-for="tab in displayFilterTabs"
                            :key="tab.name"
                            type="button"
                            @click="navigateSubkategori(tab.slug)"
                            :class="[
                                'px-3 py-1.5 rounded text-[10px] sm:text-xs font-ui font-bold transition-all shrink-0 cursor-pointer',
                                isTabActive(tab.slug)
                                    ? 'bg-isf-red text-white'
                                    : 'bg-[#1a2333] text-neutral-300 hover:bg-[#253247] hover:text-white border border-neutral-700/60',
                            ]"
                        >
                            {{ tab.name }}
                        </button>
                    </div>
                </div>
            </div>
        </header>

        <!-- ═══ 2. FILTER & SEARCH BAR (RINGKAS SATU BARIS DI MOBILE) ═══ -->
        <div
            class="bg-white py-2 sm:py-3.5 border-b border-neutral-200/70 sm:border-b-0"
        >
            <div class="isf-mobile-gutter w-full px-4 sm:px-6 md:px-8 xl:px-12">
                <div
                    class="flex flex-wrap sm:flex-nowrap items-center justify-between sm:justify-end gap-2 sm:gap-3"
                >
                    <!-- Search Input -->
                    <div
                        class="relative flex-1 min-w-[140px] sm:flex-none sm:w-64 md:w-72"
                    >
                        <IconSearch
                            class="w-3.5 h-3.5 text-neutral-400 absolute left-2.5 top-1/2 -translate-y-1/2 pointer-events-none"
                        />
                        <input
                            :value="searchQuery"
                            type="text"
                            placeholder="Cari artikel politik..."
                            aria-label="Cari artikel politik"
                            @input="onSearchInput"
                            class="w-full h-8 pl-8 pr-7 bg-neutral-50 border border-neutral-200 text-xs text-neutral-900 placeholder-neutral-400 outline-none focus:bg-white focus:border-isf-red focus:ring-1 focus:ring-isf-red transition-all"
                        />
                        <button
                            v-if="searchQuery"
                            type="button"
                            @click="
                                searchQuery = '';
                                onSearchInput({ target: { value: '' } });
                            "
                            class="absolute right-2 top-1/2 -translate-y-1/2 text-neutral-400 hover:text-neutral-600 p-0.5 cursor-pointer"
                            aria-label="Hapus kata kunci"
                        >
                            <IconX class="w-3.5 h-3.5" />
                        </button>
                    </div>

                    <!-- Date Filter and Reset Button -->
                    <div class="flex items-center gap-1.5 shrink-0">
                        <div
                            class="flex items-center gap-1.5 text-xs text-neutral-600 bg-neutral-50 h-8 pl-2 sm:pl-2.5 pr-1 border border-neutral-200"
                        >
                            <span
                                class="font-medium text-[10px] text-neutral-500 hidden sm:inline"
                                >Tanggal:</span
                            >
                            <DatePicker
                                v-model="selectedDate"
                                aria-label="Filter tanggal publikasi"
                                placeholder="dd/mm/yyyy"
                                @change="onDateChange"
                                class="!h-7 !border-0 !bg-transparent !pl-1 !pr-7 !text-[10px] sm:!text-xs !font-ui !text-neutral-800 !w-[112px] sm:!w-[126px] !ring-0"
                            />
                        </div>

                        <!-- Reset Button -->
                        <button
                            v-if="searchQuery || selectedDate"
                            type="button"
                            @click="resetFilters"
                            class="text-xs text-isf-red hover:underline font-medium px-1.5 py-1 cursor-pointer shrink-0"
                        >
                            Reset
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- ═══ 3. SKELETON LOADER ═══ -->
        <main
            v-if="loading && accumulatedArticles.length === 0"
            class="isf-mobile-gutter w-full px-4 sm:px-6 md:px-8 xl:px-12 mt-2 sm:mt-4 space-y-5 sm:space-y-12 animate-pulse"
            aria-busy="true"
        >
            <!-- Kasus A Skeleton: Khusus Subkategori 'Sorotan' (Navy Investigatif Skeleton) -->
            <div
                v-if="currentSubkategori === 'sorotan'"
                class="bg-isf-navy border border-neutral-800 border-t border-t-isf-red shadow-sm overflow-hidden"
            >
                <SectionHeadingSkeleton
                    :is-dark="true"
                    title-width="w-44 sm:w-56"
                    eyebrow-width="w-24 sm:w-32"
                    :class="sectionPad"
                />
                <div class="p-4 sm:p-6 grid grid-cols-1 lg:grid-cols-12 gap-6">
                    <div
                        class="lg:col-span-8 aspect-video bg-neutral-800"
                    ></div>
                    <div class="lg:col-span-4 space-y-3">
                        <div v-for="n in 3" :key="n" class="flex gap-3">
                            <div
                                class="w-24 aspect-video bg-neutral-800 shrink-0"
                            ></div>
                            <div class="flex-1 space-y-2">
                                <div class="h-3 w-full bg-neutral-700"></div>
                                <div class="h-3 w-1/2 bg-neutral-800"></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Kasus B Skeleton: List Mobile / Grid 4 Kolom Desktop -->
            <div
                v-else
                class="bg-white border border-neutral-300 border-t border-t-isf-red shadow-xs overflow-hidden"
            >
                <SectionHeadingSkeleton
                    title-width="w-40 sm:w-56"
                    eyebrow-width="w-24 sm:w-32"
                    :class="sectionPad"
                />
                <!-- Mobile List Skeleton -->
                <div class="divide-y divide-neutral-200 lg:hidden">
                    <div
                        v-for="n in 4"
                        :key="`mob-${n}`"
                        class="flex items-start gap-3 px-3 py-3"
                    >
                        <div
                            class="w-20 aspect-square bg-neutral-200 shrink-0"
                        ></div>
                        <div class="flex-1 space-y-1.5 min-w-0">
                            <div class="h-2.5 w-16 bg-neutral-200"></div>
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
                <div class="hidden lg:block p-6 lg:p-8">
                    <div class="grid grid-cols-4 gap-6">
                        <div
                            v-for="n in 4"
                            :key="n"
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
                                    class="pt-3 border-t border-neutral-100 space-y-1.5 mt-auto"
                                >
                                    <div class="h-3 w-24 bg-neutral-200"></div>
                                    <div
                                        class="h-2.5 w-16 bg-neutral-200"
                                    ></div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Skeleton Widget Navy Peta Kursi -->
            <div
                class="bg-isf-navy border border-neutral-800 border-t border-t-isf-red shadow-sm overflow-hidden"
            >
                <SectionHeadingSkeleton
                    :is-dark="true"
                    title-width="w-40 sm:w-48"
                    eyebrow-width="w-24 sm:w-32"
                    :class="sectionPad"
                />
                <div class="p-4 sm:p-6">
                    <div class="h-36 w-full bg-neutral-800/60"></div>
                </div>
            </div>
        </main>

        <!-- Error state -->
        <div
            v-else-if="error && accumulatedArticles.length === 0"
            class="mx-auto max-w-3xl py-16 px-4"
        >
            <ErrorMessage
                message="Gagal memuat konten rubrik Politik. Periksa koneksi Anda lalu coba lagi."
                retryable
                @retry="fetchData(1)"
            />
        </div>

        <!-- ═══ 4. CONTENT SECTIONS ═══ -->
        <main
            v-else
            class="isf-mobile-gutter w-full px-4 sm:px-6 md:px-8 xl:px-12 mt-2 sm:mt-4 space-y-5 sm:space-y-12"
        >
            <!-- ═══ KASUS A: LAYOUT MULTIMEDIA & VIDEO INVESTIGATIF (UNTUK FILTER 'SOROTAN') ═══ -->
            <section
                v-if="isContentVisible(artikelVisibilityKey) && currentSubkategori === 'sorotan'"
                aria-labelledby="sorotan-investigatif-heading"
                class="bg-isf-navy text-white border border-neutral-800 border-t border-t-isf-red shadow-sm overflow-hidden"
            >
                <!-- Section Header -->
                <div
                    class="border-b border-neutral-800 px-4 py-3 sm:px-6 sm:py-4 flex flex-wrap items-center justify-between gap-2"
                >
                    <div class="flex items-center gap-2">
                        <span
                            class="inline-block w-2.5 h-2.5 bg-isf-red rounded-xs"
                        ></span>
                        <span
                            class="text-xs font-ui tabular-nums font-bold tracking-widest uppercase text-isf-red"
                        >
                            Laporan Khusus & Investigasi
                        </span>
                        <span class="text-neutral-600">•</span>
                        <h2
                            id="sorotan-investigatif-heading"
                            class="font-ui text-sm sm:text-base font-bold text-white uppercase tracking-wider"
                        >
                            Multimedia & Video Investigatif Politik
                        </h2>
                    </div>
                    <span
                        class="text-[10px] font-ui tabular-nums text-neutral-400"
                    >
                        Liputan Mendalam & Analisis Strategis
                    </span>
                </div>

                <!-- Layout Grid: 8 Cols Featured di Kiri + 4 Cols Playlist di Kanan -->
                <div
                    class="grid grid-cols-1 lg:grid-cols-12 divide-y lg:divide-y-0 lg:divide-x divide-neutral-800"
                >
                    <!-- Featured Story (Kiri) -->
                    <article
                        v-if="allListArticles.length > 0"
                        class="lg:col-span-7 xl:col-span-8 p-4 sm:p-6 lg:p-7"
                    >
                        <div class="group block">
                            <IsfLink
                                :to="
                                    allListArticles[0].to ||
                                    '/artikel/' + allListArticles[0].slug
                                "
                                :class="[linkClass, 'block relative overflow-hidden aspect-video bg-neutral-900 shadow-sm']"
                            >
                                <img
                                    v-if="allListArticles[0].imageUrl"
                                    :src="allListArticles[0].imageUrl"
                                    :alt="allListArticles[0].title"
                                    class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-500"
                                />
                                <div
                                    v-else
                                    class="w-full h-full flex items-center justify-center bg-neutral-800 text-neutral-400"
                                >
                                    <IconBuildingBank class="w-12 h-12" />
                                </div>
                                <!-- Play Icon Overlay -->
                                <div
                                    class="absolute inset-0 bg-gradient-to-t from-black/85 via-black/30 to-transparent flex items-center justify-center"
                                >
                                    <div
                                        class="w-14 h-14 rounded-full bg-isf-red text-white flex items-center justify-center shadow-lg group-hover:scale-110 transition-transform"
                                    >
                                        <IconPlayerPlay
                                            class="w-6 h-6 fill-current translate-x-0.5"
                                        />
                                    </div>
                                </div>
                                <div
                                    class="absolute top-3 left-3 bg-isf-red text-white text-[10px] font-bold uppercase tracking-wider px-2 py-0.5 rounded font-ui tabular-nums"
                                >
                                    SOROTAN UTAMA
                                </div>
                            </IsfLink>

                            <span
                                class="isf-kicker text-isf-red mt-3.5 block font-bold text-xs uppercase tracking-wider"
                            >
                                {{
                                    allListArticles[0].subcategory ||
                                    "Investigasi"
                                }}
                            </span>
                            <h3
                                class="font-headline mt-1.5 text-xl sm:text-2xl lg:text-3xl font-bold leading-tight text-white group-hover:text-red-400 transition-colors"
                            >
                                <IsfLink
                                    :to="
                                        allListArticles[0].to ||
                                        '/artikel/' + allListArticles[0].slug
                                    "
                                    :class="[linkClass, 'block']"
                                >
                                    {{ allListArticles[0].title }}
                                </IsfLink>
                            </h3>
                            <p
                                v-if="allListArticles[0].summary"
                                class="mt-2 font-serif text-xs sm:text-sm text-neutral-300 leading-relaxed line-clamp-2"
                            >
                                {{ allListArticles[0].summary }}
                            </p>
                            <SosokTerkaitLinks
                                :items="allListArticles[0].relatedTokoh"
                                variant="dark"
                                :max-items="3"
                                class="hidden lg:flex mt-2.5"
                            />
                            <div
                                class="mt-3.5 flex items-center justify-between text-xs text-neutral-400 font-ui tabular-nums"
                            >
                                <span class="font-semibold text-neutral-300">{{
                                    allListArticles[0].author || "Tim Riset ISF"
                                }}</span>
                                <div class="flex items-center gap-2 shrink-0">
                                    <time
                                        v-if="allListArticles[0].publishedAt"
                                        :datetime="allListArticles[0].publishedAt"
                                        class="font-semibold"
                                    >
                                        {{
                                            formatDate(
                                                allListArticles[0].publishedAt,
                                            )
                                        }}
                                    </time>
                                    <SosokTerkaitLinks
                                        :items="allListArticles[0].relatedTokoh"
                                        variant="dark"
                                        mode="icon"
                                        class="lg:hidden"
                                    />
                                    <CardSaveLikeActions
                                        item-type="artikel"
                                        :item-id="allListArticles[0].id"
                                        :item-slug="allListArticles[0].slug"
                                        :item-to="allListArticles[0].to"
                                        variant="dark"
                                        size="xs"
                                    />
                                </div>
                            </div>
                        </div>
                    </article>

                    <!-- Playlist Queue List (Kanan) -->
                    <div
                        class="lg:col-span-5 xl:col-span-4 p-4 sm:p-6 flex flex-col divide-y divide-neutral-800"
                    >
                        <p
                            class="text-[10px] font-bold uppercase tracking-wider text-neutral-400 font-ui tabular-nums pb-3"
                        >
                            Daftar Laporan Terkait
                        </p>
                        <article
                            v-for="item in allListArticles.slice(1, 5)"
                            :key="item.slug || item.id"
                            class="py-3.5 first:pt-2 last:pb-2"
                        >
                            <IsfLink
                                :to="item.to || '/artikel/' + item.slug"
                                :class="[
                                    linkClass,
                                    'group flex items-start gap-3',
                                ]"
                            >
                                <div
                                    class="relative w-20 aspect-square lg:w-28 lg:aspect-video shrink-0 overflow-hidden bg-neutral-900"
                                >
                                    <img
                                        v-if="item.imageUrl"
                                        :src="item.imageUrl"
                                        :alt="item.title"
                                        class="w-full h-full object-cover group-hover:scale-105 transition-transform"
                                        loading="lazy"
                                    />
                                    <div
                                        class="absolute inset-0 bg-black/40 flex items-center justify-center"
                                    >
                                        <IconPlayerPlay
                                            class="w-4 h-4 text-white fill-current opacity-80"
                                        />
                                    </div>
                                </div>
                                <div class="min-w-0 flex-1">
                                    <h4
                                        class="font-ui text-[15px] sm:text-base lg:text-sm font-bold leading-snug text-white group-hover:text-red-400 transition-colors line-clamp-3"
                                    >
                                        {{ item.title }}
                                    </h4>
                                    <time
                                        v-if="item.publishedAt"
                                        :datetime="item.publishedAt"
                                        class="isf-date text-[8px] text-neutral-400 font-ui tabular-nums mt-1 block"
                                    >
                                        {{ formatDate(item.publishedAt) }}
                                    </time>
                                </div>
                            </IsfLink>
                        </article>
                        <div
                            v-if="allListArticles.length <= 1"
                            class="py-8 text-center text-xs text-neutral-400 font-ui tabular-nums"
                        >
                            Belum ada arsip sorotan tambahan.
                        </div>
                    </div>
                </div>
            </section>

            <!-- ═══ SECTION: DAFTAR ARTIKEL POLITIK (GRID 12 CARDS 4x3 + PAGINATION) ═══ -->
            <section
                v-else-if="isContentVisible(artikelVisibilityKey)"
                aria-labelledby="daftar-artikel-politik-heading"
                class="bg-white border border-neutral-300 border-t border-t-isf-red shadow-xs overflow-hidden"
            >
                <div class="border-b border-neutral-200">
                    <SectionHeading
                        id="daftar-artikel-politik-heading"
                        :title="
                            activeSubkategoriName
                                ? `Daftar Artikel ${activeSubkategoriName}`
                                : 'Daftar Artikel Politik'
                        "
                        size="lg"
                        :class="sectionPad"
                    >
                        <template #eyebrow>
                            <span class="sm:hidden">({{ meta.total }})</span>
                            <span class="hidden sm:inline"
                                >{{ meta.total }} Total Artikel{{
                                    activeSubkategoriName
                                        ? ` (${activeSubkategoriName})`
                                        : ""
                                }}</span
                            >
                        </template>
                    </SectionHeading>
                </div>

                <!-- Empty state jika tidak ada artikel -->
                <div
                    v-if="allListArticles.length === 0"
                    class="py-16 text-center"
                    :class="sectionPad"
                >
                    <p class="text-neutral-500 text-sm font-ui">
                        Belum ada artikel yang cocok dengan filter atau
                        pencarian ini.
                    </p>
                    <button
                        type="button"
                        @click="resetFilters"
                        class="mt-3 text-xs font-bold text-isf-red hover:underline cursor-pointer"
                    >
                        Bersihkan filter pencarian
                    </button>
                </div>

                <!-- List Mobile / Grid 4 Kolom Desktop Artikel -->
                <IsfArticleListGrid
                    v-else
                    :items="allListArticles"
                    default-author="Tim Redaksi ISF"
                />

                <!-- Pagination -->
                <div
                    v-if="meta.total > 0"
                    :class="[
                        'py-3 sm:py-5 flex justify-center border-t border-neutral-200',
                        sectionPad,
                    ]"
                >
                    <Pagination
                        :current-page="meta.currentPage"
                        :total-pages="Math.max(1, meta.lastPage)"
                        @update:current-page="onPageChange"
                    />
                </div>
            </section>

            <!-- ═══ SECTION: WIDGET PETA KURSI PARLEMEN (NAVY) ═════════════════ -->
            <section
                v-if="isContentVisible('politik_peta_kursi') && petaKursi?.items?.length"
                aria-labelledby="peta-kursi-parlemen-title"
                class="bg-isf-navy text-white border border-neutral-800 border-t border-t-isf-red shadow-sm overflow-hidden"
            >
                <div
                    class="border-b border-neutral-800 px-4 py-3 sm:px-6 sm:py-4 flex flex-wrap items-center justify-between gap-2"
                >
                    <div class="flex items-center gap-2">
                        <span
                            class="inline-block w-2.5 h-2.5 bg-isf-red rounded-xs"
                        ></span>
                        <span
                            class="text-xs font-ui tabular-nums font-bold tracking-widest uppercase text-isf-red"
                        >
                            Data Dinamika Legislasi
                        </span>
                        <span class="text-neutral-600">•</span>
                        <h2
                            id="peta-kursi-parlemen-title"
                            class="font-ui text-sm sm:text-base font-bold text-white uppercase tracking-wider"
                        >
                            Peta Kursi Parlemen
                        </h2>
                    </div>
                    <span
                        class="text-[10px] font-ui tabular-nums text-neutral-400"
                    >
                        Sumber: KPU & Sekretariat Parlemen RI
                    </span>
                </div>

                <div :class="[sectionPad, 'py-3 sm:py-5']">
                    <PetaKursiParlemen :initial-data="petaKursi" />
                </div>
            </section>

            <!-- ═══ SECTION: WIDGET PROFIL TOKOH POLITIK ═══════════════ -->
            <section
                v-if="isContentVisible('politik_tokoh') && tokohPolitik.length > 0"
                aria-labelledby="tokoh-politik-title"
                class="bg-white border border-neutral-300 border-t border-t-isf-red shadow-xs overflow-hidden"
            >
                <div class="border-b border-neutral-200">
                    <SectionHeading
                        id="tokoh-politik-title"
                        title="Profil Tokoh Politik"
                        size="lg"
                        :class="sectionPad"
                    >
                        <template #eyebrow>
                            <span class="sm:hidden"
                                >({{ tokohPolitik.length }})</span
                            >
                            <span class="hidden sm:inline"
                                >{{ tokohPolitik.length }} Tokoh</span
                            >
                        </template>
                    </SectionHeading>
                </div>

                <div
                    class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 divide-y sm:divide-y-0 sm:divide-x divide-neutral-200"
                >
                    <router-link
                        v-for="tokoh in tokohPolitik"
                        :key="tokoh.id"
                        :to="tokoh.to || '/sosok/' + tokoh.slug"
                        class="group p-3 sm:p-5 flex flex-col justify-between hover:bg-neutral-50/80 transition-colors block cursor-pointer"
                    >
                        <div>
                            <div
                                class="flex items-start gap-3 sm:block mb-2 sm:mb-3"
                            >
                                <div
                                    class="w-16 aspect-[4/5] sm:w-full sm:h-auto sm:aspect-[4/5] overflow-hidden bg-neutral-200 shrink-0 border border-neutral-200 shadow-2xs group-hover:shadow-md transition-shadow"
                                >
                                    <img
                                        v-if="tokoh.photoUrl"
                                        :src="tokoh.photoUrl"
                                        :alt="tokoh.photoAlt || tokoh.name"
                                        :style="{ objectPosition: tokohFocalPosition(tokoh) }"
                                        class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-300"
                                        loading="lazy"
                                    />
                                    <div
                                        v-else
                                        class="w-full h-full flex items-center justify-center bg-neutral-100 text-neutral-400"
                                    >
                                        <IconUser
                                            class="w-8 h-8 sm:w-12 sm:h-12"
                                        />
                                    </div>
                                </div>

                                <div class="min-w-0 flex-1 sm:mt-2">
                                    <span
                                        class="text-[10px] font-ui font-bold uppercase tracking-wider text-isf-red block"
                                    >
                                        Tokoh Politik
                                    </span>
                                    <h3
                                        class="font-ui font-bold text-[15px] sm:text-[17px] text-neutral-900 mt-0.5 line-clamp-1 group-hover:text-isf-red transition-colors"
                                    >
                                        {{ tokoh.name }}
                                    </h3>
                                    <p
                                        class="text-xs text-neutral-500 font-medium line-clamp-1 mt-0.5"
                                    >
                                        {{ tokoh.position }}
                                    </p>
                                </div>
                            </div>

                            <p
                                v-if="tokoh.teaser"
                                class="text-xs font-serif text-neutral-600 line-clamp-2 leading-relaxed"
                            >
                                {{ tokoh.teaser }}
                            </p>

                            <div
                                v-if="tokoh.stats?.length"
                                class="mt-2.5 sm:mt-3 pt-2 sm:pt-2.5 border-t border-neutral-200 grid grid-cols-2 gap-2 text-left"
                            >
                                <div
                                    v-for="(st, idx) in tokoh.stats.slice(0, 2)"
                                    :key="idx"
                                >
                                    <div
                                        class="text-[10px] text-neutral-400 truncate"
                                    >
                                        {{ st.label }}
                                    </div>
                                    <div
                                        class="text-xs font-bold text-neutral-900 font-ui tabular-nums"
                                    >
                                        {{ st.value }}
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div
                            class="mt-3 sm:mt-4 pt-2.5 sm:pt-3 border-t border-neutral-200"
                        >
                            <div
                                class="inline-flex items-center gap-1.5 text-xs font-ui font-bold text-isf-red group-hover:text-isf-red-dark transition-colors"
                            >
                                <span>Lihat Profil Sosok</span>
                                <IconArrowRight
                                    class="w-3.5 h-3.5 group-hover:translate-x-0.5 transition-transform"
                                />
                            </div>
                        </div>
                    </router-link>
                </div>
            </section>

            <ChannelSurveyStrip
                v-if="isContentVisible('halaman_survei') && (data?.surveiTerkait || []).length > 0"
                :surveys="data?.surveiTerkait || []"
                channel-title="Politik"
                :section-pad="sectionPad"
            />
        </main>
    </div>
</template>
