<script setup>
/**
 * Halaman kategori artikel — /artikel/{kategori} (politik, hukum, kebijakan).
 * Konten: GET /api/isf/kategori/{kategori} (1 Sorotan Utama + 6 Artikel Terbaru; "Lihat lainnya" = 6 berikutnya).
 *
 * Identitas visual mengikuti Beranda: section berbingkai (accent pita merah / cream),
 * SectionHeading size="lg", padding sectionPad, grid bergaris, ikon Tabler.
 * Satu komponen dipakai ulang untuk semua kategori (route.params.kategori).
 */
import { computed, ref, watch } from "vue";
import { useRoute, useRouter } from "vue-router";
import { IconArrowLeft, IconClock, IconChevronDown } from "@tabler/icons-vue";
import {
    ArtikelSkeleton,
    ImagePlaceholder,
    IsfLink,
    SectionHeading,
    SosokTerkaitLinks,
    CardSaveLikeActions,
} from "@/Components/Isf";
import ErrorMessage from "@/Pages/Cms/components/shared/ErrorMessage.vue";
import { formatDate } from "@/Utils/formatters";
import { getKategori } from "@/api/services/isfPublicService";
import { useIsfContent } from "@/Composables/useIsfContent";

const route = useRoute();
const router = useRouter();

// = sectionPad di BerandaView / TokohProfileView / ArticleDetailView.
const sectionPad = "px-3 lg:px-4 xl:px-[30px]";
const linkClass =
    "focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-isf-red focus-visible:ring-offset-2";

const rubrikKey = computed(() => route.params.kategori || route.meta?.dynamicKategori);
const currentSubkategori = computed(() => route.params.subkategori || null);
const { data, status, load } = useIsfContent(() =>
    getKategori(rubrikKey.value, 0, 7, currentSubkategori.value),
);

// Artikel halaman berikutnya ("Muat lebih banyak") ditambahkan di bawah halaman pertama.
const extra = ref([]);
const extraMeta = ref(null);
const loadingMore = ref(false);
const moreError = ref(false);

const rubrik = computed(() => data.value?.kategori ?? null);
const items = computed(() => [...(data.value?.data ?? []), ...extra.value]);
const meta = computed(() => extraMeta.value ?? data.value?.meta ?? null);
const lead = computed(() => items.value[0] ?? null);
const rest = computed(() => items.value.slice(1));
const hasMore = computed(() => meta.value?.nextOffset != null);
const basePath = computed(() => rubrik.value?.rubrikTo || `/${rubrikKey.value}`);
const subkategoriList = computed(() => rubrik.value?.subkategori || []);
const activeSubkategoriName = computed(() => {
    if (!currentSubkategori.value) return null;
    const found = subkategoriList.value.find((s) => s.slug === currentSubkategori.value);
    return found?.name || currentSubkategori.value;
});

function navigateSubkategori(subSlug) {
    extra.value = [];
    extraMeta.value = null;
    moreError.value = false;
    if (!subSlug) {
        router.push({ path: basePath.value });
    } else {
        router.push({ path: `${basePath.value}/${subSlug}` });
    }
}

async function loadMore() {
    if (!hasMore.value || loadingMore.value) return;
    const key = rubrikKey.value;
    const sub = currentSubkategori.value;
    loadingMore.value = true;
    moreError.value = false;
    try {
        const res = await getKategori(key, meta.value.nextOffset, 6, sub);
        if (key !== rubrikKey.value || sub !== currentSubkategori.value) return;
        extra.value = [...extra.value, ...(res.data ?? [])];
        extraMeta.value = res.meta;
    } catch {
        moreError.value = true;
    } finally {
        loadingMore.value = false;
    }
}

watch(
    () => rubrik.value?.title,
    (title) => {
        if (title && typeof document !== "undefined") {
            document.title = `${title} · Indonesia Strategy Forum`;
        }
    },
);

