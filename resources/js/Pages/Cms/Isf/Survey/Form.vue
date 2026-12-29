<script setup>
import { computed, onMounted, ref } from 'vue'
import { Head, Link, router } from '@inertiajs/vue3'
import CmsLayout from '@/Layouts/CmsLayout.vue'
import http from '@/api/http'
import { errorMessage } from '@/api/services/isfCmsService'
import { alertSuccess, alertError } from '@/Composables/useAlert'
import { tokohFocalPosition } from '@/Utils/tokohFocal'
import LoadingIndicator from '@/Pages/Cms/components/shared/LoadingIndicator.vue'
import ErrorMessage from '@/Pages/Cms/components/shared/ErrorMessage.vue'
import CmsFormHeader from '@/Pages/Cms/components/shared/CmsFormHeader.vue'
import {
  Button,
  Input,
  Label,
  Badge,
  Card,
  CardHeader,
  CardTitle,
  CardDescription,
  CardContent,
  Select,
  SelectTrigger,
  SelectValue,
  SelectContent,
  SelectItem,
  DatePicker,
} from '@/Components/UI'
import IconComponent from '@/Components/IconComponent/IconComponent.vue'

defineOptions({ layout: CmsLayout })

const props = defineProps({
  id: {
    type: Number,
    required: true,
  },
})

const loading = ref(true)
const saving = ref(false)
const loadError = ref('')
const parameters = ref([])
const aiJsonInput = ref('')

const metaTokoh = ref({
  tokoh_id: null,
  tokoh_slug: '',
  tokoh_name: '',
  tokoh_position: '',
  photo_url: '',
  photo_focal: null,
  role_category_label: '',
  is_incomplete: false,
  incomplete_reasons: [],
  member_track: { average: null, count: 0, calibrated: false, scores: {} },
})

const form = ref({
  survey_status: 'open',
  period_label: '',
  period_start: '',
  period_end: '',
  ai_status: 'editor_checked',
  ai_confidence: null,
  ai_scores: {},
  ai_citations: [],
})

function toScale100(val) {
  if (val === '' || val === null || val === undefined || Number.isNaN(Number(val))) return null
  return Math.round(Number(val) * 10 * 10) / 10
}

function formatScore100(val) {
  const num = toScale100(val)
  if (num === null) return '—'
  return num.toFixed(1)
}

