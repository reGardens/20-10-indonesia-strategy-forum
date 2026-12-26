<script setup>
import { ref, onMounted, computed, nextTick } from 'vue'
import { Head, router } from '@inertiajs/vue3'
import CmsLayout from '@/Layouts/CmsLayout.vue'
import { SURVEY_CHART_PALETTE } from '@/Utils/surveyChartOption'
import { cmsResources, errorMessage } from '@/api/services/isfCmsService'
import { alertSuccess, alertError } from '@/Composables/useAlert'
import { useUrlTab } from '@/Composables/useUrlTab'
import { useSlugCheck } from '@/Composables/useSlugCheck'
import { generateSlug } from '@/Utils/slugify'
import LoadingIndicator from '@/Pages/Cms/components/shared/LoadingIndicator.vue'
import ErrorMessage from '@/Pages/Cms/components/shared/ErrorMessage.vue'
import CmsFormHeader from '@/Pages/Cms/components/shared/CmsFormHeader.vue'
import StatusSelectWithBadge from '@/Components/Cms/StatusSelectWithBadge.vue'
import ImageUploadTab from '@/Components/Cms/ImageUploadTab.vue'
import {
  Button,
  Input,
  DatePicker,
  DateRangePicker,
  Label,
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
  Tabs,
} from '@/Components/UI'
import IconComponent from '@/Components/IconComponent/IconComponent.vue'

defineOptions({ layout: CmsLayout })

const props = defineProps({
  id: {
    type: Number,
    default: null,
  },
})

const isEdit = computed(() => Boolean(props.id))

const topicOptions = [
  { value: 'politik', label: 'Politik & Tata Kelola' },
  { value: 'ekonomi', label: 'Ekonomi & Kesejahteraan' },
  { value: 'sosial', label: 'Sosial & Budaya' },
  { value: 'hukum', label: 'Hukum & HAM' },
]

const regionOptions = [
  { value: 'nasional', label: 'Nasional' },
  { value: 'jawa', label: 'Pulau Jawa' },
  { value: 'sumatera', label: 'Sumatera' },
  { value: 'kalimantan', label: 'Kalimantan' },
  { value: 'sulawesi', label: 'Sulawesi' },
  { value: 'bali_nusra', label: 'Bali & Nusa Tenggara' },
  { value: 'maluku_papua', label: 'Maluku & Papua' },
]

const multiSegmentTemplateData = {
  segments: [
    {
      key: 'overall',
      label: 'Keseluruhan',
      items: [
        { label: 'Puas / Positif', value: 72.5 },
        { label: 'Tidak Puas / Negatif', value: 23.8 },
        { label: 'Tidak Tahu / Rahasia', value: 3.7 },
      ],
    },
    {
      key: 'usia',
      label: 'Berdasarkan Usia',
      groups: [
        {
          name: 'Gen Z (17-27 thn)',
          items: [
            { label: 'Puas', value: 68.4 },
            { label: 'Tidak Puas', value: 28.1 },
          ],
        },
        {
          name: 'Milenial (28-43 thn)',
          items: [
            { label: 'Puas', value: 74.2 },
            { label: 'Tidak Puas', value: 22.5 },
          ],
        },
      ],
    },
  ],
}

const form = ref({
  title: '',
  slug: '',
  institution: '',
  thumbnail_url: '',
  is_isf: false,
  topic: 'politik',
  region: 'nasional',
  survey_period: '',
  release_date: new Date().toISOString().slice(0, 10),
  sample_size: 1200,
  margin_of_error: 2.8,
  confidence_level: 95.0,
  sampling_method: 'Multistage Random Sampling',
  interview_method: 'Wawancara Tatap Muka (Face to Face)',
  headline_stat_value: '',
  headline_stat_label: '',
  headline_stat_comparison: '',
  summary: '',
  expert_analysis: '',
  is_featured: false,
  status: 'terbit',
  editorial_intro: '',
  estimated_minutes: 5,
  is_member_active: true,
  mode_survei: 'member_poll',
  result_visibility: 'hidden_until_closed',
  is_closed: false,
  questions: [],
})

const isArchiveMode = computed(() => form.value.mode_survei === 'research_archive')

function autoPaletteColor(index, existingColor = '') {
  if (existingColor && typeof existingColor === 'string' && existingColor.trim()) {
    return existingColor
  }
  return SURVEY_CHART_PALETTE[index % SURVEY_CHART_PALETTE.length]
}

function randomPaletteColor(usedColors = []) {
  const available = SURVEY_CHART_PALETTE.filter((c) => !usedColors.includes(c))
  const pool = available.length > 0 ? available : SURVEY_CHART_PALETTE
  return pool[Math.floor(Math.random() * pool.length)]
}

function normalizeChartSegments(chartObj) {
  const segs = Array.isArray(chartObj?.segments) ? chartObj.segments : []
  return segs.map((seg, idx) => {
    const hasGroups = Array.isArray(seg.groups) && seg.groups.length > 0
    return {
      key: seg.key || `segmen_${idx + 1}`,
      label: seg.label || `Segmen ${idx + 1}`,
      mode: hasGroups ? 'groups' : 'items',
      items: Array.isArray(seg.items)
        ? seg.items.map((it, iIdx) => ({
            label: it.label || '',
            value: Number(it.value ?? 0),
            color: autoPaletteColor(iIdx, it.color),
          }))
        : [{ label: 'Setuju / Puas', value: 50, color: autoPaletteColor(0) }],
      groups: Array.isArray(seg.groups)
        ? seg.groups.map((grp) => ({
            name: grp.name || '',
            items: Array.isArray(grp.items)
              ? grp.items.map((it, iIdx) => ({
                  label: it.label || '',
                  value: Number(it.value ?? 0),
                  color: autoPaletteColor(iIdx, it.color),
                }))
              : [{ label: 'Puas', value: 50, color: autoPaletteColor(0) }],
          }))
        : [
            {
              name: 'Kelompok 1',
              items: [
                { label: 'Puas', value: 60, color: autoPaletteColor(0) },
                { label: 'Tidak Puas', value: 40, color: autoPaletteColor(1) },
              ],
            },
          ],
    }
  })
}

function serializeChartSegments(segmentsList) {
  const cleaned = (segmentsList || []).map((seg, idx) => {
    const key = (seg.key && seg.key.trim()) || generateSlug(seg.label || '') || `segmen_${idx + 1}`
    const label = (seg.label || '').trim() || `Segmen ${idx + 1}`
    if (seg.mode === 'groups') {
      return {
        key,
        label,
        groups: (seg.groups || []).map((grp, gIdx) => ({
          name: (grp.name || '').trim() || `Kelompok ${gIdx + 1}`,
          items: (grp.items || []).map((it, iIdx) => ({
            label: (it.label || '').trim() || 'Pilihan',
            value: Number(it.value) || 0,
            color: autoPaletteColor(iIdx, it.color),
          })),
        })),
      }
    }
    return {
      key,
      label,
      items: (seg.items || []).map((it, iIdx) => ({
        label: (it.label || '').trim() || 'Pilihan',
        value: Number(it.value) || 0,
        color: autoPaletteColor(iIdx, it.color),
      })),
    }
  })
  return { segments: cleaned }
}

