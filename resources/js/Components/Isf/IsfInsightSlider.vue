<script setup>
/**
 * IsfInsightSlider — Kartu Grafik Data & Analisis Strategis ISF (Mockup Baru + Sosok Kotak Konsisten).
 * - Tampilan mockup baru: card rounded-xl, aspek chips pill, bar chart modern rounded-full dengan hover highlight,
 *   box-shadow saat hover (tanpa hover border), serta avatar Sosok & Analis kotak konsisten antara CMS Preview & Landing Page.
 * - Ikon Multi-Sosok: di bawah judul pada dashboard/beranda (hideDescription=true) dan di bawah deskripsi pada /insight & detail artikel (hideDescription=false).
 * - Tanpa komponen Kesimpulan / Peringkat & tanpa teks tautan sumber berulang di bawah footer.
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
    detailed: {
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
const failedAvatarSlides = ref({});

const totalSlides = computed(() => props.insights?.length || 0);
const canSlide = computed(() => totalSlides.value > 1);

watch(
    () => [activeIndex.value, props.insights?.length],
    () => {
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

function formatUnit(rawUnit) {
    const trimmed = String(rawUnit || "").trim();
    if (!trimmed) return "";
    const low = trimmed.toLowerCase();
    const u = (low === "persen" || low === "percent" || trimmed === "%") ? "%" : trimmed;
    return u === "%" ? " %" : ` ${u}`;
}

function getAuthorInitials(slide) {
    const name = String(slide?.author?.name || "ISF").trim();
    const parts = name.split(/\s+/).filter(Boolean);
    if (parts.length >= 2) {
        return (parts[0][0] + parts[1][0]).toUpperCase();
    }
    return name.slice(0, 2).toUpperCase();
}

function getSosokInitials(name) {
    const clean = String(name || "IS").trim();
    const parts = clean.split(/\s+/).filter(Boolean);
    if (parts.length >= 2) {
        return (parts[0][0] + parts[1][0]).toUpperCase();
    }
    return clean.slice(0, 2).toUpperCase() || "IS";
}

function splitAspekTags(rawAspek) {
    return String(rawAspek || "")
        .split(",")
        .map((s) => s.trim())
        .filter(Boolean);
}

function isSlideExternalSource(slide) {
    const type = String(slide?.sourceType || "").toLowerCase();
    if (type === "eksternal" || type === "external") return true;
    if (type === "internal") return false;
    return Boolean(slide?.sourceUrl);
}

function getSourceBadgeLabel(slide) {
    return isSlideExternalSource(slide) ? "Data Eksternal" : "Sintesis ISF";
}

function getTitleLinkUrl(slide) {
    if (!slide) return "";
    if (isSlideExternalSource(slide)) {
        return slide.sourceUrl || slide.readMoreUrl || slide.article?.to || "";
    }
    return slide.article?.to || slide.readMoreUrl || "";
}

const ROW_ACCENT_GRADIENTS = [
    "linear-gradient(90deg, #E10600 0%, #B91C1C 100%)",
    "linear-gradient(90deg, #0B1220 0%, #1E293B 100%)",
    "linear-gradient(90deg, #991B1B 0%, #7F1D1D 100%)",
    "linear-gradient(90deg, #334155 0%, #475569 100%)",
];

const ROW_AVATAR_GRADIENTS = [
    "linear-gradient(135deg, #E10600 0%, #B91C1C 100%)",
    "linear-gradient(135deg, #0B1220 0%, #1E293B 100%)",
    "linear-gradient(135deg, #991B1B 0%, #7F1D1D 100%)",
    "linear-gradient(135deg, #334155 0%, #475569 100%)",
];

function buildSlideMeta(slide) {
    const rawData = Array.isArray(slide?.data) ? slide.data : [];
    const formattedUnit = formatUnit(slide?.unit);
    const maxVal = rawData.reduce((max, item) => Math.max(max, Number(item?.value) || 0), 0);

    const bars = rawData.map((item, index) => {
        const val = Number(item?.value) || 0;
        const pct = maxVal > 0 ? (val / maxVal) * 100 : 0;
        const rawSosok = item?.sosok && typeof item.sosok === "object" ? item.sosok : null;
        const label = item?.label || "";
        return {
            label,
            initials: getSosokInitials(rawSosok?.name || label),
            roleLabel: String(item?.role_label || item?.roleLabel || "").trim(),
            rowNote: String(item?.row_note || item?.rowNote || "").trim(),
            sosok: rawSosok
                ? {
                      id: rawSosok.id,
                      name: rawSosok.name || label,
                      slug: rawSosok.slug || "",
                      position: rawSosok.position || "",
                      photoUrl: rawSosok.photoUrl || rawSosok.photo_url || null,
                      focalPosition: rawSosok.focalPosition || "50% 50%",
                      initials: rawSosok.initials || getSosokInitials(rawSosok.name || label),
                      to: rawSosok.to || (rawSosok.slug ? `/sosok/${rawSosok.slug}` : ""),
                  }
                : null,
            value: val,
            display: `${val}${formattedUnit}`,
            pct: Math.min(Math.max(pct, 8), 100),
            isTop: index === 0,
            barGradient: ROW_ACCENT_GRADIENTS[index % ROW_ACCENT_GRADIENTS.length],
            avatarGradient: ROW_AVATAR_GRADIENTS[index % ROW_AVATAR_GRADIENTS.length],
        };
    });

    return {
        bars,
        topBar: bars[0] || null,
    };
}

const slideModels = computed(() =>
    (props.insights || []).map((slide, idx) => {
        const aspekTags = splitAspekTags(slide?.aspekEvaluasi || slide?.aspek_evaluasi);
        const sosoksRaw = Array.isArray(slide?.sosoks) ? slide.sosoks : [];
        const sosoks = sosoksRaw.map((s) => ({
            id: s.id,
            name: s.name || "Sosok",
            slug: s.slug || "",
            position: s.position || "",
            photoUrl: s.photoUrl || s.photo_url || null,
            focalPosition: s.focalPosition || "50% 50%",
            initials: s.initials || getSosokInitials(s.name),
            to: s.to || (s.slug ? `/sosok/${s.slug}` : ""),
        }));
        const isExternal = isSlideExternalSource(slide);
        const titleLink = getTitleLinkUrl(slide);
        const hasExternalHref = isExternal && Boolean(slide?.sourceUrl);
        const hasLink = hasExternalHref || Boolean(titleLink);

        return {
            slide,
            idx,
            key: slide?.id || `slide-${idx}`,
            isExternal,
            titleLink,
            hasExternalHref,
            hasLink,
            aspekTags,
            sosoks,
            visibleSosoks: sosoks.slice(0, 3),
            extraSosokCount: Math.max(0, sosoks.length - 3),
            chart: buildSlideMeta(slide),
        };
    }),
);
</script>

<template>
    <div
        v-if="slideModels.length > 0"
        class="isf-insight-module relative"
        :class="props.class"
        @mouseenter="isHovered = true"
        @mouseleave="isHovered = false"
    >
        <!-- Header Seksi -->
        <div
            v-if="!hideTitle || canSlide"
            :class="[
                hideTitle ? 'flex items-center justify-between pt-2.5 lg:pt-3' : 'isf-col-head isf-col-head--section flex items-center justify-between',
                cellPad,
            ]"
        >
            <p v-if="!hideTitle" id="insight-title" class="isf-label isf-label--section">
                <IsfLink :to="moreTo || '/insight'" class="hover:underline focus-visible:outline-none focus-visible:ring-1 focus-visible:ring-isf-red">
                    <span><span class="text-isf-red">ISF</span><span class="ml-1.5 text-neutral-900">Insight</span></span>
                </IsfLink>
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
                    class="flex h-6 w-6 items-center justify-center rounded-md border border-neutral-300 bg-white text-neutral-700 hover:shadow-sm hover:text-isf-red transition-all focus-visible:outline-none focus-visible:ring-1 focus-visible:ring-isf-red cursor-pointer"
                    aria-label="Insight sebelumnya"
                    @click="prev"
                >
                    <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5">
                        <polyline points="15 18 9 12 15 6"></polyline>
                    </svg>
                </button>
                <button
                    type="button"
                    class="flex h-6 w-6 items-center justify-center rounded-md border border-neutral-300 bg-white text-neutral-700 hover:shadow-sm hover:text-isf-red transition-all focus-visible:outline-none focus-visible:ring-1 focus-visible:ring-isf-red cursor-pointer"
                    aria-label="Insight berikutnya"
                    @click="next"
                >
                    <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5">
                        <polyline points="9 18 15 12 9 6"></polyline>
                    </svg>
                </button>
            </div>
        </div>

        <!-- Main Card Stack (col-start-1 row-start-1 menjaga tinggi stabil antar slide) -->
        <div :class="['py-2.5 lg:py-4', cellPad]">
            <div class="grid grid-cols-1 items-stretch" data-testid="insight-equal-height-stack">
                <figure
                    v-for="entry in slideModels"
                    :key="entry.key"
                    :data-testid="entry.idx === activeIndex ? 'insight-chart' : `insight-chart-slide-${entry.idx}`"
                    :aria-hidden="entry.idx === activeIndex ? 'false' : 'true'"
                    :class="[
                        'col-start-1 row-start-1 h-full flex flex-col justify-between isf-insight-card isf-card-shell border border-neutral-300 bg-white overflow-hidden transition-shadow duration-200 hover:shadow-[0_10px_28px_-6px_rgba(11,18,32,0.16)]',
                        entry.idx === activeIndex
                            ? 'opacity-100 z-10 relative'
                            : 'opacity-0 invisible pointer-events-none select-none z-0'
                    ]"
                >
                    <div class="p-4 sm:p-5 flex-1 flex flex-col justify-between">
                        <div>
                            <figcaption>
                                <!-- Chip Aspek / Dimensi Evaluasi (Pill Mockup) -->
                                <div
                                    v-if="entry.aspekTags.length > 0"
                                    data-testid="insight-aspek-chips"
                                    class="mb-2.5 flex flex-wrap items-center gap-1.5"
                                >
                                    <span
                                        v-for="(chip, cIdx) in entry.aspekTags"
                                        :key="chip"
                                        :class="[
                                            'isf-pill-round inline-flex items-center px-2.5 py-0.5 rounded-full font-ui text-[10px] font-bold uppercase tracking-wider border',
                                            cIdx === 0
                                                ? 'bg-red-50 text-isf-red border-red-200'
                                                : 'bg-neutral-100 text-neutral-700 border-neutral-200'
                                        ]"
                                    >
                                        {{ chip }}
                                    </span>
                                </div>

                                <!-- Judul (Clickable hanya jika tertaut) -->
                                <h3 class="font-ui text-[18px] sm:text-[20px] font-bold leading-snug text-[#0B1220]">
                                    <span
                                        v-if="hideTitleLink || !entry.hasLink"
                                        data-testid="insight-unlinked-title"
                                        class="text-[#0B1220]"
                                    >
                                        {{ entry.slide.title }}
                                    </span>
                                    <a
                                        v-else-if="entry.hasExternalHref"
                                        :href="entry.slide.sourceUrl"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        class="text-[#0B1220] hover:!text-isf-red transition-colors cursor-pointer"
                                    >
                                        {{ entry.slide.title }}
                                    </a>
                                    <IsfLink
                                        v-else
                                        :to="entry.titleLink"
                                        class="text-[#0B1220] hover:!text-isf-red transition-colors cursor-pointer"
                                    >
                                        {{ entry.slide.title }}
                                    </IsfLink>
                                </h3>

                                <!-- Avatar Stack Multi-Sosok (KOTAK 1:1): Di bawah judul saat di Beranda / Dashboard (hideDescription=true) -->
                                <div
                                    v-if="hideDescription && entry.sosoks.length > 0"
                                    data-testid="insight-avatar-stack"
                                    class="mt-2.5 flex items-center gap-2.5"
                                >
                                    <div class="flex items-center gap-1.5">
                                        <div
                                            v-for="sos in entry.visibleSosoks"
                                            :key="sos.id || sos.slug"
                                            class="group/avatar relative"
                                        >
                                            <IsfLink
                                                :to="sos.to"
                                                :aria-label="`${sos.name}${sos.position ? ' — ' + sos.position : ''}`"
                                                :title="`${sos.name}${sos.position ? ' (' + sos.position + ')' : ''}`"
                                                class="isf-avatar-square flex h-8 w-8 overflow-hidden border border-neutral-300 bg-[#0B1220] text-white font-ui font-bold text-[10px] items-center justify-center hover:shadow-md transition-shadow"
                                            >
                                                <img
                                                    v-if="sos.photoUrl && !failedAvatarSlides[`sos-${entry.key}-${sos.id}`]"
                                                    :src="sos.photoUrl"
                                                    :alt="sos.name"
                                                    :style="{ objectPosition: sos.focalPosition }"
                                                    class="h-full w-full object-cover"
                                                    loading="lazy"
                                                    @error="failedAvatarSlides[`sos-${entry.key}-${sos.id}`] = true"
                                                />
                                                <span v-else>{{ sos.initials }}</span>
                                            </IsfLink>
                                        </div>
                                        <IsfLink
                                            v-if="entry.extraSosokCount > 0"
                                            :to="entry.sosoks[3]?.to || entry.titleLink || '/sosok'"
                                            :title="`+${entry.extraSosokCount} sosok lainnya`"
                                            data-testid="insight-avatar-stack-extra"
                                            class="isf-avatar-square flex h-8 w-8 border border-neutral-300 bg-neutral-100 text-[#0B1220] font-ui font-extrabold text-[10px] items-center justify-center hover:bg-neutral-200 hover:shadow-sm transition-all"
                                        >
                                            +{{ entry.extraSosokCount }}
                                        </IsfLink>
                                    </div>
                                    <span class="font-ui text-[10px] font-medium text-neutral-500 whitespace-nowrap">
                                        {{ entry.sosoks.length }} Tokoh Terkait
                                    </span>
                                </div>

                                <!-- Description + Opsional Link Baca Selengkapnya -->
                                <div
                                    v-if="!hideDescription && entry.slide.description"
                                    class="mt-2 font-body text-[13.5px] sm:text-[14.5px] leading-relaxed text-neutral-700"
                                >
                                    <p class="line-clamp-2">{{ entry.slide.description }}</p>
                                    <template v-if="!hideReadMoreLink && entry.hasLink">
                                        <a
                                            v-if="entry.hasExternalHref"
                                            :href="entry.slide.sourceUrl"
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            class="mt-1 inline-block font-ui text-[11.5px] font-semibold text-isf-red hover:underline"
                                        >
                                            Baca selengkapnya.
                                        </a>
                                        <IsfLink
                                            v-else
                                            :to="entry.titleLink"
                                            class="mt-1 inline-block font-ui text-[11.5px] font-semibold text-isf-red hover:underline"
                                        >
                                            Baca selengkapnya.
                                        </IsfLink>
                                    </template>
                                </div>

                                <!-- Avatar Stack Multi-Sosok (KOTAK 1:1): Di bawah description saat di /insight & Detail Artikel (hideDescription=false) -->
                                <div
                                    v-if="!hideDescription && entry.sosoks.length > 0"
                                    data-testid="insight-avatar-stack"
                                    class="mt-2.5 flex items-center gap-2.5"
                                >
                                    <div class="flex items-center gap-1.5">
                                        <div
                                            v-for="sos in entry.visibleSosoks"
                                            :key="sos.id || sos.slug"
                                            class="group/avatar relative"
                                        >
                                            <IsfLink
                                                :to="sos.to"
                                                :aria-label="`${sos.name}${sos.position ? ' — ' + sos.position : ''}`"
                                                :title="`${sos.name}${sos.position ? ' (' + sos.position + ')' : ''}`"
                                                class="isf-avatar-square flex h-8 w-8 overflow-hidden border border-neutral-300 bg-[#0B1220] text-white font-ui font-bold text-[10px] items-center justify-center hover:shadow-md transition-shadow"
                                            >
                                                <img
                                                    v-if="sos.photoUrl && !failedAvatarSlides[`sos-${entry.key}-${sos.id}`]"
                                                    :src="sos.photoUrl"
                                                    :alt="sos.name"
                                                    :style="{ objectPosition: sos.focalPosition }"
                                                    class="h-full w-full object-cover"
                                                    loading="lazy"
                                                    @error="failedAvatarSlides[`sos-${entry.key}-${sos.id}`] = true"
                                                />
                                                <span v-else>{{ sos.initials }}</span>
                                            </IsfLink>
                                        </div>
                                        <IsfLink
                                            v-if="entry.extraSosokCount > 0"
                                            :to="entry.sosoks[3]?.to || entry.titleLink || '/sosok'"
                                            :title="`+${entry.extraSosokCount} sosok lainnya`"
                                            data-testid="insight-avatar-stack-extra"
                                            class="isf-avatar-square flex h-8 w-8 border border-neutral-300 bg-neutral-100 text-[#0B1220] font-ui font-extrabold text-[10px] items-center justify-center hover:bg-neutral-200 hover:shadow-sm transition-all"
                                        >
                                            +{{ entry.extraSosokCount }}
                                        </IsfLink>
                                    </div>
                                    <span class="font-ui text-[10px] font-medium text-neutral-500 whitespace-nowrap">
                                        {{ entry.sosoks.length }} Tokoh Terkait
                                    </span>
                                </div>
                            </figcaption>

                            <!-- Author / Analyst Byline (Kotak 1:1 konsisten dengan preview CMS) -->
                            <div
                                v-if="entry.slide.author"
                                class="mt-3 flex items-center gap-2.5 border-t border-neutral-100 pt-2.5"
                            >
                                <div class="isf-avatar-square h-8 w-8 aspect-square overflow-hidden border border-neutral-200 bg-neutral-100 shrink-0 flex items-center justify-center">
                                    <img
                                        v-if="entry.slide.author.avatar && !failedAvatarSlides[entry.key]"
                                        :src="entry.slide.author.avatar"
                                        :alt="entry.slide.author.name"
                                        class="h-full w-full object-cover"
                                        loading="lazy"
                                        @error="failedAvatarSlides[entry.key] = true"
                                    />
                                    <span
                                        v-else
                                        class="font-ui font-bold text-[11px] text-[#0B1220] select-none"
                                    >
                                        {{ getAuthorInitials(entry.slide) }}
                                    </span>
                                </div>
                                <div class="min-w-0">
                                    <p class="font-ui text-[12px] font-bold leading-tight text-[#0B1220] truncate">
                                        {{ entry.slide.author.name }}
                                    </p>
                                    <p v-if="entry.slide.author.role" class="font-ui text-[10px] leading-tight text-neutral-500 truncate mt-0.5">
                                        {{ entry.slide.author.role }}
                                    </p>
                                </div>
                            </div>

                            <!-- Seri Data Grafik: Mockup Baru (Bar Track Pill rounded-full, Kotak Mini-Avatar/Badge, Hover Highlight + Nilai Kanan) -->
                            <div class="mt-3.5 space-y-2 border-t border-neutral-200/80 pt-3">
                                <div
                                    v-for="(bar, bIdx) in entry.chart.bars"
                                    :key="`${bar.label}-${bIdx}`"
                                    class="isf-insight-row-item group p-2 -mx-2 rounded-lg hover:bg-neutral-50/90 transition-colors space-y-2"
                                >
                                    <div class="flex items-center justify-between gap-2.5">
                                        <div class="flex items-center gap-2.5 min-w-0 flex-1">
                                            <!-- Avatar/Inisial KOTAK 1:1 per baris -->
                                            <IsfLink
                                                v-if="bar.sosok && bar.sosok.to"
                                                :to="bar.sosok.to"
                                                :title="bar.sosok.name"
                                                class="isf-avatar-square h-7 w-7 overflow-hidden border border-neutral-300 bg-[#0B1220] text-white font-ui font-bold text-[10px] flex items-center justify-center shrink-0 hover:shadow-md transition-shadow"
                                            >
                                                <img
                                                    v-if="bar.sosok.photoUrl && !failedAvatarSlides[`row-${entry.key}-${bIdx}`]"
                                                    :src="bar.sosok.photoUrl"
                                                    :alt="bar.sosok.name"
                                                    :style="{ objectPosition: bar.sosok.focalPosition }"
                                                    class="h-full w-full object-cover"
                                                    loading="lazy"
                                                    @error="failedAvatarSlides[`row-${entry.key}-${bIdx}`] = true"
                                                />
                                                <span v-else>{{ bar.sosok.initials }}</span>
                                            </IsfLink>
                                            <div
                                                v-else
                                                class="isf-avatar-square h-7 w-7 text-white font-ui font-bold text-[10px] flex items-center justify-center shrink-0"
                                                :style="{ background: bar.avatarGradient }"
                                            >
                                                {{ bar.initials }}
                                            </div>

                                            <div class="min-w-0">
                                                <IsfLink
                                                    v-if="bar.sosok && bar.sosok.to"
                                                    :to="bar.sosok.to"
                                                    class="block font-ui text-[12px] sm:text-[13px] font-semibold text-[#0B1220] hover:text-isf-red transition-colors truncate"
                                                    :title="bar.label"
                                                >
                                                    {{ bar.label }}
                                                </IsfLink>
                                                <span
                                                    v-else
                                                    class="block font-ui text-[12px] sm:text-[13px] font-semibold text-[#0B1220] truncate"
                                                    :title="bar.label"
                                                >
                                                    {{ bar.label }}
                                                </span>
                                                <span
                                                    v-if="bar.roleLabel"
                                                    class="block font-ui text-[10px] sm:text-[11px] text-neutral-500 truncate leading-tight"
                                                >
                                                    {{ bar.roleLabel }}
                                                </span>
                                            </div>
                                        </div>

                                        <span
                                            class="font-ui text-xs sm:text-sm font-extrabold tabular-nums whitespace-nowrap shrink-0 text-right"
                                            :class="bar.isTop ? 'text-isf-red' : 'text-[#0B1220]'"
                                        >
                                            {{ bar.display }}
                                        </span>
                                    </div>

                                    <!-- Bar Track Modern Mockup (h-2.5 rounded-full) -->
                                    <div class="isf-bar-track relative h-2.5 w-full rounded-full bg-neutral-200/85 overflow-hidden">
                                        <div
                                            class="isf-bar-fill h-full rounded-full transition-all duration-500 ease-out"
                                            :style="{ width: `${bar.pct}%`, background: bar.barGradient }"
                                        ></div>
                                    </div>

                                    <!-- Catatan baris hanya tampil pada tampilan detail -->
                                    <p
                                        v-if="detailed && bar.rowNote"
                                        data-testid="insight-row-note"
                                        class="font-ui text-[11px] text-neutral-600 leading-snug pl-2.5 border-l-2 border-isf-red/40"
                                    >
                                        {{ bar.rowNote }}
                                    </p>
                                </div>
                            </div>
                        </div>

                        <!-- Footer: Equalizer + ISF INSIGHT + Badge (tanpa teks link/judul sumber di bawahnya) -->
                        <div class="mt-4 border-t border-neutral-200/80 pt-3">
                            <div class="flex items-center justify-between gap-2">
                                <div class="flex items-center gap-2 min-w-0">
                                    <div class="flex items-end gap-[2px] h-3.5 shrink-0" aria-hidden="true">
                                        <span class="w-[2px] h-1.5 bg-neutral-400"></span>
                                        <span class="w-[2px] h-2.5 bg-neutral-400"></span>
                                        <span class="w-[2px] h-3 bg-neutral-500"></span>
                                        <span class="w-[2px] h-2 bg-neutral-400"></span>
                                        <span class="w-[2px] h-3.5 bg-isf-red"></span>
                                        <span class="w-[2px] h-2.5 bg-isf-red"></span>
                                        <span class="w-[2px] h-1.5 bg-neutral-400"></span>
                                    </div>

                                    <span class="font-ui font-black text-[11.5px] tracking-wider text-[#0B1220] uppercase whitespace-nowrap">
                                        ISF <span class="font-normal text-neutral-500">INSIGHT</span>
                                    </span>
                                </div>

                                <span
                                    :data-testid="entry.idx === activeIndex ? 'insight-source-badge' : undefined"
                                    :class="[
                                        'isf-pill-round shrink-0 px-2.5 py-0.5 rounded-full font-ui text-[9.5px] font-bold uppercase tracking-wider border',
                                        entry.isExternal
                                            ? 'bg-sky-50 text-sky-700 border-sky-200'
                                            : 'bg-red-50 text-isf-red border-red-200'
                                    ]"
                                >
                                    {{ getSourceBadgeLabel(entry.slide) }}
                                </span>
                            </div>
                        </div>
                    </div>

                    <!-- Screen reader accessible table -->
                    <div class="sr-only">
                        <table>
                            <caption>{{ entry.slide.title }}</caption>
                            <thead>
                                <tr>
                                    <th scope="col">Kategori</th>
                                    <th scope="col">Nilai</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="bar in entry.chart.bars" :key="bar.label">
                                    <td>{{ bar.label }}</td>
                                    <td>{{ bar.display }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </figure>
            </div>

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

            <!-- Tombol Arsip "Lihat semua" rata kanan tanpa border & tanpa panah, ukuran seragam -->
            <div v-if="showMoreButton" class="mt-2.5 flex justify-end">
                <IsfLink
                    :to="moreTo"
                    data-testid="more-insight-btn"
                    class="inline-flex items-center bg-transparent py-1 font-ui text-[12px] font-bold uppercase tracking-[0.12em] text-isf-red hover:text-isf-red-dark transition-colors focus-visible:outline-none focus-visible:ring-1 focus-visible:ring-isf-red whitespace-nowrap"
                >
                    <span>Lihat semua</span>
                </IsfLink>
            </div>
        </div>
    </div>
</template>