function getScoreTier(score10Scale) {
  const score100 = toScale100(score10Scale)
  if (score100 === null) {
    return { label: '—', cls: 'bg-neutral-500/10 text-neutral-600 dark:text-neutral-300 border-neutral-500/20' }
  }
  if (score100 >= 81) return { label: 'Sangat Baik', cls: 'bg-emerald-700 text-white border-emerald-800' }
  if (score100 >= 61) return { label: 'Baik', cls: 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-300 border-emerald-500/30' }
  if (score100 >= 41) return { label: 'Biasa Saja', cls: 'bg-amber-500/10 text-amber-700 dark:text-amber-300 border-amber-500/30' }
  if (score100 >= 21) return { label: 'Buruk', cls: 'bg-orange-500/10 text-orange-700 dark:text-orange-300 border-orange-500/30' }
  return { label: 'Buruk Sekali', cls: 'bg-red-500/10 text-red-700 dark:text-red-300 border-red-500/30' }
}

const memberOverallBadge = computed(() => getScoreTier(metaTokoh.value.member_track?.average))

function buildAiJsonPayload({ forTemplate = false } = {}) {
  const slug = metaTokoh.value.tokoh_slug || `sosok-${props.id}`
  return {
    figure: {
      slug,
      name: metaTokoh.value.tokoh_name || 'Nama Lengkap Sosok',
      role_label: metaTokoh.value.role_category_label || 'Eksekutif & Birokrat',
    },
    period: {
      label: form.value.period_label || 'Desember 2026',
      period_start: form.value.period_start || '2026-12-01',
      period_end: form.value.period_end || '2026-12-31',
    },
    ai_score_summary: {
      moderation_status: forTemplate ? 'editor_checked' : (form.value.ai_status || 'editor_checked'),
      confidence_indicator: forTemplate ? 0.85 : (form.value.ai_confidence ?? null),
    },
    parameters: parameters.value.map((p) => {
      const existingRaw = form.value.ai_scores?.[p.key]
      const hasVal = existingRaw !== '' && existingRaw !== null && existingRaw !== undefined && !Number.isNaN(Number(existingRaw))
      return {
        parameter_key: p.key,
        label: p.label,
        ai_score: forTemplate ? null : (hasVal ? Math.round(Number(existingRaw) * 10) : null),
        evidence_status: forTemplate ? 'valid' : (hasVal ? 'valid' : 'insufficient_evidence'),
        confidence_indicator: forTemplate ? 0.85 : (hasVal ? (form.value.ai_confidence ?? 0.85) : 0.0),
      }
    }),
    evidences: forTemplate
      ? [
          {
            evidence_id: 'EVD-202612-001',
            parameter_key: 'leadership',
            source_type: 'dewan_pers_media',
            source_name: 'Kompas.com',
            source_url: 'https://www.kompas.com/',
            published_date: '2026-12-18',
            excerpt_verbatim: 'Ringkasan fakta terverifikasi dari media terdaftar Dewan Pers tanpa opini redaksi.',
            evidence_status: 'valid',
            moderation_status: 'editor_checked',
            editor_notes: '',
            is_featured_snippet: true,
          },
        ]
      : (form.value.ai_citations || []).map((cit, i) => ({
          evidence_id: cit.evidence_id || `EVD-${String(i + 1).padStart(3, '0')}`,
          parameter_key: cit.parameter_key || 'leadership',
          source_type: cit.source_type || 'dewan_pers_media',
          source_name: cit.source || '',
          source_url: cit.url || '',
          published_date: cit.date || '',
          excerpt_verbatim: cit.excerpt_verbatim || cit.title || '',
          evidence_status: 'valid',
          moderation_status: form.value.ai_status || 'editor_checked',
          is_featured_snippet: cit.is_featured_snippet !== false,
        })),
    allowed_enums: {
      parameter_key: parameters.value.map((p) => p.key),
      source_type: ['dewan_pers_media', 'government_release', 'credible_survey', 'official_social_media_phase2', 'editor_curated_link_phase2'],
      evidence_status: ['valid', 'insufficient_evidence', 'excluded_noise'],
      moderation_status: ['auto_draft', 'editor_checked', 'published'],
    },
  }
}

async function loadData() {
  loading.value = true
  loadError.value = ''
  try {
    const res = await http.get(`/cms/survei-tokoh/${props.id}`)
    const data = res.data?.data
    parameters.value = res.data?.parameters || []

    metaTokoh.value = {
      tokoh_id: data.tokoh_id,
      tokoh_slug: data.tokoh_slug || data.slug,
      tokoh_name: data.tokoh_name || data.name || '',
      tokoh_position: data.tokoh_position || data.role_label || '',
      photo_url: data.photo_url || '',
      photo_focal: data.photo_focal || null,
      role_category_label: data.role_category_label || data.role_label || '',
      is_incomplete: Boolean(data.is_incomplete),
      incomplete_reasons: data.incomplete_reasons || [],
      member_track: data.member_track || { average: null, count: 0, calibrated: false, scores: {} },
    }

    const nextScores = {}
    let hasAnyAiScore = false
    for (const p of parameters.value) {
      const raw = data.ai_scores?.[p.key]
      if (raw !== null && raw !== undefined && raw !== '') {
        hasAnyAiScore = true
        nextScores[p.key] = String(raw)
      } else {
        nextScores[p.key] = ''
      }
    }

    const citationsList = Array.isArray(data.ai_citations) ? data.ai_citations : []
    form.value = {
      survey_status: data.survey_status || 'open',
      period_label: data.period_label || '',
      period_start: data.period_start || '',
      period_end: data.period_end || '',
      ai_status: data.ai_status || 'editor_checked',
      ai_confidence: data.ai_confidence ?? null,
      ai_scores: nextScores,
      ai_citations: citationsList,
    }

    aiJsonInput.value = hasAnyAiScore || citationsList.length > 0
      ? JSON.stringify(buildAiJsonPayload({ forTemplate: false }), null, 2)
      : ''
  } catch (err) {
    loadError.value = errorMessage(err, 'Gagal memuat detail Survei Sosok Politik.')
  } finally {
    loading.value = false
  }
}

async function copyAiJsonTemplate() {
  const jsonText = JSON.stringify(buildAiJsonPayload({ forTemplate: true }), null, 2)
  try {
    if (navigator?.clipboard?.writeText) {
      await navigator.clipboard.writeText(jsonText)
    } else {
      const el = document.createElement('textarea')
      el.value = jsonText
      el.style.position = 'fixed'
      el.style.opacity = '0'
      document.body.appendChild(el)
      el.select()
      document.execCommand('copy')
      el.remove()
    }
    alertSuccess('Template AI (JSON) berhasil disalin ke clipboard.')
  } catch {
    aiJsonInput.value = jsonText
    alertSuccess('Template AI (JSON) ditempelkan ke kolom JSON.')
  }
}

function parseAiJsonInput() {
  const rawText = String(aiJsonInput.value || '').trim()
  if (!rawText) {
    const cleared = {}
    for (const p of parameters.value) cleared[p.key] = null
    return {
      ok: true,
      ai_status: form.value.ai_status || 'auto_draft',
      ai_confidence: null,
      ai_scores: cleared,
      ai_citations: form.value.ai_citations,
    }
  }

  let parsed
  try {
    parsed = JSON.parse(rawText)
  } catch {
    return { ok: false, message: 'Format JSON Skor Analisis AI tidak valid. Periksa tanda kurung dan kutip JSON.' }
  }

  if (!parsed || typeof parsed !== 'object') {
    return { ok: false, message: 'Struktur JSON harus berupa objek sesuai template.' }
  }

  const summary = parsed.ai_score_summary || {}
  const modStatus = summary.moderation_status || parsed.ai_status || form.value.ai_status || 'editor_checked'
  const aiStatus = ['auto_draft', 'editor_checked', 'published'].includes(modStatus) ? modStatus : 'editor_checked'

  const rawConf = summary.confidence_indicator ?? parsed.ai_confidence ?? parsed.confidence
  let aiConfidence = null
  if (rawConf !== undefined && rawConf !== null && rawConf !== '' && !Number.isNaN(Number(rawConf))) {
    const numConf = Number(rawConf)
    aiConfidence = numConf > 1 ? Math.min(1, Math.round(numConf) / 100) : Math.max(0, Math.min(1, numConf))
  }

  const nextScores = {}
  for (const p of parameters.value) {
    nextScores[p.key] = null
  }

  if (Array.isArray(parsed.parameters)) {
    for (const item of parsed.parameters) {
      const k = item?.parameter_key || item?.key
      if (!k || !(k in nextScores)) continue
      const evStatus = String(item?.evidence_status || '').toLowerCase()
      const rawScore = item?.ai_score ?? item?.ai_score_draft ?? item?.score
      if (evStatus === 'insufficient_evidence' || rawScore === null || rawScore === undefined || rawScore === '') {
        nextScores[k] = null
      } else if (!Number.isNaN(Number(rawScore))) {
        const numeric = Number(rawScore)
        const normalized10 = numeric > 10 ? Math.round((numeric / 10) * 10) / 10 : Math.round(numeric * 10) / 10
        nextScores[k] = Math.max(1, Math.min(10, normalized10))
      }
    }
  } else if (parsed.ai_scores && typeof parsed.ai_scores === 'object') {
    for (const p of parameters.value) {
      const rawScore = parsed.ai_scores[p.key]
      if (rawScore !== null && rawScore !== undefined && rawScore !== '' && !Number.isNaN(Number(rawScore))) {
        const numeric = Number(rawScore)
        const normalized10 = numeric > 10 ? Math.round((numeric / 10) * 10) / 10 : Math.round(numeric * 10) / 10
        nextScores[p.key] = Math.max(1, Math.min(10, normalized10))
      }
    }
  }

  let nextCitations = form.value.ai_citations
  const rawEvidences = Array.isArray(parsed.evidences)
    ? parsed.evidences
    : (Array.isArray(parsed.ai_citations) ? parsed.ai_citations : null)
  if (rawEvidences) {
    nextCitations = rawEvidences.map((ev) => ({
      evidence_id: ev.evidence_id || '',
      parameter_key: ev.parameter_key || 'leadership',
      source_type: ev.source_type || 'dewan_pers_media',
      source: ev.source_name || ev.source || '',
      source_tier: ev.source_tier || 'Fase 1 · Dewan Pers',
      date: ev.published_date || ev.date || '',
      title: ev.title || ev.excerpt_verbatim || '',
      excerpt_verbatim: ev.excerpt_verbatim || ev.title || '',
      url: ev.source_url || ev.url || '',
      is_featured_snippet: ev.is_featured_snippet !== false,
    }))
  }

  return {
    ok: true,
    ai_status: aiStatus,
    ai_confidence: aiConfidence,
    ai_scores: nextScores,
    ai_citations: nextCitations,
  }
}

async function submitForm() {
  if (!form.value.period_label.trim()) {
    alertError('Label periode survei wajib diisi.')
    return
  }

  const aiParsed = parseAiJsonInput()
  if (!aiParsed.ok) {
    alertError(aiParsed.message)
    return
  }

  const payload = {
    survey_status: form.value.survey_status,
    period_label: form.value.period_label.trim(),
    period_start: form.value.period_start || null,
    period_end: form.value.period_end || null,
    ai_status: aiParsed.ai_status,
    ai_confidence: aiParsed.ai_confidence,
    ai_scores: aiParsed.ai_scores,
    ai_citations: (aiParsed.ai_citations || []).filter((c) => String(c.source || c.title || c.excerpt_verbatim).trim() !== ''),
  }

  saving.value = true
  try {
    await http.put(`/cms/survei-tokoh/${props.id}`, payload)
    alertSuccess('Data Survei Sosok Politik berhasil diperbarui.')
    router.visit('/cms/survei')
  } catch (err) {
    alertError(errorMessage(err, 'Gagal menyimpan perubahan survei sosok.'))
  } finally {
    saving.value = false
  }
}

onMounted(loadData)
</script>

<template>
  <Head title="Edit Survei Sosok Politik — CMS ISF" />

  <div class="p-4 sm:p-6 space-y-6 w-full">
    <CmsFormHeader
      back-href="/cms/survei"
      title="Edit Survei Sosok Politik"
      subtitle="Kelola status survei, periode aktif, dan JSON Skor Analisis AI berbasis bukti."
      :saving="saving"
      save-label="Simpan Perubahan"
      @save="submitForm"
    />

    <LoadingIndicator v-if="loading" text="Memuat formulir Survei Sosok Politik..." />
    <ErrorMessage v-else-if="loadError" :message="loadError" retryable @retry="loadData" />

    <form v-else class="space-y-6" @submit.prevent="submitForm">
      <!-- Peringatan Profil Belum Lengkap -->
      <div
        v-if="metaTokoh.is_incomplete && metaTokoh.tokoh_id"
        class="rounded-lg border border-amber-500/40 bg-amber-500/10 p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3"
      >
        <div class="text-xs space-y-1">
          <div class="font-bold text-amber-800 dark:text-amber-300 flex items-center gap-1.5">
            <IconComponent name="AlertTriangle" :size="15" />
            <span>Informasi Sosok Belum Lengkap ({{ metaTokoh.incomplete_reasons.join(', ') }})</span>
          </div>
          <p class="text-muted-foreground">
            Sosok ini dibuat melalui input cepat artikel atau belum memiliki foto/biografi lengkap di Direktori Sosok.
          </p>
        </div>
        <Link :href="`/cms/tokoh/${metaTokoh.tokoh_id}/edit`" class="shrink-0">
          <Button type="button" variant="outline" size="sm" class="h-8 text-xs">
            Lengkapi Profil di Direktori Sosok
          </Button>
        </Link>
      </div>

      <!-- Profil Sosok (Read-Only) & Pengaturan Status/Periode -->
      <Card class="border border-border/80 shadow-xs">
        <CardHeader class="pb-3">
          <CardTitle class="text-base font-semibold">Profil Sosok &amp; Pengaturan Survei</CardTitle>
          <CardDescription class="text-xs">
            Identitas sosok bersumber langsung dari Direktori Sosok (hanya baca). Atur status dan periode survei aktif di bawah ini.
          </CardDescription>
        </CardHeader>
        <CardContent class="space-y-5">
          <!-- Read-only Card Sosok (Tanpa Threshold Aktif) -->
          <div
            data-testid="form-readonly-sosok-card"
            class="flex items-center justify-between gap-4 p-3.5 rounded-lg bg-muted/40 border border-border flex-wrap"
          >
            <div class="flex items-center gap-3.5 min-w-0">
              <div class="w-12 aspect-[4/5] rounded-md overflow-hidden border border-border bg-muted flex items-center justify-center shrink-0 shadow-2xs">
                <img
                  v-if="metaTokoh.photo_url"
                  :src="metaTokoh.photo_url"
                  :alt="metaTokoh.tokoh_name"
                  :style="{ objectPosition: tokohFocalPosition(metaTokoh) }"
                  class="w-full h-full object-cover"
                />
                <IconComponent v-else name="User" :size="20" class="text-muted-foreground" />
              </div>
              <div class="min-w-0">
                <div class="font-bold text-sm text-foreground truncate">{{ metaTokoh.tokoh_name }}</div>
                <div class="text-xs text-muted-foreground truncate mt-0.5">{{ metaTokoh.tokoh_position }}</div>
                <div class="text-[11px] text-muted-foreground font-mono mt-0.5 truncate">
                  {{ metaTokoh.role_category_label }} · /sosok/{{ metaTokoh.tokoh_slug }}
                </div>
              </div>
            </div>

            <Link v-if="metaTokoh.tokoh_id" :href="`/cms/tokoh/${metaTokoh.tokoh_id}/edit`" class="shrink-0">
              <Button type="button" variant="outline" size="sm" class="h-8 text-xs">
                <IconComponent name="ExternalLink" :size="13" class="mr-1" />
                Buka di Direktori Sosok
              </Button>
            </Link>
          </div>

          <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
            <div class="space-y-1.5">
              <Label for="survey_status" class="text-xs font-medium">Status Survei <span class="text-red-500">*</span></Label>
              <Select v-model="form.survey_status">
                <SelectTrigger id="survey_status" class="h-9 text-xs">
                  <SelectValue />
                </SelectTrigger>
                <SelectContent>
                  <SelectItem value="open">Open</SelectItem>
                  <SelectItem value="closed">Closed</SelectItem>
                  <SelectItem value="hidden">Hidden</SelectItem>
                </SelectContent>
              </Select>
            </div>

            <div class="space-y-1.5">
              <Label for="period_label" class="text-xs font-medium">Label Periode <span class="text-red-500">*</span></Label>
              <Input
                id="period_label"
                v-model="form.period_label"
                placeholder="Desember 2026"
                class="h-9 text-xs"
                required
              />
            </div>

            <div class="space-y-1.5">
              <Label for="period_start" class="text-xs font-medium">Tanggal Mulai Periode</Label>
              <DatePicker id="period_start" v-model="form.period_start" placeholder="dd/mm/yyyy" class="h-9 text-xs" />
            </div>

            <div class="space-y-1.5">
              <Label for="period_end" class="text-xs font-medium">Tanggal Selesai Periode</Label>
              <DatePicker id="period_end" v-model="form.period_end" placeholder="dd/mm/yyyy" class="h-9 text-xs" />
            </div>
          </div>
        </CardContent>
      </Card>

      <!-- Ringkasan Skor Member Login (Kalkulasi Real dari Suara Member) -->
      <Card class="border border-border/80 shadow-xs">
        <CardHeader class="pb-3">
          <div class="flex items-center justify-between gap-2 flex-wrap">
            <div>
              <CardTitle class="text-base font-semibold">Ringkasan Skor Member Login (Netizen)</CardTitle>
              <CardDescription class="text-xs">
                Dihitung otomatis dari suara real anggota terverifikasi pada periode aktif (tidak dapat diubah manual).
              </CardDescription>
            </div>
            <div class="flex items-center gap-2 flex-wrap">
              <Badge variant="outline" class="text-xs font-bold tabular-nums">
                Rerata: {{ formatScore100(metaTokoh.member_track?.average) }} / 100 · {{ Number(metaTokoh.member_track?.count || 0).toLocaleString('id-ID') }} suara
              </Badge>
              <Badge
                v-if="metaTokoh.member_track?.average !== null"
                variant="outline"
                :class="['text-xs font-bold', memberOverallBadge.cls]"
              >
                {{ memberOverallBadge.label }}
              </Badge>
              <Badge variant="outline" class="text-[11px]">
                {{ metaTokoh.member_track?.calibrated ? 'Terkalibrasi' : 'Sampel Awal' }}
              </Badge>
            </div>
          </div>
        </CardHeader>
        <CardContent>
          <div class="grid grid-cols-2 sm:grid-cols-4 lg:grid-cols-7 gap-3">
            <div
              v-for="p in parameters"
              :key="`live-m-${p.key}`"
              class="rounded-md border border-border bg-muted/30 p-3 text-center space-y-1.5"
            >
              <div class="text-[11px] font-medium text-muted-foreground line-clamp-1">{{ p.label }}</div>
              <div class="text-base font-bold text-foreground tabular-nums">
                {{ formatScore100(metaTokoh.member_track?.scores?.[p.key]) }}
              </div>
              <Badge
                variant="outline"
                :class="['text-[10px] font-semibold', getScoreTier(metaTokoh.member_track?.scores?.[p.key]).cls]"
              >
                {{ getScoreTier(metaTokoh.member_track?.scores?.[p.key]).label }}
              </Badge>
            </div>
          </div>
        </CardContent>
      </Card>

      <!-- Skor Analisis AI (Berbasis Bukti Publik) — Pure JSON Field + Copy Template AI (JSON) -->
      <Card class="border border-border/80 shadow-xs">
        <CardHeader class="pb-3">
          <div class="flex items-center justify-between gap-3 flex-wrap">
            <div>
              <CardTitle class="text-base font-semibold">Skor Analisis AI (Berbasis Bukti Publik)</CardTitle>
              <CardDescription class="text-xs">
                Salin template JSON, generate melalui AI berbasis bukti terverifikasi, lalu tempelkan seluruh JSON di kolom bawah ini sebelum klik Simpan Perubahan.
              </CardDescription>
            </div>
            <Button
              type="button"
              variant="outline"
              size="sm"
              data-testid="copy-ai-json-template-btn"
              class="h-8 text-xs inline-flex items-center gap-1.5 shrink-0"
              @click="copyAiJsonTemplate"
            >
              <IconComponent name="Copy" :size="14" />
              <span>Copy Template AI (JSON)</span>
            </Button>
          </div>
        </CardHeader>
        <CardContent class="space-y-2">
          <Label for="ai-json-input" class="text-xs font-medium">
            JSON Skor Analisis AI &amp; Jejak Bukti
          </Label>
          <textarea
            id="ai-json-input"
            data-testid="ai-json-input"
            v-model="aiJsonInput"
            rows="14"
            placeholder="Tempelkan JSON hasil generate AI sesuai template di sini..."
            class="w-full rounded-md border border-input bg-background p-3 font-mono text-xs text-foreground leading-relaxed focus:outline-none focus:ring-1 focus:ring-ring"
          ></textarea>
        </CardContent>
      </Card>
    </form>
  </div>
</template>
