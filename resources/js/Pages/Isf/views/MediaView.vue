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
const selectedPlatform = ref(String(route.query.platform || "").toLowerCase().replace(/^semua$/, ""));
const searchQuery = ref(String(route.query.q || ""));
const selectedDate = ref(String(route.query.date || ""));
const currentPage = ref(1);
const perPage = 12;
let searchTimer = null;

const PLATFORM_TABS = [
    { value: "youtube", label: "YouTube" },
    { value: "tiktok", label: "TikTok" },
    { value: "instagram", label: "Instagram" },
];

async function fetchMedia() {
    loading.value = true;
    error.value = false;
    try {
        const res = await getMediaSorotan();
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
    ([plat, q]) => {
        const cleanPlat = String(plat || "").toLowerCase();
        selectedPlatform.value = cleanPlat === "semua" ? "" : cleanPlat;
        searchQuery.value = String(q || "");
        currentPage.value = 1;
    },
);

function selectPlatform(val) {
    const nextVal = selectedPlatform.value === val ? "" : val;
    selectedPlatform.value = nextVal;
    currentPage.value = 1;
    const query = { ...route.query };
    if (!nextVal) delete query.platform;
    else query.platform = nextVal;
    router.replace({ query });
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
    selectedPlatform.value = "";
    searchQuery.value = "";
    selectedDate.value = "";
    currentPage.value = 1;
    router.replace({ query: {} });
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
    return items.value.filter((item) => {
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
            const pub = String(item.publishedAt || "").slice(0, 10);
            if (pub !== targetDate) return false;
        }
        return true;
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
                            class="whitespace-nowrap shrink-0 px-3 py-1 sm:py-1.5 rounded text-[11px] sm:text-xs font-bold uppercase tracking-wider transition-all cursor-pointer"
                            :class="
                                selectedPlatform === tab.value
                                    ? 'bg-isf-red text-white shadow-xs'
                                    : 'bg-white/10 text-neutral-200 hover:bg-white/20 hover:text-white'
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
                <div class="flex flex-wrap sm:flex-nowrap items-center justify-between sm:justify-end gap-2 sm:gap-3">
                    <div class="relative flex-1 min-w-[140px] sm:flex-none sm:w-64 md:w-72">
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

                    <div class="flex items-center gap-1.5 shrink-0">
                        <div class="flex items-center gap-1.5 text-xs text-neutral-600 bg-neutral-50 h-8 pl-2 sm:pl-2.5 pr-1 border border-neutral-200">
                            <span class="font-medium text-[10px] text-neutral-500 hidden sm:inline">Tanggal:</span>
                            <DatePicker
                                v-model="selectedDate"
                                aria-label="Filter tanggal publikasi media"
                                placeholder="dd/mm/yyyy"
                                @change="currentPage = 1"
                                class="!h-7 !border-0 !bg-transparent !pl-1 !pr-7 !text-[10px] sm:!text-xs !font-ui !text-neutral-800 !w-[112px] sm:!w-[126px] !ring-0"
                            />
                        </div>

                        <button
                            v-if="searchQuery || selectedDate || selectedPlatform"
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

        <main class="isf-mobile-gutter mx-auto w-full max-w-[1920px] px-4 sm:px-6 md:px-8 xl:px-12 mt-2 sm:mt-4">
            <!-- Loading Skeleton -->
            <div v-if="loading" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-6 animate-pulse">
                <div v-for="n in 8" :key="n" class="border border-neutral-200 bg-white overflow-hidden">
                    <div class="aspect-video bg-neutral-200"></div>
                    <div class="p-4 space-y-2.5">
                        <div class="h-5 w-full bg-neutral-300"></div>
                        <div class="h-4 w-3/4 bg-neutral-200"></div>
                    </div>
                </div>
            </div>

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
                        title="Daftar Multimedia & Video"
                        size="lg"
                        class="px-4 sm:px-5 lg:px-6 pt-3 pb-2.5 lg:pt-4 lg:pb-3"
                    >
                        <template #eyebrow>
                            <span>{{ filteredItems.length }} Tayangan</span>
                        </template>
                    </SectionHeading>
                </div>

                <!-- Empty State -->
                <div v-if="!filteredItems.length" class="py-16 text-center px-4">
                    <p class="text-sm font-medium text-neutral-500">
                        Tidak ada video atau sorotan media yang cocok dengan filter Anda.
                    </p>
                    <button
                        v-if="searchQuery || selectedDate || selectedPlatform"
                        type="button"
                        @click="resetFilters"
                        class="mt-3 text-xs font-bold text-isf-red hover:underline cursor-pointer"
                    >
                        Bersihkan filter pencarian
                    </button>
                </div>

                <!-- Grid Cards (4 kolom desktop seperti kartu artikel, tanpa icon play merah di tengah) -->
                <template v-else>
                    <div class="p-4 sm:p-5 lg:p-6 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-5 lg:gap-6">
                        <article
                            v-for="item in visibleItems"
                            :key="item.id || item.title"
                            class="isf-card-hover group flex flex-col justify-between bg-white border border-neutral-200/90 overflow-hidden"
                        >
                            <IsfLink
                                :to="item.to || `/media/${item.id}`"
                                :class="[
                                    'block relative aspect-video overflow-hidden',
                                    isPortraitPlatform(item) ? 'bg-neutral-950' : 'bg-neutral-900',
                                ]"
                            >
                                <ImagePlaceholder
                                    :src="getMediaThumbnail(item)"
                                    :label="item.title"
                                    aspect="video"
                                    :fit="isPortraitPlatform(item) ? 'contain' : 'cover'"
                                    :hover-zoom="!isPortraitPlatform(item)"
                                    fill
                                    bare
                                    :class="
                                        isPortraitPlatform(item)
                                            ? 'absolute inset-0 w-full h-full'
                                            : 'absolute inset-0 w-full h-full transition-transform duration-300 group-hover:scale-105'
                                    "
                                />
                                <div
                                    v-if="!isPortraitPlatform(item)"
                                    class="pointer-events-none absolute inset-0 bg-gradient-to-t from-black/60 via-transparent to-transparent"
                                ></div>
                                <span
                                    v-if="item.category"
                                    class="pointer-events-none absolute top-2.5 left-2.5 rounded bg-isf-red px-2 py-0.5 font-ui text-[10px] font-bold uppercase tracking-wider text-white"
                                >
                                    {{ item.category }}
                                </span>
                                <span
                                    v-if="item.duration"
                                    class="pointer-events-none absolute bottom-2 right-2 rounded bg-black/85 px-1.5 py-0.5 font-ui text-[10px] font-bold text-white"
                                >
                                    {{ item.duration }}
                                </span>
                            </IsfLink>

                            <div class="p-4 lg:p-5 flex-1 flex flex-col justify-between space-y-3">
                                <div>
                                    <h2 class="isf-headline isf-headline--bold text-[18px] lg:text-[19px] leading-[1.22] text-neutral-900 line-clamp-3">
                                        <IsfLink :to="item.to || `/media/${item.id}`" class="hover:text-isf-red transition-colors">
                                            {{ item.title }}
                                        </IsfLink>
                                    </h2>
                                </div>

                                <div class="isf-byline isf-byline--compact flex items-center justify-between gap-2 border-t border-neutral-100 pt-3 text-neutral-600 mt-auto">
                                    <span class="truncate font-semibold text-neutral-700">{{ item.author || "Tim Redaksi ISF" }}</span>
                                    <time v-if="item.publishedAt" :datetime="item.publishedAt" class="isf-date shrink-0 font-semibold text-neutral-600">
                                        {{ formatDate(item.publishedAt) }}
                                    </time>
                                </div>
                            </div>
                        </article>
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
