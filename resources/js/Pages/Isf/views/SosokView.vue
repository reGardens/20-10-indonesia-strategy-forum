<script setup>
/**
 * SosokView.vue — Direktori Profil Tokoh & Aktor Strategis Nasional (/sosok dan /sosok/:kategori).
 *
 * Mengimplementasikan:
 * - Header Hero bergaya editorial navy konsisten dengan rubrik Politik:
 *   Breadcrumb responsif (whitespace-nowrap & truncate), red kicker badge, serif heading, dan quick pill tabs.
 * - Multi-Filter: Klaster Kategori (Eksekutif, Legislatif, Yudikatif, dll.), Fokus Isu, dan Indeks Alfabet A-Z.
 * - Seksi 1: Tokoh Paling Berpengaruh (Featured Hero) dengan aksen border-t-2 border-t-isf-red dan layout 12-kolom.
 * - Seksi 2: Direktori Profil Tokoh Nasional dalam grid SosokCard responsif lengkap dengan pagination.
 * - Skeleton loader desktop dan mobile yang presisi mencerminkan struktur konten.
 * - Sinkronisasi URL query string agar tautan hasil filter shareable.
 * - Identitas visual: Navy #0B1220, Crimson Red #E10600, Cream #FBF9F4, serif editorial headline, Space Grotesk UI.
 */
import { computed, ref, watch } from 'vue'
import { useRoute, useRouter, RouterLink } from 'vue-router'
import {
  IconSearch,
  IconX,
  IconAward,
  IconArrowRight,
  IconChevronRight,
  IconFilter,
  IconUser,
  IconSparkles,
} from '@tabler/icons-vue'
import {
  SectionHeading,
  SectionHeadingSkeleton,
  SosokCard,
} from '@/Components/Isf'
import Button from '@/Components/UI/Button.vue'
import Pagination from '@/Components/UI/Pagination.vue'
import FilterSelect from '@/Components/UI/FilterSelect.vue'
import ErrorMessage from '@/Pages/Cms/components/shared/ErrorMessage.vue'
import { getSosok } from '@/api/services/isfPublicService'
import { useIsfContent } from '@/Composables/useIsfContent'
import { useLandingContentVisibility } from '@/Composables/useLandingContentVisibility'

const { isContentVisible } = useLandingContentVisibility()

const route = useRoute()
const router = useRouter()

const sectionPad = 'px-3 lg:px-4 xl:px-[30px]'

// Available alphabets
const alphabetList = ['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H', 'I', 'J', 'K', 'L', 'M', 'N', 'O', 'P', 'Q', 'R', 'S', 'T', 'U', 'V', 'W', 'X', 'Y', 'Z']

// Active category from route param (e.g. /sosok/eksekutif) or query (?kategori=eksekutif)
const currentKategori = computed(() => {
  return (route.params.kategori || route.query.kategori || 'semua').toLowerCase()
})

const currentIsu = computed(() => {
  return (route.query.isu || route.query.issue || 'semua').toLowerCase()
})

const currentAbjad = computed(() => {
  return (route.query.abjad || route.query.alphabet || 'semua').toUpperCase()
})

const currentSearch = ref(route.query.q || '')
const currentPage = ref(parseInt(route.query.page, 10) || 1)

let searchDebounce = null

// Fetch data sosok
const { data, status, load } = useIsfContent(() => {
  return getSosok({
    kategori: currentKategori.value,
    isu: currentIsu.value,
    abjad: currentAbjad.value,
    q: currentSearch.value,
    page: currentPage.value,
    limit: 12,
  })
})

const rubrik = computed(() => data.value?.rubrik || {
  title: 'Sosok',
  label: 'Sosok',
  description: 'Direktori komprehensif profil tokoh nasional, rekam jejak, skor pengaruh, dan pemetaan jejaring strategis.',
  kategoriOptions: [
    { slug: 'semua', name: 'Semua Tokoh' },
    { slug: 'eksekutif-birokrat', name: 'Eksekutif & Birokrat' },
    { slug: 'legislatif-politisi', name: 'Legislatif & Politisi' },
    { slug: 'hukum-yudikatif', name: 'Hukum & Yudikatif' },
    { slug: 'akademisi-pakar', name: 'Akademisi & Pakar' },
    { slug: 'ekonom-pelaku-usaha', name: 'Ekonom & Pelaku Usaha' },
    { slug: 'aktivis-masyarakat-sipil', name: 'Aktivis & Masyarakat Sipil' },
    { slug: 'tokoh-masyarakat-agama', name: 'Tokoh Masyarakat & Agama' },
  ],
  isuOptions: [
    { slug: 'semua', name: 'Semua Isu' },
    { slug: 'politik', name: 'Politik' },
    { slug: 'hukum', name: 'Hukum' },
    { slug: 'ekonomi', name: 'Ekonomi' },
    { slug: 'pertahanan', name: 'Pertahanan' },
    { slug: 'kebijakan', name: 'Kebijakan' },
  ],
  activeKategori: 'semua',
  activeIsu: 'semua',
  activeAbjad: 'semua',
})

