<script setup>
import { ref, computed, watch, onMounted } from 'vue'
import { Head, Link } from '@inertiajs/vue3'
import CmsLayout from '@/Layouts/CmsLayout.vue'
import { cmsResources } from '@/api/services/isfCmsService'
import { useCmsForm } from '@/Composables/useCmsForm'
import { useUrlTab } from '@/Composables/useUrlTab'
import LoadingIndicator from '@/Pages/Cms/components/shared/LoadingIndicator.vue'
import ErrorMessage from '@/Pages/Cms/components/shared/ErrorMessage.vue'
import CmsFormHeader from '@/Pages/Cms/components/shared/CmsFormHeader.vue'
import ImageUploadTab from '@/Components/Cms/ImageUploadTab.vue'
import StatusSelectWithBadge from '@/Components/Cms/StatusSelectWithBadge.vue'
import {
  Button,
  Input,
  Label,
  Card,
  CardHeader,
  CardTitle,
  CardDescription,
  CardContent,
  Select,
  SelectTrigger,
  SelectContent,
  SelectItem,
  SelectValue,
  Tabs
} from '@/Components/UI'
import IconComponent from '@/Components/IconComponent/IconComponent.vue'

defineOptions({ layout: CmsLayout })

const props = defineProps({
  id: { type: Number, default: null }
})

const isEdit = computed(() => Boolean(props.id))

const defaultKickerOptions = [
  'Sorotan',
  'Politik',
  'Kebijakan Publik',
  'Hukum',
  'Tokoh Pekan Ini',
  'Riset Khusus',
  'Opini Publik',
  'Survei',
  'Pengumuman',
  'Agenda'
]

const kickerOptions = computed(() => {
  const list = [...defaultKickerOptions]
  if (form.kicker && !list.includes(form.kicker)) {
    list.unshift(form.kicker)
  }
  return list.map(item => ({ value: item, label: item }))
})

const LINK_TABS = [
  { key: 'article', label: 'Pilih Artikel' },
  { key: 'url', label: 'URL' }
]

const linkTab = useUrlTab('article', ['article', 'url'])
const articleOptions = ref([])
const articleSearch = ref('')
const articlePage = ref(1)
const articleLastPage = ref(1)
const articleTotal = ref(0)
const articleLoading = ref(false)
const articleLoadingMore = ref(false)
let articleSearchTimer = null
let articleFetchSeq = 0

function normalizePath(val) {
  return String(val || '').trim().toLowerCase().replace(/\/+$/, '')
}

const { form, err, loading, loadError, saving, save, load } = useCmsForm({
  resource: cmsResources.banner,
  id: props.id,
  indexHref: '/cms/banner',
  defaults: {
    kicker: 'Sorotan',
    title: '',
    to: '',
    desktop_image_url: '',
    image_url: '',
    image_label: '',
    order: 0,
    status: 'draf'
  }
})

function formatCategoryLabel(cat) {
  const key = String(cat || '').trim().toLowerCase()
  if (key === 'politik') return 'Politik'
  if (key === 'hukum' || key === 'ruu') return 'Hukum'
  if (key === 'kebijakan' || key === 'ekonomi') return 'Kebijakan'
  if (key === 'opini' || key === 'opini-publik') return 'Opini Publik'
  return cat ? String(cat) : ''
}

function buildArticleUrl(article) {
  if (article?.link_url) return article.link_url
  const rawCat = String(article?.category || 'kebijakan').trim().toLowerCase()
  const cat = rawCat === 'ekonomi' ? 'kebijakan' : (rawCat === 'ruu' ? 'hukum' : rawCat)
  return `/artikel/${cat}/${article?.slug || article?.id}`
}

async function fetchArticles({ reset = false } = {}) {
  const reqSeq = ++articleFetchSeq
  if (reset) {
    articlePage.value = 1
    articleLoading.value = true
  } else {
    articleLoadingMore.value = true
  }
  try {
    const res = await cmsResources.artikel.list({
      page: articlePage.value,
      per_page: 10,
      status: 'terbit',
      q: articleSearch.value.trim() || undefined
    })
    if (reqSeq !== articleFetchSeq) return
    const rawRows = Array.isArray(res?.data) ? res.data : (Array.isArray(res) ? res : [])
    const seenIds = new Set()
    const rows = rawRows.filter((r) => {
      if (!r?.id || seenIds.has(r.id)) return false
      seenIds.add(r.id)
      return true
    })
    const meta = res?.meta || {}
    articleLastPage.value = Number(meta.last_page ?? res?.last_page) || 1
    articleTotal.value = Number(meta.total ?? res?.total) || rows.length

    if (reset) {
      articleOptions.value = rows
    } else {
      const existingIds = new Set(articleOptions.value.map((a) => a.id))
      articleOptions.value = [
        ...articleOptions.value,
        ...rows.filter((r) => !existingIds.has(r.id))
      ]
    }
  } catch {
    if (reqSeq === articleFetchSeq && reset) articleOptions.value = []
  } finally {
    if (reqSeq === articleFetchSeq) {
      articleLoading.value = false
      articleLoadingMore.value = false
    }
  }
}

