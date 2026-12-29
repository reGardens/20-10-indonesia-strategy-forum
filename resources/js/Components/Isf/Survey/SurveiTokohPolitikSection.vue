<script setup>
/**
 * SurveiTokohPolitikSection.vue — Modul Survei Sosok Politik ISF.
 * - Loading memakai skeleton editorial ISF (tanpa loading circle).
 * - Kartu profil sosok dapat diklik ke halaman detail sosok (tanpa tombol Lihat Profil SOSOK terpisah), foto sosok lebih besar.
 * - Chart 7 parameter memakai Apache ECharts (TokohSurveyEChart) dengan predikat kualitatif & tooltip standar ISF.
 * - Riwayat Tren Lintas Periode mempertahankan judul header terlihat jelas di atas overlay gembok ketika belum login Member.
 */
import { computed, onMounted, ref, watch } from 'vue'
import { RouterLink, useRoute } from 'vue-router'
import {
  IconCalendar,
  IconAdjustmentsHorizontal,
  IconFileSpreadsheet,
  IconFileTypePdf,
  IconLock,
  IconTable,
  IconUsers,
  IconChecks,
  IconAlertTriangle,
  IconShieldCheck,
  IconLink,
  IconExternalLink,
  IconInfoCircle,
  IconSend,
  IconCheck,
  IconUser,
  IconArrowRight,
} from '@tabler/icons-vue'
import { SectionHeading, SectionHeadingSkeleton } from '@/Components/Isf'
import TokohSurveyEChart from '@/Components/Isf/Survey/TokohSurveyEChart.vue'
import {
  Badge,
  Select,
  SelectTrigger,
  SelectValue,
  SelectContent,
  SelectItem,
  Tooltip,
} from '@/Components/UI'
import ErrorMessage from '@/Pages/Cms/components/shared/ErrorMessage.vue'
import {
  getSurveiTokoh,
  voteSurveiTokoh,
  getSurveiTokohCsvUrl,
} from '@/api/services/isfPublicService'
import { generateTokohSurveyPdf } from '@/Utils/tokohSurveyPdfGenerator'
import { useIsfSession } from '@/Composables/useIsfSession'
import { useMemberInteractions } from '@/Composables/useMemberInteractions'
import { useLandingContentVisibility } from '@/Composables/useLandingContentVisibility'
import { alertSuccess, alertError } from '@/Composables/useAlert'
import { tokohFocalPosition } from '@/Utils/tokohFocal'

const props = defineProps({
  kategori: { type: String, default: 'semua' },
})

const route = useRoute()
const sectionPad = 'px-3 lg:px-4 xl:px-[30px]'
const PAYWALL_PLACEHOLDER_SCORES = [7.8, 7.2, 7.0, 6.8, 7.5, 7.4, 8.1]

const { isLoggedIn, ensureLoaded: ensureSessionLoaded } = useIsfSession()
const { canFillSurvey, isOnlyUser, roles, ensureLoaded: ensureInteractionsLoaded } = useMemberInteractions()
const { isContentVisible } = useLandingContentVisibility()

const isPureMemberRole = computed(() => roles.value.includes('member'))

const loading = ref(true)
const error = ref('')
const payload = ref(null)
const selectedSlug = ref('')
const submitting = ref(false)
const sliderScores = ref({})

const parameters = computed(() => payload.value?.parameters || [])
const candidates = computed(() => payload.value?.candidates || [])
const config = computed(() => payload.value?.config || { paywall_enabled: true, paywall_locked: true, has_member_access: false })
const methodology = computed(() => payload.value?.methodology || {})
const paywallLocked = computed(() => Boolean(config.value?.paywall_locked))
const showPolicyMatrixCta = computed(() => isContentVisible('kebijakan_policy_brief'))

const activeCandidate = computed(() => {
  if (!candidates.value.length) return null
  return candidates.value.find((c) => c.slug === selectedSlug.value) || candidates.value[0]
})

const canSubmitVote = computed(() => {
  return isLoggedIn.value && canFillSurvey.value && !isOnlyUser.value
})

const isVoteFormLocked = computed(() => {
  return !isLoggedIn.value || !canSubmitVote.value || activeCandidate.value?.survey_status !== 'open'
})

function getPredicate(score10Scale) {
  if (score10Scale === null || score10Scale === undefined || Number.isNaN(Number(score10Scale))) {
    return { label: 'Data Belum Cukup', cls: 'bg-neutral-500/10 text-neutral-600 border-neutral-500/20' }
  }
  const s = Number(score10Scale) * 10
  if (s >= 81) return { label: 'Sangat Baik', cls: 'bg-emerald-700 text-white border-emerald-800' }
  if (s >= 61) return { label: 'Baik', cls: 'bg-emerald-500/10 text-emerald-700 border-emerald-500/30' }
  if (s >= 41) return { label: 'Biasa Saja', cls: 'bg-amber-500/10 text-amber-700 border-amber-500/30' }
  if (s >= 21) return { label: 'Buruk', cls: 'bg-orange-500/10 text-orange-700 border-orange-500/30' }
  return { label: 'Buruk Sekali', cls: 'bg-red-500/10 text-red-700 border-red-500/30' }
}

