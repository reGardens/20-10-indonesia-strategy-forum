<script setup>
/**
 * Detail Artikel publik — /artikel/{kategori}/{slug} (konten: GET /api/isf/artikel/{slug}, hanya status terbit).
 * URL lain (/artikel/{slug}, kategori salah) diganti ke URL kanonis data.path tanpa menambah riwayat.
 *
 * Identitas visual mengikuti Beranda: section berbingkai (isf-full-layer-section) dengan varian
 * accent (pita merah) / cream / navy, SectionHeading size="lg", padding sectionPad, ikon Tabler.
 *
 * Naskah (body) adalah HTML dari RichTextEditor CMS dan dirender dengan v-html, sama seperti
 * MediaDetailView. Konten hanya bisa ditulis oleh admin CMS (tidak ada input publik).
 */
import { computed, watch } from "vue";
import { useRoute, useRouter } from "vue-router";
import {
    IconCalendarEvent,
    IconUser,
} from "@tabler/icons-vue";
import {
    ArtikelSkeleton,
    FactBlock,
    ImagePlaceholder,
    IsfInsightSlider,
    IsfLink,
    IsfShareBar,
    SectionHeading,
    SosokTerkaitLinks,
    CardSaveLikeActions,
} from "@/Components/Isf";
import ErrorMessage from "@/Pages/Cms/components/shared/ErrorMessage.vue";
import { formatDate } from "@/Utils/formatters";
import { sanitizeHtml } from "@/Utils/sanitizeHtml";
import { getArtikel } from "@/api/services/isfPublicService";
import { useIsfContent } from "@/Composables/useIsfContent";

const route = useRoute();
const router = useRouter();

// = sectionPad di BerandaView / TokohProfileView.
const sectionPad = "px-3 lg:px-4 xl:px-[30px]";
const linkClass =
    "focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-isf-red focus-visible:ring-offset-2";

const { data, status, load } = useIsfContent(() =>
    getArtikel(route.params.slug),
);

const article = computed(() => data.value?.data ?? null);
const related = computed(() => data.value?.related ?? []);
const recent = computed(() => data.value?.recentArticles ?? []);
const factBlocks = computed(() => article.value?.factBlocks ?? []);
const hasBody = computed(() =>
    Boolean(
        String(article.value?.body ?? "")
            .replace(/<[^>]*>/g, "")
            .trim(),
    ),
);

const bacaJugaItems = computed(() =>
    Array.isArray(article.value?.bacaJuga) ? article.value.bacaJuga : [],
);

/**
 * Pisahkan HTML naskah artikel tepat setelah paragraf ke-2 untuk menyisipkan komponen "Baca juga".
 * Mendukung struktur <p> terpisah, wrapper tunggal (<div>/<article>), serta baris <br> tunggal (1x Enter / Shift+Enter)
 * maupun ganda (<br><br>) di dalam <p> atau <div> tanpa merusak tag inline seperti <span style="font-family: ...">.
 */
