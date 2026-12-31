<script setup>
import { computed, onMounted, ref, watch } from "vue";
import { useRoute, useRouter } from "vue-router";
import { IconChevronRight, IconSearch, IconX } from "@tabler/icons-vue";
import { getInsight } from "@/api/services/isfPublicService";
import { IsfInsightSlider, SectionHeading, FilterSelect } from "@/Components/Isf";
import Pagination from "@/Components/UI/Pagination.vue";
import DatePicker from "@/Components/UI/DatePicker.vue";
import ErrorMessage from "@/Pages/Cms/components/shared/ErrorMessage.vue";
import { useLandingContentVisibility } from "@/Composables/useLandingContentVisibility";

const { isContentVisible } = useLandingContentVisibility();

const route = useRoute();
const router = useRouter();

const items = ref([]);
const meta = ref({ currentPage: 1, lastPage: 1, perPage: 9, total: 0 });
const loading = ref(true);
const error = ref(false);

const selectedSource = ref(String(route.query.source || "semua").toLowerCase());
const selectedAspek = ref(String(route.query.aspek || "semua"));
const aspekOptionsRaw = ref([
    "Komunikasi Pemerintah",
    "Kinerja",
    "Program Strategis",
    "Pelayanan Publik",
    "Capaian",
]);
const aspekFilterOptions = computed(() => [
    { value: "semua", label: "Semua Aspek" },
    ...aspekOptionsRaw.value.map((a) => ({ value: a, label: a })),
]);
const searchQuery = ref(String(route.query.q || ""));
const selectedDate = ref(String(route.query.date || ""));
const currentPage = ref(Math.max(1, Number(route.query.page) || 1));
let searchTimer = null;

const SOURCE_TABS = [
    { value: "semua", label: "Semua Sumber" },
    { value: "internal", label: "Internal ISF" },
    { value: "eksternal", label: "Kutipan Eksternal" },
];

async function fetchInsights(page = currentPage.value) {
    loading.value = true;
    error.value = false;

    try {
        const res = await getInsight({
            source_type: selectedSource.value !== "semua" ? selectedSource.value : undefined,
            aspek: selectedAspek.value !== "semua" ? selectedAspek.value : undefined,
            q: searchQuery.value.trim() || undefined,
            date: selectedDate.value.trim() || undefined,
            page,
            per_page: 9,
        });
        items.value = Array.isArray(res?.data) ? res.data : [];
        if (res?.meta) meta.value = res.meta;
        if (Array.isArray(res?.aspekOptions) && res.aspekOptions.length > 0) {
            aspekOptionsRaw.value = res.aspekOptions;
        }
    } catch {
        error.value = true;
    } finally {
        loading.value = false;
    }
}

onMounted(() => fetchInsights(currentPage.value));

watch(
    () => [route.query.source, route.query.aspek, route.query.q, route.query.date, route.query.page],
    ([src, asp, q, d, p]) => {
        selectedSource.value = String(src || "semua").toLowerCase();
        selectedAspek.value = String(asp || "semua");
        searchQuery.value = String(q || "");
        selectedDate.value = String(d || "");
        currentPage.value = Math.max(1, Number(p) || 1);
        fetchInsights(currentPage.value);
    },
);

function updateQuery(updates) {
    const query = { ...route.query, ...updates };
    delete query.sector;
    if (!query.source || query.source === "semua") delete query.source;
    if (!query.aspek || query.aspek === "semua") delete query.aspek;
    if (!query.q || !String(query.q).trim()) delete query.q;
    if (!query.date || !String(query.date).trim()) delete query.date;
    if (!query.page || Number(query.page) <= 1) delete query.page;
    router.replace({ query });
}

function selectSource(val) {
    selectedSource.value = val;
    updateQuery({ source: val, page: 1 });
}

function selectAspek(val) {
    selectedAspek.value = val || "semua";
    updateQuery({ aspek: selectedAspek.value, page: 1 });
}

function onDateChange() {
    updateQuery({ date: selectedDate.value.trim(), page: 1 });
}

function onSearchInput() {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => {
        updateQuery({ q: searchQuery.value.trim(), page: 1 });
    }, 300);
}

function clearSearch() {
    searchQuery.value = "";
    updateQuery({ q: "", page: 1 });
}

function resetFilters() {
    selectedSource.value = "semua";
    selectedAspek.value = "semua";
    searchQuery.value = "";
    selectedDate.value = "";
    currentPage.value = 1;
    router.replace({ query: {} });
}

