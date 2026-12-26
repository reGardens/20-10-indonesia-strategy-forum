<script setup>
/**
 * SurveiCard.vue — Kartu tampilan ringkas survei opini publik ISF
 */
import { computed } from 'vue'
import { RouterLink } from 'vue-router'
import CardSaveLikeActions from './CardSaveLikeActions.vue'
import {
  IconClock,
  IconArrowRight,
  IconCircleCheck,
  IconBuilding,
} from '@tabler/icons-vue'
import ImagePlaceholder from './ImagePlaceholder.vue'

const TOPIC_THUMBNAILS = {
  politik: '/images/survei/survei-politik.jpg',
  ekonomi: '/images/survei/survei-ekonomi.jpg',
  hukum: '/images/survei/survei-hukum.jpg',
  sosial: '/images/survei/survei-sosial.jpg',
}

const props = defineProps({
  survey: {
    type: Object,
    required: true,
  },
  theme: {
    type: String,
    default: 'light',
    validator: (v) => ['light', 'dark'].includes(v),
  },
  featured: {
    type: Boolean,
    default: false,
  },
})

const topicLabel = computed(() => {
  if (props.survey?.topic_label) return props.survey.topic_label
  const raw = String(props.survey?.topic || '').toLowerCase().trim()
  const map = {
    politik: 'Politik',
    'politik & tata kelola': 'Politik',
    ekonomi: 'Ekonomi',
    'ekonomi & kesejahteraan': 'Ekonomi',
    sosial: 'Sosial',
    'sosial & budaya': 'Sosial',
    hukum: 'Hukum',
    'hukum & ham': 'Hukum',
  }
  return map[raw] || (raw.includes('politik') ? 'Politik' : raw.includes('hukum') ? 'Hukum' : raw.includes('ekonomi') ? 'Ekonomi' : raw.includes('sosial') ? 'Sosial' : (props.survey?.topic || 'Umum'))
})

const regionLabel = computed(() => {
  if (props.survey?.region_label) return props.survey.region_label
  const raw = String(props.survey?.region || '').toLowerCase().trim()
  const map = {
    nasional: 'Nasional',
    jawa: 'Pulau Jawa',
    sumatera: 'Sumatera',
    kalimantan: 'Kalimantan',
    sulawesi: 'Sulawesi',
    bali_nusra: 'Bali & Nusa Tenggara',
    maluku_papua: 'Maluku & Papua',
  }
  return map[raw] || props.survey?.region || 'Nasional'
})

const isPollMode = computed(() => {
  if (!props.survey) return false
  if (props.survey.mode_survei === 'research_archive') return false
  if (props.survey.mode_survei === 'member_poll') return true
  return Boolean(props.survey.is_member_active)
})

const thumbnailSrc = computed(() => {
  if (props.survey?.thumbnail_url) return props.survey.thumbnail_url
  const topicKey = props.survey?.topic?.toLowerCase()
  return TOPIC_THUMBNAILS[topicKey] || TOPIC_THUMBNAILS.politik
})

const targetRoute = computed(() => {
  if (!props.survey?.is_member_active && !isPollMode.value) {
    return `/survei/${props.survey.slug}`
  }
  if (props.survey?.is_closed && props.survey?.member_status !== 'selesai') {
    return `/survei/${props.survey.slug}`
  }
  if (props.survey?.member_status === 'selesai') {
    return `/survei/${props.survey.slug}/selesai`
  }
  return `/survei/${props.survey.slug}/isi`
})
</script>

