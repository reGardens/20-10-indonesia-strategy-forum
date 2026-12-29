<script setup>
/**
 * SosokDetailView.vue — Halaman Detail Tokoh Rubrik Sosok ISF (/sosok/:slug dan /sosok/:slug/:tab).
 *
 * Mengimplementasikan:
 * - Header Hero bergaya editorial navy konsisten dengan rubrik Politik, Hukum, & SosokView:
 *   Breadcrumb responsif (whitespace-nowrap & truncate anti-pecah kata), kicker badge merah,
 *   foto tokoh portrait, headline serif, badge kategori & skor pengaruh bintang emas,
 *   analisis ringkas ISF, tombol aksi ikuti & bagikan profil.
 * - 5 Tab dengan URL mandiri yang dapat dibuka langsung & dibagikan:
 *   - Tab 1: Profil & Rekam Jejak (/profil)
 *   - Tab 2: Analisis ISF & Rating (/analisis) [Skor Sorotan, Policy Matrix/Karya, & Indeks Tokoh #41 Rating & Ulasan Lengkap]
 *   - Tab 3: Jejaring & Afiliasi (/jejaring)
 *   - Tab 4: Berita & Aktivitas (/berita)
 *   - Tab 5: Kutipan & Kontroversi (/kontroversi)
 * - Penyelarasan visual identik dengan rubrik Politik:
 *   - Setiap seksi memiliki garis aksen merah khas ISF di atas border (`border-t-2 border-t-isf-red`).
 *   - Kartu berstruktur `rounded-lg border border-neutral-300 shadow-xs overflow-hidden`.
 *   - Header tiap seksi menggunakan SectionHeading dengan slot eyebrow di dalam `border-b border-neutral-200`.
 *   - Seksi Tokoh Terkait bergaris 4-kolom divide-neutral-200 dengan latar cream #FBF9F4 (persis Politik).
 *   - Seksi Berita Terkait berformat grid 2-kolom bergaris dengan line-clamp-2 (persis Politik).
 * - Transisi tab mulus tanpa scroll liar (scrollBehavior router guard & router.push tanpa window.scrollTo).
 * - Fungsionalitas penuh Rating & Ulasan Tokoh (#41):
 *   - Sub-tab: Karya (Policy Matrix), Tingkat Kesukaan (★ 4-5), Tidak Suka (★ 1-2)
 *   - Kondisi Guest: Callout login wajib akun ISF (data-testid="ulasan-login")
 *   - Kondisi User Sudah Mengulas: Kartu ulasan user (data-testid="ulasan-mine") + tombol Edit (data-testid="ulasan-edit")
 *   - Form Beri/Edit Ulasan: Rating bintang interaktif, textarea ulasan, checkbox anonim, pesan status & batal
 *   - Daftar Ulasan: ReviewCard dengan sebaran bintang (RatingSummary) dan tombol muat ulasan lainnya
 * - Identitas visual: Navy #0B1220, Crimson Red #E10600, Cream #FBF9F4, serif editorial headline, Space Grotesk UI.
 */
