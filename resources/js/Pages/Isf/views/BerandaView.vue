<script setup>
/** Public front page driven by GET /api/isf/beranda (Politico-style 3-column module). */
import { computed, onBeforeUnmount, onMounted, ref, watch } from "vue";
import { IconUser } from "@tabler/icons-vue";
import { tokohFocalPosition } from "@/Utils/tokohFocal";
import { useRoute, useRouter } from "vue-router";
import {
    BerandaSkeleton,
    CategoryLabel,
    ImagePlaceholder,
    IsfBannerCarousel,
    IsfHotNewsTicker,
    IsfInsightSlider,
    IsfTopRankCarousel,
    IsfLink,
    IsfAdBanner,
    IsfAdPopupModal,
    IsfFullLayerSections,
    SectionHeading,
    SimpleBarChart,
    SosokTerkaitLinks,
    CardSaveLikeActions,
} from "@/Components/Isf";
import ErrorMessage from "@/Pages/Cms/components/shared/ErrorMessage.vue";
import { BERANDA_BANNER_DUMMY } from "@/Pages/Isf/data/berandaBannerDummy";
import { BERANDA_INSIGHT_DUMMY } from "@/Pages/Isf/data/berandaInsightDummy";
import { formatDate } from "@/Utils/formatters";
import {
    getAds,
    getBeranda,
    trackAdClick,
    trackAdImpression,
} from "@/api/services/isfPublicService";
import { useIsfContent } from "@/Composables/useIsfContent";
import { useIsfPopupQueue } from "@/Composables/useIsfPopupQueue";
import { useLandingContentVisibility } from "@/Composables/useLandingContentVisibility";

const route = useRoute();
const router = useRouter();
const { data, status, load } = useIsfContent(getBeranda);
const { visibility: sharedLandingVisibility, isContentVisible: isLandingVisible } =
    useLandingContentVisibility();
onMounted(load);
const topBar = computed(() => data.value?.topBar);
const topBars = computed(() => {
    if (Array.isArray(data.value?.topBars) && data.value.topBars.length > 0) {
        return data.value.topBars;
    }
    return topBar.value?.announcement ? [topBar.value] : [];
});
const showTopBar = computed(() => topBars.value.length > 0);
const marqueeUnit = computed(() => {
    const items = topBars.value;
    if (!items.length) return [];
    const repeatCount = items.length >= 3 ? 1 : Math.ceil(3 / items.length);
    const unit = [];
    for (let i = 0; i < repeatCount; i++) {
        unit.push(...items);
    }
    return unit;
});
const marqueeLoopItems = computed(() => [
    ...marqueeUnit.value,
    ...marqueeUnit.value,
]);
const isMobileViewport = ref(
    typeof window !== "undefined" ? window.innerWidth < 1024 : false,
);
function updateViewportFlag() {
    if (typeof window !== "undefined") {
        isMobileViewport.value = window.innerWidth < 1024;
    }
}
const marqueeDuration = computed(() => {
    const totalChars = marqueeUnit.value.reduce((acc, it) => {
        return (
            acc +
            (it.badge?.length || 0) +
            (it.announcement?.length || 0) +
            (it.info?.length || 0) +
            12
        );
    }, 0);
    const factor = isMobileViewport.value ? 0.16 : 0.1;
    const minSecs = isMobileViewport.value ? 18 : 10;
    return `${Math.max(minSecs, Math.round(totalChars * factor))}s`;
});
const hero = computed(() => data.value?.hero);
const topNewsSecondary = computed(() => (data.value?.topNews || []).slice(1, 3));
const chart = computed(() => data.value?.chart);
const terkini = computed(() => data.value?.terkini || []);
const sections = computed(() => data.value?.sections || {});
const latestNews = computed(() => terkini.value.slice(0, 3));
const topRankList = computed(() => data.value?.topRank || []);

const contentVisibility = computed(() => {
    if (data.value?.contentVisibility && typeof data.value.contentVisibility === "object") {
        return data.value.contentVisibility;
    }
    return sharedLandingVisibility.value || {};
});

function isContentVisible(key) {
    return isLandingVisible(key, data.value?.contentVisibility || null);
}

const showLeftCol = computed(() => {
    const hasInsight = isContentVisible("isf_insight") && insightList.value.length > 0;
    return hasInsight || isContentVisible("top_rank") || isContentVisible("iklan");
});
const showCenterCol = computed(() => isContentVisible("top_news") && Boolean(hero.value));
const showRightCol = computed(() => isContentVisible("media_sorotan"));
const showThreeColModule = computed(
    () => showLeftCol.value || showCenterCol.value || showRightCol.value,
);
const threeColGridClass = computed(() => {
    const l = showLeftCol.value;
    const c = showCenterCol.value;
    const r = showRightCol.value;
    if (l && c && r) return "lg:grid-cols-[minmax(0,23fr)_minmax(0,54fr)_minmax(0,23fr)]";
    if (l && c) return "lg:grid-cols-[minmax(0,26fr)_minmax(0,74fr)]";
    if (c && r) return "lg:grid-cols-[minmax(0,72fr)_minmax(0,28fr)]";
    if (l && r) return "lg:grid-cols-[minmax(0,50fr)_minmax(0,50fr)]";
    return "lg:grid-cols-1";
});

// Iklan dari tabel isf_ads (GET /api/isf/ads): spanduk dipilih acak tiap halaman dibuka,
// popup = antrean urut CMS dengan frequency capping (useIsfPopupQueue). Tidak ada iklan → slot "ADS".
const adBanner = ref(null);
const popupList = ref([]);
async function loadAds() {
    if (!isContentVisible("iklan")) {
        adBanner.value = null;
        popupList.value = [];
        return;
    }
    const [spanduk, popups] = await Promise.allSettled([
        getAds("spanduk"),
        getAds("popup"),
    ]);
    adBanner.value = spanduk.status === "fulfilled" ? spanduk.value : null;
    popupList.value =
        popups.status === "fulfilled" && Array.isArray(popups.value)
            ? popups.value
            : [];
    if (adBanner.value?.id) trackAdImpression(adBanner.value.id);
}
onMounted(loadAds);

watch(
    () => isContentVisible("iklan"),
    (visible) => {
        if (!visible) {
            adBanner.value = null;
            popupList.value = [];
        } else if (!adBanner.value && popupList.value.length === 0) {
            loadAds();
        }
    },
);

const { current: currentPopup, onClose: onPopupClose } =
    useIsfPopupQueue(popupList);
// Tayangan popup dihitung setiap kali popup muncul.
watch(currentPopup, (popup) => {
    if (popup?.id) trackAdImpression(popup.id);
});