const CHART_TEMPLATE_TABS = [
  { key: 'custom', label: 'Otomatis / Kustom' },
  { key: 'overall', label: 'Template Keseluruhan' },
  { key: 'segments', label: 'Template Multi-Segmen' },
]
const activeChartTemplateTab = useUrlTab('custom', ['custom', 'overall', 'segments'], { param: 'chart_tab' })
const chartSegments = ref([])

const loading = ref(false)
const saving = ref(false)
const loadError = ref('')
const errors = ref({})

const { slugWarning } = useSlugCheck({
  module: 'survei',
  slugGetter: () => form.value.slug,
  excludeIdGetter: () => props.id,
})

function autoSlug(e) {
  const source = e?.target?.value ?? form.value.title
  form.value.slug = generateSlug(source)
}

function syncSegmentKey(seg) {
  const slug = generateSlug(seg.label || '').replace(/-/g, '_')
  if (slug) seg.key = slug
}

function addChartSegment(mode = 'items') {
  activeChartTemplateTab.value = 'custom'
  const num = chartSegments.value.length + 1
  const c1 = randomPaletteColor()
  const c2 = randomPaletteColor([c1])
  chartSegments.value.push({
    key: `segmen_${num}`,
    label: `Segmen ${num}`,
    mode,
    items: [
      { label: 'Puas / Setuju', value: 65, color: c1 },
      { label: 'Tidak Puas / Tidak Setuju', value: 35, color: c2 },
    ],
    groups: [
      {
        name: 'Kelompok 1',
        items: [
          { label: 'Puas', value: 65, color: c1 },
          { label: 'Tidak Puas', value: 35, color: c2 },
        ],
      },
    ],
  })
  alertSuccess(`Segmen grafik #${num} ditambahkan.`)
}

function removeChartSegment(index) {
  chartSegments.value.splice(index, 1)
}

function addSegmentItem(seg) {
  if (!Array.isArray(seg.items)) seg.items = []
  const used = seg.items.map((it) => it.color).filter(Boolean)
  seg.items.push({ label: '', value: 0, color: randomPaletteColor(used) })
}

function removeSegmentItem(seg, idx) {
  seg.items.splice(idx, 1)
}

function addSegmentGroup(seg) {
  if (!Array.isArray(seg.groups)) seg.groups = []
  const c1 = randomPaletteColor()
  const c2 = randomPaletteColor([c1])
  seg.groups.push({
    name: `Kelompok ${seg.groups.length + 1}`,
    items: [
      { label: 'Puas', value: 50, color: c1 },
      { label: 'Tidak Puas', value: 50, color: c2 },
    ],
  })
}

function removeSegmentGroup(seg, gIdx) {
  seg.groups.splice(gIdx, 1)
}

function addGroupItem(grp) {
  if (!Array.isArray(grp.items)) grp.items = []
  const used = grp.items.map((it) => it.color).filter(Boolean)
  grp.items.push({ label: '', value: 0, color: randomPaletteColor(used) })
}

function removeGroupItem(grp, iIdx) {
  grp.items.splice(iIdx, 1)
}

function setTemplate(templateType) {
  if (templateType === 'overall') {
    const data = {
      segments: [
        {
          key: 'overall',
          label: 'Keseluruhan Responden',
          items: [
            { label: 'Setuju / Puas', value: 65.5 },
            { label: 'Kurang / Tidak Puas', value: 28.0 },
            { label: 'Tidak Tahu / Rahasia', value: 6.5 },
          ],
        },
      ],
    }
    chartSegments.value = normalizeChartSegments(data)
    alertSuccess('Template grafik Keseluruhan berhasil diterapkan.')
  } else if (templateType === 'segments') {
    chartSegments.value = normalizeChartSegments(multiSegmentTemplateData)
    alertSuccess('Template grafik Multi-Segmen berhasil diterapkan.')
  }
}

function onChartTemplateTabChange(tabKey) {
  if (tabKey === 'overall' || tabKey === 'segments') {
    setTemplate(tabKey)
  }
}

function resetChartToAuto() {
  chartSegments.value = []
  activeChartTemplateTab.value = 'custom'
  alertSuccess('Data grafik dikembalikan ke mode otomatis dari jawaban member.')
}

async function loadData() {
  if (!isEdit.value) return
  loading.value = true
  loadError.value = ''
  try {
    const data = await cmsResources.survei.get(props.id)
    form.value = {
      title: data.title || '',
      slug: data.slug || '',
      institution: data.institution || '',
      thumbnail_url: data.thumbnail_url || '',
      is_isf: Boolean(data.is_isf),
      topic: data.topic || 'politik',
      region: data.region || 'nasional',
      survey_period: data.survey_period || '',
      release_date: data.release_date ? data.release_date.slice(0, 10) : '',
      sample_size: data.sample_size !== null && data.sample_size !== undefined ? Number(data.sample_size) : 1200,
      margin_of_error: data.margin_of_error !== null && data.margin_of_error !== undefined ? Number(data.margin_of_error) : 2.8,
      confidence_level: data.confidence_level !== null && data.confidence_level !== undefined ? Number(data.confidence_level) : 95.0,
      sampling_method: data.sampling_method || '',
      interview_method: data.interview_method || '',
      headline_stat_value: data.headline_stat_value || '',
      headline_stat_label: data.headline_stat_label || '',
      headline_stat_comparison: data.headline_stat_comparison || '',
      summary: data.summary || '',
      expert_analysis: data.expert_analysis || '',
      is_featured: Boolean(data.is_featured),
      status: data.status || 'terbit',
      editorial_intro: data.editorial_intro || '',
      estimated_minutes: data.estimated_minutes !== null && data.estimated_minutes !== undefined ? Number(data.estimated_minutes) : 5,
      is_member_active: Boolean(data.is_member_active),
      mode_survei: data.mode_survei || (data.is_member_active ? 'member_poll' : 'research_archive'),
      result_visibility: data.result_visibility || (data.mode_survei === 'research_archive' ? 'visible' : 'hidden_until_closed'),
      is_closed: Boolean(data.is_closed),
      questions: Array.isArray(data.questions) ? JSON.parse(JSON.stringify(data.questions)) : [],
    }
    activeChartTemplateTab.value = 'custom'

    if (data.chart_data && typeof data.chart_data === 'object') {
      chartSegments.value = normalizeChartSegments(data.chart_data)
    } else if (typeof data.chart_data === 'string') {
      try {
        const parsed = JSON.parse(data.chart_data)
        chartSegments.value = normalizeChartSegments(parsed)
      } catch {
        chartSegments.value = []
      }
    } else {
      chartSegments.value = []
    }
  } catch (err) {
    loadError.value = errorMessage(err, 'Gagal memuat data survei.')
  } finally {
    loading.value = false
  }
}

const QUESTION_TYPE_LABELS = {
  scale: 'Skala Linier (1-10)',
  radio: 'Pilihan Ganda',
  checkbox: 'Ceklis (Multi)',
  text: 'Isian Singkat',
}

