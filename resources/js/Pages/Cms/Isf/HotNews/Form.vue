<script setup>
import { ref, computed, onMounted } from 'vue'
import { Head, router } from '@inertiajs/vue3'
import CmsLayout from '@/Layouts/CmsLayout.vue'
import { cmsResources, errorMessage } from '@/api/services/isfCmsService'
import { alertSuccess, alertError } from '@/Composables/useAlert'
import LoadingIndicator from '@/Pages/Cms/components/shared/LoadingIndicator.vue'
import ErrorMessage from '@/Pages/Cms/components/shared/ErrorMessage.vue'
import CmsFormHeader from '@/Pages/Cms/components/shared/CmsFormHeader.vue'
import {
  Input,
  Badge,
  Card,
  CardHeader,
  CardTitle,
  CardDescription,
  CardContent,
} from '@/Components/UI'
import IconComponent from '@/Components/IconComponent/IconComponent.vue'

defineOptions({ layout: CmsLayout })

const props = defineProps({
  id: { type: Number, default: null }
})

const isEdit = computed(() => Boolean(props.id))

const loading = ref(Boolean(props.id))
const loadError = ref('')
const saving = ref(false)

const articleOptions = ref([])
const articleSearch = ref('')
const articlePage = ref(1)
const articleLastPage = ref(1)
const articleTotal = ref(0)
const articleLoading = ref(false)
const articleLoadingMore = ref(false)
const existingHotNewsIds = ref(new Set())
const existingHotNewsUrls = ref(new Set())
let articleSearchTimer = null

// Multiple selected articles for create; single replacement for edit
const selectedArticles = ref([])

function normalizePath(val) {
  return String(val || '').trim().toLowerCase().replace(/\/+$/, '')
}

function formatCategoryLabel(cat) {
  const key = String(cat || '').trim().toLowerCase()
  if (key === 'politik') return 'Politik'
  if (key === 'hukum' || key === 'ruu') return 'Hukum'
  if (key === 'kebijakan' || key === 'ekonomi') return 'Kebijakan Publik'
  if (key === 'opini' || key === 'opini-publik') return 'Opini Publik'
  return cat ? String(cat) : 'Berita Utama'
}

function buildArticleUrl(article) {
  if (article?.link_url) return article.link_url
  const rawCat = String(article?.category || 'kebijakan').trim().toLowerCase()
  const cat = rawCat === 'ekonomi' ? 'kebijakan' : (rawCat === 'ruu' ? 'hukum' : rawCat)
  return `/artikel/${cat}/${article?.slug || article?.id}`
}

function formatPublishedDate(val) {
  if (!val) return new Date().toLocaleDateString('id-ID', { day: '2-digit', month: 'short', year: 'numeric' })
  try {
    return new Date(val).toLocaleDateString('id-ID', { day: '2-digit', month: 'short', year: 'numeric' })
  } catch {
    return String(val)
  }
}