const allMediaSorotan = computed(() => {
    if (data.value?.mediaSorotan?.length) {
        return data.value.mediaSorotan;
    }
    return [
        {
            id: 1,
            title: "Diskusi Panel: Transformasi Digital dan Kepatuhan Regulasi Perbankan",
            imageUrl: "",
            mediaUrl: "https://www.youtube.com/watch?v=dQw4w9WgXcQ",
            category: "YouTube",
            publishedAt: "2026-10-20",
            is_popular: true,
            order: 1,
        },
        {
            id: 2,
            title: "Sorotan Kilat: Implikasi Regulasi Transisi Energi Terbarukan bagi Industri",
            imageUrl: "",
            mediaUrl:
                "https://www.tiktok.com/@indonesiastrategyforum/video/7200000000000000000",
            category: "TikTok",
            publishedAt: "2026-10-18",
            is_popular: false,
            order: 2,
        },
        {
            id: 3,
            title: "Kupas Tuntas: RUU Perampasan Aset dan Efek Jeranya bagi Koruptor",
            imageUrl: "",
            mediaUrl: "https://www.youtube.com/watch?v=ScMzIvxBSi4",
            category: "YouTube",
            publishedAt: "2026-10-16",
            is_popular: false,
            order: 3,
        },
        {
            id: 4,
            title: "Penjelasan Singkat: Dinamika Anggaran Pendidikan dan Gaji Pendidik 2026",
            imageUrl: "",
            mediaUrl:
                "https://www.tiktok.com/@indonesiastrategyforum/video/7200000000000000001",
            category: "TikTok",
            publishedAt: "2026-10-15",
            is_popular: true,
            order: 4,
        },
        {
            id: 5,
            title: "Bedah Kebijakan: Strategi Ketahanan Pangan dan Stabilitas Harga Komoditas",
            imageUrl: "",
            mediaUrl: "https://www.youtube.com/watch?v=M7lc1UVf-VE",
            category: "YouTube",
            publishedAt: "2026-10-14",
            is_popular: false,
            order: 5,
        },
        {
            id: 6,
            title: "Briefing Cepat: Reformasi Perizinan Berusaha Berbasis Risiko di Daerah",
            imageUrl: "",
            mediaUrl: "https://www.instagram.com/indonesiastrategyforum/",
            category: "Instagram",
            publishedAt: "2026-10-12",
            is_popular: false,
            order: 6,
        },
        {
            id: 7,
            title: "Forum Strategis: Tata Kelola Mineral Kritis dan Hilirisasi Industri 2026",
            imageUrl: "",
            mediaUrl: "https://www.youtube.com/watch?v=aqz-KE-bpKQ",
            category: "YouTube",
            publishedAt: "2026-10-10",
            is_popular: false,
            order: 7,
        },
        {
            id: 8,
            title: "Catatan Hukum: Evaluasi Penerapan KUHP Nasional di Tahun Pertama",
            imageUrl: "https://images.unsplash.com/photo-1589829545856-d10d557cf95f?q=80&w=600&auto=format&fit=crop",
            mediaUrl:
                "https://www.tiktok.com/@indonesiastrategyforum/video/7200000000000000002",
            category: "TikTok",
            publishedAt: "2026-10-08",
            is_popular: false,
            order: 8,
        },
        {
            id: 9,
            title: "Analisis Fiskal: Arah Belanja Infrastruktur dan Pembiayaan Daerah 2026",
            imageUrl: "",
            mediaUrl: "https://www.youtube.com/watch?v=jNQXAC9IVRw",
            category: "YouTube",
            publishedAt: "2026-10-06",
            is_popular: false,
            order: 9,
        },
        {
            id: 10,
            title: "Sorotan Parlemen: Agenda Legislasi Prioritas dan Tata Kelola Energi",
            imageUrl: "https://images.unsplash.com/photo-1529107386315-e1a2ed48a620?q=80&w=600&auto=format&fit=crop",
            mediaUrl: "https://www.instagram.com/indonesiastrategyforum/",
            category: "Instagram",
            publishedAt: "2026-10-04",
            is_popular: false,
            order: 10,
        },
    ];
});

/**
 * Media Terbaru: diurutkan murni berdasarkan tanggal publish terbaru (descending).
 */
const mediaSorotan = computed(() => {
    return [...allMediaSorotan.value]
        .sort((a, b) => {
            const pubB = new Date(b.publishedAt || b.published_at || 0).getTime();
            const pubA = new Date(a.publishedAt || a.published_at || 0).getTime();
            if (pubB !== pubA) return pubB - pubA;
            const createdB = new Date(b.created_at || b.createdAt || 0).getTime();
            const createdA = new Date(a.created_at || a.createdAt || 0).getTime();
            if (createdB !== createdA) return createdB - createdA;
            return (Number(b.id) || 0) - (Number(a.id) || 0);
        })
        .slice(0, 10);
});

const mediaGroupedDesktop = computed(() => {
    const sorted = [...allMediaSorotan.value].sort((a, b) => {
        const pubB = new Date(b.publishedAt || b.published_at || 0).getTime();
        const pubA = new Date(a.publishedAt || a.published_at || 0).getTime();
        if (pubB !== pubA) return pubB - pubA;
        const createdB = new Date(b.created_at || b.createdAt || 0).getTime();
        const createdA = new Date(a.created_at || a.createdAt || 0).getTime();
        if (createdB !== createdA) return createdB - createdA;
        return (Number(b.id) || 0) - (Number(a.id) || 0);
    });

    const normalizePlatform = (cat) => {
        const raw = String(cat || "").trim().toLowerCase();
        if (raw.includes("instagram")) return "Instagram";
        if (raw.includes("tiktok")) return "TikTok";
        return "YouTube";
    };

    const order = ["YouTube", "Instagram", "TikTok"];
    return order
        .map((platform) => ({
            platform,
            isPortrait: platform === "Instagram" || platform === "TikTok",
            items: sorted.filter((it) => normalizePlatform(it.category) === platform).slice(0, 2),
        }))
        .filter((g) => g.items.length > 0);
});

function getMediaLink(item) {
    if (!item) return "#";
    if (item.to && String(item.to).startsWith("/media/")) return item.to;
    if (item.id) return `/media/${item.id}`;
    return item.to || item.url || item.link || "#";
}

