<script setup>
/**
 * KebijakanPublikView.vue — Halaman Landing Rubrik Kebijakan Publik ISF (/kebijakan-publik dan sub-kategori sektoral).
 *
 * Mengimplementasikan:
 * - Header Hero bergaya editorial navy konsisten dengan rubrik Politik:
 *   Breadcrumb responsif, kicker badge, serif heading, dan quick pill tabs.
 * - Subkategori sektoral: Ekonomi & Fiskal, Kesehatan, Pendidikan, Pertahanan, Lingkungan, Policy Brief, Monitoring Janji.
 * - Widget 1: Policy Brief (ringkasan eksekutif, rekomendasi kunci kebijakan, unduh PDF resmi).
 *   Tinggi kartu bersifat independen (self-start) sehingga saat ringkasan 1 kartu dibuka, kartu lain tidak ikut memanjang.
 * - Widget 2: Data & Statistik Kebijakan (grafik interaktif APBN / BPS / data sektoral berbasis SimpleBarChart).
 * - Widget 3: Monitoring Kebijakan (pelacakan program pemerintah: Janji vs Realisasi, progres %, status, sumber) dengan FilterSelect terpadu.
 * - Section 5: Arsip Artikel (Analisis & Berita Kebijakan Terkini) dengan layout 2-kolom bergaris persis seperti Politik, deskripsi line-clamp-2 + elipsis, dan tampil di semua filter.
 * - Skeleton loader desktop dan mobile yang presisi mencerminkan struktur konten.
 * - Identitas visual: Navy #0B1220, Crimson Red #E10600, Cream #FBF9F4, serif editorial headline, Space Grotesk UI.
 */
import { computed, ref, watch } from "vue";
import { useRoute, useRouter } from "vue-router";
import {
    IconClock,
    IconChevronRight,
    IconAlertCircle,
    IconExternalLink,
} from "@tabler/icons-vue";
import {
    ImagePlaceholder,
    IsfLink,
    PolicyBriefCard,
    MonitoringKebijakan,
    IsfInsightSlider,
    SectionHeading,
    SectionHeadingSkeleton,
} from "@/Components/Isf";
import Pagination from "@/Components/UI/Pagination.vue";
import ErrorMessage from "@/Pages/Cms/components/shared/ErrorMessage.vue";
import { formatDate } from "@/Utils/formatters";
import { getKebijakanPublik } from "@/api/services/isfPublicService";
import { useIsfContent } from "@/Composables/useIsfContent";

const route = useRoute();
const router = useRouter();

const sectionPad = "px-4 lg:px-4 xl:px-[30px]";
const linkClass =
    "focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-isf-red focus-visible:ring-offset-2";

// Subkategori dari URL parameter (ekonomi, kesehatan, pendidikan, pertahanan, lingkungan, policy-brief, monitoring)
const currentSubkategori = computed(() => {
    return route.params.subkategori || null;
});

const currentPage = ref(1);

// Fetch data rubrik kebijakan publik
const { data, status, load } = useIsfContent(() => {
    const param = [
        "policy-brief",
        "monitoring",
        "data-statistik",
        "isf-insight",
        "database-peraturan",
    ].includes(currentSubkategori.value)
        ? null
        : currentSubkategori.value;
    return getKebijakanPublik(param, currentPage.value, 12);
});

