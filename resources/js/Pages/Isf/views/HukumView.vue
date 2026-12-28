<script setup>
/**
 * HukumView.vue — Halaman Landing Rubrik Hukum ISF (/hukum/ dan sub-kategori).
 *
 * Mengimplementasikan:
 * - Header Hero bergaya editorial navy konsisten dengan rubrik Politik:
 *   Breadcrumb, kicker badge, serif heading, dan quick pill tabs.
 * - Kumpulan artikel hukum dengan headline utama, artikel terbaru (line-clamp-2 dengan elipsis), dan pagination.
 * - Sub-kategori: /hukum/regulasi/, /hukum/putusan/, /hukum/kasus/, /hukum/glosarium/.
 * - Tampil di semua filter: arsip artikel tetap dimunculkan di seluruh tab filter.
 * - Widget Khusus 1: Timeline Kasus Hukum Besar dengan alur vertikal minimalis bergaya shadcn UI.
 * - Widget Khusus 2: Opini Pakar Hukum dengan profil akademisi/advokat dalam frame cream serasi.
 * - Widget Khusus 3: Glosarium Hukum interaktif (pencarian, filter A-Z, anchor link per istilah).
 * - Skeleton loader desktop dan mobile yang presisi mencerminkan struktur konten.
 * - Identitas visual: Navy #0B1220, Crimson Red #E10600, Cream #FBF9F4, serif editorial headline, Space Grotesk UI.
 */
