<script setup>
import { computed, onMounted, ref, watch } from 'vue'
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
  DateRangePicker,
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

const VALID_MODERATION_STATUSES = ['auto_draft', 'editor_checked', 'published']
const VALID_EVIDENCE_STATUSES = ['valid', 'insufficient_evidence', 'excluded_noise']
const MONTH_NAMES_ID = [
  'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
  'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember',
]
const QUARTER_SHORT_LABELS = ['Jan–Mar', 'Apr–Jun', 'Jul–Sep', 'Okt–Des']

const MODERATION_META = {
  auto_draft: {
    label: 'Auto Draft',
    desc: 'Baru dihasilkan AI, belum tayang di kartu publik.',
    cls: 'bg-amber-500/15 text-amber-700 dark:text-amber-300 border-amber-500/30',
  },
  editor_checked: {
    label: 'Editor Checked',
    desc: 'Sudah dicek tautan sumber, kutipan, dan validitas null-nya oleh editor.',
    cls: 'bg-sky-500/15 text-sky-700 dark:text-sky-300 border-sky-500/30',
  },
  published: {
    label: 'Published',
    desc: 'Resmi tayang di panel Skor Analisis AI halaman publik /survei dan /sosok.',
    cls: 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 border-emerald-500/30',
  },
}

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

function pad2(n) {
  return String(n).padStart(2, '0')
}

function defaultQuarterlyPeriod() {
  const now = new Date()
  const year = now.getFullYear()
  const quarter = Math.ceil((now.getMonth() + 1) / 3)
  const startMonth = (quarter - 1) * 3 + 1
  const endMonth = startMonth + 2
  const endDay = new Date(year, endMonth, 0).getDate()
  return {
    period_start: `${year}-${pad2(startMonth)}-01`,
    period_end: `${year}-${pad2(endMonth)}-${pad2(endDay)}`,
    period_label: `Q${quarter} ${year} (${QUARTER_SHORT_LABELS[quarter - 1]})`,
  }
}

function formatIndonesianPeriodFromIso(startIso, endIso) {
  const sm = String(startIso || '').match(/^(\d{4})-(\d{2})-(\d{2})/)
  if (!sm) return ''
  const sY = Number(sm[1])
  const sM = Number(sm[2]) - 1
  const sD = Number(sm[3])
  const em = String(endIso || '').match(/^(\d{4})-(\d{2})-(\d{2})/)
  if (!em) return `${sD} ${MONTH_NAMES_ID[sM]} ${sY}`
  const eY = Number(em[1])
  const eM = Number(em[2]) - 1
  const eD = Number(em[3])
  if (sY === eY && sM === eM && sD === eD) return `${sD} ${MONTH_NAMES_ID[sM]} ${sY}`
  if (sY === eY && sM === eM) return `${sD} - ${eD} ${MONTH_NAMES_ID[sM]} ${sY}`
  if (sY === eY) return `${sD} ${MONTH_NAMES_ID[sM]} - ${eD} ${MONTH_NAMES_ID[eM]} ${sY}`
  return `${sD} ${MONTH_NAMES_ID[sM]} ${sY} - ${eD} ${MONTH_NAMES_ID[eM]} ${eY}`
}

function onPeriodRangeChange(formattedRange) {
  if (!formattedRange) return
  form.value.period_label = formattedRange
}

function onModerationStatusChange(nextStatus) {
  if (!VALID_MODERATION_STATUSES.includes(nextStatus)) return
  form.value.ai_status = nextStatus
  const rawText = String(aiJsonInput.value || '').trim()
  if (!rawText) return
  try {
    const parsed = JSON.parse(rawText)
    if (parsed && typeof parsed === 'object' && !Array.isArray(parsed)) {
      if (!parsed.ai_score_summary || typeof parsed.ai_score_summary !== 'object') {
        parsed.ai_score_summary = {}
      }
      parsed.ai_score_summary.moderation_status = nextStatus
      aiJsonInput.value = JSON.stringify(parsed, null, 2)
    }
  } catch {
    // Biarkan teks JSON apa adanya bila sintaksnya sedang diedit user
  }
}

watch(aiJsonInput, (rawVal) => {
  const txt = String(rawVal || '').trim()
  if (!txt) return
  try {
    const parsed = JSON.parse(txt)
    const mod = String(parsed?.ai_score_summary?.moderation_status ?? parsed?.ai_status ?? '').trim()
    if (VALID_MODERATION_STATUSES.includes(mod) && mod !== form.value.ai_status) {
      form.value.ai_status = mod
    }
  } catch {
    // Ignore parse error while typing
  }
})

