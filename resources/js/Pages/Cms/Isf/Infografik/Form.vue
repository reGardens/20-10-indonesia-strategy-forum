<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import { Head } from '@inertiajs/vue3'
import axios from 'axios'
import { toBlob } from 'html-to-image'
import CmsLayout from '@/Layouts/CmsLayout.vue'
import { cmsResources, errorMessage } from '@/api/services/isfCmsService'
import { alertSuccess, alertError } from '@/Composables/useAlert'
import { useCmsForm } from '@/Composables/useCmsForm'
import { useSlugCheck } from '@/Composables/useSlugCheck'
import { generateSlug } from '@/Utils/slugify'
import LoadingIndicator from '@/Pages/Cms/components/shared/LoadingIndicator.vue'
import ErrorMessage from '@/Pages/Cms/components/shared/ErrorMessage.vue'
import CmsFormHeader from '@/Pages/Cms/components/shared/CmsFormHeader.vue'
import ImageUploadTab from '@/Components/Cms/ImageUploadTab.vue'
import StatusSelectWithBadge from '@/Components/Cms/StatusSelectWithBadge.vue'
import ArticleMultiSelect from '@/Components/Cms/ArticleMultiSelect.vue'
import TokohMultiSelect from '@/Components/Cms/TokohMultiSelect.vue'
import InfografikPosterMockup from '@/Components/Isf/InfografikPosterMockup.vue'
import IconComponent from '@/Components/IconComponent/IconComponent.vue'
import {
  Button,
  Input,
  Label,
  Card,
  CardHeader,
  CardTitle,
  CardDescription,
  CardContent,
  DatePicker,
  MultiSelect,
  RichTextEditor,
  Select,
  SelectTrigger,
  SelectValue,
  SelectContent,
  SelectItem
} from '@/Components/UI'

defineOptions({ layout: CmsLayout })

const props = defineProps({
  id: { type: Number, default: null }
})

const isEdit = computed(() => Boolean(props.id))

const STANDARD_INFOGRAFIK_CATEGORIES = [
  { value: 'politik', label: 'Politik' },
  { value: 'hukum', label: 'Hukum' },
  { value: 'kebijakan', label: 'Kebijakan Publik' },
  { value: 'opini', label: 'Opini Publik' },
]

const VISUAL_TYPES = [
  { value: '__NONE__', label: '-- Belum Ditentukan --' },
  { value: 'peta-regulasi', label: 'Peta Regulasi' },
  { value: 'data-angka', label: 'Data & Angka' },
  { value: 'linimasa', label: 'Linimasa' },
  { value: 'perbandingan-kebijakan', label: 'Perbandingan Kebijakan' },
]

const CATEGORY_ALIASES = {
  ekonomi: 'kebijakan',
  'kebijakan-publik': 'kebijakan',
  ruu: 'hukum',
  'opini-publik': 'opini',
}

const isuSosokMasterOptions = ref([])

async function loadIsuOptions() {
  try {
    if (!cmsResources.isuSosok?.options) return
    const res = await cmsResources.isuSosok.options({ per_page: 200 })
    const data = Array.isArray(res) ? res : (res?.data || [])
    if (data.length > 0) {
      isuSosokMasterOptions.value = data.map((item) => ({ value: item.slug, label: item.nama }))
    }
  } catch {}
}

const { form, err, loading, loadError, saving, save, load } = useCmsForm({
  resource: cmsResources.infografik,
  id: props.id,
  indexHref: '/cms/infografik',
  defaults: {
    slug: '',
    title: '',
    category: 'kebijakan',
    published_at: new Date().toISOString().slice(0, 10),
    image_alt: '',
    image_url: '',
    thumbnail_url: '',
    caption: '',
    summary_body: '',
    source_name: '',
    data_period: '',
    methodology_note: '',
    credit_team: 'Tim Editorial ISF',
    curator_name: '',
    visual_type: '',
    issues: [],
    related_article_ids: [],
    related_tokoh_ids: [],
    meta_title: '',
    meta_description: '',
    mockup_data: null,
    status: 'draf'
  }
})

