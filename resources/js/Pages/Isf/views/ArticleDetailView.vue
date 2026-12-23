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
        class="isf-mobile-gutter w-full px-4 py-3 sm:px-6 sm:py-8 lg:py-10 md:px-8 xl:px-12"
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

                        <figure v-if="article.imageUrl" class="m-0">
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
                                class="isf-article-body w-full"
                                data-testid="artikel-body"
                                v-html="sanitizeHtml(article.body)"
                            ></div>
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
                                class="group flex flex-col min-w-0 border-b border-neutral-300 px-3 py-4 last:border-b-0 sm:border-b-0 sm:border-r sm:last:border-r-0 lg:px-4 lg:py-5 xl:px-[30px]"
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
                                        'group grid grid-cols-[6rem_minmax(0,1fr)] sm:grid-cols-[6.75rem_minmax(0,1fr)] items-start gap-3.5 py-3',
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