function splitHtmlAfterParagraph(html, paragraphCount = 2) {
    const clean = String(html || "");
    if (!clean) return { before: "", after: "" };

    const isMeaningfulNode = (node) => {
        if (!node) return false;
        if (node.nodeType === 3) return (node.textContent || "").trim() !== "";
        if (node.nodeType !== 1) return false;
        const text = (node.textContent || "").replace(/\u00a0/g, " ").trim();
        return text !== "" || Boolean(node.querySelector("img, video, iframe, table"));
    };

    const serializeNodes = (nodes) =>
        nodes
            .filter((n, idx) => {
                // Pangkas node kosong / spasi-only di awal dan akhir agar tidak menambah jarak kosong di sekitar Baca Juga.
                if (idx === 0 || idx === nodes.length - 1) {
                    return isMeaningfulNode(n);
                }
                if (n.nodeType === 1 && n.tagName.toLowerCase() === "p" && !isMeaningfulNode(n)) {
                    return false;
                }
                return true;
            })
            .map((n) => (n.nodeType === 1 ? n.outerHTML : n.textContent || ""))
            .join("");

    // Pecah elemen <p>/<div> yang mengandung <br> hanya saat menyisipkan Baca Juga,
    // lalu satukan kembali fragmen dengan <br> agar jeda baris asli tidak berubah menjadi margin paragraf penuh.
    const splitSingleBlockAtBr = (doc, node, remainingNeeded) => {
        const chunks = [[]];

        const walk = (child, wrappers) => {
            if (!child) return;
            if (child.nodeType === 1 && child.tagName.toLowerCase() === "br") {
                chunks.push([]);
                return;
            }
            if (child.nodeType === 1 && child.querySelector("br")) {
                const cloneShell = child.cloneNode(false);
                Array.from(child.childNodes).forEach((grandChild) => walk(grandChild, [...wrappers, cloneShell]));
                return;
            }
            let wrappedNode = child.cloneNode(true);
            for (let w = wrappers.length - 1; w >= 0; w--) {
                const wrapperClone = wrappers[w].cloneNode(false);
                wrapperClone.appendChild(wrappedNode);
                wrappedNode = wrapperClone;
            }
            chunks[chunks.length - 1].push(wrappedNode);
        };

        Array.from(node.childNodes).forEach((c) => walk(c, []));

        const nonEmptyChunks = chunks.filter((partNodes) => partNodes.some(isMeaningfulNode));
        if (nonEmptyChunks.length <= remainingNeeded) {
            return { chunksCount: nonEmptyChunks.length, split: null };
        }

        const buildContainer = (chunkSlice) => {
            const block = doc.createElement(node.tagName.toLowerCase() === "div" ? "p" : node.tagName.toLowerCase());
            Array.from(node.attributes || []).forEach((attr) => {
                block.setAttribute(attr.name, attr.value);
            });
            chunkSlice.forEach((partNodes, cIdx) => {
                if (cIdx > 0) block.appendChild(doc.createElement("br"));
                partNodes.forEach((pn) => block.appendChild(pn));
            });
            return block;
        };

        return {
            chunksCount: nonEmptyChunks.length,
            split: {
                beforeNode: buildContainer(nonEmptyChunks.slice(0, remainingNeeded)),
                afterNode: buildContainer(nonEmptyChunks.slice(remainingNeeded)),
            },
        };
    };

    if (typeof DOMParser !== "undefined") {
        try {
            const doc = new DOMParser().parseFromString(clean, "text/html");
            let nodes = Array.from(doc.body.childNodes);

            // Jika seluruh naskah terbungkus 1 container tunggal (<div>/<section>/<article>), buka ke dalam.
            while (
                nodes.filter((n) => n.nodeType === 1 || (n.nodeType === 3 && (n.textContent || "").trim() !== "")).length === 1
            ) {
                const onlyEl = nodes.find((n) => n.nodeType === 1);
                if (!onlyEl || !["div", "section", "article", "main"].includes(onlyEl.tagName.toLowerCase())) break;
                const inner = Array.from(onlyEl.childNodes);
                if (inner.filter((n) => n.nodeType === 1).length < 2 && !onlyEl.querySelector("br")) break;
                nodes = inner;
            }

            let pSeen = 0;
            let splitIdx = -1;
            const contentBlockTags = ["p", "blockquote", "ul", "ol", "pre", "div"];
            for (let i = 0; i < nodes.length; i++) {
                const node = nodes[i];
                if (
                    node.nodeType === 1 &&
                    contentBlockTags.includes(node.tagName.toLowerCase()) &&
                    isMeaningfulNode(node)
                ) {
                    if (
                        ["p", "div"].includes(node.tagName.toLowerCase()) &&
                        node.querySelector("br") &&
                        !node.querySelector("p, div, ul, ol, blockquote, table, h1, h2, h3, h4, h5, h6")
                    ) {
                        const brResult = splitSingleBlockAtBr(doc, node, paragraphCount - pSeen);
                        if (brResult.split) {
                            const beforeList = [...nodes.slice(0, i), brResult.split.beforeNode];
                            const afterList = [brResult.split.afterNode, ...nodes.slice(i + 1)];
                            return {
                                before: serializeNodes(beforeList),
                                after: serializeNodes(afterList),
                            };
                        }
                        pSeen += brResult.chunksCount;
                    } else {
                        pSeen++;
                    }
                    if (pSeen >= paragraphCount) {
                        const hasTrailingContent = nodes.slice(i + 1).some(isMeaningfulNode);
                        if (hasTrailingContent) {
                            splitIdx = i;
                        }
                        break;
                    }
                }
            }

            if (splitIdx !== -1) {
                return {
                    before: serializeNodes(nodes.slice(0, splitIdx + 1)),
                    after: serializeNodes(nodes.slice(splitIdx + 1)),
                };
            }

            // Fallback: blok non-empty apa pun (div/blockquote/list) jika tidak memakai <p> terpisah.
            const meaningfulIndices = [];
            for (let i = 0; i < nodes.length; i++) {
                const node = nodes[i];
                if (node.nodeType === 1 && !/^h[1-6]$/i.test(node.tagName) && isMeaningfulNode(node)) {
                    meaningfulIndices.push(i);
                }
            }
            if (meaningfulIndices.length >= paragraphCount + 1) {
                const idx = meaningfulIndices[paragraphCount - 1];
                return {
                    before: serializeNodes(nodes.slice(0, idx + 1)),
                    after: serializeNodes(nodes.slice(idx + 1)),
                };
            }
        } catch {
            // Fallback ke regex jika DOMParser tidak tersedia
        }
    }

    const closingRegex = /<\/p>/gi;
    let match;
    let count = 0;
    while ((match = closingRegex.exec(clean)) !== null) {
        count++;
        if (count === paragraphCount) {
            const idx = match.index + match[0].length;
            if (clean.slice(idx).replace(/<[^>]+>/g, "").trim() !== "") {
                return {
                    before: clean.slice(0, idx),
                    after: clean.slice(idx),
                };
            }
        }
    }

    // Fallback terakhir jika naskah disimpan sebagai 1 blok dengan pemisah <br> (tunggal maupun ganda)
    const brSplitRegex = /(<br\s*\/?>\s*)+/gi;
    let brMatch;
    let brCount = 0;
    while ((brMatch = brSplitRegex.exec(clean)) !== null) {
        const beforeText = clean.slice(0, brMatch.index).replace(/<[^>]+>/g, "").trim();
        if (!beforeText) continue;
        brCount++;
        if (brCount === paragraphCount) {
            const idx = brMatch.index + brMatch[0].length;
            if (clean.slice(idx).replace(/<[^>]+>/g, "").trim() !== "") {
                return {
                    before: clean.slice(0, brMatch.index),
                    after: clean.slice(idx),
                };
            }
        }
    }

    return { before: clean, after: "" };
}

