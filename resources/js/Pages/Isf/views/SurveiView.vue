<script setup>
/**
 * SurveiView.vue — Halaman Data & Katalog Survei (/survei).
 * Didesain sederhana, jelas, dan mudah dipahami untuk semua kalangan usia.
 */
import { computed, ref, watch } from 'vue'
import { useRoute, useRouter, RouterLink } from 'vue-router'
import {
  IconChartBar,
  IconChevronDown,
  IconChevronRight,
  IconSearch,
  IconX,
  IconLock,
  IconArrowRight,
} from '@tabler/icons-vue'
import {
  SectionHeading,
  SectionHeadingSkeleton,
  SurveiCard,
  FilterSelect,
} from '@/Components/Isf'
import MemberSurveyWidget from '@/Components/Isf/Survey/MemberSurveyWidget.vue'
import ErrorMessage from '@/Pages/Cms/components/shared/ErrorMessage.vue'
import { getSurvei } from '@/api/services/isfPublicService'
import { useIsfSession } from '@/Composables/useIsfSession'

const PAGE_LIMIT = 6

const route = useRoute()
const router = useRouter()
const { isLoggedIn, ensureLoaded } = useIsfSession()

const currentIsu = computed(() => (route.query.isu || route.query.topic || 'semua').toLowerCase())
const currentStatus = computed(() => (route.query.status || 'semua').toLowerCase())
const currentSearch = ref(route.query.q || '')

let searchDebounce = null

const data = ref(null)
const extraSurveys = ref([])
const extraMeta = ref(null)
const visibleLimit = ref(PAGE_LIMIT)
const loading = ref(true)
const loadingMore = ref(false)
const error = ref(false)
const moreError = ref(false)

async function load() {
  loading.value = !data.value
  error.value = false
  moreError.value = false
  extraSurveys.value = []
  extraMeta.value = null
  visibleLimit.value = PAGE_LIMIT

  try {
    const [res] = await Promise.all([
      getSurvei({
        isu: currentIsu.value,
        q: currentSearch.value,
        page: 1,
        limit: PAGE_LIMIT,
      }),
      ensureLoaded(),
    ])
    data.value = res
  } catch {
    if (!data.value) error.value = true
  } finally {
    loading.value = false
  }
}

const rubrik = computed(() => data.value?.rubrik || {
  title: 'Survei',
  topics: [
    { slug: 'semua', name: 'Semua Topik' },
    { slug: 'politik', name: 'Politik' },
    { slug: 'ekonomi', name: 'Ekonomi' },
    { slug: 'sosial', name: 'Sosial' },
    { slug: 'hukum', name: 'Hukum' },
  ],
})

const surveys = computed(() => {
  const initial = data.value?.surveys || []
  if (extraSurveys.value.length === 0) return initial
  const seen = new Set(initial.map((item) => item.id))
  const merged = [...initial]
  for (const item of extraSurveys.value) {
    if (!seen.has(item.id)) {
      seen.add(item.id)
      merged.push(item)
    }
  }
  return merged
})
const meta = computed(() => extraMeta.value || data.value?.meta || { currentPage: 1, lastPage: 1, total: 0, perPage: PAGE_LIMIT })

const counts = computed(() => {
  const list = surveys.value || []
  return {
    semua: list.length,
    belum_diisi: list.filter((s) => s.member_status !== 'selesai' && s.member_status !== 'draft').length,
    draft: list.filter((s) => s.member_status === 'draft').length,
    selesai: list.filter((s) => s.member_status === 'selesai').length,
  }
})

const filteredSurveys = computed(() => {
  const list = surveys.value || []
  if (currentStatus.value === 'semua') return list
  if (currentStatus.value === 'belum_diisi') {
    return list.filter((s) => s.member_status !== 'selesai' && s.member_status !== 'draft')
  }
  if (currentStatus.value === 'draft') {
    return list.filter((s) => s.member_status === 'draft')
  }
  if (currentStatus.value === 'selesai') {
    return list.filter((s) => s.member_status === 'selesai')
  }
  return list
})

