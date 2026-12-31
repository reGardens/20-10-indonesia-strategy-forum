<script setup>
/**
 * SosokSurveyEvaluasiTab.vue — Tab "Survei & Evaluasi Parameter" pada halaman Detail Sosok (/sosok/:slug/survei).
 * Menampilkan perbandingan Dual-Track (Skor Member Netizen vs Skor Analisis AI Berbasis Bukti) dengan Apache ECharts,
 * predikat kualitatif 0–100 (Brief Teknis Final 2), serta ikon tautan rata tengah pada daftar bukti.
 */
import { computed, ref } from 'vue'
import { RouterLink } from 'vue-router'
import {
  IconUsers,
  IconCpu,
  IconCheck,
  IconFileText,
  IconInfoCircle,
  IconExternalLink,
  IconAlertTriangle,
  IconCalendar,
  IconAdjustmentsHorizontal,
  IconTable,
} from '@tabler/icons-vue'
import TokohSurveyEChart from '@/Components/Isf/Survey/TokohSurveyEChart.vue'
import { Badge, Tooltip } from '@/Components/UI'
import { useLandingContentVisibility } from '@/Composables/useLandingContentVisibility'

const props = defineProps({
  candidate: { type: Object, required: true },
  parameters: { type: Array, default: () => [] },
  methodology: { type: Object, default: () => ({}) },
})

const { isContentVisible } = useLandingContentVisibility()
const showAllCitations = ref(false)
const showPolicyMatrixCta = computed(() => isContentVisible('kebijakan_policy_brief'))

function toScale100(val) {
  if (val === null || val === undefined || Number.isNaN(Number(val))) return null
  return Math.round(Number(val) * 10 * 10) / 10
}

function formatOverall100(val) {
  const num = toScale100(val)
  if (num === null) return '—'
  return num.toFixed(1)
}

function getPredicate(score10Scale) {
  const score = toScale100(score10Scale)
  if (score === null) {
    return { label: 'Data Belum Cukup', cls: 'bg-neutral-500/10 text-neutral-600 border-neutral-500/20' }
  }
  if (score >= 81) return { label: 'Sangat Baik', cls: 'bg-emerald-700 text-white border-emerald-800' }
  if (score >= 61) return { label: 'Baik', cls: 'bg-emerald-500/10 text-emerald-700 border-emerald-500/30' }
  if (score >= 41) return { label: 'Biasa Saja', cls: 'bg-amber-500/10 text-amber-700 border-amber-500/30' }
  if (score >= 21) return { label: 'Buruk', cls: 'bg-orange-500/10 text-orange-700 border-orange-500/30' }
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
  const avg = props.candidate?.member_track?.average
  if (avg === null || avg === undefined) {
    return { label: 'Belum Ada Suara', cls: 'bg-neutral-100 text-neutral-600 border-neutral-200' }
  }
  return getPredicate(avg)
})
const aiPredicate = computed(() => getPredicate(props.candidate?.ai_track?.average))
const isAiAllEmpty = computed(() => {
  const scores = props.candidate?.ai_track?.scores || {}
  return (props.parameters || []).every((p) => scores[p.key] === null || scores[p.key] === undefined)
})

const confidenceMeta = computed(() => {
  const raw = props.candidate?.ai_track?.confidence
  if (raw === null || raw === undefined || Number.isNaN(Number(raw))) {
    return { label: 'Tinggi', pct: 85, cls: 'bg-emerald-500/10 text-emerald-700 border-emerald-500/30' }
  }
  const pct = Math.round(Number(raw) * 100)
  if (pct >= 80) return { label: 'Tinggi', pct, cls: 'bg-emerald-500/10 text-emerald-700 border-emerald-500/30' }
  if (pct >= 55) return { label: 'Sedang', pct, cls: 'bg-amber-500/10 text-amber-700 border-amber-500/30' }
  return { label: 'Rendah', pct, cls: 'bg-neutral-500/10 text-neutral-600 border-neutral-500/20' }
})

const citations = computed(() => {
  const list = props.candidate?.ai_track?.citations
  return Array.isArray(list) ? list : []
})

const visibleCitations = computed(() => {
  if (showAllCitations.value) return citations.value
  const featured = citations.value.filter((c) => c?.is_featured_snippet)
  return (featured.length > 0 ? featured : citations.value).slice(0, 3)
})
</script>

