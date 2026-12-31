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
  IconLock,
  IconTable,
  IconUsers,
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
import SosokSurveyPicker from '@/Components/Isf/Survey/SosokSurveyPicker.vue'
import TokohSurveyEChart from '@/Components/Isf/Survey/TokohSurveyEChart.vue'
import {
  Badge,
  Tooltip,
} from '@/Components/UI'
import ErrorMessage from '@/Pages/Cms/components/shared/ErrorMessage.vue'
import {
  getSurveiTokoh,
  voteSurveiTokoh,
} from '@/api/services/isfPublicService'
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
const touchedParams = ref({})

const SHORT_QUESTION_FALLBACKS = {
  popularity: 'Seberapa dikenal [Nama Tokoh] oleh publik?',
  public_likability: 'Seberapa besar rasa suka/simpati Anda kepada [Nama Tokoh]?',
  public_trust: 'Seberapa yakin Anda pada konsistensi dan integritas [Nama Tokoh]?',
  electability: 'Seberapa kuat dukungan keterwakilan [Nama Tokoh] di mata Anda?',
  honesty: 'Seberapa jujur dan transparan [Nama Tokoh] menurut Anda?',
  character: 'Bagaimana etika, pembawaan, dan kedekatan [Nama Tokoh]?',
  leadership: 'Seberapa kuat kapasitas keputusan dan arah visi [Nama Tokoh]?',
}

const parameters = computed(() => payload.value?.parameters || [])
const categories = computed(() => payload.value?.categories || [])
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

function formatAiModerationLabel(status) {
  const s = String(status || '').trim().toLowerCase()
  if (s === 'published') return 'Published'
  if (s === 'auto_draft') return 'Auto Draft'
  if (s === 'editor_checked') return 'Editor Checked'
  return status || 'Editor Checked'
}

const memberPredicate = computed(() => {
  const avg = activeCandidate.value?.member_track?.average
  if (avg === null || avg === undefined) {
    return { label: 'Belum Ada Suara', cls: 'bg-neutral-100 text-neutral-600 border-neutral-200' }
  }
  return getPredicate(avg)
})
const isAiAllEmpty = computed(() => {
  const avg = activeCandidate.value?.ai_track?.average
  const scores = activeCandidate.value?.ai_track?.scores
  if (avg !== null && avg !== undefined) return false
  if (!scores || typeof scores !== 'object') return false
  return parameters.value.every((p) => scores[p.key] === null || scores[p.key] === undefined)
})
const aiPredicate = computed(() => {
  const avg = activeCandidate.value?.ai_track?.average
  if ((avg === null || avg === undefined) && isAiAllEmpty.value) {
    return { label: 'Belum Ada Data', cls: 'bg-neutral-100 text-neutral-600 border-neutral-200' }
  }
  return getPredicate(avg)
})

const filledParametersCount = computed(() => {
  return parameters.value.filter((p) => {
    const val = sliderScores.value[p.key]
    return touchedParams.value[p.key] === true && val !== null && val !== undefined && Number.isFinite(Number(val))
  }).length
})

const allParametersFilled = computed(() => {
  return parameters.value.length > 0 && filledParametersCount.value === parameters.value.length
})

function formatShortQuestion(param) {
  const tpl = param?.question_template || SHORT_QUESTION_FALLBACKS[param?.key] || param?.definition || ''
  const nama = activeCandidate.value?.name || 'tokoh ini'
  return String(tpl).replace(/\[Nama Tokoh\]/gi, nama)
}

function initSlidersFor(candidate) {
  const next = {}
  const nextTouched = {}
  const existing = candidate?.user_vote_scores || {}
  for (const p of parameters.value) {
    const val = Number(existing[p.key])
    if (Number.isFinite(val) && val >= 1 && val <= 10) {
      next[p.key] = val
      nextTouched[p.key] = true
    } else {
      next[p.key] = null
      nextTouched[p.key] = false
    }
  }
  sliderScores.value = next
  touchedParams.value = nextTouched
}

