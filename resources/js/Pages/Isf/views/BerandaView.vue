<script setup>
/** Public front page driven by GET /api/isf/beranda (Politico-style 3-column module). */
import { computed, onMounted, ref, watch } from "vue";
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
import { useUrlTab } from "@/Composables/useUrlTab";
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
    return `${Math.max(10, Math.round(totalChars * 0.1))}s`;
});
const hero = computed(() => data.value?.hero);
const topNewsSecondary = computed(() => (data.value?.topNews || []).slice(1, 3));
const chart = computed(() => data.value?.chart);
const terkini = computed(() => data.value?.terkini || []);
const sections = computed(() => data.value?.sections || {});
const latestNews = computed(() => terkini.value.slice(0, 3));
const topRankList = computed(() => data.value?.topRank || []);
const activeMediaTab = useUrlTab("popular", ["popular", "latest"], {
    param: "media_tab",
    route,
    router,
});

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
 * Membatasi tampilan hanya pada 2 kartu:
 * 1. Horizontal: Video / thumbnail YouTube terbaru
 * 2. Vertikal: Video / thumbnail TikTok terbaru
 * Terhubung dengan tab POPULAR (default, 2 kartu besar) & LATEST (daftar kecil, maks. 10).
 */
const mediaSorotan = computed(() => {
    const list = [...allMediaSorotan.value];

    if (activeMediaTab.value === "popular") {
        const selectedPopular = list.filter((it) => Boolean(it.is_popular));
        if (selectedPopular.length > 0) {
            return [...selectedPopular]
                .sort((a, b) => {
                    const popDiff = (Number(a.popular_order) || 999) - (Number(b.popular_order) || 999);
                    if (popDiff !== 0) return popDiff;
                    return (Number(a.order) || 0) - (Number(b.order) || 0);
                })
                .slice(0, 2);
        }

        const popYouTube = list.find((it) => !isVerticalMedia(it.category));
        const popTikTok = list.find((it) => isVerticalMedia(it.category));

        const cards = [];
        if (popYouTube) cards.push(popYouTube);
        if (popTikTok) cards.push(popTikTok);

        if (cards.length < 2) {
            for (const it of list) {
                if (!cards.some((c) => c.id === it.id)) {
                    cards.push(it);
                    if (cards.length === 2) break;
                }
            }
        }
        return cards.slice(0, 2);
    }

    // LATEST: prioritaskan sorotan yang dipilih di CMS (show_in_latest), maksimal 10 item.
    const selectedLatest = list.filter((it) => Boolean(it.show_in_latest));
    const latestSource = selectedLatest.length > 0 ? selectedLatest : list;

    return [...latestSource]
        .sort((a, b) => {
            if (selectedLatest.length > 0) {
                const latestDiff = (Number(a.latest_order) || 999) - (Number(b.latest_order) || 999);
                if (latestDiff !== 0) return latestDiff;
                const orderDiff = (Number(a.order) || 0) - (Number(b.order) || 0);
                if (orderDiff !== 0) return orderDiff;
            }
            const timeB = new Date(
                b.created_at || b.createdAt || b.publishedAt || b.published_at || 0,
            ).getTime();
            const timeA = new Date(
                a.created_at || a.createdAt || a.publishedAt || a.published_at || 0,
            ).getTime();
            if (timeB !== timeA) return timeB - timeA;
            return (Number(b.id) || 0) - (Number(a.id) || 0);
        })
        .slice(0, 10);
});