function onPageChange(page) {
    updateQuery({ page });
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
                    <span class="text-white font-bold whitespace-nowrap shrink-0">ISF Insight</span>
                </nav>

                <div>
                    <div class="flex items-center gap-2 text-[10px] sm:text-xs font-ui tabular-nums font-bold tracking-widest text-isf-red uppercase mb-1">
                        <span class="isf-dot-outline" aria-hidden="true"></span>
                        <span>ARSIP DATA &amp; ANALISIS STRATEGIS</span>
                    </div>
                    <h1 class="isf-rubrik-hero-title font-headline text-2xl sm:text-4xl lg:text-[42px] font-black tracking-[0.04em] leading-none text-white uppercase">
                        ISF INSIGHT
                    </h1>

                    <div
                        class="mt-3 sm:mt-4 flex items-center gap-1.5 sm:gap-2 overflow-x-auto isf-no-scrollbar -mx-1 px-1 py-0.5"
                        role="tablist"
                        aria-label="Filter Tipe Sumber Insight"
                    >
                        <button
                            v-for="tab in SOURCE_TABS"
                            :key="tab.value"
                            type="button"
                            @click="selectSource(tab.value)"
                            class="whitespace-nowrap shrink-0 px-3 py-1 sm:py-1.5 rounded text-[11px] sm:text-xs font-bold uppercase tracking-wider transition-all cursor-pointer"
                            :class="
                                selectedSource === tab.value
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

        <!-- Filter & Search Bar (rata kanan, seragam dengan /artikel & /politik) -->
        <div class="bg-white py-2 sm:py-3.5 border-b border-neutral-200/70 sm:border-b-0">
            <div class="isf-mobile-gutter mx-auto w-full max-w-[1920px] px-4 sm:px-6 md:px-8 xl:px-12">
                <div class="flex flex-col sm:flex-row sm:flex-nowrap items-stretch sm:items-center sm:justify-end gap-2 sm:gap-3">
                    <div class="relative w-full sm:w-64 md:w-72">
                        <IconSearch class="w-3.5 h-3.5 text-neutral-400 absolute left-2.5 top-1/2 -translate-y-1/2 pointer-events-none" />
                        <input
                            v-model="searchQuery"
                            type="text"
                            placeholder="Cari judul grafik, topik, atau analis..."
                            aria-label="Cari ISF Insight"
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
                        <FilterSelect
                            :model-value="selectedAspek"
                            :options="aspekFilterOptions"
                            :is-dark="false"
                            size="sm"
                            aria-label="Filter Aspek Evaluasi ISF Insight"
                            class="w-full sm:w-auto sm:min-w-[155px]"
                            @update:model-value="selectAspek"
                        />

                        <div class="flex items-center justify-between sm:justify-start gap-1.5 text-xs text-neutral-600 bg-neutral-50 h-8 pl-2.5 pr-1 border border-neutral-200 w-full sm:w-auto">
                            <span class="font-medium text-[10px] text-neutral-500">Tanggal:</span>
                            <DatePicker
                                v-model="selectedDate"
                                aria-label="Filter tanggal publikasi insight"
                                placeholder="dd/mm/yyyy"
                                @change="onDateChange"
                                class="!h-7 !border-0 !bg-transparent !pl-1 !pr-7 !text-xs !font-ui !text-neutral-800 !w-full sm:!w-[126px] flex-1 sm:flex-none !ring-0"
                            />
                        </div>

                        <button
                            v-if="searchQuery || selectedDate || selectedSource !== 'semua' || selectedAspek !== 'semua'"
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
            <div v-if="loading" class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-6 animate-pulse">
                <div v-for="n in 6" :key="n" class="border border-neutral-200 bg-neutral-50 p-5 h-72"></div>
            </div>

            <!-- Error State -->
            <div v-else-if="error" class="py-12 max-w-xl mx-auto">
                <ErrorMessage
                    message="Gagal memuat arsip ISF Insight. Silakan coba lagi."
                    retryable
                    @retry="fetchInsights(1)"
                />
            </div>

            <!-- Section Bordered Card seragam dengan rubrik artikel -->
            <section
                v-else-if="isContentVisible('halaman_insight')"
                aria-labelledby="daftar-insight-heading"
                class="bg-white border border-neutral-300 border-t border-t-isf-red shadow-xs overflow-hidden"
            >
                <div class="border-b border-neutral-200">
                    <SectionHeading
                        id="daftar-insight-heading"
                        title="Daftar ISF Insight"
                        size="lg"
                        class="px-4 sm:px-5 lg:px-6 pt-3 pb-2.5 lg:pt-4 lg:pb-3"
                    >
                        <template #eyebrow>
                            <span>{{ meta.total || items.length }} Insight</span>
                        </template>
                    </SectionHeading>
                </div>

                <!-- Empty State -->
                <div v-if="!items.length" class="py-16 text-center px-4">
                    <p class="text-sm font-medium text-neutral-500">
                        Belum ada data ISF Insight yang cocok dengan pencarian atau filter Anda.
                    </p>
                    <button
                        v-if="searchQuery || selectedDate || selectedSource !== 'semua' || selectedAspek !== 'semua'"
                        type="button"
                        @click="resetFilters"
                        class="mt-3 text-xs font-bold text-isf-red hover:underline cursor-pointer"
                    >
                        Bersihkan filter pencarian
                    </button>
                </div>

                <!-- Insight Grid + Pagination -->
                <template v-else>
                    <div class="p-4 sm:p-5 lg:p-6 grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-6 items-start">
                        <div v-for="card in items" :key="card.id" class="min-w-0">
                            <IsfInsightSlider
                                :insights="[card]"
                                :hide-title="true"
                                :hide-description="false"
                                :hide-read-more-link="true"
                                :hide-footer-link="true"
                                cell-pad="px-0"
                            />
                        </div>
                    </div>

                    <div
                        v-if="(meta.total || items.length) > 0"
                        class="py-3 sm:py-5 flex justify-center border-t border-neutral-200 px-4 sm:px-6"
                    >
                        <Pagination
                            :current-page="meta.currentPage"
                            :total-pages="Math.max(1, meta.lastPage)"
                            @update:current-page="onPageChange"
                        />
                    </div>
                </template>
            </section>
        </main>
    </div>
</template>
