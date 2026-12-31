<script setup>
import { ref, computed, onMounted } from "vue";
import { IconChevronRight, IconSearch, IconX } from "@tabler/icons-vue";
import { getInfografik } from "@/api/services/isfPublicService";
import { useIsfContent } from "@/Composables/useIsfContent";
import { useLandingContentVisibility } from "@/Composables/useLandingContentVisibility";
import { formatDate } from "@/Utils/formatters";

const { isContentVisible } = useLandingContentVisibility();
import {
    CategoryLabel,
    ImagePlaceholder,
    InfografikSkeleton,
    IsfLink,
    SectionHeading,
} from "@/Components/Isf";
import Pagination from "@/Components/UI/Pagination.vue";
import DatePicker from "@/Components/UI/DatePicker.vue";
import ErrorMessage from "@/Pages/Cms/components/shared/ErrorMessage.vue";

const { data, status, load } = useIsfContent(() => getInfografik());
onMounted(load);

const currentPage = ref(1);
const perPage = 12;
const selectedCategory = ref("semua");
const searchQuery = ref("");
const selectedDate = ref("");

const allItems = computed(() => data.value?.data || []);

const dynamicCategories = computed(() => {
    const map = new Map();
    for (const item of allItems.value) {
        const rawSlug = String(item.categorySlug || item.category || "").trim().toLowerCase();
        const rawLabel = String(item.categoryLabel || item.category || "").trim();
        if (!rawSlug || !rawLabel) continue;
        if (!map.has(rawSlug)) {
            map.set(rawSlug, { value: rawSlug, label: rawLabel });
        }
    }
    return [{ value: "semua", label: "Semua" }, ...Array.from(map.values())];
});