async function fetchArticles({ reset = false } = {}) {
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
      q: articleSearch.value.trim() || undefined,
    })
    const rows = Array.isArray(res?.data) ? res.data : (Array.isArray(res) ? res : [])
    const meta = res?.meta || {}
    articleLastPage.value = Number(meta.last_page ?? res?.last_page) || 1
    articleTotal.value = Number(meta.total ?? res?.total) || rows.length

    if (reset) {
      articleOptions.value = rows
    } else {
      const existingIds = new Set(articleOptions.value.map((a) => a.id))
      articleOptions.value = [...articleOptions.value, ...rows.filter((r) => !existingIds.has(r.id))]
    }
  } catch {
    if (reset) articleOptions.value = []
  } finally {
    articleLoading.value = false
    articleLoadingMore.value = false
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

function isAlreadyInHotNews(art) {
  if (isEdit.value) return false
  if (art?.id != null && existingHotNewsIds.value.has(Number(art.id))) return true
  const url = normalizePath(buildArticleUrl(art))
  return url ? existingHotNewsUrls.value.has(url) : false
}

function isArticleSelected(art) {
  return selectedArticles.value.some((s) => Number(s.id) === Number(art.id) || (art.to && s.to === buildArticleUrl(art)))
}

function toggleArticle(art) {
  if (isAlreadyInHotNews(art)) return
  const mapped = {
    id: art.id,
    title: art.title,
    category: formatCategoryLabel(art.category),
    tags: Array.isArray(art.tags) ? art.tags : [],
    to: buildArticleUrl(art),
    published_at: formatPublishedDate(art.published_at),
  }

  if (isEdit.value) {
    selectedArticles.value = [mapped]
    return
  }

  if (isArticleSelected(art)) {
    selectedArticles.value = selectedArticles.value.filter((s) => Number(s.id) !== Number(art.id))
  } else {
    selectedArticles.value = [...selectedArticles.value, mapped]
  }
}

function onArticleListScroll(e) {
  const el = e?.target
  if (!el || articleLoading.value || articleLoadingMore.value || articlePage.value >= articleLastPage.value) return
  if (el.scrollTop + el.clientHeight >= el.scrollHeight - 40) {
    loadMoreArticles()
  }
}

async function fetchExistingHotNews() {
  if (isEdit.value) return
  try {
    const res = await cmsResources.hotNews.list({ page: 1, per_page: 200 })
    const rows = Array.isArray(res?.data) ? res.data : (Array.isArray(res) ? res : [])
    const ids = new Set()
    const urls = new Set()
    for (const row of rows) {
      if (row?.article_id != null) ids.add(Number(row.article_id))
      const u1 = normalizePath(row?.to)
      const u2 = normalizePath(row?.url)
      if (u1) urls.add(u1)
      if (u2) urls.add(u2)
    }
    existingHotNewsIds.value = ids
    existingHotNewsUrls.value = urls
  } catch {
    // Abaikan jika gagal memuat daftar existing
  }
}

async function loadExisting() {
  if (!props.id) return
  loading.value = true
  loadError.value = ''
  try {
    const data = await cmsResources.hotNews.get(props.id)
    if (data) {
      selectedArticles.value = [{
        id: data.article_id || data.id,
        title: data.title || '',
        category: data.category || 'Berita Utama',
        tags: Array.isArray(data.tags) ? data.tags : [],
        to: data.to || data.url || '/beranda',
        published_at: data.published_at || formatPublishedDate(null),
      }]
    }
  } catch (err) {
    loadError.value = errorMessage(err, 'Gagal memuat data Hot News.')
  } finally {
    loading.value = false
  }
}

async function handleSave() {
  if (selectedArticles.value.length === 0) {
    alertError('Pilih minimal 1 artikel terlebih dahulu.')
    return
  }

  saving.value = true
  try {
    if (isEdit.value) {
      const picked = selectedArticles.value[0]
      await cmsResources.hotNews.update(props.id, {
        article_id: picked.id || null,
        title: picked.title,
        to: picked.to,
        url: picked.to,
        category: picked.category,
        tags: picked.tags,
        published_at: picked.published_at,
        status: 'terbit',
      })
      alertSuccess('Hot News berhasil diperbarui.')
    } else {
      await cmsResources.hotNews.create({
        article_ids: selectedArticles.value.map((s) => Number(s.id)).filter(Boolean),
        status: 'terbit',
      })
      alertSuccess(`${selectedArticles.value.length} Hot News berhasil ditambahkan.`)
    }
    router.visit('/cms/hot-news')
  } catch (err) {
    alertError(errorMessage(err, 'Gagal menyimpan Hot News.'))
  } finally {
    saving.value = false
  }
}

onMounted(async () => {
  await Promise.all([fetchArticles({ reset: true }), fetchExistingHotNews(), loadExisting()])
})
</script>

<template>
  <Head :title="(isEdit ? 'Edit Hot News' : 'Tambah Hot News') + ' — Indonesia Strategy Forum'" />

  <div class="p-4 sm:p-6 space-y-6 w-full">
    <CmsFormHeader
      back-href="/cms/hot-news"
      :title="isEdit ? 'Edit Hot News' : 'Tambah Hot News Baru'"
      :subtitle="isEdit ? `Pilih artikel pengganti untuk Hot News #${props.id}` : 'Pilih satu atau beberapa artikel terbit untuk ditampilkan di ticker Hot News Beranda.'"
      save-label="Simpan Hot News"
      :saving="saving"
      @save="handleSave"
    />

    <LoadingIndicator v-if="loading" class="py-12" />
    <ErrorMessage v-else-if="loadError" :message="loadError" @retry="loadExisting" />

    <div v-else class="space-y-4">
      <!-- Opsi Pilih Artikel (Multiple Checkbox + Search Judul & Tags + Auto Load More Scroll) -->
      <Card class="border-border shadow-sm">
        <CardHeader class="pb-3 flex flex-row items-center justify-between gap-2">
          <div>
            <CardTitle class="text-sm sm:text-base font-semibold flex items-center gap-2 text-foreground">
              <IconComponent name="Sparkles" :size="16" class="text-red-500" />
              <span>Pilih dari Artikel Terbit</span>
              <Badge v-if="selectedArticles.length > 0" class="bg-red-500/10 text-red-600 dark:text-red-400 border border-red-500/20 text-[11px] font-medium">
                {{ selectedArticles.length }} Dipilih
              </Badge>
            </CardTitle>
            <CardDescription class="text-xs mt-0.5">
              {{ isEdit
                ? 'Pilih artikel pengganti untuk item Hot News ini. Anda dapat mencari berdasarkan judul maupun tags.'
                : 'Centang satu atau beberapa artikel (multiple select). Artikel yang sudah ada di Hot News otomatis tercentang dan terkunci.' }}
            </CardDescription>
          </div>
        </CardHeader>

        <CardContent class="space-y-3">
          <!-- Search Input -->
          <div class="relative">
            <IconComponent
              name="Search"
              :size="14"
              class="absolute left-3 top-1/2 -translate-y-1/2 text-muted-foreground pointer-events-none"
            />
            <Input
              v-model="articleSearch"
              @input="onArticleSearchInput"
              placeholder="Cari judul atau tag artikel..."
              class="h-9 pl-8 pr-8 text-xs bg-background"
            />
            <button
              v-if="articleSearch"
              type="button"
              @click="articleSearch = ''; fetchArticles({ reset: true })"
              class="absolute right-2.5 top-1/2 -translate-y-1/2 text-muted-foreground hover:text-foreground cursor-pointer"
              aria-label="Hapus pencarian"
            >
              <IconComponent name="X" :size="13" />
            </button>
          </div>

          <!-- List of Articles (Scroll-triggered Auto Load More, 10 per load) -->
          <div
            @scroll="onArticleListScroll"
            class="max-h-96 overflow-y-auto rounded-lg border border-border bg-background divide-y divide-border/60"
          >
            <div v-if="articleLoading && articleOptions.length === 0" class="px-4 py-8 text-center text-xs text-muted-foreground">
              Memuat artikel terbit...
            </div>
            <div v-else-if="articleOptions.length === 0" class="px-4 py-8 text-center text-xs text-muted-foreground">
              Tidak ada artikel terbit yang cocok.
            </div>
            <label
              v-for="art in articleOptions"
              :key="art.id"
              :class="[
                'flex items-center gap-3 px-3.5 py-3 transition-colors select-none',
                isAlreadyInHotNews(art)
                  ? 'bg-muted/30 opacity-70 cursor-not-allowed'
                  : 'hover:bg-muted/40 cursor-pointer',
              ]"
            >
              <input
                type="checkbox"
                :checked="isArticleSelected(art) || isAlreadyInHotNews(art)"
                :disabled="isAlreadyInHotNews(art)"
                @change="toggleArticle(art)"
                class="h-4 w-4 shrink-0 rounded border-input text-red-600 focus:ring-red-500 cursor-pointer disabled:cursor-not-allowed disabled:opacity-70"
              />
              <div class="min-w-0 flex-1 space-y-1.5">
                <div class="flex items-center justify-between gap-2">
                  <span class="text-xs sm:text-sm font-medium text-foreground leading-snug">
                    {{ art.title }}
                  </span>
                  <div class="flex items-center gap-1.5 shrink-0">
                    <span
                      v-if="art.category"
                      class="rounded bg-muted px-1.5 py-0.5 text-[10px] font-semibold uppercase tracking-wide text-muted-foreground border border-border"
                    >
                      {{ formatCategoryLabel(art.category) }}
                    </span>
                  </div>
                </div>
                <div class="text-[11px] text-muted-foreground">
                  Tanggal Publish: {{ formatPublishedDate(art.published_at) }}
                </div>
                <div v-if="art.tags && art.tags.length > 0" class="flex flex-wrap items-center gap-1">
                  <span
                    v-for="tag in art.tags.slice(0, 10)"
                    :key="tag.id || tag.slug"
                    class="inline-flex items-center px-1.5 py-0.2 rounded text-[10px] font-medium bg-red-500/10 text-red-600 dark:text-red-300 border border-red-500/20"
                  >
                    #{{ tag.name }}
                  </span>
                  <span
                    v-if="art.tags.length > 10"
                    class="inline-flex items-center px-1.5 py-0.2 rounded text-[10px] font-semibold bg-muted text-muted-foreground border border-border"
                  >
                    +{{ art.tags.length - 10 }} more
                  </span>
                </div>
              </div>
            </label>

            <div
              v-if="articleLoadingMore"
              class="px-3.5 py-2.5 bg-muted/20 text-center text-xs text-muted-foreground"
            >
              Memuat artikel lainnya...
            </div>
          </div>
        </CardContent>
      </Card>
    </div>
  </div>
</template>
