<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import { Head } from '@inertiajs/vue3'
import CmsLayout from '@/Layouts/CmsLayout.vue'
import { cmsResources } from '@/api/services/isfCmsService'
import { useCmsForm } from '@/Composables/useCmsForm'
import { tokohFocalPosition } from '@/Utils/tokohFocal'
import LoadingIndicator from '@/Pages/Cms/components/shared/LoadingIndicator.vue'
import ErrorMessage from '@/Pages/Cms/components/shared/ErrorMessage.vue'
import CmsFormHeader from '@/Pages/Cms/components/shared/CmsFormHeader.vue'
import ImageUploadTab from '@/Components/Cms/ImageUploadTab.vue'
import StatusSelectWithBadge from '@/Components/Cms/StatusSelectWithBadge.vue'
import ArticleMultiSelect from '@/Components/Cms/ArticleMultiSelect.vue'
import TokohMultiSelect from '@/Components/Cms/TokohMultiSelect.vue'
import IsfInsightSlider from '@/Components/Isf/IsfInsightSlider.vue'
import CmsActionButton from '@/Components/Cms/CmsActionButton.vue'
import IconComponent from '@/Components/IconComponent/IconComponent.vue'
import {
  Input,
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
} from '@/Components/UI'

defineOptions({ layout: CmsLayout })

const props = defineProps({
  id: { type: Number, default: null }
})

const isEdit = computed(() => Boolean(props.id))

const ASPEK_OPTIONS = [
  'Komunikasi Pemerintah',
  'Kinerja',
  'Program Strategis',
  'Pelayanan Publik',
  'Capaian',
]

const { form, err, loading, loadError, saving, save, load } = useCmsForm({
  resource: cmsResources.dataGrafik,
  id: props.id,
  indexHref: '/cms/data-grafik',
  defaults: {
    title: '',
    aspek_evaluasi: '',
    description: '',
    source_type: 'internal',
    article_id: null,
    article: null,
    sosok_ids: [],
    author_name: '',
    author_role: '',
    author_avatar: '',
    unit: '%',
    is_share_mode: true,
    overall_verdict: '',
    verdict_mode: 'auto',
    verdict_basis: '',
    is_sample: false,
    order: 1,
    data: [
      { label: 'Kategori A', value: 35, role_label: '', sosok_id: null, row_verdict: '', row_note: '' },
      { label: 'Kategori B', value: 25, role_label: '', sosok_id: null, row_verdict: '', row_note: '' },
      { label: 'Kategori C', value: 40, role_label: '', sosok_id: null, row_verdict: '', row_note: '' }
    ],
    source_url: '',
    status: 'draf'
  }
})

const selectedArticles = ref([])
const selectedSosoks = ref([])
const tokohCatalog = ref([])

const aspekSelectValue = computed({
  get: () => form.aspek_evaluasi || '__none__',
  set: (v) => {
    form.aspek_evaluasi = v === '__none__' ? '' : v
  },
})

function normalizeFlatRow(row = {}) {
  const fallbackVal = Array.isArray(row.items) && row.items[0] ? Number(row.items[0].value) || 0 : 0
  return {
    label: row.label || '',
    value: row.value ?? fallbackVal,
    role_label: row.role_label || '',
    sosok_id: row.sosok_id ? Number(row.sosok_id) : null,
    row_verdict: row.row_verdict || '',
    row_note: row.row_note || '',
  }
}

function removeFlatRow(idx) {
  if (!Array.isArray(form.data) || form.data.length <= 1) return
  form.data.splice(idx, 1)
}

const isPercentUnit = computed(() => {
  const u = String(form.unit || '').trim().toLowerCase()
  return u === '%' || u === 'persen' || u === 'percent'
})