function buildAiJsonPayload({ forTemplate = false } = {}) {
  const slug = metaTokoh.value.tokoh_slug || `sosok-${props.id}`
  const dq = defaultQuarterlyPeriod()
  return {
    figure: {
      slug,
      name: metaTokoh.value.tokoh_name || 'Nama Lengkap Sosok',
      role_label: metaTokoh.value.role_category_label || 'Eksekutif & Birokrat',
    },
    period: {
      label: form.value.period_label || dq.period_label,
      period_start: form.value.period_start || dq.period_start,
      period_end: form.value.period_end || dq.period_end,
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
    const defaultQuarter = defaultQuarterlyPeriod()
    const initialStart = data.period_start || defaultQuarter.period_start
    const initialEnd = data.period_end || defaultQuarter.period_end
    const initialLabel = formatIndonesianPeriodFromIso(initialStart, initialEnd)
      || data.period_label
      || defaultQuarter.period_label

    form.value = {
      survey_status: data.survey_status || 'open',
      period_label: initialLabel,
      period_start: initialStart,
      period_end: initialEnd,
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

function validateAndParseAiJson(rawInput) {
  const rawText = String(rawInput || '').trim()
  if (!rawText) {
    const cleared = {}
    for (const p of parameters.value) cleared[p.key] = null
    return {
      ok: true,
      isEmpty: true,
      errors: [],
      ai_status: form.value.ai_status || 'auto_draft',
      ai_confidence: null,
      ai_scores: cleared,
      ai_citations: form.value.ai_citations,
      scoredCount: 0,
    }
  }

  let parsed
  try {
    parsed = JSON.parse(rawText)
  } catch (err) {
    return {
      ok: false,
      isEmpty: false,
      errors: [`Syntax JSON Skor Analisis AI tidak valid: ${err?.message || 'periksa tanda kurung dan kutip JSON.'}`],
      ai_status: form.value.ai_status || 'auto_draft',
    }
  }

  if (!parsed || typeof parsed !== 'object' || Array.isArray(parsed)) {
    return {
      ok: false,
      isEmpty: false,
      errors: ['Struktur JSON harus berupa objek sesuai template AI.'],
      ai_status: form.value.ai_status || 'auto_draft',
    }
  }

  const errors = []
  const summary = parsed.ai_score_summary || {}
  const rawModStatus = summary.moderation_status ?? parsed.ai_status
  let aiStatus = form.value.ai_status || 'editor_checked'
  if (rawModStatus !== undefined && rawModStatus !== null && rawModStatus !== '') {
    const modStr = String(rawModStatus).trim()
    if (!VALID_MODERATION_STATUSES.includes(modStr)) {
      errors.push(`Status moderasi "${modStr}" tidak valid. Gunakan: ${VALID_MODERATION_STATUSES.join(', ')}.`)
    } else {
      aiStatus = modStr
    }
  }

  const rawConf = summary.confidence_indicator ?? parsed.ai_confidence ?? parsed.confidence
  let aiConfidence = null
  if (rawConf !== undefined && rawConf !== null && rawConf !== '') {
    const numConf = Number(rawConf)
    if (Number.isNaN(numConf) || numConf < 0 || numConf > 1) {
      errors.push('Field confidence_indicator wajib bernilai angka antara 0.00 sampai 1.00.')
    } else {
      aiConfidence = Math.round(numConf * 100) / 100
    }
  }

  const nextScores = {}
  const paramLabelMap = {}
  for (const p of parameters.value) {
    nextScores[p.key] = null
    paramLabelMap[p.key] = p.label
  }

  const nextStatuses = {}
  if (parsed.parameters !== undefined && !Array.isArray(parsed.parameters)) {
    errors.push('Field "parameters" harus berupa array.')
  } else if (Array.isArray(parsed.parameters)) {
    for (const item of parsed.parameters) {
      const k = item?.parameter_key || item?.key
      if (!k || !(k in nextScores)) {
        errors.push(`Parameter "${k || '(kosong)'}" tidak dikenali dalam 7 parameter standar ISF.`)
        continue
      }

      const itemLabel = item?.label || paramLabelMap[k] || k
      const evStatusRaw = item?.evidence_status
      const evStatus = evStatusRaw ? String(evStatusRaw).trim().toLowerCase() : 'valid'
      if (evStatusRaw && !VALID_EVIDENCE_STATUSES.includes(evStatus)) {
        errors.push(`Parameter "${itemLabel}" memiliki evidence_status "${evStatusRaw}" yang tidak valid.`)
      }
      nextStatuses[k] = evStatus

      const rawScore = item?.ai_score ?? item?.ai_score_draft ?? item?.score
      const hasScoreValue = rawScore !== null && rawScore !== undefined && rawScore !== ''

      if (evStatus === 'insufficient_evidence') {
        if (hasScoreValue) {
          errors.push(`Parameter "${itemLabel}" berstatus insufficient_evidence, sehingga ai_score wajib null (tidak boleh bernilai ${rawScore}).`)
        }
        nextScores[k] = null
        continue
      }

      if (evStatus === 'excluded_noise') {
        nextScores[k] = null
        continue
      }

      if (hasScoreValue) {
        const numeric = Number(rawScore)
        if (Number.isNaN(numeric) || numeric < 0 || numeric > 100) {
          errors.push(`Nilai ai_score untuk "${itemLabel}" harus berupa angka 0–100 atau null.`)
        } else {
          const normalized10 = numeric > 10 ? Math.round((numeric / 10) * 10) / 10 : Math.round(numeric * 10) / 10
          nextScores[k] = Math.max(1, Math.min(10, normalized10))
        }
      }
    }
  } else if (parsed.ai_scores && typeof parsed.ai_scores === 'object') {
    for (const p of parameters.value) {
      const rawScore = parsed.ai_scores[p.key]
      if (rawScore !== null && rawScore !== undefined && rawScore !== '') {
        const numeric = Number(rawScore)
        if (Number.isNaN(numeric) || numeric < 0 || numeric > 100) {
          errors.push(`Nilai ai_scores.${p.key} harus angka 0–100 atau null.`)
        } else {
          const normalized10 = numeric > 10 ? Math.round((numeric / 10) * 10) / 10 : Math.round(numeric * 10) / 10
          nextScores[p.key] = Math.max(1, Math.min(10, normalized10))
        }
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

  const scoredCount = Object.values(nextScores).filter((v) => v !== null).length
  if (errors.length > 0) {
    return {
      ok: false,
      isEmpty: false,
      errors,
      ai_status: aiStatus,
    }
  }

  return {
    ok: true,
    isEmpty: false,
    errors: [],
    ai_status: aiStatus,
    ai_confidence: aiConfidence,
    ai_scores: nextScores,
    ai_parameter_statuses: nextStatuses,
    ai_citations: nextCitations,
    scoredCount,
  }
}

const aiJsonInspection = computed(() => validateAndParseAiJson(aiJsonInput.value))

const moderationBadgeMeta = computed(() => {
  const status = form.value.ai_status || aiJsonInspection.value?.ai_status || 'auto_draft'
  return MODERATION_META[status] || MODERATION_META.auto_draft
})

async function submitForm() {
  const derivedLabel = (
    form.value.period_label
    || formatIndonesianPeriodFromIso(form.value.period_start, form.value.period_end)
    || defaultQuarterlyPeriod().period_label
  ).trim()

  const aiParsed = validateAndParseAiJson(aiJsonInput.value)
  if (!aiParsed.ok) {
    alertError(aiParsed.errors[0] || 'Format JSON Skor Analisis AI tidak valid.')
    return
  }

  const cleanedCitations = (aiParsed.ai_citations || []).filter(
    (c) => String(c.source || c.title || c.excerpt_verbatim).trim() !== ''
  )
  const targetAiStatus = form.value.ai_status || aiParsed.ai_status
  if (targetAiStatus === 'published') {
    const hasAnyScore = Object.values(aiParsed.ai_scores || {}).some(
      (v) => v !== null && v !== undefined && v !== ''
    )
    if (aiParsed.isEmpty || (!hasAnyScore && cleanedCitations.length === 0)) {
      alertError('Status Published hanya bisa disimpan apabila JSON Skor Analisis AI dan bukti sitasi sudah terisi dan valid.')
      return
    }
  }

  const payload = {
    survey_status: form.value.survey_status,
    period_label: derivedLabel,
    period_start: form.value.period_start || null,
    period_end: form.value.period_end || null,
    ai_status: targetAiStatus,
    ai_confidence: aiParsed.ai_confidence,
    ai_scores: aiParsed.ai_scores,
    ai_parameter_statuses: aiParsed.ai_parameter_statuses || {},
    ai_citations: cleanedCitations,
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
                <div v-if="metaTokoh.tokoh_position" class="text-xs text-muted-foreground truncate mt-0.5">{{ metaTokoh.tokoh_position }}</div>
                <div class="text-[11px] text-muted-foreground font-mono mt-0.5 truncate">
                  /sosok/{{ metaTokoh.tokoh_slug }}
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

          <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div class="space-y-1.5">
              <Label for="period_date_range" class="text-xs font-medium">Tanggal Mulai &amp; Periode <span class="text-red-500">*</span></Label>
              <DateRangePicker
                id="period_date_range"
                v-model:start-date="form.period_start"
                v-model:end-date="form.period_end"
                :default-end-months="3"
                placeholder="Pilih tanggal mulai periode..."
                class="h-9 text-xs"
                @change="onPeriodRangeChange"
              />
              <p class="text-[11px] text-muted-foreground">
                Saat memilih tanggal mulai, periode otomatis terisi 3 bulan ke depan dan tetap dapat diubah sesuai kebutuhan.
              </p>
            </div>

            <div class="space-y-1.5">
              <Label for="survey_status" class="text-xs font-medium">Status Survei <span class="text-red-500">*</span></Label>
              <Select v-model="form.survey_status">
                <SelectTrigger id="survey_status" data-testid="survey-status-select" class="h-9 text-xs">
                  <SelectValue />
                </SelectTrigger>
                <SelectContent>
                  <SelectItem value="open">Open</SelectItem>
                  <SelectItem value="closed">Closed</SelectItem>
                  <SelectItem value="hidden">Hidden</SelectItem>
                </SelectContent>
              </Select>
            </div>
          </div>
        </CardContent>
      </Card>

      <!-- Skor Analisis AI (Berbasis Bukti Publik) — Pure JSON Field + Validasi + Dropdown Moderasi + Copy Template AI (JSON) -->
      <Card class="border border-border/80 shadow-xs">
        <CardHeader class="pb-3">
          <div class="flex items-center justify-between gap-3 flex-wrap">
            <div>
              <CardTitle class="text-base font-semibold">Skor Analisis AI (Berbasis Bukti Publik)</CardTitle>
              <CardDescription class="text-xs">
                Salin template JSON, generate melalui AI berbasis bukti terverifikasi, atur status moderasi QC, lalu klik Simpan Perubahan.
              </CardDescription>
            </div>
            <div class="flex flex-wrap items-center gap-2 shrink-0">
              <div class="w-44">
                <Select :model-value="form.ai_status" @update:model-value="onModerationStatusChange">
                  <SelectTrigger
                    id="ai_moderation_status"
                    data-testid="ai-moderation-status-select"
                    class="h-8 text-xs"
                    aria-label="Status Moderasi AI"
                  >
                    <SelectValue placeholder="Pilih Status Moderasi" />
                  </SelectTrigger>
                  <SelectContent>
                    <SelectItem value="auto_draft">Auto Draft</SelectItem>
                    <SelectItem value="editor_checked">Editor Checked</SelectItem>
                    <SelectItem value="published">Published</SelectItem>
                  </SelectContent>
                </Select>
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
          </div>
        </CardHeader>
        <CardContent class="space-y-3">
          <!-- Header di atas Textarea JSON: Label + Badge Status Moderasi (Read-Only tanpa teks kurung snake_case) -->
          <div class="flex flex-wrap items-center justify-between gap-2">
            <Label for="ai-json-input" class="text-xs font-medium">
              JSON Skor Analisis AI &amp; Jejak Bukti
            </Label>
            <div class="inline-flex items-center gap-2">
              <span class="text-[11px] text-muted-foreground">{{ moderationBadgeMeta.desc }}</span>
              <Badge
                variant="outline"
                data-testid="ai-moderation-status-badge"
                :class="['text-[11px] font-semibold', moderationBadgeMeta.cls]"
              >
                {{ moderationBadgeMeta.label }}
              </Badge>
            </div>
          </div>

          <textarea
            id="ai-json-input"
            data-testid="ai-json-input"
            v-model="aiJsonInput"
            rows="14"
            placeholder="Tempelkan JSON hasil generate AI sesuai template di sini..."
            :class="[
              'w-full rounded-md border bg-background p-3 font-mono text-xs text-foreground leading-relaxed focus:outline-none focus:ring-1',
              !aiJsonInspection.ok
                ? 'border-red-500 focus:ring-red-500'
                : 'border-input focus:ring-ring',
            ]"
          ></textarea>

          <!-- Pesan Validasi JSON & Aturan insufficient_evidence -->
          <div
            v-if="!aiJsonInspection.ok"
            data-testid="ai-json-validation-error"
            role="alert"
            class="rounded-md border border-red-500/40 bg-red-500/10 px-3.5 py-2.5 text-xs text-red-700 dark:text-red-300 space-y-1"
          >
            <div class="font-bold flex items-center gap-1.5">
              <IconComponent name="AlertCircle" :size="14" />
              <span>Validasi JSON Skor Analisis AI Gagal</span>
            </div>
            <ul class="list-disc pl-5 space-y-0.5">
              <li v-for="(errMsg, eIdx) in aiJsonInspection.errors" :key="eIdx">{{ errMsg }}</li>
            </ul>
          </div>
          <p
            v-else-if="!aiJsonInspection.isEmpty"
            data-testid="ai-json-validation-ok"
            class="text-[11px] text-emerald-700 dark:text-emerald-400 flex items-center gap-1.5"
          >
            <IconComponent name="CheckCircle" :size="13" />
            <span>
              JSON valid ({{ aiJsonInspection.scoredCount }}/{{ parameters.length }} parameter bernilai skor, sisanya <code>null</code> sesuai status bukti).
            </span>
          </p>
        </CardContent>
      </Card>
    </form>
  </div>
</template>
