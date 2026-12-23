<script setup>
/**
 * IsfInsightSlider — Politico Poll Style Insight Carousel.
 * - Header: Red circle badge + "ISF INSIGHT" + counter (X/3) + navigasi panah
 * - Konten: Headline, deskripsi naratif + link "Baca selengkapnya", profil analis (avatar 1:1 + fallback inisial 2 huruf)
 * - Grafik batang horizontal presisi dengan persentase/angka di dalam bar
 * - Footer: Equalizer + badge sumber (Sintesis ISF / Data Eksternal) + atribusi dinamis
 * - Optional tombol arsip "More Insight" tepat di bawah dot indicator
 */
import { computed, onBeforeUnmount, onMounted, ref, watch } from "vue";
import IsfLink from "./IsfLink.vue";

const props = defineProps({
    insights: {
        type: Array,
        required: true,
    },
    interval: {
        type: Number,
        default: 7500,
    },
    cellPad: {
        type: String,
        default: "",
    },
    hideTitle: {
        type: Boolean,
        default: false,
    },
    hideDescription: {
        type: Boolean,
        default: false,
    },
    hideTopStat: {
        type: Boolean,
        default: false,
    },
    hideTitleLink: {
        type: Boolean,
        default: false,
    },
    hideReadMoreLink: {
        type: Boolean,
        default: false,
    },
    hideFooterLink: {
        type: Boolean,
        default: false,
    },
    showMoreButton: {
        type: Boolean,
        default: false,
    },
    moreTo: {
        type: String,
        default: "/insight",
    },
    class: {
        type: String,
        default: "",
    },
});

const activeIndex = ref(0);
const isPaused = ref(false);
const isHovered = ref(false);
const avatarFailed = ref(false);

const currentInsight = computed(() => {
    if (!props.insights?.length) return null;
    return props.insights[activeIndex.value] || props.insights[0];
});

const totalSlides = computed(() => props.insights?.length || 0);
const canSlide = computed(() => totalSlides.value > 1);

watch(
    () => [activeIndex.value, currentInsight.value?.author?.avatar, props.insights?.length],
    () => {
        avatarFailed.value = false;
        if (activeIndex.value >= totalSlides.value && totalSlides.value > 0) {
            activeIndex.value = 0;
        }
    },
);

function next() {
    if (!canSlide.value) return;
    activeIndex.value = (activeIndex.value + 1) % totalSlides.value;
}

function prev() {
    if (!canSlide.value) return;
    activeIndex.value =
        (activeIndex.value - 1 + totalSlides.value) % totalSlides.value;
}

function goTo(index) {
    activeIndex.value = index;
}

// Timer auto-slide
let timer = null;
function startTimer() {
    stopTimer();
    if (canSlide.value && !isPaused.value && !isHovered.value) {
        timer = window.setInterval(next, props.interval);
    }
}
function stopTimer() {
    if (timer) {
        window.clearInterval(timer);
        timer = null;
    }
}

watch([isPaused, isHovered, canSlide], startTimer);

onMounted(startTimer);
onBeforeUnmount(stopTimer);

// Inisial 2 huruf dari nama analis (contoh "Budi Santoso" -> "BS")
const authorInitials = computed(() => {
    const name = String(currentInsight.value?.author?.name || "ISF").trim();
    const parts = name.split(/\s+/).filter(Boolean);
    if (parts.length >= 2) {
        return (parts[0][0] + parts[1][0]).toUpperCase();
    }
    return name.slice(0, 2).toUpperCase();
});

const isExternalSource = computed(() => {
    const type = String(currentInsight.value?.sourceType || "").toLowerCase();
    if (type === "eksternal" || type === "external") return true;
    if (type === "internal") return false;
    return Boolean(currentInsight.value?.sourceUrl);
});

const sourceBadgeLabel = computed(() =>
    isExternalSource.value ? "Data Eksternal" : "Sintesis ISF",
);