/**
 * Hapus marker sisipan `[data-baca-juga]` dari HTML jika artikel belum menautkan artikel Baca Juga.
 */
function stripBacaJugaMarker(html) {
    return String(html || "").replace(/<div\b[^>]*data-baca-juga\b[^>]*>[\s\S]*?<\/div>/gi, "");
}

/**
 * Jika penulis menempatkan marker eksplisit `<div data-baca-juga="true">` di dalam RichTextEditor (Opsi B),
 * belah HTML persis pada posisi marker tersebut tanpa bergantung pada hitungan paragraf.
 */
function splitHtmlOnBacaJugaMarker(html) {
    const clean = String(html || "");
    if (!clean || !/data-baca-juga/i.test(clean)) return null;

    if (typeof DOMParser !== "undefined") {
        try {
            const doc = new DOMParser().parseFromString(clean, "text/html");
            const marker = doc.body.querySelector("[data-baca-juga]");
            if (marker) {
                let nodes = Array.from(doc.body.childNodes);
                while (nodes.length === 1 && nodes[0].nodeType === 1 && nodes[0] !== marker) {
                    const onlyEl = nodes[0];
                    if (!["div", "section", "article", "main"].includes(onlyEl.tagName.toLowerCase())) break;
                    nodes = Array.from(onlyEl.childNodes);
                }
                const markerIdx = nodes.findIndex(
                    (n) => n === marker || (n.nodeType === 1 && n.contains(marker)),
                );
                if (markerIdx !== -1) {
                    const serialize = (list) =>
                        list
                            .map((n) => (n.nodeType === 1 ? n.outerHTML : n.textContent || ""))
                            .join("");
                    let beforeHtml = serialize(nodes.slice(0, markerIdx));
                    let afterHtml = serialize(nodes.slice(markerIdx + 1));
                    const targetNode = nodes[markerIdx];
                    if (targetNode !== marker && targetNode.nodeType === 1) {
                        const markerRegex = /<div\b[^>]*data-baca-juga\b[^>]*>[\s\S]*?<\/div>/i;
                        const innerMatch = targetNode.outerHTML.match(markerRegex);
                        if (innerMatch && innerMatch.index !== undefined) {
                            beforeHtml += targetNode.outerHTML.slice(0, innerMatch.index);
                            afterHtml =
                                targetNode.outerHTML.slice(innerMatch.index + innerMatch[0].length) +
                                afterHtml;
                        }
                    }
                    return {
                        before: stripBacaJugaMarker(beforeHtml),
                        after: stripBacaJugaMarker(afterHtml),
                    };
                }
            }
        } catch {
            // Lanjut ke fallback regex
        }
    }

    const match = clean.match(/<div\b[^>]*data-baca-juga\b[^>]*>[\s\S]*?<\/div>/i);
    if (!match || match.index === undefined) return null;
    return {
        before: stripBacaJugaMarker(clean.slice(0, match.index)),
        after: stripBacaJugaMarker(clean.slice(match.index + match[0].length)),
    };
}