const memberPredicate = computed(() => getPredicate(activeCandidate.value?.member_track?.average))
const aiPredicate = computed(() => getPredicate(activeCandidate.value?.ai_track?.average))

function initSlidersFor(candidate) {
  const next = {}
  const existing = candidate?.user_vote_scores || {}
  for (const p of parameters.value) {
    const val = Number(existing[p.key])
    next[p.key] = Number.isFinite(val) && val >= 1 && val <= 10 ? val : 7
  }
  sliderScores.value = next
}

watch(
  [activeCandidate, parameters],
  ([cand]) => {
    if (cand) initSlidersFor(cand)
  },
  { immediate: true },
)

async function loadData() {
  loading.value = !payload.value
  error.value = ''
  try {
    await Promise.all([ensureSessionLoaded(), ensureInteractionsLoaded()])
    const res = await getSurveiTokoh({ kategori: props.kategori })
    payload.value = res
    const list = Array.isArray(res?.candidates) ? res.candidates : []
    const requestedSosok = String(route.query.sosok || '').trim()
    if (list.length === 0) {
      selectedSlug.value = ''
    } else if (requestedSosok && list.some((c) => c.slug === requestedSosok || c.tokoh_slug === requestedSosok)) {
      const matched = list.find((c) => c.slug === requestedSosok || c.tokoh_slug === requestedSosok)
      selectedSlug.value = matched.slug
    } else if (!list.some((c) => c.slug === selectedSlug.value)) {
      selectedSlug.value = list[0].slug
    }
  } catch (err) {
    error.value = err?.response?.data?.message || 'Gagal memuat data Survei Sosok Politik ISF.'
  } finally {
    loading.value = false
  }
}

watch(
  () => [props.kategori, route.query.sosok],
  () => {
    loadData()
  },
)

function formatScore100(val) {
  if (val === null || val === undefined || Number.isNaN(Number(val))) return '—'
  return (Number(val) * 10).toFixed(1)
}

function handleExportCsv() {
  if (!activeCandidate.value) return
  if (paywallLocked.value) {
    alertError('Ekspor CSV hanya tersedia untuk akun Member ISF.')
    return
  }
  window.open(getSurveiTokohCsvUrl(activeCandidate.value.slug), '_blank', 'noopener')
}

function handleExportPdf() {
  if (!activeCandidate.value) return
  if (paywallLocked.value) {
    alertError('Laporan PDF hanya tersedia untuk akun Member ISF.')
    return
  }
  generateTokohSurveyPdf(activeCandidate.value, parameters.value, methodology.value)
}

async function handleSubmitVote() {
  if (!activeCandidate.value || submitting.value) return
  if (!isLoggedIn.value) {
    alertError('Silakan masuk terlebih dahulu dengan akun Member ISF untuk mengisi survei.')
    return
  }
  if (!canSubmitVote.value) {
    alertError('Pengisian survei sosok hanya tersedia untuk akun role Member ISF.')
    return
  }

  submitting.value = true
  try {
    const res = await voteSurveiTokoh(activeCandidate.value.slug, sliderScores.value)
    if (res?.candidate && payload.value?.candidates) {
      const idx = payload.value.candidates.findIndex((c) => c.slug === res.candidate.slug)
      if (idx >= 0) {
        payload.value.candidates.splice(idx, 1, res.candidate)
      }
    }
    alertSuccess(res?.message || 'Penilaian Anda berhasil dicatat.')
  } catch (err) {
    alertError(err?.response?.data?.message || 'Gagal mengirim penilaian Anda.')
  } finally {
    submitting.value = false
  }
}

onMounted(() => {
  loadData()
})
</script>

