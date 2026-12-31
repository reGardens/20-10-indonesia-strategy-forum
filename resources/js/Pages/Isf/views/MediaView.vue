<script setup>
import { computed, onMounted, ref, watch } from "vue";
import { useRoute, useRouter } from "vue-router";
import { IconChevronRight, IconSearch, IconX } from "@tabler/icons-vue";
import { getMediaSorotan } from "@/api/services/isfPublicService";
import { ImagePlaceholder, IsfLink, SectionHeading } from "@/Components/Isf";
import Pagination from "@/Components/UI/Pagination.vue";
import DatePicker from "@/Components/UI/DatePicker.vue";
import ErrorMessage from "@/Pages/Cms/components/shared/ErrorMessage.vue";
import { formatDate } from "@/Utils/formatters";
import { useLandingContentVisibility } from "@/Composables/useLandingContentVisibility";

const { isContentVisible } = useLandingContentVisibility();

const route = useRoute();
const router = useRouter();

const items = ref([]);
const loading = ref(true);
const error = ref(false);
const normalizePlatformQuery = (val) => {
    const clean = String(val || "").toLowerCase().trim();
    if (["youtube", "tiktok", "instagram"].includes(clean)) return clean;
    return "youtube";
};
const selectedPlatform = ref(normalizePlatformQuery(route.query.platform));
const searchQuery = ref(String(route.query.q || ""));
const selectedDate = ref(String(route.query.date || ""));
const currentPage = ref(1);
const perPage = 12;
let searchTimer = null;

const SOCIAL_PLATFORM_LINKS = {
    youtube: {
        label: "Subscribe ISF",
        href: "https://www.youtube.com/@IndonesiaStrategyForum",
    },
    instagram: {
        label: "Follow ISF",
        href: "https://www.instagram.com/indonesiastrategyforum",
    },
    tiktok: {
        label: "Ikuti ISF",
        href: "https://www.tiktok.com/@indonesia.strategyforum",
    },
};

const PLATFORM_TABS = [
    { value: "youtube", label: "YouTube" },
    { value: "instagram", label: "Instagram" },
    { value: "tiktok", label: "TikTok" },
];

const isPortraitPlatformSelected = computed(
    () => selectedPlatform.value === "instagram" || selectedPlatform.value === "tiktok",
);

const sectionHeadingTitle = computed(() => {
    if (selectedPlatform.value === "youtube") return "Daftar Video YouTube";
    if (selectedPlatform.value === "instagram") return "Daftar Video Instagram";
    if (selectedPlatform.value === "tiktok") return "Daftar Video TikTok";
    return "Media Terbaru";
});

const sectionFollowLinks = computed(() => {
    const plat = selectedPlatform.value;
    if (plat && SOCIAL_PLATFORM_LINKS[plat]) {
        return [SOCIAL_PLATFORM_LINKS[plat]];
    }
    return [
        SOCIAL_PLATFORM_LINKS.youtube,
        SOCIAL_PLATFORM_LINKS.instagram,
        SOCIAL_PLATFORM_LINKS.tiktok,
    ];
});

async function fetchMedia() {
    loading.value = true;
    error.value = false;
    try {
        const res = await getMediaSorotan(
            selectedPlatform.value ? { platform: selectedPlatform.value } : {},
        );
        items.value = Array.isArray(res?.data) ? res.data : [];
    } catch {
        error.value = true;
    } finally {
        loading.value = false;
    }
}

onMounted(fetchMedia);

watch(
    () => [route.query.platform, route.query.q],
    ([plat, q], [prevPlat]) => {
        const nextPlat = normalizePlatformQuery(plat);
        const platformChanged = nextPlat !== selectedPlatform.value && prevPlat !== undefined;
        selectedPlatform.value = nextPlat;
        searchQuery.value = String(q || "");
        currentPage.value = 1;
        if (platformChanged) {
            fetchMedia();
        }
    },
);