function addQuestion(type = 'scale') {
  if (!Array.isArray(form.value.questions)) {
    form.value.questions = []
  }
  const id = 'q_' + Date.now() + '_' + Math.random().toString(36).substr(2, 4)
  const newQ = {
    id,
    type,
    text: '',
    intro: '',
    required: true,
    min_label: 'Sangat Tidak Setuju',
    max_label: 'Sangat Setuju',
    options: type === 'radio' || type === 'checkbox' ? ['Pilihan 1', 'Pilihan 2'] : [],
  }
  form.value.questions.push(newQ)
  const addedIndex = form.value.questions.length - 1
  const typeLabel = QUESTION_TYPE_LABELS[type] || type
  alertSuccess(`Pertanyaan "${typeLabel}" (#${addedIndex + 1}) berhasil ditambahkan ke daftar.`)
  nextTick(() => {
    const el = document.getElementById(`survey-question-${addedIndex}`)
    el?.scrollIntoView({ behavior: 'smooth', block: 'center' })
  })
}

function removeQuestion(index) {
  form.value.questions.splice(index, 1)
}

function moveQuestion(index, direction) {
  const target = index + direction
  if (target < 0 || target >= form.value.questions.length) return
  const temp = form.value.questions[index]
  form.value.questions[index] = form.value.questions[target]
  form.value.questions[target] = temp
}

function addOption(q) {
  if (!Array.isArray(q.options)) q.options = []
  q.options.push(`Pilihan ${q.options.length + 1}`)
}

function removeOption(q, optIndex) {
  q.options.splice(optIndex, 1)
}

function loadSampleQuestions() {
  form.value.editorial_intro = 'Berdasarkan hasil survei ISF sebelumnya, dinamika kepemimpinan nasional menuju 2029 menjadi perhatian utama publik. Kami mengundang partisipasi Anda untuk memberikan penilaian objektif dan berbasis fakta.'
  form.value.estimated_minutes = 5
  form.value.is_member_active = true
  form.value.questions = [
    {
      id: 'q1',
      type: 'scale',
      text: 'Bagaimana penilaian Anda terhadap kesiapan dan kepemimpinan figur muda dalam memimpin kebijakan strategis nasional menuju 2029?',
      intro: 'Gunakan skala 1 (Sangat Tidak Setuju / Kurang Siap) hingga 10 (Sangat Setuju / Sangat Siap).',
      required: true,
      min_label: 'Sangat Tidak Setuju',
      max_label: 'Sangat Setuju',
      options: [],
    },
    {
      id: 'q2',
      type: 'radio',
      text: 'Menurut Anda, sektor manakah yang paling mendesak membutuhkan reformasi kebijakan dalam 5 tahun mendatang?',
      intro: 'Pilih satu fokus sektor utama yang paling krusial menurut Anda.',
      required: true,
      options: [
        'Ekonomi & Lapangan Kerja',
        'Penegakan Hukum & Pemberantasan Korupsi',
        'Pendidikan & Kualitas SDM',
        'Kedaulatan Energi & Lingkungan Hidup',
        'Kesehatan & Kesejahteraan Sosial',
      ],
    },
    {
      id: 'q3',
      type: 'checkbox',
      text: 'Karakter atau kriteria apa yang paling Anda harapkan dari calon pemimpin nasional mendatang? (Bisa pilih lebih dari satu)',
      intro: 'Pilih seluruh kriteria yang relevan bagi Anda.',
      required: true,
      options: [
        'Integritas & Bebas Korupsi',
        'Pemahaman Geopolitik & Diplomasi Global',
        'Kemampuan Eksekusi Kebijakan Cepat',
        'Kedekatan & Empati terhadap Rakyat Kecil',
        'Visi Teknologi & Ekonomi Digital',
      ],
    },
    {
      id: 'q4',
      type: 'text',
      text: 'Apa saran atau aspirasi strategis yang ingin Anda sampaikan kepada para perumus kebijakan publik nasional?',
      intro: 'Tuliskan pandangan objektif Anda secara ringkas dan konstruktif.',
      required: false,
      options: [],
    },
  ]
}

async function handleSubmit() {
  saving.value = true
  errors.value = {}

  if (!form.value.slug && form.value.title) {
    form.value.slug = generateSlug(form.value.title)
  }

  const parsedChart =
    chartSegments.value.length > 0 ? serializeChartSegments(chartSegments.value) : null

  const payload = {
    ...form.value,
    is_member_active: form.value.mode_survei === 'member_poll' ? true : Boolean(form.value.is_member_active),
    sample_size: isArchiveMode.value ? (form.value.sample_size ? Number(form.value.sample_size) : 0) : Number(form.value.sample_size || 0),
    margin_of_error: form.value.margin_of_error ? Number(form.value.margin_of_error) : null,
    confidence_level: form.value.confidence_level ? Number(form.value.confidence_level) : null,
    chart_data: parsedChart,
  }

  try {
    if (isEdit.value) {
      await cmsResources.survei.update(props.id, payload)
      alertSuccess('Data survei berhasil diperbarui.')
    } else {
      await cmsResources.survei.create(payload)
      alertSuccess('Survei baru berhasil ditambahkan.')
    }
    router.visit('/cms/survei')
  } catch (err) {
    if (err?.response?.status === 422 && err.response.data?.errors) {
      errors.value = err.response.data.errors
      alertError('Harap periksa kembali inputan form yang bertanda merah.')
    } else {
      alertError(errorMessage(err, 'Gagal menyimpan data survei.'))
    }
  } finally {
    saving.value = false
  }
}

onMounted(() => {
  loadData()
})
</script>