const sourceDisplayText = computed(() => {
    const c = currentInsight.value;
    if (!c) return "";
    if (isExternalSource.value) {
        if (c.sourceUrl) {
            try {
                return new URL(c.sourceUrl).hostname.replace(/^www\./i, "");
            } catch {
                return c.sourceUrl;
            }
        }
        return c.sourceTitle || "Rujukan Data Eksternal";
    }
    return c.article?.title || c.sourceTitle || c.signature || "Sintesis Riset Internal ISF";
});

const titleLinkUrl = computed(() => {
    const c = currentInsight.value;
    if (!c) return "";
    return c.readMoreUrl || c.article?.to || "";
});

// Kalkulasi nilai bar chart untuk slide aktif
const activeBars = computed(() => {
    const rawData = currentInsight.value?.data || [];
    const maxVal = rawData.reduce(
        (max, item) => Math.max(max, Number(item.value) || 0),
        0,
    );
    return rawData.map((item, index) => {
        const val = Number(item.value) || 0;
        const pct = maxVal > 0 ? (val / maxVal) * 100 : 0;
        const rawUnit = (currentInsight.value?.unit || "").trim();
        const unit = (rawUnit.toLowerCase() === "persen" || rawUnit.toLowerCase() === "percent" || rawUnit === "%") ? "%" : rawUnit;
        const formattedUnit = unit ? (unit === "%" ? " %" : ` ${unit}`) : "";
        return {
            label: item.label,
            value: val,
            display: `${val}${formattedUnit}`,
            pct: Math.min(Math.max(pct, 14), 100),
            isTop: index === 0,
        };
    });
});

// Angka utama per blok: nilai bar yang disorot merah (bar pertama).
const topBar = computed(() => activeBars.value.find((bar) => bar.isTop) || null);
</script>

