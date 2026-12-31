<script setup>
import { computed } from 'vue'
import { IconUser } from '@tabler/icons-vue'
import CardSaveLikeActions from '@/Components/Isf/CardSaveLikeActions.vue'
import { tokohFocalPosition } from '@/Utils/tokohFocal'

const props = defineProps({
  tokoh: {
    type: Object,
    required: true,
  },
  featured: {
    type: Boolean,
    default: false,
  },
})

const targetUrl = computed(() => {
  return props.tokoh.to || `/sosok/${props.tokoh.slug}`
})

const ratingDisplay = computed(() => {
  const avg = Number(props.tokoh.rating_average ?? props.tokoh.rating ?? 0)
  return avg > 0 ? avg.toFixed(1) : '0.0'
})

const PRIMARY_BADGE_CLASS = 'bg-neutral-100 text-neutral-900 dark:bg-neutral-800 dark:text-white border-neutral-200 dark:border-neutral-700'
const SECONDARY_BADGE_CLASS = 'bg-white/95 text-neutral-700 dark:bg-neutral-900/95 dark:text-neutral-300 border-neutral-300 dark:border-neutral-700'

const roleCategoryBadges = computed(() => {
  const rawSlugs = Array.isArray(props.tokoh.role_categories) && props.tokoh.role_categories.length > 0
    ? props.tokoh.role_categories.filter(Boolean)
    : [props.tokoh.role_category || 'legislatif-politisi']
  const primarySlug = props.tokoh.role_category || rawSlugs[0] || 'legislatif-politisi'
  const orderedSlugs = [primarySlug, ...rawSlugs.filter((s) => s !== primarySlug)].slice(0, 2)
  const rawLabels = Array.isArray(props.tokoh.role_category_labels) ? props.tokoh.role_category_labels : []

  return orderedSlugs.map((slug, idx) => {
    const rawIdx = rawSlugs.indexOf(slug)
    const resolvedLabel = (rawIdx >= 0 ? rawLabels[rawIdx] : null)
      || (idx === 0 && props.tokoh.role_category_label ? props.tokoh.role_category_label : null)
      || String(slug).replace(/-/g, ' ')

    return {
      slug,
      label: resolvedLabel,
      colorClass: idx === 0 ? PRIMARY_BADGE_CLASS : SECONDARY_BADGE_CLASS,
    }
  })
})
</script>

<template>
  <div
    :class="[
'isf-card-hover group border border-neutral-200/90 dark:border-neutral-800 bg-white dark:bg-neutral-900 overflow-hidden flex flex-col',
      featured ? 'md:flex-row' : ''
    ]"
  >
    <!-- Photo + Category Badges wrapper: mobile (< sm) kategori tampil di bawah image, desktop (sm+) overlay kiri atas -->
    <div :class="['flex flex-col sm:relative shrink-0', featured ? 'md:w-2/5' : '']">
      <!-- Photo Area (1:1 square ringkas untuk kartu Sosok dengan focal point wajah) -->
      <div :class="['relative shrink-0 overflow-hidden bg-neutral-100 dark:bg-neutral-800', featured ? 'aspect-square md:aspect-auto md:h-full' : 'aspect-square']">
        <router-link :to="targetUrl" class="block w-full h-full">
          <img
            v-if="tokoh.photo_url"
            :src="tokoh.photo_url"
            :alt="tokoh.photo_alt || tokoh.name"
            :style="{ objectPosition: tokohFocalPosition(tokoh) }"
            class="absolute inset-0 w-full h-full object-cover transition-transform duration-500 group-hover:scale-105"
            loading="lazy"
          />
          <div v-else class="w-full h-full flex items-center justify-center p-6 text-neutral-400">
            <IconUser class="w-16 h-16 opacity-40" />
          </div>
        </router-link>

        <!-- Rating Badge Overlay (top right) -->
        <div class="absolute top-2 right-2 sm:top-2.5 sm:right-2.5 flex items-start justify-end pointer-events-none">
          <span
            class="px-1.5 py-0.5 sm:px-2.5 sm:py-1 rounded-md bg-[#0B1220]/90 backdrop-blur-xs text-white text-[9px] sm:text-[10px] font-ui tabular-nums font-bold flex items-center gap-0.5 sm:gap-1 shadow-xs border border-white/10 shrink-0"
          >
            <span class="text-amber-400">★</span>
            <span><span class="hidden sm:inline">Rating </span>{{ ratingDisplay }}/5</span>
          </span>
        </div>
      </div>

      <!-- Category Badges: di bawah image pada mobile (< sm), overlay kiri-atas pada desktop (sm+) -->
      <div
        v-if="roleCategoryBadges.length"
        class="flex flex-wrap items-center gap-1 px-2 pt-2 sm:px-0 sm:pt-0 sm:absolute sm:top-2.5 sm:left-2.5 sm:max-w-[64%] sm:pointer-events-none sm:z-10"
      >
        <span
          v-for="badge in roleCategoryBadges"
          :key="badge.slug"
          :class="['px-1.5 py-0.5 rounded text-[8px] sm:text-[9px] font-bold font-ui tabular-nums uppercase tracking-wide border shadow-xs leading-none truncate max-w-full', badge.colorClass]"
        >
          {{ badge.label }}
        </span>
      </div>
    </div>

    <!-- Content Area -->
    <div class="p-2 pt-1.5 sm:p-4 lg:p-5 flex-1 flex flex-col justify-between">
      <div>
        <h3 class="font-headline text-[16px] sm:text-[20px] lg:text-[19px] xl:text-[18px] font-bold text-neutral-950 dark:text-white group-hover:text-isf-red transition-colors line-clamp-2 leading-snug sm:min-h-[3rem]">
          <router-link :to="targetUrl">
            {{ tokoh.name }}
          </router-link>
        </h3>
        <!-- Ringkasan: Jabatan & Ringkasan Analisis ISF (maks 2 baris) -->
        <p
          v-if="tokoh.position || tokoh.summary_analysis || tokoh.teaser"
          class="text-[10px] sm:text-xs text-neutral-600 dark:text-neutral-400 font-ui mt-1 sm:mt-1.5 line-clamp-2 leading-snug sm:leading-relaxed"
        >
          <span v-if="tokoh.position" class="font-medium text-neutral-900 dark:text-neutral-200">{{ tokoh.position }}</span>
          <span v-if="tokoh.position && (tokoh.summary_analysis || tokoh.teaser)" class="text-neutral-400 mx-1">•</span>
          <span v-if="tokoh.summary_analysis || tokoh.teaser" class="text-neutral-500">{{ tokoh.summary_analysis || tokoh.teaser }}</span>
        </p>

        <!-- Issues Tags & Member Save/Like Actions -->
        <div class="flex items-end justify-between gap-2 mt-2 sm:mt-3.5">
          <div v-if="tokoh.issues && tokoh.issues.length" class="flex flex-wrap gap-1 sm:gap-1.5">
            <span
              v-for="isu in tokoh.issues.slice(0, 3)"
              :key="isu"
              class="px-1.5 sm:px-2 py-0.5 rounded bg-neutral-100 dark:bg-neutral-800 text-[9px] sm:text-[10px] font-ui tabular-nums text-neutral-600 dark:text-neutral-400 capitalize"
            >
              #{{ isu }}
            </span>
          </div>
          <CardSaveLikeActions
            item-type="sosok"
            :item-id="tokoh.id"
            :item-slug="tokoh.slug"
            :item-to="targetUrl"
            size="xs"
            class="ml-auto"
          />
        </div>
      </div>
    </div>
  </div>
</template>