const slugManuallyEdited = ref(false)
const showMockupBuilder = ref(false)
const renderingMockup = ref(false)
const mockupPosterRef = ref(null)

const DEFAULT_MOCKUP_COLUMNS = () => ([
  {
    header: 'PENGAWASAN & PENYELIDIKAN',
    accent: 'blue',
    featured: false,
    items: [
      { icon: 'bank', title: 'Kementerian / Lembaga Teknis', subtitle: '' },
      { icon: 'coins', title: 'OJK & PPATK', subtitle: '(Sektor Keuangan)' },
    ],
    keyNote: 'Deteksi awal & pelaporan transaksi mencurigakan',
  },
  {
    header: 'PENYIDIKAN UTAMA',
    accent: 'red',
    featured: true,
    items: [
      { icon: 'badge', title: 'POLRI', subtitle: '(Pidana Umum/Khusus)' },
      { icon: 'users', title: 'Kejaksaan Agung', subtitle: '' },
      { icon: 'shield', title: 'KPK', subtitle: '(Tindak Pidana Korupsi)' },
    ],
    keyNote: 'Penetapan korporasi sebagai tersangka & penyitaan aset',
  },
  {
    header: 'PENUNTUTAN & PUTUSAN',
    accent: 'red',
    featured: false,
    items: [
      { icon: 'gavel', title: 'Jaksa Penuntut Umum', subtitle: '' },
      { icon: 'scale', title: 'Pengadilan Negeri / Tipikor', subtitle: '' },
    ],
    keyNote: 'Tuntutan pidana denda, penutupan, atau ganti rugi',
  },
])

function ensureMockupData() {
  if (!form.mockup_data || !Array.isArray(form.mockup_data.columns) || form.mockup_data.columns.length === 0) {
    form.mockup_data = {
      subtitle: form.caption || 'Pemetaan Kewenangan Lembaga dalam Penanganan Tindak Pidana Korporasi di Indonesia',
      columns: DEFAULT_MOCKUP_COLUMNS(),
    }
  }
}

function toggleMockupBuilder() {
  ensureMockupData()
  showMockupBuilder.value = !showMockupBuilder.value
}

function loadSamplePidanaKorporasi() {
  if (!form.title) {
    form.title = 'Siapa Berwenang dalam Penegakan Pidana Korporasi?'
    form.slug = generateSlug(form.title)
  }
  if (!form.caption) {
    form.caption = 'Infografik pembagian kewenangan lembaga dalam penegakan pidana korporasi'
  }
  if (!form.source_name) {
    form.source_name = 'Undang-Undang Nomor 1 Tahun 2023 (KUHP Nasional), PERMA No. 13 Tahun 2016'
  }
  form.mockup_data = {
    subtitle: form.caption,
    columns: DEFAULT_MOCKUP_COLUMNS(),
  }
  showMockupBuilder.value = true
}

function addMockupItem(colIdx) {
  ensureMockupData()
  form.mockup_data.columns[colIdx].items.push({ icon: 'check', title: '', subtitle: '' })
}

function removeMockupItem(colIdx, itemIdx) {
  if (!form.mockup_data?.columns?.[colIdx]?.items) return
  form.mockup_data.columns[colIdx].items.splice(itemIdx, 1)
}

const mockupCategoryLabel = computed(() => {
  const found = STANDARD_INFOGRAFIK_CATEGORIES.find((c) => c.value === form.category)
  return (found?.label || 'Kebijakan Publik').toUpperCase()
})