import { computed, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import {
  IconArrowLeft,
  IconClock,
  IconUser,
  IconArrowRight,
  IconChevronRight,
  IconScale,
  IconBook,
} from '@tabler/icons-vue'
import {
  IsfArticleListGrid,
  IsfLink,
  GlosariumHukum,
  TimelineKasus,
  SectionHeading,
  SectionHeadingSkeleton,
} from '@/Components/Isf'
import Pagination from '@/Components/UI/Pagination.vue'
import ErrorMessage from '@/Pages/Cms/components/shared/ErrorMessage.vue'
import ChannelSurveyStrip from '@/Components/Isf/Survey/ChannelSurveyStrip.vue'
import RubrikSearchDateBar from '@/Components/Isf/RubrikSearchDateBar.vue'
import { formatDate } from '@/Utils/formatters'
import { getSyncedRubrikTitle, getSyncedRubrikDescription, getSyncedSubkategoriName } from '@/Utils/isfNavigationTitle'
import { getHukum } from '@/api/services/isfPublicService'
import { useIsfContent } from '@/Composables/useIsfContent'
import { useLandingContentVisibility } from '@/Composables/useLandingContentVisibility'

const { isContentVisible } = useLandingContentVisibility()

const route = useRoute()
const router = useRouter()

const sectionPad = 'px-3 lg:px-4 xl:px-[30px]'
const linkClass =
  'focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-isf-red focus-visible:ring-offset-2'

// Subkategori dari URL parameter (jika ada)
const currentSubkategori = computed(() => {
  return route.params.subkategori || null
})

const currentPage = ref(1)
const searchQuery = ref(String(route.query.q || ''))
const selectedDate = ref(String(route.query.date || ''))
let searchDebounce = null

// Fetch data rubrik hukum
const { data, status, load } = useIsfContent(() => {
  return getHukum(currentSubkategori.value, currentPage.value, 12, {
    q: searchQuery.value || null,
    date: selectedDate.value || null,
  })
})

// NOTE PENTING (ANTI-BUG REGRESI HEADER KATEGORI): JANGAN PERNAH HARDCODE FALLBACK JUDUL/BREADCRUMB KATEGORI SAAT LOADING.
// Gunakan getSyncedRubrikTitle([basePath, '/hukum'], 'hukum') dari window.__ISF_NAVIGATION__ agar nama & deskripsi hasil edit CMS langsung sinkron.
const syncedTitle = computed(() => getSyncedRubrikTitle([basePath.value, '/hukum'], 'hukum'))
const syncedDesc = computed(() => getSyncedRubrikDescription([basePath.value, '/hukum'], 'hukum'))
const rubrik = computed(() => data.value?.rubrik || {
  title: syncedTitle.value || (status.value === 'loading' ? '' : 'Hukum'),
  label: syncedTitle.value || (status.value === 'loading' ? '' : 'Hukum'),
  description: syncedDesc.value || (status.value === 'loading' ? '' : 'Analisis yuridis, RUU, putusan peradilan, penegakan hukum, dan kepatuhan regulasi.'),
  subkategori: [
    { slug: 'regulasi', name: 'Perundang-undangan', description: 'UU, Perpres, Perda baru dan kepatuhan regulasi.' },
    { slug: 'putusan', name: 'Putusan Peradilan', description: 'Analisis Putusan MK, MA, dan peradilan umum.' },
    { slug: 'kasus', name: 'Kasus Hukum', description: 'Kasus hukum besar, tipikor, dan proses peradilan.' },
    { slug: 'penegakkan-hukum', name: 'Penegakkan Hukum', description: 'Penegakan hukum nasional, aparat penegak hukum, dan proses keadilan pidana maupun perdata.' },
  ]
})

const subkategoriList = computed(() => rubrik.value?.subkategori || [])
const activeSubkategoriName = computed(() => {
  if (!currentSubkategori.value) return null
  if (currentSubkategori.value === 'glosarium') return 'Glosarium Hukum'
  if (!data.value?.rubrik) {
    const navSub = getSyncedSubkategoriName([basePath.value, '/hukum'], currentSubkategori.value, 'hukum')
    if (navSub) return navSub
    if (status.value === 'loading') return null
  }
  const found = subkategoriList.value.find(s => s.slug === currentSubkategori.value)
  return found?.name || currentSubkategori.value
})

const headline = computed(() => data.value?.headline || null)
const articles = computed(() => {
  const list = data.value?.articles || []
  if (headline.value && currentPage.value === 1) {
    const isDup = list.some(a => (a.id && a.id === headline.value.id) || (a.slug && a.slug === headline.value.slug))
    if (!isDup) {
      return [headline.value, ...list]
    }
  }
  return list
})
const meta = computed(() => data.value?.meta || { currentPage: 1, lastPage: 1, total: 0, perPage: 12 })
const opiniPakar = computed(() => data.value?.opiniPakar || [])
const timelineKasus = computed(() => data.value?.timelineKasus || [])
const glosarium = computed(() => data.value?.glosarium || [])

const basePath = computed(() => {
  const firstSeg = (route.path || '').split('/').filter(Boolean)[0]
  return firstSeg ? `/${firstSeg}` : rubrik.value?.to || '/hukum'
})

function onSearchQueryChange(val) {
  searchQuery.value = val
  clearTimeout(searchDebounce)
  searchDebounce = setTimeout(() => {
    currentPage.value = 1
    const query = { ...route.query }
    delete query.page
    if (val) {
      query.q = val
    } else {
      delete query.q
    }
    router.push({ query })
    load()
  }, 350)
}

function onSelectedDateChange(val) {
  selectedDate.value = val || ''
  currentPage.value = 1
  const query = { ...route.query }
  delete query.page
  if (selectedDate.value) {
    query.date = selectedDate.value
  } else {
    delete query.date
  }
  router.push({ query })
  load()
}

function resetSearchFilters() {
  searchQuery.value = ''
  selectedDate.value = ''
  currentPage.value = 1
  const query = { ...route.query }
  delete query.q
  delete query.date
  delete query.page
  router.push({ query })
  load()
}

function navigateSubkategori(slug) {
  currentPage.value = 1
  const query = { ...route.query }
  delete query.page
  if (!slug) {
    router.push({ path: basePath.value, query })
  } else {
    router.push({ path: `${basePath.value}/${slug}`, query })
  }
}

function onPageChange(page) {
  currentPage.value = page
  load()
  if (typeof window !== 'undefined') {
    const el = document.getElementById('headline-hukum') || document.getElementById('daftar-artikel-hukum')
    if (el) {
      el.scrollIntoView({ behavior: 'smooth', block: 'start' })
    } else {
      window.scrollTo({ top: 380, behavior: 'smooth' })
    }
  }
}

// Reset dan reload saat subkategori berganti (tanpa click-to-scroll sesuai instruksi)
watch(
  () => route.params?.subkategori,
  () => {
    currentPage.value = 1
    load()
  },
  { immediate: true }
)
</script>

<template>
  <div class="isf-content-layer min-h-screen bg-white text-neutral-900 pb-20">
    <!-- ═══ 1. HEADER HERO RUBRIK (NAVY EDITORIAL RINGKAS) ═════════════════════ -->
    <header class="bg-isf-navy text-white border-b border-neutral-800 pt-2.5 sm:pt-6 lg:pt-8 pb-3.5 sm:pb-6">
      <div class="isf-mobile-gutter mx-auto w-full max-w-[1920px] px-4 sm:px-6 md:px-8 xl:px-12">
        <!-- Breadcrumb Nav -->
        <nav aria-label="Breadcrumb" class="flex flex-wrap items-center gap-x-1.5 gap-y-1 text-[10px] sm:text-xs text-neutral-400 mb-1.5 sm:mb-3 select-none min-w-0 leading-none">
          <RouterLink to="/beranda" class="whitespace-nowrap shrink-0 hover:text-white transition-colors">Beranda</RouterLink>
          <IconChevronRight class="w-3.5 h-3.5 opacity-60 shrink-0" />
          <RouterLink
            :to="basePath"
            :class="[
              'whitespace-nowrap shrink-0 transition-colors',
              !currentSubkategori ? 'text-white font-bold' : 'hover:text-white'
            ]"
          >
            <template v-if="rubrik.title">{{ rubrik.title }}</template>
            <span v-else class="inline-block h-3 w-16 bg-neutral-700/70 rounded animate-pulse align-middle"></span>
          </RouterLink>
          <template v-if="activeSubkategoriName">
            <IconChevronRight class="w-3.5 h-3.5 opacity-60 shrink-0" />
            <span class="text-white font-bold whitespace-nowrap shrink-0">{{ activeSubkategoriName }}</span>
          </template>
        </nav>

        <!-- Rubrik Title & Deskripsi + Filter Pills -->
        <div>
          <div class="flex items-center gap-2 text-[10px] sm:text-xs font-ui tabular-nums font-bold tracking-widest text-isf-red uppercase mb-1">
            <span class="isf-dot-outline" aria-hidden="true"></span>
            <span>RUBRIK KAJIAN YURIDIS & REGULASI</span>
          </div>
          <h1 class="isf-rubrik-hero-title font-headline text-2xl sm:text-4xl lg:text-[42px] font-black tracking-[0.04em] leading-none text-white uppercase">
            <template v-if="rubrik.title">{{ rubrik.title.toUpperCase() }}</template>
            <span v-else class="inline-block h-8 sm:h-10 w-40 bg-neutral-700/70 rounded animate-pulse"></span>
          </h1>
          <p
            v-if="rubrik.description"
            class="text-xs sm:text-sm text-neutral-300 mt-1 sm:mt-1.5 max-w-3xl leading-snug sm:leading-relaxed line-clamp-3"
          >
            {{ rubrik.description }}
          </p>
          <div
            v-else-if="status === 'loading'"
            class="mt-1.5 sm:mt-2 space-y-1.5 max-w-xl"
            aria-hidden="true"
          >
            <div class="h-3.5 w-full bg-neutral-700/70 rounded animate-pulse"></div>
            <div class="h-3.5 w-2/3 bg-neutral-700/70 rounded animate-pulse"></div>
          </div>

          <!-- Filter Pills Kategori Hukum (Di dalam hero header navy di bawah deskripsi) -->
          <div class="mt-3 sm:mt-4 flex items-center gap-1.5 sm:gap-2 overflow-x-auto isf-no-scrollbar -mx-1 px-1 py-0.5" role="tablist" aria-label="Filter Subkategori Hukum">
            <button
              type="button"
              @click="navigateSubkategori(null)"
              :class="[
                'px-3 py-1.5 rounded text-[10px] sm:text-xs font-ui font-bold transition-all shrink-0 cursor-pointer',
                !currentSubkategori
                  ? 'bg-isf-red text-white'
                  : 'bg-[#1a2333] text-neutral-300 hover:bg-[#253247] hover:text-white border border-neutral-700/60'
              ]"
            >
              Semua Artikel
            </button>
            <button
              v-for="sub in subkategoriList"
              :key="sub.slug"
              type="button"
              @click="navigateSubkategori(sub.slug)"
              :class="[
                'px-3 py-1.5 rounded text-[10px] sm:text-xs font-ui font-bold transition-all shrink-0 cursor-pointer',
                currentSubkategori === sub.slug
                  ? 'bg-isf-red text-white'
                  : 'bg-[#1a2333] text-neutral-300 hover:bg-[#253247] hover:text-white border border-neutral-700/60'
              ]"
            >
              {{ sub.name }}
            </button>
            <button
              type="button"
              @click="navigateSubkategori('glosarium')"
              :class="[
                'px-3 py-1.5 rounded text-[10px] sm:text-xs font-ui font-bold transition-all shrink-0 cursor-pointer border',
                currentSubkategori === 'glosarium'
                  ? 'bg-amber-500 text-neutral-900 border-amber-600 shadow-xs'
                  : 'bg-[#1a2333] text-amber-300/90 hover:bg-[#253247] hover:text-amber-200 border border-amber-500/40'
              ]"
            >
              Glosarium A–Z
            </button>
          </div>
        </div>
      </div>
    </header>

    <!-- ═══ FILTER PENCARIAN & TANGGAL ═════════════════════ -->
    <RubrikSearchDateBar
      v-if="currentSubkategori !== 'glosarium'"
      :search-query="searchQuery"
      :selected-date="selectedDate"
      placeholder="Cari artikel hukum..."
      @update:search-query="onSearchQueryChange"
      @update:selected-date="onSelectedDateChange"
      @reset="resetSearchFilters"
    />

    <!-- ═══ 2. SKELETON LOADER (Presisi mencerminkan isi konten di Desktop & Mobile) ═══ -->
    <main v-if="status === 'loading' && !data" class="isf-mobile-gutter mx-auto w-full max-w-[1920px] px-4 sm:px-6 md:px-8 xl:px-12 mt-2 sm:mt-4 space-y-5 sm:space-y-12 animate-pulse" aria-busy="true" aria-label="Memuat konten rubrik Hukum">
      <!-- Section 1 Skeleton: List Mobile / Grid 4 Kolom Desktop -->
      <div class="bg-white border border-neutral-300 border-t border-t-isf-red shadow-xs overflow-hidden">
        <SectionHeadingSkeleton title-width="w-40 sm:w-52" eyebrow-width="w-24 sm:w-32" :class="sectionPad" />
        <div class="divide-y divide-neutral-200 lg:hidden">
          <div v-for="i in 4" :key="`mob-${i}`" class="flex items-start gap-3 px-3 py-3">
            <div class="w-20 aspect-square bg-neutral-200 shrink-0"></div>
            <div class="flex-1 space-y-1.5 min-w-0">
              <div class="h-2.5 w-16 bg-neutral-200"></div>
              <div class="h-[18px] w-full bg-neutral-300"></div>
              <div class="h-[18px] w-4/5 bg-neutral-300"></div>
              <div class="flex items-center justify-between pt-1">
                <div class="h-2.5 w-20 bg-neutral-200"></div>
                <div class="h-2.5 w-14 bg-neutral-200"></div>
              </div>
            </div>
          </div>
        </div>
        <div class="hidden lg:block p-6 lg:p-8">
          <div class="grid grid-cols-4 gap-6">
            <div
              v-for="i in 4"
              :key="i"
              class="flex flex-col justify-between bg-white border border-neutral-200/90 overflow-hidden"
            >
              <div class="aspect-[4/3] bg-neutral-200"></div>
              <div class="p-4 lg:p-5 flex-1 flex flex-col justify-between space-y-3">
                <div class="space-y-2">
                  <div class="h-3 w-20 bg-neutral-200"></div>
                  <div class="h-5 w-full bg-neutral-300"></div>
                  <div class="h-5 w-4/5 bg-neutral-300"></div>
                </div>
                <div class="pt-3 border-t border-neutral-100 space-y-1.5 mt-auto">
                  <div class="h-3 w-24 bg-neutral-200"></div>
                  <div class="h-2.5 w-16 bg-neutral-200"></div>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- Section 2 Skeleton: Timeline Kasus Navy -->
 <div class="bg-isf-navy border border-neutral-800 border-t border-t-isf-red shadow-sm overflow-hidden">
        <SectionHeadingSkeleton :is-dark="true" title-width="w-48 sm:w-56" eyebrow-width="w-28 sm:w-36" :class="sectionPad" />
        <div class="p-4 sm:p-6 space-y-4">
 <div class="h-5 w-64 bg-neutral-700"></div>
 <div class="h-20 w-full bg-neutral-800/60"></div>
 <div class="h-16 w-full bg-neutral-800/40"></div>
        </div>
      </div>

      <!-- Section 3 Skeleton: Opini Pakar -->
 <div class="bg-white border border-neutral-300 border-t border-t-isf-red shadow-xs overflow-hidden">
        <SectionHeadingSkeleton title-width="w-44 sm:w-56" eyebrow-width="w-28 sm:w-36" :class="sectionPad" />
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 p-4">
          <div v-for="i in 4" :key="i" class="space-y-3 p-3 bg-white/60 border border-neutral-200">
            <div class="h-12 w-12 isf-dot-round bg-neutral-300"></div>
 <div class="h-4 w-3/4 bg-neutral-300"></div>
 <div class="h-3 w-1/2 bg-neutral-200"></div>
 <div class="h-4 sm:h-5 w-full bg-neutral-300"></div>
 <div class="h-3 w-full bg-neutral-200"></div>
 <div class="h-3 w-4/5 bg-neutral-200"></div>
          </div>
        </div>
      </div>
    </main>

    <!-- Error state -->
    <div v-else-if="status === 'error' && !data" class="mx-auto max-w-3xl py-16 px-4">
      <ErrorMessage
        message="Gagal memuat konten rubrik Hukum. Periksa koneksi Anda lalu coba lagi."
        retryable
        @retry="load"
      />
    </div>

    <!-- ═══ 3. LOADED CONTENT VIEW ═════════════════════════════════════════ -->
    <main v-else class="isf-mobile-gutter mx-auto w-full max-w-[1920px] px-4 sm:px-6 md:px-8 xl:px-12 mt-2 sm:mt-4 space-y-5 sm:space-y-12">
      <!-- ═══ SECTION 1: SOROTAN HUKUM (GRID 12 CARDS 4x3 + PAGINATION) ═════════════════════ -->
      <section
        v-if="isContentVisible('hukum_artikel') && currentSubkategori !== 'glosarium'"
        aria-labelledby="headline-hukum"
 class="bg-white border border-neutral-300 border-t border-t-isf-red shadow-xs overflow-hidden"
      >
        <div class="border-b border-neutral-200">
          <SectionHeading
            id="headline-hukum"
            :title="activeSubkategoriName ? `Daftar Artikel ${activeSubkategoriName}` : 'Sorotan Hukum'"
            size="lg"
            :class="sectionPad"
          >
            <template #eyebrow>
              <span class="sm:hidden">({{ meta.total }})</span>
              <span class="hidden sm:inline">{{ meta.total }} Total Artikel{{ activeSubkategoriName ? ` (${activeSubkategoriName})` : '' }}</span>
            </template>
          </SectionHeading>
        </div>

        <!-- Empty state jika tidak ada artikel -->
        <div v-if="articles.length === 0" class="py-16 text-center" :class="sectionPad">
          <p class="text-neutral-500 text-sm font-ui">
            Belum ada artikel yang diterbitkan untuk kategori ini.
          </p>
        </div>

        <!-- List Mobile / Grid 4 Kolom Desktop Artikel -->
        <IsfArticleListGrid
          v-else
          :items="articles.slice(0, 12)"
          default-author="Tim Riset ISF"
        />

        <!-- Pagination -->
        <div v-if="meta.total > 0" :class="['py-3 sm:py-5 flex justify-center border-t border-neutral-200', sectionPad]">
          <Pagination
            :current-page="meta.currentPage"
            :total-pages="Math.max(1, meta.lastPage)"
            @update:current-page="onPageChange"
          />
        </div>
      </section>

      <!-- ═══ SECTION 2: WIDGET TIMELINE KASUS HUKUM BESAR (NAVY) ═══════════ -->
      <section
        v-if="isContentVisible('hukum_timeline_kasus') && timelineKasus && timelineKasus.length > 0 && (!currentSubkategori || currentSubkategori === 'kasus')"
        aria-labelledby="timeline-kasus-title"
 class="isf-full-layer-section isf-full-layer-section--navy isf-full-layer-section--accent text-white border border-neutral-800 shadow-sm overflow-hidden"
      >
        <SectionHeading
          id="timeline-kasus-title"
          title="Timeline Kasus Hukum Besar"
          size="lg"
          :class="sectionPad"
        >
          <template #eyebrow>
            <span class="sm:hidden">({{ timelineKasus.length }})</span>
            <span class="hidden sm:inline">{{ timelineKasus.length }} Kasus</span>
          </template>
        </SectionHeading>

        <div :class="[sectionPad, 'py-4 sm:py-6']">
          <TimelineKasus :timelines="timelineKasus" :is-dark="true" />
        </div>
      </section>

      <!-- ═══ SECTION 3: WIDGET OPINI PAKAR HUKUM ═══════════════════ -->
      <section
        v-if="isContentVisible('hukum_opini_pakar') && opiniPakar && opiniPakar.length > 0 && !currentSubkategori"
        aria-labelledby="opini-pakar-title"
 class="bg-white border border-neutral-300 border-t border-t-isf-red shadow-xs overflow-hidden"
      >
        <div class="border-b border-neutral-200">
          <SectionHeading
            id="opini-pakar-title"
            title="Opini & Analisis Pakar Hukum"
            size="lg"
            :class="sectionPad"
          >
            <template #eyebrow>
              <span class="sm:hidden">({{ opiniPakar.length }})</span>
              <span class="hidden sm:inline">{{ opiniPakar.length }} Opini Pakar</span>
            </template>
          </SectionHeading>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 divide-y sm:divide-y-0 sm:divide-x divide-neutral-200">
          <router-link
            v-for="op in opiniPakar"
            :key="op.id || op.slug"
            :to="op.to || ('/artikel/hukum/' + op.slug)"
            class="group p-3 sm:p-5 flex flex-col justify-between hover:bg-neutral-50/80 transition-colors block cursor-pointer"
          >
            <div>
              <!-- Avatar & Pakar Info -->
              <div class="flex items-start gap-3 sm:block mb-2 sm:mb-3">
 <div class="w-14 h-14 sm:w-16 sm:h-16 rounded-full overflow-hidden bg-neutral-200 shrink-0 border border-neutral-200 shadow-2xs group-hover:ring-2 group-hover:ring-isf-red transition-all">
                  <img
                    v-if="op.expert_avatar"
                    :src="op.expert_avatar"
                    :alt="op.expert_name"
                    class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-300"
                    loading="lazy"
                  />
                  <div v-else class="w-full h-full flex items-center justify-center bg-neutral-100 text-neutral-400">
                    <IconUser class="w-8 h-8 sm:w-10 sm:h-10" />
                  </div>
                </div>

                <div class="min-w-0 flex-1 sm:mt-2.5">
                  <span class="text-[10px] font-ui font-bold uppercase tracking-wider text-isf-red block">
                    Dewan Pakar
                  </span>
                  <h4 class="font-ui font-bold text-sm sm:text-base text-neutral-900 mt-0.5 line-clamp-1 group-hover:text-isf-red transition-colors">
                    {{ op.expert_name }}
                  </h4>
                  <p class="text-xs text-neutral-500 font-medium line-clamp-1 mt-0.5">
                    {{ op.expert_title }}
                  </p>
                </div>
              </div>

              <!-- Judul Opini & Ringkasan (maks 3 baris) -->
              <h5 class="font-headline text-[17px] sm:text-[18px] font-bold text-neutral-900 mt-2 line-clamp-3 leading-snug group-hover:text-isf-red transition-colors">
                {{ op.title }}
              </h5>
              <p v-if="op.summary" class="text-xs font-serif text-neutral-600 line-clamp-2 mt-1.5 leading-relaxed">
                {{ op.summary }}
              </p>
            </div>

            <!-- Tautan Baca Opini Lengkap -->
            <div class="mt-3 sm:mt-4 pt-2.5 sm:pt-3 border-t border-neutral-200">
              <div
                class="inline-flex items-center gap-1.5 text-xs font-ui font-bold text-isf-red group-hover:text-isf-red-dark transition-colors"
              >
                <span>Baca Opini Lengkap</span>
                <IconArrowRight class="w-3.5 h-3.5 group-hover:translate-x-0.5 transition-transform" />
              </div>
            </div>
          </router-link>
        </div>
      </section>


      <!-- ═══ SECTION 5: GLOSARIUM HUKUM INTERAKTIF (DI SECTION AKHIR DI BAWAH ARTIKEL TERBARU) ═══ -->
      <section
        id="isf-glosarium-hukum-section"
        v-if="isContentVisible('hukum_glosarium') && (!currentSubkategori || currentSubkategori === 'glosarium')"
        aria-labelledby="glosarium-title"
 class="bg-white border border-neutral-300 border-t border-t-isf-red shadow-xs overflow-hidden"
      >
        <div class="border-b border-neutral-200">
          <SectionHeading
            id="glosarium-title"
            title="Glosarium Hukum"
            size="lg"
            :class="sectionPad"
          >
            <template #eyebrow>
              <span class="sm:hidden">({{ glosarium.length }})</span>
              <span class="hidden sm:inline">{{ glosarium.length }} Istilah</span>
            </template>
          </SectionHeading>
        </div>

        <div :class="[sectionPad, 'py-4 sm:py-6']">
          <GlosariumHukum
            :terms="glosarium"
            :is-dark="false"
          />
        </div>
      </section>

      <ChannelSurveyStrip
        v-if="isContentVisible('halaman_survei') && (data?.surveiTerkait || []).length > 0"
        :surveys="data?.surveiTerkait || []"
        channel-title="Hukum"
        :section-pad="sectionPad"
      />
    </main>
  </div>
</template>