function loadMoreArticles() {
  if (articleLoadingMore.value || articlePage.value >= articleLastPage.value) return
  articlePage.value += 1
  fetchArticles({ reset: false })
}

function onArticleSearchInput() {
  clearTimeout(articleSearchTimer)
  articleSearchTimer = setTimeout(() => {
    fetchArticles({ reset: true })
  }, 300)
}

const hasSelectedArticleInList = computed(() => {
  if (!form.to) return true
  const currentNorm = normalizePath(form.to)
  return articleOptions.value.some((a) => normalizePath(buildArticleUrl(a)) === currentNorm)
})

// Default selalu di tab Pilih Artikel; user dapat beralih ke tab URL kapan saja.

onMounted(async () => {
  fetchArticles({ reset: true })
  if (!isEdit.value) {
    try {
      const res = await cmsResources.banner.list({ per_page: 100 })
      const list = res?.data || []
      const maxOrder = list.reduce((max, it) => Math.max(max, Number(it.order) || 0), 0)
      form.order = maxOrder + 1
    } catch {
      // fallback
    }
  }
})
</script>

<template>
  <Head :title="(isEdit ? 'Edit Hero Banner' : 'Tambah Hero Banner Baru') + ' — Indonesia Strategy Forum'" />

  <div class="p-4 sm:p-6 space-y-6 w-full">
    <CmsFormHeader
      back-href="/cms/banner"
      :title="isEdit ? 'Edit Hero Banner' : 'Tambah Hero Banner Baru'"
      :subtitle="isEdit ? `Mengubah data hero banner #${props.id}` : 'Tambahkan slide baru untuk carousel hero banner Beranda.'"
      save-label="Simpan Hero Banner"
      :saving="saving"
      @save="save"
    />

    <!-- Loading / Error states -->
    <LoadingIndicator v-if="loading" text="Memuat data hero banner..." />
    <ErrorMessage v-else-if="loadError" :message="loadError" @retry="load" />

    <!-- Form Content -->
    <form v-else @submit.prevent="save" class="space-y-6">
      <!-- Informasi Hero Banner Card -->
      <Card class="bg-card border-border shadow-sm">
        <CardHeader class="pb-4">
          <CardTitle class="text-base font-semibold text-foreground">Informasi Hero Banner</CardTitle>
          <CardDescription class="text-xs text-muted-foreground">
            Kategori sorotan, nama hero banner untuk identifikasi di CMS serta tautan tujuan saat banner diklik.
          </CardDescription>
        </CardHeader>
        <CardContent class="space-y-4">
          <!-- Kategori / Kicker -->
          <div class="space-y-1.5">
            <Label for="kicker" class="text-xs font-medium text-foreground">Kategori / Label Sorotan (Kicker)</Label>
            <Select v-model="form.kicker">
              <SelectTrigger id="kicker" class="h-9 text-xs font-medium">
                <SelectValue placeholder="Pilih Kategori / Label Sorotan..." />
              </SelectTrigger>
              <SelectContent>
                <SelectItem
                  v-for="opt in kickerOptions"
                  :key="opt.value"
                  :value="opt.value"
                  class="text-xs font-medium"
                >
                  {{ opt.label }}
                </SelectItem>
              </SelectContent>
            </Select>
            <p v-if="err('kicker')" class="text-xs text-red-400 mt-1">{{ err('kicker') }}</p>
          </div>

          <!-- Title / Banner Name -->
          <div class="space-y-1.5">
            <Label for="title" class="text-xs font-medium text-foreground">Nama / Judul Banner <span class="text-red-500">*</span></Label>
            <Input
              id="title"
              v-model="form.title"
              placeholder="Masukkan nama banner untuk identifikasi..."
              class="h-9 text-xs font-medium"
            />
            <p v-if="err('title')" class="text-xs text-red-400 mt-1">{{ err('title') }}</p>
          </div>

          <!-- Tautan Tujuan Banner (2 Tab: Pilih Artikel & URL) -->
          <div class="space-y-2.5">
            <div class="flex items-center justify-between gap-2">
              <Label for="target-path" class="text-xs font-medium text-foreground">Tautan Tujuan Banner (Opsional)</Label>
              <button
                v-if="form.to"
                type="button"
                @click="form.to = ''"
                class="text-[11px] text-red-500 hover:underline cursor-pointer"
              >
                Kosongkan tautan
              </button>
            </div>

            <Tabs v-model="linkTab" :tabs="LINK_TABS" />

            <!-- Tab 1: Dropdown / SelectOption Artikel dengan Search & Load More (10 per muatan) -->
            <div v-if="linkTab === 'article'" class="space-y-2">
              <Select v-model="form.to">
                <SelectTrigger id="target-path" class="h-9 text-xs font-medium bg-background border-input">
                  <SelectValue placeholder="Pilih artikel tujuan..." />
                </SelectTrigger>
                <SelectContent class="w-[var(--radix-select-trigger-width)] max-h-80">
                  <div class="sticky -top-1 -mx-1 -mt-1 z-30 bg-popover px-2.5 pt-2.5 pb-2 border-b border-border shadow-xs">
                    <div class="relative">
                      <IconComponent name="Search" :size="13" class="absolute left-2.5 top-1/2 -translate-y-1/2 text-muted-foreground pointer-events-none" />
                      <Input
                        v-model="articleSearch"
                        @input="onArticleSearchInput"
                        @keydown.stop
                        placeholder="Cari judul atau tag artikel..."
                        class="h-8 pl-7 text-xs bg-background"
                      />
                    </div>
                  </div>

                  <div class="relative z-0 pt-1">
                    <div v-if="articleLoading" class="px-3 py-4 text-center text-xs text-muted-foreground">
                      Memuat artikel...
                    </div>
                    <template v-else>
                      <SelectItem
                        v-if="form.to && form.to.startsWith('/artikel/') && !hasSelectedArticleInList"
                        :value="form.to"
                        class="text-xs font-mono"
                      >
                        {{ form.to }}
                      </SelectItem>
                      <div v-if="articleOptions.length === 0" class="px-3 py-4 text-center text-xs text-muted-foreground">
                        Tidak ada artikel yang cocok.
                      </div>
                      <SelectItem
                        v-for="art in articleOptions"
                        :key="art.id"
                        :value="buildArticleUrl(art)"
                        class="text-xs cursor-pointer"
                      >
                        <div class="flex flex-col gap-1 w-full min-w-0 py-0.5">
                          <div class="flex items-center justify-between gap-2 w-full min-w-0">
                            <span class="truncate font-medium">{{ art.title }}</span>
                            <span
                              v-if="art.category"
                              class="shrink-0 rounded bg-muted px-1.5 py-0.5 text-[10px] font-semibold uppercase tracking-wide text-muted-foreground border border-border"
                            >
                              {{ formatCategoryLabel(art.category) }}
                            </span>
                          </div>
                          <div v-if="art.tags && art.tags.length > 0" class="flex flex-wrap items-center gap-1">
                            <span
                              v-for="tag in art.tags"
                              :key="tag.id || tag.slug"
                              class="inline-flex items-center px-1.5 py-0.2 rounded text-[9.5px] font-medium bg-red-500/10 text-red-600 dark:text-red-300 border border-red-500/20"
                            >
                              #{{ tag.name }}
                            </span>
                          </div>
                        </div>
                      </SelectItem>
                    </template>
                  </div>

                  <div
                    v-if="articlePage < articleLastPage"
                    class="sticky -bottom-1 -mx-1 -mb-1 z-30 bg-popover px-3 pt-2 pb-2.5 border-t border-border flex items-center justify-start"
                  >
                    <button
                      type="button"
                      :disabled="articleLoadingMore"
                      @pointerdown.stop.prevent
                      @mousedown.stop.prevent
                      @click.stop.prevent="loadMoreArticles"
                      class="text-xs font-medium text-red-500 hover:text-red-600 hover:underline disabled:opacity-50 cursor-pointer bg-transparent border-0 p-0"
                    >
                      {{ articleLoadingMore ? 'Memuat...' : `Load more (${articleOptions.length}/${articleTotal})` }}
                    </button>
                  </div>
                </SelectContent>
              </Select>
              <p v-if="form.to" class="text-[11px] font-mono text-muted-foreground truncate">
                Tautan terpilih: {{ form.to }}
              </p>
            </div>

            <!-- Tab 2: URL Kustom -->
            <div v-else class="space-y-1.5">
              <Input
                id="target-path"
                v-model="form.to"
                placeholder="https://example.com atau /tokoh/budi-santoso atau /infografik"
                class="h-9 text-xs font-mono w-full"
              />
            </div>

            <p class="text-[11px] text-muted-foreground">
              Ketika pengunjung mengklik gambar banner di Beranda, browser akan menuju tautan ini. Kosongkan jika banner hanya untuk gambar pajangan.
            </p>
            <p v-if="err('to')" class="text-xs text-red-400 mt-1">{{ err('to') }}</p>
          </div>
        </CardContent>
      </Card>

      <!-- Gambar & SEO Card -->
      <Card class="bg-card border-border shadow-sm">
        <CardHeader class="pb-4">
          <CardTitle class="text-base font-semibold text-foreground">Gambar &amp; Optimasi SEO</CardTitle>
          <CardDescription class="text-xs text-muted-foreground">
            Unggah gambar terpisah untuk tampilan Desktop dan Mobile (disesuaikan dengan rasio landing page), beserta satu metadata SEO gambar, urutan slide, dan status publikasi.
          </CardDescription>
        </CardHeader>
        <CardContent class="space-y-5">
          <!-- Desktop Banner Image -->
          <div class="space-y-1.5">
            <Label class="text-xs font-medium text-foreground">Gambar Hero Banner Desktop</Label>
            <ImageUploadTab
              v-model="form.desktop_image_url"
              aspect-class="aspect-[4/1]"
              placeholder="https://images.unsplash.com/... atau /images/..."
              hint="Sesuaikan dengan tampilan desktop landing page (rasio lebar ~4:1, rekomendasi 1600×400 px atau 1920×430 px), format JPG, PNG, atau WebP (maks. 3 MB). Kosongkan untuk memakai gambar mobile sebagai cadangan."
            />
            <p v-if="err('desktop_image_url')" class="text-xs text-red-400 mt-1">{{ err('desktop_image_url') }}</p>
          </div>

          <!-- Mobile Banner Image (existing image_url) -->
          <div class="space-y-1.5">
            <Label class="text-xs font-medium text-foreground">Gambar Hero Banner Mobile <span class="text-red-500">*</span></Label>
            <ImageUploadTab
              v-model="form.image_url"
              aspect-class="aspect-[21/9]"
              placeholder="https://images.unsplash.com/... atau /images/..."
              hint="Rekomendasi ukuran mobile rasio 21:9 / 16:9 (contoh 800×360 px atau 1200×520 px), format JPG, PNG, atau WebP (maks. 3 MB). Wajib diisi."
            />
            <p v-if="err('image_url')" class="text-xs text-red-400 mt-1">{{ err('image_url') }}</p>
          </div>

          <!-- Single Alt Text / SEO -->
          <div class="space-y-1.5">
            <div class="flex items-center justify-between">
              <Label for="image_label" class="text-xs font-medium text-foreground">Alt Text Gambar &amp; SEO Title</Label>
              <span class="text-[10px] bg-red-600/20 text-red-400 border border-red-500/30 px-1.5 py-0.5 rounded font-mono">SEO Friendly</span>
            </div>
            <Input
              id="image_label"
              v-model="form.image_label"
              placeholder="Contoh: Hero Banner Analisis Regulasi dan Bisnis 2026..."
              class="h-9 text-xs"
            />
            <p class="text-[11px] text-muted-foreground">
              Deskripsi gambar untuk mesin pencari (Google Images) dan aksesibilitas screen reader.
            </p>
            <p v-if="err('image_label')" class="text-xs text-red-400 mt-1">{{ err('image_label') }}</p>
          </div>

          <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 pt-2">
            <!-- Urutan -->
            <div class="space-y-1.5">
              <div class="flex items-center justify-between">
                <Label for="order" class="text-xs font-medium text-foreground">Urutan Rotasi (Order)</Label>
                <span v-if="!isEdit" class="text-[11px] text-muted-foreground font-normal">
                  (Otomatis nomor berikutnya)
                </span>
              </div>
              <Input
                id="order"
                type="number"
                min="1"
                max="999"
                v-model.number="form.order"
                class="h-9 text-xs w-full font-mono"
              />
              <p v-if="err('order')" class="text-xs text-red-400 mt-1">{{ err('order') }}</p>
            </div>

            <!-- Status with badge -->
            <StatusSelectWithBadge
              id="status-banner"
              v-model="form.status"
              label="Status Publikasi"
              :required="true"
            />
          </div>
        </CardContent>
      </Card>
      <!-- No bottom buttons per requirement -->
    </form>
  </div>
</template>