const STATIC_SOSOK_KATEGORI = [
  'eksekutif-birokrat',
  'legislatif-politisi',
  'hukum-yudikatif',
  'akademisi-pakar',
  'ekonom-pelaku-usaha',
  'aktivis-masyarakat-sipil',
  'tokoh-masyarakat-agama',
  'politisi',
  'akademisi',
  'pengamat',
  'aktivis',
  'tokoh-masyarakat',
]

const hero = computed(() => data.value?.hero || null)
const items = computed(() => data.value?.items || [])
const meta = computed(() => data.value?.meta || { currentPage: 1, lastPage: 1, total: 0, perPage: 12 })

// Options untuk FilterSelect Isu & Abjad (Desain Simpel)
const isuSelectOptions = computed(() => {
  return (rubrik.value.isuOptions || []).map(opt => ({
    value: opt.slug,
    label: opt.name,
  }))
})

const abjadSelectOptions = computed(() => {
  const list = [{ value: 'SEMUA', label: 'Semua Huruf (A–Z)' }]
  alphabetList.forEach(letter => {
    list.push({ value: letter, label: `Huruf ${letter}` })
  })
  return list
})

const hasActiveFilter = computed(() => {
  return Boolean(
    (currentSearch.value && currentSearch.value.trim()) ||
    (currentIsu.value && currentIsu.value !== 'semua') ||
    (currentAbjad.value && currentAbjad.value !== 'SEMUA' && currentAbjad.value !== 'semua')
  )
})

function resetAllFilters() {
  currentSearch.value = ''
  currentPage.value = 1
  updateQuery({ isu: 'semua', abjad: 'semua', q: '', page: 1 })
}

// Dynamic Page Title
const activeKategoriName = computed(() => {
  const cat = currentKategori.value
  if (!cat || cat === 'semua') return null
  const opt = rubrik.value.kategoriOptions?.find(o => o.slug === cat)
  return opt?.name || cat
})

const pageTitle = computed(() => {
  const cat = currentKategori.value
  if (cat && cat !== 'semua') {
    const label = activeKategoriName.value || cat.toUpperCase()
    return `Tokoh ${label} — Rubrik Sosok · Indonesia Strategy Forum`
  }
  return 'Sosok & Tokoh Berpengaruh Nasional · Indonesia Strategy Forum'
})

function updateQuery(changes) {
  const newQuery = { ...route.query, ...changes }
  Object.keys(newQuery).forEach(key => {
    const val = newQuery[key] ? newQuery[key].toString().toLowerCase() : ''
    if (!val || val === 'semua' || (key === 'page' && Number(newQuery[key]) <= 1)) {
      delete newQuery[key]
    }
  })

  // Slug kategori standar memakai /sosok/:kategori; slug kategori dinamis dari CMS memakai /sosok?kategori=... agar tidak bentrok dengan /sosok/:slug (detail tokoh)
  if (changes.kategori !== undefined) {
    if (changes.kategori && changes.kategori !== 'semua') {
      if (STATIC_SOSOK_KATEGORI.includes(changes.kategori)) {
        delete newQuery.kategori
        router.push({ path: `/sosok/${changes.kategori}`, query: newQuery })
      } else {
        router.push({ path: '/sosok', query: { ...newQuery, kategori: changes.kategori } })
      }
      return
    } else {
      delete newQuery.kategori
      router.push({ path: '/sosok', query: newQuery })
      return
    }
  }

  router.push({ query: newQuery })
}

function selectKategori(slug) {
  currentPage.value = 1
  updateQuery({ kategori: slug, page: 1 })
}

function selectIsu(slug) {
  currentPage.value = 1
  updateQuery({ isu: slug, page: 1 })
}