function selectPlatform(val) {
    const nextVal = normalizePlatformQuery(val);
    if (selectedPlatform.value === nextVal && route.query.platform === nextVal) return;
    selectedPlatform.value = nextVal;
    currentPage.value = 1;
    const query = { ...route.query, platform: nextVal };
    router.replace({ query });
    fetchMedia();
}

function onSearchInput() {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => {
        currentPage.value = 1;
        const query = { ...route.query };
        const q = searchQuery.value.trim();
        if (!q) delete query.q;
        else query.q = q;
        router.replace({ query });
    }, 250);
}

function clearSearch() {
    searchQuery.value = "";
    onSearchInput();
}

function resetFilters() {
    selectedPlatform.value = "youtube";
    searchQuery.value = "";
    selectedDate.value = "";
    currentPage.value = 1;
    router.replace({ query: {} });
    fetchMedia();
}

function isPortraitPlatform(item) {
    const cat = String(item?.category || "").toLowerCase();
    return cat.includes("instagram") || cat.includes("tiktok");
}

function getMediaThumbnail(item) {
    const cleanImg = typeof item?.imageUrl === "string" ? item.imageUrl.trim() : "";
    if (cleanImg && !/^\/images\/isf\/ruu-[^/]+\.jpe?g$/i.test(cleanImg)) {
        return cleanImg;
    }
    const raw = item?.mediaUrl || "";
    const match = raw.match(
        /(?:youtu\.be\/|youtube(?:-nocookie)?\.com\/(?:embed\/|shorts\/|live\/|v\/|watch\?v=|watch\?.+&v=))([\w-]{11})/,
    );
    if (match && match[1]) {
        return `https://i.ytimg.com/vi/${match[1]}/hqdefault.jpg`;
    }
    return "https://images.unsplash.com/photo-1517048676732-d65bc937f952?q=80&w=1200&auto=format&fit=crop";
}

const filteredItems = computed(() => {
    const q = searchQuery.value.trim().toLowerCase();
    const targetDate = selectedDate.value.trim();
    const filtered = items.value.filter((item) => {
        if (
            selectedPlatform.value &&
            selectedPlatform.value !== "semua" &&
            String(item.category || "").toLowerCase() !== selectedPlatform.value
        ) {
            return false;
        }
        if (q) {
            const hay = [item.title, item.summary, item.author, item.label, item.category]
                .filter(Boolean)
                .join(" ")
                .toLowerCase();
            if (!hay.includes(q)) return false;
        }
        if (targetDate) {
            const pub = String(item.publishedAt || item.published_at || "").slice(0, 10);
            if (pub !== targetDate) return false;
        }
        return true;
    });
    return [...filtered].sort((a, b) => {
        const pubB = new Date(b.publishedAt || b.published_at || 0).getTime();
        const pubA = new Date(a.publishedAt || a.published_at || 0).getTime();
        if (pubB !== pubA) return pubB - pubA;
        return 0;
    });
});

const totalPages = computed(() => Math.max(1, Math.ceil(filteredItems.value.length / perPage)));
const visibleItems = computed(() => {
    const start = (currentPage.value - 1) * perPage;
    return filteredItems.value.slice(start, start + perPage);
});

function onPageChange(page) {
    currentPage.value = page;
    if (typeof window !== "undefined") {
        window.scrollTo({ top: 220, behavior: "smooth" });
    }
}
</script>

