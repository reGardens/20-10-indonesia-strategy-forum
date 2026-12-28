<script setup>
/**
 * Detail Infografik publik — /infografik/:slug (konten: GET /api/isf/infografik/{slug}, hanya status terbit).
 *
 * Disesuaikan dengan mockup landingpage (Gambar 2):
 * - Kartu utama aksen merah dengan kategori, judul besar, caption 1 baris, byline, & tombol salin tautan
 * - Visual infografik utuh (atau InfografikPosterMockup bila mockup_data tersedia) + fallback aman @error
 * - 3 tombol aksi sejajar tepat di bawah visual:
 *   1. Perbesar Gambar (Full Zoom)
 *   2. Unduh Gambar Resolusi Tinggi (PNG)
 *   3. Unduh Versi PDF
 * - Blok RINGKASAN & POIN UTAMA + blok SUMBER & RUJUKAN DATA
 * - Sidebar kanan "Infografik Lainnya"
 */
import { computed, ref, watch } from "vue";
import { useRoute } from "vue-router";
import { toPng } from "html-to-image";
import { jsPDF } from "jspdf";
import {
    IconArrowLeft,
    IconCalendarEvent,
    IconChartBar,
    IconDownload,
    IconFileTypePdf,
    IconZoomIn,
} from "@tabler/icons-vue";
import {
    ArtikelSkeleton,
    CategoryLabel,
    ImagePlaceholder,
    InfografikPosterMockup,
    IsfLink,
    IsfShareBar,
    SectionHeading,
} from "@/Components/Isf";
import ErrorMessage from "@/Pages/Cms/components/shared/ErrorMessage.vue";
import { formatDate } from "@/Utils/formatters";
import { sanitizeHtml } from "@/Utils/sanitizeHtml";
import { getInfografikDetail } from "@/api/services/isfPublicService";
import { useIsfContent } from "@/Composables/useIsfContent";

const route = useRoute();

const sectionPad = "px-3 lg:px-4 xl:px-[30px]";
const linkClass =
    "focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-isf-red focus-visible:ring-offset-2";

const VISUAL_TYPE_LABELS = {
    "peta-regulasi": "Peta Regulasi",
    "data-angka": "Data & Angka",
    linimasa: "Linimasa",
    "perbandingan-kebijakan": "Perbandingan Kebijakan",
};

const { data, status, load } = useIsfContent(() =>
    getInfografikDetail(route.params.slug),
);

const item = computed(() => data.value?.data ?? null);
const related = computed(() => data.value?.related ?? []);
const mainImageFailed = ref(false);
const lightboxOpen = ref(false);
const exportingPdf = ref(false);
const exportingPng = ref(false);
const mockupVisualRef = ref(null);

const hasSourceOrNotes = computed(() =>
    Boolean(
        item.value?.sourceName
        || item.value?.dataPeriod
        || item.value?.methodologyNote
        || item.value?.creditTeam
        || item.value?.curatorName
        || item.value?.visualType
        || (item.value?.issueLabels && item.value.issueLabels.length > 0),
    ),
);

const usePosterMockupFallback = computed(() =>
    Boolean(
        (!item.value?.imageUrl || mainImageFailed.value)
        && item.value?.mockupData?.columns?.length,
    ),
);

watch(
    () => item.value?.imageUrl,
    () => {
        mainImageFailed.value = false;
    },
);

watch(
    () => [item.value?.metaTitle, item.value?.title],
    ([metaTitle, title]) => {
        if (typeof document === "undefined") return;
        const resolved = metaTitle || (title ? `${title} · Infografik · Indonesia Strategy Forum` : "");
        if (resolved) {
            document.title = resolved;
        }
    },
);

watch(() => route.params.slug, () => {
    lightboxOpen.value = false;
    load();
}, { immediate: true });