// Sinkronisasi awal relasi artikel, sosoks, dan data baris saat data dimuat
watch(
  () => loading.value,
  (isLoading) => {
    if (!isLoading) {
      if (Array.isArray(form.data)) {
        form.data = form.data.map(normalizeFlatRow)
      }
      if (!form.source_type) {
        form.source_type = form.source_url ? 'eksternal' : 'internal'
      }
      if (form.is_share_mode === undefined || form.is_share_mode === null) {
        form.is_share_mode = isPercentUnit.value
      }
      if (!form.verdict_mode) {
        form.verdict_mode = 'auto'
      }
      if (Array.isArray(form.sosoks) && (!Array.isArray(form.sosok_ids) || form.sosok_ids.length === 0)) {
        form.sosok_ids = form.sosoks.map((s) => Number(s.id)).filter((id) => Number.isFinite(id) && id > 0)
        selectedSosoks.value = form.sosoks
      } else if (!Array.isArray(form.sosok_ids)) {
        form.sosok_ids = []
      }
      if (form.article_id && form.article) {
        const cat = form.article.category || 'kebijakan'
        selectedArticles.value = [{
          id: Number(form.article.id || form.article_id),
          title: form.article.title || `Artikel #${form.article_id}`,
          to: `/artikel/${cat}/${form.article.slug || form.article_id}`,
          publishedAt: form.article.published_at ? String(form.article.published_at).slice(0, 10) : '',
        }]
      } else if (form.article_id) {
        selectedArticles.value = [{
          id: Number(form.article_id),
          title: `Artikel #${form.article_id}`,
          to: `/artikel/${form.article_id}`,
        }]
      } else {
        selectedArticles.value = []
      }
    }
  }
)

function onArticleSelectionChange(list) {
  selectedArticles.value = Array.isArray(list) ? list.slice(0, 1) : []
  const picked = selectedArticles.value[0] || null
  form.article_id = picked?.id ? Number(picked.id) : null
  if (picked) {
    form.source_type = 'internal'
  }
}

function switchSourceTab(tab) {
  form.source_type = tab
  if (tab === 'internal') {
    form.source_url = ''
  } else {
    form.article_id = null
    selectedArticles.value = []
  }
}

function sosokInitials(name) {
  const parts = String(name || 'IS').trim().split(/\s+/).filter(Boolean)
  if (parts.length >= 2) return (parts[0][0] + parts[1][0]).toUpperCase()
  return String(name || 'IS').trim().slice(0, 2).toUpperCase() || 'IS'
}

const tokohMapById = computed(() => {
  const map = new Map()
  for (const s of [...(tokohCatalog.value || []), ...(selectedSosoks.value || []), ...(form.sosoks || [])]) {
    const id = Number(s?.id)
    if (Number.isFinite(id) && id > 0) {
      map.set(id, s)
    }
  }
  return map
})

function formatPreviewSosok(s) {
  if (!s) return null
  return {
    id: Number(s.id),
    name: s.name || `Sosok #${s.id}`,
    slug: s.slug || '',
    position: s.position || '',
    photoUrl: s.photo_url || s.photoUrl || null,
    focalPosition: tokohFocalPosition(s),
    initials: sosokInitials(s.name),
    to: s.slug ? `/sosok/${s.slug}` : '',
  }
}

const previewInsight = computed(() => {
  const pickedArticle = selectedArticles.value[0] || form.article || null
  const isInternal = form.source_type !== 'eksternal'
  const cleanData = (Array.isArray(form.data) ? form.data : [])
    .filter((row) => String(row?.label || '').trim() !== '')
    .map((row) => {
      const sosokObj = row.sosok_id ? tokohMapById.value.get(Number(row.sosok_id)) : null
      return {
        label: String(row.label).trim(),
        role_label: String(row.role_label || '').trim(),
        row_verdict: String(row.row_verdict || '').trim(),
        row_note: String(row.row_note || '').trim(),
        sosok: formatPreviewSosok(sosokObj),
        value: Number(row.value) || 0,
      }
    })

  const authorName = String(form.author_name || '').trim() || form.article?.author_name || ''
  const authorRole = String(form.author_role || '').trim() || form.article?.author_role || 'Analis ISF'
  const authorAvatar = String(form.author_avatar || '').trim() || form.article?.author_avatar || ''

  let sourceHost = ''
  if (!isInternal && form.source_url) {
    try {
      sourceHost = new URL(form.source_url).hostname.replace(/^www\./i, '')
    } catch {
      sourceHost = form.source_url
    }
  }

  const previewSosoks = (selectedSosoks.value || []).map(formatPreviewSosok).filter(Boolean)

  return {
    id: props.id ? String(props.id) : 'preview',
    title: form.title || 'Judul Grafik ISF Insight Anda',
    aspekEvaluasi: form.aspek_evaluasi || '',
    description: form.description || 'Ringkasan konteks metodologi atau temuan utama akan tampil di sini.',
    sourceType: isInternal ? 'internal' : 'eksternal',
    readMoreUrl: pickedArticle?.to || '',
    sosoks: previewSosoks,
    author: authorName
      ? { name: authorName, role: authorRole, avatar: authorAvatar }
      : { name: 'Tim Riset ISF', role: authorRole, avatar: authorAvatar },
    unit: form.unit || '%',
    isShareMode: Boolean(form.is_share_mode),
    data: cleanData.length ? cleanData : [{ label: 'Contoh Kategori', value: 45 }],
    sourceTitle: isInternal
      ? (pickedArticle?.title || 'Sintesis Riset Internal ISF')
      : (sourceHost || 'Rujukan Data Eksternal'),
    sourceUrl: !isInternal ? (form.source_url || '') : '',
  }
})