<template>
  <div
    class="group flex flex-col justify-between border border-neutral-300 bg-white text-neutral-900 shadow-xs hover:border-neutral-400 hover:shadow-md transition-all overflow-hidden"
  >
    <!-- List Layout Content + 1:1 Responsive Thumbnail -->
    <div class="flex items-start gap-3.5 sm:gap-4 p-4 sm:p-5 flex-1">
      <!-- Thumbnail 1:1 (tidak dapat diklik; hanya tombol CTA di footer yang mengarahkan ke pengisian) -->
      <div class="w-24 sm:w-28 md:w-32 shrink-0 aspect-square border border-neutral-200 overflow-hidden bg-neutral-100">
        <ImagePlaceholder
          :src="thumbnailSrc"
          :label="survey.title || 'Thumbnail Survei'"
          aspect="square"
          bare
          class="w-full h-full"
        />
      </div>

      <div class="flex-1 min-w-0 space-y-2">
        <!-- Baris Status & Topik -->
        <div class="flex flex-wrap items-center justify-between gap-1.5">
          <div class="flex flex-wrap items-center gap-1">
            <span class="inline-flex items-center px-2 py-0.5 rounded text-[11px] sm:text-xs font-semibold bg-neutral-100 text-neutral-700 border border-neutral-200">
              {{ topicLabel }}
            </span>
            <span v-if="regionLabel" class="inline-flex items-center px-2 py-0.5 rounded text-[11px] sm:text-xs font-medium bg-neutral-50 text-neutral-600 border border-neutral-200">
              {{ regionLabel }}
            </span>
          </div>

          <template v-if="isPollMode || survey.is_member_active">
            <span
              v-if="survey.member_status === 'selesai'"
              class="inline-flex items-center gap-1 px-2 py-0.5 rounded text-[11px] sm:text-xs font-bold bg-emerald-600 text-white"
            >
              <IconCircleCheck class="w-3 h-3" />
              Selesai
            </span>
            <span
              v-else-if="survey.is_closed"
              class="inline-flex items-center px-2 py-0.5 rounded text-[11px] sm:text-xs font-bold bg-neutral-600 text-white"
            >
              Ditutup
            </span>
            <span
              v-else-if="survey.member_status === 'draft'"
              class="inline-flex items-center gap-1 px-2 py-0.5 rounded text-[11px] sm:text-xs font-bold bg-amber-500 text-white"
            >
              <IconClock class="w-3 h-3" />
              Draft
            </span>
            <span
              v-else
              class="inline-flex items-center px-2 py-0.5 rounded text-[11px] sm:text-xs font-bold bg-blue-600 text-white"
            >
              Belum Diisi
            </span>
          </template>
        </div>

        <!-- Judul Survei -->
        <h3 class="font-headline text-[17px] sm:text-[19px] font-bold text-neutral-950 line-clamp-2">
          {{ survey.title }}
        </h3>

        <!-- Ringkasan Singkat -->
        <p class="text-xs sm:text-sm text-neutral-600 line-clamp-2 leading-relaxed">
          {{ survey.editorial_intro || survey.summary }}
        </p>

        <!-- Info Riset (hanya untuk arsip hasil riset non-polling) -->
        <div v-if="!isPollMode && survey.headline_stat_value" class="pt-1.5 flex items-center justify-between text-[11px] sm:text-xs text-neutral-500 border-t border-neutral-100">
          <span class="flex items-center gap-1 truncate">
            <IconBuilding class="w-3.5 h-3.5 text-neutral-400 shrink-0" />
            {{ survey.institution || 'ISF Riset' }}
          </span>
          <span class="font-bold text-isf-red shrink-0">
            {{ survey.headline_stat_value }} · {{ survey.sample_size?.toLocaleString('id-ID') }}
          </span>
        </div>
      </div>
    </div>

    <!-- Footer Tombol Aksi -->
    <div class="px-4 sm:px-5 py-3 border-t border-neutral-200 bg-neutral-50 flex items-center justify-between gap-3">
      <span class="inline-flex items-center gap-1.5 text-xs sm:text-sm font-medium text-neutral-600">
        <IconClock class="w-4 h-4 text-neutral-400" />
        {{ survey.estimated_minutes || 5 }} Menit
      </span>

      <div class="flex items-center gap-2 shrink-0">
        <CardSaveLikeActions
          item-type="survei"
          :item-id="survey.id"
          :item-slug="survey.slug"
          :item-to="targetRoute"
          size="sm"
        />
        <RouterLink
          :to="targetRoute"
        class="inline-flex items-center gap-1.5 rounded-md px-3.5 py-2 sm:px-4 text-xs sm:text-sm font-bold transition-colors"
        :class="[
          survey.member_status === 'selesai'
            ? 'bg-emerald-600 text-white hover:bg-emerald-700'
            : survey.member_status === 'draft'
              ? 'bg-amber-500 text-white hover:bg-amber-600'
              : 'bg-isf-red text-white hover:bg-red-700'
        ]"
      >
        <span v-if="!isPollMode && !survey.is_member_active">Lihat Survei</span>
        <span v-else-if="survey.member_status === 'selesai'">{{ survey.can_view_results === false ? 'Status Pengisian' : 'Lihat Hasil' }}</span>
        <span v-else-if="survey.is_closed">Survei Ditutup</span>
        <span v-else-if="survey.member_status === 'draft'">Lanjutkan</span>
        <span v-else>Isi Survei</span>
        <IconArrowRight class="w-3.5 h-3.5" />
        </RouterLink>
      </div>
    </div>
  </div>
</template>
