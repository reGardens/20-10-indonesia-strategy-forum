<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import { Head } from '@inertiajs/vue3'
import CmsLayout from '@/Layouts/CmsLayout.vue'
import { cmsResources } from '@/api/services/isfCmsService'
import { useCmsForm } from '@/Composables/useCmsForm'
import RepeatableRows from '@/Pages/Cms/components/shared/RepeatableRows.vue'
import LoadingIndicator from '@/Pages/Cms/components/shared/LoadingIndicator.vue'
import ErrorMessage from '@/Pages/Cms/components/shared/ErrorMessage.vue'
import CmsFormHeader from '@/Pages/Cms/components/shared/CmsFormHeader.vue'
import ImageUploadTab from '@/Components/Cms/ImageUploadTab.vue'
import StatusSelectWithBadge from '@/Components/Cms/StatusSelectWithBadge.vue'
import ArticleMultiSelect from '@/Components/Cms/ArticleMultiSelect.vue'
import IsfInsightSlider from '@/Components/Isf/IsfInsightSlider.vue'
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

const dataFields = [
  { key: 'label', label: 'Label Kategori / Sumbu X', type: 'text', span: 'sm:col-span-2', required: true, placeholder: 'e.g. Pidana Korporasi' },
  { key: 'value', label: 'Nilai Numerik', type: 'number', required: true, placeholder: '42' }
]

const { form, err, loading, loadError, saving, save, load } = useCmsForm({
  resource: cmsResources.dataGrafik,
  id: props.id,
  indexHref: '/cms/data-grafik',
  defaults: {
    title: '',
    description: '',
    source_type: 'internal',
    article_id: null,
    article: null,
    author_name: '',
    author_role: '',
    author_avatar: '',
    unit: '%',
    order: 1,
    data: [
      { label: 'Kategori A', value: 35 },
      { label: 'Kategori B', value: 25 },
      { label: 'Kategori C', value: 40 }
    ],
    source_url: '',
    status: 'draf'
  }
})

const selectedArticles = ref([])

// Sinkronisasi awal relasi artikel saat data dimuat pada mode edit
watch(
  () => loading.value,
  (isLoading) => {
    if (!isLoading) {
      if (!form.source_type) {
        form.source_type = form.source_url ? 'eksternal' : 'internal'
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

const isPercentUnit = computed(() => {
  const u = String(form.unit || '').trim().toLowerCase()
  return u === '%' || u === 'persen' || u === 'percent'
})

const previewInsight = computed(() => {
  const pickedArticle = selectedArticles.value[0] || form.article || null
  const isInternal = form.source_type !== 'eksternal'
  const cleanData = (Array.isArray(form.data) ? form.data : [])
    .filter((row) => String(row?.label || '').trim() !== '')
    .map((row) => ({
      label: String(row.label).trim(),
      value: Number(row.value) || 0,
    }))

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

  return {
    id: props.id ? String(props.id) : 'preview',
    title: form.title || 'Judul Grafik ISF Insight Anda',
    description: form.description || 'Ringkasan konteks metodologi atau temuan utama akan tampil di sini.',
    sourceType: isInternal ? 'internal' : 'eksternal',
    readMoreUrl: pickedArticle?.to || '',
    author: authorName
      ? { name: authorName, role: authorRole, avatar: authorAvatar }
      : { name: 'Tim Riset ISF', role: authorRole, avatar: authorAvatar },
    unit: form.unit || '%',
    data: cleanData.length ? cleanData : [{ label: 'Contoh Kategori', value: 45 }],
    sourceTitle: isInternal
      ? (pickedArticle?.title || 'Sintesis Riset Internal ISF')
      : (sourceHost || 'Rujukan Data Eksternal'),
    sourceUrl: !isInternal ? (form.source_url || '') : '',
  }
})

onMounted(async () => {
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
      subtitle="Dataset grafik batang interaktif untuk slider Beranda, detail artikel terkait, dan arsip ISF Insight."
      save-label="Simpan Insight"
      :saving="saving"
      @save="save"
    />

    <LoadingIndicator v-if="loading" text="Memuat grafik..." />
    <ErrorMessage v-else-if="loadError" :message="loadError" @retry="load" />

    <form v-else @submit.prevent="save" class="grid grid-cols-1 xl:grid-cols-12 gap-6 items-start">
      <!-- Kiri: Section #1 & #2 -->
      <div class="xl:col-span-7 space-y-6 min-w-0">
        <!-- Section 1: Informasi Utama, Pengaturan Grafik, Atribusi Sumber & Analis -->
        <Card class="border border-border/90 dark:border-neutral-700/90 shadow-xs">
          <CardHeader class="pb-3">
            <CardTitle class="text-base font-semibold text-foreground">1. Informasi Utama &amp; Pengaturan Grafik</CardTitle>
            <CardDescription class="text-xs text-muted-foreground dark:text-neutral-300">
              Judul grafik, satuan nilai, status terbit, sumber rujukan data, dan atribusi analis.
            </CardDescription>
          </CardHeader>
          <CardContent class="space-y-4">
            <div class="space-y-1.5">
              <Label for="title" class="text-xs font-medium text-foreground">Judul Grafik <span class="text-red-500">*</span></Label>
              <Input
                id="title"
                v-model="form.title"
                placeholder="e.g. Topik Regulasi yang Paling Banyak Dipertanyakan Pelaku Usaha"
                class="h-9 text-sm bg-background border-input dark:border-neutral-700 placeholder:text-muted-foreground/80 dark:placeholder:text-neutral-400"
              />
              <p v-if="err('title')" class="text-xs text-red-500 dark:text-red-400 font-medium">{{ err('title') }}</p>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
              <div class="space-y-1.5">
                <Label for="unit" class="text-xs font-medium text-foreground">Satuan Unit</Label>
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
                <p v-if="isPercentUnit" class="text-[11px] text-muted-foreground dark:text-neutral-300 leading-snug">
                  Validasi aktif: satuan <strong>% (Persen)</strong> dibatasi maksimal <code>100</code> per baris. Untuk angka di atas 100 (mis. Triliun Rp / Responden), pilih satuan non-persen.
                </p>
                <p v-if="err('unit')" class="text-xs text-red-500 dark:text-red-400 font-medium">{{ err('unit') }}</p>
              </div>

              <StatusSelectWithBadge
                id="status-grafik"
                v-model="form.status"
                label="Status"
                :required="true"
              />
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

        <!-- Section 2: Seri Data Batang -->
        <div class="space-y-2">
          <RepeatableRows
            v-model="form.data"
            :fields="dataFields"
            legend="2. Seri Data Batang (Bar Chart Data Points)"
            description="Pasangan label kategori dan nilai numeriknya (minimal 1 baris). Untuk satuan Persen (%), batas maksimal tiap poin adalah 100."
            addLabel="Tambah Titik Data"
            :min="1"
            :max="30"
          />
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
            <div class="isf-theme rounded-lg border border-neutral-200 dark:border-neutral-700 bg-white py-3 overflow-hidden shadow-xs">
              <IsfInsightSlider
                :insights="[previewInsight]"
                :hide-description="false"
                :hide-top-stat="true"
                cell-pad="px-3 sm:px-4"
              />
            </div>
          </CardContent>
        </Card>
      </aside>
    </form>
  </div>
</template>