async function resolveVisualDataUrl() {
    if (usePosterMockupFallback.value && mockupVisualRef.value) {
        return toPng(mockupVisualRef.value, { pixelRatio: 2, backgroundColor: "#ffffff" });
    }
    if (!item.value?.imageUrl) return null;

    return new Promise((resolve) => {
        const img = new Image();
        img.crossOrigin = "anonymous";
        img.onload = () => {
            try {
                const canvas = document.createElement("canvas");
                canvas.width = img.naturalWidth || 1200;
                canvas.height = img.naturalHeight || 900;
                const ctx = canvas.getContext("2d");
                if (!ctx) return resolve(null);
                ctx.fillStyle = "#ffffff";
                ctx.fillRect(0, 0, canvas.width, canvas.height);
                ctx.drawImage(img, 0, 0);
                resolve(canvas.toDataURL("image/png"));
            } catch {
                resolve(null);
            }
        };
        img.onerror = () => resolve(null);
        img.src = item.value.imageUrl;
    });
}

async function downloadHighResPng() {
    if (!item.value) return;
    exportingPng.value = true;
    try {
        const slug = item.value.slug || "infografik-isf";
        const dataUrl = await resolveVisualDataUrl();
        const a = document.createElement("a");
        a.href = dataUrl || item.value.imageUrl;
        a.download = `${slug}.png`;
        if (!dataUrl && item.value.imageUrl) {
            a.target = "_blank";
            a.rel = "noopener";
        }
        document.body.appendChild(a);
        a.click();
        document.body.removeChild(a);
    } finally {
        exportingPng.value = false;
    }
}

function stripHtmlTags(html) {
    if (!html) return "";
    if (typeof DOMParser !== "undefined") {
        const doc = new DOMParser().parseFromString(String(html), "text/html");
        return (doc.body.textContent || "").replace(/\s+/g, " ").trim();
    }
    return String(html).replace(/<[^>]+>/g, " ").replace(/\s+/g, " ").trim();
}

async function downloadPdf() {
    if (!item.value) return;
    exportingPdf.value = true;
    try {
        const doc = new jsPDF({ orientation: "portrait", unit: "mm", format: "a4" });
        const pageW = doc.internal.pageSize.getWidth();
        const margin = 15;
        const maxW = pageW - margin * 2;
        let y = 16;

        doc.setFont("helvetica", "bold");
        doc.setFontSize(9);
        doc.setTextColor(225, 6, 0);
        doc.text(String(item.value.categoryLabel || item.value.category || "INFOGRAFIK").toUpperCase(), margin, y);
        y += 6;

        doc.setFontSize(16);
        doc.setTextColor(17, 24, 39);
        const titleLines = doc.splitTextToSize(String(item.value.title || ""), maxW);
        doc.text(titleLines, margin, y);
        y += titleLines.length * 6.5;

        if (item.value.caption) {
            doc.setFont("helvetica", "normal");
            doc.setFontSize(10);
            doc.setTextColor(75, 85, 99);
            const capLines = doc.splitTextToSize(String(item.value.caption), maxW);
            doc.text(capLines, margin, y);
            y += capLines.length * 4.5 + 2;
        }

        doc.setFontSize(8.5);
        doc.setTextColor(107, 114, 128);
        doc.text(
            `${item.value.creditTeam || "Tim Data & Riset ISF"}${item.value.publishedAt ? `  •  ${formatDate(item.value.publishedAt)}` : ""}`,
            margin,
            y,
        );
        y += 6;

        const dataUrl = await resolveVisualDataUrl();
        if (dataUrl) {
            const props = doc.getImageProperties(dataUrl);
            const ratio = props.height && props.width ? props.height / props.width : 0.72;
            const imgH = Math.min(130, maxW * ratio);
            const imgW = imgH / ratio;
            const imgX = margin + (maxW - imgW) / 2;
            doc.addImage(dataUrl, "PNG", imgX, y, imgW, imgH);
            y += imgH + 8;
        }

        const plainSummary = stripHtmlTags(item.value.summaryBody);
        if (plainSummary) {
            if (y > 250) { doc.addPage(); y = 18; }
            doc.setFont("helvetica", "bold");
            doc.setFontSize(10);
            doc.setTextColor(17, 24, 39);
            doc.text("RINGKASAN & POIN UTAMA", margin, y);
            y += 5;
            doc.setFont("helvetica", "normal");
            doc.setFontSize(9.5);
            doc.setTextColor(55, 65, 81);
            const sumLines = doc.splitTextToSize(plainSummary, maxW);
            doc.text(sumLines, margin, y);
            y += sumLines.length * 4.5 + 6;
        }

        if (item.value.sourceName || item.value.dataPeriod || item.value.methodologyNote) {
            if (y > 265) { doc.addPage(); y = 18; }
            doc.setFont("helvetica", "bold");
            doc.setFontSize(9);
            doc.setTextColor(17, 24, 39);
            doc.text("SUMBER & RUJUKAN DATA:", margin, y);
            y += 4.5;
            doc.setFont("helvetica", "normal");
            doc.setFontSize(8.5);
            doc.setTextColor(75, 85, 99);
            const srcText = [
                item.value.sourceName,
                item.value.dataPeriod ? `Periode: ${item.value.dataPeriod}` : "",
                item.value.methodologyNote,
                item.value.creditTeam || "Tim Data & Riset ISF",
            ].filter(Boolean).join(" • ");
            const srcLines = doc.splitTextToSize(srcText, maxW);
            doc.text(srcLines, margin, y);
        }

        doc.save(`${item.value.slug || "infografik-isf"}.pdf`);
    } finally {
        exportingPdf.value = false;
    }
}
</script>