function isVerticalMedia(category) {
    const cat = (category || "").toLowerCase();
    return (
        cat.includes("instagram") ||
        cat.includes("tiktok") ||
        cat.includes("reel") ||
        cat.includes("short")
    );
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
    const cat = (item?.category || "").toLowerCase();
    if (
        !isVerticalMedia(cat) &&
        (cat.includes("youtube") || raw.includes("youtube.com"))
    ) {
        return "https://i.ytimg.com/vi/aBxlmrCPjBA/hqdefault.jpg";
    }
    return "https://images.unsplash.com/photo-1589829545856-d10d557cf95f?q=80&w=600&auto=format&fit=crop";
}
const infografik = computed(() => data.value?.infografik || []);
const pekanIni = computed(() => data.value?.pekanIni || { items: [] });
const direktoriSosokItems = computed(() =>
    Array.isArray(pekanIni.value?.items) ? pekanIni.value.items : [],
);
const direktoriSosokSlides = computed(() => {
    const items = direktoriSosokItems.value;
    if (!items.length) return [];
    const slides = [];
    for (let i = 0; i < items.length; i += 4) {
        slides.push(items.slice(i, i + 4));
    }
    return slides;
});
const direktoriSlideIdx = ref(0);
const direktoriHovered = ref(false);
const activeDirektoriCards = computed(() => {
    if (!direktoriSosokSlides.value.length) return [];
    const idx = direktoriSlideIdx.value % direktoriSosokSlides.value.length;
    return direktoriSosokSlides.value[idx] || [];
});
function nextDirektoriSlide() {
    if (direktoriSosokSlides.value.length <= 1) return;
    direktoriSlideIdx.value =
        (direktoriSlideIdx.value + 1) % direktoriSosokSlides.value.length;
}
function prevDirektoriSlide() {
    if (direktoriSosokSlides.value.length <= 1) return;
    direktoriSlideIdx.value =
        (direktoriSlideIdx.value - 1 + direktoriSosokSlides.value.length) %
        direktoriSosokSlides.value.length;
}
let direktoriSwipeStartX = null;
function onDirektoriSwipeStart(x) {
    direktoriSwipeStartX = x;
}
function onDirektoriSwipeEnd(x) {
    if (direktoriSwipeStartX === null || direktoriSosokSlides.value.length <= 1) {
        direktoriSwipeStartX = null;
        return;
    }
    const diff = direktoriSwipeStartX - x;
    direktoriSwipeStartX = null;
    if (Math.abs(diff) < 36) return;
    if (diff > 0) nextDirektoriSlide();
    else prevDirektoriSlide();
}
watch(direktoriSosokSlides, () => {
    direktoriSlideIdx.value = 0;
});
let direktoriTimer = null;
onMounted(() => {
    updateViewportFlag();
    if (typeof window !== "undefined") {
        window.addEventListener("resize", updateViewportFlag, { passive: true });
    }
    const prefersReduced =
        typeof window !== "undefined" &&
        window.matchMedia?.("(prefers-reduced-motion: reduce)")?.matches;
    if (!prefersReduced) {
        direktoriTimer = window.setInterval(() => {
            if (!direktoriHovered.value && direktoriSosokSlides.value.length > 1) {
                nextDirektoriSlide();
            }
        }, 8000);
    }
});
onBeforeUnmount(() => {
    if (typeof window !== "undefined") {
        window.removeEventListener("resize", updateViewportFlag);
    }
    if (direktoriTimer) window.clearInterval(direktoriTimer);
});
const hotNews = computed(() => data.value?.hotNews || []);
const bannerSlides = computed(() =>
    data.value?.banners?.length ? data.value.banners : BERANDA_BANNER_DUMMY,
);
const insightList = computed(() => {
    if (Array.isArray(data.value?.charts)) {
        if (data.value.charts.length > 0) {
            return data.value.charts.slice(0, 3).map((c) => ({
                ...c,
                readMoreUrl: c.readMoreUrl || c.article?.to || "",
            }));
        }
        return [];
    }
    if (data.value?.chart && data.value.chart.data?.length) {
        return [
            {
                ...data.value.chart,
                readMoreUrl:
                    data.value.chart.readMoreUrl ||
                    data.value.chart.article?.to ||
                    "",
            },
        ];
    }
    return BERANDA_INSIGHT_DUMMY.slice(0, 3);
});
const linkClass =
    "focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-isf-red focus-visible:ring-offset-2";
// Inner padding of every module cell (Politico keeps text ~30px inside the rules).
const cellPad = "lg:px-4 xl:px-[30px]";
// Full-layer sections punya bingkai sendiri, jadi di mobile perlu padding kecil
// supaya isi tidak menempel ke garis bingkai. Desktop tetap sama dengan cellPad.
const sectionPad = "px-3 lg:px-4 xl:px-[30px]";

function isRedundantLabel(value, sectionAliases = []) {
    const text = String(value || "")
        .trim()
        .toLowerCase();
    if (!text) return true;
    return sectionAliases.some((alias) => alias.toLowerCase() === text);
}

function getMediaBadge(item) {
    const raw =
        item.badge ||
        item.category ||
        (isVerticalMedia(item.category) ? "TikTok" : "YouTube");
    return isRedundantLabel(raw, ["media sorotan", "popular", "latest"])
        ? ""
        : raw;
}

function showInfografikCategory(item) {
    return !isRedundantLabel(item?.category, [
        "infografik",
        "infografik terbaru",
    ]);
}
</script>