<template>
  <div data-testid="survei-tokoh-politik-section" class="space-y-5 sm:space-y-8">
    <!-- SKELETON LOADER (SELARAS DENGAN HALAMAN RUBRIK LAIN, TANPA LOADING CIRCLE) -->
    <div v-if="loading && !payload" class="space-y-5 sm:space-y-8 animate-pulse" aria-busy="true" aria-label="Memuat survei sosok politik">
      <div class="bg-white border border-neutral-300 border-t border-t-isf-red shadow-xs overflow-hidden">
        <div class="border-b border-neutral-200 px-4 py-3 sm:px-5 sm:py-4">
          <SectionHeadingSkeleton title-width="w-52" eyebrow-width="w-28" size="lg" />
        </div>
        <div class="p-4 sm:p-6 bg-[#FBF9F4] border-b border-neutral-200">
          <div class="h-10 w-full max-w-md bg-neutral-200"></div>
        </div>
        <div class="p-4 sm:p-6 flex items-center gap-4">
          <div class="w-16 h-20 sm:w-20 sm:h-24 bg-neutral-200 shrink-0"></div>
          <div class="space-y-2 flex-1">
            <div class="h-3 w-28 bg-neutral-200"></div>
            <div class="h-6 w-56 bg-neutral-300"></div>
            <div class="h-3.5 w-3/4 bg-neutral-200"></div>
          </div>
        </div>
      </div>

      <div class="grid grid-cols-1 lg:grid-cols-2 gap-5 sm:gap-6">
        <div v-for="n in 2" :key="n" class="bg-white border border-neutral-300 border-t border-t-isf-navy p-5 space-y-4">
          <div class="h-5 w-48 bg-neutral-300"></div>
          <div v-for="b in 5" :key="b" class="h-6 w-full bg-neutral-200"></div>
        </div>
      </div>
    </div>

    <ErrorMessage
      v-else-if="error && !payload"
      :message="error"
      retryable
      @retry="loadData"
    />

    <section
      v-else-if="!activeCandidate"
      class="bg-white border border-neutral-300 border-t border-t-isf-red shadow-xs overflow-hidden"
    >
      <div class="border-b border-neutral-200">
        <SectionHeading
          title="Survei Sosok Politik"
          size="lg"
          :class="sectionPad"
        >
          <template #eyebrow>
            <span>0 Sosok Aktif</span>
          </template>
        </SectionHeading>
      </div>
      <div class="py-16 text-center px-4">
        <p class="text-neutral-500 text-sm font-ui">
          Belum ada survei sosok yang diterbitkan untuk kategori ini.
        </p>
      </div>
    </section>

    <template v-else>
      <!-- 1. PEMILIHAN SOSOK (DROPDOWN), METADATA, & AKSI EKSPOR -->
      <section class="bg-white border border-neutral-300 border-t border-t-isf-red shadow-xs overflow-hidden">
        <div class="border-b border-neutral-200 flex flex-col lg:flex-row lg:items-center justify-between gap-3">
          <SectionHeading
            title="Pilih Sosok &amp; Evaluasi Publik"
            size="lg"
            :class="sectionPad"
          >
            <template #eyebrow>
              <span>{{ candidates.length }} Sosok Aktif</span>
            </template>
          </SectionHeading>

          <!-- Tombol Ekspor CSV & Laporan PDF di Body Content -->
          <div
            data-testid="tokoh-survey-export-bar"
            :class="[sectionPad, 'pb-3 lg:pb-0 flex flex-wrap items-center gap-2 shrink-0']"
          >
            <button
              type="button"
              data-testid="tokoh-export-csv-btn"
              @click="handleExportCsv"
              class="inline-flex items-center gap-1.5 px-3.5 py-2 text-xs font-bold bg-white hover:bg-neutral-50 text-isf-navy border border-neutral-300 transition cursor-pointer"
            >
              <IconFileSpreadsheet class="w-4 h-4 text-isf-red" />
              <span>Ekspor CSV</span>
              <IconLock v-if="paywallLocked" class="w-3.5 h-3.5 text-amber-600" />
            </button>
            <button
              type="button"
              data-testid="tokoh-export-pdf-btn"
              @click="handleExportPdf"
              class="inline-flex items-center gap-1.5 px-3.5 py-2 text-xs font-bold bg-isf-red hover:bg-red-700 text-white border border-isf-red transition cursor-pointer"
            >
              <IconFileTypePdf class="w-4 h-4" />
              <span>Laporan PDF</span>
              <IconLock v-if="paywallLocked" class="w-3.5 h-3.5 text-white/85" />
            </button>
          </div>
        </div>

        <!-- Dropdown Sosok + CTA Policy Matrix (jika ACL aktif) -->
        <div :class="[sectionPad, 'py-4 bg-[#FBF9F4] border-b border-neutral-200 flex flex-col md:flex-row md:items-end justify-between gap-4']">
          <div class="w-full md:max-w-md space-y-1">
            <label for="survei-tokoh-dropdown" class="block text-[11px] font-bold uppercase tracking-wider text-neutral-500">
              Pilih Sosok Politik
            </label>
            <Select v-model="selectedSlug">
              <SelectTrigger
                id="survei-tokoh-dropdown"
                data-testid="tokoh-survey-select"
                class="h-10 bg-white border-neutral-300 text-xs sm:text-sm font-semibold text-isf-navy rounded-none focus:ring-isf-red"
              >
                <SelectValue placeholder="Pilih sosok politik..." />
              </SelectTrigger>
              <SelectContent>
                <SelectItem
                  v-for="cand in candidates"
                  :key="cand.slug"
                  :value="cand.slug"
                  class="text-xs sm:text-sm cursor-pointer"
                >
                  {{ cand.name }} — {{ cand.role_label }}
                </SelectItem>
              </SelectContent>
            </Select>
          </div>

          <div v-if="showPolicyMatrixCta" class="flex flex-wrap items-center gap-2 text-xs shrink-0">
            <RouterLink
              :to="activeCandidate.policy_matrix_url"
              data-testid="tokoh-policy-matrix-cta"
              class="inline-flex items-center gap-1.5 px-3 py-2 bg-white hover:bg-neutral-100 text-isf-navy border border-neutral-300 font-bold transition"
            >
              <IconTable class="w-4 h-4 text-isf-red" />
              <span>Policy Matrix Terkait</span>
            </RouterLink>
          </div>
        </div>

        <!-- Kartu Profil Sosok (Dapat Diklik ke Halaman Detail Sosok; Foto Lebih Besar) -->
        <div :class="[sectionPad, 'py-4 flex flex-col lg:flex-row lg:items-center justify-between gap-4']">
          <RouterLink
            :to="activeCandidate.tokoh_url"
            data-testid="tokoh-profile-card-link"
            class="isf-card-hover bg-white group flex items-start gap-4 min-w-0 p-2 -m-2 transition-all cursor-pointer"
          >
            <div class="w-16 h-20 sm:w-20 sm:h-24 bg-neutral-100 border border-neutral-300 overflow-hidden shrink-0 flex items-center justify-center">
              <img
                v-if="activeCandidate.photo_url"
                :src="activeCandidate.photo_url"
                :alt="activeCandidate.name"
                :style="{ objectPosition: tokohFocalPosition(activeCandidate) }"
                class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-300"
              />
              <IconUser v-else class="w-8 h-8 text-neutral-400" />
            </div>
            <div class="min-w-0">
              <span class="text-[11px] font-bold uppercase tracking-wider text-isf-red">
                {{ activeCandidate.role_label }}
              </span>
              <h2 class="font-headline text-lg sm:text-xl font-black text-isf-navy group-hover:text-isf-red transition-colors leading-snug">
                {{ activeCandidate.name }}
              </h2>
              <p v-if="activeCandidate.bio" class="text-xs sm:text-sm text-neutral-600 font-serif mt-0.5 line-clamp-2">
                {{ activeCandidate.bio }}
              </p>
            </div>
          </RouterLink>

          <div class="flex flex-wrap items-center gap-2 text-xs shrink-0">
              <Badge variant="outline" class="text-[10px] font-semibold bg-muted/60 text-foreground border-border">
                Periode: {{ activeCandidate.period_label }}
              </Badge>
              <Badge variant="outline" class="text-[10px] font-semibold bg-muted/60 text-foreground border-border">
                Ambang Batas (Threshold): {{ activeCandidate.min_respondents_threshold }} suara
              </Badge>
          </div>
        </div>
      </section>

      <!-- 2. DUA KOLOM BERDAMPINGAN (Dual-Track: Netizen vs AI Berbasis Bukti via Apache ECharts) -->
      <section class="grid grid-cols-1 lg:grid-cols-2 gap-5 sm:gap-6 items-start">
        <!-- BLOK KIRI: SKOR MEMBER LOGIN (NETIZEN) -->
        <div
          data-testid="tokoh-member-track"
          class="bg-white border border-neutral-300 border-t border-t-isf-navy overflow-hidden flex flex-col shadow-xs"
        >
          <div class="bg-neutral-50 px-4 sm:px-5 py-4 border-b border-neutral-200 flex items-start justify-between gap-3">
            <div>
              <div class="flex items-center gap-2">
                <span class="w-2.5 h-2.5 rounded-full bg-isf-navy"></span>
                <h3 class="font-headline text-base sm:text-lg font-bold text-isf-navy">
                  Skor Member Login (Netizen)
                </h3>
              </div>
              <p class="text-xs text-neutral-500 mt-1">
                Opini komunitas ISF terverifikasi akun · 1 akun = 1 suara/periode
              </p>
            </div>
            <div class="text-right shrink-0 space-y-1">
              <div>
                <span class="text-2xl sm:text-3xl font-black text-isf-navy leading-none tabular-nums">
                  {{ formatScore100(activeCandidate.member_track?.average) }}
                </span>
                <span class="text-xs font-semibold text-neutral-500">/100</span>
              </div>
              <Badge variant="outline" :class="['text-[10px] font-semibold', memberPredicate.cls]">
                {{ memberPredicate.label }}
              </Badge>
            </div>
          </div>

          <div class="px-4 sm:px-5 py-2.5 bg-[#FBF9F4] border-b border-neutral-200 flex flex-wrap items-center justify-between gap-2 text-xs">
            <span class="font-medium text-neutral-800 inline-flex items-center gap-1.5">
              <IconUsers class="w-3.5 h-3.5 text-isf-navy" />
              Responden: <strong class="tabular-nums">{{ Number(activeCandidate.member_track?.count ?? 0).toLocaleString('id-ID') }} suara</strong>
            </span>
            <Badge
              variant="outline"
              :class="[
                'text-[10px] font-semibold inline-flex items-center gap-1',
                activeCandidate.member_track?.calibrated
                  ? 'bg-emerald-500/10 text-emerald-700 border-emerald-500/30'
                  : 'bg-amber-500/10 text-amber-700 border-amber-500/30',
              ]"
            >
              <IconChecks v-if="activeCandidate.member_track?.calibrated" class="w-3 h-3" />
              <IconAlertTriangle v-else class="w-3 h-3" />
              <span>
                {{
                  activeCandidate.member_track?.calibrated
                    ? `Terkalibrasi (≥ ${activeCandidate.min_respondents_threshold > 0 ? activeCandidate.min_respondents_threshold : 10} suara)`
                    : `Sampel Awal (< ${activeCandidate.min_respondents_threshold > 0 ? activeCandidate.min_respondents_threshold : 10} suara)`
                }}
              </span>
            </Badge>
          </div>

          <div class="relative px-3 py-4 sm:px-4 sm:py-5 flex-1">
            <div
              v-if="activeCandidate.below_threshold"
              class="border border-dashed border-amber-300 bg-amber-50/60 p-4 text-xs text-amber-900"
            >
              Rincian skor menunggu ambang batas (threshold) minimal CMS (<strong>{{ activeCandidate.min_respondents_threshold }} suara</strong>). Saat ini masuk {{ activeCandidate.member_track?.count ?? 0 }} suara.
            </div>
            <div
              v-else
              class="transition-all duration-300"
              :class="{ 'blur-[5px] select-none pointer-events-none': paywallLocked }"
            >
              <TokohSurveyEChart
                :parameters="parameters"
                :scores="activeCandidate.member_track?.scores || {}"
                :placeholder-scores="paywallLocked ? PAYWALL_PLACEHOLDER_SCORES : null"
                track-label="Skor Member"
                bar-color="#0B1220"
              />
            </div>

            <div
              v-if="paywallLocked"
              data-testid="tokoh-member-paywall-overlay"
              class="absolute inset-0 bg-white/80 backdrop-blur-[2px] flex flex-col items-center justify-center p-6 text-center z-10"
            >
              <div class="w-11 h-11 bg-isf-navy text-white flex items-center justify-center shadow mb-3">
                <IconLock class="w-5 h-5" />
              </div>
              <h4 class="font-bold text-isf-navy text-sm sm:text-base">Rincian 7 Parameter Terkunci</h4>
              <p class="text-xs text-neutral-600 mt-1 max-w-xs">
                Ringkasan skor umum tetap tersedia. Masuk menggunakan <strong>Akun Member ISF</strong> untuk melihat rincian 7 parameter, perbandingan Netizen vs AI, dan ekspor data.
              </p>
            </div>
          </div>
        </div>

        <!-- BLOK KANAN: SKOR ANALISIS AI (BERBASIS BUKTI) -->
        <div
          data-testid="tokoh-ai-track"
          class="bg-white border border-neutral-300 border-t border-t-isf-red overflow-hidden flex flex-col shadow-xs"
        >
          <div class="bg-neutral-50 px-4 sm:px-5 py-4 border-b border-neutral-200 flex items-start justify-between gap-3">
            <div>
              <div class="flex items-center gap-2">
                <span class="w-2.5 h-2.5 rounded-full bg-isf-red"></span>
                <h3 class="font-headline text-base sm:text-lg font-bold text-isf-navy">
                  Skor Analisis AI (Berbasis Bukti)
                </h3>
              </div>
              <p class="text-xs text-neutral-500 mt-1">
                Berbasis fakta terverifikasi · Tanpa halusinasi atau angka karangan
              </p>
            </div>
            <div class="text-right shrink-0 space-y-1">
              <div>
                <span class="text-2xl sm:text-3xl font-black text-isf-navy leading-none tabular-nums">
                  {{ formatScore100(activeCandidate.ai_track?.average) }}
                </span>
                <span class="text-xs font-semibold text-neutral-500">/100</span>
              </div>
              <Badge variant="outline" :class="['text-[10px] font-semibold', aiPredicate.cls]">
                {{ aiPredicate.label }}
              </Badge>
            </div>
          </div>

          <div class="relative px-3 py-4 sm:px-4 sm:py-5 flex-1">
            <div
              class="space-y-4 transition-all duration-300"
              :class="{ 'blur-[5px] select-none pointer-events-none': paywallLocked }"
            >
              <TokohSurveyEChart
                :parameters="parameters"
                :scores="activeCandidate.ai_track?.scores || {}"
                :placeholder-scores="paywallLocked ? PAYWALL_PLACEHOLDER_SCORES.map((v) => v + 0.2) : null"
                track-label="Skor Analisis AI"
                bar-color="#E10600"
              />

              <!-- Jejak Sitasi & Bukti Terverifikasi (Icon link rata tengah vertikal) -->
              <div class="mt-5 pt-4 border-t border-neutral-200">
                <h4 class="text-xs font-bold uppercase tracking-wider text-neutral-500 mb-2.5 flex items-center gap-1.5">
                  <IconLink class="w-3.5 h-3.5 text-isf-red" />
                  <span>Jejak Sitasi &amp; Bukti Terverifikasi (Fase 1)</span>
                </h4>
                <ul
                  v-if="paywallLocked"
                  class="space-y-2 text-xs"
                >
                  <li class="bg-neutral-50 px-3 py-2 border border-neutral-200">
                    <span class="font-bold text-isf-navy">Kompas.com</span> · Sumber Dewan Pers
                  </li>
                  <li class="bg-neutral-50 px-3 py-2 border border-neutral-200">
                    <span class="font-bold text-isf-navy">Setkab.go.id</span> · Portal Resmi Negara
                  </li>
                </ul>
                <ul
                  v-else-if="activeCandidate.ai_track?.citations?.length"
                  class="space-y-2 text-xs"
                >
                  <li
                    v-for="(cit, cIdx) in activeCandidate.ai_track.citations"
                    :key="cIdx"
                    class="flex items-center justify-between gap-3 bg-neutral-50 px-3 py-2 border border-neutral-200"
                  >
                    <div class="min-w-0">
                      <span class="font-bold text-isf-navy">{{ cit.source }}</span>
                      <span class="text-neutral-400 mx-1">·</span>
                      <span class="text-neutral-500">{{ cit.date }}</span>
                      <p class="text-neutral-700 mt-0.5">{{ cit.excerpt_verbatim || cit.title }}</p>
                    </div>
                    <Tooltip v-if="cit.url && cit.url !== '#'" content="Buka sumber rujukan terverifikasi" side="top">
                      <a
                        :href="cit.url"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="text-isf-navy hover:text-isf-red inline-flex items-center justify-center shrink-0"
                        aria-label="Buka sumber rujukan"
                      >
                        <IconExternalLink class="w-4 h-4" />
                      </a>
                    </Tooltip>
                  </li>
                </ul>
                <p v-else class="text-xs text-neutral-500 italic">
                  Belum ada sitasi bukti terverifikasi pada periode ini.
                </p>
              </div>
            </div>

            <div
              v-if="paywallLocked"
              data-testid="tokoh-ai-paywall-overlay"
              class="absolute inset-0 bg-white/80 backdrop-blur-[2px] flex flex-col items-center justify-center p-6 text-center z-10"
            >
              <div class="w-11 h-11 bg-isf-navy text-white flex items-center justify-center shadow mb-3">
                <IconLock class="w-5 h-5" />
              </div>
              <h4 class="font-bold text-isf-navy text-sm sm:text-base">Bukti &amp; Evaluasi AI Terkunci</h4>
              <p class="text-xs text-neutral-600 mt-1 max-w-xs">
                Masuk dengan <strong>Akun Member ISF</strong> untuk melihat rincian skor AI per parameter, status bukti <em>Data Belum Cukup</em>, dan tautan sitasi terverifikasi.
              </p>
            </div>
          </div>
        </div>
      </section>

      <!-- 3. FORM IKUT ISI SURVEI (Mockup 7 Parameter dengan Ikon Kunci bila Terkunci) -->
      <section class="bg-white border border-neutral-300 border-t border-t-isf-red overflow-hidden shadow-xs">
        <div class="bg-isf-navy text-white px-4 sm:px-6 py-4 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
          <div>
            <h3 class="font-headline text-base sm:text-lg font-bold flex items-center gap-2">
              <IconLock v-if="isVoteFormLocked" class="w-4 h-4 text-isf-red shrink-0" />
              <span>Ikut Isi Survei — {{ activeCandidate.name }}</span>
            </h3>
            <p class="text-xs text-neutral-300 mt-0.5">
              1 Akun = 1 Suara / Periode. Penilaian Anda memperbarui jumlah responden dan rata-rata Skor Member di atas.
            </p>
          </div>
          <span class="inline-flex items-center gap-1.5 text-xs font-semibold px-2.5 py-1 bg-white/10 border border-white/15 shrink-0">
            <IconLock v-if="isVoteFormLocked" class="w-3.5 h-3.5 text-amber-300" />
            <span>{{ isVoteFormLocked ? 'Terkunci · Khusus Member ISF' : 'Terbuka untuk Member Login' }}</span>
          </span>
        </div>

        <!-- Sudah mengisi di periode ini -->
        <div v-if="activeCandidate.user_has_voted" class="p-5 sm:p-6 bg-emerald-50/60 border-b border-emerald-200 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
          <div class="flex items-start gap-3">
            <IconCheck class="w-5 h-5 text-emerald-700 shrink-0 mt-0.5" />
            <div class="text-xs sm:text-sm text-emerald-950">
              <p class="font-bold">Penilaian Anda sudah tercatat untuk {{ activeCandidate.name }} ({{ activeCandidate.period_label }}).</p>
              <p class="text-emerald-800 mt-0.5">Sesuai kebijakan integritas metrik ISF, setiap akun Member dapat memberikan 1 suara per sosok per periode aktif.</p>
            </div>
          </div>
          <RouterLink
            v-if="isPureMemberRole"
            :to="`/sosok/${activeCandidate.tokoh_slug || activeCandidate.slug}/survei`"
            data-testid="tokoh-survey-result-cta"
            class="inline-flex items-center justify-center gap-1.5 px-4 py-2.5 bg-isf-red hover:bg-red-700 text-white text-xs font-bold shadow-xs transition shrink-0"
          >
            <span>Lihat Survei &amp; Evaluasi Parameter</span>
            <IconArrowRight class="w-4 h-4" />
          </RouterLink>
        </div>

        <!-- Grid 7 Parameter -->
        <form
          v-else
          data-testid="tokoh-survey-vote-form"
          class="relative p-4 sm:p-6"
          @submit.prevent="handleSubmitVote"
        >
          <div
            class="transition-all duration-300"
            :class="{ 'blur-[4px] select-none pointer-events-none': isVoteFormLocked }"
          >
            <div class="grid grid-cols-1 md:grid-cols-2 gap-x-6 gap-y-4">
              <div
                v-for="param in parameters"
                :key="`slider-${param.key}`"
                class="bg-[#FBF9F4] p-3.5 border border-neutral-200"
              >
                <div class="flex items-center justify-between mb-1.5">
                  <label :for="`slider_${param.key}`" class="text-xs sm:text-sm font-bold text-isf-navy">
                    {{ param.label }}
                  </label>
                  <span class="text-xs font-bold px-2 py-0.5 bg-isf-navy text-white tabular-nums">
                    {{ sliderScores[param.key] * 10 }}/100
                  </span>
                </div>
                <input
                  :id="`slider_${param.key}`"
                  v-model.number="sliderScores[param.key]"
                  type="range"
                  min="1"
                  max="10"
                  step="1"
                  :disabled="isVoteFormLocked"
                  class="w-full accent-isf-red cursor-pointer"
                />
                <p class="text-[11px] text-neutral-600 mt-1">{{ param.definition }}</p>
              </div>
            </div>

            <div class="mt-6 pt-5 border-t border-neutral-200 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
              <p class="text-xs text-neutral-600 max-w-xl flex items-start gap-1.5">
                <IconInfoCircle class="w-4 h-4 text-isf-navy shrink-0 mt-0.5" />
                <span>
                  Catatan metodologi: Penilaian ini murni mengukur persepsi komunitas login ISF dan <strong>tidak digabungkan</strong> dengan skor Analisis AI berbasis bukti media.
                </span>
              </p>
              <button
                type="submit"
                :disabled="submitting || isVoteFormLocked"
                class="inline-flex items-center justify-center gap-2 px-6 py-3 bg-isf-red hover:bg-red-700 disabled:opacity-60 text-white font-bold text-sm shadow-xs transition cursor-pointer shrink-0"
              >
                <IconLock v-if="isVoteFormLocked" class="w-4 h-4" />
                <IconSend v-else class="w-4 h-4" />
                <span>{{ submitting ? 'Menyimpan...' : 'Kirim Penilaian Saya' }}</span>
              </button>
            </div>
          </div>

          <div
            v-if="isVoteFormLocked"
            data-testid="tokoh-vote-lock-overlay"
            class="absolute inset-0 bg-white/80 backdrop-blur-[2px] flex flex-col items-center justify-center p-6 text-center z-10"
          >
            <div class="w-11 h-11 bg-isf-navy text-white flex items-center justify-center shadow mb-3">
              <IconLock class="w-5 h-5" />
            </div>
            <h4 class="font-bold text-isf-navy text-sm sm:text-base">
              {{
                activeCandidate.survey_status !== 'open'
                  ? 'Periode Pengisian Survei Ditutup'
                  : 'Pengisian Survei Terkunci (Khusus Member ISF)'
              }}
            </h4>
            <p class="text-xs text-neutral-600 mt-1 max-w-sm">
              {{
                activeCandidate.survey_status !== 'open'
                  ? 'Pengisian nilai 7 parameter untuk sosok ini sudah ditutup pada periode berjalan.'
                  : 'Masuk dengan akun Member ISF melalui halaman Member untuk membuka formulir 7 parameter dan mengirim penilaian.'
              }}
            </p>
          </div>
        </form>
      </section>

      <!-- 4. RIWAYAT TREN LINTAS PERIODE (Header tetap terlihat di atas area tabel terkunci) -->
      <section class="bg-white border border-neutral-300 border-t border-t-isf-navy overflow-hidden shadow-xs">
        <div class="border-b border-neutral-200 flex flex-wrap items-center justify-between gap-3">
          <SectionHeading
            title="Riwayat Tren Lintas Periode"
            size="lg"
            :class="sectionPad"
          >
            <template #eyebrow>
              <span>Perbandingan Member vs AI</span>
            </template>
          </SectionHeading>
          <span
            v-if="paywallLocked"
            :class="[sectionPad, 'pb-3 sm:pb-0 inline-flex items-center gap-1.5 text-xs font-semibold text-neutral-700']"
          >
            <IconLock class="w-3.5 h-3.5 text-isf-red" />
            <span>Khusus Akun Member ISF</span>
          </span>
        </div>

        <div class="relative min-h-[160px]">
          <div
            class="overflow-x-auto transition-all duration-300"
            :class="{ 'blur-[5px] select-none pointer-events-none': paywallLocked }"
          >
            <table class="w-full text-sm text-left border-collapse">
              <thead>
                <tr class="bg-neutral-50 text-neutral-600 text-xs uppercase tracking-wider border-b border-neutral-200">
                  <th class="py-3 px-4">Periode</th>
                  <th class="py-3 px-4">Skor Member</th>
                  <th class="py-3 px-4">Skor AI (Bukti)</th>
                  <th class="py-3 px-4">Status Publikasi</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-neutral-200 text-xs sm:text-sm">
                <tr v-if="paywallLocked">
                  <td class="py-3 px-4 font-semibold text-isf-navy">{{ activeCandidate.period_label }}</td>
                  <td class="py-3 px-4 text-neutral-800 font-medium tabular-nums">78.0 / 100 (12 suara)</td>
                  <td class="py-3 px-4 text-neutral-800 font-medium tabular-nums">75.0 / 100 (6/7 parameter)</td>
                  <td class="py-3 px-4"><span class="px-2.5 py-0.5 text-[11px] font-semibold bg-emerald-100 text-emerald-800">Open</span></td>
                </tr>
                <tr
                  v-else
                  v-for="(row, rIdx) in activeCandidate.history"
                  :key="rIdx"
                  class="hover:bg-neutral-50"
                >
                  <td class="py-3 px-4 font-semibold text-isf-navy">{{ row.period }}</td>
                  <td class="py-3 px-4 text-neutral-800 font-medium tabular-nums">{{ row.member }}</td>
                  <td class="py-3 px-4 text-neutral-800 font-medium tabular-nums">{{ row.ai }}</td>
                  <td class="py-3 px-4">
                    <span
                      class="px-2.5 py-0.5 text-[11px] font-semibold"
                      :class="
                        String(row.status).toLowerCase() === 'open'
                          ? 'bg-emerald-100 text-emerald-800'
                          : 'bg-neutral-100 text-neutral-700'
                      "
                    >
                      {{ row.status }}
                    </span>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>

          <!-- Komponen Kunci seragam seperti kartu kiri & kanan (Header di atas tetap terlihat) -->
          <div
            v-if="paywallLocked"
            data-testid="tokoh-history-paywall-overlay"
            class="absolute inset-0 bg-white/80 backdrop-blur-[2px] flex flex-col items-center justify-center p-6 text-center z-10"
          >
            <div class="w-11 h-11 bg-isf-navy text-white flex items-center justify-center shadow mb-3">
              <IconLock class="w-5 h-5" />
            </div>
            <h4 class="font-bold text-isf-navy text-sm sm:text-base">Riwayat Lintas Periode Terkunci</h4>
            <p class="text-xs text-neutral-600 mt-1 max-w-xs">
              Masuk dengan <strong>Akun Member ISF</strong> untuk melihat pergerakan skor Member dan Analisis AI lintas periode.
            </p>
          </div>
        </div>
      </section>

      <!-- 5. CATATAN METODOLOGI DI BAWAH BODY -->
      <div class="bg-[#FBF9F4] border border-neutral-300 px-4 py-3 text-xs text-neutral-600 leading-relaxed">
        <strong class="text-isf-navy">Catatan Metodologi:</strong>
        {{ methodology.excluded_sources || 'Artikel dan transkrip podcast internal ISF tidak dipakai sebagai sumber skor AI untuk menjaga independensi dan menghindari bias sirkular.' }}
      </div>
    </template>
  </div>
</template>