const visibleSurveys = computed(() => filteredSurveys.value.slice(0, visibleLimit.value))

const hasMore = computed(() => {
  return filteredSurveys.value.length > visibleLimit.value || meta.value.currentPage < meta.value.lastPage
})

const remainingCount = computed(() => {
  if (currentStatus.value === 'semua') {
    const serverTotal = meta.value.total || surveys.value.length
    return Math.max(0, serverTotal - visibleSurveys.value.length)
  }
  return Math.max(0, filteredSurveys.value.length - visibleLimit.value)
})

async function loadMore() {
  if (!hasMore.value || loadingMore.value) return

  if (filteredSurveys.value.length >= visibleLimit.value + PAGE_LIMIT || meta.value.currentPage >= meta.value.lastPage) {
    visibleLimit.value += PAGE_LIMIT
    return
  }

  loadingMore.value = true
  moreError.value = false
  const nextPage = (meta.value.currentPage || 1) + 1

  try {
    const res = await getSurvei({
      isu: currentIsu.value,
      q: currentSearch.value,
      page: nextPage,
      limit: PAGE_LIMIT,
    })
    extraSurveys.value = [...extraSurveys.value, ...(res?.surveys || [])]
    extraMeta.value = res?.meta || {
      ...meta.value,
      currentPage: nextPage,
    }
    visibleLimit.value += PAGE_LIMIT
  } catch {
    moreError.value = true
  } finally {
    loadingMore.value = false
  }
}

function updateUrlQuery(updates = {}) {
  const query = { ...route.query, ...updates }
  if (!query.isu || query.isu === 'semua') delete query.isu
  if (!query.status || query.status === 'semua') delete query.status
  if (!query.q || query.q.trim() === '') delete query.q
  delete query.page
  router.push({ path: '/survei', query })
}

function selectStatus(val) {
  visibleLimit.value = PAGE_LIMIT
  updateUrlQuery({ status: val === 'semua' ? undefined : val })
}

function selectIsu(slug) {
  updateUrlQuery({ isu: slug })
}

function onSearchInput() {
  clearTimeout(searchDebounce)
  searchDebounce = setTimeout(() => {
    updateUrlQuery({ q: currentSearch.value })
  }, 400)
}

function clearSearch() {
  currentSearch.value = ''
  updateUrlQuery({ q: undefined })
}

const hasActiveFilter = computed(() => {
  return currentIsu.value !== 'semua' || currentStatus.value !== 'semua' || Boolean(currentSearch.value?.trim())
})

function resetAllFilters() {
  currentSearch.value = ''
  visibleLimit.value = PAGE_LIMIT
  updateUrlQuery({ isu: undefined, status: undefined, q: undefined })
}

watch(
  () => [route.query.isu, route.query.q],
  () => {
    currentSearch.value = route.query.q || ''
    load()
  },
  { immediate: true }
)

watch(
  () => rubrik.value?.title,
  (title) => {
    if (typeof document !== 'undefined') {
      document.title = `${title || 'Survei'} · Indonesia Strategy Forum`
    }
  },
  { immediate: true }
)
</script>