<template>
    <div
        v-if="currentInsight"
        class="isf-insight-module relative"
        :class="props.class"
        @mouseenter="isHovered = true"
        @mouseleave="isHovered = false"
    >
        <!-- Single Column Header: Red Circle + ISF Insight + Slide Nav Controls -->
        <div
            v-if="!hideTitle || canSlide"
            :class="[
                hideTitle ? 'flex items-center justify-between pt-2.5 lg:pt-3' : 'isf-col-head isf-col-head--section flex items-center justify-between',
                cellPad,
            ]"
        >
            <p v-if="!hideTitle" id="insight-title" class="isf-label isf-label--section">
                <span><span class="text-isf-red">ISF</span><span class="ml-1.5 text-neutral-900">Insight</span></span>
            </p>
            <span v-else class="font-ui text-[10px] font-semibold uppercase tracking-[0.08em] text-neutral-500">
                Grafik Interaktif
            </span>

            <!-- Controls (Prev / Next & Counter) jika ada > 1 slide -->
            <div v-if="canSlide" class="flex items-center gap-1.5 text-neutral-500">
                <span class="font-ui text-[10px] font-medium text-neutral-600 mr-1" data-testid="insight-counter">
                    {{ activeIndex + 1 }}/{{ totalSlides }}
                </span>
                <button
                    type="button"
                    class="flex h-6 w-6 items-center justify-center rounded border border-neutral-300 bg-white text-neutral-700 hover:border-isf-red hover:text-isf-red transition-colors focus-visible:outline-none focus-visible:ring-1 focus-visible:ring-isf-red cursor-pointer"
                    aria-label="Insight sebelumnya"
                    @click="prev"
                >
                    <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5">
                        <polyline points="15 18 9 12 15 6"></polyline>
                    </svg>
                </button>
                <button
                    type="button"
                    class="flex h-6 w-6 items-center justify-center rounded border border-neutral-300 bg-white text-neutral-700 hover:border-isf-red hover:text-isf-red transition-colors focus-visible:outline-none focus-visible:ring-1 focus-visible:ring-isf-red cursor-pointer"
                    aria-label="Insight berikutnya"
                    @click="next"
                >
                    <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5">
                        <polyline points="9 18 15 12 9 6"></polyline>
                    </svg>
                </button>
            </div>
        </div>

        <!-- Main Card: Politico Poll Styled Box -->
        <div :class="['py-2.5 lg:py-4', cellPad]">
            <figure
                data-testid="insight-chart"
                class="isf-chart-compact border border-neutral-300 bg-[#FAFAFA] p-4 sm:p-5 transition-all"
            >
                <figcaption>
                    <!-- Title -->
                    <h3
                        class="font-ui text-[16px] sm:text-[17px] font-bold leading-snug text-neutral-950"
                    >
                        <IsfLink
                            v-if="!hideTitleLink && titleLinkUrl"
                            :to="titleLinkUrl"
                            class="hover:text-isf-red transition-colors"
                        >
                            {{ currentInsight.title }}
                        </IsfLink>
                        <template v-else>
                            {{ currentInsight.title }}
                        </template>
                    </h3>

                    <!-- Description + Inline "Baca selengkapnya" link -->
                    <div
                        v-if="!hideDescription && currentInsight.description"
                        class="mt-2 font-body text-[13px] leading-relaxed text-neutral-700"
                    >
                        <p class="line-clamp-2">{{ currentInsight.description }}</p>
                        <IsfLink
                            v-if="!hideReadMoreLink && titleLinkUrl"
                            :to="titleLinkUrl"
                            class="mt-0.5 inline-block font-semibold text-isf-red hover:underline focus-visible:outline-none focus-visible:ring-1 focus-visible:ring-isf-red"
                        >
                            Baca selengkapnya.
                        </IsfLink>
                    </div>
                </figcaption>

                <!-- Author / Analyst Byline Box (Avatar 1:1 rounded-full + 2-letter fallback) -->
                <div
                    v-if="currentInsight.author"
                    class="mt-3.5 flex items-center gap-3 border-t border-neutral-200 pt-3"
                >
                    <div class="h-9 w-9 aspect-square rounded-full overflow-hidden border border-neutral-300 bg-neutral-200 shrink-0 flex items-center justify-center">
                        <img
                            v-if="currentInsight.author.avatar && !avatarFailed"
                            :src="currentInsight.author.avatar"
                            :alt="currentInsight.author.name"
                            class="h-full w-full object-cover"
                            loading="lazy"
                            @error="avatarFailed = true"
                        />
                        <span
                            v-else
                            class="font-ui font-bold text-[12px] text-neutral-700 select-none"
                        >
                            {{ authorInitials }}
                        </span>
                    </div>
                    <div class="min-w-0">
                        <p class="font-ui text-[13px] font-bold leading-tight text-neutral-900 truncate">
                            {{ currentInsight.author.name }}
                        </p>
                        <p v-if="currentInsight.author.role" class="font-ui text-[10px] leading-tight text-neutral-500 truncate mt-0.5">
                            {{ currentInsight.author.role }}
                        </p>
                    </div>
                </div>

                <!-- Horizontal Bar Chart -->
                <div class="mt-4 space-y-2 border-t border-neutral-200 pt-3.5">
                    <p
                        v-if="topBar && !hideTopStat"
                        data-testid="insight-top-stat"
                        class="flex items-baseline gap-2 pb-1"
                    >
                        <span class="isf-stat-value">{{ topBar.display }}</span>
                        <span
                            class="font-ui text-[10px] font-semibold uppercase tracking-[0.08em] text-neutral-600"
                        >{{ topBar.label }}</span>
                    </p>
                    <div
                        v-for="bar in activeBars"
                        :key="bar.label"
                        class="flex items-center gap-2"
                    >
                        <span
                            class="w-28 sm:w-32 shrink-0 truncate font-ui text-[10px] sm:text-[10.5px] font-medium text-neutral-800"
                            :title="bar.label"
                        >
                            {{ bar.label }}
                        </span>

                        <div class="relative h-5 w-full bg-neutral-200/80 overflow-hidden flex items-center">
                            <div
                                class="flex h-full items-center justify-start px-2 font-ui text-[10px] font-bold text-white transition-all duration-500 ease-out whitespace-nowrap text-left"
                                :class="bar.isTop ? 'bg-isf-red' : 'bg-neutral-800'"
                                :style="{ width: `${bar.pct}%`, minWidth: '42px' }"
                            >
                                {{ bar.display }}
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Footer: Equalizer + Badge (Sintesis ISF / Data Eksternal) + Dinamis Atribusi -->
                <div class="mt-4 border-t border-neutral-200 pt-3">
                    <div class="flex items-center justify-between gap-2">
                        <div class="flex items-center gap-2 min-w-0">
                            <div class="flex items-end gap-[2px] h-3.5 shrink-0" aria-hidden="true">
                                <span class="w-[2px] h-1.5 bg-neutral-400"></span>
                                <span class="w-[2px] h-2.5 bg-neutral-400"></span>
                                <span class="w-[2px] h-3 bg-neutral-500 rounded-xs"></span>
                                <span class="w-[2px] h-2 bg-neutral-400"></span>
                                <span class="w-[2px] h-3.5 bg-isf-red rounded-xs"></span>
                                <span class="w-[2px] h-2.5 bg-isf-red rounded-xs"></span>
                                <span class="w-[2px] h-1.5 bg-neutral-400"></span>
                            </div>

                            <span class="font-ui font-black text-[12px] tracking-wider text-neutral-900 uppercase whitespace-nowrap">
                                ISF <span class="font-normal text-neutral-600">INSIGHT</span>
                            </span>
                        </div>

                        <span
                            data-testid="insight-source-badge"
                            :class="[
                                'shrink-0 rounded-sm px-1.5 py-0.5 font-ui text-[9px] font-bold uppercase tracking-wider border',
                                isExternalSource
                                    ? 'bg-sky-50 text-sky-700 border-sky-200'
                                    : 'bg-red-50 text-isf-red border-red-200'
                            ]"
                        >
                            {{ sourceBadgeLabel }}
                        </span>
                    </div>

                    <div v-if="!hideFooterLink" class="mt-1.5 font-ui text-[10.5px] text-neutral-500 truncate">
                        <a
                            v-if="isExternalSource && currentInsight.sourceUrl"
                            :href="currentInsight.sourceUrl"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="hover:text-isf-red hover:underline"
                        >
                            {{ sourceDisplayText }}
                        </a>
                        <IsfLink
                            v-else-if="!isExternalSource && titleLinkUrl"
                            :to="titleLinkUrl"
                            class="hover:text-isf-red hover:underline"
                        >
                            {{ sourceDisplayText }}
                        </IsfLink>
                        <span v-else>
                            {{ sourceDisplayText }}
                        </span>
                    </div>
                </div>

                <!-- Screen reader accessible table -->
                <div class="sr-only">
                    <table>
                        <caption>{{ currentInsight.title }}</caption>
                        <thead>
                            <tr>
                                <th scope="col">Kategori</th>
                                <th scope="col">Nilai</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="bar in activeBars" :key="bar.label">
                                <td>{{ bar.label }}</td>
                                <td>{{ bar.display }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </figure>

            <!-- Dot Pagination Indicator -->
            <div
                v-if="canSlide"
                class="mt-2.5 flex items-center justify-center gap-1.5"
                role="tablist"
                aria-label="Pilihan insight"
            >
                <button
                    v-for="(_, idx) in insights"
                    :key="idx"
                    type="button"
                    role="tab"
                    :aria-selected="idx === activeIndex"
                    :aria-label="`Buka slide insight ${idx + 1}`"
                    class="h-1.5 transition-all duration-300 isf-dot-round cursor-pointer"
                    :class="
                        idx === activeIndex
                            ? 'w-6 bg-isf-red'
                            : 'w-2 bg-neutral-300 hover:bg-neutral-400'
                    "
                    @click="goTo(idx)"
                ></button>
            </div>

            <!-- Tombol Arsip "More Insight" rata kanan tanpa border & tanpa panah -->
            <div v-if="showMoreButton" class="mt-2.5 flex justify-end">
                <IsfLink
                    :to="moreTo"
                    data-testid="more-insight-btn"
                    class="inline-flex items-center bg-transparent py-1 font-ui text-[11px] font-bold uppercase tracking-[0.08em] text-isf-red hover:text-isf-red-dark hover:underline transition-colors focus-visible:outline-none focus-visible:ring-1 focus-visible:ring-isf-red"
                >
                    <span>More Insight</span>
                </IsfLink>
            </div>
        </div>
    </div>
</template>