async function renderMockupToImage() {
  ensureMockupData()
  if (!mockupPosterRef.value) return
  renderingMockup.value = true
  try {
    const blob = await toBlob(mockupPosterRef.value, {
      pixelRatio: 2,
      backgroundColor: '#f4f6fa',
    })
    if (!blob) throw new Error('Gagal merender mockup menjadi gambar.')

    const base = form.slug || generateSlug(form.title) || 'infografik-isf'
    const file = new File([blob], `${base}.png`, { type: 'image/png' })
    const fd = new FormData()
    fd.append('image', file)

    const res = await axios.post('/api/cms/media/upload', fd, {
      headers: { 'Content-Type': 'multipart/form-data', 'X-Requested-With': 'XMLHttpRequest' },
    })
    if (!res.data?.url) throw new Error('Upload mockup tidak mengembalikan URL.')
    form.image_url = res.data.url
    if (!form.image_alt) form.image_alt = form.title || 'Poster Infografis ISF'
    alertSuccess('Mockup poster berhasil dirender dan diunggah ke Gambar Infografik Utama.')
  } catch (err) {
    alertError(errorMessage(err, 'Gagal merender mockup poster ke gambar.'))
  } finally {
    renderingMockup.value = false
  }
}

const { slugWarning } = useSlugCheck({
  module: 'infografik',
  slugGetter: () => form.slug,
  excludeIdGetter: () => props.id,
})

watch(
  () => loading.value,
  (isLoading) => {
    if (!isLoading && props.id) {
      slugManuallyEdited.value = false
      const rawCat = String(form.category || '').toLowerCase().trim()
      if (CATEGORY_ALIASES[rawCat]) {
        form.category = CATEGORY_ALIASES[rawCat]
      }
      if (!Array.isArray(form.issues)) form.issues = []
      if (!Array.isArray(form.related_article_ids)) form.related_article_ids = []
      if (!Array.isArray(form.related_tokoh_ids)) form.related_tokoh_ids = []
      if (form.mockup_data && Array.isArray(form.mockup_data.columns) && form.mockup_data.columns.length > 0) {
        showMockupBuilder.value = true
      }
    }
  }
)

const visualTypeValue = computed({
  get: () => form.visual_type || '__NONE__',
  set: (val) => {
    form.visual_type = val === '__NONE__' ? '' : val
  }
})

const issueOptions = computed(() => {
  const base = [...isuSosokMasterOptions.value]
  for (const val of (Array.isArray(form.issues) ? form.issues : [])) {
    if (val && !base.some((o) => o.value === val)) {
      base.push({ value: val, label: String(val).replace(/-/g, ' ') })
    }
  }
  return base
})

const issuesModel = computed({
  get: () => (Array.isArray(form.issues) ? form.issues.slice(0, 3) : []),
  set: (vals) => {
    form.issues = Array.isArray(vals) ? Array.from(new Set(vals.filter(Boolean))).slice(0, 3) : []
  }
})

function onTitleInput(e) {
  if (slugManuallyEdited.value) return
  form.slug = generateSlug(e?.target?.value ?? form.title)
}

function onSlugInput(e) {
  const raw = String(e?.target?.value ?? form.slug ?? '')
  const sanitized = raw
    .toLowerCase()
    .replace(/\s+/g, '-')
    .replace(/[^a-z0-9-]/g, '')
    .replace(/-+/g, '-')
  form.slug = sanitized
  slugManuallyEdited.value = sanitized.trim() !== ''
}

async function handleSave() {
  if (!form.slug && form.title) {
    form.slug = generateSlug(form.title)
  } else if (form.slug) {
    form.slug = generateSlug(form.slug)
  }
  await save()
}

onMounted(loadIsuOptions)
</script>