<template>
    <div
        class="isf-mobile-gutter mx-auto w-full max-w-[1920px] px-4 py-3 sm:px-6 sm:py-8 lg:py-10 md:px-8 xl:px-12"
    >
        <ArtikelSkeleton v-if="status === 'loading'" variant="infografik" />

        <div v-else-if="status === 'error'" class="mx-auto max-w-3xl py-16">
            <ErrorMessage
                message="Infografik gagal dimuat. Periksa koneksi Anda lalu coba lagi."
                retryable
                @retry="load"
            />
        </div>

        <div
            v-else-if="status === 'not-found' || !item"
            class="py-16 text-center"
        >
            <h1 class="isf-headline font-headline text-2xl">
                Infografik tidak ditemukan
            </h1>
            <p class="mt-2 text-neutral-600">
                Infografik yang Anda cari tidak tersedia atau belum
                diterbitkan.
            </p>
            <router-link
                to="/infografik"
                class="mt-4 inline-block rounded-sm font-semibold text-isf-red-dark underline underline-offset-2 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-isf-red"
            >
                Lihat semua infografik
            </router-link>
        </div>

        <div v-else class="space-y-4 sm:space-y-8 lg:space-y-10">
            <!-- Breadcrumb -->
            <nav aria-label="Breadcrumb" class="isf-col-head !min-h-0 py-1.5 sm:py-2">
                <ol
                    class="flex min-w-0 flex-wrap items-center gap-x-2 gap-y-1 font-ui text-[12px] font-bold uppercase tracking-[0.12em]"
                >
                    <li>
                        <router-link
                            to="/beranda"
                            :class="[
                                linkClass,
                                'inline-flex items-center gap-1 text-neutral-600 hover:text-isf-red',
                            ]"
                        >
                            <IconArrowLeft class="h-4 w-4" aria-hidden="true" />
                            Beranda
                        </router-link>
                    </li>
                    <li aria-hidden="true" class="text-neutral-400">/</li>
                    <li>
                        <router-link
                            to="/infografik"
                            :class="[
                                linkClass,
                                'text-neutral-600 hover:text-isf-red',
                            ]"
                        >
                            Infografik
                        </router-link>
                    </li>
                    <li aria-hidden="true" class="text-neutral-400">/</li>
                    <li aria-current="page">
                        <CategoryLabel
                            v-if="item.category"
                            :category="item.categoryLabel || item.category"
                            class="!text-[12px] !tracking-[0.12em]"
                        />
                        <span v-else class="text-isf-red">Detail</span>
                    </li>
                </ol>
            </nav>

            <div class="grid grid-cols-1 gap-8 lg:gap-10 lg:grid-cols-12 lg:items-start">
                <!-- Kiri: Infografik Utama (Gaya Gambar 2) -->
                <article
                    aria-labelledby="judul-infografik"
                    class="isf-full-layer-section isf-full-layer-section--accent min-w-0 lg:col-span-8 bg-white"
                >
                    <SectionHeading title="Infografik" size="lg" :class="sectionPad">
                        <template #action>
                            <IconChartBar
                                class="h-5 w-5 text-isf-red"
                                aria-hidden="true"
                            />
                        </template>
                    </SectionHeading>

                    <header :class="['py-4 lg:py-5', sectionPad]">
                        <div class="flex flex-wrap items-center gap-2">
                            <CategoryLabel
                                v-if="item.category"
                                :category="item.categoryLabel || item.category"
                            />
                            <span
                                v-if="item.visualType && VISUAL_TYPE_LABELS[item.visualType]"
                                class="px-2 py-0.5 rounded bg-neutral-100 border border-neutral-300 font-ui text-[10px] font-bold uppercase tracking-wider text-neutral-700"
                            >
                                {{ VISUAL_TYPE_LABELS[item.visualType] }}
                            </span>
                        </div>
                        <h1
                            id="judul-infografik"
                            class="isf-headline font-headline font-bold mt-1 text-[28px] leading-[1.1] sm:text-[36px] xl:text-[42px] text-neutral-950"
                        >
                            {{ item.title }}
                        </h1>
                        <p
                            v-if="item.caption || (item.alt && item.alt !== item.title)"
                            class="mt-2 font-serif text-[15px] leading-[1.45] text-neutral-600 sm:text-[17px]"
                        >
                            {{ item.caption || item.alt }}
                        </p>

                        <div
                            class="mt-4 flex flex-wrap items-center justify-between gap-x-6 gap-y-3 border-y border-neutral-200 py-3"
                        >
                            <p
                                class="isf-byline flex flex-wrap items-center gap-x-3 gap-y-1 text-xs"
                            >
                                <span class="font-bold uppercase tracking-wider text-neutral-900">
                                    {{ item.creditTeam || "Tim Data & Riset ISF" }}
                                </span>
                                <time
                                    v-if="item.publishedAt"
                                    :datetime="item.publishedAt"
                                    class="inline-flex items-center gap-1 text-neutral-500 uppercase tracking-wider"
                                >
                                    <IconCalendarEvent
                                        class="h-4 w-4"
                                        aria-hidden="true"
                                    />
                                    {{ formatDate(item.publishedAt) }}
                                </time>
                            </p>
                            <IsfShareBar
                                :title="item.title"
                                label="Salin Tautan"
                            />
                        </div>
                    </header>

                    <!-- Area Visual Infografik + 3 Tombol Aksi Sejajar (Gambar 2) -->
                    <div :class="['pb-6 space-y-4', sectionPad]">
                        <figure class="m-0 rounded-md border border-neutral-200 bg-[#f8fafc] overflow-hidden">
                            <div
                                v-if="usePosterMockupFallback"
                                ref="mockupVisualRef"
                                @click="lightboxOpen = true"
                                class="cursor-zoom-in"
                            >
                                <InfografikPosterMockup
                                    :category-label="String(item.categoryLabel || item.category || 'KEBIJAKAN PUBLIK').toUpperCase()"
                                    :title="item.title"
                                    :subtitle="item.mockupData.subtitle || item.caption"
                                    :columns="item.mockupData.columns"
                                    :source-text="item.sourceName"
                                    :credit-text="item.creditTeam"
                                />
                            </div>
                            <button
                                v-else-if="item.imageUrl && !mainImageFailed"
                                type="button"
                                @click="lightboxOpen = true"
                                class="group relative block w-full cursor-zoom-in focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-isf-red bg-white p-2 sm:p-3"
                                :aria-label="`Perbesar gambar infografik: ${item.title}`"
                            >
                                <img
                                    :src="item.imageUrl"
                                    :alt="item.alt || item.title"
                                    class="mx-auto block h-auto max-h-[82vh] w-auto max-w-full object-contain rounded-xs"
                                    fetchpriority="high"
                                    decoding="async"
                                    @error="mainImageFailed = true"
                                />
                            </button>
                            <ImagePlaceholder
                                v-else
                                :label="item.alt || item.title"
                                aspect="news"
                            />
                            <figcaption
                                v-if="item.caption"
                                class="border-t border-neutral-200 bg-white px-3 py-2 font-ui text-xs text-neutral-600"
                            >
                                {{ item.caption }}
                            </figcaption>
                        </figure>

                        <!-- 3 Tombol Aksi Sejajar (sesuai Gambar 2) -->
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5 sm:gap-3">
                            <button
                                type="button"
                                :disabled="!item.imageUrl && !usePosterMockupFallback"
                                @click="lightboxOpen = true"
                                class="inline-flex h-10 items-center justify-center gap-2 rounded-md border border-neutral-300 bg-white px-3 font-ui text-xs font-semibold text-neutral-800 hover:bg-neutral-50 hover:border-neutral-400 transition-colors disabled:opacity-40 cursor-pointer"
                            >
                                <IconZoomIn class="h-4 w-4 text-neutral-600 shrink-0" aria-hidden="true" />
                                <span>Perbesar Gambar (Full Zoom)</span>
                            </button>

                            <button
                                type="button"
                                :disabled="exportingPng || (!item.imageUrl && !usePosterMockupFallback)"
                                @click="downloadHighResPng"
                                class="inline-flex h-10 items-center justify-center gap-2 rounded-md border border-neutral-300 bg-white px-3 font-ui text-xs font-semibold text-neutral-800 hover:bg-neutral-50 hover:border-neutral-400 transition-colors disabled:opacity-40 cursor-pointer"
                            >
                                <IconDownload class="h-4 w-4 text-neutral-600 shrink-0" aria-hidden="true" />
                                <span>{{ exportingPng ? "Menyiapkan PNG..." : "Unduh Gambar Resolusi Tinggi (PNG)" }}</span>
                            </button>

                            <button
                                type="button"
                                :disabled="exportingPdf"
                                @click="downloadPdf"
                                class="inline-flex h-10 items-center justify-center gap-2 rounded-md border border-neutral-300 bg-white px-3 font-ui text-xs font-semibold text-neutral-800 hover:bg-neutral-50 hover:border-neutral-400 transition-colors disabled:opacity-40 cursor-pointer"
                            >
                                <IconFileTypePdf class="h-4 w-4 text-neutral-600 shrink-0" aria-hidden="true" />
                                <span>{{ exportingPdf ? "Membuat PDF..." : "Unduh Versi PDF" }}</span>
                            </button>
                        </div>

                        <!-- RINGKASAN & POIN UTAMA -->
                        <section
                            v-if="item.summaryBody"
                            aria-labelledby="ringkasan-infografik"
                            class="pt-4 border-t border-neutral-200 space-y-2.5"
                        >
                            <h2 id="ringkasan-infografik" class="font-ui text-xs font-extrabold uppercase tracking-[0.08em] text-neutral-900">
                                RINGKASAN &amp; POIN UTAMA
                            </h2>
                            <div
                                class="isf-prose prose prose-neutral max-w-none font-ui text-[13.5px] sm:text-[14px] leading-[1.65] text-neutral-800"
                                v-html="sanitizeHtml(item.summaryBody)"
                            ></div>
                        </section>

                        <!-- PANEL METADATA KURATOR & PENYUSUN -->
                        <div
                            v-if="item.curatorName || item.creditTeam"
                            class="rounded-md border border-neutral-200 bg-neutral-50/70 px-3.5 py-2.5 flex flex-wrap items-center justify-between gap-2 text-xs text-neutral-700"
                        >
                            <span>
                                <strong>Kredit Tim:</strong> {{ item.creditTeam || "Tim Editorial ISF" }}
                            </span>
                            <span v-if="item.curatorName">
                                <strong>Editor / Kurator / Penyusun:</strong> {{ item.curatorName }}
                            </span>
                        </div>

                        <!-- SUMBER & RUJUKAN DATA (panel abu-abu netral tipis) -->
                        <section
                            v-if="hasSourceOrNotes"
                            aria-labelledby="sumber-dan-catatan"
                            class="rounded-md border border-neutral-200 bg-neutral-50 p-3.5 sm:p-4 space-y-2"
                        >
                            <h2 id="sumber-dan-catatan" class="font-ui text-[11px] font-bold uppercase tracking-[0.08em] text-neutral-700">
                                SUMBER &amp; RUJUKAN DATA:
                            </h2>
                            <p class="font-ui text-xs text-neutral-700 leading-relaxed">
                                <span v-if="item.sourceName">{{ item.sourceName }}</span>
                                <span v-if="item.sourceName && item.dataPeriod"> • </span>
                                <span v-if="item.dataPeriod">Periode: {{ item.dataPeriod }}</span>
                                <span v-if="(item.sourceName || item.dataPeriod) && item.creditTeam"> • </span>
                                <span v-if="item.creditTeam">{{ item.creditTeam }}</span>
                            </p>
                            <p v-if="item.methodologyNote" class="font-ui text-[11.5px] text-neutral-600 leading-relaxed">
                                Catatan Metodologi: {{ item.methodologyNote }}
                            </p>
                            <div v-if="item.issueLabels && item.issueLabels.length" class="flex flex-wrap items-center gap-1.5 pt-1">
                                <span
                                    v-for="iss in item.issueLabels"
                                    :key="iss.slug"
                                    class="px-2 py-0.5 rounded bg-white border border-neutral-300 font-ui text-[11px] font-semibold text-neutral-800"
                                >
                                    {{ iss.nama }}
                                </span>
                            </div>
                        </section>

                        <!-- Relasi Artikel & Sosok Terkait (Fase 2) -->
                        <section
                            v-if="(item.relatedArticles && item.relatedArticles.length) || (item.relatedTokohs && item.relatedTokohs.length)"
                            class="pt-4 border-t border-neutral-200 space-y-4"
                        >
                            <div v-if="item.relatedArticles && item.relatedArticles.length" class="space-y-2">
                                <h2 class="font-ui text-xs font-extrabold uppercase tracking-[0.08em] text-isf-red">Artikel Terkait</h2>
                                <ul class="divide-y divide-neutral-200 border border-neutral-200 rounded-md overflow-hidden">
                                    <li v-for="art in item.relatedArticles" :key="art.slug">
                                        <IsfLink :to="art.to || `/artikel/${art.slug}`" class="flex items-center justify-between gap-3 p-3 hover:bg-neutral-50 transition-colors">
                                            <span class="font-headline text-sm font-bold text-neutral-900 hover:text-isf-red">{{ art.title }}</span>
                                            <span class="shrink-0 font-ui text-[10px] font-bold uppercase tracking-wider text-isf-red">Baca →</span>
                                        </IsfLink>
                                    </li>
                                </ul>
                            </div>

                            <div v-if="item.relatedTokohs && item.relatedTokohs.length" class="space-y-2">
                                <h2 class="font-ui text-xs font-extrabold uppercase tracking-[0.08em] text-isf-red">Sosok Terkait</h2>
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                    <IsfLink
                                        v-for="tk in item.relatedTokohs"
                                        :key="tk.slug"
                                        :to="tk.to || `/sosok/${tk.slug}`"
                                        class="isf-card-hover flex items-center gap-3 p-2.5 border border-neutral-200 rounded-md"
                                    >
                                        <div class="w-10 aspect-[4/5] shrink-0 overflow-hidden bg-neutral-100 border border-neutral-200 rounded-xs">
                                            <img
                                                v-if="tk.photo_url"
                                                :src="tk.photo_url"
                                                :alt="tk.name"
                                                :style="{ objectPosition: `${tk?.photo_focal?.x ?? 50}% ${tk?.photo_focal?.y ?? 18}%` }"
                                                class="w-full h-full object-cover"
                                                loading="lazy"
                                            />
                                        </div>
                                        <div class="min-w-0">
                                            <div class="text-xs font-bold text-neutral-900 truncate">{{ tk.name }}</div>
                                            <div class="text-[11px] text-neutral-500 truncate">{{ tk.position }}</div>
                                        </div>
                                    </IsfLink>
                                </div>
                            </div>
                        </section>
                    </div>
                </article>

                <!-- Kanan: Infografik Lainnya (Gambar 2) -->
                <aside class="isf-full-layer-sections min-w-0 lg:col-span-4">
                    <section
                        aria-labelledby="infografik-lainnya"
                        class="isf-full-layer-section isf-full-layer-section--cream"
                    >
                        <SectionHeading
                            id="infografik-lainnya"
                            title="Infografik Lainnya"
                            size="lg"
                            :class="sectionPad"
                        >
                            <template #action>
                                <IsfLink
                                    to="/infografik"
                                    :class="[
                                        linkClass,
                                        'font-ui text-[12px] font-bold uppercase tracking-[0.12em] text-isf-red hover:text-isf-red-dark',
                                    ]"
                                >
                                    Lihat semua
                                </IsfLink>
                            </template>
                        </SectionHeading>
                        <ul
                            v-if="related.length"
                            :class="['divide-y divide-neutral-200 pb-2', sectionPad]"
                        >
                            <li v-for="other in related" :key="other.slug">
                                <IsfLink
                                    :to="other.to"
                                    :class="[
                                        linkClass,
                                        'isf-card-hover group grid grid-cols-[5rem_minmax(0,1fr)] items-start gap-3 py-3 px-2 -mx-2',
                                    ]"
                                >
                                    <ImagePlaceholder
                                        :label="other.alt || other.title"
                                        :src="other.thumbnailUrl || other.imageUrl || ''"
                                        aspect="square"
                                        bare
                                        class="rounded-xs border border-neutral-200"
                                    />
                                    <span class="min-w-0">
                                        <CategoryLabel
                                            v-if="other.category"
                                            :category="other.categoryLabel || other.category"
                                        />
                                        <span
                                            class="isf-headline mt-1 block text-[15px] leading-snug font-bold text-neutral-900 group-hover:text-isf-red"
                                            >{{ other.title }}</span
                                        >
                                        <time
                                            v-if="other.publishedAt"
                                            :datetime="other.publishedAt"
                                            class="isf-byline isf-date mt-1 block text-neutral-500"
                                            >{{ formatDate(other.publishedAt) }}</time
                                        >
                                    </span>
                                </IsfLink>
                            </li>
                        </ul>
                        <p
                            v-else
                            :class="['py-5 text-sm text-neutral-600', sectionPad]"
                        >
                            Belum ada infografik lain.
                        </p>
                    </section>
                </aside>
            </div>
        </div>

        <!-- Lightbox Modal untuk Full Zoom -->
        <div
            v-if="lightboxOpen && item"
            class="fixed inset-0 z-50 flex items-center justify-center bg-black/90 backdrop-blur-xs p-3 sm:p-8"
            @click.self="lightboxOpen = false"
        >
            <div class="relative max-w-6xl w-full max-h-[92vh] flex flex-col bg-neutral-950 border border-neutral-800 shadow-2xl overflow-hidden">
                <div class="flex items-center justify-between px-5 py-3.5 border-b border-neutral-800 bg-neutral-900 text-white gap-4">
                    <div class="min-w-0">
                        <span class="text-[10px] font-bold uppercase tracking-wider text-isf-red">
                            {{ item.categoryLabel || item.category || "Infografik" }}
                        </span>
                        <h3 class="text-sm sm:text-base font-bold truncate">{{ item.title }}</h3>
                    </div>
                    <div class="flex items-center gap-2 shrink-0">
                        <button
                            type="button"
                            @click="downloadHighResPng"
                            class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full bg-isf-red hover:bg-isf-red-dark text-white text-xs font-bold transition-colors cursor-pointer"
                        >
                            <IconDownload class="h-3.5 w-3.5" aria-hidden="true" />
                            Unduh PNG
                        </button>
                        <button
                            type="button"
                            @click="lightboxOpen = false"
                            class="h-8 w-8 rounded-full bg-neutral-800 hover:bg-neutral-700 text-neutral-200 flex items-center justify-center font-bold cursor-pointer"
                            aria-label="Tutup lightbox"
                        >
                            ✕
                        </button>
                    </div>
                </div>
                <div class="flex-1 overflow-auto p-4 flex items-center justify-center bg-black/70">
                    <InfografikPosterMockup
                        v-if="usePosterMockupFallback"
                        :category-label="String(item.categoryLabel || item.category || 'KEBIJAKAN PUBLIK').toUpperCase()"
                        :title="item.title"
                        :subtitle="item.mockupData.subtitle || item.caption"
                        :columns="item.mockupData.columns"
                        :source-text="item.sourceName"
                        :credit-text="item.creditTeam"
                        class="max-w-4xl"
                    />
                    <img
                        v-else-if="item.imageUrl && !mainImageFailed"
                        :src="item.imageUrl"
                        :alt="item.alt || item.title"
                        class="max-w-full max-h-[78vh] object-contain"
                    />
                    <ImagePlaceholder
                        v-else
                        :label="item.alt || item.title"
                        aspect="news"
                        class="max-w-xl"
                    />
                </div>
            </div>
        </div>
    </div>
</template>