function onSliderInteract(key, rawValue) {
  if (isVoteFormLocked.value) return
  const num = Number(rawValue)
  const clamped = Number.isFinite(num) ? Math.max(1, Math.min(10, Math.round(num))) : 5
  sliderScores.value = { ...sliderScores.value, [key]: clamped }
  touchedParams.value = { ...touchedParams.value, [key]: true }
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
  if (!allParametersFilled.value) {
    alertError('Silakan lengkapi penilaian seluruh 7 parameter terlebih dahulu.')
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
      <!-- 1. PEMILIHAN SOSOK (DROPDOWN SEARCH & KATEGORI) & METADATA (TANPA CTA EKSPOR CSV/PDF) -->
      <section class="bg-white border border-neutral-300 border-t border-t-isf-red shadow-xs overflow-visible">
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
        </div>

        <!-- Dropdown Sosok (Search + Filter Kategori Lembaga) + CTA Policy Matrix (jika ACL aktif) -->
        <div :class="[sectionPad, 'py-4 bg-[#FBF9F4] border-b border-neutral-200 flex flex-col md:flex-row md:items-end justify-between gap-4']">
          <div class="w-full md:max-w-lg space-y-1">
            <label for="survei-tokoh-dropdown" class="block text-[11px] font-bold uppercase tracking-wider text-neutral-500">
              Pilih Sosok Politik
            </label>
            <SosokSurveyPicker
              v-model="selectedSlug"
              :candidates="candidates"
              :categories="categories"
              placeholder="Pilih sosok politik..."
            />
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
                {{ activeCandidate.role_category_label || activeCandidate.role_label }}
              </span>
              <h2 class="font-headline text-lg sm:text-xl font-black text-isf-navy group-hover:text-isf-red transition-colors leading-snug">
                {{ activeCandidate.name }}
              </h2>
              <p
                v-if="activeCandidate.tokoh_position || activeCandidate.position"
                class="text-xs sm:text-sm text-neutral-600 font-serif mt-0.5 line-clamp-2"
              >
                {{ activeCandidate.tokoh_position || activeCandidate.position }}
              </p>
            </div>
          </RouterLink>
        </div>
      </section>

      <!-- 2. DUA KOLOM BERDAMPINGAN (Dual-Track: Netizen vs AI Berbasis Bukti via Apache ECharts) -->
      <section class="grid grid-cols-1 lg:grid-cols-2 gap-5 sm:gap-6 items-start">
        <!-- BLOK KIRI: SKOR MEMBER LOGIN (NETIZEN) -->
        <div
          data-testid="tokoh-member-track"
          class="bg-white border border-neutral-300 border-t border-t-isf-red overflow-hidden flex flex-col shadow-xs"
        >
          <div
            data-testid="tokoh-member-threshold-alert"
            class="border-b border-amber-300 bg-amber-100/90 px-4 sm:px-5 py-2.5 text-xs text-amber-950 font-medium flex items-start gap-2 leading-relaxed"
          >
            <IconInfoCircle class="w-4 h-4 text-amber-700 shrink-0 mt-0.5" />
            <span>
              <template v-if="Number(activeCandidate.min_respondents_threshold ?? 0) > 0">
                Ambang batas (<em>threshold</em>) sampel minimal adalah <strong>&gt; {{ activeCandidate.min_respondents_threshold }} suara</strong> agar rata-rata skor member tampil terkalibrasi penuh.
              </template>
              <template v-else>
                Ambang batas (<em>threshold</em>) minimal saat ini <strong>0 suara</strong> — skor member langsung dihitung dan ditampilkan begitu suara pertama masuk.
              </template>
            </span>
          </div>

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

          <div class="px-4 sm:px-5 py-2.5 bg-[#FBF9F4] border-b border-neutral-200 space-y-2 text-xs">
            <div class="flex flex-wrap items-center justify-between gap-2">
              <span class="font-medium text-neutral-800 inline-flex items-center gap-1.5">
                <IconUsers class="w-3.5 h-3.5 text-isf-navy" />
                Responden: <strong class="tabular-nums">{{ Number(activeCandidate.member_track?.count ?? 0).toLocaleString('id-ID') }} suara</strong>
              </span>
            </div>
            <p
              v-if="Number(activeCandidate.member_track?.count ?? 0) === 0"
              data-testid="tokoh-member-first-vote-note"
              class="text-[11px] text-neutral-500"
            >
              {{
                Number(activeCandidate.min_respondents_threshold ?? 0) > 0
                  ? `Nilai akan tampil setelah mencapai ambang batas minimal ${activeCandidate.min_respondents_threshold} suara.`
                  : 'Nilai akan muncul langsung begitu suara pertama masuk.'
              }}
            </p>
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
                Ringkasan skor umum tetap tersedia. Masuk menggunakan <strong>Akun Member ISF</strong> untuk melihat rincian 7 parameter dan perbandingan Netizen vs AI.
              </p>
            </div>
          </div>
        </div>

        <!-- BLOK KANAN: SKOR ANALISIS AI (BERBASIS BUKTI) -->
        <div
          data-testid="tokoh-ai-track"
          class="bg-white border border-neutral-300 border-t border-t-isf-red overflow-hidden flex flex-col shadow-xs"
        >
          <div
            data-testid="tokoh-ai-period-alert"
            class="border-b border-amber-300 bg-amber-100/90 px-4 sm:px-5 py-2.5 text-xs text-amber-950 font-medium flex items-start gap-2 leading-relaxed"
          >
            <IconCalendar class="w-4 h-4 text-amber-700 shrink-0 mt-0.5" />
            <span>
              Skor Analisis AI dihitung dan dievaluasi berdasarkan bukti publik pada periode <strong>{{ activeCandidate.period_label || '-' }}</strong>.
            </span>
          </div>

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

          <div class="px-4 sm:px-5 py-2.5 bg-[#FBF9F4] border-b border-neutral-200 space-y-2 text-xs">
            <div class="flex flex-wrap items-center justify-between gap-2">
              <span data-testid="tokoh-ai-status-text" class="font-medium text-neutral-800 inline-flex items-center gap-1.5">
                <IconShieldCheck class="w-3.5 h-3.5 text-emerald-600 shrink-0" />
                Status: <strong class="font-semibold">{{ formatAiModerationLabel(activeCandidate.ai_track?.status) }}</strong>
              </span>
              <Badge variant="outline" class="text-[10px] font-semibold bg-neutral-100 text-neutral-700 border-neutral-200 tabular-nums">
                {{ Number(activeCandidate.ai_track?.citations?.length || 0) }} Sumber Terverifikasi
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
                v-for="(param, pIdx) in parameters"
                :key="`slider-${param.key}`"
                :data-testid="`tokoh-param-card-${param.key}`"
                :class="[
                  'bg-[#FBF9F4] p-3.5 border transition-colors',
                  touchedParams[param.key] ? 'border-isf-navy/30' : 'border-neutral-200',
                  pIdx === parameters.length - 1 && parameters.length % 2 === 1 ? 'md:col-span-2' : '',
                ]"
              >
                <div class="flex items-center justify-between gap-2 mb-1.5">
                  <div class="flex items-center gap-1.5 min-w-0">
                    <label :for="`slider_${param.key}`" class="text-xs sm:text-sm font-bold text-isf-navy truncate">
                      {{ param.label }}
                    </label>
                    <Tooltip v-if="param.definition" :content="param.definition" side="top">
                      <span class="text-neutral-400 hover:text-isf-navy inline-flex items-center cursor-help shrink-0">
                        <IconInfoCircle class="w-3.5 h-3.5" />
                      </span>
                    </Tooltip>
                  </div>
                  <span
                    :data-testid="`tokoh-param-badge-${param.key}`"
                    class="text-xs font-bold px-2 py-0.5 tabular-nums shrink-0 transition-colors"
                    :class="touchedParams[param.key] ? 'bg-isf-navy text-white' : 'bg-neutral-200 text-neutral-600'"
                  >
                    {{ touchedParams[param.key] ? `${sliderScores[param.key] * 10}/100` : '— / 100' }}
                  </span>
                </div>
                <input
                  :id="`slider_${param.key}`"
                  :value="sliderScores[param.key] ?? 5"
                  type="range"
                  min="1"
                  max="10"
                  step="1"
                  :disabled="isVoteFormLocked"
                  :class="[
                    'w-full accent-isf-red cursor-pointer transition-opacity',
                    !touchedParams[param.key] ? 'opacity-65' : 'opacity-100',
                  ]"
                  @input="onSliderInteract(param.key, $event.target.value)"
                  @change="onSliderInteract(param.key, $event.target.value)"
                  @click="onSliderInteract(param.key, $event.target.value)"
                />
                <p class="text-[11px] sm:text-xs text-neutral-700 mt-1.5 font-medium leading-snug">
                  {{ formatShortQuestion(param) }}
                </p>
              </div>
            </div>

            <div class="mt-6 pt-5 border-t border-neutral-200 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
              <div class="space-y-1 max-w-xl">
                <p class="text-xs text-neutral-600 flex items-start gap-1.5">
                  <IconInfoCircle class="w-4 h-4 text-isf-navy shrink-0 mt-0.5" />
                  <span>
                    Catatan metodologi: Penilaian ini murni mengukur persepsi komunitas login ISF dan <strong>tidak digabungkan</strong> dengan skor Analisis AI berbasis bukti media.
                  </span>
                </p>
                <p
                  v-if="!isVoteFormLocked"
                  data-testid="tokoh-vote-progress-note"
                  class="text-[11px] font-semibold"
                  :class="allParametersFilled ? 'text-emerald-700' : 'text-amber-700'"
                >
                  {{
                    allParametersFilled
                      ? `Seluruh ${parameters.length} parameter telah diisi dan siap dikirim.`
                      : `Terisi ${filledParametersCount} dari ${parameters.length} parameter — geser atau pilih setiap parameter untuk mengaktifkan tombol kirim.`
                  }}
                </p>
              </div>
              <button
                type="submit"
                data-testid="tokoh-vote-submit-btn"
                :disabled="submitting || isVoteFormLocked || !allParametersFilled"
                class="inline-flex items-center justify-center gap-2 px-6 py-3 bg-isf-red hover:bg-red-700 disabled:opacity-50 disabled:cursor-not-allowed text-white font-bold text-sm shadow-xs transition cursor-pointer shrink-0"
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