<template>
  <div class="isf-theme font-ui min-h-screen bg-white text-neutral-900 antialiased pb-20">
    <!-- ═══ HEADER HERO RUBRIK SURVEI ═══ -->
    <header class="bg-isf-navy text-white border-b border-neutral-800 pt-2.5 sm:pt-6 lg:pt-8 pb-3.5 sm:pb-6">
      <div class="isf-mobile-gutter w-full px-4 sm:px-6 md:px-8 xl:px-12">
        <nav aria-label="Breadcrumb" class="flex items-center gap-1.5 text-[10px] sm:text-xs text-neutral-400 mb-1.5 sm:mb-3 leading-none">
          <RouterLink to="/beranda" class="hover:text-white transition-colors">Beranda</RouterLink>
          <IconChevronRight class="w-3 h-3 opacity-60" />
          <span class="text-white font-bold">Survei</span>
        </nav>

        <div class="flex items-center gap-2 text-[10px] sm:text-xs font-ui tabular-nums font-bold tracking-widest text-isf-red uppercase mb-1">
          <span class="isf-dot-outline" style="width: 0.5rem; height: 0.5rem" aria-hidden="true"></span>
          <span>SURVEI OPINI PUBLIK</span>
        </div>
        <h1 class="isf-rubrik-hero-title font-headline text-2xl sm:text-4xl lg:text-[42px] font-black tracking-[0.04em] leading-tight text-white">
          SURVEI
        </h1>
        <p class="text-xs sm:text-sm text-neutral-300 mt-1 sm:mt-1.5 max-w-2xl leading-relaxed line-clamp-3">
          Pilih survei yang tersedia di bawah ini untuk memberikan pendapat Anda.
        </p>
      </div>
    </header>

    <!-- ═══ SKELETON LOADER ═══ -->
    <main
      v-if="loading && !data"
      class="isf-mobile-gutter w-full px-4 sm:px-6 md:px-8 xl:px-12 mt-4 sm:mt-8 space-y-5 animate-pulse"
    >
      <div class="border border-neutral-200 border-t border-t-isf-red bg-white">
        <div class="border-b border-neutral-200 px-4 py-3 sm:px-5 sm:py-4 flex flex-col lg:flex-row lg:items-center justify-between gap-3 sm:gap-4">
          <SectionHeadingSkeleton title-width="w-36" :with-eyebrow="false" size="lg" />
          <div class="flex flex-wrap gap-2">
            <div class="h-9 w-full sm:w-56 bg-neutral-200"></div>
            <div class="h-9 w-28 bg-neutral-200"></div>
            <div class="h-9 w-28 bg-neutral-200"></div>
          </div>
        </div>
        <div class="p-3 sm:p-5 grid grid-cols-1 md:grid-cols-2 gap-3 sm:gap-5">
          <div v-for="n in 6" :key="n" class="border border-neutral-200 bg-white overflow-hidden">
            <div class="h-40 sm:h-44 lg:h-48 border-b border-neutral-200 bg-neutral-200"></div>
            <div class="p-5 sm:p-6 space-y-3.5">
              <div class="flex justify-between gap-2">
                <div class="h-5 w-24 bg-neutral-200"></div>
                <div class="h-5 w-20 bg-neutral-200"></div>
              </div>
              <div class="h-6 w-11/12 bg-neutral-300"></div>
              <div class="space-y-1.5">
                <div class="h-3.5 w-full bg-neutral-200"></div>
                <div class="h-3.5 w-full bg-neutral-200"></div>
                <div class="h-3.5 w-4/5 bg-neutral-200"></div>
              </div>
              <div class="h-9 w-full bg-neutral-100 border-t border-neutral-200 pt-2"></div>
            </div>
          </div>
        </div>
      </div>
      <div class="border border-neutral-200 border-t border-t-isf-red bg-neutral-50 px-4 py-3.5 sm:p-5 space-y-3">
        <SectionHeadingSkeleton title-width="w-40" :with-eyebrow="false" size="sm" />
        <div class="h-4 w-5/6 bg-neutral-200"></div>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5 pt-1">
          <div class="h-9 bg-neutral-200"></div>
          <div class="h-9 bg-neutral-200"></div>
        </div>
      </div>
    </main>

    <!-- ═══ ERROR STATE ═══ -->
    <div v-else-if="error && !data" class="mx-auto max-w-3xl py-16 px-4">
      <ErrorMessage
        title="Survei Gagal Dimuat"
        message="Silakan periksa koneksi Anda dan coba lagi."
        action-label="Muat Ulang"
        @retry="load"
      />
    </div>

    <!-- ═══ KONTEN UTAMA ═══ -->
    <main v-else class="isf-mobile-gutter w-full px-4 sm:px-6 md:px-8 xl:px-12 mt-4 sm:mt-8 space-y-5 sm:space-y-8">
      <!-- 1. DATA SURVEI -->
 <section class="border border-neutral-300 border-t border-t-isf-red bg-white shadow-xs overflow-hidden">
        <div class="border-b border-neutral-200 px-4 py-3 sm:px-5 sm:py-4 flex flex-col lg:flex-row lg:items-center justify-between gap-3 sm:gap-4">
          <SectionHeading
            title="Data Survei"
            size="lg"
          >
            <template #eyebrow>
              <span class="sm:hidden">({{ meta.total }})</span>
              <span class="hidden sm:inline">{{ meta.total }} Survei</span>
            </template>
          </SectionHeading>

          <!-- Filter Topik & Pencarian -->
          <div class="flex flex-wrap items-center gap-2.5 text-xs">
            <FilterSelect
              :model-value="currentIsu"
              :options="rubrik.topics"
              :is-dark="false"
              size="sm"
              aria-label="Filter Topik Survei"
              class="min-w-[140px]"
              @update:model-value="selectIsu"
            />
            <div class="relative w-full sm:w-56">
              <IconSearch class="w-3.5 h-3.5 text-neutral-400 absolute left-2.5 top-1/2 -translate-y-1/2 pointer-events-none" />
              <input
                v-model="currentSearch"
                type="text"
                placeholder="Cari survei..."
                @input="onSearchInput"
 class="w-full h-8 pl-8 pr-7 bg-neutral-50 border border-neutral-300 text-xs text-neutral-900 placeholder-neutral-400 focus:outline-none focus:bg-white focus:ring-1 focus:ring-isf-red focus:border-isf-red"
              />
              <button
                v-if="currentSearch"
                type="button"
                @click="clearSearch"
                class="absolute right-2 top-1/2 -translate-y-1/2 text-neutral-400 hover:text-neutral-700 text-xs px-1 cursor-pointer"
                aria-label="Hapus pencarian"
              >
                ✕
              </button>
            </div>
            <button
              v-if="hasActiveFilter"
              type="button"
              @click="resetAllFilters"
              class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-md text-xs font-medium text-isf-red bg-red-50 hover:bg-red-100 border border-red-200 cursor-pointer"
            >
              <IconX class="w-3.5 h-3.5" />
              <span>Reset</span>
            </button>
          </div>
        </div>

        <!-- Tab Filter Status -->
        <div class="px-5 py-3 bg-neutral-50 border-b border-neutral-200 flex flex-wrap gap-2">
          <button
            type="button"
            @click="selectStatus('semua')"
            class="rounded-md px-3.5 py-1.5 text-xs font-bold transition-colors cursor-pointer"
            :class="[
              currentStatus === 'semua'
                ? 'bg-neutral-900 text-white'
                : 'bg-white border border-neutral-300 text-neutral-700 hover:bg-neutral-100'
            ]"
          >
            Semua ({{ counts.semua }})
          </button>

          <button
            type="button"
            @click="selectStatus('belum_diisi')"
            class="rounded-md px-3.5 py-1.5 text-xs font-bold transition-colors cursor-pointer"
            :class="[
              currentStatus === 'belum_diisi'
                ? 'bg-blue-600 text-white'
                : 'bg-white border border-neutral-300 text-neutral-700 hover:bg-neutral-100'
            ]"
          >
            Belum Diisi ({{ counts.belum_diisi }})
          </button>

          <button
            type="button"
            @click="selectStatus('draft')"
            class="rounded-md px-3.5 py-1.5 text-xs font-bold transition-colors cursor-pointer"
            :class="[
              currentStatus === 'draft'
                ? 'bg-amber-500 text-white'
                : 'bg-white border border-neutral-300 text-neutral-700 hover:bg-neutral-100'
            ]"
          >
            Draft ({{ counts.draft }})
          </button>

          <button
            type="button"
            @click="selectStatus('selesai')"
            class="rounded-md px-3.5 py-1.5 text-xs font-bold transition-colors cursor-pointer"
            :class="[
              currentStatus === 'selesai'
                ? 'bg-emerald-600 text-white'
                : 'bg-white border border-neutral-300 text-neutral-700 hover:bg-neutral-100'
            ]"
          >
            Selesai ({{ counts.selesai }})
          </button>
        </div>

        <!-- Grid Kartu Survei (2 Kolom x 3 Baris awal + Load More) -->
        <div v-if="visibleSurveys && visibleSurveys.length > 0" class="p-3 sm:p-6">
          <div class="grid grid-cols-1 md:grid-cols-2 gap-3 sm:gap-5">
            <SurveiCard
              v-for="survey in visibleSurveys"
              :key="survey.id"
              :survey="survey"
              theme="light"
            />
          </div>
        </div>

        <!-- Empty State -->
        <div v-else class="text-center py-14 px-4">
          <IconChartBar class="w-10 h-10 text-neutral-400 mx-auto mb-2" />
          <p class="font-bold text-neutral-800 text-sm">Belum ada survei pada kategori ini.</p>
          <button
            type="button"
            @click="resetAllFilters"
            class="mt-3 px-4 py-2 rounded-md bg-neutral-900 text-white text-xs font-bold hover:bg-neutral-800 cursor-pointer"
          >
            Tampilkan Semua
          </button>
        </div>

        <!-- CTA Load More -->
        <div
          v-if="hasMore || moreError"
          class="py-4 px-3 sm:py-5 sm:px-6 flex flex-col items-center gap-2 border-t border-neutral-200 bg-neutral-50/50"
        >
          <button
            v-if="hasMore"
            type="button"
            :disabled="loadingMore"
            @click="loadMore"
 class="inline-flex items-center justify-center gap-2 border border-neutral-300 bg-white px-6 py-2.5 text-xs sm:text-sm font-bold text-neutral-800 shadow-xs hover:border-isf-red hover:text-isf-red hover:bg-neutral-50 active:bg-neutral-100 disabled:opacity-60 transition-all cursor-pointer"
          >
            <span>{{ loadingMore ? 'Memuat...' : 'Muat Lebih Banyak' }}</span>
            <span
              v-if="remainingCount > 0 && !loadingMore && currentStatus === 'semua'"
              class="text-xs font-medium text-neutral-500"
            >
              ({{ remainingCount }} lagi)
            </span>
            <IconChevronDown class="w-4 h-4" aria-hidden="true" />
          </button>
          <p v-if="moreError" class="text-xs font-medium text-isf-red" role="alert">
            Gagal memuat data survei berikutnya. Silakan coba lagi.
          </p>
        </div>
      </section>

      <!-- 2. WIDGET SURVEI MENUNGGU JAWABAN -->
      <section aria-label="Survei Menunggu Jawaban Anda">
        <MemberSurveyWidget v-if="isLoggedIn" />

        <div
          v-else
 class="border border-neutral-300 border-t border-t-isf-red bg-white px-4 py-4 sm:p-6 shadow-xs flex flex-col sm:flex-row sm:items-center justify-between gap-3 sm:gap-4"
        >
          <div class="space-y-1">
            <h2 class="font-headline text-lg sm:text-xl font-bold text-neutral-900 flex items-center gap-2">
              <IconLock class="w-5 h-5 text-isf-red shrink-0" />
              <span>Masuk untuk Mengisi Survei</span>
            </h2>
            <p class="text-sm text-neutral-600">
              Silakan masuk terlebih dahulu agar jawaban Anda tersimpan dan tidak hilang.
            </p>
          </div>
          <div class="flex items-center gap-2.5 shrink-0">
            <a
              href="/login?redirect=/survei"
              class="inline-flex items-center gap-1.5 px-5 py-2.5 rounded-md bg-isf-red hover:bg-red-700 text-white font-bold text-sm transition-colors"
            >
              <span>Masuk</span>
              <IconArrowRight class="w-4 h-4" />
            </a>
            <a
              href="/register?redirect=/survei"
              class="inline-flex items-center px-4 py-2.5 rounded-md border border-neutral-300 bg-neutral-50 hover:bg-neutral-100 text-neutral-800 font-semibold text-sm transition-colors"
            >
              Daftar
            </a>
          </div>
        </div>
      </section>
    </main>
  </div>
</template>
