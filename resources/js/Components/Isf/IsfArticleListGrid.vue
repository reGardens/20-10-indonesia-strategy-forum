<script setup>
/**
 * IsfArticleListGrid — Daftar artikel responsif:
 * - Mobile (< lg): Layout list vertikal dengan thumbnail persegi (1:1) di kiri & konten di kanan.
 * - Desktop (lg+): Grid 4 kolom bergaris dengan kartu gambar 4:3 di atas.
 * Digunakan bersama di PolitikView, HukumView, dan KebijakanPublikView.
 */
import ImagePlaceholder from "./ImagePlaceholder.vue";
import IsfLink from "./IsfLink.vue";
import SosokTerkaitLinks from "./SosokTerkaitLinks.vue";
import CardSaveLikeActions from "./CardSaveLikeActions.vue";
import { formatDate } from "@/Utils/formatters";

defineProps({
    items: {
        type: Array,
        required: true,
    },
    defaultAuthor: {
        type: String,
        default: "Tim Riset ISF",
    },
});
</script>

<template>
    <div>
        <!-- Mobile (< lg): Layout list dengan thumbnail kotak/persegi di kiri -->
        <div class="divide-y divide-neutral-200 lg:hidden">
            <article
                v-for="(item, idx) in items"
                :key="item.slug || item.id || idx"
                class="group px-3 py-3 hover:bg-neutral-50/80 transition-colors"
            >
                <div class="flex items-start gap-3">
                    <IsfLink
                        :to="item.to"
                        class="block relative w-20 shrink-0 aspect-square overflow-hidden bg-neutral-200"
                    >
                        <ImagePlaceholder
                            :label="item.imageAlt || item.title"
                            :src="item.imageUrl || ''"
                            aspect="square"
                            bare
                            :priority="idx === 0"
                            class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-500"
                        />
                    </IsfLink>
                    <div class="min-w-0 flex-1 flex flex-col">
                        <span
                            v-if="item.subcategory"
                            class="isf-kicker isf-kicker--compact text-isf-red block font-bold leading-none"
                        >
                            {{ item.subcategory }}
                        </span>
                        <h3
                            :class="[
                                'isf-headline isf-headline--bold text-[17px] leading-[1.2] group-hover:text-isf-red transition-colors line-clamp-3',
                                item.subcategory ? 'mt-0.5' : '',
                            ]"
                        >
                            <IsfLink :to="item.to">
                                {{ item.title }}
                            </IsfLink>
                        </h3>
                        <div
                            class="isf-byline isf-byline--compact mt-1.5 flex items-center justify-between gap-2 text-neutral-600"
                        >
                            <span class="min-w-0 truncate font-semibold text-neutral-700">
                                {{ item.author || defaultAuthor }}
                            </span>
                            <div class="flex items-center gap-1.5 shrink-0">
                                <time
                                    v-if="item.publishedAt"
                                    :datetime="item.publishedAt"
                                    class="isf-date shrink-0 font-semibold text-neutral-600"
                                >
                                    {{ formatDate(item.publishedAt) }}
                                </time>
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
                        </div>
                    </div>
                </div>
            </article>
        </div>

        <!-- Desktop (lg+): Grid 4 kolom -->
        <div class="hidden lg:block p-6 lg:p-8">
            <div class="grid grid-cols-4 gap-6">
                <article
                    v-for="(item, idx) in items"
                    :key="`desk-${item.slug || item.id || idx}`"
                    class="group flex flex-col justify-between bg-white hover:bg-neutral-50/80 border border-neutral-200/90 overflow-hidden transition-all duration-300 hover:shadow-md hover:border-isf-red/40"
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
                    <div class="p-4 lg:p-5 flex-1 flex flex-col justify-between space-y-3">
                        <div>
                            <span
                                v-if="item.subcategory"
                                class="isf-kicker isf-kicker--compact text-isf-red block font-bold leading-tight"
                            >
                                {{ item.subcategory }}
                            </span>
                            <h3
                                :class="[
                                    'isf-headline isf-headline--bold text-[18px] lg:text-[19px] leading-[1.22] group-hover:text-isf-red transition-colors line-clamp-3',
                                    item.subcategory ? 'mt-1.5' : '',
                                ]"
                            >
                                <IsfLink :to="item.to">
                                    {{ item.title }}
                                </IsfLink>
                            </h3>
                            <SosokTerkaitLinks
                                :items="item.relatedTokoh"
                                variant="card"
                                :max-items="2"
                                class="mt-2.5"
                            />
                        </div>
                        <div class="isf-byline isf-byline--compact pt-3 border-t border-neutral-100 flex items-center justify-between gap-2 text-neutral-600 mt-auto">
                            <span class="min-w-0 truncate font-semibold text-neutral-700">
                                {{ item.author || defaultAuthor }}
                            </span>
                            <div class="flex items-center gap-1.5 shrink-0">
                                <time
                                    v-if="item.publishedAt"
                                    :datetime="item.publishedAt"
                                    class="isf-date shrink-0 font-semibold text-neutral-600"
                                >
                                    {{ formatDate(item.publishedAt) }}
                                </time>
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
        </div>
    </div>
</template>