<template>
  <div data-testid="sosok-survey-evaluasi-tab" class="space-y-5 sm:space-y-6">
    <!-- Tautan Policy Matrix jika tersedia (Periode & Ambang Batas dipindahkan ke panel masing-masing) -->
    <section
      v-if="showPolicyMatrixCta && candidate.policy_matrix_url"
      class="bg-white border border-neutral-300 border-t border-t-isf-red p-4 sm:p-5 flex flex-wrap items-center justify-end gap-3 shadow-xs"
    >
      <RouterLink
        :to="candidate.policy_matrix_url"
        class="inline-flex items-center gap-1.5 px-2.5 py-1 bg-white hover:bg-neutral-100 text-isf-navy border border-neutral-300 text-xs font-bold transition"
      >
        <IconTable class="w-3.5 h-3.5 text-isf-red" />
        <span>Policy Matrix Terkait</span>
      </RouterLink>
    </section>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-5 items-stretch">
      <!-- KIRI: SKOR MEMBER (NETIZEN) -->
      <section class="bg-white border border-neutral-300 border-t-2 border-t-isf-red overflow-hidden flex flex-col justify-between shadow-xs">
        <div>
          <div
            data-testid="sosok-tab-threshold-alert"
            class="border-b border-amber-300 bg-amber-100/90 px-4 sm:px-5 py-2.5 text-xs text-amber-950 font-medium leading-relaxed"
          >
            <template v-if="Number(candidate.min_respondents_threshold ?? 0) > 0">
              Ambang batas (<em>threshold</em>) sampel minimal adalah <strong>&gt; {{ candidate.min_respondents_threshold }} suara</strong> agar rata-rata skor member tampil terkalibrasi penuh.
            </template>
            <template v-else>
              Ambang batas (<em>threshold</em>) minimal saat ini <strong>0 suara</strong> — skor member langsung dihitung dan ditampilkan begitu suara pertama masuk.
            </template>
          </div>

          <div class="p-4 sm:p-5">
            <div class="flex flex-wrap items-center justify-between gap-2 pb-3 border-b border-neutral-200">
              <h3 class="font-ui text-xs sm:text-sm font-bold uppercase tracking-wider text-neutral-700 inline-flex items-center gap-2">
                <IconUsers class="w-4 h-4 text-isf-navy shrink-0" />
                <span>SKOR MEMBER (NETIZEN)</span>
              </h3>
              <Badge variant="outline" class="text-[10px] font-medium bg-neutral-50 border-neutral-200 text-neutral-700 tabular-nums">
                {{ Number(candidate.member_track?.count || 0).toLocaleString('id-ID') }} suara
              </Badge>
            </div>

            <div class="mt-4 mb-4">
            <div class="flex flex-wrap items-baseline gap-2.5">
              <span class="text-3xl sm:text-4xl font-black text-isf-navy tabular-nums leading-none">
                {{ formatOverall100(candidate.member_track?.average) }}
              </span>
              <span class="text-sm font-semibold text-neutral-500">/ 100</span>
              <Badge variant="outline" :class="['text-[10px] font-semibold', memberPredicate.cls]">
                {{ memberPredicate.label }}
              </Badge>
            </div>
            <p class="text-xs text-neutral-500 mt-1.5">
              Opini kolektif member terdaftar ISF (1 Akun = 1 Suara per periode · {{ candidate.period_label }})
            </p>
            <p
              v-if="Number(candidate.member_track?.count || 0) === 0"
              data-testid="sosok-tab-first-vote-note"
              class="text-[11px] text-neutral-500 mt-1"
            >
              {{
                Number(candidate.min_respondents_threshold || 0) > 0
                  ? `Nilai akan tampil setelah mencapai minimal ${candidate.min_respondents_threshold} suara.`
                  : 'Nilai akan muncul langsung begitu suara pertama masuk.'
              }}
            </p>
          </div>

            <TokohSurveyEChart
              :parameters="parameters"
              :scores="candidate.member_track?.scores || {}"
              track-label="Skor Member"
              bar-color="#1f3c63"
            />
          </div>
        </div>

        <div class="mx-4 sm:mx-5 mb-4 sm:mb-5 pt-4 border-t border-neutral-200">
          <RouterLink
            to="/survei?kategori=sosok"
            class="w-full inline-flex items-center justify-center gap-2 px-4 py-2.5 border border-neutral-300 bg-neutral-50 hover:bg-neutral-100 text-isf-navy text-xs font-bold transition"
          >
            <IconCheck class="w-4 h-4 text-emerald-700" />
            <span>Evaluasi Sosok Ini Sudah Tercatat (Periode {{ candidate.period_label }})</span>
          </RouterLink>
        </div>
      </section>

      <!-- KANAN: SKOR ANALISIS AI (JEJAK MEDIA) -->
      <section class="bg-white border border-neutral-300 border-t-2 border-t-isf-red overflow-hidden flex flex-col justify-between shadow-xs">
        <div>
          <div
            data-testid="sosok-tab-period-alert"
            class="border-b border-amber-300 bg-amber-100/90 px-4 sm:px-5 py-2.5 text-xs text-amber-950 font-medium leading-relaxed"
          >
            Skor Analisis AI dihitung dan dievaluasi berdasarkan bukti publik pada periode <strong>{{ candidate.period_label || '-' }}</strong>.
          </div>

          <div class="p-4 sm:p-5">
            <div class="flex flex-wrap items-center justify-between gap-2 pb-3 border-b border-neutral-200">
              <h3 class="font-ui text-xs sm:text-sm font-bold uppercase tracking-wider text-neutral-700 inline-flex items-center gap-2">
                <IconCpu class="w-4 h-4 text-isf-navy shrink-0" />
                <span>SKOR ANALISIS AI (JEJAK MEDIA)</span>
              </h3>
              <div class="flex flex-wrap items-center gap-1.5">
                <Badge
                  v-if="candidate.ai_track?.status"
                  variant="outline"
                  class="text-[10px] font-medium bg-emerald-500/10 border-emerald-500/30 text-emerald-700"
                >
                  {{ formatAiModerationLabel(candidate.ai_track.status) }}
                </Badge>
                <Badge variant="outline" class="text-[10px] font-medium bg-neutral-50 border-neutral-200 text-neutral-700 tabular-nums">
                  Berbasis Bukti · {{ citations.length }} Sumber Terverifikasi
                </Badge>
              </div>
            </div>

            <div class="mt-4 mb-4">
            <div class="flex flex-wrap items-baseline gap-2.5">
              <template v-if="candidate.ai_track?.average !== null && candidate.ai_track?.average !== undefined">
                <span class="text-3xl sm:text-4xl font-black text-isf-navy tabular-nums leading-none">
                  {{ formatOverall100(candidate.ai_track?.average) }}
                </span>
                <span class="text-sm font-semibold text-neutral-500">/ 100</span>
                <Badge variant="outline" :class="['text-[10px] font-semibold', confidenceMeta.cls]">
                  Tingkat Keyakinan: {{ confidenceMeta.label }} ({{ confidenceMeta.pct }}%)
                </Badge>
                <Badge variant="outline" :class="['text-[10px] font-semibold', aiPredicate.cls]">
                  {{ aiPredicate.label }}
                </Badge>
              </template>
              <template v-else-if="isAiAllEmpty">
                <span class="text-2xl sm:text-3xl font-black text-neutral-400 tabular-nums leading-none">—</span>
                <span class="text-xs font-semibold text-neutral-400">/ 100</span>
              </template>
              <template v-else>
                <Badge variant="outline" class="text-[10px] font-semibold bg-amber-500/10 text-amber-700 border-amber-500/30 gap-1">
                  <IconAlertTriangle class="w-3.5 h-3.5" />
                  <span>Data Belum Cukup</span>
                </Badge>
              </template>
            </div>
            <p class="text-xs text-neutral-500 mt-1.5">
              Ekstraksi AI Anti-Halusinasi dari media Dewan Pers, rilis resmi, &amp; lembaga survei
            </p>
          </div>

            <TokohSurveyEChart
              :parameters="parameters"
              :scores="candidate.ai_track?.scores || {}"
              track-label="Skor Analisis AI"
              bar-color="#E10600"
            />
          </div>
        </div>

        <div class="mt-6 bg-neutral-50 border border-neutral-200 p-4 space-y-2.5">
          <h4 class="text-xs font-bold text-isf-navy flex items-center gap-1.5">
            <IconFileText class="w-3.5 h-3.5 text-isf-red shrink-0" />
            <span>Jejak Bukti Terverifikasi AI (Kutipan &amp; Sitasi):</span>
          </h4>
          <ul v-if="visibleCitations.length" class="space-y-1.5 text-xs text-neutral-700">
            <li
              v-for="(cit, cIdx) in visibleCitations"
              :key="cIdx"
              class="flex items-center justify-between gap-2"
            >
              <p class="leading-snug min-w-0">
                • <strong>{{ cit.source }}</strong>
                <span v-if="cit.date"> ({{ cit.date }})</span>:
                {{ cit.excerpt_verbatim || cit.title }}
              </p>
              <Tooltip v-if="cit.url && cit.url !== '#'" content="Buka sumber rujukan terverifikasi" side="top">
                <a
                  :href="cit.url"
                  target="_blank"
                  rel="noopener noreferrer"
                  class="text-isf-navy hover:text-isf-red inline-flex items-center justify-center shrink-0"
                  aria-label="Buka sumber terverifikasi"
                >
                  <IconExternalLink class="w-3.5 h-3.5" />
                </a>
              </Tooltip>
            </li>
          </ul>
          <p v-else class="text-xs text-neutral-500 italic">
            Belum ada sitasi bukti terverifikasi pada periode berjalan.
          </p>

          <button
            v-if="citations.length > 0"
            type="button"
            data-testid="toggle-all-citations-btn"
            class="text-xs font-bold text-sky-800 hover:text-isf-red hover:underline cursor-pointer pt-0.5 inline-flex items-center gap-1"
            @click="showAllCitations = !showAllCitations"
          >
            <span>
              {{ showAllCitations ? 'Tampilkan Ringkasan Sitasi ↑' : `Lihat Semua ${citations.length} Jejak Bukti & Referensi →` }}
            </span>
          </button>
        </div>
      </section>
    </div>

    <!-- Riwayat Tren Lintas Periode (Selaras Halaman /survei Kategori Sosok) -->
    <section
      v-if="candidate.history && candidate.history.length > 0"
      class="bg-white border border-neutral-300 border-t border-t-isf-navy overflow-hidden shadow-xs"
    >
      <div class="px-4 sm:px-5 py-3.5 border-b border-neutral-200 flex items-center justify-between gap-2">
        <div>
          <span class="text-[10px] font-bold uppercase tracking-wider text-isf-red block">
            Perbandingan Member vs AI
          </span>
          <h3 class="font-headline text-base sm:text-lg font-bold text-isf-navy">
            Riwayat Tren Lintas Periode
          </h3>
        </div>
      </div>
      <div class="overflow-x-auto">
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
            <tr
              v-for="(row, rIdx) in candidate.history"
              :key="rIdx"
              class="hover:bg-neutral-50"
            >
              <td class="py-3 px-4 font-semibold text-isf-navy">{{ row.period }}</td>
              <td class="py-3 px-4 text-neutral-800 font-medium tabular-nums">{{ row.member }}</td>
              <td class="py-3 px-4 text-neutral-800 font-medium tabular-nums">{{ row.ai }}</td>
              <td class="py-3 px-4">
                <span
                  class="px-2.5 py-0.5 text-[11px] font-semibold"
                  :class="String(row.status).toLowerCase() === 'open' ? 'bg-emerald-100 text-emerald-800' : 'bg-neutral-100 text-neutral-700'"
                >
                  {{ row.status }}
                </span>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>

    <!-- Banner Metodologi & Disclaimer -->
    <div class="bg-[#FFFBEB] border border-amber-200 px-4 py-2.5 text-center text-xs text-amber-950 font-medium flex items-center justify-center gap-2">
      <IconInfoCircle class="w-4 h-4 text-amber-700 shrink-0" />
      <span>
        <strong>Diferensiasi Metodologi ISF:</strong> Membandingkan Persepsi Netizen Terhadap Jejak Bukti AI Anti-Halusinasi (Tanpa Halusinasi, Berbasis Fakta Terverifikasi)
      </span>
    </div>
    <p class="text-[11px] text-neutral-500 text-center leading-relaxed">
      Disclaimer: Indeks dan survei ini ditujukan untuk kebutuhan kajian independen internal &amp; publik Indonesia Strategy Forum (ISF). Bukan hasil survei tatap muka probabilitas acak.
    </p>
  </div>
</template>