<template>
  <Head :title="`${isEdit ? 'Edit' : 'Tambah'} Survei — CMS ISF`" />

  <div class="p-4 sm:p-6 space-y-6 w-full">
    <CmsFormHeader
      back-href="/cms/survei"
      :title="isEdit ? 'Edit Survei Opini Publik' : 'Tambah Survei Baru'"
      subtitle="Kelola data survei opini publik, metodologi riset, visualisasi grafik, dan ulasan analis ISF."
      save-label="Simpan Data"
      :saving="saving"
      :disabled="loading"
      @save="handleSubmit"
    />

    <LoadingIndicator v-if="loading" label="Memuat formulir survei..." />
    <ErrorMessage v-else-if="loadError" :message="loadError" />

    <form v-else class="space-y-6" @submit.prevent="handleSubmit">
      <!-- Section 1: Identitas & Sumber -->
      <Card>
        <CardHeader class="pb-3">
          <CardTitle class="text-base flex items-center gap-2">
            <IconComponent name="Info" :size="18" class="text-red-700" />
            Identitas & Lembaga Survei
          </CardTitle>
          <CardDescription>
            Informasi judul, lembaga penyelenggara, kategori isu, dan wilayah cakupan survei.
          </CardDescription>
        </CardHeader>
        <CardContent class="space-y-4">
          <div>
            <Label for="title" class="text-xs font-semibold">Judul Survei <span class="text-red-500">*</span></Label>
            <Input
              id="title"
              v-model="form.title"
              placeholder="e.g. Evaluasi Publik terhadap 100 Hari Kinerja Kabinet & Perekonomian"
              class="mt-1"
              :class="{ 'border-red-500': errors.title }"
              required
              @input="autoSlug"
            />
            <p v-if="errors.title" class="text-xs text-red-500 mt-1">{{ errors.title[0] }}</p>
          </div>

          <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div>
              <Label for="slug" class="text-xs font-semibold">Slug URL <span class="text-red-500">*</span></Label>
              <Input
                id="slug"
                v-model="form.slug"
                disabled
                placeholder="Otomatis dibuat dari judul survei..."
                class="mt-1 font-mono text-xs bg-muted/50 text-muted-foreground"
                :class="{ 'border-red-500': errors.slug }"
              />
              <p v-if="slugWarning" class="text-xs text-amber-600 dark:text-amber-400 font-medium mt-1">
                ⚠ {{ slugWarning }}
              </p>
              <p v-if="errors.slug" class="text-xs text-red-500 mt-1">{{ errors.slug[0] }}</p>
            </div>

            <div>
              <Label for="institution" class="text-xs font-semibold">Lembaga Survei <span class="text-red-500">*</span></Label>
              <Input
                id="institution"
                v-model="form.institution"
                placeholder="e.g. Litbang Kompas, Indikator Politik, atau ISF Riset"
                class="mt-1"
                :class="{ 'border-red-500': errors.institution }"
                required
              />
              <p v-if="errors.institution" class="text-xs text-red-500 mt-1">{{ errors.institution[0] }}</p>
            </div>
          </div>

          <div class="flex items-center gap-2 pt-1">
            <input
              id="is_isf"
              v-model="form.is_isf"
              type="checkbox"
              class="h-4 w-4 rounded border-gray-300 text-red-700 focus:ring-red-600"
            />
            <Label for="is_isf" class="text-xs cursor-pointer select-none font-medium">
              Survei Independen Internal ISF (akan ditampilkan dengan badge khusus <span class="text-red-700 font-bold">ISF Riset</span>)
            </Label>
          </div>

          <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div>
              <Label for="topic" class="text-xs font-semibold">Kategori Isu <span class="text-red-500">*</span></Label>
              <Select v-model="form.topic">
                <SelectTrigger id="topic" class="mt-1 h-9 text-xs font-medium bg-background border-input">
                  <SelectValue placeholder="Pilih Kategori Isu..." />
                </SelectTrigger>
                <SelectContent>
                  <SelectItem
                    v-for="t in topicOptions"
                    :key="t.value"
                    :value="t.value"
                    class="text-xs font-medium cursor-pointer"
                  >
                    {{ t.label }}
                  </SelectItem>
                </SelectContent>
              </Select>
              <p v-if="errors.topic" class="text-xs text-red-500 mt-1">{{ errors.topic[0] }}</p>
            </div>

            <div>
              <Label for="region" class="text-xs font-semibold">Cakupan Wilayah <span class="text-red-500">*</span></Label>
              <Select v-model="form.region">
                <SelectTrigger id="region" class="mt-1 h-9 text-xs font-medium bg-background border-input">
                  <SelectValue placeholder="Pilih Cakupan Wilayah..." />
                </SelectTrigger>
                <SelectContent>
                  <SelectItem
                    v-for="r in regionOptions"
                    :key="r.value"
                    :value="r.value"
                    class="text-xs font-medium cursor-pointer"
                  >
                    {{ r.label }}
                  </SelectItem>
                </SelectContent>
              </Select>
              <p v-if="errors.region" class="text-xs text-red-500 mt-1">{{ errors.region[0] }}</p>
            </div>
          </div>

          <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div>
              <Label for="survey_period" class="text-xs font-semibold">Periode Lapangan</Label>
              <DateRangePicker
                id="survey_period"
                v-model="form.survey_period"
                placeholder="Pilih rentang tanggal periode lapangan..."
                class="mt-1"
              />
            </div>

            <div>
              <Label for="release_date" class="text-xs font-semibold">Tanggal Rilis Publik</Label>
              <DatePicker
                id="release_date"
                v-model="form.release_date"
                class="mt-1"
              />
            </div>
          </div>

          <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <StatusSelectWithBadge
              id="status"
              v-model="form.status"
              label="Status Publikasi"
              :required="true"
            />
          </div>

          <!-- Thumbnail Survei -->
          <div class="space-y-1.5 pt-1">
            <Label class="text-xs font-semibold">Thumbnail Survei (Rasio 16:9) <span class="text-red-500">*</span></Label>
            <ImageUploadTab
              v-model="form.thumbnail_url"
              aspect-class="aspect-[16/9]"
              preview-label="Pratinjau Thumbnail Survei (16:9)"
              placeholder="https://... atau /images/survei/survei-politik.jpg"
            />
            <p class="text-[11px] text-muted-foreground">
              Rekomendasi ukuran rasio 16:9 (contoh 1280×720 px), format JPG, PNG, atau WebP (maks. 3 MB). Wajib diisi.
            </p>
            <p v-if="errors.thumbnail_url" class="text-xs text-red-500 mt-1">{{ errors.thumbnail_url[0] }}</p>
          </div>

          <!-- Pengaturan Mode Survei & Visibilitas Hasil -->
          <div class="rounded-lg border border-border bg-muted/30 p-4 space-y-4">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
              <div>
                <Label for="mode_survei" class="text-xs font-semibold">Mode Survei <span class="text-red-500">*</span></Label>
                <Select
                  :model-value="form.mode_survei"
                  @update:model-value="(val) => {
                    form.mode_survei = val
                    if (val === 'member_poll') {
                      form.is_member_active = true
                    }
                  }"
                >
                  <SelectTrigger id="mode_survei" class="mt-1 h-9 text-xs font-medium bg-background border-input">
                    <SelectValue placeholder="Pilih Mode Survei..." />
                  </SelectTrigger>
                  <SelectContent>
                    <SelectItem value="member_poll" class="text-xs font-medium cursor-pointer">
                      Polling Anggota (Wajib Login · Default)
                    </SelectItem>
                    <SelectItem value="research_archive" class="text-xs font-medium cursor-pointer">
                      Arsip Hasil Riset Lembaga (Statistik Publik)
                    </SelectItem>
                  </SelectContent>
                </Select>
                <p class="text-[11px] text-muted-foreground mt-1">
                  Mode Polling Anggota menyembunyikan blok Statistik Utama, Sampel/MoE, dan Visualisasi Grafik di halaman publik.
                </p>
              </div>

              <div>
                <Label for="result_visibility" class="text-xs font-semibold">Visibilitas Hasil</Label>
                <Select v-model="form.result_visibility">
                  <SelectTrigger id="result_visibility" class="mt-1 h-9 text-xs font-medium bg-background border-input">
                    <SelectValue placeholder="Pilih Visibilitas..." />
                  </SelectTrigger>
                  <SelectContent>
                    <SelectItem value="hidden_until_closed" class="text-xs font-medium cursor-pointer">
                      Sembunyikan Hingga Ditutup
                    </SelectItem>
                    <SelectItem value="visible" class="text-xs font-medium cursor-pointer">
                      Tampilkan di Halaman Survei
                    </SelectItem>
                  </SelectContent>
                </Select>
              </div>
            </div>

            <div class="flex items-center gap-2 pt-1 border-t border-border/60">
              <input
                id="is_closed"
                v-model="form.is_closed"
                type="checkbox"
                class="h-4 w-4 rounded border-gray-300 text-red-700 focus:ring-red-600"
              />
              <Label for="is_closed" class="text-xs cursor-pointer select-none font-medium">
                Tutup Periode Survei (hentikan penerimaan jawaban member baru)
              </Label>
            </div>
          </div>
        </CardContent>
      </Card>

      <!-- Section 2: Headline Statistic (Hanya Arsip Riset) -->
      <Card v-if="isArchiveMode">
        <CardHeader class="pb-3">
          <CardTitle class="text-base flex items-center gap-2">
            <IconComponent name="TrendingUp" :size="18" class="text-red-700" />
            Headline Statistic (Temuan Utama)
          </CardTitle>
          <CardDescription>
            Angka metrik sorotan yang langsung menarik perhatian pembaca di bagian atas halaman detail.
          </CardDescription>
        </CardHeader>
        <CardContent class="space-y-4">
          <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
            <div>
              <Label for="headline_stat_value" class="text-xs font-semibold">Angka / Persentase</Label>
              <Input
                id="headline_stat_value"
                v-model="form.headline_stat_value"
                placeholder="e.g. 73.5% atau 6.8 / 10"
                class="mt-1"
              />
            </div>

            <div class="md:col-span-2">
              <Label for="headline_stat_label" class="text-xs font-semibold">Label Temuan Kunci</Label>
              <Input
                id="headline_stat_label"
                v-model="form.headline_stat_label"
                placeholder="e.g. Tingkat Kepuasan Publik terhadap Stabilitas Pasokan Energi"
                class="mt-1"
              />
            </div>
          </div>

          <div>
            <Label for="headline_stat_comparison" class="text-xs font-semibold">Keterangan Pembanding / Tren</Label>
            <Input
              id="headline_stat_comparison"
              v-model="form.headline_stat_comparison"
              placeholder="e.g. Naik +4.2% dibandingkan survei kuartal sebelumnya"
              class="mt-1"
            />
          </div>
        </CardContent>
      </Card>

      <!-- Section 3: Parameter Metodologi (Hanya Arsip Riset) -->
      <Card v-if="isArchiveMode">
        <CardHeader class="pb-3">
          <CardTitle class="text-base flex items-center gap-2">
            <IconComponent name="ShieldCheck" :size="18" class="text-red-700" />
            Parameter Metodologi Riset
          </CardTitle>
          <CardDescription>
            Transparansi statistik untuk menjaga akuntabilitas dan kredibilitas riset.
          </CardDescription>
        </CardHeader>
        <CardContent class="space-y-4">
          <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
            <div>
              <Label for="sample_size" class="text-xs font-semibold">Jumlah Sampel (Responden) <span class="text-red-500">*</span></Label>
              <Input
                id="sample_size"
                v-model.number="form.sample_size"
                type="number"
                min="0"
                placeholder="1200"
                class="mt-1"
                required
              />
            </div>

            <div>
              <Label for="margin_of_error" class="text-xs font-semibold">Margin of Error (± %)</Label>
              <Input
                id="margin_of_error"
                v-model.number="form.margin_of_error"
                type="number"
                step="0.01"
                placeholder="2.83"
                class="mt-1"
              />
            </div>

            <div>
              <Label for="confidence_level" class="text-xs font-semibold">Tingkat Kepercayaan (%)</Label>
              <Input
                id="confidence_level"
                v-model.number="form.confidence_level"
                type="number"
                step="0.1"
                placeholder="95.0"
                class="mt-1"
              />
            </div>
          </div>

          <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div>
              <Label for="sampling_method" class="text-xs font-semibold">Metode Penarikan Sampel</Label>
              <Input
                id="sampling_method"
                v-model="form.sampling_method"
                placeholder="e.g. Multistage Random Sampling"
                class="mt-1"
              />
            </div>

            <div>
              <Label for="interview_method" class="text-xs font-semibold">Metode Pengumpulan Data</Label>
              <Input
                id="interview_method"
                v-model="form.interview_method"
                placeholder="e.g. Wawancara Tatap Muka dengan Kuesioner Terstruktur"
                class="mt-1"
              />
            </div>
          </div>
        </CardContent>
      </Card>

      <!-- Section 4: Visualisasi Grafik Interaktif (Hanya Arsip Riset) -->
      <Card v-if="isArchiveMode">
        <CardHeader class="pb-3 border-b border-border/60">
          <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-3">
            <div class="space-y-1">
              <CardTitle class="text-base flex items-center gap-2">
                <IconComponent name="ChartBar" :size="18" class="text-red-700" />
                Data Visualisasi Grafik Interaktif
              </CardTitle>
              <CardDescription>
                Atur segmen dan persentase grafik ECharts yang tampil pada halaman Hasil Survei. Warna batang grafik dipilih otomatis oleh sistem.
              </CardDescription>
            </div>
            <div class="shrink-0">
              <Button type="button" size="sm" class="text-xs h-8 bg-red-600 hover:bg-red-700 text-white font-semibold" @click="addChartSegment('items')">
                <IconComponent name="Plus" :size="14" class="mr-1" />
                Tambah Segmen
              </Button>
            </div>
          </div>
        </CardHeader>
        <CardContent class="pt-4 space-y-4">
          <!-- Penjelasan Otomatis vs Manual -->
          <div class="rounded-lg border border-blue-200 dark:border-blue-900/60 bg-blue-50/70 dark:bg-blue-950/30 px-3.5 py-2.5 flex items-start gap-2.5">
            <IconComponent name="InfoCircle" :size="16" class="text-blue-600 dark:text-blue-400 shrink-0 mt-0.5" />
            <div class="text-xs text-blue-900 dark:text-blue-200 leading-relaxed">
              <span class="font-semibold">Otomatis dari Jawaban Member (Default):</span>
              Jika <span class="font-semibold">Buka Partisipasi Member</span> aktif dan segmen di bawah dibiarkan kosong, grafik hasil survei di website dan laporan PDF akan dihitung otomatis secara langsung dari jawaban member. Isi segmen di bawah ini hanya bila Anda ingin menetapkan data grafik riset secara manual.
            </div>
          </div>

          <!-- Tab Pilihan Mode / Template Grafik -->
          <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 pb-1 border-b border-border/60">
            <Tabs
              v-model="activeChartTemplateTab"
              :tabs="CHART_TEMPLATE_TABS"
              @update:model-value="onChartTemplateTabChange"
            />
            <Button
              v-if="chartSegments.length > 0"
              type="button"
              variant="ghost"
              size="sm"
              class="h-7 px-2.5 text-[11px] text-muted-foreground hover:text-red-600 self-start sm:self-auto"
              @click="resetChartToAuto"
            >
              <IconComponent name="Refresh" :size="13" class="mr-1" />
              Reset ke Otomatis
            </Button>
          </div>

          <div v-if="chartSegments.length === 0" class="p-6 text-center border-2 border-dashed border-border rounded-xl bg-muted/10 space-y-2.5">
            <p class="text-xs text-muted-foreground max-w-lg mx-auto">
              Mode Grafik Otomatis aktif — belum ada segmen manual yang ditambahkan. Klik tombol di bawah jika Anda ingin mengisi angka grafik secara manual.
            </p>
            <Button type="button" size="sm" class="text-xs h-8 bg-red-600 hover:bg-red-700 text-white font-semibold" @click="addChartSegment('items')">
              <IconComponent name="Plus" :size="14" class="mr-1" />
              Tambah Segmen Manual
            </Button>
          </div>

          <div
            v-for="(seg, segIdx) in chartSegments"
            :key="segIdx"
            class="rounded-xl border border-border bg-card shadow-xs overflow-hidden"
          >
            <div class="bg-muted/40 px-4 py-3 border-b border-border/70 flex flex-col md:flex-row md:items-end justify-between gap-3">
              <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 flex-1">
                <div class="space-y-1">
                  <div class="flex items-center gap-2">
                    <span class="inline-flex items-center justify-center rounded px-1.5 py-0.5 text-[10px] font-bold bg-red-600 text-white">
                      Segmen #{{ segIdx + 1 }}
                    </span>
                    <Label class="text-[11px] font-semibold">Nama Segmen / Tab Grafik</Label>
                  </div>
                  <Input
                    v-model="seg.label"
                    @input="syncSegmentKey(seg)"
                    placeholder="Contoh: Keseluruhan / Berdasarkan Usia"
                    class="h-9 text-xs bg-background"
                  />
                </div>
                <div class="space-y-1">
                  <Label class="text-[11px] font-semibold">Bentuk Data Segmen</Label>
                  <Select v-model="seg.mode">
                    <SelectTrigger class="h-9 text-xs bg-background">
                      <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                      <SelectItem value="items" class="text-xs cursor-pointer">
                        Daftar Tunggal (contoh: Puas vs Tidak Puas)
                      </SelectItem>
                      <SelectItem value="groups" class="text-xs cursor-pointer">
                        Per Kelompok / Sub-Segmen (contoh: Gen Z, Milenial)
                      </SelectItem>
                    </SelectContent>
                  </Select>
                </div>
              </div>

              <Button
                type="button"
                variant="outline"
                size="sm"
                class="h-9 px-3 text-xs text-red-600 border-red-200 dark:border-red-900/60 hover:bg-red-500/10 hover:text-red-700 shrink-0"
                @click="removeChartSegment(segIdx)"
              >
                <IconComponent name="Trash" :size="14" class="mr-1.5" />
                Hapus Segmen
              </Button>
            </div>

            <div class="p-4">
              <!-- Mode Daftar Tunggal -->
              <div v-if="seg.mode === 'items'" class="space-y-2.5">
                <div class="hidden sm:grid grid-cols-12 gap-3 px-1 text-[11px] font-semibold text-muted-foreground">
                  <div class="col-span-8">Label Pilihan</div>
                  <div class="col-span-3">Persentase (%)</div>
                  <div class="col-span-1 text-right">Hapus</div>
                </div>

                <div
                  v-for="(item, iIdx) in seg.items"
                  :key="iIdx"
                  class="grid grid-cols-12 gap-3 items-center"
                >
                  <div class="col-span-12 sm:col-span-8">
                    <Input
                      v-model="item.label"
                      placeholder="Label pilihan (mis. Puas / Setuju)"
                      class="h-9 text-xs"
                    />
                  </div>
                  <div class="col-span-9 sm:col-span-3 flex items-center gap-1.5">
                    <Input
                      v-model.number="item.value"
                      type="number"
                      step="0.1"
                      min="0"
                      max="100"
                      placeholder="0"
                      class="h-9 text-xs text-right"
                    />
                    <span class="text-xs font-semibold text-muted-foreground shrink-0">%</span>
                  </div>
                  <div class="col-span-3 sm:col-span-1 text-right">
                    <Button
                      type="button"
                      variant="ghost"
                      size="sm"
                      class="h-9 w-9 p-0 text-muted-foreground hover:text-red-600"
                      :disabled="seg.items.length <= 1"
                      @click="removeSegmentItem(seg, iIdx)"
                    >
                      <IconComponent name="X" :size="14" />
                    </Button>
                  </div>
                </div>

                <div class="pt-1">
                  <Button
                    type="button"
                    size="sm"
                    class="h-8 px-3 text-xs font-semibold bg-red-600 hover:bg-red-700 text-white"
                    @click="addSegmentItem(seg)"
                  >
                    <IconComponent name="Plus" :size="13" class="mr-1" />
                    Tambah Baris Data
                  </Button>
                </div>
              </div>

              <!-- Mode Multi-Grup -->
              <div v-else class="space-y-3">
                <div
                  v-for="(grp, gIdx) in seg.groups"
                  :key="gIdx"
                  class="rounded-lg border border-border bg-muted/20 p-3.5 space-y-2.5"
                >
                  <div class="flex items-center justify-between gap-2 pb-2 border-b border-border/60">
                    <div class="flex items-center gap-2 flex-1">
                      <span class="text-[11px] font-bold text-muted-foreground shrink-0">Kelompok #{{ gIdx + 1 }}</span>
                      <Input
                        v-model="grp.name"
                        placeholder="Nama kelompok (contoh: Gen Z 17-27 thn)"
                        class="h-8 text-xs font-semibold flex-1 bg-background"
                      />
                    </div>
                    <Button
                      type="button"
                      variant="ghost"
                      size="sm"
                      class="h-8 px-2.5 text-xs text-red-600 hover:bg-red-500/10 shrink-0"
                      :disabled="seg.groups.length <= 1"
                      @click="removeSegmentGroup(seg, gIdx)"
                    >
                      <IconComponent name="Trash" :size="13" class="mr-1" />
                      Hapus Kelompok
                    </Button>
                  </div>

                  <div class="hidden sm:grid grid-cols-12 gap-3 px-1 text-[11px] font-semibold text-muted-foreground">
                    <div class="col-span-8">Label Pilihan</div>
                    <div class="col-span-3">Persentase (%)</div>
                    <div class="col-span-1 text-right">Hapus</div>
                  </div>

                  <div
                    v-for="(item, iIdx) in grp.items"
                    :key="iIdx"
                    class="grid grid-cols-12 gap-3 items-center"
                  >
                    <div class="col-span-12 sm:col-span-8">
                      <Input v-model="item.label" placeholder="Label (mis. Puas)" class="h-8 text-xs bg-background" />
                    </div>
                    <div class="col-span-9 sm:col-span-3 flex items-center gap-1.5">
                      <Input
                        v-model.number="item.value"
                        type="number"
                        step="0.1"
                        min="0"
                        max="100"
                        placeholder="0"
                        class="h-8 text-xs text-right bg-background"
                      />
                      <span class="text-xs font-semibold text-muted-foreground shrink-0">%</span>
                    </div>
                    <div class="col-span-3 sm:col-span-1 text-right">
                      <Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        class="h-8 w-8 p-0 text-muted-foreground hover:text-red-600"
                        :disabled="grp.items.length <= 1"
                        @click="removeGroupItem(grp, iIdx)"
                      >
                        <IconComponent name="X" :size="14" />
                      </Button>
                    </div>
                  </div>

                  <Button
                    type="button"
                    size="sm"
                    class="h-7 px-3 text-[11px] font-semibold bg-red-600 hover:bg-red-700 text-white"
                    @click="addGroupItem(grp)"
                  >
                    <IconComponent name="Plus" :size="12" class="mr-1" />
                    Tambah Baris Nilai
                  </Button>
                </div>

                <Button
                  type="button"
                  variant="outline"
                  size="sm"
                  class="h-8 text-xs font-semibold"
                  @click="addSegmentGroup(seg)"
                >
                  <IconComponent name="Plus" :size="13" class="mr-1" />
                  Tambah Kelompok Baru
                </Button>
              </div>
            </div>
          </div>
        </CardContent>
      </Card>

      <!-- Section 5: Ringkasan & Analisis Pakar -->
      <Card>
        <CardHeader class="pb-3">
          <CardTitle class="text-base flex items-center gap-2">
            <IconComponent name="FileText" :size="18" class="text-red-700" />
            Ringkasan & Analisis Pakar ISF
          </CardTitle>
          <CardDescription>
            Naskah analitis mendalam dari tim periset ISF mengenai signifikansi data survei.
          </CardDescription>
        </CardHeader>
        <CardContent class="space-y-4">
          <div>
            <Label for="summary" class="text-xs font-semibold">Ringkasan Eksekutif Temuan</Label>
            <textarea
              id="summary"
              v-model="form.summary"
              rows="3"
              class="mt-1 w-full rounded-md border border-input bg-background px-3 py-2 text-sm shadow-sm focus:outline-none focus:ring-1 focus:ring-ring"
              placeholder="Deskripsi ringkas gambaran umum temuan survei..."
            ></textarea>
          </div>

          <div>
            <Label for="expert_analysis" class="text-xs font-semibold">Analisis Pakar / Ulasan Peneliti ISF</Label>
            <textarea
              id="expert_analysis"
              v-model="form.expert_analysis"
              rows="6"
              class="mt-1 w-full rounded-md border border-input bg-background px-3 py-2 text-sm shadow-sm focus:outline-none focus:ring-1 focus:ring-ring"
              placeholder="Ulasan kritis, implikasi strategis kebijakan, dan dinamika opini masyarakat..."
            ></textarea>
          </div>
        </CardContent>
      </Card>

      <!-- Section: Kuisioner Partisipatif Dinamis (Member & Publik) -->
      <Card>
        <CardHeader class="pb-3 border-b border-border">
          <div class="flex flex-col md:flex-row md:items-center justify-between gap-3">
            <div>
              <CardTitle class="text-base flex items-center gap-2">
                <IconComponent name="HelpCircle" :size="18" class="text-red-700" />
                Kuisioner Partisipatif Dinamis (Survei Pengunjung & Member)
              </CardTitle>
              <CardDescription>
                Konfigurasikan kuisioner survei interaktif yang dapat diisi oleh pembaca atau member di Landing Page & Portal Anggota.
              </CardDescription>
            </div>
            <div class="flex items-center gap-2">
              <Button
                type="button"
                variant="outline"
                size="sm"
                class="text-xs border-dashed text-red-700 hover:bg-red-50 dark:hover:bg-red-950/20"
                @click="loadSampleQuestions"
              >
                <IconComponent name="Sparkles" :size="14" class="mr-1.5 text-red-600" />
                Muat Contoh Kuisioner ISF
              </Button>
            </div>
          </div>
        </CardHeader>
        <CardContent class="space-y-5 pt-4">
          <!-- Toggle Active & Estimasi Waktu -->
          <div class="p-4 rounded-lg bg-muted/40 border border-border/80 space-y-4">
            <div class="flex items-start gap-3">
              <input
                id="is_member_active"
                v-model="form.is_member_active"
                type="checkbox"
                class="mt-1 h-4 w-4 rounded border-gray-300 text-red-700 focus:ring-red-600"
              />
              <div class="flex-1">
                <Label for="is_member_active" class="text-sm font-semibold cursor-pointer select-none">
                  Aktifkan Formulir Pengisian untuk Member & Pembaca
                </Label>
                <p class="text-xs text-muted-foreground mt-0.5">
                  Jika dicentang, survei ini akan memunculkan tab/halaman pengisian interaktif di Landing Page (/survei/{slug}) dan katalog survei member.
                </p>
              </div>
            </div>

            <div v-if="form.is_member_active" class="grid grid-cols-1 md:grid-cols-3 gap-4 pt-2 border-t border-border/60">
              <div>
                <Label for="estimated_minutes" class="text-xs font-semibold">Estimasi Waktu Pengisian (Menit)</Label>
                <Input
                  id="estimated_minutes"
                  v-model.number="form.estimated_minutes"
                  type="number"
                  min="1"
                  max="60"
                  class="mt-1"
                  placeholder="5"
                />
              </div>
              <div class="md:col-span-2">
                <Label for="editorial_intro" class="text-xs font-semibold">Paragraf Konteks Editorial (Intro)</Label>
                <textarea
                  id="editorial_intro"
                  v-model="form.editorial_intro"
                  rows="2"
                  class="mt-1 w-full rounded-md border border-input bg-background px-3 py-1.5 text-xs shadow-sm focus:outline-none focus:ring-1 focus:ring-ring"
                  placeholder="Contoh: Berdasarkan survei ISF sebelumnya, 60% publik... Bagaimana pandangan Anda?"
                ></textarea>
                <p class="text-[11px] text-muted-foreground mt-0.5">
                  Konteks objektif dari dewan redaksi sebelum responden menjawab kuisioner.
                </p>
              </div>
            </div>
          </div>

          <!-- Question Builder List -->
          <div v-if="form.is_member_active" class="space-y-4">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
              <h4 class="text-xs font-bold uppercase tracking-wider text-muted-foreground">
                Daftar Pertanyaan ({{ form.questions?.length || 0 }})
              </h4>
              <div class="flex flex-wrap items-center gap-2">
                <Button
                  type="button"
                  size="sm"
                  class="h-8 px-3 text-xs font-semibold bg-red-600 hover:bg-red-700 text-white shadow-xs"
                  @click="addQuestion('scale')"
                >
                  <IconComponent name="Plus" :size="13" class="mr-1" />
                  Skala Linier (1-10)
                </Button>
                <Button
                  type="button"
                  size="sm"
                  class="h-8 px-3 text-xs font-semibold bg-slate-800 hover:bg-slate-900 dark:bg-slate-700 dark:hover:bg-slate-600 text-white shadow-xs"
                  @click="addQuestion('radio')"
                >
                  <IconComponent name="Plus" :size="13" class="mr-1" />
                  Pilihan Ganda
                </Button>
                <Button
                  type="button"
                  size="sm"
                  class="h-8 px-3 text-xs font-semibold bg-slate-800 hover:bg-slate-900 dark:bg-slate-700 dark:hover:bg-slate-600 text-white shadow-xs"
                  @click="addQuestion('checkbox')"
                >
                  <IconComponent name="Plus" :size="13" class="mr-1" />
                  Ceklis (Multi)
                </Button>
                <Button
                  type="button"
                  size="sm"
                  class="h-8 px-3 text-xs font-semibold bg-slate-800 hover:bg-slate-900 dark:bg-slate-700 dark:hover:bg-slate-600 text-white shadow-xs"
                  @click="addQuestion('text')"
                >
                  <IconComponent name="Plus" :size="13" class="mr-1" />
                  Isian Singkat
                </Button>
              </div>
            </div>

            <div v-if="!form.questions || form.questions.length === 0" class="p-8 text-center border-2 border-dashed border-border rounded-lg">
              <IconComponent name="HelpCircle" :size="32" class="mx-auto text-muted-foreground mb-2" />
              <p class="text-sm font-medium text-foreground">Belum ada pertanyaan pada survei ini</p>
              <p class="text-xs text-muted-foreground mt-1 max-w-sm mx-auto">
                Tambahkan pertanyaan baru di atas atau klik tombol "Muat Contoh Kuisioner ISF" untuk memulai dari template standar redaksi.
              </p>
            </div>

            <div v-else class="space-y-3">
              <div
                v-for="(q, qIndex) in form.questions"
                :id="`survey-question-${qIndex}`"
                :key="q.id || qIndex"
                class="p-4 rounded-lg border border-border bg-card shadow-sm space-y-3"
              >
                <!-- Question Top Bar -->
                <div class="flex items-center justify-between gap-2 pb-2 border-b border-border/60">
                  <div class="flex flex-wrap items-center gap-2">
                    <span class="inline-flex items-center justify-center w-6 h-6 rounded-full bg-red-700 text-white text-xs font-bold shrink-0">
                      {{ qIndex + 1 }}
                    </span>
                    <div class="w-56">
                      <Select v-model="q.type">
                        <SelectTrigger class="h-8 text-xs font-semibold">
                          <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                          <SelectItem value="scale" class="text-xs cursor-pointer">
                            Skala Linier (1-10)
                          </SelectItem>
                          <SelectItem value="radio" class="text-xs cursor-pointer">
                            Pilihan Ganda (Satu Pilihan)
                          </SelectItem>
                          <SelectItem value="checkbox" class="text-xs cursor-pointer">
                            Ceklis (Banyak Pilihan)
                          </SelectItem>
                          <SelectItem value="text" class="text-xs cursor-pointer">
                            Jawaban Singkat / Esai
                          </SelectItem>
                        </SelectContent>
                      </Select>
                    </div>
                    <label class="flex items-center gap-1 text-xs text-muted-foreground cursor-pointer select-none">
                      <input
                        type="checkbox"
                        v-model="q.required"
                        class="h-3.5 w-3.5 rounded border-gray-300 text-red-700"
                      />
                      Wajib diisi
                    </label>
                  </div>

                  <div class="flex items-center gap-1">
                    <Button
                      type="button"
                      variant="ghost"
                      size="sm"
                      class="h-7 w-7 p-0"
                      :disabled="qIndex === 0"
                      @click="moveQuestion(qIndex, -1)"
                      title="Geser ke atas"
                    >
                      <IconComponent name="ChevronUp" :size="14" />
                    </Button>
                    <Button
                      type="button"
                      variant="ghost"
                      size="sm"
                      class="h-7 w-7 p-0"
                      :disabled="qIndex === form.questions.length - 1"
                      @click="moveQuestion(qIndex, 1)"
                      title="Geser ke bawah"
                    >
                      <IconComponent name="ChevronDown" :size="14" />
                    </Button>
                    <Button
                      type="button"
                      variant="ghost"
                      size="sm"
                      class="h-7 w-7 p-0 text-red-600 hover:text-red-700 hover:bg-red-50 dark:hover:bg-red-950/20"
                      @click="removeQuestion(qIndex)"
                      title="Hapus pertanyaan"
                    >
                      <IconComponent name="Trash" :size="14" />
                    </Button>
                  </div>
                </div>

                <!-- Question Text & Intro -->
                <div class="space-y-2">
                  <div>
                    <Label class="text-[11px] font-semibold">Teks Pertanyaan <span class="text-red-500">*</span></Label>
                    <Input
                      v-model="q.text"
                      placeholder="e.g. Seberapa setuju Anda dengan arah kebijakan hilirisasi saat ini?"
                      class="mt-0.5 text-xs"
                      required
                    />
                  </div>
                  <div>
                    <Label class="text-[11px] font-semibold text-muted-foreground">Catatan / Petunjuk Konteks (Opsional)</Label>
                    <Input
                      v-model="q.intro"
                      placeholder="e.g. Nilai 1 berarti Sangat Tidak Setuju, 10 berarti Sangat Setuju"
                      class="mt-0.5 text-xs"
                    />
                  </div>
                </div>

                <!-- Question Config based on Type -->
                <!-- Type: Scale (1-10) -->
                <div v-if="q.type === 'scale'" class="grid grid-cols-1 md:grid-cols-2 gap-3 pt-2 bg-muted/20 p-2.5 rounded border border-border/40">
                  <div>
                    <Label class="text-[11px] font-medium text-muted-foreground">Label Nilai Minimum (Skala 1)</Label>
                    <Input
                      v-model="q.min_label"
                      placeholder="Sangat Tidak Setuju"
                      class="mt-0.5 text-xs h-8"
                    />
                  </div>
                  <div>
                    <Label class="text-[11px] font-medium text-muted-foreground">Label Nilai Maksimum (Skala 10)</Label>
                    <Input
                      v-model="q.max_label"
                      placeholder="Sangat Setuju"
                      class="mt-0.5 text-xs h-8"
                    />
                  </div>
                </div>

                <!-- Type: Radio or Checkbox Options -->
                <div v-else-if="q.type === 'radio' || q.type === 'checkbox'" class="space-y-2 pt-2 bg-muted/20 p-2.5 rounded border border-border/40">
                  <div class="flex items-center justify-between">
                    <Label class="text-[11px] font-semibold">Daftar Pilihan Jawaban</Label>
                    <Button
                      type="button"
                      size="sm"
                      class="h-7 px-2.5 text-[11px] font-semibold bg-red-600 hover:bg-red-700 text-white"
                      @click="addOption(q)"
                    >
                      + Tambah Pilihan
                    </Button>
                  </div>

                  <div class="space-y-1.5">
                    <div
                      v-for="(opt, optIdx) in q.options"
                      :key="optIdx"
                      class="flex items-center gap-2"
                    >
                      <span class="text-xs text-muted-foreground font-mono w-4">{{ optIdx + 1 }}.</span>
                      <Input
                        v-model="q.options[optIdx]"
                        placeholder="Ketik teks opsi jawaban..."
                        class="h-8 text-xs flex-1"
                      />
                      <Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        class="h-8 w-8 p-0 text-muted-foreground hover:text-red-600"
                        :disabled="q.options.length <= 1"
                        @click="removeOption(q, optIdx)"
                      >
                        <IconComponent name="X" :size="14" />
                      </Button>
                    </div>
                  </div>
                </div>
              </div>
            </div>
          </div>
        </CardContent>
      </Card>
    </form>
  </div>
</template>