function getMediaLink(item) {
    if (!item) return "#";
    return (
        item.url ||
        item.link ||
        item.to ||
        (item.id ? `/media/${item.id}` : "#")
    );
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
                                            class="isf-byline isf-byline--hero mt-1.5 text-left sm:mt-2 !text-[#525252] [&_strong]:!text-[#525252] lg:mt-2 flex items-center justify-between gap-2"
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

                                <!-- 2 Top News Sekunder (2 kolom di bawah Top News utama: hanya gambar, judul & tanggal publish) -->
                                <div
                                    v-if="topNewsSecondary.length > 0"
                                    class="mt-4 pt-4 border-t border-neutral-300 grid grid-cols-2 gap-3 sm:gap-4"
                                    data-testid="beranda-top-news-secondary"
                                >
                                    <article
                                        v-for="(item, idx) in topNewsSecondary"
                                        :key="item.slug || item.id || idx"
                                        class="isf-card-hover group min-w-0 flex flex-col p-2 -m-2"
                                    >
                                        <IsfLink
                                            :to="item.to || '#'"
                                            :class="[linkClass, 'block']"
                                        >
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
                                                class="isf-headline mt-2 text-[15px] sm:text-[18px] lg:text-[20px] font-bold leading-snug text-[#0a0a0a] group-hover:text-isf-red transition-colors line-clamp-3"
                                            >
                                                {{ item.title }}
                                            </h2>
                                            <div
                                                v-if="item.author?.name || item.publishedAt"
                                                class="isf-byline mt-1 flex items-center justify-between gap-2 !text-[#525252]"
                                            >
                                                <span class="min-w-0 truncate font-semibold text-neutral-700">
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

                        <!-- RIGHT: Media Sorotan (YouTube Horizontal & TikTok Vertikal dengan Tab LATEST & POPULAR) -->
                        <div
                            v-if="showRightCol"
                            class="order-2 min-w-0 border-t border-neutral-300 lg:order-3 lg:border-t-0"
                        >
                            <!-- Tab Navigation: POPULAR & LATEST (mobile kanan untuk kemudahan jangkauan tangan, desktop kiri) -->
                            <div
                                :class="[
                                    'isf-col-head flex items-center justify-end lg:justify-start gap-4',
                                    cellPad,
                                ]"
                            >
                                <button
                                    type="button"
                                    @click="activeMediaTab = 'popular'"
                                    :class="[
                                        'cursor-pointer py-2 lg:py-2.5 text-xs sm:text-[13px] font-bold uppercase tracking-wider transition-colors border-b-2 -mb-[1px]',
                                        activeMediaTab === 'popular'
                                            ? 'border-isf-red text-neutral-900'
                                            : 'border-transparent text-neutral-500 hover:text-neutral-800',
                                    ]"
                                >
                                    Popular
                                </button>
                                <button
                                    type="button"
                                    @click="activeMediaTab = 'latest'"
                                    :class="[
                                        'cursor-pointer py-2 lg:py-2.5 text-xs sm:text-[13px] font-bold uppercase tracking-wider transition-colors border-b-2 -mb-[1px]',
                                        activeMediaTab === 'latest'
                                            ? 'border-isf-red text-neutral-900'
                                            : 'border-transparent text-neutral-500 hover:text-neutral-800',
                                    ]"
                                >
                                    Latest
                                </button>
                            </div>

                            <section
                                aria-labelledby="secondary-stories-title"
                                :class="cellPad"
                            >
                                <h2
                                    id="secondary-stories-title"
                                    class="sr-only"
                                >
                                    Media Sorotan
                                </h2>
                                <ol class="divide-y divide-neutral-300">
                                    <li
                                        v-for="item in mediaSorotan"
                                        :key="item.id || item.title"
                                        :class="
                                            activeMediaTab === 'latest'
                                                ? 'isf-card-hover py-2 px-2 -mx-2 first:pt-1.5 last:pb-1.5 lg:py-3'
                                                : 'isf-card-hover py-2 px-2 -mx-2 first:pt-1.5 last:pb-1.5 lg:py-3.5'
                                        "
                                    >
                                        <!-- LATEST & mobile POPULAR: baris list kompak dengan thumbnail kotak -->
                                        <IsfLink
                                            :to="getMediaLink(item)"
                                            :class="[
                                                'group flex items-start gap-3',
                                                activeMediaTab === 'latest'
                                                    ? ''
                                                    : 'lg:hidden',
                                            ]"
                                        >
                                            <div
                                                class="relative w-20 shrink-0 aspect-square overflow-hidden lg:w-20 xl:w-24"
                                            >
                                                <ImagePlaceholder
                                                    :label="item.title"
                                                    :src="
                                                        getMediaThumbnail(item)
                                                    "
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
                                            <div class="min-w-0 flex-1 flex flex-col">
                                                <span
                                                    v-if="getMediaBadge(item)"
                                                    class="isf-kicker isf-kicker--compact block leading-none text-isf-red"
                                                >
                                                    {{ getMediaBadge(item) }}
                                                </span>
                                                <h3
                                                    :class="[
                                                        'isf-headline line-clamp-3 text-[17px] leading-[1.18] transition-colors group-hover:text-isf-red lg:text-[18px]',
                                                        getMediaBadge(item)
                                                            ? 'mt-0.5'
                                                            : '',
                                                    ]"
                                                >
                                                    {{ item.title }}
                                                </h3>
                                                <time
                                                    v-if="
                                                        item.publishedAt ||
                                                        item.published_at
                                                    "
                                                    :datetime="
                                                        item.publishedAt ||
                                                        item.published_at
                                                    "
                                                    class="isf-byline isf-date mt-0.5 block text-neutral-500"
                                                >
                                                    {{
                                                        formatDate(
                                                            item.publishedAt ||
                                                                item.published_at,
                                                        )
                                                    }}
                                                </time>
                                            </div>
                                        </IsfLink>
                                        <!-- Desktop POPULAR: Thumbnail besar horizontal/vertikal -->
                                        <div
                                            v-if="activeMediaTab !== 'latest'"
                                            class="hidden lg:block"
                                        >
                                            <IsfLink
                                                :to="getMediaLink(item)"
                                                :class="[
                                                    // Vertikal & horizontal sama lebar (lebar kolom); vertikal tetap 9:16 agar thumbnail tampil utuh.
                                                    'group relative block w-full overflow-hidden',
                                                ]"
                                            >
                                                <ImagePlaceholder
                                                    :label="item.title"
                                                    :src="
                                                        getMediaThumbnail(item)
                                                    "
                                                    :aspect="
                                                        isVerticalMedia(
                                                            item.category,
                                                        )
                                                            ? 'reel'
                                                            : 'video'
                                                    "
                                                    bare
                                                />

                                                <!-- Platform Category Badge -->
                                                <span
                                                    v-if="getMediaBadge(item)"
                                                    class="absolute bottom-2 left-2 rounded bg-black/75 px-1.5 py-0.5 text-[10px] font-bold uppercase tracking-wider text-white backdrop-blur-xs select-none pointer-events-none"
                                                >
                                                    {{ getMediaBadge(item) }}
                                                </span>
                                            </IsfLink>

                                            <div class="mt-2">
                                                <h3
                                                    class="isf-headline text-[17px] leading-[1.16] xl:text-[19px]"
                                                >
                                                    <IsfLink
                                                        :to="getMediaLink(item)"
                                                        class="hover:text-isf-red transition-colors"
                                                    >
                                                        {{ item.title }}
                                                    </IsfLink>
                                                </h3>
                                                <time
                                                    v-if="
                                                        item.publishedAt ||
                                                        item.published_at
                                                    "
                                                    :datetime="
                                                        item.publishedAt ||
                                                        item.published_at
                                                    "
                                                    class="isf-byline isf-date mt-1 block text-neutral-500"
                                                >
                                                    {{
                                                        formatDate(
                                                            item.publishedAt ||
                                                                item.published_at,
                                                        )
                                                    }}
                                                </time>
                                            </div>
                                        </div>
                                    </li>
                                </ol>
                                <p
                                    v-if="mediaSorotan.length === 0"
                                    class="py-4 text-sm text-neutral-600"
                                >
                                    Belum ada media sorotan.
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
                                    class="isf-byline isf-date mt-0.5 block text-neutral-500"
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
                                    class="isf-byline isf-date mt-1.5 block !text-neutral-200"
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
                                    class="isf-byline isf-date mt-1.5 block text-neutral-500"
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
                    :media-sorotan="mediaSorotan"
                    :visibility="contentVisibility"
                    :cell-pad="sectionPad"
                    :link-class="linkClass"
                />

                <!-- Below the fold: Pekan Ini (2-up ruled row), dengan bingkai sendiri -->
                <div
                    v-if="isContentVisible('pekan_ini') && pekanIni.items.length"
                    class="isf-full-layer-section isf-full-layer-section--cream isf-full-layer-section--accent mt-5 lg:mt-12"
                >
                    <section aria-labelledby="pekan-ini">
                        <SectionHeading
                            id="pekan-ini"
                            title="Pekan Ini"
                            size="lg"
                            class="px-3 md:px-4 xl:px-[30px]"
                            ><template
                                v-if="pekanIni.dateStart && pekanIni.dateEnd"
                                #eyebrow
                                ><time :datetime="pekanIni.dateStart">{{
                                    formatDate(pekanIni.dateStart)
                                }}</time>
                                –
                                <time :datetime="pekanIni.dateEnd">{{
                                    formatDate(pekanIni.dateEnd)
                                }}</time></template
                            ></SectionHeading
                        >
                        <div class="grid grid-cols-1 md:grid-cols-2">
                            <article
                                v-for="item in pekanIni.items"
                                :key="item.to"
                                class="isf-card-hover border-b border-neutral-300 px-3 py-3.5 last:border-b-0 md:border-b-0 md:px-4 md:py-4 md:[&:first-child]:border-r xl:px-[30px]"
                            >
                                <p
                                    v-if="
                                        !isRedundantLabel(item.typeLabel, [
                                            'pekan ini',
                                        ])
                                    "
                                    class="isf-kicker block leading-none"
                                >
                                    {{ item.typeLabel }}
                                </p>
                                <h3
                                    :class="[
                                        'isf-headline text-[22px] leading-[1.14] xl:text-[26px]',
                                        !isRedundantLabel(item.typeLabel, [
                                            'pekan ini',
                                        ])
                                            ? 'mt-1'
                                            : '',
                                    ]"
                                >
                                    <IsfLink
                                        :to="item.to"
                                        :class="[
                                            linkClass,
                                            'hover:text-isf-red',
                                        ]"
                                        >{{ item.title }}</IsfLink
                                    >
                                </h3>
                                <p
                                    class="mt-1.5 md:mt-2 font-serif text-[15px] leading-[1.42] md:leading-[1.5] text-neutral-600 line-clamp-2"
                                >
                                    {{ item.summary }}
                                </p>
                            </article>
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