<template>
    <div>
        <BerandaSkeleton v-if="status === 'loading'" />
        <div
            v-else-if="status !== 'ready'"
            class="mx-auto max-w-3xl px-4 py-16"
        >
            <ErrorMessage
                message="Konten beranda gagal dimuat. Periksa koneksi Anda lalu coba lagi."
                retryable
                @retry="load"
            />
        </div>
        <template v-else>
            <div
                class="isf-mobile-gutter mx-auto w-full max-w-[1920px] px-4 pb-10 pt-0 sm:px-6 md:px-8 xl:px-12"
            >
                <!-- Sorotan (CMS topBar): Running text marquee -->
                <div
                    v-if="showTopBar && isContentVisible('running_text')"
                    data-testid="sorotan-line"
                    class="relative flex items-center border-b border-neutral-300 py-2.5 overflow-hidden group select-none"
                >
                    <div class="z-10 flex items-center bg-white pr-3 shrink-0">
                        <span
                            class="isf-label uppercase tracking-widest text-isf-red font-bold"
                        >
                            Sorotan
                        </span>
                        <span class="ml-3 h-3 w-px bg-black/[0.05]"></span>
                    </div>

                    <!-- Marquee Track -->
                    <div class="overflow-hidden flex-1 relative">
                        <div
                            class="isf-marquee-track flex whitespace-nowrap gap-10 font-ui text-[13.5px] font-medium text-neutral-900"
                            :style="{ animationDuration: marqueeDuration }"
                        >
                            <!-- Repeat items to form seamless scroll (Bisa diklik jika ada URL/link) -->
                            <component
                                :is="item.url || item.to ? IsfLink : 'div'"
                                v-for="(item, idx) in marqueeLoopItems"
                                :key="idx"
                                :to="item.url || item.to || undefined"
                                :class="[
                                    'flex items-center gap-2.5 shrink-0 whitespace-nowrap',
                                    item.url || item.to
                                        ? 'group/item hover:text-isf-red transition-colors cursor-pointer'
                                        : '',
                                ]"
                            >
                                <span class="text-neutral-400 select-none"
                                    >•</span
                                >
                                <span
                                    v-if="
                                        item.badge &&
                                        item.badge.toLowerCase() !== 'sorotan'
                                    "
                                    class="px-1.5 py-0.5 rounded text-[10px] uppercase font-bold bg-neutral-200 text-neutral-800 group-hover/item:bg-neutral-300 transition-colors"
                                >
                                    {{ item.badge }}
                                </span>
                                <span
                                    :class="[
                                        item.url || item.to
                                            ? 'group-hover/item:underline underline-offset-2'
                                            : '',
                                    ]"
                                    >{{ item.announcement }}</span
                                >
                                <span
                                    v-if="item.info"
                                    class="text-neutral-500 text-xs font-normal"
                                    >({{ item.info }})</span
                                >
                            </component>
                        </div>
                    </div>
                </div>

                <IsfBannerCarousel
                    v-if="isContentVisible('banner')"
                    :slides="bannerSlides"
                    :hot-news="hotNews"
                    :show-hot-news="isContentVisible('hot_news')"
                    label="Hero banner"
                    class="mt-2.5 lg:mt-4"
                />
                <div
                    v-else-if="isContentVisible('hot_news')"
                    class="mt-2.5 lg:mt-4 border border-neutral-300 bg-white overflow-hidden"
                >
                    <IsfHotNewsTicker :items="hotNews" />
                </div>

                <!-- 3-column ruled module (23 / 54 / 23) -->
                <div
                    v-if="showThreeColModule"
                    class="mt-4 lg:mt-6 lg:border lg:border-neutral-300"
                >
                    <div
                        :class="['grid grid-cols-1', threeColGridClass]"
                    >
                        <!-- CENTER: Top News hero -->
                        <article
                            v-if="showCenterCol"
                            aria-labelledby="hero-title"
                            :class="[
                                'isf-accent-top order-1 min-w-0 lg:order-2',
                                showLeftCol ? 'lg:border-l lg:border-neutral-300' : '',
                                showRightCol ? 'lg:border-r lg:border-neutral-300' : '',
                            ]"
                        >
                            <div :class="['isf-col-head isf-col-head--section', cellPad]">
                                <p class="isf-label isf-label--section">Top News</p>
                            </div>
                            <div
                                :class="[
                                    'pb-3 pt-2.5 lg:pb-5 lg:pt-4',
                                    cellPad,
                                ]"
                            >
                                <div
                                    class="relative block bg-transparent"
                                >
                                    <div
                                        class="relative p-0 text-left"
                                    >
                                        <div
                                            class="flex flex-wrap items-center justify-start gap-x-3 gap-y-1"
                                        >
                                            <CategoryLabel
                                                v-if="
                                                    !isRedundantLabel(
                                                        hero.category,
                                                        ['top news'],
                                                    )
                                                "
                                                :category="hero.category"
                                                class="!text-isf-red"
                                            /><time
                                                :datetime="hero.publishedAt"
                                                class="isf-byline isf-date !text-[#525252]"
                                                >{{
                                                    formatDate(hero.publishedAt)
                                                }}</time
                                            >
                                        </div>
                                        <h1
                                            id="hero-title"
                                            class="isf-headline font-headline mt-1 text-left text-[28px] !leading-none font-bold !text-[#0a0a0a] sm:text-[36px] lg:mt-1.5 lg:text-[48px] xl:text-[50px]"
                                        >
                                            <IsfLink
                                                v-if="hero.to"
                                                :to="hero.to"
                                                :class="[
                                                    linkClass,
                                                    'hover:text-isf-red',
                                                ]"
                                                >{{ hero.title }}</IsfLink
                                            ><template v-else>{{
                                                hero.title
                                            }}</template>
                                        </h1>
                                        <p
                                            class="mt-2 max-w-[40rem] text-left font-serif text-[13.5px] leading-[1.42] !text-neutral-600 line-clamp-3 sm:text-[15px] lg:mt-2.5 lg:line-clamp-none lg:leading-[1.45] lg:text-[16px] xl:text-[17px]"
                                        >
                                            {{ hero.summary }}
                                        </p>
                                        <div
                                            v-if="
                                                hero.author?.name ||
                                                (hero.relatedTokoh && hero.relatedTokoh.length)
                                            "
                                            class="isf-byline isf-byline--hero mt-2 text-left sm:mt-2.5 !text-[#525252] [&_strong]:!text-[#525252] lg:mt-2.5 flex flex-wrap items-center justify-between gap-x-2 gap-y-1"
                                        >
                                            <span
                                                v-if="hero.author?.name"
                                            >
                                                Oleh
                                                <strong>{{
                                                    hero.author.name
                                                }}</strong
                                                ><template
                                                    v-if="hero.author?.role"
                                                    >,
                                                    {{
                                                        hero.author.role
                                                    }}</template
                                                >
                                            </span>
                                            <div class="flex items-center gap-1.5 shrink-0 ml-auto">
                                                <SosokTerkaitLinks
                                                    :items="hero.relatedTokoh"
                                                    mode="icon"
                                                    class="lg:hidden"
                                                />
                                                <CardSaveLikeActions
                                                    item-type="artikel"
                                                    :item-id="hero.id"
                                                    :item-slug="hero.slug"
                                                    :item-to="hero.to"
                                                    size="xs"
                                                />
                                            </div>
                                        </div>
                                        <SosokTerkaitLinks
                                            :items="hero.relatedTokoh"
                                            variant="card"
                                            :max-items="3"
                                            class="hidden lg:flex mt-2.5"
                                        />
                                    </div>
                                    <IsfLink
                                        v-if="hero.to"
                                        :to="hero.to"
                                        class="group block mt-3 lg:mt-4 overflow-hidden"
                                    >
                                        <ImagePlaceholder
                                            :label="hero.infographicAlt"
                                            :src="hero.imageUrl || ''"
                                            aspect="photo"
                                        />
                                    </IsfLink>
                                    <ImagePlaceholder
                                        v-else
                                        :label="hero.infographicAlt"
                                        :src="hero.imageUrl || ''"
                                        aspect="photo"
                                        :hover-zoom="false"
                                        class="mt-3 lg:mt-4"
                                    />
                                </div>

                                <!-- 2 Top News Sekunder (2 kolom di bawah Top News utama: gambar, judul, penulis & tanggal publish) -->
                                <div
                                    v-if="topNewsSecondary.length > 0"
                                    class="mt-4 pt-4 border-t border-neutral-300 grid grid-cols-2 gap-4 lg:gap-5"
                                    data-testid="beranda-top-news-secondary"
                                >
                                    <article
                                        v-for="(item, idx) in topNewsSecondary"
                                        :key="item.slug || item.id || idx"
                                        class="isf-card-hover group min-w-0 flex flex-col border border-neutral-300 bg-white p-2.5 sm:p-3 overflow-hidden"
                                    >
                                        <IsfLink
                                            :to="item.to || '#'"
                                            :class="[linkClass, 'block flex-1 flex flex-col justify-between']"
                                        >
                                            <div>
                                                <div class="w-full overflow-hidden">
                                                    <ImagePlaceholder
                                                        :label="item.infographicAlt || item.title"
                                                        :src="item.imageUrl || ''"
                                                        aspect="photo"
                                                        bare
                                                        class="w-full transition-transform duration-300 group-hover:scale-[1.03]"
                                                    />
                                                </div>
                                                <h2
                                                    class="isf-headline mt-2.5 pb-0.5 text-[15px] sm:text-[18px] lg:text-[20px] font-bold leading-[1.24] text-[#0a0a0a] group-hover:text-isf-red transition-colors"
                                                >
                                                    {{ item.title }}
                                                </h2>
                                            </div>
                                            <div
                                                v-if="item.author?.name || item.publishedAt"
                                                class="isf-byline mt-2.5 flex flex-wrap items-center justify-between gap-x-2 gap-y-0.5 !text-[#525252]"
                                            >
                                                <span class="max-w-full truncate font-semibold text-neutral-700">
                                                    {{ item.author?.name || "Redaksi ISF" }}
                                                </span>
                                                <time
                                                    v-if="item.publishedAt"
                                                    :datetime="item.publishedAt"
                                                    class="isf-date shrink-0 !text-[#525252]"
                                                >
                                                    {{ formatDate(item.publishedAt) }}
                                                </time>
                                            </div>
                                        </IsfLink>
                                    </article>
                                </div>
                            </div>
                        </article>

                        <!-- RIGHT: Media Terbaru (tanpa tab Popular; Desktop dikelompokkan YouTube, Instagram, TikTok) -->
                        <div
                            v-if="showRightCol"
                            class="order-2 min-w-0 border-t border-neutral-300 lg:order-3 lg:border-t-0"
                        >
                            <div
                                :class="[
                                    'isf-col-head isf-col-head--section flex items-center justify-end lg:justify-start',
                                    cellPad,
                                ]"
                            >
                                <p class="isf-label isf-label--section">Media Terbaru</p>
                            </div>

                            <section
                                aria-labelledby="secondary-stories-title"
                                :class="cellPad"
                            >
                                <h2
                                    id="secondary-stories-title"
                                    class="sr-only"
                                >
                                    Media Terbaru
                                </h2>

                                <!-- Mobile view (< lg): AS IS baris list kompak -->
                                <ol class="space-y-2.5 lg:hidden">
                                    <li
                                        v-for="item in mediaSorotan"
                                        :key="item.id || item.title"
                                        class="isf-card-hover border border-neutral-300 bg-white overflow-hidden p-2.5"
                                    >
                                        <IsfLink
                                            :to="getMediaLink(item)"
                                            class="group flex items-start gap-3"
                                        >
                                            <div
                                                class="relative w-20 shrink-0 aspect-square overflow-hidden"
                                            >
                                                <ImagePlaceholder
                                                    :label="item.title"
                                                    :src="getMediaThumbnail(item)"
                                                    aspect="square"
                                                    bare
                                                />
                                                <span
                                                    v-if="item.duration"
                                                    class="pointer-events-none absolute bottom-1 right-1 rounded bg-black/85 px-1.5 font-ui text-[9px] font-semibold text-white"
                                                >
                                                    {{ item.duration }}
                                                </span>
                                            </div>
                                            <div class="min-w-0 flex-1 flex flex-col self-stretch">
                                                <span
                                                    v-if="getMediaBadge(item)"
                                                    class="isf-kicker isf-kicker--compact block leading-none text-isf-red mb-0.5"
                                                >
                                                    {{ getMediaBadge(item) }}
                                                </span>
                                                <h3
                                                    class="isf-headline line-clamp-3 text-[17px] leading-[1.18] transition-colors group-hover:text-isf-red"
                                                >
                                                    {{ item.title }}
                                                </h3>
                                                <time
                                                    v-if="item.publishedAt || item.published_at"
                                                    :datetime="item.publishedAt || item.published_at"
                                                    class="isf-byline isf-date mt-auto pt-2.5 block text-neutral-500"
                                                >
                                                    {{ formatDate(item.publishedAt || item.published_at) }}
                                                </time>
                                            </div>
                                        </IsfLink>
                                    </li>
                                </ol>

                                <!-- Desktop view (lg+): Dikelompokkan YOUTUBE -> INSTAGRAM -> TIKTOK -->
                                <div v-if="mediaGroupedDesktop.length" class="hidden lg:block space-y-5 py-3">
                                    <div
                                        v-for="group in mediaGroupedDesktop"
                                        :key="group.platform"
                                        class="space-y-3"
                                    >
                                        <p class="isf-kicker isf-kicker--compact uppercase tracking-wider text-isf-red font-bold leading-none">
                                            {{ group.platform }}
                                        </p>

                                        <ol class="space-y-3">
                                            <li
                                                v-for="item in group.items"
                                                :key="item.id || item.title"
                                                class="isf-card-hover border border-neutral-300 bg-white overflow-hidden p-2.5 sm:p-3"
                                            >
                                                <!-- YouTube: Thumbnail 16:9 atas + Judul + Penulis & Tanggal sejajar di bawah tanpa border atas -->
                                                <IsfLink
                                                    v-if="!group.isPortrait"
                                                    :to="getMediaLink(item)"
                                                    class="group block"
                                                >
                                                    <div class="relative aspect-video w-full overflow-hidden bg-neutral-900">
                                                        <ImagePlaceholder
                                                            :label="item.title"
                                                            :src="getMediaThumbnail(item)"
                                                            aspect="video"
                                                            fill
                                                            bare
                                                            class="absolute inset-0 w-full h-full"
                                                        />
                                                        <span
                                                            v-if="item.duration"
                                                            class="pointer-events-none absolute bottom-1.5 right-1.5 rounded bg-black/85 px-1.5 py-0.5 font-ui text-[9px] font-semibold text-white"
                                                        >
                                                            {{ item.duration }}
                                                        </span>
                                                    </div>
                                                    <h3 class="isf-headline mt-2.5 text-[17px] leading-[1.18] xl:text-[19px] transition-colors group-hover:text-isf-red line-clamp-2">
                                                        {{ item.title }}
                                                    </h3>
                                                    <div class="isf-byline mt-2.5 flex flex-wrap items-center justify-between gap-x-2 gap-y-0.5 text-neutral-500">
                                                        <span class="max-w-full truncate font-semibold text-neutral-700">
                                                            {{ item.author || "Tim Redaksi ISF" }}
                                                        </span>
                                                        <time
                                                            v-if="item.publishedAt || item.published_at"
                                                            :datetime="item.publishedAt || item.published_at"
                                                            class="isf-date shrink-0"
                                                        >
                                                            {{ formatDate(item.publishedAt || item.published_at) }}
                                                        </time>
                                                    </div>
                                                </IsfLink>

                                                <!-- Instagram & TikTok: Thumbnail Potret 9:16 lebih kecil + Judul 5 baris, Label warna platform, Penulis & Tanggal paling bawah tanpa border atas -->
                                                <IsfLink
                                                    v-else
                                                    :to="getMediaLink(item)"
                                                    class="group flex items-start gap-3"
                                                >
                                                    <div class="relative w-14 xl:w-16 aspect-[9/16] shrink-0 overflow-hidden bg-neutral-950">
                                                        <ImagePlaceholder
                                                            :label="item.title"
                                                            :src="getMediaThumbnail(item)"
                                                            aspect="reel"
                                                            fit="contain"
                                                            :hover-zoom="false"
                                                            fill
                                                            bare
                                                            class="absolute inset-0 w-full h-full"
                                                        />
                                                        <span
                                                            v-if="item.duration"
                                                            class="pointer-events-none absolute bottom-1 right-1 rounded bg-black/85 px-1 font-ui text-[9px] font-semibold text-white"
                                                        >
                                                            {{ item.duration }}
                                                        </span>
                                                    </div>
                                                    <div class="min-w-0 flex-1 flex flex-col justify-between self-stretch">
                                                        <div>
                                                            <span
                                                                v-if="item.label"
                                                                class="isf-kicker isf-kicker--compact block leading-none text-isf-red mb-0.5"
                                                            >
                                                                {{ item.label }}
                                                            </span>
                                                            <h3 class="isf-headline line-clamp-5 text-[16px] leading-[1.2] xl:text-[17px] transition-colors group-hover:text-isf-red">
                                                                {{ item.title }}
                                                            </h3>
                                                        </div>
                                                        <div class="mt-auto pt-2.5 sm:pt-3 flex flex-wrap items-center justify-between gap-x-2 gap-y-0.5 text-neutral-500">
                                                            <span class="isf-byline max-w-full truncate font-semibold text-neutral-700">
                                                                {{ item.author || "Tim Redaksi ISF" }}
                                                            </span>
                                                            <time
                                                                v-if="item.publishedAt || item.published_at"
                                                                :datetime="item.publishedAt || item.published_at"
                                                                class="isf-byline isf-date shrink-0 text-neutral-500"
                                                            >
                                                                {{ formatDate(item.publishedAt || item.published_at) }}
                                                            </time>
                                                        </div>
                                                    </div>
                                                </IsfLink>
                                            </li>
                                        </ol>
                                    </div>
                                </div>

                                <p
                                    v-if="mediaSorotan.length === 0"
                                    class="py-4 text-sm text-neutral-600"
                                >
                                    Belum ada media terbaru.
                                </p>
                            </section>
                        </div>

                        <!-- LEFT: ISF Insight widget + Slot Iklan Spanduk Banner -->
                        <aside
                            v-if="showLeftCol"
                            aria-labelledby="insight-title"
                            class="order-3 min-w-0 border-t border-neutral-300 lg:order-1 lg:border-t-0"
                        >
                            <IsfInsightSlider
                                v-if="isContentVisible('isf_insight') && insightList.length > 0"
                                :insights="insightList"
                                :cell-pad="cellPad"
                                :hide-description="true"
                                :show-more-button="true"
                            />
                            <!-- Top Rank Artikel 1 s/d 3 of the Week di bawah ISF Insight -->
                            <IsfTopRankCarousel
                                v-if="isContentVisible('top_rank')"
                                :items="topRankList"
                                :cell-pad="cellPad"
                            />
                            <!-- Slot Iklan Spanduk Sponsor -->
                            <IsfAdBanner
                                v-if="isContentVisible('iklan')"
                                :ad="adBanner || {}"
                                :cell-pad="cellPad"
                                @ad-click="trackAdClick(adBanner?.id)"
                            />
                        </aside>
                    </div>
                </div>

                <!-- Below the fold: Infografik Terbaru (4-up ruled row), dengan bingkai sendiri
                     seperti full-layer sections supaya border-nya terpisah dari modul di atas. -->
                <section
                    v-if="isContentVisible('infografik')"
                    aria-labelledby="infografik-terbaru"
                    class="isf-full-layer-section isf-full-layer-section--cream isf-full-layer-section--accent mt-5 lg:mt-12"
                >
                    <SectionHeading
                        id="infografik-terbaru"
                        title="Infografik Terbaru"
                        size="lg"
                        :class="sectionPad"
                        ><template #action
                            ><IsfLink
                                to="/infografik"
                                :class="[
                                    linkClass,
                                    'font-ui text-[12px] font-bold uppercase tracking-[0.12em] text-isf-red hover:text-isf-red-dark',
                                ]"
                                >Lihat semua</IsfLink
                            ></template
                        ></SectionHeading
                    >
                    <!-- Mobile: layout list dengan gambar persegi di kiri, kategori/judul/tanggal di kanan -->
                    <div
                        v-if="infografik.length"
                        class="divide-y divide-neutral-300 lg:hidden"
                    >
                        <IsfLink
                            v-for="item in infografik"
                            :key="`mob-${item.title}`"
                            :to="item.to || '#'"
                            :class="[
                                linkClass,
                                'isf-card-hover group flex items-start gap-3 px-3 py-2.5 sm:px-6',
                            ]"
                        >
                            <div
                                class="w-20 shrink-0 aspect-square overflow-hidden"
                            >
                                <ImagePlaceholder
                                    :label="item.alt"
                                    :src="item.thumbnailUrl || item.imageUrl || ''"
                                    aspect="square"
                                    bare
                                />
                            </div>
                            <div class="min-w-0 flex-1 flex flex-col">
                                <CategoryLabel
                                    v-if="showInfografikCategory(item)"
                                    :category="item.category"
                                    class="isf-kicker--compact block leading-none"
                                />
                                <h3
                                    :class="[
                                        'isf-headline line-clamp-3 text-[17px] leading-[1.18] group-hover:text-isf-red',
                                        showInfografikCategory(item)
                                            ? 'mt-0.5'
                                            : '',
                                    ]"
                                >
                                    {{ item.title }}
                                </h3>
                                <time
                                    v-if="item.publishedAt"
                                    :datetime="item.publishedAt"
                                    class="isf-byline isf-date mt-2.5 block text-neutral-500"
                                >
                                    {{ formatDate(item.publishedAt) }}
                                </time>
                            </div>
                        </IsfLink>
                    </div>
                    <!-- Desktop Baris 1: 2 kartu utama, teks di atas gambar (tanggal di bawah judul/deskripsi) -->
                    <div
                        :class="[
                            'hidden lg:grid lg:grid-cols-2 lg:gap-5 lg:pt-5',
                            sectionPad,
                        ]"
                    >
                        <IsfLink
                            v-for="item in infografik.slice(0, 2)"
                            :key="item.title"
                            :to="item.to || '#'"
                            :class="[
                                linkClass,
                                'isf-card-hover group relative block min-w-0 overflow-hidden bg-isf-navy pr-0',
                            ]"
                            ><ImagePlaceholder
                                :label="item.alt"
                                :src="item.thumbnailUrl || item.imageUrl || ''"
                                aspect="news"
                                bare
                                class="transition-transform duration-500 group-hover:scale-[1.03]"
                            />
                            <div
                                class="pointer-events-none absolute inset-0 flex flex-col justify-end bg-gradient-to-t from-black/85 via-black/35 to-transparent p-5"
                            >
                                <CategoryLabel
                                    v-if="showInfografikCategory(item)"
                                    :category="item.category"
                                    class="block leading-none !text-[#f87171]"
                                />
                                <h3
                                    :class="[
                                        'isf-headline font-zilla-slab text-[26px] leading-[1.1] !text-white xl:text-[30px]',
                                        showInfografikCategory(item)
                                            ? 'mt-1'
                                            : '',
                                    ]"
                                >
                                    {{ item.title }}
                                </h3>
                                <time
                                    v-if="item.publishedAt"
                                    :datetime="item.publishedAt"
                                    class="isf-byline isf-date mt-2.5 block !text-neutral-200"
                                >
                                    {{ formatDate(item.publishedAt) }}
                                </time>
                            </div></IsfLink
                        >
                    </div>
                    <!-- Desktop Baris 2: kartu kecil, gambar di atas, teks di bawah (tanggal di bawah judul/deskripsi) -->
                    <div
                        v-if="infografik.length > 2"
                        :class="[
                            'hidden lg:grid lg:grid-cols-4 lg:gap-5 lg:py-4',
                            sectionPad,
                        ]"
                    >
                        <IsfLink
                            v-for="item in infografik.slice(2, 6)"
                            :key="item.title"
                            :to="item.to || '#'"
                            :class="[
                                linkClass,
                                'isf-card-hover group flex min-w-0 flex-col overflow-hidden bg-white',
                            ]"
                            ><ImagePlaceholder
                                :label="item.alt"
                                :src="item.thumbnailUrl || item.imageUrl || ''"
                                aspect="photo"
                                bare
                            />
                            <div class="px-3.5 pt-2.5 pb-3.5">
                                <CategoryLabel
                                    v-if="showInfografikCategory(item)"
                                    :category="item.category"
                                    class="block leading-none"
                                />
                                <h3
                                    :class="[
                                        'isf-headline text-[17px] leading-[1.16] group-hover:text-isf-red xl:text-[19px]',
                                        showInfografikCategory(item)
                                            ? 'mt-1.5'
                                            : '',
                                    ]"
                                >
                                    {{ item.title }}
                                </h3>
                                <time
                                    v-if="item.publishedAt"
                                    :datetime="item.publishedAt"
                                    class="isf-byline isf-date mt-2.5 block text-neutral-500"
                                >
                                    {{ formatDate(item.publishedAt) }}
                                </time>
                            </div></IsfLink
                        >
                    </div>
                    <div
                        v-else-if="infografik.length"
                        class="hidden lg:block lg:pb-5"
                    ></div>
                    <p
                        v-if="infografik.length === 0"
                        :class="['py-4 text-sm text-neutral-600', sectionPad]"
                    >
                        Belum ada infografik.
                    </p>
                </section>

                <!-- Below the fold: Full-Layer Sections (Politik, Hukum, Kebijakan, Video) ala EU Reporter.
                     Dirender di luar bingkai modul di atas supaya border tiap section benar-benar terpisah. -->
                <IsfFullLayerSections
                    class="mt-5 lg:mt-12"
                    :sections="sections"
                    :media-sorotan="allMediaSorotan"
                    :visibility="contentVisibility"
                    :cell-pad="sectionPad"
                    :link-class="linkClass"
                />

                <!-- Below the fold: Direktori Sosok (4 1:1 card carousel acak per kategori, swipe tanpa arrow) -->
                <div
                    v-if="
                        isContentVisible('pekan_ini') &&
                        direktoriSosokItems.length
                    "
                    class="isf-full-layer-section isf-full-layer-section--cream isf-full-layer-section--accent mt-5 lg:mt-12"
                >
                    <section
                        aria-labelledby="pekan-ini"
                        data-testid="direktori-sosok-section"
                        @mouseenter="direktoriHovered = true"
                        @mouseleave="direktoriHovered = false"
                    >
                        <SectionHeading
                            id="pekan-ini"
                            title="Direktori Sosok"
                            size="lg"
                            class="px-3 md:px-4 xl:px-[30px]"
                        >
                            <template #action>
                                <IsfLink
                                    to="/sosok"
                                    class="font-ui text-[12px] font-bold uppercase tracking-[0.12em] text-isf-red hover:text-isf-red-dark whitespace-nowrap"
                                >
                                    Lihat semua
                                </IsfLink>
                            </template>
                        </SectionHeading>

                        <div class="relative px-3 pb-4 pt-3 md:px-4 md:pb-5 xl:px-[30px]">
                            <div
                                class="relative overflow-hidden w-full group/direktori select-none touch-pan-y"
                                @touchstart.passive="onDirektoriSwipeStart($event.changedTouches[0].clientX)"
                                @touchend.passive="onDirektoriSwipeEnd($event.changedTouches[0].clientX)"
                                @pointerdown="($event.pointerType === 'mouse') && onDirektoriSwipeStart($event.clientX)"
                                @pointerup="($event.pointerType === 'mouse') && onDirektoriSwipeEnd($event.clientX)"
                            >
                                <div
                                    data-testid="direktori-sosok-slider-track"
                                    class="flex w-full will-change-transform"
                                    :style="{
                                        transform: `translateX(-${direktoriSlideIdx * 100}%)`,
                                        transition: 'transform 450ms cubic-bezier(0.25, 1, 0.5, 1)',
                                    }"
                                >
                                    <div
                                        v-for="(slide, sIdx) in direktoriSosokSlides"
                                        :key="sIdx"
                                        class="w-full min-w-full flex-shrink-0 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4 lg:gap-5"
                                    >
                                        <IsfLink
                                            v-for="(item, idx) in slide"
                                            :key="item.slug || item.to || `${sIdx}-${idx}`"
                                            :to="item.to"
                                            :class="[
                                                linkClass,
                                                'isf-card-hover group bg-white border border-neutral-200/80 p-2.5 sm:p-3 flex items-start gap-3 h-full',
                                            ]"
                                        >
                                            <!-- Kiri: Badge Merah di atas Foto 1:1 -->
                                            <div class="w-24 sm:w-[104px] shrink-0 flex flex-col">
                                                <span
                                                    v-if="item.categoryLabel"
                                                    class="w-full px-1.5 py-1 rounded-none bg-isf-red text-white font-ui text-[9.5px] font-bold tracking-wide leading-none text-center truncate"
                                                >
                                                    {{ item.categoryLabel }}
                                                </span>
                                                <div class="relative aspect-square w-full overflow-hidden bg-neutral-100 shrink-0">
                                                    <img
                                                        v-if="item.photo_url || item.imageUrl"
                                                        :src="item.photo_url || item.imageUrl"
                                                        :alt="item.photo_alt || item.title"
                                                        :style="{ objectPosition: tokohFocalPosition(item) }"
                                                        class="w-full h-full object-cover transition-transform duration-500 group-hover:scale-105"
                                                        loading="lazy"
                                                    />
                                                    <div
                                                        v-else
                                                        class="w-full h-full flex items-center justify-center text-neutral-400"
                                                    >
                                                        <IconUser class="w-12 h-12 opacity-40" />
                                                    </div>
                                                </div>
                                            </div>

                                            <!-- Kanan: Nama Tokoh & Jabatan -->
                                            <div class="min-w-0 flex-1 flex flex-col justify-start pt-0.5">
                                                <h3 class="isf-headline text-[15px] sm:text-[17px] leading-[1.2] text-neutral-950 group-hover:text-isf-red transition-colors line-clamp-3">
                                                    {{ item.name || item.title }}
                                                </h3>
                                                <p
                                                    v-if="item.position"
                                                    class="mt-1.5 font-ui text-[11px] sm:text-xs leading-snug text-neutral-600 line-clamp-2"
                                                >
                                                    {{ item.position }}
                                                </p>
                                            </div>
                                        </IsfLink>
                                    </div>
                                </div>

                                <button
                                    v-if="direktoriSosokSlides.length > 1"
                                    type="button"
                                    data-testid="direktori-sosok-prev-btn"
                                    aria-label="Slide Direktori Sosok sebelumnya"
                                    class="hidden sm:flex absolute left-1 md:left-2 top-1/2 -translate-y-1/2 z-20 items-center justify-center p-1.5 text-neutral-800 hover:text-isf-red hover:scale-115 active:scale-95 transition-all duration-200 cursor-pointer select-none bg-transparent border-0"
                                    style="background: transparent !important; background-color: transparent !important; border: none !important; outline: none !important;"
                                    @pointerdown.stop
                                    @click.stop="prevDirektoriSlide"
                                >
                                    <svg
                                        class="w-7 h-7 md:w-8 md:h-8 transition-all duration-200 drop-shadow-[0_1px_4px_rgba(255,255,255,0.95)]"
                                        viewBox="0 0 24 24"
                                        fill="none"
                                        stroke="currentColor"
                                        stroke-width="3"
                                        stroke-linecap="round"
                                        stroke-linejoin="round"
                                        aria-hidden="true"
                                    >
                                        <path d="m15 18-6-6 6-6" />
                                    </svg>
                                </button>
                                <button
                                    v-if="direktoriSosokSlides.length > 1"
                                    type="button"
                                    data-testid="direktori-sosok-next-btn"
                                    aria-label="Slide Direktori Sosok berikutnya"
                                    class="hidden sm:flex absolute right-1 md:right-2 top-1/2 -translate-y-1/2 z-20 items-center justify-center p-1.5 text-neutral-800 hover:text-isf-red hover:scale-115 active:scale-95 transition-all duration-200 cursor-pointer select-none bg-transparent border-0"
                                    style="background: transparent !important; background-color: transparent !important; border: none !important; outline: none !important;"
                                    @pointerdown.stop
                                    @click.stop="nextDirektoriSlide"
                                >
                                    <svg
                                        class="w-7 h-7 md:w-8 md:h-8 transition-all duration-200 drop-shadow-[0_1px_4px_rgba(255,255,255,0.95)]"
                                        viewBox="0 0 24 24"
                                        fill="none"
                                        stroke="currentColor"
                                        stroke-width="3"
                                        stroke-linecap="round"
                                        stroke-linejoin="round"
                                        aria-hidden="true"
                                    >
                                        <path d="m9 18 6-6-6-6" />
                                    </svg>
                                </button>
                            </div>

                            <div
                                v-if="direktoriSosokSlides.length > 1"
                                class="mt-3.5 flex items-center justify-center gap-1.5"
                            >
                                <button
                                    v-for="(_, sIdx) in direktoriSosokSlides"
                                    :key="sIdx"
                                    type="button"
                                    :aria-label="`Halaman Direktori Sosok ${sIdx + 1}`"
                                    :class="[
                                        'h-1.5 rounded-full transition-all cursor-pointer',
                                        sIdx === direktoriSlideIdx
                                            ? 'w-5 bg-isf-red'
                                            : 'w-1.5 bg-neutral-300 hover:bg-neutral-400',
                                    ]"
                                    @click="direktoriSlideIdx = sIdx"
                                />
                            </div>
                        </div>
                    </section>
                </div>
            </div>
        </template>

        <!-- Iklan popup berulang: urut CMS, muncul ulang sesuai "Jeda Waktu Muncul Kembali" (useIsfPopupQueue) -->
        <IsfAdPopupModal
            v-if="isContentVisible('iklan') && currentPopup"
            :key="currentPopup.id"
            :ad="currentPopup"
            controlled
            @close="onPopupClose"
            @ad-click="trackAdClick(currentPopup.id)"
        />
    </div>
</template>