const itemsList = computed(() => {
    const q = searchQuery.value.trim().toLowerCase();
    const targetDate = selectedDate.value.trim();

    return allItems.value.filter((item) => {
        if (selectedCategory.value !== "semua") {
            const cat = String(item.categorySlug || item.category || "").trim().toLowerCase();
            if (cat !== selectedCategory.value) return false;
        }
        if (q) {
            const hay = [item.title, item.summary, item.categoryLabel, item.category, item.creditTeam]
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

const activeCategoryLabel = computed(() => {
    if (selectedCategory.value === "semua") return "";
    return dynamicCategories.value.find((c) => c.value === selectedCategory.value)?.label || "";
});

const totalPages = computed(() => Math.max(1, Math.ceil(itemsList.value.length / perPage)));
const paginatedList = computed(() => {
    const start = (currentPage.value - 1) * perPage;
    return itemsList.value.slice(start, start + perPage);
});

function selectCategory(val) {
    selectedCategory.value = val;
    currentPage.value = 1;
    load();
}

function resetFilters() {
    selectedCategory.value = "semua";
    searchQuery.value = "";
    selectedDate.value = "";
    currentPage.value = 1;
}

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
                    <span class="text-white font-bold whitespace-nowrap shrink-0">Infografik</span>
                </nav>

                <div>
                    <div class="flex items-center gap-2 text-[10px] sm:text-xs font-ui tabular-nums font-bold tracking-widest text-isf-red uppercase mb-1">
                        <span class="isf-dot-outline" aria-hidden="true"></span>
                        <span>PUSAT VISUALISASI DATA &amp; REGULASI</span>
                    </div>
                    <h1 class="isf-rubrik-hero-title font-headline text-2xl sm:text-4xl lg:text-[42px] font-black tracking-[0.04em] leading-none text-white uppercase">
                        INFOGRAFIK
                    </h1>
                    <p class="text-xs sm:text-sm text-neutral-300 mt-1 sm:mt-1.5 max-w-3xl leading-snug sm:leading-relaxed line-clamp-3">
                        Visualisasi data komprehensif, peta regulasi nasional, dan intisari kebijakan strategis yang disajikan secara terstruktur dan berbasis fakta.
                    </p>

                    <!-- Filter Pills Dinamis (hanya kategori yang ada pada data infografik) -->
                    <div
                        v-if="dynamicCategories.length > 1"
                        class="mt-3 sm:mt-4 flex items-center gap-1.5 sm:gap-2 overflow-x-auto isf-no-scrollbar -mx-1 px-1 py-0.5"
                        role="tablist"
                        aria-label="Filter Kategori Infografik"
                    >
                        <button
                            v-for="tab in dynamicCategories"
                            :key="tab.value"
                            type="button"
                            @click="selectCategory(tab.value)"
                            :class="[
                                'px-3 py-1.5 rounded text-[10px] sm:text-xs font-ui font-bold transition-all shrink-0 cursor-pointer',
                                selectedCategory === tab.value
                                    ? 'bg-isf-red text-white border border-isf-red'
                                    : 'bg-[#1a2333] text-neutral-300 hover:bg-[#253247] hover:text-white border border-neutral-700/60',
                            ]"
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
                            @input="currentPage = 1"
                            type="text"
                            placeholder="Cari judul infografik..."
                            aria-label="Cari judul infografik"
                            class="w-full h-8 pl-8 pr-7 bg-neutral-50 border border-neutral-200 text-xs text-neutral-900 placeholder-neutral-400 outline-none focus:bg-white focus:border-isf-red focus:ring-1 focus:ring-isf-red transition-all"
                        />
                        <button
                            v-if="searchQuery"
                            type="button"
                            @click="searchQuery = ''; currentPage = 1"
                            class="absolute right-2 top-1/2 -translate-y-1/2 text-neutral-400 hover:text-neutral-600 p-0.5 cursor-pointer"
                            aria-label="Hapus kata kunci"
                        >
                            <IconX class="w-3.5 h-3.5" />
                        </button>
                    </div>

                    <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-2 sm:gap-1.5 shrink-0">
                        <div class="flex items-center justify-between sm:justify-start gap-1.5 text-xs text-neutral-600 bg-neutral-50 h-8 pl-2.5 pr-1 border border-neutral-200 w-full sm:w-auto">
                            <span class="font-medium text-[10px] text-neutral-500">Tanggal:</span>
                            <DatePicker
                                v-model="selectedDate"
                                aria-label="Filter tanggal publikasi infografik"
                                placeholder="dd/mm/yyyy"
                                @change="currentPage = 1"
                                class="!h-7 !border-0 !bg-transparent !pl-1 !pr-7 !text-xs !font-ui !text-neutral-800 !w-full sm:!w-[126px] flex-1 sm:flex-none !ring-0"
                            />
                        </div>

                        <button
                            v-if="searchQuery || selectedDate || selectedCategory !== 'semua'"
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

        <InfografikSkeleton v-if="status === 'loading'" />

        <main
            v-else
            class="isf-mobile-gutter mx-auto w-full max-w-[1920px] px-4 sm:px-6 md:px-8 xl:px-12 mt-2 sm:mt-4"
        >
            <!-- Error state -->
            <div v-if="status === 'error'" class="py-16 max-w-xl mx-auto">
                <ErrorMessage
                    message="Gagal memuat infografik. Periksa koneksi internet Anda dan coba lagi."
                    retryable
                    @retry="load"
                />
            </div>

            <!-- Section Bordered Card seragam dengan rubrik ISF -->
            <section
                v-else-if="isContentVisible('halaman_infografik')"
                aria-labelledby="daftar-infografik-heading"
                class="bg-white border border-neutral-300 border-t border-t-isf-red shadow-xs overflow-hidden"
            >
                <div class="border-b border-neutral-200">
                    <SectionHeading
                        id="daftar-infografik-heading"
                        :title="activeCategoryLabel ? `Daftar Infografik ${activeCategoryLabel}` : 'Daftar Infografik'"
                        size="lg"
                        class="px-4 sm:px-5 lg:px-6 pt-3 pb-2.5 lg:pt-4 lg:pb-3"
                    >
                        <template #eyebrow>
                            <span>{{ itemsList.length }} Infografik</span>
                        </template>
                    </SectionHeading>
                </div>

                <!-- Empty State -->
                <div
                    v-if="!itemsList.length"
                    class="py-16 text-center px-4"
                >
                    <p class="text-neutral-500 font-medium text-sm">
                        Belum ada infografik yang cocok dengan filter atau pencarian ini.
                    </p>
                    <button
                        v-if="searchQuery || selectedDate || selectedCategory !== 'semua'"
                        type="button"
                        @click="resetFilters"
                        class="mt-3 text-xs font-bold text-isf-red hover:underline cursor-pointer"
                    >
                        Bersihkan filter pencarian
                    </button>
                </div>

                <!-- Infographics Grid -->
                <template v-else>
                    <div class="p-4 sm:p-5 lg:p-6 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-5 lg:gap-6">
                        <article
                            v-for="item in paginatedList"
                            :key="item.id || item.slug || item.title"
                            class="isf-card-hover group flex flex-col justify-between bg-white border border-neutral-200/90 overflow-hidden"
                        >
                            <IsfLink
                                :to="item.to || '/infografik'"
                                class="block relative aspect-[4/3] overflow-hidden bg-neutral-200"
                            >
                                <ImagePlaceholder
                                    :src="item.thumbnailUrl || item.imageUrl || ''"
                                    :label="item.alt || item.title"
                                    aspect="card"
                                    bare
                                    class="w-full h-full object-cover transition-transform duration-500 group-hover:scale-105"
                                />
                            </IsfLink>

                            <div class="p-4 lg:p-5 flex-1 flex flex-col justify-between space-y-3">
                                <div>
                                    <CategoryLabel :category="item.categoryLabel || item.category" />
                                    <h2 class="isf-headline isf-headline--bold mt-1.5 text-[18px] lg:text-[19px] leading-[1.22] group-hover:text-isf-red transition-colors line-clamp-3">
                                        <IsfLink :to="item.to || '/infografik'">
                                            {{ item.title }}
                                        </IsfLink>
                                    </h2>
                                </div>
                                <div class="isf-byline isf-byline--compact pt-3 border-t border-neutral-100 flex flex-wrap items-center justify-between gap-x-2 gap-y-0.5 text-neutral-600 mt-auto">
                                    <span class="max-w-full truncate font-semibold text-neutral-700">
                                        {{ item.creditTeam || "Tim Editorial ISF" }}
                                    </span>
                                    <time
                                        v-if="item.publishedAt"
                                        :datetime="item.publishedAt"
                                        class="isf-date shrink-0 font-semibold text-neutral-600"
                                    >
                                        {{ formatDate(item.publishedAt) }}
                                    </time>
                                </div>
                            </div>
                        </article>
                    </div>

                    <!-- Pagination -->
                    <div
                        v-if="itemsList.length > 0"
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