const bodyParts = computed(() => {
    const safeHtml = sanitizeHtml(article.value?.body || "");
    if (!bacaJugaItems.value.length) {
        return { before: stripBacaJugaMarker(safeHtml), after: "" };
    }
    const markerSplit = splitHtmlOnBacaJugaMarker(safeHtml);
    if (markerSplit) {
        return markerSplit;
    }
    return splitHtmlAfterParagraph(safeHtml, 2);
});

// Kategori artikel {key, title, to} untuk breadcrumb; arahkan langsung ke rubrik utama agar klik tidak kembali ke Beranda.
const kategori = computed(() => {
    const k = article.value?.kategori ?? null;
    if (!k) return null;
    const rubrikPathMap = {
        politik: "/politik",
        hukum: "/hukum",
        kebijakan: "/kebijakan-publik",
        opini: "/opini-publik",
        "opini-publik": "/opini-publik",
        survei: "/survei",
    };
    return {
        ...k,
        to: k.rubrikTo || rubrikPathMap[k.key] || k.to,
    };
});

const sectionLabel = computed(() =>
    String(kategori.value?.title || article.value?.category || "").trim(),
);
const showCategoryKicker = computed(() => {
    const cat = String(article.value?.category || "").trim().toLowerCase();
    const sec = sectionLabel.value.toLowerCase();
    return Boolean(cat && cat !== sec);
});

// Samakan URL dengan URL kanonis artikel (mis. /artikel/{slug} → /artikel/hukum/{slug}).
watch(
    () => article.value?.path,
    (path) => {
        if (path && path !== route.path) {
            router.replace({ path, query: route.query, hash: route.hash });
        }
    },
);

watch(
    () => article.value?.title,
    (title) => {
        if (title && typeof document !== "undefined") {
            document.title = `${title} · Indonesia Strategy Forum`;
        }
    },
);

// Muat ulang saat pindah antar artikel (instance komponen yang sama).
watch(
    () => route.params.slug,
    () => {
        load();
    },
    { immediate: true },
);
</script>