onMounted(async () => {
  try {
    const res = await cmsResources.dataGrafik.tokohOptions({ per_page: 100 })
    tokohCatalog.value = Array.isArray(res?.data) ? res.data : []
  } catch {
    tokohCatalog.value = []
  }

  if (!isEdit.value) {
    try {
      const res = await cmsResources.dataGrafik.list({ per_page: 100 })
      const list = res?.data || []
      const maxOrder = list.reduce((max, it) => Math.max(max, Number(it.order) || 0), 0)
      form.order = Math.max(1, maxOrder + 1)
    } catch {
      form.order = 1
    }
  }
})
</script>

<template>
  <Head :title="(isEdit ? 'Edit ISF Insight' : 'Tambah ISF Insight') + ' — Indonesia Strategy Forum'" />

  <div class="p-4 sm:p-6 space-y-6 w-full">
    <CmsFormHeader
      back-href="/cms/data-grafik"
      :title="isEdit ? 'Edit ISF Insight & Data Grafik' : 'Tambah ISF Insight Baru'"
      subtitle="Kelola judul insight, aspek evaluasi, tautan sumber data, tokoh terkait, dan seri data grafik."
      save-label="Simpan Insight"
      :saving="saving"
      @save="save"
    />

    <LoadingIndicator v-if="loading" text="Memuat grafik..." />
    <ErrorMessage v-else-if="loadError" :message="loadError" @retry="load" />

    <form v-else @submit.prevent="save" class="grid grid-cols-1 xl:grid-cols-12 gap-6 items-start">
      <!-- Kiri: Section #1, Multi-Sosok, Section #2 -->
      <div class="xl:col-span-7 space-y-6 min-w-0">
        <!-- Section 1: Informasi Utama -->
        <Card class="border border-border/90 dark:border-neutral-700/90 shadow-xs">
          <CardHeader class="pb-3">
            <CardTitle class="text-base font-semibold text-foreground">1. Informasi Utama &amp; Pengaturan Data</CardTitle>
            <CardDescription class="text-xs text-muted-foreground dark:text-neutral-300">
              Tetapkan informasi utama, aspek evaluasi, sumber data, dan atribusi analis.
            </CardDescription>
          </CardHeader>
          <CardContent class="space-y-4">
            <div class="space-y-1.5">
              <Label for="title" class="text-xs font-medium text-foreground">Judul Grafik <span class="text-red-500">*</span></Label>
              <Input
                id="title"
                v-model="form.title"
                placeholder="e.g. Kesiapan Koordinasi & Eksekusi Program Strategis Lintas Lembaga"
                class="h-9 text-sm bg-background border-input dark:border-neutral-700 placeholder:text-muted-foreground/80 dark:placeholder:text-neutral-400"
              />
              <p v-if="err('title')" class="text-xs text-red-500 dark:text-red-400 font-medium">{{ err('title') }}</p>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
              <!-- Aspek / Dimensi Evaluasi -->
              <div class="space-y-1.5">
                <Label for="aspek_evaluasi" class="text-xs font-medium text-foreground">Aspek / Dimensi Evaluasi</Label>
                <Select v-model="aspekSelectValue">
                  <SelectTrigger id="aspek_evaluasi" class="h-9 text-xs font-medium bg-background border-input dark:border-neutral-700">
                    <SelectValue placeholder="Pilih Aspek Evaluasi..." />
                  </SelectTrigger>
                  <SelectContent>
                    <SelectItem value="__none__" class="text-xs text-muted-foreground cursor-pointer">
                      — Tanpa Aspek Evaluasi —
                    </SelectItem>
                    <SelectItem
                      v-for="asp in ASPEK_OPTIONS"
                      :key="asp"
                      :value="asp"
                      class="text-xs font-medium cursor-pointer"
                    >
                      {{ asp }}
                    </SelectItem>
                  </SelectContent>
                </Select>
                <p v-if="err('aspek_evaluasi')" class="text-xs text-red-500 dark:text-red-400 font-medium">{{ err('aspek_evaluasi') }}</p>
              </div>

              <StatusSelectWithBadge
                id="status-grafik"
                v-model="form.status"
                label="Status"
                :required="true"
              />
            </div>

            <!-- Flag Data Uji / Sample -->
            <div class="space-y-1.5">
              <label class="flex items-start gap-2.5 p-2.5 rounded-md border border-border bg-muted/30 cursor-pointer select-none">
                <input
                  v-model="form.is_sample"
                  type="checkbox"
                  data-testid="insight-is-sample-checkbox"
                  class="mt-0.5 h-4 w-4 rounded border-input text-primary focus:ring-ring"
                />
                <div class="text-[11px] leading-snug">
                  <span class="font-semibold text-foreground block">Tandai sebagai Data Sampel (is_sample)</span>
                  <span class="text-muted-foreground">Draf ilustratif; otomatis terisolasi dan tidak tampil di Beranda maupun arsip /insight publik.</span>
                </div>
              </label>
            </div>

            <div class="space-y-1.5">
              <Label for="description" class="text-xs font-medium text-foreground">Keterangan / Konteks Data</Label>
              <textarea
                id="description"
                v-model="form.description"
                rows="2"
                placeholder="Penjelasan latar belakang metodologi survei atau sintesis diskusi ahli..."
                class="w-full rounded-md border border-input dark:border-neutral-700 bg-background p-2.5 text-xs text-foreground placeholder:text-muted-foreground/80 dark:placeholder:text-neutral-400 focus:outline-none focus:ring-1 focus:ring-ring"
              />
              <p v-if="err('description')" class="text-xs text-red-500 dark:text-red-400 font-medium">{{ err('description') }}</p>
            </div>

            <!-- 2 Tab Sumber Data -->
            <div class="space-y-3 pt-2 border-t border-border/70 dark:border-neutral-700/70">
              <Label class="text-xs font-medium text-foreground">Jenis &amp; Tautan Sumber Data</Label>
              <div class="inline-flex border-b border-border dark:border-neutral-700 w-full gap-4" role="tablist">
                <button
                  type="button"
                  role="tab"
                  :aria-selected="form.source_type === 'internal'"
                  @click="switchSourceTab('internal')"
                  :class="[
                    'pb-2 text-xs font-semibold border-b-2 transition-colors cursor-pointer',
                    form.source_type === 'internal'
                      ? 'border-red-600 text-red-600 dark:text-red-400'
                      : 'border-transparent text-muted-foreground dark:text-neutral-400 hover:text-foreground'
                  ]"
                >
                  Internal ISF (Artikel / Podcast Rujukan)
                </button>
                <button
                  type="button"
                  role="tab"
                  :aria-selected="form.source_type === 'eksternal'"
                  @click="switchSourceTab('eksternal')"
                  :class="[
                    'pb-2 text-xs font-semibold border-b-2 transition-colors cursor-pointer',
                    form.source_type === 'eksternal'
                      ? 'border-red-600 text-red-600 dark:text-red-400'
                      : 'border-transparent text-muted-foreground dark:text-neutral-400 hover:text-foreground'
                  ]"
                >
                  Eksternal (URL Sumber Data)
                </button>
              </div>

              <!-- Tab 1: Dropdown Artikel Internal -->
              <div v-if="form.source_type === 'internal'" class="space-y-2 pt-1">
                <ArticleMultiSelect
                  :model-value="selectedArticles"
                  :max-selected="1"
                  placeholder="Cari judul artikel atau podcast ISF untuk ditautkan (opsional)..."
                  @update:model-value="onArticleSelectionChange"
                />
                <p v-if="err('article_id')" class="text-xs text-red-500 dark:text-red-400 font-medium">{{ err('article_id') }}</p>
              </div>

              <!-- Tab 2: URL Sumber Data Eksternal -->
              <div v-else class="space-y-1.5 pt-1">
                <Label for="source_url" class="text-xs font-medium text-foreground">URL Sumber Data (https://) <span class="text-red-500">*</span></Label>
                <Input
                  id="source_url"
                  v-model="form.source_url"
                  placeholder="https://bps.go.id/..."
                  class="h-9 text-xs font-mono bg-background border-input dark:border-neutral-700 placeholder:text-muted-foreground/80 dark:placeholder:text-neutral-400"
                />
                <p class="text-[11px] text-muted-foreground dark:text-neutral-300">
                  Wajib diawali <code>https://</code> atau <code>http://</code> untuk rujukan kutipan data eksternal.
                </p>
                <p v-if="err('source_url')" class="text-xs text-red-500 dark:text-red-400 font-medium">{{ err('source_url') }}</p>
              </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 pt-2 border-t border-border/70 dark:border-neutral-700/70">
              <div class="space-y-1.5">
                <Label for="author_name" class="text-xs font-medium text-foreground">Nama Analis / Narasumber</Label>
                <Input
                  id="author_name"
                  v-model="form.author_name"
                  placeholder="Kosongkan untuk mewarisi penulis artikel"
                  class="h-9 text-xs bg-background border-input dark:border-neutral-700 placeholder:text-muted-foreground/80 dark:placeholder:text-neutral-400"
                />
                <p v-if="err('author_name')" class="text-xs text-red-500 dark:text-red-400 font-medium">{{ err('author_name') }}</p>
              </div>
              <div class="space-y-1.5">
                <Label for="author_role" class="text-xs font-medium text-foreground">Jabatan / Role Analis</Label>
                <Input
                  id="author_role"
                  v-model="form.author_role"
                  placeholder="e.g. Analis Regulasi & Kebijakan"
                  class="h-9 text-xs bg-background border-input dark:border-neutral-700 placeholder:text-muted-foreground/80 dark:placeholder:text-neutral-400"
                />
                <p v-if="err('author_role')" class="text-xs text-red-500 dark:text-red-400 font-medium">{{ err('author_role') }}</p>
              </div>
            </div>

            <div class="space-y-1.5">
              <Label class="text-xs font-medium text-foreground">Foto Avatar Analis (Rasio 1:1, Opsional)</Label>
              <ImageUploadTab
                v-model="form.author_avatar"
                aspect-class="aspect-square"
                placeholder="https://..."
                hint="Rasio 1:1 (rounded-full), contoh 400×400 px, JPG/PNG/WebP maks. 3 MB. Bila kosong otomatis tampil inisial 2 huruf."
              />
            </div>
          </CardContent>
        </Card>

        <!-- Multi-Sosok Level Kartu (pivot insight_sosok) -->
        <Card class="border border-border/90 dark:border-neutral-700/90 shadow-xs">
          <CardHeader class="pb-3">
            <CardTitle class="text-base font-semibold text-foreground">Multi-Sosok Terkait (Level Kartu)</CardTitle>
            <CardDescription class="text-xs text-muted-foreground dark:text-neutral-300">
              Pilih beberapa tokoh dari master Direktori Sosok. Ditampilkan sebagai avatar stack 1:1 (maks. 3 avatar + indikator +N) di header kartu insight.
            </CardDescription>
          </CardHeader>
          <CardContent class="space-y-2">
            <TokohMultiSelect
              v-model="form.sosok_ids"
              options-resource="dataGrafik"
              placeholder="Cari tokoh / menteri / pejabat dari master Direktori Sosok..."
              @selection-change="selectedSosoks = $event"
            />
            <p v-if="err('sosok_ids')" class="text-xs text-red-500 dark:text-red-400 font-medium">{{ err('sosok_ids') }}</p>
          </CardContent>
        </Card>

        <!-- Section 2: Seri Data Grafik & Satuan Unit -->
        <div class="space-y-3">
          <Card class="border border-border/90 dark:border-neutral-700/90 shadow-xs">
            <CardHeader class="pb-3 flex flex-row items-center justify-between gap-2">
              <div>
                <CardTitle class="text-base font-semibold text-foreground">
                  2. Seri Data Grafik
                </CardTitle>
                <CardDescription class="text-xs text-muted-foreground dark:text-neutral-300">
                  Pilih satuan unit dan isi entitas/label serta nilainya (wajib). Tautan Sosok dan catatan detail bersifat opsional.
                </CardDescription>
              </div>
              <button
                type="button"
                @click="addFlatRow"
                class="px-3 py-1.5 rounded bg-red-600 text-white text-xs font-semibold hover:bg-red-700 shrink-0 inline-flex items-center gap-1 cursor-pointer"
              >
                <IconComponent name="Plus" :size="13" />
                <span>Tambah Baris</span>
              </button>
            </CardHeader>
            <CardContent class="space-y-3">
              <!-- Satuan Unit dipindah ke Seri Data Grafik -->
              <div class="rounded-lg border border-border bg-muted/20 p-3 space-y-2">
                <div class="space-y-1.5">
                  <Label for="unit" class="text-xs font-medium text-foreground">Satuan Unit <span class="text-red-500">*</span></Label>
                  <Select v-model="form.unit">
                    <SelectTrigger id="unit" class="h-9 text-xs font-medium bg-background border-input dark:border-neutral-700">
                      <SelectValue placeholder="Pilih Satuan..." />
                    </SelectTrigger>
                    <SelectContent>
                      <SelectItem value="%" class="text-xs font-medium cursor-pointer">% (Persen)</SelectItem>
                      <SelectItem value="responden" class="text-xs font-medium cursor-pointer">Responden</SelectItem>
                      <SelectItem value="triliun" class="text-xs font-medium cursor-pointer">Triliun (Rp)</SelectItem>
                      <SelectItem value="miliar" class="text-xs font-medium cursor-pointer">Miliar (Rp)</SelectItem>
                      <SelectItem value="juta" class="text-xs font-medium cursor-pointer">Juta</SelectItem>
                      <SelectItem value="ribu" class="text-xs font-medium cursor-pointer">Ribu</SelectItem>
                      <SelectItem value="unit" class="text-xs font-medium cursor-pointer">Unit</SelectItem>
                      <SelectItem value="perusahaan" class="text-xs font-medium cursor-pointer">Perusahaan</SelectItem>
                      <SelectItem value="orang" class="text-xs font-medium cursor-pointer">Orang</SelectItem>
                      <SelectItem value="bulan" class="text-xs font-medium cursor-pointer">Bulan</SelectItem>
                      <SelectItem value="tahun" class="text-xs font-medium cursor-pointer">Tahun</SelectItem>
                      <SelectItem value="hari" class="text-xs font-medium cursor-pointer">Hari</SelectItem>
                      <SelectItem value="indeks" class="text-xs font-medium cursor-pointer">Skala / Indeks</SelectItem>
                      <SelectItem value="poin" class="text-xs font-medium cursor-pointer">Poin / Konsensus</SelectItem>
                    </SelectContent>
                  </Select>
                  <label
                    v-if="isPercentUnit"
                    class="flex items-start gap-2 pt-1 text-[11px] text-muted-foreground dark:text-neutral-300 cursor-pointer select-none"
                  >
                    <input
                      v-model="form.is_share_mode"
                      type="checkbox"
                      class="mt-0.5 h-3.5 w-3.5 rounded border-input text-primary focus:ring-ring"
                    />
                    <span>
                      <strong>Mode Komposisi / Pangsa (cap 100%)</strong> — nonaktifkan bila metrik % non-komposisi boleh &gt; 100 (mis. pertumbuhan YoY).
                    </span>
                  </label>
                  <p v-if="err('unit')" class="text-xs text-red-500 dark:text-red-400 font-medium">{{ err('unit') }}</p>
                </div>
              </div>

              <div
                v-for="(row, rIdx) in form.data"
                :key="rIdx"
                class="rounded-lg border border-border p-3 space-y-3 bg-muted/20"
              >
                <div class="flex items-center justify-between gap-2">
                  <span class="text-xs font-bold text-foreground">Baris #{{ rIdx + 1 }}</span>
                  <CmsActionButton
                    v-if="(form.data || []).length > 1"
                    icon="Trash"
                    label="Hapus baris"
                    tone="danger"
                    @click="removeFlatRow(rIdx)"
                  />
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-12 gap-3">
                  <div class="sm:col-span-5 space-y-1">
                    <Label class="text-[11px] font-medium">Label Entitas / Kategori <span class="text-red-500">*</span></Label>
                    <Input
                      v-model="row.label"
                      placeholder="e.g. Pejabat A / Lembaga BGN"
                      class="h-8 text-xs"
                    />
                  </div>
                  <div class="sm:col-span-4 space-y-1">
                    <Label class="text-[11px] font-medium">Sublabel Peran (Opsional)</Label>
                    <Input
                      v-model="row.role_label"
                      placeholder="e.g. Kesiapan Teknis"
                      class="h-8 text-xs"
                    />
                  </div>
                  <div class="sm:col-span-3 space-y-1">
                    <Label class="text-[11px] font-medium">Nilai <span class="text-red-500">*</span></Label>
                    <Input
                      v-model.number="row.value"
                      type="number"
                      step="0.1"
                      min="0"
                      placeholder="82"
                      class="h-8 text-xs"
                    />
                  </div>
                </div>

                <div class="space-y-1">
                  <Label class="text-[11px] font-medium">Tautan Sosok Baris (Avatar 1:1, Opsional)</Label>
                  <select
                    :value="row.sosok_id || ''"
                    @change="row.sosok_id = $event.target.value ? Number($event.target.value) : null"
                    class="w-full h-8 rounded-md border border-input bg-background px-2 text-xs text-foreground focus:outline-none focus:ring-1 focus:ring-ring"
                  >
                    <option value="">— Tidak ditautkan ke tokoh —</option>
                    <option
                      v-for="t in tokohCatalog"
                      :key="t.id"
                      :value="t.id"
                    >
                      {{ t.name }}{{ t.position ? ` (${t.position})` : '' }}
                    </option>
                  </select>
                </div>

                <div class="space-y-1">
                  <Label class="text-[11px] font-medium">Catatan Baris (opsional — tampil di Detail Artikel)</Label>
                  <Input
                    v-model="row.row_note"
                    placeholder="1 kalimat konteks / alasan ringkas untuk baris ini (disembunyikan di Slider Beranda)..."
                    class="h-8 text-xs"
                  />
                </div>
              </div>
            </CardContent>
          </Card>

          <p v-if="err('data')" class="text-xs text-red-500 dark:text-red-400 font-medium px-1">{{ err('data') }}</p>
        </div>
      </div>

      <!-- Kanan: Live Interactive Preview -->
      <aside class="xl:col-span-5 xl:sticky xl:top-20 space-y-3">
        <Card class="border border-border/90 dark:border-neutral-700/90 shadow-xs">
          <CardHeader class="pb-3">
            <CardTitle class="text-sm font-semibold text-foreground">Pratinjau Kartu ISF Insight (Live)</CardTitle>
            <CardDescription class="text-xs text-muted-foreground dark:text-neutral-300">
              Cek panjang label kategori, angka bar, badge sumber, dan tampilan kartu sebelum menyimpan.
            </CardDescription>
          </CardHeader>
          <CardContent class="pt-0">
            <div class="isf-theme border border-neutral-200 dark:border-neutral-700 bg-white py-3 overflow-hidden shadow-xs">
              <IsfInsightSlider
                :insights="[previewInsight]"
                :hide-description="false"
                :hide-top-stat="true"
                :detailed="true"
                cell-pad="px-3 sm:px-4"
              />
            </div>
          </CardContent>
        </Card>
      </aside>
    </form>
  </div>
</template>