<template>
  <Head :title="(isEdit ? 'Edit Infografik' : 'Tambah Infografik') + ' — Indonesia Strategy Forum'" />

  <div class="p-4 sm:p-6 space-y-6 w-full">
    <CmsFormHeader
      back-href="/cms/infografik"
      :title="isEdit ? 'Edit Infografik' : 'Tambah Infografik Baru'"
      :subtitle="isEdit ? `Mengubah data infografik #${props.id}` : 'Terbitkan poster visual & ringkasan fakta berbasis data (terpisah dari chart interaktif ISF Insight).'"
      save-label="Simpan Infografik"
      :saving="saving"
      @save="handleSave"
    />

    <LoadingIndicator v-if="loading" text="Memuat data infografik..." />
    <ErrorMessage v-else-if="loadError" :message="loadError" @retry="load" />

    <form v-else @submit.prevent="handleSave" class="space-y-6">
      <!-- 1. Identitas & Klasifikasi -->
      <Card class="border border-border/80 shadow-xs">
        <CardHeader class="pb-3">
          <CardTitle class="text-base font-semibold">1. Identitas &amp; Klasifikasi</CardTitle>
          <CardDescription class="text-xs">Judul (maks. 140 karakter), slug URL, kategori baku, isu terkait, tipe visual, dan periode data. Pemilihan tayang Beranda (maks. 6) dilakukan dari tabel Infografik.</CardDescription>
        </CardHeader>
        <CardContent class="space-y-4">
          <div class="space-y-1.5">
            <div class="flex items-center justify-between">
              <Label for="title" class="text-xs font-medium">Judul Infografik <span class="text-red-500">*</span></Label>
              <span class="text-[11px] font-mono text-muted-foreground">{{ (form.title || '').length }}/140</span>
            </div>
            <Input
              id="title"
              v-model="form.title"
              maxlength="140"
              @input="onTitleInput"
              placeholder="e.g. Distribusi Alokasi Anggaran Pendidikan 2026"
              class="h-9 text-sm"
            />
            <p v-if="err('title')" class="text-xs text-red-500 font-medium">{{ err('title') }}</p>
          </div>

          <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div class="space-y-1.5">
              <Label for="slug" class="text-xs font-medium">Slug URL <span class="text-red-500">*</span></Label>
              <Input
                id="slug"
                v-model="form.slug"
                @input="onSlugInput"
                placeholder="Dibuat otomatis dari judul atau ketik slug..."
                class="h-9 font-mono text-xs bg-background text-foreground"
              />
              <p class="text-[11px] text-muted-foreground">Otomatis dari judul infografik, dapat disesuaikan untuk URL <code>/infografik/{{ form.slug || 'slug' }}</code>.</p>
              <p v-if="slugWarning" class="text-xs text-amber-600 dark:text-amber-400 font-medium mt-1">
                ⚠ {{ slugWarning }}
              </p>
              <p v-if="err('slug')" class="text-xs text-red-500 font-medium">{{ err('slug') }}</p>
            </div>

            <div class="space-y-1.5">
              <Label for="category" class="text-xs font-medium">Kategori Utama <span class="text-red-500">*</span></Label>
              <Select v-model="form.category">
                <SelectTrigger id="category" class="h-9 text-xs font-medium bg-background border-input">
                  <SelectValue placeholder="Pilih Kategori Utama..." />
                </SelectTrigger>
                <SelectContent>
                  <SelectItem
                    v-for="cat in STANDARD_INFOGRAFIK_CATEGORIES"
                    :key="cat.value"
                    :value="cat.value"
                    class="text-xs font-medium cursor-pointer"
                  >
                    {{ cat.label }}
                  </SelectItem>
                </SelectContent>
              </Select>
              <p v-if="err('category')" class="text-xs text-red-500 font-medium">{{ err('category') }}</p>
            </div>
          </div>

          <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
            <div class="space-y-1.5">
              <Label for="published_at" class="text-xs font-medium">Tanggal Publikasi <span class="text-red-500">*</span></Label>
              <DatePicker
                id="published_at"
                v-model="form.published_at"
              />
              <p v-if="err('published_at')" class="text-xs text-red-500 font-medium">{{ err('published_at') }}</p>
            </div>

            <div class="space-y-1.5">
              <Label for="visual_type" class="text-xs font-medium">Tipe Visual (Opsional)</Label>
              <Select v-model="visualTypeValue">
                <SelectTrigger id="visual_type" class="h-9 text-xs font-medium bg-background border-input">
                  <SelectValue placeholder="Pilih Tipe Visual..." />
                </SelectTrigger>
                <SelectContent>
                  <SelectItem
                    v-for="vt in VISUAL_TYPES"
                    :key="vt.value"
                    :value="vt.value"
                    class="text-xs font-medium cursor-pointer"
                  >
                    {{ vt.label }}
                  </SelectItem>
                </SelectContent>
              </Select>
              <p v-if="err('visual_type')" class="text-xs text-red-500 font-medium">{{ err('visual_type') }}</p>
            </div>

            <div class="space-y-1.5">
              <Label for="data_period" class="text-xs font-medium">Periode Data (Opsional)</Label>
              <Input
                id="data_period"
                v-model="form.data_period"
                placeholder="e.g. 2025–2026 atau RAPBN 2027"
                class="h-9 text-xs"
              />
              <p v-if="err('data_period')" class="text-xs text-red-500 font-medium">{{ err('data_period') }}</p>
            </div>

            <StatusSelectWithBadge
              id="status-infografik"
              v-model="form.status"
              label="Status"
              :required="true"
            />
          </div>

          <div class="space-y-1.5">
            <Label for="issues-infografik" class="text-xs font-medium">
              Isu &amp; Sektor Terkait (Opsional)
              <span class="text-[11px] font-normal text-muted-foreground ml-1">(Maksimal 3, selaras Sosok)</span>
            </Label>
            <MultiSelect
              id="issues-infografik"
              v-model="issuesModel"
              :options="issueOptions"
              :max-selected="3"
              :searchable="true"
              search-placeholder="Cari isu & sektor..."
              placeholder="Pilih isu & sektor terkait (maks. 3)..."
            />
            <p v-if="err('issues')" class="text-xs text-red-500 font-medium">{{ err('issues') }}</p>
          </div>
        </CardContent>
      </Card>

      <!-- 2. Media & Kredit Berlapis -->
      <Card class="border border-border/80 shadow-xs">
        <CardHeader class="pb-3">
          <CardTitle class="text-base font-semibold">2. Media &amp; Kredit Berlapis</CardTitle>
          <CardDescription class="text-xs">Rasio wajib 4:3 (acuan 1600×1200 px, min. 1200×900 px, WebP/PNG/JPG maks. 3 MB) full-bleed tanpa crop otomatis, beserta kredit tim &amp; penyusun.</CardDescription>
        </CardHeader>
        <CardContent class="space-y-4">
          <div class="space-y-5">
            <div class="space-y-1.5">
              <Label class="text-xs font-medium">Gambar Utama (Rasio 4:3) <span class="text-red-500">*</span></Label>
              <ImageUploadTab
                v-model="form.image_url"
                aspect-class="aspect-[4/3]"
                placeholder="https://..."
                preview-label="Pratinjau Infografik Utama"
                hint="Rasio wajib 4:3 (acuan 1600×1200 px, min. 1200×900 px, JPG/PNG/WebP maks. 3 MB) tanpa crop otomatis."
              />
              <p v-if="err('image_url')" class="text-xs text-red-500 font-medium">{{ err('image_url') }}</p>
            </div>

            <div class="space-y-1.5 pt-2 border-t border-border/60">
              <Label class="text-xs font-medium">Thumbnail Kartu 4:3 (Opsional)</Label>
              <ImageUploadTab
                v-model="form.thumbnail_url"
                aspect-class="aspect-[4/3]"
                placeholder="Kosongkan jika sama dengan gambar utama"
                preview-label="Pratinjau Thumbnail Kartu"
                hint="Opsional khusus potongan kartu 4:3 di Beranda & Arsip /infografik agar teks poster tidak terpotong."
              />
              <p v-if="err('thumbnail_url')" class="text-xs text-red-500 font-medium">{{ err('thumbnail_url') }}</p>
            </div>
          </div>

          <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 pt-2 border-t border-border/60">
            <div class="space-y-1.5">
              <Label for="credit_team" class="text-xs font-medium">Kredit Tim</Label>
              <Input
                id="credit_team"
                v-model="form.credit_team"
                placeholder="Tim Editorial ISF"
                class="h-9 text-xs"
              />
              <p class="text-[11px] text-muted-foreground">Nilai bawaan: <strong>Tim Editorial ISF</strong>.</p>
              <p v-if="err('credit_team')" class="text-xs text-red-500 font-medium">{{ err('credit_team') }}</p>
            </div>

            <div class="space-y-1.5">
              <Label for="curator_name" class="text-xs font-medium">Editor / Kurator / Penyusun (Opsional)</Label>
              <Input
                id="curator_name"
                v-model="form.curator_name"
                placeholder="e.g. Johan Prasetia"
                class="h-9 text-xs"
              />
              <p class="text-[11px] text-muted-foreground">Ditampilkan di panel metadata halaman detail jika diisi.</p>
              <p v-if="err('curator_name')" class="text-xs text-red-500 font-medium">{{ err('curator_name') }}</p>
            </div>
          </div>
        </CardContent>
      </Card>

      <!-- 2b. Mockup Poster Infografis (Template Gambar 1 ISF) -->
      <Card class="border border-border/80 shadow-xs">
        <CardHeader class="pb-3 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
          <div>
            <CardTitle class="text-base font-semibold">Mockup Poster Infografis (Template 3 Pilar ISF)</CardTitle>
            <CardDescription class="text-xs">
              Opsional: Susun langsung infografis 3 kolom dengan ikon &amp; key note (gaya Gambar 1), lalu render otomatis menjadi gambar utama.
            </CardDescription>
          </div>
          <div class="flex flex-wrap items-center gap-2">
            <Button type="button" size="sm" variant="outline" @click="loadSamplePidanaKorporasi">
              <IconComponent name="Sparkles" :size="14" class="mr-1.5 text-red-600" />
              <span>Muat Template Contoh</span>
            </Button>
            <Button type="button" size="sm" variant="outline" @click="toggleMockupBuilder">
              <span>{{ showMockupBuilder ? 'Sembunyikan Editor Mockup' : 'Buka Editor Mockup' }}</span>
            </Button>
          </div>
        </CardHeader>

        <CardContent v-if="showMockupBuilder && form.mockup_data" class="space-y-5">
          <div class="space-y-1.5">
            <Label class="text-xs font-medium">Subjudul Poster Mockup</Label>
            <Input
              v-model="form.mockup_data.subtitle"
              placeholder="e.g. Pemetaan Kewenangan Lembaga dalam Penanganan Tindak Pidana Korporasi di Indonesia"
              class="h-9 text-xs"
            />
          </div>

          <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
            <div
              v-for="(col, cIdx) in form.mockup_data.columns"
              :key="cIdx"
              class="rounded-lg border border-border bg-muted/20 p-3.5 space-y-3"
            >
              <div class="flex items-center justify-between gap-2">
                <span class="text-xs font-bold text-foreground">Kolom #{{ cIdx + 1 }}</span>
                <label class="inline-flex items-center gap-1.5 text-[11px] cursor-pointer">
                  <input type="checkbox" v-model="col.featured" class="accent-red-600 rounded" />
                  <span>Sorot Utama</span>
                </label>
              </div>

              <div class="space-y-1">
                <Label class="text-[11px]">Header Kolom</Label>
                <Input v-model="col.header" class="h-8 text-xs font-semibold uppercase" />
              </div>

              <div class="space-y-1">
                <Label class="text-[11px]">Warna Strip Atas</Label>
                <select v-model="col.accent" class="w-full h-8 rounded-md border border-input bg-background px-2 text-xs">
                  <option value="blue">Biru Navy</option>
                  <option value="red">Merah ISF</option>
                </select>
              </div>

              <div class="space-y-2 pt-1">
                <div class="flex items-center justify-between">
                  <Label class="text-[11px]">Daftar Poin</Label>
                  <button
                    type="button"
                    @click="addMockupItem(cIdx)"
                    class="text-[11px] font-semibold text-red-600 hover:underline cursor-pointer"
                  >
                    + Tambah Poin
                  </button>
                </div>

                <div v-for="(pt, pIdx) in col.items" :key="pIdx" class="rounded border border-border bg-background p-2 space-y-1.5">
                  <div class="flex items-center justify-between gap-1.5">
                    <select v-model="pt.icon" class="h-7 rounded border border-input bg-background px-1.5 text-[11px]">
                      <option value="bank">Instansi</option>
                      <option value="coins">Keuangan</option>
                      <option value="badge">Kepolisian</option>
                      <option value="users">Kejaksaan</option>
                      <option value="shield">Perisai/KPK</option>
                      <option value="gavel">Palu Jaksa</option>
                      <option value="scale">Timbangan</option>
                      <option value="file">Dokumen</option>
                      <option value="check">Centang</option>
                    </select>
                    <button
                      type="button"
                      @click="removeMockupItem(cIdx, pIdx)"
                      class="text-[11px] text-red-500 hover:underline cursor-pointer"
                    >
                      Hapus
                    </button>
                  </div>
                  <Input v-model="pt.title" placeholder="Judul poin (mis. POLRI)" class="h-7 text-xs" />
                  <Input v-model="pt.subtitle" placeholder="Keterangan kurung (opsional)" class="h-7 text-[11px]" />
                </div>
              </div>

              <div class="space-y-1">
                <Label class="text-[11px]">Key Note</Label>
                <textarea
                  v-model="col.keyNote"
                  rows="2"
                  placeholder="Ringkasan catatan kunci kolom..."
                  class="w-full rounded-md border border-input bg-background p-2 text-xs"
                />
              </div>
            </div>
          </div>

          <!-- Live Preview Poster & Tombol Render -->
          <div class="space-y-3 pt-2 border-t border-border">
            <div class="flex flex-wrap items-center justify-between gap-2">
              <span class="text-xs font-semibold text-foreground">Pratinjau Langsung Mockup Poster</span>
              <Button
                type="button"
                size="sm"
                :disabled="renderingMockup"
                class="bg-red-600 hover:bg-red-700 text-white text-xs"
                @click="renderMockupToImage"
              >
                <IconComponent v-if="renderingMockup" name="Refresh" :size="14" class="mr-1.5 animate-spin" />
                <span>{{ renderingMockup ? 'Merender & Mengunggah...' : 'Render & Simpan ke Gambar Utama' }}</span>
              </Button>
            </div>
            <div ref="mockupPosterRef" class="overflow-hidden rounded-xl">
              <InfografikPosterMockup
                :category-label="mockupCategoryLabel"
                :title="form.title || 'SIAPA BERWENANG DALAM PENEGAKAN PIDANA KORPORASI?'"
                :subtitle="form.mockup_data.subtitle"
                :columns="form.mockup_data.columns"
                :source-text="form.source_name"
                :credit-text="form.credit_team"
              />
            </div>
          </div>
        </CardContent>
      </Card>

      <!-- 3. Teks Pendamping & Rujukan Data -->
      <Card class="border border-border/80 shadow-xs">
        <CardHeader class="pb-3">
          <CardTitle class="text-base font-semibold">3. Teks Pendamping &amp; Rujukan Data</CardTitle>
          <CardDescription class="text-xs">Alt text SEO, caption 1 baris di bawah gambar, ringkasan analisis, sumber rujukan wajib, serta catatan metodologi.</CardDescription>
        </CardHeader>
        <CardContent class="space-y-4">
          <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div class="space-y-1.5">
              <Label for="image_alt" class="text-xs font-medium">Alt Text (Aksesibilitas &amp; SEO) <span class="text-red-500">*</span></Label>
              <Input
                id="image_alt"
                v-model="form.image_alt"
                placeholder="Grafik batang proporsi belanja APBN..."
                class="h-9 text-xs"
              />
              <p v-if="err('image_alt')" class="text-xs text-red-500 font-medium">{{ err('image_alt') }}</p>
            </div>

            <div class="space-y-1.5">
              <Label for="caption" class="text-xs font-medium">Caption Singkat (1 Baris di Bawah Gambar)</Label>
              <Input
                id="caption"
                v-model="form.caption"
                placeholder="e.g. Ringkasan komposisi anggaran kementerian prioritas tahun fiskal 2026."
                class="h-9 text-xs"
              />
              <p v-if="err('caption')" class="text-xs text-red-500 font-medium">{{ err('caption') }}</p>
            </div>
          </div>

          <div class="space-y-1.5">
            <Label class="text-xs font-medium">Ringkasan di Bawah Gambar (1–3 Paragraf / Poin Inti)</Label>
            <RichTextEditor
              v-model="form.summary_body"
              placeholder="Tuliskan poin-poin inti atau ringkasan konteks infografis..."
            />
            <p v-if="err('summary_body')" class="text-xs text-red-500 font-medium">{{ err('summary_body') }}</p>
          </div>

          <div class="space-y-1.5">
            <Label for="source_name" class="text-xs font-medium">Sumber Data / Rujukan <span class="text-red-500">*</span></Label>
            <textarea
              id="source_name"
              v-model="form.source_name"
              rows="2"
              placeholder="e.g. Kementerian Keuangan RI, Undang-Undang No. 1 Tahun 2023, Nota Keuangan RAPBN 2026"
              class="w-full rounded-md border border-input bg-background p-2.5 text-xs text-foreground focus:outline-none focus:ring-1 focus:ring-ring"
            />
            <p v-if="err('source_name')" class="text-xs text-red-500 font-medium">{{ err('source_name') }}</p>
          </div>

          <div class="space-y-1.5">
            <Label for="methodology_note" class="text-xs font-medium">Catatan Metodologi / Disclaimer (Opsional)</Label>
            <textarea
              id="methodology_note"
              v-model="form.methodology_note"
              rows="2"
              placeholder="e.g. Angka merupakan proyeksi resmi sebelum perubahan APBN-P; persentase dibulatkan satu desimal."
              class="w-full rounded-md border border-input bg-background p-2.5 text-xs text-foreground focus:outline-none focus:ring-1 focus:ring-ring"
            />
            <p v-if="err('methodology_note')" class="text-xs text-red-500 font-medium">{{ err('methodology_note') }}</p>
          </div>
        </CardContent>
      </Card>

      <!-- 4. Relasi Ekosistem & SEO (Fase 2) -->
      <Card class="border border-border/80 shadow-xs">
        <CardHeader class="pb-3">
          <CardTitle class="text-base font-semibold">Relasi Artikel, Sosok &amp; Metadata SEO (Opsional)</CardTitle>
          <CardDescription class="text-xs">Tautkan artikel maupun tokoh terkait serta atur metadata khusus pencarian jika diperlukan.</CardDescription>
        </CardHeader>
        <CardContent class="space-y-4">
          <div class="space-y-1.5">
            <Label class="text-xs font-medium">Artikel Terkait</Label>
            <ArticleMultiSelect
              v-model="form.related_article_ids"
              placeholder="Cari judul artikel untuk ditautkan ke infografik ini..."
            />
          </div>

          <div class="space-y-1.5">
            <Label class="text-xs font-medium">Sosok Terkait (Direktori Sosok)</Label>
            <TokohMultiSelect
              v-model="form.related_tokoh_ids"
              placeholder="Cari tokoh dari Direktori Sosok..."
            />
          </div>

          <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 pt-1">
            <div class="space-y-1.5">
              <Label for="meta_title" class="text-xs font-medium">Meta Title SEO</Label>
              <Input
                id="meta_title"
                v-model="form.meta_title"
                placeholder="Kosongkan untuk memakai judul infografik"
                class="h-9 text-xs"
              />
            </div>

            <div class="space-y-1.5">
              <Label for="meta_description" class="text-xs font-medium">Meta Description SEO</Label>
              <Input
                id="meta_description"
                v-model="form.meta_description"
                placeholder="Ringkasan singkat untuk hasil pencarian..."
                class="h-9 text-xs"
              />
            </div>
          </div>
        </CardContent>
      </Card>
    </form>
  </div>
</template>