<template>
    <div class="isf-content-layer font-ui min-h-screen bg-white text-neutral-900 antialiased pb-20">
        <!-- Header Hero Editorial Navy seragam dengan rubrik ISF lain -->
        <header class="bg-isf-navy text-white border-b border-neutral-800 pt-2.5 sm:pt-6 lg:pt-8 pb-3.5 sm:pb-6">
            <div class="isf-mobile-gutter mx-auto w-full max-w-[1920px] px-4 sm:px-6 md:px-8 xl:px-12">
                <nav
                    aria-label="Breadcrumb"
                    class="flex flex-wrap items-center gap-x-1.5 gap-y-1 text-[10px] sm:text-xs text-neutral-400 mb-1.5 sm:mb-3 select-none min-w-0 leading-none"
                >
                    <router-link to="/beranda" class="whitespace-nowrap shrink-0 hover:text-white transition-colors">
                        Beranda
                    </router-link>
                    <IconChevronRight class="w-3.5 h-3.5 opacity-60 shrink-0" />
                    <span class="text-white font-bold whitespace-nowrap shrink-0">Multimedia &amp; Video</span>
                </nav>

                <div>
                    <div class="flex items-center gap-2 text-[10px] sm:text-xs font-ui tabular-nums font-bold tracking-widest text-isf-red uppercase mb-1">
                        <span class="isf-dot-outline" aria-hidden="true"></span>
                        <span>MULTIMEDIA &amp; VIDEO INVESTIGATIF</span>
                    </div>
                    <h1 class="isf-rubrik-hero-title font-headline text-2xl sm:text-4xl lg:text-[42px] font-black tracking-[0.04em] leading-none text-white uppercase">
                        MULTIMEDIA &amp; VIDEO INVESTIGATIF
                    </h1>
                    <p class="text-xs sm:text-sm text-neutral-300 mt-1 sm:mt-1.5 max-w-3xl leading-snug sm:leading-relaxed line-clamp-3">
                        Rekaman diskusi panel strategis, liputan video investigatif, wawancara eksklusif, dan sorotan media ISF.
                    </p>

                    <div
                        class="mt-3 sm:mt-4 flex items-center gap-1.5 sm:gap-2 overflow-x-auto isf-no-scrollbar -mx-1 px-1 py-0.5"
                        role="tablist"
                        aria-label="Filter Platform Media"
                    >
                        <button
                            v-for="tab in PLATFORM_TABS"
                            :key="tab.value"
                            type="button"
                            @click="selectPlatform(tab.value)"
                            class="px-3 py-1.5 rounded text-[10px] sm:text-xs font-ui font-bold transition-all shrink-0 cursor-pointer"
                            :class="
                                selectedPlatform === tab.value
                                    ? 'bg-isf-red text-white border border-isf-red'
                                    : 'bg-[#1a2333] text-neutral-300 hover:bg-[#253247] hover:text-white border border-neutral-700/60'
                            "
                        >
                            {{ tab.label }}
                        </button>
                    </div>
                </div>
            </div>
        </header>

        <!-- Search & Date Filter Bar (rata kanan, seragam dengan /politik & /artikel) -->
        <div class="bg-white py-2 sm:py-3.5 border-b border-neutral-200/70 sm:border-b-0">
            <div class="isf-mobile-gutter mx-auto w-full max-w-[1920px] px-4 sm:px-6 md:px-8 xl:px-12">
                <div class="flex flex-col sm:flex-row sm:flex-nowrap items-stretch sm:items-center sm:justify-end gap-2 sm:gap-3">
                    <div class="relative w-full sm:w-64 md:w-72">
                        <IconSearch class="w-3.5 h-3.5 text-neutral-400 absolute left-2.5 top-1/2 -translate-y-1/2 pointer-events-none" />
                        <input
                            v-model="searchQuery"
                            type="text"
                            placeholder="Cari judul video atau topik diskusi..."
                            aria-label="Cari judul video atau topik diskusi"
                            @input="onSearchInput"
                            class="w-full h-8 pl-8 pr-7 bg-neutral-50 border border-neutral-200 text-xs text-neutral-900 placeholder-neutral-400 outline-none focus:bg-white focus:border-isf-red focus:ring-1 focus:ring-isf-red transition-all"
                        />
                        <button
                            v-if="searchQuery"
                            type="button"
                            @click="clearSearch"
                            aria-label="Hapus pencarian"
                            class="absolute right-2 top-1/2 -translate-y-1/2 text-neutral-400 hover:text-neutral-600 p-0.5 cursor-pointer"
                        >
                            <IconX class="w-3.5 h-3.5" />
                        </button>
                    </div>

                    <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-2 sm:gap-1.5 shrink-0">
                        <div class="flex items-center justify-between sm:justify-start gap-1.5 text-xs text-neutral-600 bg-neutral-50 h-8 pl-2.5 pr-1 border border-neutral-200 w-full sm:w-auto">
                            <span class="font-medium text-[10px] text-neutral-500">Tanggal:</span>
                            <DatePicker
                                v-model="selectedDate"
                                aria-label="Filter tanggal publikasi media"
                                placeholder="dd/mm/yyyy"
                                @change="currentPage = 1"
                                class="!h-7 !border-0 !bg-transparent !pl-1 !pr-7 !text-xs !font-ui !text-neutral-800 !w-full sm:!w-[126px] flex-1 sm:flex-none !ring-0"
                            />
                        </div>

                        <button
                            v-if="searchQuery || selectedDate"
                            type="button"
                            @click="resetFilters"
                            class="text-xs text-isf-red hover:underline font-medium px-1.5 py-1 cursor-pointer shrink-0 self-end sm:self-auto"
                        >
                            Reset
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <main class="isf-mobile-gutter mx-auto w-full max-w-[1920px] px-4 sm:px-6 md:px-8 xl:px-12 mt-2 sm:mt-4">
            <!-- Loading Skeleton -->
            <section
                v-if="loading"
                aria-busy="true"
                aria-label="Memuat daftar multimedia dan video"
                class="bg-white border border-neutral-300 border-t border-t-isf-red shadow-xs overflow-hidden animate-pulse"
            >
                <div class="border-b border-neutral-200 px-4 sm:px-5 lg:px-6 pt-3 pb-2.5 lg:pt-4 lg:pb-3 flex items-center justify-between gap-3">
                    <div class="h-6 w-48 bg-neutral-200 rounded"></div>
                    <div class="h-8 w-28 bg-neutral-200 rounded"></div>
                </div>
                <div class="p-4 sm:p-5 lg:p-6 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-5 lg:gap-6">
                    <template v-if="isPortraitPlatformSelected">
                        <div
                            v-for="n in 8"
                            :key="`portrait-skel-${n}`"
                            data-testid="media-portrait-skeleton-card"
                            class="relative aspect-[9/16] bg-neutral-200 overflow-hidden"
                        >
                            <div class="absolute inset-x-0 bottom-0 p-3.5 sm:p-4 space-y-2 bg-gradient-to-t from-neutral-300/90 via-neutral-300/40 to-transparent">
                                <div class="h-4 w-full bg-neutral-300 rounded"></div>
                                <div class="h-4 w-5/6 bg-neutral-300 rounded"></div>
                                <div class="h-4 w-2/3 bg-neutral-300 rounded"></div>
                                <div class="pt-1.5 flex items-center justify-between gap-2">
                                    <div class="h-3 w-24 bg-neutral-300 rounded"></div>
                                    <div class="h-3 w-16 bg-neutral-300 rounded"></div>
                                </div>
                            </div>
                        </div>
                    </template>
                    <template v-else>
                        <div
                            v-for="n in 8"
                            :key="`youtube-skel-${n}`"
                            data-testid="media-youtube-skeleton-card"
                            class="border border-neutral-300 bg-white overflow-hidden p-3 sm:p-4 flex flex-col justify-between"
                        >
                            <div>
                                <div class="aspect-video w-full bg-neutral-200"></div>
                                <div class="pt-3 space-y-2">
                                    <div class="h-5 w-full bg-neutral-300 rounded"></div>
                                    <div class="h-5 w-4/5 bg-neutral-300 rounded"></div>
                                </div>
                            </div>
                            <div class="pt-3 flex items-center justify-between gap-2">
                                <div class="h-3 w-24 bg-neutral-200 rounded"></div>
                                <div class="h-3 w-16 bg-neutral-200 rounded"></div>
                            </div>
                        </div>
                    </template>
                </div>
            </section>

            <!-- Error State -->
            <div v-else-if="error" class="py-12 max-w-xl mx-auto">
                <ErrorMessage
                    message="Gagal memuat daftar multimedia & video. Silakan coba lagi."
                    retryable
                    @retry="fetchMedia"
                />
            </div>

            <!-- Section Bordered Card seragam dengan rubrik ISF -->
            <section
                v-else-if="isContentVisible('halaman_media')"
                aria-labelledby="daftar-media-heading"
                class="bg-white border border-neutral-300 border-t border-t-isf-red shadow-xs overflow-hidden"
            >
                <div class="border-b border-neutral-200">
                    <SectionHeading
                        id="daftar-media-heading"
                        :title="sectionHeadingTitle"
                        size="lg"
                        class="px-4 sm:px-5 lg:px-6 pt-3 pb-2.5 lg:pt-4 lg:pb-3"
                    >
                        <template #action>
                            <div class="inline-flex flex-wrap items-center gap-2 min-h-6">
                                <template v-for="linkItem in sectionFollowLinks" :key="linkItem.href">
                                    <!-- Gambar 1: YouTube Subscribe Button (fixed height h-6) -->
                                    <a
                                        v-if="selectedPlatform === 'youtube'"
                                        :href="linkItem.href"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        data-testid="media-platform-subscribe-btn"
                                        aria-label="Subscribe YouTube Indonesia Strategy Forum"
                                        style="border-radius: 5px; background-color: #FF0000; text-transform: none;"
                                        class="inline-flex h-6 items-center gap-1.5 px-2.5 text-white font-sans text-[11px] font-semibold tracking-normal leading-none shadow-xs hover:brightness-95 transition-all shrink-0 no-underline"
                                    >
                                        <span
                                            style="border-radius: 3px;"
                                            class="inline-flex items-center justify-center bg-white w-4 h-3 shrink-0"
                                        >
                                            <svg class="w-2 h-2" viewBox="0 0 24 24" fill="#FF0000" aria-hidden="true">
                                                <path d="M8 5v14l11-7z" />
                                            </svg>
                                        </span>
                                        <span>Subscribe</span>
                                    </a>

                                    <!-- Gambar 2: Follow us on Instagram (fixed height h-6) -->
                                    <a
                                        v-else-if="selectedPlatform === 'instagram'"
                                        :href="linkItem.href"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        data-testid="media-platform-instagram-btn"
                                        aria-label="Follow Instagram Indonesia Strategy Forum"
                                        style="border-radius: 5px; background-color: #f8f8f8; text-transform: none;"
                                        class="inline-flex h-6 items-center gap-1.5 px-2 border border-neutral-200 shadow-xs hover:shadow-sm transition-all shrink-0 no-underline"
                                    >
                                        <svg class="w-4 h-4 shrink-0" viewBox="0 0 24 24" aria-hidden="true">
                                            <defs>
                                                <radialGradient id="isfIgGrad" cx="30%" cy="107%" r="150%">
                                                    <stop offset="0%" stop-color="#fdf497" />
                                                    <stop offset="5%" stop-color="#fdf497" />
                                                    <stop offset="45%" stop-color="#fd5949" />
                                                    <stop offset="60%" stop-color="#d6249f" />
                                                    <stop offset="90%" stop-color="#285AEB" />
                                                </radialGradient>
                                            </defs>
                                            <rect x="1.5" y="1.5" width="21" height="21" rx="6" fill="url(#isfIgGrad)" />
                                            <rect x="5" y="5" width="14" height="14" rx="4" fill="none" stroke="#ffffff" stroke-width="1.6" />
                                            <circle cx="12" cy="12" r="3.4" fill="none" stroke="#ffffff" stroke-width="1.6" />
                                            <circle cx="16.4" cy="7.6" r="1" fill="#ffffff" />
                                        </svg>
                                        <span class="flex flex-col items-start justify-center leading-none">
                                            <span class="font-sans text-[7px] font-bold text-neutral-700 leading-none">Follow us on</span>
                                            <span
                                                style="background: linear-gradient(90deg, #f59e0b 0%, #ef4444 45%, #d6249f 75%, #8b5cf6 100%); -webkit-background-clip: text; background-clip: text; color: transparent;"
                                                class="font-serif italic font-extrabold text-[11px] leading-none tracking-tight mt-px"
                                            >Instagram</span>
                                        </span>
                                    </a>

                                    <!-- Gambar 3: TikTok + FOLLOW (fixed height h-6) -->
                                    <a
                                        v-else
                                        :href="linkItem.href"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        data-testid="media-platform-tiktok-btn"
                                        aria-label="Follow TikTok Indonesia Strategy Forum"
                                        style="border-radius: 9999px; background-color: #000000; box-shadow: -2px -1.5px 0 #25F4EE, 2px 1.5px 0 #FE2C55; text-transform: uppercase;"
                                        class="relative inline-flex h-6 items-center gap-1 px-2.5 text-white font-sans text-[9.5px] font-extrabold tracking-wider leading-none hover:brightness-110 transition-all shrink-0 no-underline mr-0.5"
                                    >
                                        <span
                                            style="border-radius: 9999px; top: -3px; left: 8px; border: 1.5px solid #000000; box-shadow: -1px -1px 0 #25F4EE;"
                                            class="absolute w-2 h-2 bg-white pointer-events-none"
                                            aria-hidden="true"
                                        ></span>
                                        <span class="text-[11px] font-black leading-none">+</span>
                                        <span>FOLLOW</span>
                                    </a>
                                </template>
                            </div>
                        </template>
                    </SectionHeading>
                </div>

                <!-- Empty State -->
                <div v-if="!filteredItems.length" class="py-16 text-center px-4">
                    <p class="text-sm font-medium text-neutral-500">
                        Tidak ada video atau sorotan media yang cocok dengan filter Anda.
                    </p>
                    <button
                        v-if="searchQuery || selectedDate"
                        type="button"
                        @click="resetFilters"
                        class="mt-3 text-xs font-bold text-isf-red hover:underline cursor-pointer"
                    >
                        Bersihkan filter pencarian
                    </button>
                </div>

                <!-- Grid Cards: Instagram & TikTok 9:16 overlay; YouTube 16:9 dengan judul/penulis/tanggal di luar thumbnail -->
                <template v-else>
                    <div class="p-4 sm:p-5 lg:p-6 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-5 lg:gap-6">
                        <template v-for="item in visibleItems" :key="item.id || item.title">
                            <!-- Instagram & TikTok (9:16): Card Image Penuh dengan Judul + Penulis & Tanggal di dalam thumbnail -->
                            <article
                                v-if="isPortraitPlatform(item)"
                                data-testid="media-portrait-overlay-card"
                                class="isf-card-hover group relative overflow-hidden bg-neutral-950"
                            >
                                <IsfLink
                                    :to="item.to || `/media/${item.id}`"
                                    class="group relative block w-full aspect-[9/16] overflow-hidden bg-neutral-950"
                                >
                                    <ImagePlaceholder
                                        :src="getMediaThumbnail(item)"
                                        :label="item.title"
                                        aspect="reel"
                                        fit="contain"
                                        :hover-zoom="true"
                                        fill
                                        bare
                                        class="absolute inset-0 w-full h-full transition-transform duration-300 group-hover:scale-105"
                                    />
                                    <span
                                        v-if="item.duration"
                                        class="pointer-events-none absolute top-2.5 right-2.5 z-10 rounded bg-black/85 px-1.5 py-0.5 font-ui text-[10px] font-bold text-white"
                                    >
                                        {{ item.duration }}
                                    </span>
                                    <div
                                        class="pointer-events-none absolute inset-0 flex flex-col justify-end bg-gradient-to-t from-black/85 via-black/35 to-transparent p-3.5 sm:p-4"
                                    >
                                        <h2
                                            class="isf-headline isf-headline--bold !text-white text-[16px] sm:text-[17px] leading-[1.24] line-clamp-4"
                                        >
                                            {{ item.title }}
                                        </h2>
                                        <div class="isf-byline isf-byline--compact mt-2.5 flex flex-wrap items-center justify-between gap-x-2 gap-y-0.5 !text-neutral-200">
                                            <span class="max-w-full truncate font-semibold !text-white">
                                                {{ item.author || "Tim Redaksi ISF" }}
                                            </span>
                                            <time
                                                v-if="item.publishedAt"
                                                :datetime="item.publishedAt"
                                                class="isf-date shrink-0 font-semibold !text-neutral-200"
                                            >
                                                {{ formatDate(item.publishedAt) }}
                                            </time>
                                        </div>
                                    </div>
                                </IsfLink>
                            </article>

                            <!-- YouTube (16:9): Thumbnail di atas + Judul hover merah + Penulis & Tanggal di luar -->
                            <article
                                v-else
                                class="isf-card-hover group bg-white border border-neutral-300 overflow-hidden flex flex-col justify-between p-3 sm:p-4"
                            >
                                <IsfLink
                                    :to="item.to || `/media/${item.id}`"
                                    class="group flex-1 flex flex-col justify-between min-w-0"
                                >
                                    <div>
                                        <div class="relative aspect-video w-full overflow-hidden bg-neutral-900">
                                            <ImagePlaceholder
                                                :src="getMediaThumbnail(item)"
                                                :label="item.title"
                                                aspect="video"
                                                fit="cover"
                                                :hover-zoom="true"
                                                fill
                                                bare
                                                class="absolute inset-0 w-full h-full transition-transform duration-300 group-hover:scale-105"
                                            />
                                            <div class="pointer-events-none absolute inset-0 bg-gradient-to-t from-black/60 via-transparent to-transparent"></div>
                                            <span
                                                v-if="item.duration"
                                                class="pointer-events-none absolute bottom-2 right-2 rounded bg-black/85 px-1.5 py-0.5 font-ui text-[10px] font-bold text-white"
                                            >
                                                {{ item.duration }}
                                            </span>
                                        </div>

                                        <h2
                                            class="isf-headline isf-headline--bold text-neutral-900 group-hover:text-isf-red transition-colors line-clamp-3 text-[18px] lg:text-[19px] leading-[1.24] pt-3"
                                        >
                                            {{ item.title }}
                                        </h2>
                                    </div>

                                    <div class="isf-byline isf-byline--compact pt-2.5 text-neutral-600 mt-auto flex flex-wrap items-center justify-between gap-x-2 gap-y-0.5">
                                        <span class="max-w-full truncate font-semibold text-neutral-700">{{ item.author || "Tim Redaksi ISF" }}</span>
                                        <time v-if="item.publishedAt" :datetime="item.publishedAt" class="isf-date shrink-0 font-semibold text-neutral-600">
                                            {{ formatDate(item.publishedAt) }}
                                        </time>
                                    </div>
                                </IsfLink>
                            </article>
                        </template>
                    </div>

                    <div
                        v-if="filteredItems.length > 0"
                        class="py-3 sm:py-5 flex justify-center border-t border-neutral-200 px-4 sm:px-6"
                    >
                        <Pagination
                            :current-page="currentPage"
                            :total-pages="totalPages"
                            @update:current-page="onPageChange"
                        />
                    </div>
                </template>
            </section>
        </main>
    </div>
</template>