const rubrik = computed(
    () =>
        data.value?.rubrik || {
            title: "Kebijakan Publik",
            label: "Kebijakan Publik",
            description:
                "Kebijakan publik, ekonomi, fiskal, moneter, dan regulasi sektoral.",
            subkategori: [
                {
                    slug: "ekonomi",
                    name: "Ekonomi & Fiskal",
                    description:
                        "Kebijakan fiskal, APBN, moneter, inflasi, dan stabilitas makroekonomi.",
                },
                {
                    slug: "kesehatan",
                    name: "Kesehatan Masyarakat",
                    description:
                        "Sistem kesehatan nasional, BPJS, ketahanan farmasi, dan layanan medis.",
                },
                {
                    slug: "pendidikan",
                    name: "Pendidikan & Riset",
                    description:
                        "Kurikulum, alokasi anggaran pendidikan, riset teknologi, dan SDM.",
                },
                {
                    slug: "pertahanan",
                    name: "Pertahanan & Keamanan",
                    description:
                        "Modernisasi alutsista, ketahanan siber, diplomasi pertahanan, dan perbatasan.",
                },
                {
                    slug: "lingkungan",
                    name: "Lingkungan & Energi",
                    description:
                        "Transisi energi terbarukan, dekarbonisasi industri, kehutanan, dan tata kelola iklim.",
                },
            ],
        },
);

const subkategoriList = computed(() => rubrik.value?.subkategori || []);

const activeSubkategoriName = computed(() => {
    if (!currentSubkategori.value) return null;
    if (currentSubkategori.value === "policy-brief") return "Policy Brief";
    if (currentSubkategori.value === "monitoring")
        return "Monitoring Kebijakan";
    if (
        currentSubkategori.value === "data-statistik" ||
        currentSubkategori.value === "isf-insight"
    )
        return "ISF Insight (Grafik)";
    if (currentSubkategori.value === "database-peraturan")
        return "Database Peraturan";
    const found = subkategoriList.value.find(
        (s) => s.slug === currentSubkategori.value,
    );
    return found?.name || currentSubkategori.value;
});

const headline = computed(() => data.value?.headline || null);
const articles = computed(() => {
    const list = data.value?.articles || [];
    if (headline.value && currentPage.value === 1) {
        const isDup = list.some(
            (a) =>
                (a.id && a.id === headline.value.id) ||
                (a.slug && a.slug === headline.value.slug),
        );
        if (!isDup) {
            return [headline.value, ...list];
        }
    }
    return list;
});
const meta = computed(
    () =>
        data.value?.meta || {
            currentPage: 1,
            lastPage: 1,
            total: 0,
            perPage: 12,
        },
);
const policyBriefs = computed(() => data.value?.policyBriefs || []);
const dataGrafik = computed(() => data.value?.dataGrafik || []);
const insightSlides = computed(() =>
    (dataGrafik.value || []).map((chart) => ({
        id: chart.id,
        title: chart.title,
        description: chart.description,
        data: chart.data || [],
        unit: chart.unit || "",
        sourceTitle: chart.source_title || "Kemenkeu / BPS RI",
        sourceUrl: chart.source_url || "",
        author: chart.author_name
            ? { name: chart.author_name, role: chart.author_role || "" }
            : null,
    })),
);

function navigateSubkategori(slug) {
    currentPage.value = 1;
    if (!slug) {
        router.push({ path: "/kebijakan-publik" });
    } else {
        router.push({ path: `/kebijakan-publik/${slug}` });
    }
}

function onPageChange(page) {
    currentPage.value = page;
    load();
    if (typeof window !== "undefined") {
        const el =
            document.getElementById("headline-kebijakan") ||
            document.getElementById("daftar-artikel-kebijakan");
        if (el) {
            el.scrollIntoView({ behavior: "smooth", block: "start" });
        } else {
            window.scrollTo({ top: 380, behavior: "smooth" });
        }
    }
}

// Reset dan reload saat subkategori berganti (tanpa click-to-scroll sesuai instruksi)
watch(
    () => route.params?.subkategori,
    () => {
        currentPage.value = 1;
        load();
    },
    { immediate: true },
);
</script>