<template>
    <div
        class="isf-mobile-gutter mx-auto w-full max-w-[1920px] px-4 py-3 sm:px-6 sm:py-8 lg:py-10 md:px-8 xl:px-12"
    >
        <ArtikelSkeleton v-if="status === 'loading'" variant="artikel" />

        <div v-else-if="status === 'error'" class="mx-auto max-w-3xl py-16">
            <ErrorMessage
                message="Artikel gagal dimuat. Periksa koneksi Anda lalu coba lagi."
                retryable
                @retry="load"
            />
        </div>

        <div
            v-else-if="status === 'not-found' || !article"
            class="py-16 text-center"
        >
            <h1 class="isf-headline font-headline text-2xl">
                Artikel tidak ditemukan
            </h1>
            <p class="mt-2 text-neutral-600">
                Artikel yang Anda cari tidak tersedia atau belum diterbitkan.
            </p>
            <router-link
                to="/beranda"
                class="mt-4 inline-block rounded-sm font-semibold text-isf-red-dark underline underline-offset-2 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-isf-red"
            >
                Kembali ke Beranda
            </router-link>
        </div>

        <div v-else class="space-y-4 sm:space-y-8 lg:space-y-10">
            <!-- Breadcrumb (Beranda / Kategori / Detail Artikel — berlaku semua viewport) -->
            <nav aria-label="Breadcrumb" class="isf-col-head !min-h-0 py-1.5 sm:py-2">
                <ol
                    class="flex min-w-0 flex-wrap items-center gap-x-2 gap-y-1 font-ui text-[12px] font-bold uppercase tracking-[0.12em]"
                >
                    <li>
                        <router-link
                            to="/beranda"
                            :class="[
                                linkClass,
                                'text-neutral-600 hover:text-isf-red',
                            ]"
                        >
                            Beranda
                        </router-link>
                    </li>
                    <li aria-hidden="true" class="text-neutral-400">/</li>
                    <li v-if="kategori">
                        <router-link
                            :to="kategori.to"
                            :class="[
                                linkClass,
                                'text-neutral-700 hover:text-isf-red',
                            ]"
                        >
                            {{ kategori.title }}
                        </router-link>
                    </li>
                    <li v-else class="text-neutral-700">
                        {{ article.category }}
                    </li>
                    <li aria-hidden="true" class="text-neutral-400">/</li>
                    <li class="text-isf-red" aria-current="page">
                        Detail Artikel
                    </li>
                </ol>
            </nav>

            <div class="grid grid-cols-1 gap-12 lg:grid-cols-12 lg:items-start">
                <div class="isf-full-layer-sections min-w-0 lg:col-span-8">
                    <!-- Artikel: section berbingkai dengan pita merah (= pilar Politik di Beranda) -->
                    <article
                        aria-labelledby="judul-artikel"
                        class="isf-full-layer-section isf-full-layer-section--accent"
                    >
                        <SectionHeading
                            :title="kategori?.title || article.category"
                            size="lg"
                            :class="sectionPad"
                        />

                        <header :class="['py-4 lg:py-5', sectionPad]">
                            <span v-if="showCategoryKicker" class="isf-kicker">{{ article.category }}</span>
                            <h1
                                id="judul-artikel"
                                :class="[
                                    'isf-headline font-headline font-bold text-[24px] !leading-none sm:text-[38px] xl:text-[44px]',
                                    showCategoryKicker ? 'mt-1' : 'mt-0',
                                ]"
                            >
                                {{ article.title }}
                            </h1>
                            <p
                                v-if="article.summary"
                                class="mt-3 font-serif text-[14px] leading-[1.45] text-neutral-600 sm:text-[18px]"
                            >
                                {{ article.summary }}
                            </p>

                            <div
                                class="mt-5 flex flex-wrap items-center justify-between gap-x-6 gap-y-3 border-y border-neutral-300 py-3"
                            >
                                <p
                                    class="isf-byline flex flex-wrap items-center gap-x-3 gap-y-1"
                                >
                                    <span
                                        class="inline-flex items-center gap-1"
                                    >
                                        <IconUser
                                            class="h-4 w-4"
                                            aria-hidden="true"
                                        />
                                        <span
                                            ><strong>{{ article.author.name }}</strong
                                            ><template v-if="article.author.role"
                                                >, {{ article.author.role }}</template
                                            ></span
                                        >
                                    </span>
                                    <time
                                        v-if="article.publishedAt"
                                        :datetime="article.publishedAt"
                                        class="inline-flex items-center gap-1"
                                    >
                                        <IconCalendarEvent
                                            class="h-4 w-4"
                                            aria-hidden="true"
                                        />
                                        {{ formatDate(article.publishedAt) }}
                                    </time>
                                </p>

                                <div class="flex flex-wrap items-center gap-3">
                                    <CardSaveLikeActions
                                        item-type="artikel"
                                        :item-id="article.id"
                                        :item-slug="article.slug"
                                        :item-to="article.path"
                                        size="sm"
                                        show-labels
                                    />
                                    <IsfShareBar
                                        :title="article.title"
                                        label="Bagikan artikel"
                                    />
                                </div>
                            </div>
                            <SosokTerkaitLinks
                                :items="article.relatedTokoh"
                                variant="detail"
                                :max-items="0"
                            />
                        </header>

                        <figure v-if="article.imageUrl" :class="['m-0', sectionPad]">
                            <ImagePlaceholder
                                :label="article.imageAlt"
                                :src="article.imageUrl"
                                aspect="news"
                                priority
                            />
                        </figure>

                        <div :class="['py-6 lg:py-8', sectionPad]">
                            <div
                                v-if="hasBody"
                                class="w-full"
                                data-testid="artikel-body"
                            >
                                <div
                                    class="isf-article-body w-full"
                                    v-html="bodyParts.before"
                                ></div>

                                <!-- Komponen Baca Juga di antara paragraf ke-2 & ke-3 (gaya DetikNews + merah identitas ISF) -->
                                <aside
                                    v-if="bacaJugaItems.length > 0"
                                    aria-label="Baca juga"
                                    data-testid="artikel-baca-juga"
                                    class="my-4 border-l-4 border-isf-red bg-neutral-50/90 px-4 py-3"
                                >
                                    <p class="font-ui text-[11px] font-bold uppercase tracking-[0.08em] text-neutral-600 mb-1.5">
                                        Baca juga:
                                    </p>
                                    <ul class="space-y-1.5">
                                        <li
                                            v-for="bj in bacaJugaItems.slice(0, 1)"
                                            :key="bj.id || bj.slug"
                                        >
                                            <IsfLink
                                                :to="bj.to"
                                                :class="[linkClass, 'font-headline text-[16px] sm:text-[18px] font-bold leading-snug text-isf-red hover:text-isf-red-dark hover:underline inline-block']"
                                            >
                                                {{ bj.title }}
                                            </IsfLink>
                                        </li>
                                    </ul>
                                </aside>

                                <div
                                    v-if="bodyParts.after"
                                    class="isf-article-body w-full"
                                    v-html="bodyParts.after"
                                ></div>
                            </div>
                            <p
                                v-else
                                class="font-serif text-[17px] leading-[1.6] text-neutral-600"
                            >
                                Naskah lengkap artikel ini belum tersedia.
                            </p>

                            <!-- ISF Insight terkait artikel (kondisional satu arah via article_id) -->
                            <div
                                v-if="article.insight"
                                data-testid="artikel-insight"
                                class="mt-6 pt-5 border-t border-neutral-200"
                            >
                                <IsfInsightSlider
                                    :insights="[article.insight]"
                                    :hide-description="false"
                                    :hide-title-link="true"
                                    :hide-read-more-link="true"
                                    :hide-footer-link="true"
                                    :detailed="true"
                                    cell-pad="px-0"
                                />
                            </div>

                            <!-- Tags Artikel -->
                            <div
                                v-if="article.tags && article.tags.length > 0"
                                class="mt-6 pt-5 border-t border-neutral-200 flex flex-wrap items-center gap-2"
                                data-testid="artikel-tags"
                            >
                                <span class="font-ui text-[11px] font-bold uppercase tracking-[0.1em] text-neutral-500 mr-1">
                                    Tags:
                                </span>
                                <IsfLink
                                    v-for="tag in article.tags"
                                    :key="tag.id || tag.slug"
                                    :to="`/pencarian?q=${encodeURIComponent(tag.name)}`"
                                    class="inline-flex items-center px-2.5 py-1 text-xs font-ui font-semibold border border-neutral-300 bg-neutral-50 text-neutral-800 hover:bg-isf-red hover:text-white hover:border-isf-red transition-colors"
                                >
                                    #{{ tag.name }}
                                </IsfLink>
                            </div>
                        </div>
                    </article>

                    <!-- Fakta Kunci: krem (= baris Sorotan / Indeks Tokoh) -->
                    <section
                        v-if="factBlocks.length"
                        aria-labelledby="fakta-kunci"
                        class="isf-full-layer-section isf-full-layer-section--cream"
                    >
                        <SectionHeading
                            id="fakta-kunci"
                            title="Fakta Kunci"
                            size="lg"
                            :class="sectionPad"
                        />
                        <div
                            :class="[
                                'grid grid-cols-1 gap-4 py-5 sm:grid-cols-2 lg:py-6',
                                sectionPad,
                            ]"
                        >
                            <FactBlock
                                v-for="(fact, idx) in factBlocks"
                                :key="idx"
                                :claim="fact.claim"
                                :source-url="fact.sourceUrl"
                                :source-title="fact.sourceTitle"
                                :source-date="fact.sourceDate"
                                class="border border-neutral-300 p-4"
                            />
                        </div>
                    </section>

                    <!-- Artikel Terkait: navy (= pilar Hukum di Beranda) -->
                    <section
                        v-if="related.length"
                        aria-labelledby="artikel-terkait"
                        class="isf-full-layer-section isf-full-layer-section--navy"
                    >
                        <SectionHeading
                            id="artikel-terkait"
                            :title="`Artikel Terkait`"
                            size="lg"
                            :class="sectionPad"
                        />
                        <div class="grid grid-cols-1 sm:grid-cols-3">
                            <article
                                v-for="item in related"
                                :key="item.slug"
                                class="isf-card-hover group flex flex-col min-w-0 border-b border-neutral-300 px-3 py-4 last:border-b-0 sm:border-b-0 sm:border-r sm:last:border-r-0 lg:px-4 lg:py-5 xl:px-[30px]"
                            >
                                <IsfLink :to="item.to" :class="[linkClass, 'block']">
                                    <ImagePlaceholder
                                        :label="item.imageAlt"
                                        :src="item.imageUrl || ''"
                                        aspect="photo"
                                        bare
                                    />
                                </IsfLink>
                                <span class="isf-kicker mt-3">{{
                                    item.category
                                }}</span>
                                <h3
                                    class="isf-headline mt-1 text-[17px] leading-none group-hover:text-isf-red xl:text-[19px]"
                                >
                                    <IsfLink :to="item.to" :class="[linkClass, 'block']">
                                        {{ item.title }}
                                    </IsfLink>
                                </h3>
                                <SosokTerkaitLinks
                                    :items="item.relatedTokoh"
                                    variant="compact"
                                    :max-items="2"
                                    class="hidden sm:flex mt-2"
                                />
                                <div class="mt-2 flex items-center justify-between gap-2">
                                    <time
                                        v-if="item.publishedAt"
                                        :datetime="item.publishedAt"
                                        class="isf-byline block"
                                        >{{ formatDate(item.publishedAt) }}</time
                                    >
                                    <div class="flex items-center gap-1.5 sm:hidden shrink-0 ml-auto">
                                        <SosokTerkaitLinks
                                            :items="item.relatedTokoh"
                                            mode="icon"
                                        />
                                        <CardSaveLikeActions
                                            item-type="artikel"
                                            :item-id="item.id"
                                            :item-slug="item.slug"
                                            :item-to="item.to"
                                            size="xs"
                                        />
                                    </div>
                                    <CardSaveLikeActions
                                        item-type="artikel"
                                        :item-id="item.id"
                                        :item-slug="item.slug"
                                        :item-to="item.to"
                                        size="xs"
                                        class="hidden sm:inline-flex shrink-0 ml-auto"
                                    />
                                </div>
                            </article>
                        </div>
                    </section>
                </div>

                <aside class="isf-full-layer-sections min-w-0 lg:col-span-4">
                    <!-- Terbaru -->
                    <section
                        aria-labelledby="artikel-terbaru"
                        class="isf-full-layer-section isf-full-layer-section--accent"
                    >
                        <SectionHeading
                            id="artikel-terbaru"
                            title="Terbaru"
                            size="lg"
                            :class="sectionPad"
                        />
                        <ul
                            v-if="recent.length"
                            :class="[
                                'divide-y divide-neutral-200 pb-2',
                                sectionPad,
                            ]"
                        >
                            <li v-for="item in recent" :key="item.slug">
                                <IsfLink
                                    :to="item.to"
                                    :class="[
                                        linkClass,
                                        'isf-card-hover group grid grid-cols-[6rem_minmax(0,1fr)] sm:grid-cols-[6.75rem_minmax(0,1fr)] items-start gap-3.5 py-3 px-2 -mx-2',
                                    ]"
                                >
                                    <ImagePlaceholder
                                        :label="item.imageAlt"
                                        :src="item.imageUrl || ''"
                                        aspect="square"
                                        bare
                                    />
                                    <span class="min-w-0 flex flex-col justify-start self-start -mt-0.5">
                                        <span class="isf-kicker block leading-none">{{
                                            item.category
                                        }}</span>
                                        <span
                                            class="isf-headline isf-headline--bold mt-1.5 block text-[17px] leading-snug group-hover:text-isf-red"
                                            >{{ item.title }}</span
                                        >
                                        <time
                                            v-if="item.publishedAt"
                                            :datetime="item.publishedAt"
                                            class="isf-byline isf-date mt-1 block"
                                            >{{
                                                formatDate(item.publishedAt)
                                            }}</time
                                        >
                                    </span>
                                </IsfLink>
                            </li>
                        </ul>
                        <p
                            v-else
                            :class="[
                                'py-5 text-sm text-neutral-600',
                                sectionPad,
                            ]"
                        >
                            Belum ada artikel lain.
                        </p>
                    </section>
                </aside>
            </div>
        </div>
    </div>
</template>