// Pindah antar rubrik atau subkategori memakai instance komponen yang sama: reset lalu muat ulang.
watch(
    [rubrikKey, currentSubkategori],
    () => {
        extra.value = [];
        extraMeta.value = null;
        moreError.value = false;
        load();
    },
    { immediate: true },
);
</script>

<template>
    <div
        class="isf-mobile-gutter w-full px-4 py-3 sm:px-6 sm:py-8 lg:py-10 md:px-8 xl:px-12"
    >
        <ArtikelSkeleton v-if="status === 'loading'" variant="rubrik" />

        <div v-else-if="status === 'error'" class="mx-auto max-w-3xl py-16">
            <ErrorMessage
                message="Kategori gagal dimuat. Periksa koneksi Anda lalu coba lagi."
                retryable
                @retry="load"
            />
        </div>

        <div
            v-else-if="status === 'not-found' || !rubrik"
            class="py-16 text-center"
        >
            <h1 class="isf-headline font-headline text-2xl">
                Kategori tidak ditemukan
            </h1>
            <router-link
                to="/beranda"
                class="mt-4 inline-block rounded-sm font-semibold text-isf-red-dark underline underline-offset-2 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-isf-red"
            >
                Kembali ke Beranda
            </router-link>
        </div>

        <div v-else class="space-y-4 sm:space-y-8 lg:space-y-10">
            <header>
                <nav aria-label="Breadcrumb" class="isf-col-head !min-h-0 py-1.5 sm:py-2">
                    <ol
                        class="flex min-w-0 flex-wrap items-center gap-x-2 gap-y-1 font-ui text-[12px] font-bold uppercase tracking-[0.12em]"
                    >
                        <li>
                            <router-link
                        to="/beranda"
                        :class="[
                            linkClass,
                            'inline-flex items-center gap-1 font-ui text-[12px] font-bold uppercase tracking-[0.12em] text-neutral-600 hover:text-isf-red',
                        ]"
                    >
                        <IconArrowLeft class="h-4 w-4" aria-hidden="true" />
                        Beranda
                            </router-link>
                        </li>
                        <li aria-hidden="true" class="text-neutral-400">/</li>
                        <li :class="activeSubkategoriName ? 'text-neutral-600' : 'text-isf-red'" :aria-current="activeSubkategoriName ? undefined : 'page'">
                            <router-link v-if="activeSubkategoriName" :to="basePath" class="hover:text-isf-red">
                                {{ rubrik.label }}
                            </router-link>
                            <template v-else>{{ rubrik.label }}</template>
                        </li>
                        <template v-if="activeSubkategoriName">
                            <li aria-hidden="true" class="text-neutral-400">/</li>
                            <li class="text-isf-red" aria-current="page">{{ activeSubkategoriName }}</li>
                        </template>
                    </ol>
                </nav>
                <h1
                    class="isf-headline isf-rubrik-hero-title mt-4 font-headline text-[32px] leading-[1.1] sm:text-[42px]"
                >
                    {{ rubrik.title }}
                </h1>
                <p
                    class="mt-2 max-w-3xl font-serif text-[16px] leading-[1.5] text-neutral-600 sm:text-[18px] line-clamp-3"
                >
                    {{ rubrik.description }}
                </p>
                <div
                    v-if="subkategoriList.length > 0"
                    class="mt-4 flex flex-wrap items-center gap-2"
                    role="tablist"
                    aria-label="Filter Subkategori"
                >
                    <button
                        type="button"
                        @click="navigateSubkategori(null)"
                        :class="[
                            'px-3 py-1.5 text-xs font-ui font-bold uppercase tracking-wider border transition-colors cursor-pointer',
                            !currentSubkategori
                                ? 'bg-isf-red text-white border-isf-red'
                                : 'bg-white text-neutral-700 border-neutral-300 hover:border-isf-red hover:text-isf-red',
                        ]"
                    >
                        Semua
                    </button>
                    <button
                        v-for="sub in subkategoriList"
                        :key="sub.slug"
                        type="button"
                        @click="navigateSubkategori(sub.slug)"
                        :class="[
                            'px-3 py-1.5 text-xs font-ui font-bold uppercase tracking-wider border transition-colors cursor-pointer',
                            currentSubkategori === sub.slug
                                ? 'bg-isf-red text-white border-isf-red'
                                : 'bg-white text-neutral-700 border-neutral-300 hover:border-isf-red hover:text-isf-red',
                        ]"
                    >
                        {{ sub.name }}
                    </button>
                </div>
            </header>

            <p
                v-if="!lead"
                class="border border-dashed border-neutral-300 py-16 text-center text-sm text-neutral-600"
            >
                Belum ada artikel yang diterbitkan di kategori ini.
            </p>

            <div v-else class="isf-full-layer-sections">
                <!-- Sorotan Utama: pita merah (= pilar Politik di Beranda), 60/40 -->
                <section
                    aria-labelledby="rubrik-utama"
                    class="isf-full-layer-section isf-full-layer-section--accent"
                >
                    <SectionHeading
                        id="rubrik-utama"
                        title="Sorotan Utama"
                        size="lg"
                        :class="sectionPad"
                    />
                    <div
                        :class="[
                            'group grid grid-cols-1 gap-5 py-5 lg:grid-cols-12 lg:gap-8 lg:py-6',
                            sectionPad,
                        ]"
                    >
                        <IsfLink
                            :to="lead.to"
                            :class="[linkClass, 'block lg:col-span-7']"
                        >
                            <ImagePlaceholder
                                :label="lead.imageAlt"
                                :src="lead.imageUrl || ''"
                                aspect="news"
                                priority
                            />
                        </IsfLink>
                        <div class="min-w-0 lg:col-span-5">
                            <span class="isf-kicker">{{ lead.category }}</span>
                            <IsfLink
                                :to="lead.to"
                                :class="[
                                    linkClass,
                                    'isf-headline font-headline font-bold mt-1 block text-[28px] leading-[1.08] group-hover:text-isf-red sm:text-[34px]',
                                ]"
                                >{{ lead.title }}</IsfLink
                            >
                            <span
                                v-if="lead.summary"
                                class="mt-3 block font-serif text-[16px] leading-[1.55] text-neutral-600 line-clamp-2"
                                >{{ lead.summary }}</span
                            >
                            <SosokTerkaitLinks
                                :items="lead.relatedTokoh"
                                variant="card"
                                :max-items="3"
                                class="hidden lg:flex mt-3"
                            />
                            <div class="mt-4 flex items-center justify-between gap-2">
                                <span
                                    class="isf-byline flex flex-wrap items-center gap-x-3 gap-y-1"
                                >
                                    <strong>{{ lead.author }}</strong>
                                    <time
                                        v-if="lead.publishedAt"
                                        :datetime="lead.publishedAt"
                                        >{{ formatDate(lead.publishedAt) }}</time
                                    >
                                    <span
                                        v-if="lead.readingMinutes"
                                        class="inline-flex items-center gap-1"
                                    >
                                        <IconClock
                                            class="h-4 w-4"
                                            aria-hidden="true"
                                        />
                                        {{ lead.readingMinutes }} menit baca
                                    </span>
                                </span>
                                <div class="flex items-center gap-1.5 shrink-0 ml-auto">
                                    <SosokTerkaitLinks
                                        :items="lead.relatedTokoh"
                                        mode="icon"
                                        class="lg:hidden"
                                    />
                                    <CardSaveLikeActions
                                        item-type="artikel"
                                        :item-id="lead.id"
                                        :item-slug="lead.slug"
                                        :item-to="lead.to"
                                        size="xs"
                                    />
                                </div>
                            </div>
                        </div>
                    </div>
                </section>

                <!-- Artikel lainnya: krem, grid 4 kolom bergaris (= pilar Hukum di Beranda) -->
                <section
                    v-if="rest.length"
                    aria-labelledby="rubrik-terbaru"
                    class="isf-full-layer-section isf-full-layer-section--cream"
                >
                    <SectionHeading
                        id="rubrik-terbaru"
                        title="Artikel Terbaru"
                        size="lg"
                        :class="sectionPad"
                    >
                        <template v-if="meta" #eyebrow
                            >{{ meta.total }} artikel</template
                        >
                    </SectionHeading>
                    <!-- 2 kolom: gambar persegi di kiri, judul + ringkasan + tanggal di kanan -->
                    <div class="grid grid-cols-1 lg:grid-cols-2">
                        <article
                            v-for="item in rest"
                            :key="item.slug"
                            class="group grid min-w-0 grid-cols-[5rem_minmax(0,1fr)] items-start gap-3 border-b border-neutral-300 px-3 py-3 sm:grid-cols-[7.5rem_minmax(0,1fr)] sm:gap-5 lg:px-4 lg:py-5 xl:px-[30px] lg:[&:nth-child(odd)]:border-r"
                        >
                            <IsfLink :to="item.to" :class="[linkClass, 'block']">
                                <ImagePlaceholder
                                    :label="item.imageAlt"
                                    :src="item.imageUrl || ''"
                                    aspect="square"
                                    bare
                                />
                            </IsfLink>
                            <div class="min-w-0 flex flex-col">
                                <span class="isf-kicker isf-kicker--compact">{{
                                    item.category
                                }}</span>
                                <IsfLink
                                    :to="item.to"
                                    :class="[
                                        linkClass,
                                        'isf-headline isf-headline--bold mt-0.5 block text-[17px] leading-[1.2] group-hover:text-isf-red sm:mt-1 sm:text-[19px] xl:text-[22px] line-clamp-3',
                                    ]"
                                    >{{ item.title }}</IsfLink
                                >
                                <SosokTerkaitLinks
                                    :items="item.relatedTokoh"
                                    variant="compact"
                                    :max-items="2"
                                    class="hidden lg:flex mt-1.5"
                                />
                                <div class="mt-1.5 sm:mt-2 flex items-center justify-between gap-2">
                                    <time
                                        v-if="item.publishedAt"
                                        :datetime="item.publishedAt"
                                        class="isf-byline isf-date block"
                                        >{{ formatDate(item.publishedAt) }}</time
                                    >
                                    <div class="flex items-center gap-1.5 shrink-0 ml-auto">
                                        <SosokTerkaitLinks
                                            :items="item.relatedTokoh"
                                            mode="icon"
                                            class="lg:hidden"
                                        />
                                        <CardSaveLikeActions
                                            item-type="artikel"
                                            :item-id="item.id"
                                            :item-slug="item.slug"
                                            :item-to="item.to"
                                            size="xs"
                                        />
                                    </div>
                                </div>
                            </div>
                        </article>
                    </div>
                    <div
                        v-if="hasMore || moreError"
                        :class="[
                            'flex flex-col items-center gap-2 py-5',
                            sectionPad,
                        ]"
                    >
                        <button
                            v-if="hasMore"
                            type="button"
                            :disabled="loadingMore"
                            :class="[
                                linkClass,
                                'inline-flex min-h-10 items-center gap-1.5 border border-neutral-300 bg-white px-4 py-2 font-ui text-[12px] font-bold uppercase tracking-[0.12em] text-neutral-800 hover:border-isf-red hover:text-isf-red disabled:opacity-60',
                            ]"
                            @click="loadMore"
                        >
                            <IconChevronDown
                                class="h-4 w-4"
                                aria-hidden="true"
                            />
                            {{
                                loadingMore ? "Memuat…" : "Lihat lainnya"
                            }}
                        </button>
                        <p
                            v-if="moreError"
                            class="text-sm text-isf-red-dark"
                            role="alert"
                        >
                            Gagal memuat artikel berikutnya. Coba lagi.
                        </p>
                    </div>
                </section>
            </div>
        </div>
    </div>
</template>