function selectAbjad(letter) {
  currentPage.value = 1
  updateQuery({ abjad: letter, page: 1 })
}

function onSearchInput(e) {
  currentSearch.value = e.target.value
  clearTimeout(searchDebounce)
  searchDebounce = setTimeout(() => {
    currentPage.value = 1
    updateQuery({ q: currentSearch.value, page: 1 })
  }, 400)
}

function clearSearch() {
  currentSearch.value = ''
  currentPage.value = 1
  updateQuery({ q: '', page: 1 })
}

function onPageChange(page) {
  currentPage.value = page
  updateQuery({ page })
  if (typeof window !== 'undefined') {
    window.scrollTo({ top: 380, behavior: 'smooth' })
  }
}

// Watch route changes to reload data
watch(
  () => [route.params.kategori, route.query.kategori, route.query.isu, route.query.abjad, route.query.q, route.query.page],
  () => {
    currentSearch.value = route.query.q || ''
    currentPage.value = parseInt(route.query.page, 10) || 1
    load()
  },
  { immediate: true }
)

watch(
  pageTitle,
  (title) => {
    if (title && typeof document !== 'undefined') {
      document.title = title
    }
  },
  { immediate: true }
)
</script>

<template>
  <div class="isf-theme font-ui min-h-screen bg-white text-neutral-900 antialiased pb-20">
    <!-- ═══ 1. HEADER HERO RUBRIK SOSOK (Gaya Editorial Navy Ringkas) ═══ -->
    <header class="bg-isf-navy text-white border-b border-neutral-800 pt-2.5 sm:pt-6 lg:pt-8 pb-3.5 sm:pb-6">
      <div class="isf-mobile-gutter w-full px-4 sm:px-6 md:px-8 xl:px-12">
        <!-- Breadcrumb Nav -->
        <nav aria-label="Breadcrumb" class="flex flex-wrap items-center gap-x-1.5 gap-y-1 text-[10px] sm:text-xs text-neutral-400 mb-1.5 sm:mb-3 select-none min-w-0 leading-none">
          <RouterLink to="/beranda" class="whitespace-nowrap shrink-0 hover:text-white transition-colors">Beranda</RouterLink>
          <IconChevronRight class="w-3 h-3 opacity-60 shrink-0" />
          <RouterLink
            to="/sosok"
            :class="[
              'whitespace-nowrap shrink-0 transition-colors',
              currentKategori === 'semua' ? 'text-white font-bold' : 'hover:text-white'
            ]"
          >
            Sosok
          </RouterLink>
          <template v-if="currentKategori !== 'semua'">
            <IconChevronRight class="w-3 h-3 opacity-60 shrink-0" />
            <span class="text-white font-bold whitespace-nowrap shrink-0 capitalize">
              {{ rubrik.kategoriOptions?.find(o => o.slug === currentKategori)?.name || currentKategori }}
            </span>
          </template>
        </nav>

        <!-- Rubrik Title & Deskripsi -->
        <div>
          <div class="flex items-center gap-2 text-[10px] sm:text-xs font-ui tabular-nums font-bold tracking-widest text-isf-red uppercase mb-1">
            <span class="isf-dot-outline" style="width: 0.5rem; height: 0.5rem" aria-hidden="true"></span>
            <span>DIREKTORI TOKOH &amp; AKTOR STRATEGIS</span>
          </div>
          <h1 class="isf-rubrik-hero-title font-headline text-2xl sm:text-4xl lg:text-[42px] font-black tracking-[0.04em] leading-tight text-white">
            SOSOK
          </h1>
          <p class="text-xs sm:text-sm text-neutral-300 mt-1 sm:mt-1.5 max-w-3xl leading-relaxed line-clamp-3">
            {{ rubrik.description }}
          </p>

          <!-- FILTER KATEGORI TOKOH (Langsung tampil konsisten dengan halaman rubrik lain tanpa skeleton) -->
          <div class="mt-3 sm:mt-4 flex items-center gap-1.5 sm:gap-2 overflow-x-auto isf-no-scrollbar -mx-1 px-1 py-0.5" role="tablist" aria-label="Filter Kategori Sosok">
            <button
              v-for="cat in rubrik.kategoriOptions"
              :key="cat.slug"
              type="button"
              @click="selectKategori(cat.slug)"
              :class="[
                'px-3 py-1.5 sm:px-3.5 sm:py-1.5 rounded text-[10px] sm:text-xs font-ui font-bold transition-all shrink-0 cursor-pointer',
                currentKategori === cat.slug
                  ? 'bg-isf-red text-white'
                  : 'bg-[#1a2333] text-neutral-300 hover:bg-[#253247] hover:text-white border border-neutral-700/60'
              ]"
            >
              {{ cat.name }}
            </button>
          </div>
        </div>
      </div>
    </header>

    <!-- ═══ FILTER BAR (SEARCH, ISU, ABJAD RINGKAS DI MOBILE) ═══ -->
    <div class="bg-white py-2 sm:py-4 border-b border-neutral-200/70 sm:border-b-0">
      <div class="isf-mobile-gutter w-full px-4 sm:px-6 md:px-8 xl:px-12">
        <!-- Row: Semua Filter (Isu, Abjad, Search, Reset) -->
        <div class="flex flex-col sm:flex-row items-stretch sm:items-center sm:justify-end gap-2 sm:gap-3 text-xs">
          <!-- Dropdown Filters & Reset Row -->
          <div class="flex flex-wrap items-center justify-between sm:justify-end gap-2 sm:gap-3 order-2 sm:order-1">
            <!-- Filter Isu Dropdown (FilterSelect) -->
            <div class="flex items-center gap-1.5 text-xs text-neutral-600">
              <span class="text-neutral-500 font-medium whitespace-nowrap">Isu:</span>
              <FilterSelect
                :model-value="currentIsu"
                :options="isuSelectOptions"
                :is-dark="false"
                size="sm"
                aria-label="Filter Fokus Isu"
                @update:model-value="selectIsu"
              />
            </div>

            <!-- Filter Abjad A-Z Dropdown (FilterSelect) -->
            <div class="flex items-center gap-1.5 text-xs text-neutral-600">
              <span class="text-neutral-500 font-medium whitespace-nowrap">Abjad:</span>
              <FilterSelect
                :model-value="currentAbjad"
                :options="abjadSelectOptions"
                :is-dark="false"
                size="sm"
                aria-label="Filter Indeks Abjad A-Z"
                @update:model-value="selectAbjad"
              />
            </div>

            <!-- Tombol Reset Filter jika ada filter aktif -->
            <button
              v-if="hasActiveFilter"
              type="button"
              @click="resetAllFilters"
              class="inline-flex items-center gap-1 px-2.5 py-1 rounded-md text-xs font-medium text-isf-red bg-red-50 hover:bg-red-100 border border-red-200 transition-colors cursor-pointer"
              title="Reset semua filter pencarian"
            >
              <IconX class="w-3.5 h-3.5" />
              <span>Reset</span>
            </button>
          </div>

          <!-- Search Input Utama (Full width di mobile, rapi di kanan di desktop) -->
          <div class="relative w-full sm:w-60 md:w-72 order-1 sm:order-2">
            <IconSearch class="w-3.5 h-3.5 text-neutral-400 absolute left-2.5 top-1/2 -translate-y-1/2 pointer-events-none" />
            <input
              type="text"
              :value="currentSearch"
              placeholder="Cari tokoh..."
 class="w-full h-8 pl-8 pr-7 bg-neutral-50 border border-neutral-300 text-xs text-neutral-900 placeholder-neutral-400 focus:outline-none focus:bg-white focus:ring-1 focus:ring-isf-red focus:border-isf-red transition-all"
              @input="onSearchInput"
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
        </div>
      </div>
    </div>

    <!-- ═══ 2. SKELETON LOADER (Presisi mencerminkan struktur konten di Desktop & Mobile) ═══ -->
    <main
      v-if="status === 'loading' && !data"
      class="isf-mobile-gutter w-full px-4 sm:px-6 md:px-8 xl:px-12 mt-2 sm:mt-4 space-y-5 sm:space-y-12 animate-pulse"
      aria-busy="true"
      aria-label="Memuat direktori tokoh"
    >
      <!-- Grid Cards Skeleton (Presisi mencerminkan struktur kartu Sosok) -->
 <div class="bg-white border border-neutral-300 border-t border-t-isf-red shadow-xs overflow-hidden">
        <SectionHeadingSkeleton title-width="w-48 sm:w-56" eyebrow-width="w-24 sm:w-32" :class="sectionPad" />
        <div class="p-3 sm:p-6 lg:p-8">
          <div class="grid grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-2.5 sm:gap-5 lg:gap-6">
            <div
              v-for="n in 4"
              :key="n"
 class="flex flex-col justify-between bg-white border border-neutral-200/90 overflow-hidden"
            >
              <div class="aspect-square bg-neutral-200"></div>
              <div class="p-2.5 sm:p-5 flex-1 flex flex-col justify-between space-y-2">
                <div class="space-y-1.5 sm:space-y-2">
                  <div class="h-3 w-20 bg-neutral-200"></div>
 <div class="h-5 w-3/4 bg-neutral-300"></div>
 <div class="h-3 w-full bg-neutral-200"></div>
 <div class="h-3 w-4/5 bg-neutral-200"></div>
                </div>
                <div class="pt-2 border-t border-neutral-100 flex items-center justify-between text-xs mt-auto">
 <div class="h-3 w-20 bg-neutral-200"></div>
 <div class="h-3 w-10 bg-neutral-200"></div>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>
    </main>

    <!-- Error State -->
    <div v-else-if="status === 'error' && !data" class="mx-auto max-w-3xl py-16 px-4">
      <ErrorMessage
        message="Gagal memuat direktori tokoh. Harap coba beberapa saat lagi."
        action-label="Coba Lagi"
        retryable
        @retry="load"
      />
    </div>

    <!-- ═══ 3. LOADED CONTENT VIEW ═════════════════════════════════════════ -->
    <main v-else class="isf-mobile-gutter w-full px-4 sm:px-6 md:px-8 xl:px-12 mt-2 sm:mt-4 space-y-5 sm:space-y-12">

      <!-- ═══ DIREKTORI PROFIL TOKOH (GRID KARTU) ═════════════════ -->
      <section
        v-if="isContentVisible('sosok_direktori')"
        aria-labelledby="direktori-tokoh-title"
 class="bg-white border border-neutral-300 border-t border-t-isf-red shadow-xs overflow-hidden"
      >
        <div class="border-b border-neutral-200">
          <SectionHeading
            id="direktori-tokoh-title"
            :title="activeKategoriName ? (activeKategoriName.startsWith('Tokoh') ? `Daftar ${activeKategoriName}` : `Daftar Tokoh ${activeKategoriName}`) : 'Direktori Tokoh Nasional'"
            size="lg"
            :class="sectionPad"
          >
            <template #eyebrow>
              <span class="sm:hidden">({{ meta.total }})</span>
              <span class="hidden sm:inline">Menampilkan {{ meta.total }} Profil Tokoh{{ currentIsu !== 'semua' ? ` (Isu: ${currentIsu.toUpperCase()})` : '' }}</span>
            </template>
          </SectionHeading>
        </div>

        <!-- Empty State -->
        <div
          v-if="items.length === 0"
          class="p-12 text-center"
        >
 <div class="w-14 h-14 rounded-full bg-neutral-100 text-neutral-400 flex items-center justify-center mx-auto mb-4">
            <IconUser class="w-7 h-7" />
          </div>
          <h4 class="font-headline text-lg font-bold text-neutral-900 mb-1">
            Tidak Ada Tokoh yang Sesuai
          </h4>
          <p class="text-xs text-neutral-500 font-ui max-w-md mx-auto mb-4">
            Tidak ditemukan tokoh dengan kriteria pencarian atau filter yang Anda pilih. Coba sesuaikan kata kunci atau bersihkan filter.
          </p>
          <Button
            type="button"
            variant="outline"
            size="sm"
            @click="selectKategori('semua'); selectIsu('semua'); selectAbjad('semua'); clearSearch()"
          >
            Reset Semua Filter
          </Button>
        </div>

        <!-- Cards Grid -->
        <div v-else class="p-3 sm:p-6 lg:p-8">
          <div class="grid grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-2.5 sm:gap-5 lg:gap-6">
            <SosokCard
              v-for="tokoh in items"
              :key="tokoh.id"
              :tokoh="tokoh"
            />
          </div>
        </div>

        <!-- Pagination -->
        <div v-if="meta.lastPage > 1" :class="['py-3 sm:py-5 flex justify-center border-t border-neutral-200', sectionPad]">
          <Pagination
            :current-page="meta.currentPage"
            :total-pages="meta.lastPage"
            @update:current-page="onPageChange"
          />
        </div>
      </section>
    </main>
  </div>
</template>