<template>
    <div class="isf-content-layer min-h-screen bg-white text-neutral-900 pb-20">
        <!-- ═══ 1. HEADER HERO RUBRIK (NAVY EDITORIAL RINGKAS) ═════════════════════ -->
        <header
            class="bg-isf-navy text-white border-b border-neutral-800 pt-3.5 sm:pt-6 lg:pt-8 pb-4 sm:pb-6"
        >
            <div class="isf-mobile-gutter w-full px-4 sm:px-6 md:px-8 xl:px-12">
                <!-- Breadcrumb Nav -->
                <nav
                    aria-label="Breadcrumb"
                    class="flex flex-wrap items-center gap-x-1.5 gap-y-1 text-[11px] sm:text-xs text-neutral-400 mb-2 sm:mb-3 select-none min-w-0"
                >
                    <RouterLink
                        to="/beranda"
                        class="whitespace-nowrap shrink-0 hover:text-white transition-colors"
                        >Beranda</RouterLink
                    >
                    <IconChevronRight class="w-3.5 h-3.5 opacity-60 shrink-0" />
                    <RouterLink
                        to="/kebijakan-publik"
                        :class="[
                            'whitespace-nowrap shrink-0 transition-colors',
                            !currentSubkategori
                                ? 'text-white font-bold'
                                : 'hover:text-white',
                        ]"
                    >
                        Kebijakan Publik
                    </RouterLink>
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
                        class="flex items-center gap-2 text-[10px] sm:text-xs font-mono font-bold tracking-widest text-isf-red uppercase mb-1"
                    >
                        <span class="isf-dot-outline" aria-hidden="true"></span>
                        <span>RUBRIK ANALISIS KEBIJAKAN & REGULASI PUBLIK</span>
                    </div>
                    <h1
                        class="font-headline text-xl sm:text-3xl lg:text-4xl font-black tracking-tight leading-none text-white"
                    >
                        KEBIJAKAN PUBLIK
                    </h1>
                    <p
                        class="text-xs sm:text-sm text-neutral-300 mt-1 sm:mt-1.5 max-w-3xl leading-snug sm:leading-relaxed line-clamp-3"
                    >
                        {{ rubrik.description }}
                    </p>

                    <!-- Filter Pills Kategori Kebijakan Publik (Di dalam hero header navy di bawah deskripsi) -->
                    <div
                        class="mt-3 sm:mt-4 flex items-center gap-1.5 sm:gap-2 overflow-x-auto isf-no-scrollbar -mx-1 px-1 py-0.5"
                        role="tablist"
                        aria-label="Filter Subkategori Kebijakan Publik"
                    >
                        <button
                            type="button"
                            @click="navigateSubkategori(null)"
                            :class="[
                                'px-3 py-1.5 rounded text-[11px] sm:text-xs font-space-grotesk font-bold transition-all shrink-0 cursor-pointer',
                                !currentSubkategori
                                    ? 'bg-isf-red text-white'
                                    : 'bg-[#1a2333] text-neutral-300 hover:bg-[#253247] hover:text-white border border-neutral-700/60',
                            ]"
                        >
                            Semua Artikel
                        </button>
                        <button
                            v-for="sub in subkategoriList"
                            :key="sub.slug"
                            type="button"
                            @click="navigateSubkategori(sub.slug)"
                            :class="[
                                'px-3 py-1.5 rounded text-[11px] sm:text-xs font-space-grotesk font-bold transition-all shrink-0 cursor-pointer',
                                currentSubkategori === sub.slug
                                    ? 'bg-isf-red text-white'
                                    : 'bg-[#1a2333] text-neutral-300 hover:bg-[#253247] hover:text-white border border-neutral-700/60',
                            ]"
                        >
                            {{ sub.name }}
                        </button>
                        <button
                            type="button"
                            @click="navigateSubkategori('policy-brief')"
                            :class="[
                                'px-3 py-1.5 rounded text-[11px] sm:text-xs font-space-grotesk font-bold transition-all shrink-0 cursor-pointer border',
                                currentSubkategori === 'policy-brief'
                                    ? 'bg-isf-red text-white border-isf-red shadow-xs'
                                    : 'bg-[#1a2333] text-neutral-300 hover:bg-[#253247] hover:text-white border border-neutral-700/60',
                            ]"
                        >
                            Policy Brief
                        </button>
                        <button
                            type="button"
                            @click="navigateSubkategori('data-statistik')"
                            :class="[
                                'px-3 py-1.5 rounded text-[11px] sm:text-xs font-space-grotesk font-bold transition-all shrink-0 cursor-pointer border',
                                currentSubkategori === 'data-statistik' ||
                                currentSubkategori === 'isf-insight'
                                    ? 'bg-isf-red text-white border-isf-red shadow-xs'
                                    : 'bg-[#1a2333] text-neutral-300 hover:bg-[#253247] hover:text-white border border-neutral-700/60',
                            ]"
                        >
                            ISF Insight (Grafik)
                        </button>
                        <button
                            type="button"
                            @click="navigateSubkategori('database-peraturan')"
                            :class="[
                                'px-3 py-1.5 rounded text-[11px] sm:text-xs font-space-grotesk font-bold transition-all shrink-0 cursor-pointer border',
                                currentSubkategori === 'database-peraturan'
                                    ? 'bg-isf-red text-white border-isf-red shadow-xs'
                                    : 'bg-[#1a2333] text-neutral-300 hover:bg-[#253247] hover:text-white border border-neutral-700/60',
                            ]"
                        >
                            Database Peraturan
                        </button>
                    </div>
                </div>
            </div>
        </header>

        <!-- ═══ 2. SKELETON LOADER (Presisi mencerminkan isi konten di Desktop & Mobile) ═══ -->
        <main
            v-if="status === 'loading' && !data"
            class="isf-mobile-gutter w-full px-4 sm:px-6 md:px-8 xl:px-12 mt-3 sm:mt-8 space-y-5 sm:space-y-12 animate-pulse"
            aria-busy="true"
            aria-label="Memuat konten rubrik Kebijakan Publik"
        >
            <!-- Section 1 Skeleton: Grid 2 Kolom Mobile / 4 Kolom Desktop -->
            <div
                class="bg-white rounded-lg border border-neutral-300 border-t-2 sm:border-t-4 border-t-isf-red shadow-xs overflow-hidden"
            >
                <SectionHeadingSkeleton
                    title-width="w-44 sm:w-56"
                    eyebrow-width="w-24 sm:w-32"
                    :class="sectionPad"
                />
                <div class="p-3 sm:p-6 lg:p-8">
                    <div
                        class="grid grid-cols-2 lg:grid-cols-4 gap-2.5 sm:gap-5 lg:gap-6"
                    >
                        <div
                            v-for="n in 4"
                            :key="n"
                            class="flex flex-col justify-between bg-white rounded-lg sm:rounded-xl border border-neutral-200/90 overflow-hidden"
                        >
                            <div class="aspect-[4/3] bg-neutral-200"></div>
                            <div
                                class="p-2 sm:p-4 lg:p-5 flex-1 flex flex-col justify-between space-y-1.5 sm:space-y-3"
                            >
                                <div class="space-y-1.5 sm:space-y-2">
                                    <div
                                        class="h-2.5 sm:h-3 w-16 sm:w-20 bg-neutral-200 rounded"
                                    ></div>
                                    <div
                                        class="h-4 w-full bg-neutral-300 rounded"
                                    ></div>
                                    <div
                                        class="h-4 w-4/5 bg-neutral-300 rounded"
                                    ></div>
                                    <div
                                        class="h-3 w-full bg-neutral-200 rounded mt-1"
                                    ></div>
                                    <div
                                        class="h-3 w-3/4 bg-neutral-200 rounded"
                                    ></div>
                                </div>
                                <div
                                    class="pt-1.5 sm:pt-3 border-t border-neutral-100 flex items-center justify-between text-xs mt-auto"
                                >
                                    <div
                                        class="h-2.5 sm:h-3 w-16 sm:w-24 bg-neutral-200 rounded"
                                    ></div>
                                    <div
                                        class="h-2.5 sm:h-3 w-12 sm:w-16 bg-neutral-200 rounded"
                                    ></div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Section 2 Skeleton: Policy Brief Ringkas -->
            <div
                class="bg-white rounded-lg border border-neutral-300 border-t-2 sm:border-t-4 border-t-isf-red shadow-xs overflow-hidden"
            >
                <SectionHeadingSkeleton
                    title-width="w-48 sm:w-64"
                    eyebrow-width="w-28 sm:w-36"
                    :class="sectionPad"
                />
                <div
                    class="divide-y divide-neutral-200 lg:divide-y-0 lg:grid lg:grid-cols-3 lg:gap-4 px-4 lg:px-4 xl:px-[30px] lg:py-5"
                >
                    <div
                        v-for="n in 3"
                        :key="n"
                        class="py-3 lg:p-4 lg:rounded-lg lg:border lg:border-neutral-200 space-y-2"
                    >
                        <div class="h-4 w-5/6 bg-neutral-300 rounded"></div>
                        <div class="h-3 w-2/3 bg-neutral-200 rounded"></div>
                    </div>
                </div>
            </div>

            <!-- Section 3 Skeleton: ISF Insight Carousel -->
            <div
                class="bg-white rounded-lg border border-neutral-300 border-t-2 sm:border-t-4 border-t-isf-red shadow-xs overflow-hidden"
            >
                <SectionHeadingSkeleton
                    title-width="w-40 sm:w-48"
                    eyebrow-width="w-32 sm:w-44"
                    :class="sectionPad"
                />
                <div class="px-4 py-3 sm:p-5">
                    <div
                        class="h-56 w-full bg-neutral-100 border border-neutral-200 rounded p-4 space-y-3"
                    >
                        <div class="h-4 w-2/3 bg-neutral-300 rounded"></div>
                        <div class="h-3 w-full bg-neutral-200 rounded"></div>
                        <div class="h-5 w-4/5 bg-neutral-200 rounded"></div>
                        <div class="h-5 w-3/5 bg-neutral-200 rounded"></div>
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
                message="Gagal memuat konten rubrik Kebijakan Publik. Periksa koneksi Anda lalu coba lagi."
                retryable
                @retry="load"
            />
        </div>

        <!-- ═══ 3. LOADED CONTENT VIEW ═════════════════════════════════════════ -->
        <main
            v-else
            class="isf-mobile-gutter w-full px-4 sm:px-6 md:px-8 xl:px-12 mt-3 sm:mt-8 space-y-5 sm:space-y-12"
        >
            <!-- ═══ SECTION 1: SOROTAN KEBIJAKAN PUBLIK (GRID 12 CARDS 4x3 + PAGINATION) ═════════════════════ -->
            <section
                v-if="
                    !currentSubkategori ||
                    [
                        'ekonomi',
                        'kesehatan',
                        'pendidikan',
                        'pertahanan',
                        'lingkungan',
                    ].includes(currentSubkategori)
                "
                aria-labelledby="headline-kebijakan"
                class="bg-white rounded-lg border border-neutral-300 border-t-2 sm:border-t-4 border-t-isf-red shadow-xs overflow-hidden"
            >
                <div class="border-b border-neutral-200">
                    <SectionHeading
                        id="headline-kebijakan"
                        :title="
                            activeSubkategoriName
                                ? `Sorotan Kebijakan Publik · ${activeSubkategoriName}`
                                : 'Sorotan Kebijakan Publik'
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
                    v-if="articles.length === 0"
                    class="py-16 text-center"
                    :class="sectionPad"
                >
                    <p class="text-neutral-500 text-sm font-space-grotesk">
                        Belum ada artikel yang diterbitkan untuk kategori ini.
                    </p>
                </div>

                <!-- Grid 2 Kolom Mobile / 4 Kolom Desktop Artikel -->
                <div v-else class="p-3 sm:p-6 lg:p-8">
                    <div
                        class="grid grid-cols-2 lg:grid-cols-4 gap-2.5 sm:gap-5 lg:gap-6"
                    >
                        <article
                            v-for="(item, idx) in articles.slice(0, 12)"
                            :key="item.slug || item.id || idx"
                            class="group flex flex-col justify-between bg-white hover:bg-neutral-50/80 rounded-lg sm:rounded-xl border border-neutral-200/90 overflow-hidden transition-all duration-300 sm:hover:shadow-md hover:border-isf-red/40"
                        >
                            <IsfLink
                                :to="item.to"
                                class="block relative aspect-[4/3] overflow-hidden bg-neutral-200"
                            >
                                <ImagePlaceholder
                                    :label="item.imageAlt || item.title"
                                    :src="item.imageUrl || ''"
                                    aspect="card"
                                    bare
                                    :priority="idx === 0"
                                    class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-500"
                                />
                            </IsfLink>
                            <div
                                class="p-2 sm:p-4 lg:p-5 flex-1 flex flex-col justify-between space-y-1.5 sm:space-y-3"
                            >
                                <div>
                                    <span
                                        v-if="item.subcategory"
                                        class="isf-kicker text-isf-red block font-bold text-[10px] sm:text-xs leading-tight"
                                    >
                                        {{ item.subcategory }}
                                    </span>
                                    <h3
                                        class="isf-headline mt-1 sm:mt-1.5 text-[13px] sm:text-[15px] lg:text-[16px] leading-[1.25] sm:leading-[1.3] group-hover:text-isf-red transition-colors line-clamp-2"
                                    >
                                        <IsfLink :to="item.to">
                                            {{ item.title }}
                                        </IsfLink>
                                    </h3>
                                    <p
                                        v-if="item.summary"
                                        class="mt-1 sm:mt-1.5 font-serif text-[11px] sm:text-[13px] leading-[1.35] sm:leading-[1.4] text-neutral-600 line-clamp-3"
                                    >
                                        {{ item.summary }}
                                    </p>
                                </div>
                                <div
                                    class="isf-byline pt-2 sm:pt-3 border-t border-neutral-100 flex flex-wrap items-center justify-between gap-x-2 gap-y-0.5 text-[10px] sm:text-xs text-neutral-500 mt-auto"
                                >
                                    <span
                                        class="truncate font-medium text-neutral-700 max-w-full sm:max-w-[55%]"
                                    >
                                        {{ item.author || "Tim Riset ISF" }}
                                    </span>
                                    <time
                                        v-if="item.publishedAt"
                                        :datetime="item.publishedAt"
                                        class="shrink-0 text-neutral-500"
                                    >
                                        {{ formatDate(item.publishedAt) }}
                                    </time>
                                </div>
                            </div>
                        </article>
                    </div>
                </div>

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

            <!-- ═══ SECTION 2: POLICY BRIEF & REKOMENDASI KEBIJAKAN ═════ -->
            <section
                id="isf-policy-brief-section"
                v-if="
                    policyBriefs &&
                    policyBriefs.length > 0 &&
                    (!currentSubkategori ||
                        currentSubkategori === 'policy-brief')
                "
                aria-labelledby="policy-brief-title"
                class="bg-white rounded-lg border border-neutral-300 border-t-2 sm:border-t-4 border-t-isf-red shadow-xs overflow-hidden"
            >
                <div class="border-b border-neutral-200">
                    <SectionHeading
                        id="policy-brief-title"
                        title="Policy Brief & Rekomendasi Kebijakan"
                        size="lg"
                        :class="sectionPad"
                    >
                        <template #eyebrow
                            >Risalah Riset & Dokumen Resmi</template
                        >
                    </SectionHeading>
                </div>

                <!-- Tampilan ringkas: daftar vertikal rapi di mobile & grid 3 kolom ringkas di desktop -->
                <div
                    class="divide-y divide-neutral-200 lg:divide-y-0 lg:grid lg:grid-cols-3 lg:gap-4"
                    :class="[sectionPad, 'lg:py-5']"
                >
                    <PolicyBriefCard
                        v-for="brief in policyBriefs"
                        :key="brief.id || brief.slug"
                        :brief="brief"
                        :is-dark="false"
                        compact
                    />
                </div>
            </section>

            <!-- ═══ SECTION 3: ISF INSIGHT (GRAFIK) CAROUSEL ═════════════ -->
            <section
                v-if="
                    insightSlides.length > 0 &&
                    (!currentSubkategori ||
                        currentSubkategori === 'data-statistik' ||
                        currentSubkategori === 'isf-insight')
                "
                aria-labelledby="data-grafik-title"
                class="bg-white rounded-lg border border-neutral-300 border-t-2 sm:border-t-4 border-t-isf-red shadow-xs overflow-hidden"
            >
                <div class="border-b border-neutral-200">
                    <SectionHeading
                        id="data-grafik-title"
                        title="ISF Insight (Grafik)"
                        size="lg"
                        :class="sectionPad"
                    >
                        <template #eyebrow
                            >Data &amp; Statistik Kebijakan Strategis</template
                        >
                    </SectionHeading>
                </div>

                <IsfInsightSlider
                    :insights="insightSlides"
                    :cell-pad="sectionPad"
                    :hide-title="true"
                />
            </section>

            <!-- ═══ SECTION AKHIR: TENTANG DATABASE PERATURAN, DISCLAIMER & LINK TERKAIT (SUMBER PERATURAN.BPK.GO.ID) ═══ -->
            <section
                v-if="
                    !currentSubkategori ||
                    currentSubkategori === 'database-peraturan'
                "
                aria-labelledby="database-peraturan-title"
                class="bg-white rounded-lg border border-neutral-300 border-t-2 sm:border-t-4 border-t-isf-red shadow-xs overflow-hidden"
            >
                <div class="border-b border-neutral-200">
                    <SectionHeading
                        id="database-peraturan-title"
                        title="Database Peraturan & Rekomendasi Kebijakan"
                        size="lg"
                        :class="sectionPad"
                    >
                        <template #eyebrow
                            >Rujukan Resmi Regulasi & Dokumen Publik</template
                        >
                    </SectionHeading>
                </div>

                <div :class="[sectionPad, 'py-6 sm:py-8 space-y-6']">
                    <!-- Tentang Database Peraturan -->
                    <div class="space-y-2">
                        <h4
                            class="font-space-grotesk text-sm sm:text-base font-bold text-neutral-900 flex items-center gap-2"
                        >
                            <span class="w-2 h-2 rounded-xs bg-isf-red"></span>
                            <span
                                >Tentang Database Peraturan & Risalah Kebijakan
                                ISF</span
                            >
                        </h4>
                        <p
                            class="text-xs sm:text-sm font-serif text-neutral-700 leading-relaxed max-w-4xl line-clamp-3"
                        >
                            Basis data peraturan dan rekomendasi kebijakan
                            Indonesia Strategy Forum (ISF) menghimpun dokumen
                            perundang-undangan, policy brief strategis, serta
                            analisis dampak kebijakan publik. Repositori ini
                            dirancang untuk memudahkan para pengambil kebijakan,
                            akademisi, dan publik dalam mengakses rujukan hukum
                            yang valid, akurat, dan terstruktur.
                        </p>
                    </div>

                    <!-- Disclaimer Resmi -->
                    <div
                        class="rounded-xl p-4 sm:p-5 bg-amber-50/70 border border-amber-200/80 space-y-2"
                    >
                        <div
                            class="flex items-center gap-2 text-xs font-mono font-bold uppercase tracking-wider text-amber-900"
                        >
                            <IconAlertCircle
                                class="w-4 h-4 text-amber-700 shrink-0"
                            />
                            <span
                                >Disclaimer Resmi &amp; Batasan Tanggung
                                Jawab</span
                            >
                        </div>
                        <p
                            class="text-xs text-amber-950 font-serif leading-relaxed line-clamp-3"
                        >
                            Seluruh naskah peraturan perundang-undangan dan
                            dokumen kebijakan publik dalam platform ini
                            bersumber dari portal resmi JDIH Badan Pemeriksa
                            Keuangan Republik Indonesia (<a
                                href="https://peraturan.bpk.go.id"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="underline font-bold text-amber-900 hover:text-amber-700"
                                >peraturan.bpk.go.id</a
                            >), JDIHN Nasional, serta kementerian/lembaga negara
                            terkait. Data disediakan untuk keperluan riset,
                            transparansi publik, dan analisis independen
                            non-komersial. Naskah yang berkekuatan hukum tetap
                            adalah dokumen autentik yang termuat dalam Lembaran
                            Negara Republik Indonesia dan Berita Negara Republik
                            Indonesia.
                        </p>
                    </div>

                    <!-- Tautan Rujukan Resmi -->
                    <div class="pt-2 border-t border-neutral-200/80">
                        <h5
                            class="text-xs font-space-grotesk font-bold uppercase tracking-wider text-neutral-500 mb-3"
                        >
                            Tautan Terkait & Sumber Resmi:
                        </h5>
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                            <a
                                href="https://peraturan.bpk.go.id"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="group flex items-center justify-between p-3 rounded-lg border border-neutral-200 bg-neutral-50 hover:bg-neutral-100 hover:border-neutral-300 transition-all text-xs"
                            >
                                <div class="min-w-0 pr-2">
                                    <div
                                        class="font-bold text-neutral-900 group-hover:text-isf-red transition-colors truncate"
                                    >
                                        JDIH BPK RI
                                    </div>
                                    <div
                                        class="text-[11px] text-neutral-500 truncate"
                                    >
                                        peraturan.bpk.go.id
                                    </div>
                                </div>
                                <IconExternalLink
                                    class="w-4 h-4 text-neutral-400 group-hover:text-isf-red shrink-0"
                                />
                            </a>

                            <a
                                href="https://jdihn.go.id"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="group flex items-center justify-between p-3 rounded-lg border border-neutral-200 bg-neutral-50 hover:bg-neutral-100 hover:border-neutral-300 transition-all text-xs"
                            >
                                <div class="min-w-0 pr-2">
                                    <div
                                        class="font-bold text-neutral-900 group-hover:text-isf-red transition-colors truncate"
                                    >
                                        JDIHN Nasional
                                    </div>
                                    <div
                                        class="text-[11px] text-neutral-500 truncate"
                                    >
                                        jdihn.go.id
                                    </div>
                                </div>
                                <IconExternalLink
                                    class="w-4 h-4 text-neutral-400 group-hover:text-isf-red shrink-0"
                                />
                            </a>

                            <a
                                href="https://setkab.go.id"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="group flex items-center justify-between p-3 rounded-lg border border-neutral-200 bg-neutral-50 hover:bg-neutral-100 hover:border-neutral-300 transition-all text-xs"
                            >
                                <div class="min-w-0 pr-2">
                                    <div
                                        class="font-bold text-neutral-900 group-hover:text-isf-red transition-colors truncate"
                                    >
                                        Sekretariat Kabinet RI
                                    </div>
                                    <div
                                        class="text-[11px] text-neutral-500 truncate"
                                    >
                                        setkab.go.id
                                    </div>
                                </div>
                                <IconExternalLink
                                    class="w-4 h-4 text-neutral-400 group-hover:text-isf-red shrink-0"
                                />
                            </a>
                        </div>
                    </div>
                </div>
            </section>
        </main>
    </div>
</template>