import { computed, nextTick, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { tokohFocalPosition } from '@/Utils/tokohFocal'
import {
  IconUser,
  IconAward,
  IconChartBar,
  IconNews,
  IconShare,
  IconCheck,
  IconHeart,
  IconBuildingBank,
  IconFileText,
  IconLock,
  IconPencil,
  IconCalendar,
  IconExternalLink,
  IconChevronRight,
  IconArrowRight,
  IconClock,
  IconThumbUp,
  IconThumbDown,
} from '@tabler/icons-vue'
import {
  ArtikelSkeleton,
  ImagePlaceholder,
  IsfLink,
  MonthCalendar,
  RatingSummary,
  ReviewCard,
  SectionHeading,
  StarRating,
  SosokCard,
} from '@/Components/Isf'
import Button from '@/Components/UI/Button.vue'
import Label from '@/Components/UI/Label.vue'
import Table from '@/Components/UI/Table.vue'
import TableHeader from '@/Components/UI/TableHeader.vue'
import TableBody from '@/Components/UI/TableBody.vue'
import TableRow from '@/Components/UI/TableRow.vue'
import TableHead from '@/Components/UI/TableHead.vue'
import TableCell from '@/Components/UI/TableCell.vue'
import Tabs from '@/Components/UI/Tabs.vue'
import ErrorMessage from '@/Pages/Cms/components/shared/ErrorMessage.vue'
import SosokSurveyEvaluasiTab from '@/Components/Isf/Survey/SosokSurveyEvaluasiTab.vue'
import { getSosok, getSosokDetail, getSurveiTokohByTokoh } from '@/api/services/isfPublicService'
import { getTokohUlasan, submitTokohUlasan } from '@/api/services/isfTokohReviewService'
import { useIsfContent } from '@/Composables/useIsfContent'
import { useUrlTab } from '@/Composables/useUrlTab'
import { useLandingContentVisibility } from '@/Composables/useLandingContentVisibility'
import { useMemberInteractions } from '@/Composables/useMemberInteractions'
import { formatDate } from '@/Utils/formatters'

const route = useRoute()
const router = useRouter()
const { isContentVisible } = useLandingContentVisibility()
const { roles, ensureLoaded: ensureInteractionsLoaded } = useMemberInteractions()

const sectionPad = 'px-3 lg:px-4 xl:px-[30px]'
const linkClass =
  'focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-isf-red focus-visible:ring-offset-2'

const slug = computed(() => route.params.slug)

// Tab active from route param (/sosok/:slug/:tab) with fallback to 'profil'
const activeTab = computed(() => {
  const t = route.params.tab
  const validTabs = ['profil', 'analisis', 'survei', 'berita']
  return validTabs.includes(t) ? t : 'profil'
})

const surveyEvaluasi = ref({
  eligible_tab: false,
  user_has_voted: false,
  parameters: [],
  candidate: null,
})
const surveyEvaluasiLoading = ref(false)

async function loadSurveyEvaluasi(currentSlug) {
  if (!currentSlug) return
  surveyEvaluasiLoading.value = true
  try {
    await ensureInteractionsLoaded()
    const res = await getSurveiTokohByTokoh(currentSlug)
    surveyEvaluasi.value = res || { eligible_tab: false, user_has_voted: false, parameters: [], candidate: null }
  } catch {
    surveyEvaluasi.value = { eligible_tab: false, user_has_voted: false, parameters: [], candidate: null }
  } finally {
    surveyEvaluasiLoading.value = false
  }
}

const isPureMemberRole = computed(() => roles.value.includes('member'))
const showSurveiEvaluasiTab = computed(() => Boolean(
  isPureMemberRole.value &&
  surveyEvaluasi.value?.eligible_tab &&
  surveyEvaluasi.value?.candidate
))

// Fetch detail tokoh sosok
const { data, status, load } = useIsfContent(() => {
  return getSosokDetail(slug.value)
})

const tokoh = computed(() => data.value?.tokoh || null)
const tabsData = computed(() => data.value?.tabs || {})
const calendarData = computed(() => data.value?.calendar || null)
const relatedTokoh = computed(() => data.value?.relatedTokoh || [])
const tokohEksekutif = computed(() => data.value?.tokohEksekutif || data.value?.relatedTokoh || [])
const tokohLegislatif = computed(() => data.value?.tokohLegislatif || data.value?.relatedTokoh || [])

// Non-functional local follow toggle
const isFollowing = ref(false)
function toggleFollow() {
  isFollowing.value = !isFollowing.value
}

function switchTab(tabKey) {
  if (tabKey === 'profil') {
    router.push({ path: `/sosok/${slug.value}` })
  } else {
    router.push({ path: `/sosok/${slug.value}/${tabKey}` })
  }
}

function shareUrl() {
  if (typeof navigator !== 'undefined' && navigator.share) {
    navigator.share({
      title: tokoh.value?.name,
      text: tokoh.value?.summary_analysis,
      url: window.location.href,
    }).catch(() => {})
  } else if (typeof navigator !== 'undefined' && navigator.clipboard) {
    navigator.clipboard.writeText(window.location.href)
    alert('Tautan berhasil disalin ke papan klip!')
  }
}

/* ══════════════════════════════════════════════════════════════════════════
 * INDEKS TOKOH: RATING & ULASAN (#41) LOGIC LENGKAP & TERUJI
 * ══════════════════════════════════════════════════════════════════════════ */
const reviewFilterTab = useUrlTab('karya', ['karya', 'suka', 'tidak-suka'], {
  param: 'subtab',
  route,
  router,
}) // 'karya' | 'suka' | 'tidak-suka'
const ulasan = ref(null)
const ulasanStatus = ref('loading') // loading | ready | error
const reviews = ref([])
const reviewPage = ref({ currentPage: 1, lastPage: 1, total: 0 })
const loadingMore = ref(false)
let ulasanRequest = 0

const summary = computed(() => {
  if (ulasan.value?.summary) {
    return ulasan.value.summary
  }
  const backendSummary = tabsData.value?.analisis?.ratingSummary
  return {
    average: Number(backendSummary?.average ?? tokoh.value?.rating_average ?? 0),
    total: Number(backendSummary?.total ?? tokoh.value?.rating_count ?? 0),
    distribution: backendSummary?.distribution ?? {},
    suka: backendSummary?.suka ?? 0,
    tidakSuka: backendSummary?.tidakSuka ?? 0,
  }
})

const ratingDisplay = computed(() => {
  const avg = Number(summary.value?.average || 0)
  return avg > 0 ? avg.toFixed(1) : '0.0'
})

const viewer = computed(
  () => ulasan.value?.viewer ?? { authenticated: false, myReview: null }
)

const reviewTab = computed(() =>
  reviewFilterTab.value === 'tidak-suka' ? 'tidak-suka' : 'suka'
)

const selectedPolicies = computed(() => {
  return tabsData.value?.analisis?.policies ?? []
})

const karyaCount = computed(() => {
  if (selectedPolicies.value.length > 0) {
    return selectedPolicies.value.length
  }
  return tabsData.value?.analisis?.policyMatrix?.rows?.length ??
    tokoh.value?.policyMatrix?.rows?.length ?? 0
})

const indeksStats = computed(() => [
  { key: 'karya', label: 'Karya', value: karyaCount.value },
  {
    key: 'suka',
    label: 'Tingkat Kesukaan',
    value: ulasan.value ? summary.value.suka : '–',
  },
  {
    key: 'tidak-suka',
    label: 'Tidak Suka',
    value: ulasan.value ? summary.value.tidakSuka : '–',
  },
])

const indeksTabs = computed(() => [
  { key: 'karya', label: `Karya (${karyaCount.value})` },
  { key: 'suka', label: `Tingkat Kesukaan (${summary.value.suka})` },
  { key: 'tidak-suka', label: `Tidak Suka (${summary.value.tidakSuka})` },
])

function applyUlasan(payload, { append = false } = {}) {
  ulasan.value = payload
  reviews.value = append
    ? [...reviews.value, ...(payload.reviews?.data ?? [])]
    : payload.reviews?.data ?? []
  reviewPage.value = {
    currentPage: payload.reviews?.currentPage ?? 1,
    lastPage: payload.reviews?.lastPage ?? 1,
    total: payload.reviews?.total ?? 0,
  }
}

async function loadUlasan({ page = 1, append = false } = {}) {
  const currentSlug = route.params.slug
  if (!currentSlug) return
  const requestId = ++ulasanRequest
  if (append) loadingMore.value = true
  else ulasanStatus.value = 'loading'
  try {
    const payload = await getTokohUlasan(currentSlug, {
      tab: reviewTab.value,
      page,
    })
    if (requestId !== ulasanRequest) return
    applyUlasan(payload, { append })
    ulasanStatus.value = 'ready'
  } catch {
    if (requestId !== ulasanRequest) return
    if (!append) ulasanStatus.value = 'error'
  } finally {
    if (requestId === ulasanRequest) loadingMore.value = false
  }
}

// Daftar ulasan dimuat ulang saat pindah antara "Tingkat Kesukaan" dan "Tidak Suka"
watch(reviewTab, () => {
  if (reviewFilterTab.value !== 'karya') {
    loadUlasan()
  }
})

/* Form ulasan */
const form = ref({ rating: 0, body: '', isAnonymous: false })
const formErrors = ref({})
const formMessage = ref('')
const submitting = ref(false)

function resetForm(myReview) {
  form.value = {
    rating: myReview?.rating ?? 0,
    body: myReview?.body ?? '',
    isAnonymous: myReview?.isAnonymous ?? false,
  }
  formErrors.value = {}
}

// Isi form dengan ulasan milik user (kirim ulang = perbarui)
watch(
  () => viewer.value.myReview?.updatedAt ?? null,
  () => resetForm(viewer.value.myReview)
)

const editing = ref(false)
const showForm = computed(
  () =>
    viewer.value.authenticated && (!viewer.value.myReview || editing.value)
)
const myReviewCard = computed(() => {
  const mine = viewer.value.myReview
  if (!mine) return null
  const name = mine.isAnonymous
    ? 'Anonim'
    : viewer.value.name || 'Pengguna ISF'
  return {
    id: 'mine',
    rating: mine.rating,
    body: mine.body,
    isAnonymous: mine.isAnonymous,
    isMine: true,
    author: {
      name,
      initials: mine.isAnonymous
        ? null
        : name
            .split(/\s+/)
            .filter(Boolean)
            .slice(0, 2)
            .map((p) => p[0].toUpperCase())
            .join(''),
    },
    updatedAt: mine.updatedAt,
  }
})

function startEdit() {
  resetForm(viewer.value.myReview)
  formMessage.value = ''
  editing.value = true
  nextTick(() => document.getElementById('ulasan-body')?.focus())
}

function cancelEdit() {
  editing.value = false
  resetForm(viewer.value.myReview)
  nextTick(() => document.getElementById('ulasan-edit-btn')?.focus())
}

const loginHref = computed(
  () => `/login?redirect=${encodeURIComponent(route.fullPath)}`
)

async function submitUlasan() {
  formErrors.value = {}
  formMessage.value = ''
  if (!form.value.rating) {
    formErrors.value = { rating: 'Pilih rating bintang 1–5.' }
    return
  }
  if (form.value.body.trim().length < 3) {
    formErrors.value = { body: 'Ulasan minimal 3 karakter.' }
    return
  }
  submitting.value = true
  const requestId = ++ulasanRequest
  try {
    const payload = await submitTokohUlasan(
      route.params.slug,
      {
        rating: form.value.rating,
        body: form.value.body.trim(),
        is_anonymous: form.value.isAnonymous,
      },
      { tab: reviewTab.value }
    )
    if (requestId === ulasanRequest) applyUlasan(payload)
    ulasanStatus.value = 'ready'
    editing.value = false
    formMessage.value =
      'Terima kasih, ulasan Anda tersimpan dan skor sudah diperbarui.'
  } catch (error) {
    const errStatus = error?.response?.status
    if (errStatus === 401 || errStatus === 403) {
      ulasan.value = {
        ...ulasan.value,
        viewer: { authenticated: false, myReview: null },
      }
      formMessage.value =
        'Sesi login berakhir. Silakan login kembali untuk mengirim ulasan.'
    } else if (errStatus === 422) {
      const errs = error.response.data?.errors ?? {}
      formErrors.value = Object.fromEntries(
        Object.entries(errs).map(([k, v]) => [
          k === 'is_anonymous' ? 'isAnonymous' : k,
          v[0],
        ])
      )
    } else if (errStatus === 429) {
      formMessage.value =
        'Terlalu banyak percobaan. Coba lagi dalam satu menit.'
    } else {
      formMessage.value =
        'Ulasan gagal dikirim. Periksa koneksi Anda lalu coba lagi.'
    }
  } finally {
    submitting.value = false
  }
}

// Watcher untuk perubahan slug (hanya scroll bila slug tokoh berganti, bukan saat ganti tab)
watch(
  () => route.params.slug,
  (newSlug, oldSlug) => {
    if (newSlug) {
      loadSurveyEvaluasi(newSlug)
    }
    if (oldSlug && newSlug === oldSlug) return
    load()
    if (typeof window !== 'undefined') {
      window.scrollTo({ top: 0, behavior: 'smooth' })
    }
  },
  { immediate: true }
)

// Watcher untuk activeTab: jika tab analisis dibuka, muat data ulasan
watch(
  () => activeTab.value,
  (tab) => {
    if (tab === 'analisis' && !ulasan.value) {
      loadUlasan()
    }
  },
  { immediate: true }
)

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

function tokohKategoriRoute(catSlug) {
  if (!catSlug) return '/sosok'
  return STATIC_SOSOK_KATEGORI.includes(catSlug)
    ? `/sosok/${catSlug}`
    : { path: '/sosok', query: { kategori: catSlug } }
}

// Jika user membuka /sosok/<slug-kategori-dinamis> secara langsung dan gagal 404 detail tokoh,
// periksa apakah slug tersebut merupakan kategori lembaga terdaftar di CMS lalu alihkan ke direktori Sosok.
watch(status, async (nextStatus) => {
  if (nextStatus !== 'error' || data.value || !slug.value) return
  if (STATIC_SOSOK_KATEGORI.includes(slug.value)) {
    router.replace({ path: `/sosok/${slug.value}` })
    return
  }
  try {
    const listRes = await getSosok({ limit: 1 })
    const opts = listRes?.rubrik?.kategoriOptions || []
    if (opts.some((o) => o.slug === slug.value && o.slug !== 'semua')) {
      router.replace({ path: '/sosok', query: { kategori: slug.value } })
    }
  } catch {
    // Tetap tampilkan state error jika gagal memuat daftar kategori
  }
})

// Update document title
watch(
  () => tokoh.value?.name,
  (name) => {
    if (name && typeof document !== 'undefined') {
      document.title = `${name} — Profil Sosok · ISF`
    }
  },
  { immediate: true }
)
</script>

<template>
  <div class="isf-content-layer font-ui min-h-screen bg-white text-neutral-900 antialiased pb-20">
    <!-- ═══ 1. HEADER HERO RUBRIK SOSOK (GAYA EDITORIAL NAVY KONSISTEN) ═════ -->
    <header class="bg-isf-navy text-white border-b border-neutral-800 pt-2.5 sm:pt-6 lg:pt-8 pb-0">
      <div class="isf-mobile-gutter mx-auto w-full max-w-[1920px] px-4 sm:px-6 md:px-8 xl:px-12">
        <!-- Breadcrumb Nav: Responsive with anti-breaking letter classes -->
        <nav aria-label="Breadcrumb" class="flex flex-wrap items-center gap-x-2 gap-y-1 text-[10px] sm:text-xs text-neutral-400 mb-2.5 sm:mb-5 select-none min-w-0 leading-none">
          <router-link to="/beranda" class="whitespace-nowrap shrink-0 hover:text-white transition-colors">Beranda</router-link>
          <IconChevronRight class="w-3.5 h-3.5 opacity-60 shrink-0" />
          <router-link to="/sosok" class="whitespace-nowrap shrink-0 hover:text-white transition-colors">Sosok</router-link>
          <template v-if="tokoh?.role_category">
            <IconChevronRight class="w-3.5 h-3.5 opacity-60 shrink-0" />
            <router-link :to="tokohKategoriRoute(tokoh.role_category)" class="whitespace-nowrap shrink-0 hover:text-white transition-colors capitalize">
              {{ tokoh.role_category_label || tokoh.role_category }}
            </router-link>
          </template>
          <IconChevronRight class="w-3.5 h-3.5 opacity-60 shrink-0" />
          <span class="text-white font-bold whitespace-nowrap shrink-0 truncate max-w-[180px] sm:max-w-xs md:max-w-md">
            {{ tokoh?.name || 'Detail Tokoh' }}
          </span>
        </nav>

        <!-- Kicker Badge & Tokoh Header -->
        <div v-if="tokoh" class="pb-8">
          <div class="flex items-center gap-2 text-xs font-ui tabular-nums font-bold tracking-widest text-isf-red uppercase mb-3">
            <span class="inline-block w-2.5 h-2.5 bg-isf-red rounded-xs"></span>
            <span>DIREKTORI TOKOH & AKTOR STRATEGIS</span>
          </div>

          <!-- Hero Profile Grid (Compact horizontal top row on mobile, 12-Col on md+) -->
          <div class="grid grid-cols-[6.25rem_minmax(0,1fr)] sm:grid-cols-[8rem_minmax(0,1fr)] md:grid-cols-12 gap-x-3.5 gap-y-3 sm:gap-x-5 sm:gap-y-4 md:gap-x-6 lg:gap-x-8 items-start">
            <!-- Left: Foto Tokoh Portrait (4:5) -->
            <div class="md:col-span-4 lg:col-span-3 md:row-span-2">
              <div class="relative aspect-[4/5] overflow-hidden border border-neutral-700/80 shadow-md bg-neutral-900 rounded-xs md:rounded-none">
                <img
                  v-if="tokoh.photo_url"
                  :src="tokoh.photo_url"
                  :alt="tokoh.photo_alt || tokoh.name"
                  :style="{ objectPosition: tokohFocalPosition(tokoh) }"
                  class="w-full h-full object-cover"
                />
                <div v-else class="w-full h-full flex items-center justify-center text-neutral-600">
                  <IconUser class="w-12 h-12 md:w-20 md:h-20 opacity-30" />
                </div>

                <div
                  v-if="tokoh.is_influential_weekly"
                  class="absolute bottom-1.5 left-1.5 right-1.5 md:bottom-2.5 md:left-2.5 md:right-auto text-center md:text-left px-1.5 py-0.5 md:px-2.5 rounded bg-isf-red text-white text-[8px] md:text-[10px] font-ui tabular-nums font-bold tracking-wider uppercase shadow-xs"
                >
                  Tokoh Pekan Ini
                </div>
              </div>
            </div>

            <!-- Right Top: Category, Rating, Nama & Jabatan -->
            <div class="min-w-0 md:col-span-8 lg:col-span-9">
              <!-- Badges & Skor -->
              <div class="flex flex-wrap items-center gap-1.5 mb-1.5 md:mb-2.5">
                <template v-if="Array.isArray(tokoh.role_category_labels) && tokoh.role_category_labels.length > 0">
                  <span
                    v-for="(label, bIdx) in tokoh.role_category_labels.slice(0, 2)"
                    :key="tokoh.role_categories?.[bIdx] || bIdx"
                    class="px-1.5 py-0.5 rounded bg-isf-red text-white text-[9px] md:text-[10px] font-ui tabular-nums font-bold uppercase tracking-wider leading-tight"
                  >
                    {{ label }}
                  </span>
                </template>
                <span
                  v-else
                  class="px-1.5 py-0.5 rounded bg-isf-red text-white text-[9px] md:text-[10px] font-ui tabular-nums font-bold uppercase tracking-wider leading-tight"
                >
                  {{ tokoh.role_category_label || tokoh.role_category }}
                </span>

                <button
                  type="button"
                  @click="switchTab('analisis')"
                  class="px-2 py-0.5 md:px-2.5 rounded bg-white/10 hover:bg-white/20 text-white text-[10px] md:text-xs font-ui tabular-nums font-bold flex items-center gap-1 border border-white/20 shadow-2xs transition-colors cursor-pointer"
                  title="Lihat Rating Pembaca"
                >
                  <span class="text-amber-400">★</span>
                  <span>Rating Pembaca {{ ratingDisplay }}/5</span>
                </button>
              </div>

              <!-- Tokoh Name & Position -->
              <h1 class="font-headline text-xl sm:text-3xl md:text-5xl lg:text-6xl font-black tracking-tight leading-[1.12] text-white mb-1 md:mb-2">
                {{ tokoh.name }}
              </h1>
              <p class="text-xs sm:text-sm md:text-lg text-neutral-300 font-ui font-medium leading-snug">
                {{ tokoh.position }}
              </p>
            </div>

            <!-- Issues tags, Ringkasan Profil, & Action Buttons -->
            <div class="col-span-2 md:col-span-8 lg:col-span-9 md:col-start-5 lg:col-start-4 flex flex-col justify-between">
              <div v-if="tokoh.issues && tokoh.issues.length" class="flex flex-wrap items-center gap-1.5 mb-3 md:mb-4">
                <span
                  v-for="isu in tokoh.issues"
                  :key="isu"
                  class="px-2 py-0.5 rounded bg-white/10 text-neutral-300 text-[10px] font-ui tabular-nums capitalize border border-white/10"
                >
                  #{{ isu }}
                </span>
              </div>

              <!-- Ringkasan Profil Singkat (Editorial Dark Box) -->
              <div class="p-3 sm:p-4 md:p-5 bg-white/5 border border-white/10 mb-3.5 md:mb-6 backdrop-blur-2xs">
                <div class="text-[10px] font-ui tabular-nums font-bold uppercase tracking-wider text-isf-red mb-1">
                  Profil Singkat
                </div>
                <p class="text-xs sm:text-sm md:text-[15px] text-neutral-200 font-serif italic leading-relaxed">
                  "{{ tokoh.summary_analysis || tokoh.bio }}"
                </p>
              </div>

              <!-- Action Buttons: Ikuti Tokoh & Bagikan -->
              <div class="flex flex-wrap items-center gap-2 sm:gap-3 pt-2.5 md:pt-3 border-t border-neutral-800">
                <button
                  type="button"
                  @click="toggleFollow"
                  :class="[
                    'inline-flex items-center gap-1.5 sm:gap-2 px-3.5 py-2 sm:px-5 sm:py-2.5 rounded-lg text-xs sm:text-sm font-bold font-ui transition-all cursor-pointer shadow-xs',
                    isFollowing
                      ? 'bg-neutral-800 text-white border border-neutral-700'
                      : 'bg-isf-red text-white hover:bg-red-700'
                  ]"
                  :aria-pressed="isFollowing"
                >
                  <IconCheck v-if="isFollowing" class="w-3.5 h-3.5 sm:w-4 sm:h-4 text-emerald-400" />
                  <IconHeart v-else class="w-3.5 h-3.5 sm:w-4 sm:h-4 text-white" />
                  <span>{{ isFollowing ? 'Mengikuti Tokoh' : 'Ikuti Pembaruan Tokoh' }}</span>
                </button>

                <button
                  type="button"
                  @click="shareUrl"
                  class="inline-flex items-center gap-1.5 px-3 py-2 sm:px-4 sm:py-2.5 rounded-lg border border-neutral-700 bg-white/10 hover:bg-white/20 text-white text-xs sm:text-sm font-semibold font-ui cursor-pointer transition-colors"
                >
                  <IconShare class="w-3.5 h-3.5 sm:w-4 sm:h-4 text-neutral-300" />
                  <span>Bagikan Profil</span>
                </button>
              </div>
            </div>
          </div>
        </div>

        <!-- ═══ 2. 5 TAB NAVIGATOR WITH DEDICATED URLS (NAVY HEADER BAR) ═════ -->
        <nav
          v-if="tokoh"
          aria-label="Navigasi Tab Tokoh"
          class="border-t border-neutral-800 flex items-center gap-1 sm:gap-2 overflow-x-auto isf-no-scrollbar -mx-4 px-4 sm:mx-0 sm:px-0"
        >
          <!-- Tab 1: Profil -->
          <button
            type="button"
            @click="switchTab('profil')"
            :class="[
              'flex items-center gap-2 py-3.5 px-4 text-xs sm:text-sm font-bold font-ui border-b-2 whitespace-nowrap cursor-pointer transition-all shrink-0',
              activeTab === 'profil'
                ? 'border-isf-red text-white bg-white/5'
                : 'border-transparent text-neutral-400 hover:text-white hover:bg-white/5'
            ]"
          >
            <IconUser class="w-4 h-4" />
            <span>Profil & Rekam Jejak</span>
          </button>

          <!-- Tab 2: Rating Pembaca -->
          <button
            type="button"
            @click="switchTab('analisis')"
            :class="[
              'flex items-center gap-2 py-3.5 px-4 text-xs sm:text-sm font-bold font-ui border-b-2 whitespace-nowrap cursor-pointer transition-all shrink-0',
              activeTab === 'analisis'
                ? 'border-isf-red text-white bg-white/5'
                : 'border-transparent text-neutral-400 hover:text-white hover:bg-white/5'
            ]"
          >
            <IconChartBar class="w-4 h-4" />
            <span>Rating Pembaca</span>
            <span v-if="summary.total" class="px-1.5 py-0.2 rounded-full bg-isf-red text-[10px] text-white font-ui tabular-nums font-bold">
              {{ summary.total }}
            </span>
          </button>

          <!-- Tab: Survei & Evaluasi Parameter (Hanya muncul untuk role member yang sudah selesai mengisi survei sosok ini) -->
          <button
            v-if="showSurveiEvaluasiTab"
            type="button"
            data-testid="sosok-tab-survei"
            @click="switchTab('survei')"
            :class="[
              'flex items-center gap-2 py-3.5 px-4 text-xs sm:text-sm font-bold font-ui border-b-2 whitespace-nowrap cursor-pointer transition-all shrink-0',
              activeTab === 'survei'
                ? 'border-isf-red text-white bg-white/5'
                : 'border-transparent text-neutral-400 hover:text-white hover:bg-white/5'
            ]"
          >
            <IconChartBar class="w-4 h-4" />
            <span>Survei &amp; Evaluasi Parameter</span>
          </button>

          <!-- Tab 3: Berita & Aktivitas -->
          <button
            type="button"
            @click="switchTab('berita')"
            :class="[
              'flex items-center gap-2 py-3.5 px-4 text-xs sm:text-sm font-bold font-ui border-b-2 whitespace-nowrap cursor-pointer transition-all shrink-0',
              activeTab === 'berita'
                ? 'border-isf-red text-white bg-white/5'
                : 'border-transparent text-neutral-400 hover:text-white hover:bg-white/5'
            ]"
          >
            <IconNews class="w-4 h-4" />
            <span>Berita & Aktivitas</span>
            <span
              v-if="tabsData.berita?.articles?.length"
              class="px-1.5 py-0.2 rounded-full bg-isf-red text-[10px] text-white font-ui tabular-nums font-bold"
            >
              {{ tabsData.berita.articles.length }}
            </span>
          </button>
        </nav>
      </div>
    </header>

    <!-- ═══ 2. SKELETON LOADER (Presisi mencerminkan struktur detail konten) ═══ -->
    <main
      v-if="status === 'loading' && !data"
      class="isf-mobile-gutter mx-auto w-full max-w-[1920px] px-4 sm:px-6 md:px-8 xl:px-12 mt-4 sm:mt-8 space-y-5 sm:space-y-12 animate-pulse"
      aria-busy="true"
      aria-label="Memuat data profil tokoh"
    >
 <div class="bg-white border border-neutral-300 border-t border-t-isf-red p-4 sm:p-8 space-y-4">
 <div class="h-4 w-40 bg-neutral-200"></div>
 <div class="h-10 w-3/4 bg-neutral-300"></div>
 <div class="h-4 w-1/2 bg-neutral-200"></div>
      </div>
    </main>

    <!-- Error / 404 State -->
    <div v-else-if="status === 'error' || status === 'not-found'" class="mx-auto max-w-3xl py-16 px-4">
      <ErrorMessage
        title="Profil Tokoh Tidak Ditemukan"
        message="Profil tokoh tidak ditemukan atau belum dipublikasikan."
        action-label="Kembali ke Direktori Sosok"
        @retry="router.push('/sosok')"
      />
    </div>

    <!-- ═══ 3. LOADED CONTENT VIEW (STANDAR POLITIS KONSISTEN) ═══════════════ -->
    <main v-else-if="tokoh" class="isf-mobile-gutter mx-auto w-full max-w-[1920px] px-4 sm:px-6 md:px-8 xl:px-12 mt-4 sm:mt-8 space-y-5 sm:space-y-12">
      <!-- ── TAB 1: PROFIL & REKAM JEJAK ───────────────────────────────── -->
      <div v-if="activeTab === 'profil'" class="space-y-5 sm:space-y-12">
        <!-- 1.1 Narasi Biografi: Bergaya Card Editorial dengan BORDER-T-4 ISF-RED -->
        <section
          v-if="isContentVisible('sosok_biografi')"
          aria-labelledby="biografi-tokoh-title"
 class="bg-white border border-neutral-300 border-t border-t-isf-red shadow-xs overflow-hidden"
        >
          <div class="border-b border-neutral-200">
            <SectionHeading
              id="biografi-tokoh-title"
              title="Biografi & Perjalanan Karier"
              size="lg"
              :class="sectionPad"
            >
              <template #eyebrow>Rekam Jejak Kepemimpinan</template>
            </SectionHeading>
          </div>
          <div :class="[sectionPad, 'py-5 sm:py-6 lg:py-8']">
            <p class="text-sm sm:text-base text-neutral-700 font-serif leading-relaxed whitespace-pre-line">
              {{ tabsData.profil?.bio || tokoh.bio || 'Belum ada data biografi naratif yang dicatat untuk tokoh ini.' }}
            </p>
          </div>
        </section>

        <!-- 1.2 Linimasa Karier & Pengabdian Strategis: BORDER-T-4 ISF-RED -->
        <section
          v-if="isContentVisible('sosok_linimasa')"
          aria-labelledby="karier-jabatan-title"
 class="bg-white border border-neutral-300 border-t border-t-isf-red shadow-xs overflow-hidden"
        >
          <div class="border-b border-neutral-200">
            <SectionHeading
              id="karier-jabatan-title"
              title="Linimasa Karier & Pengabdian Strategis"
              size="lg"
              :class="sectionPad"
            >
              <template #eyebrow>Kronologi Peran Publik & Pendidikan Formal</template>
            </SectionHeading>
          </div>

          <div :class="[sectionPad, 'py-6 lg:py-8']">
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-8 lg:gap-12">
              <!-- Kiri: Linimasa Jabatan -->
              <div>
                <h4 class="font-headline text-base sm:text-lg font-bold text-neutral-950 mb-4 pb-2 border-b border-neutral-200 flex items-center gap-2">
                  <span class="inline-block w-2.5 h-2.5 bg-isf-red rounded-xs"></span>
                  <span>Linimasa Jabatan & Peran</span>
                </h4>

                <div v-if="!tabsData.profil?.career_timeline?.length" class="py-8 text-center text-xs text-neutral-400 font-ui">
                  Belum ada linimasa karier terdaftar.
                </div>

                <div v-else class="relative border-l-2 border-neutral-200 ml-3 space-y-6 pb-2">
                  <div v-for="(item, idx) in tabsData.profil.career_timeline" :key="idx" class="relative pl-6">
                    <div class="absolute -left-[9px] top-1 w-4 h-4 rounded-full bg-isf-red border-4 border-white shadow-2xs"></div>
                    <span class="text-xs font-ui tabular-nums font-bold text-isf-red">{{ item.year }}</span>
                    <h5 class="text-sm font-bold text-neutral-900 mt-0.5">{{ item.title }}</h5>
                    <p class="text-xs text-neutral-600 font-ui mt-1 leading-relaxed">{{ item.description }}</p>
                  </div>
                </div>
              </div>

              <!-- Kanan: Pendidikan Formal -->
              <div>
                <h4 class="font-headline text-base sm:text-lg font-bold text-neutral-950 mb-4 pb-2 border-b border-neutral-200 flex items-center gap-2">
                  <span class="inline-block w-2.5 h-2.5 bg-isf-red rounded-xs"></span>
                  <span>Latar Belakang Pendidikan</span>
                </h4>
                <div v-if="!tabsData.profil?.education?.length" class="py-6 text-center text-xs text-neutral-400">
                  Belum ada catatan pendidikan formal.
                </div>
                <div v-else class="space-y-2.5">
 <div v-for="(edu, idx) in tabsData.profil.education" :key="idx" class="isf-card-hover flex items-start justify-between p-3 bg-neutral-50 border border-neutral-200">
                    <div>
                      <div class="text-xs font-bold text-neutral-900">{{ edu.degree }}</div>
                      <div class="text-[10px] text-neutral-600 font-ui">{{ edu.institution }}</div>
                    </div>
                    <span class="text-[10px] font-ui tabular-nums font-bold text-isf-red">{{ edu.year }}</span>
                  </div>
                </div>
              </div>
            </div>
          </div>
        </section>

        <!-- 1.3 Artikel Terkait (Auto-list artikel terbit yang menautkan tokoh ini) -->
        <section
          v-if="isContentVisible('sosok_artikel_terkait') && tabsData.berita?.articles?.length"
          aria-labelledby="profil-artikel-terkait-title"
          class="bg-white border border-neutral-300 border-t border-t-isf-red shadow-xs overflow-hidden"
        >
          <div class="border-b border-neutral-200">
            <SectionHeading
              id="profil-artikel-terkait-title"
              title="Artikel Terkait"
              size="lg"
              :class="sectionPad"
            >
              <template #eyebrow>
                <span class="sm:hidden">({{ tabsData.berita.articles.length }})</span>
                <span class="hidden sm:inline">{{ tabsData.berita.articles.length }} Artikel Terhubung dengan {{ tokoh.name }}</span>
              </template>
            </SectionHeading>
          </div>

          <div class="grid grid-cols-1 lg:grid-cols-2">
            <IsfLink
              v-for="item in tabsData.berita.articles"
              :key="`profil-${item.slug}`"
              :to="item.to || `/artikel/${item.slug}`"
              :class="[
                linkClass,
                'isf-card-hover bg-white group grid min-w-0 grid-cols-[5rem_minmax(0,1fr)] sm:grid-cols-[7.5rem_minmax(0,1fr)] items-start gap-3 sm:gap-5 border-b border-neutral-200 px-3 py-3 sm:px-4 sm:py-5 xl:px-[30px] lg:[&:nth-child(odd)]:border-r last:border-b-0 lg:[&:nth-last-child(2):nth-child(odd)]:border-b-0'
              ]"
            >
              <ImagePlaceholder
                :label="item.imageAlt || item.title"
                :src="item.imageUrl || ''"
                aspect="square"
                bare
              />
              <div class="min-w-0 flex flex-col">
                <span class="isf-kicker isf-kicker--compact text-isf-red">
                  {{ item.category }}{{ item.subcategory ? ` · ${item.subcategory}` : '' }}
                </span>
                <span class="isf-headline isf-headline--bold mt-0.5 block text-[17px] sm:text-[19px] leading-[1.2] group-hover:text-isf-red xl:text-[22px] transition-colors line-clamp-3">
                  {{ item.title }}
                </span>
                <p v-if="item.summary" class="mt-1 block font-serif text-[13px] sm:text-[14px] leading-[1.45] text-neutral-600 line-clamp-2">
                  {{ item.summary }}
                </p>
                <div class="isf-byline mt-1.5 sm:mt-2.5 flex items-center gap-2">
                  <time v-if="item.publishedAt" :datetime="item.publishedAt" class="isf-date">
                    {{ formatDate(item.publishedAt) }}
                  </time>
                </div>
              </div>
            </IsfLink>
          </div>
        </section>
      </div>

      <!-- ── TAB 2: ANALISIS ISF & RATING (#41) ────────────────────────── -->
      <div v-else-if="activeTab === 'analisis'" class="space-y-5 sm:space-y-12">
        <!-- 2.1 INDEKS TOKOH: RATING & ULASAN PUBLIK (#41): BORDER-T-4 ISF-RED -->
        <section
          v-if="isContentVisible('sosok_indeks')"
          aria-labelledby="indeks-tokoh-heading"
 class="bg-white border border-neutral-300 border-t border-t-isf-red shadow-xs overflow-hidden"
        >
          <div class="border-b border-neutral-200">
            <SectionHeading
              id="indeks-tokoh-heading"
              title="Indeks Persepsi Publik & Jejak Kebijakan"
              size="lg"
              :class="sectionPad"
            >
              <template #eyebrow>Evaluasi Partisipatif & Rekam Jejak RUU (#41)</template>
            </SectionHeading>
          </div>

          <div :class="[sectionPad, 'py-5 sm:py-6 lg:py-8 space-y-6']">
            <!-- Rerata Star Callout Pill -->
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-4 border-b border-neutral-200">
              <div>
                <h4 class="font-headline text-lg sm:text-xl font-bold text-neutral-950">
                  Tingkat Kepuasan & Jejak Kebijakan
                </h4>
                <p class="text-xs text-neutral-500 font-ui mt-0.5">
                  Partisipasi anggota terverifikasi dalam mengevaluasi kepemimpinan, integritas, dan capaian kebijakan tokoh.
                </p>
              </div>

              <div class="flex items-center gap-2 text-xs font-ui tabular-nums font-bold px-3 py-1.5 rounded-lg bg-[#0B1220] text-white shrink-0 shadow-2xs">
                <span class="text-amber-400">★</span>
                <span>Rerata {{ Number(summary.average || 0).toFixed(1) }} ({{ summary.total }} ulasan)</span>
              </div>
            </div>

            <!-- Komponen RatingSummary Terstandarisasi -->
            <RatingSummary
              :class="{ 'opacity-60': ulasanStatus === 'loading' && !ulasan }"
              :average="summary.average"
              :total="summary.total"
              :distribution="summary.distribution"
              :aria-busy="ulasanStatus === 'loading' ? 'true' : 'false'"
            />

            <!-- Sub-Tabs: Karya | Tingkat Kesukaan (★ 4-5) | Tidak Suka (★ 1-2) -->
            <Tabs
              v-model="reviewFilterTab"
              :tabs="indeksTabs"
              variant="pills"
            >
              <template #icon-karya>
                <IconFileText class="h-4 w-4" aria-hidden="true" />
              </template>
              <template #icon-suka>
                <IconThumbUp class="h-4 w-4" aria-hidden="true" />
              </template>
              <template #icon-tidak-suka>
                <IconThumbDown class="h-4 w-4" aria-hidden="true" />
              </template>
            </Tabs>

            <!-- SUB-TAB 1: KARYA (Policy Matrix / Jejak Kebijakan) -->
            <section
              v-if="reviewFilterTab === 'karya'"
              aria-labelledby="jejak-kebijakan"
              class="space-y-4 pt-2"
            >
              <div class="flex items-center justify-between">
                <h4 id="jejak-kebijakan" class="font-headline text-base font-bold text-neutral-900">
                  Jejak Kebijakan (Policy Matrix)
                </h4>
                <span class="text-xs text-neutral-500 font-ui tabular-nums">{{ karyaCount }} instrumen kebijakan</span>
              </div>

              <div v-if="!karyaCount" class="py-8 text-center text-xs text-neutral-400 font-ui">
                Belum ada data jejak kebijakan (policy matrix) yang dicatat untuk tokoh ini.
              </div>

              <!-- Daftar Kebijakan & Regulasi Terpilih (Relasi Master Kebijakan & Regulasi) -->
              <div v-else-if="selectedPolicies.length > 0" class="grid grid-cols-1 md:grid-cols-2 gap-3">
                <div
                  v-for="(pol, pIdx) in selectedPolicies"
                  :key="pol.id || pol.slug || pIdx"
                  class="isf-card-hover border border-neutral-200 bg-neutral-50/70 p-3.5 rounded-xs flex flex-col gap-1"
                >
                  <div class="flex items-start gap-2">
                    <span class="inline-flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-isf-red/10 text-isf-red font-ui text-[10px] font-bold tabular-nums">
                      {{ pIdx + 1 }}
                    </span>
                    <div class="min-w-0">
                      <h5 class="text-sm font-bold text-neutral-900 leading-snug">{{ pol.nama }}</h5>
                      <p v-if="pol.deskripsi" class="text-xs text-neutral-600 mt-1 leading-relaxed">
                        {{ pol.deskripsi }}
                      </p>
                    </div>
                  </div>
                </div>
              </div>

 <div v-else class="overflow-x-auto border border-neutral-200">
                <Table class="min-w-[44rem]">
                  <caption class="sr-only">
                    Keterlibatan {{ tokoh.name }} per kebijakan/RUU dan tahap
                  </caption>
                  <TableHeader class="bg-neutral-50">
                    <TableRow>
                      <TableHead class="p-3 text-neutral-700 font-bold">Kebijakan / RUU</TableHead>
                      <TableHead class="p-3 text-neutral-700 font-bold">Tahap</TableHead>
                      <TableHead
                        v-for="col in (tabsData.analisis?.policyMatrix?.columns ?? tokoh.policyMatrix?.columns ?? [])"
                        :key="col"
                        class="p-3 text-center text-neutral-700 font-bold"
                      >
                        {{ col }}
                      </TableHead>
                    </TableRow>
                  </TableHeader>
                  <TableBody class="text-xs">
                    <TableRow
                      v-for="(row, rIdx) in (tabsData.analisis?.policyMatrix?.rows ?? tokoh.policyMatrix?.rows ?? [])"
                      :key="rIdx"
                    >
                      <TableHead scope="row" class="p-3 font-semibold text-neutral-900">
                        {{ row.kebijakan }}
                      </TableHead>
                      <TableCell class="p-3 text-neutral-600 font-ui tabular-nums">{{ row.tahap }}</TableCell>
                      <TableCell
                        v-for="(inv, iIdx) in row.involvement"
                        :key="iIdx"
                        class="p-3 text-center"
                      >
                        <span v-if="inv" class="inline-block w-4 h-4 rounded-full bg-emerald-600 text-white font-bold leading-none text-center">✓</span>
                        <span v-else class="text-neutral-300">—</span>
                      </TableCell>
                    </TableRow>
                  </TableBody>
                </Table>
              </div>
            </section>

            <!-- SUB-TAB 2 & 3: TINGKAT KESUKAAN (4-5) / TIDAK SUKA (1-2) -->
            <section
              v-else
              :aria-label="reviewFilterTab === 'suka' ? 'Ulasan Tingkat Kesukaan' : 'Ulasan Tidak Suka'"
              :aria-busy="ulasanStatus === 'loading' ? 'true' : 'false'"
              data-testid="ulasan-list"
              class="space-y-4 pt-2"
            >
              <div v-if="ulasanStatus === 'loading'" class="py-8 text-center text-sm text-neutral-500 font-ui">
                Memuat ulasan pembaca…
              </div>

              <div v-else-if="ulasanStatus === 'error'" class="py-8 text-center text-sm text-neutral-600">
                Ulasan gagal dimuat.
                <button
                  type="button"
                  class="font-semibold text-isf-red underline underline-offset-2 ml-1 cursor-pointer"
                  @click="loadUlasan()"
                >
                  Coba lagi
                </button>
              </div>

              <div v-else-if="!reviews.length" class="py-8 text-center text-sm text-neutral-500 font-ui">
                {{
                  reviewFilterTab === 'suka'
                    ? 'Belum ada ulasan positif (bintang 4–5).'
                    : 'Belum ada kritik atau catatan evaluasi (bintang 1–2).'
                }}
              </div>

              <template v-else>
                <div class="divide-y divide-neutral-200">
                  <ReviewCard
                    v-for="review in reviews"
                    :key="review.id"
                    :review="review"
                  >
                    <template v-if="review.isMine" #action>
                      <Button
                        variant="outline"
                        size="sm"
                        aria-label="Edit ulasan Anda"
                        data-testid="ulasan-edit-list"
                        @click="startEdit"
                      >
                        <IconPencil class="mr-1.5 h-4 w-4" aria-hidden="true" />
                        Edit
                      </Button>
                    </template>
                  </ReviewCard>
                </div>

                <div v-if="reviewPage.currentPage < reviewPage.lastPage" class="pt-2 text-center">
                  <Button
                    variant="outline"
                    size="sm"
                    :disabled="loadingMore"
                    data-testid="ulasan-load-more"
                    @click="loadUlasan({ page: reviewPage.currentPage + 1, append: true })"
                  >
                    {{ loadingMore ? 'Memuat…' : 'Muat ulasan lainnya' }}
                  </Button>
                </div>
              </template>
            </section>

            <!-- ── FORM BERI ULASAN / KARTU ULASAN SAYA ────────────────────── -->
            <section
              aria-labelledby="beri-ulasan"
 class="space-y-4 border border-neutral-300 bg-neutral-50/60 p-5 sm:p-6 mt-6"
            >
              <h4 id="beri-ulasan" class="font-headline text-base font-bold text-neutral-900">
                {{
                  editing
                    ? 'Edit Ulasan Anda'
                    : viewer.myReview
                      ? 'Ulasan Anda'
                      : 'Beri Rating & Ulasan Tokoh'
                }}
              </h4>

              <!-- KONDISI 1: User Sudah Mengulas (Kartu Ulasan + Tombol Edit) -->
              <div
                v-if="viewer.authenticated && myReviewCard && !editing"
                data-testid="ulasan-mine"
                class="space-y-3"
              >
                <ReviewCard :review="myReviewCard">
                  <template #action>
                    <Button
                      id="ulasan-edit-btn"
                      variant="outline"
                      size="sm"
                      aria-label="Edit ulasan Anda"
                      data-testid="ulasan-edit"
                      @click="startEdit"
                    >
                      <IconPencil class="mr-1.5 h-4 w-4" aria-hidden="true" />
                      Edit Ulasan
                    </Button>
                  </template>
                </ReviewCard>
                <p v-if="formMessage" class="text-sm text-emerald-700 font-medium" role="status">
                  {{ formMessage }}
                </p>
              </div>

              <!-- KONDISI 2: Belum Login (Guest Callout) -->
              <div
                v-if="!viewer.authenticated"
 class="flex flex-wrap items-center gap-3 p-4 bg-white border border-neutral-200"
                data-testid="ulasan-login"
              >
                <IconLock class="h-5 w-5 text-neutral-500 shrink-0" aria-hidden="true" />
                <p class="text-xs sm:text-sm text-neutral-700 font-ui flex-1">
                  Login dengan akun ISF untuk memberi rating dan ulasan pada profil tokoh publik ini.
                </p>
                <a
                  :href="loginHref"
                  class="inline-flex items-center rounded-lg bg-isf-red px-4 py-2 font-ui text-xs font-bold uppercase tracking-wider text-white hover:bg-red-700 transition-colors shadow-2xs"
                >
                  Login untuk memberi ulasan
                </a>
                <p v-if="formMessage" class="w-full text-xs text-neutral-700" role="status">
                  {{ formMessage }}
                </p>
              </div>

              <!-- KONDISI 3: Form Beri / Edit Ulasan -->
              <form
                v-else-if="showForm"
                class="space-y-4"
                novalidate
                data-testid="ulasan-form"
                @submit.prevent="submitUlasan"
              >
                <!-- Rating Bintang -->
                <div class="space-y-1">
                  <p id="ulasan-rating-label" class="text-xs font-bold text-neutral-900 uppercase font-ui">
                    Rating Bintang (1–5)
                  </p>
                  <StarRating
                    v-model="form.rating"
                    interactive
                    size="lg"
                    label="Rating bintang untuk tokoh"
                    :describedby="formErrors.rating ? 'ulasan-rating-error' : undefined"
                  />
                  <p v-if="formErrors.rating" id="ulasan-rating-error" class="text-xs text-isf-red font-medium">
                    {{ formErrors.rating }}
                  </p>
                </div>

                <!-- Textarea Ulasan -->
                <div class="space-y-1">
                  <Label for="ulasan-body" class="text-xs font-bold text-neutral-900 uppercase font-ui">
                    Ulasan & Catatan Kinerja
                  </Label>
                  <textarea
                    id="ulasan-body"
                    v-model="form.body"
                    rows="4"
                    maxlength="2000"
                    placeholder="Tulis ulasan konstruktif mengenai rekam jejak, integritas, dan capaian kebijakan tokoh ini…"
                    :aria-invalid="formErrors.body ? 'true' : 'false'"
                    :aria-describedby="formErrors.body ? 'ulasan-body-error' : 'ulasan-body-count'"
 class="w-full border border-neutral-300 bg-white p-3 font-serif text-sm text-neutral-900 placeholder:text-neutral-400 focus:border-isf-red focus:outline-none focus:ring-1 focus:ring-isf-red"
                  ></textarea>
                  <p v-if="formErrors.body" id="ulasan-body-error" class="text-xs text-isf-red font-medium">
                    {{ formErrors.body }}
                  </p>
                  <p v-else id="ulasan-body-count" class="text-xs text-neutral-500 font-ui tabular-nums">
                    {{ form.body.length }}/2000 karakter
                  </p>
                </div>

                <!-- Checkbox Anonim -->
                <label class="flex items-start gap-2.5 text-xs text-neutral-800 cursor-pointer select-none">
                  <input
                    v-model="form.isAnonymous"
                    type="checkbox"
                    class="mt-0.5 h-4 w-4 accent-isf-red rounded border-neutral-300"
                    data-testid="ulasan-anonim"
                  />
                  <span>
                    <span class="font-bold">Kirim sebagai Anonim</span>
                    <span class="block text-[10px] text-neutral-500">
                      Nama Anda tidak akan ditampilkan pada kartu ulasan publik.
                    </span>
                  </span>
                </label>

                <!-- Tombol Submit & Batal -->
                <div class="flex flex-wrap items-center gap-3 pt-2">
                  <Button
                    type="submit"
                    class="bg-isf-red text-white hover:bg-red-700 shadow-2xs"
                    :disabled="submitting"
                  >
                    {{
                      submitting
                        ? 'Mengirim…'
                        : viewer.myReview
                          ? 'Simpan Perubahan'
                          : 'Kirim Ulasan'
                    }}
                  </Button>
                  <Button
                    v-if="editing"
                    type="button"
                    variant="outline"
                    :disabled="submitting"
                    data-testid="ulasan-batal"
                    @click="cancelEdit"
                  >
                    Batal
                  </Button>
                  <p v-if="formMessage" class="text-xs font-medium text-neutral-700" role="status">
                    {{ formMessage }}
                  </p>
                </div>
              </form>
            </section>
          </div>
        </section>
      </div>

      <!-- ── TAB SURVEI & EVALUASI PARAMETER (MEMBER YG SUDAH MENGISI SURVEI) ─ -->
      <div v-else-if="activeTab === 'survei'" class="space-y-5 sm:space-y-8">
        <div
          v-if="surveyEvaluasiLoading"
          data-testid="sosok-tab-survei-skeleton"
          class="bg-white border border-neutral-300 border-t border-t-isf-red p-4 sm:p-6 space-y-5 animate-pulse"
        >
          <div class="flex flex-wrap items-center justify-between gap-3 border-b border-neutral-200 pb-4">
            <div class="space-y-2">
              <div class="h-3 w-36 bg-neutral-200 rounded" />
              <div class="h-6 w-64 bg-neutral-200 rounded" />
            </div>
            <div class="h-8 w-40 bg-neutral-200 rounded" />
          </div>
          <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
            <div class="border border-neutral-200 p-4 space-y-3">
              <div class="h-4 w-40 bg-neutral-200 rounded" />
              <div class="h-8 w-24 bg-neutral-200 rounded" />
              <div v-for="n in 7" :key="n" class="h-5 bg-neutral-100 rounded" />
            </div>
            <div class="border border-neutral-200 p-4 space-y-3">
              <div class="h-4 w-44 bg-neutral-200 rounded" />
              <div class="h-8 w-24 bg-neutral-200 rounded" />
              <div v-for="n in 7" :key="n" class="h-5 bg-neutral-100 rounded" />
            </div>
          </div>
        </div>
        <SosokSurveyEvaluasiTab
          v-else-if="showSurveiEvaluasiTab"
          :candidate="surveyEvaluasi.candidate"
          :parameters="surveyEvaluasi.parameters"
        />
        <div
          v-else
          data-testid="sosok-tab-survei-locked"
          class="bg-white border border-neutral-300 border-t border-t-isf-red p-8 text-center space-y-3 shadow-xs"
        >
          <IconLock class="w-8 h-8 text-isf-red mx-auto" />
          <h3 class="font-headline text-lg font-bold text-isf-navy">
            Tab Survei &amp; Evaluasi Parameter Terkunci
          </h3>
          <p class="text-xs sm:text-sm text-neutral-600 max-w-md mx-auto">
            Tab ini hanya tersedia bagi akun role Member yang telah menyelesaikan pengisian survei untuk sosok ini.
          </p>
          <router-link
            to="/survei?kategori=sosok"
            class="inline-flex items-center gap-1.5 px-4 py-2 bg-isf-red text-white text-xs font-bold hover:bg-red-700 transition"
          >
            <span>Buka Halaman Survei Sosok</span>
            <IconArrowRight class="w-4 h-4" />
          </router-link>
        </div>
      </div>

      <!-- ── TAB 3: BERITA & AKTIVITAS (2 KOLOM ARTIKEL BERGARIS PERSIS POLITIK) ─ -->
      <div v-else-if="activeTab === 'berita'" class="space-y-5 sm:space-y-12">
        <section
          v-if="isContentVisible('sosok_berita')"
          aria-labelledby="berita-aktivitas-title"
 class="bg-white border border-neutral-300 border-t border-t-isf-red shadow-xs overflow-hidden"
        >
          <div class="border-b border-neutral-200">
            <SectionHeading
              id="berita-aktivitas-title"
              title="Feed Berita & Liputan Media Terkait"
              size="lg"
              :class="sectionPad"
            >
              <template #eyebrow>
                <span class="sm:hidden">({{ tabsData.berita?.articles?.length || 0 }})</span>
                <span class="hidden sm:inline">{{ tabsData.berita?.articles?.length || 0 }} Artikel Terhubung dengan {{ tokoh.name }}</span>
              </template>
            </SectionHeading>
          </div>

          <div v-if="!tabsData.berita?.articles?.length" :class="[sectionPad, 'py-16 text-center']">
            <p class="text-neutral-500 text-sm font-ui">
              Belum ada artikel berita yang menyebut nama tokoh ini secara langsung.
            </p>
          </div>

          <!-- 2 Kolom Artikel Bergaris persis seperti di PolitikView -->
          <div v-else class="grid grid-cols-1 lg:grid-cols-2">
            <IsfLink
              v-for="item in tabsData.berita.articles"
              :key="item.slug"
              :to="item.to || `/artikel/${item.slug}`"
              :class="[
                linkClass,
                'isf-card-hover bg-white group grid min-w-0 grid-cols-[5rem_minmax(0,1fr)] sm:grid-cols-[7.5rem_minmax(0,1fr)] items-start gap-3 sm:gap-5 border-b border-neutral-200 px-3 py-3 sm:px-4 sm:py-5 xl:px-[30px] lg:[&:nth-child(odd)]:border-r last:border-b-0 lg:[&:nth-last-child(2):nth-child(odd)]:border-b-0'
              ]"
            >
              <ImagePlaceholder
                :label="item.imageAlt || item.title"
                :src="item.imageUrl || ''"
                aspect="square"
                bare
              />
              <div class="min-w-0 flex flex-col">
                <span class="isf-kicker isf-kicker--compact text-isf-red">
                  {{ item.category }}{{ item.subcategory ? ` · ${item.subcategory}` : '' }}
                </span>
                <span class="isf-headline isf-headline--bold mt-0.5 block text-[17px] sm:text-[19px] leading-[1.2] group-hover:text-isf-red xl:text-[22px] transition-colors line-clamp-3">
                  {{ item.title }}
                </span>
                <p v-if="item.summary" class="mt-1 block font-serif text-[13px] sm:text-[14px] leading-[1.45] text-neutral-600 line-clamp-2">
                  {{ item.summary }}
                </p>
                <div class="isf-byline mt-1.5 sm:mt-2.5 flex items-center gap-2">
                  <time v-if="item.publishedAt" :datetime="item.publishedAt" class="isf-date">
                    {{ formatDate(item.publishedAt) }}
                  </time>
                </div>
              </div>
            </IsfLink>
          </div>
        </section>
      </div>

      <!-- ═══ 4.1 TOKOH EKSEKUTIF ═══════════════════════════════════════════ -->
      <section
        v-if="isContentVisible('sosok_jejaring') && tokohEksekutif.length"
        aria-labelledby="tokoh-eksekutif-title"
 class="bg-white border border-neutral-300 border-t border-t-isf-red shadow-xs overflow-hidden"
      >
        <div class="border-b border-neutral-200">
          <SectionHeading
            id="tokoh-eksekutif-title"
            title="Tokoh Eksekutif"
            size="lg"
            :class="sectionPad"
          >
            <template #eyebrow>Aktor & Pembuat Kebijakan Eksekutif</template>
          </SectionHeading>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 divide-y sm:divide-y-0 sm:divide-x divide-neutral-200">
            <router-link
            v-for="rel in tokohEksekutif"
            :key="rel.id"
            :to="rel.to || ('/sosok/' + rel.slug)"
            class="isf-card-hover bg-white group p-3 sm:p-5 flex flex-col justify-between block cursor-pointer"
          >
            <div>
              <div class="flex items-start gap-3 sm:block mb-2 sm:mb-3">
 <div class="w-16 aspect-[4/5] sm:w-full sm:h-auto sm:aspect-[4/5] overflow-hidden bg-neutral-200 shrink-0 border border-neutral-200 shadow-2xs group-hover:shadow-md transition-shadow">
                  <img
                    v-if="rel.photo_url || rel.photoUrl"
                    :src="rel.photo_url || rel.photoUrl"
                    :alt="rel.photo_alt || rel.name"
                    :style="{ objectPosition: tokohFocalPosition(rel) }"
                    class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-300"
                    loading="lazy"
                  />
                  <div v-else class="w-full h-full flex items-center justify-center bg-neutral-100 text-neutral-400">
                    <IconUser class="w-8 h-8 sm:w-12 sm:h-12" />
                  </div>
                </div>

                <div class="min-w-0 flex-1 sm:mt-2">
                  <span class="text-[10px] font-ui font-bold uppercase tracking-wider text-isf-red block">
                    Eksekutif
                  </span>
                  <h3 class="font-ui font-bold text-[15px] sm:text-[17px] text-neutral-900 mt-0.5 line-clamp-1 group-hover:text-isf-red transition-colors">
                    {{ rel.name }}
                  </h3>
                  <p class="text-xs text-neutral-500 font-medium line-clamp-1 mt-0.5">
                    {{ rel.position }}
                  </p>
                </div>
              </div>

              <p v-if="rel.summary_analysis || rel.teaser || rel.bio" class="text-xs font-serif text-neutral-600 line-clamp-2 leading-relaxed">
                {{ rel.summary_analysis || rel.teaser || rel.bio }}
              </p>
            </div>

            <div class="mt-3 sm:mt-4 pt-2.5 sm:pt-3 border-t border-neutral-200">
              <div class="inline-flex items-center gap-1.5 text-xs font-ui font-bold text-isf-red group-hover:text-isf-red-dark transition-colors">
                <span>Lihat Profil Sosok</span>
                <IconArrowRight class="w-3.5 h-3.5 group-hover:translate-x-0.5 transition-transform" />
              </div>
            </div>
          </router-link>
        </div>
      </section>

      <!-- ═══ 4.2 TOKOH LEGISLATIF ════════════════════════════════════════════ -->
      <section
        v-if="isContentVisible('sosok_jejaring') && tokohLegislatif.length"
        aria-labelledby="tokoh-legislatif-title"
 class="bg-white border border-neutral-300 border-t border-t-isf-red shadow-xs overflow-hidden"
      >
        <div class="border-b border-neutral-200">
          <SectionHeading
            id="tokoh-legislatif-title"
            title="Tokoh Legislatif"
            size="lg"
            :class="sectionPad"
          >
            <template #eyebrow>Aktor & Pembuat Kebijakan Legislatif</template>
          </SectionHeading>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 divide-y sm:divide-y-0 sm:divide-x divide-neutral-200">
          <router-link
            v-for="rel in tokohLegislatif"
            :key="rel.id"
            :to="rel.to || ('/sosok/' + rel.slug)"
            class="isf-card-hover bg-white group p-3 sm:p-5 flex flex-col justify-between block cursor-pointer"
          >
            <div>
              <div class="flex items-start gap-3 sm:block mb-2 sm:mb-3">
 <div class="w-16 aspect-[4/5] sm:w-full sm:h-auto sm:aspect-[4/5] overflow-hidden bg-neutral-200 shrink-0 border border-neutral-200 shadow-2xs group-hover:shadow-md transition-shadow">
                  <img
                    v-if="rel.photo_url || rel.photoUrl"
                    :src="rel.photo_url || rel.photoUrl"
                    :alt="rel.photo_alt || rel.name"
                    :style="{ objectPosition: tokohFocalPosition(rel) }"
                    class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-300"
                    loading="lazy"
                  />
                  <div v-else class="w-full h-full flex items-center justify-center bg-neutral-100 text-neutral-400">
                    <IconUser class="w-8 h-8 sm:w-12 sm:h-12" />
                  </div>
                </div>

                <div class="min-w-0 flex-1 sm:mt-2">
                  <span class="text-[10px] font-ui font-bold uppercase tracking-wider text-isf-red block">
                    Legislatif
                  </span>
                  <h3 class="font-ui font-bold text-[15px] sm:text-[17px] text-neutral-900 mt-0.5 line-clamp-1 group-hover:text-isf-red transition-colors">
                    {{ rel.name }}
                  </h3>
                  <p class="text-xs text-neutral-500 font-medium line-clamp-1 mt-0.5">
                    {{ rel.position }}
                  </p>
                </div>
              </div>

              <p v-if="rel.summary_analysis || rel.teaser || rel.bio" class="text-xs font-serif text-neutral-600 line-clamp-2 leading-relaxed">
                {{ rel.summary_analysis || rel.teaser || rel.bio }}
              </p>
            </div>

            <div class="mt-3 sm:mt-4 pt-2.5 sm:pt-3 border-t border-neutral-200">
              <div class="inline-flex items-center gap-1.5 text-xs font-ui font-bold text-isf-red group-hover:text-isf-red-dark transition-colors">
                <span>Lihat Profil Sosok</span>
                <IconArrowRight class="w-3.5 h-3.5 group-hover:translate-x-0.5 transition-transform" />
              </div>
            </div>
          </router-link>
        </div>
      </section>
    </main>
  </div>
</template>
