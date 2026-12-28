<script setup>
import { ref, computed, onMounted, watch } from 'vue'
import { cmsResources } from '@/api/services/isfCmsService'
import { Input } from '@/Components/UI'
import IconComponent from '@/Components/IconComponent/IconComponent.vue'

/**
 * ArticleMultiSelect — Komponen multiple checkbox dengan pencarian & infinite scroll
 * (default 10 artikel per muatan) untuk menautkan artikel ISF (mis. Tab Berita & Aktivitas Sosok).
 *
 * v-model: Array<{ title: string, to: string, publishedAt: string, relativeLabel?: string }>
 */
const props = defineProps({
  modelValue: {
    type: Array,
    default: () => []
  },
  placeholder: {
    type: String,
    default: 'Cari judul artikel...'
  },
  perPage: {
    type: Number,
    default: 10
  },
  maxSelected: {
    type: Number,
    default: 0
  },
  category: {
    type: String,
    default: ''
  }
})

const emit = defineEmits(['update:modelValue'])

const articles = ref([])
const searchQuery = ref('')
const currentPage = ref(1)
const lastPage = ref(1)
const totalArticles = ref(0)
const loading = ref(false)
const loadingMore = ref(false)
const loadError = ref('')

let searchTimer = null
let fetchRequestSeq = 0

function deduplicateArticlesById(rows = []) {
  const seen = new Set()
  const out = []
  for (const row of rows) {
    if (!row || typeof row !== 'object') continue
    const key = row.id !== undefined && row.id !== null ? `id:${row.id}` : `url:${buildArticleLink(row)}|${String(row.title || '').trim().toLowerCase()}`
    if (seen.has(key)) continue
    seen.add(key)
    out.push(row)
  }
  return out
}

const selectedList = computed(() => (Array.isArray(props.modelValue) ? props.modelValue : []))

function buildArticleLink(article) {
  if (article?.link_url) return article.link_url
  const cat = article?.category || 'kebijakan'
  return `/artikel/${cat}/${article?.slug || article?.id}`
}

function toRelatedArticlePayload(article) {
  return {
    id: article.id,
    title: article.title || '',
    to: buildArticleLink(article),
    publishedAt: article.published_at ? String(article.published_at).slice(0, 10) : new Date().toISOString().slice(0, 10),
    relativeLabel: ''
  }
}

function isSelected(article) {
  const link = buildArticleLink(article)
  const titleNorm = String(article.title || '').trim().toLowerCase()
  return selectedList.value.some(
    (item) => (article.id && Number(item?.id) === Number(article.id))
      || item?.to === link
      || String(item?.title || '').trim().toLowerCase() === titleNorm
  )
}

function toggleArticle(article) {
  const link = buildArticleLink(article)
  const titleNorm = String(article.title || '').trim().toLowerCase()
  const exists = isSelected(article)

  if (exists) {
    emit(
      'update:modelValue',
      selectedList.value.filter(
        (item) => !(article.id && Number(item?.id) === Number(article.id))
          && item?.to !== link
          && String(item?.title || '').trim().toLowerCase() !== titleNorm
      )
    )
  } else if (props.maxSelected === 1) {
    emit('update:modelValue', [toRelatedArticlePayload(article)])
  } else {
    emit('update:modelValue', [...selectedList.value, toRelatedArticlePayload(article)])
  }
}

function removeSelected(index) {
  const next = [...selectedList.value]
  next.splice(index, 1)
  emit('update:modelValue', next)
}

async function fetchArticles({ reset = false } = {}) {
  const reqSeq = ++fetchRequestSeq
  if (reset) {
    currentPage.value = 1
    loading.value = true
  } else {
    loadingMore.value = true
  }
  loadError.value = ''

  try {
    if (typeof cmsResources?.artikel?.list !== 'function') {
      if (reqSeq !== fetchRequestSeq) return
      articles.value = []
      totalArticles.value = 0
      lastPage.value = 1
      return
    }
    const res = await cmsResources.artikel.list({
      page: currentPage.value,
      per_page: props.perPage,
      status: 'terbit',
      category: props.category ? String(props.category).trim().toLowerCase() : undefined,
      q: searchQuery.value.trim() || undefined
    })

    if (reqSeq !== fetchRequestSeq) return

    const rawRows = Array.isArray(res?.data) ? res.data : (Array.isArray(res) ? res : [])
    const rows = deduplicateArticlesById(rawRows)
    const meta = res?.meta || {}
    lastPage.value = Number(meta.last_page ?? res?.last_page) || 1
    totalArticles.value = Number(meta.total ?? res?.total) || rows.length

    if (reset) {
      articles.value = rows
    } else {
      const existingIds = new Set(articles.value.map((a) => a.id))
      const appended = rows.filter((a) => !existingIds.has(a.id))
      articles.value = [...articles.value, ...appended]
    }
  } catch (err) {
    if (reqSeq !== fetchRequestSeq) return
    loadError.value = 'Gagal memuat daftar artikel.'
  } finally {
    if (reqSeq === fetchRequestSeq) {
      loading.value = false
      loadingMore.value = false
    }
  }
}

function onSearchInput() {
  clearTimeout(searchTimer)
  searchTimer = setTimeout(() => {
    fetchArticles({ reset: true })
  }, 250)
}

function clearSearch() {
  searchQuery.value = ''
  fetchArticles({ reset: true })
}

function onListScroll(e) {
  const el = e?.target
  if (!el || loading.value || loadingMore.value) return
  if (currentPage.value >= lastPage.value) return

  const nearBottom = el.scrollTop + el.clientHeight >= el.scrollHeight - 40
  if (nearBottom) {
    currentPage.value += 1
    fetchArticles({ reset: false })
  }
}

function formatDateDisplay(val) {
  if (!val) return '-'
  const iso = String(val).slice(0, 10)
  const parts = iso.split('-')
  if (parts.length === 3) {
    return `${parts[2]}/${parts[1]}/${parts[0]}`
  }
  return iso
}

onMounted(() => {
  fetchArticles({ reset: true })
})

watch(
  () => props.category,
  () => {
    fetchArticles({ reset: true })
  }
)
</script>

<template>
  <div class="space-y-3 rounded-lg border border-border bg-card p-3.5">
    <!-- Daftar Artikel Terpilih -->
    <div v-if="selectedList.length > 0" class="space-y-1.5">
      <div class="text-[11px] font-semibold text-muted-foreground uppercase tracking-wider">
        Artikel Terpilih ({{ selectedList.length }})
      </div>
      <div class="flex flex-wrap gap-1.5">
        <span
          v-for="(item, idx) in selectedList"
          :key="`${item.to}-${idx}`"
          class="inline-flex items-center gap-1.5 rounded-md bg-muted px-2 py-1 text-xs font-medium text-foreground border border-border max-w-full"
        >
          <span class="truncate max-w-[260px]">{{ item.title }}</span>
          <button
            type="button"
            @click="removeSelected(idx)"
            class="text-muted-foreground hover:text-destructive transition-colors cursor-pointer shrink-0"
            :aria-label="`Hapus ${item.title}`"
          >
            <IconComponent name="X" :size="12" />
          </button>
        </span>
      </div>
    </div>

    <!-- Search Input -->
    <div class="relative">
      <IconComponent
        name="Search"
        :size="14"
        class="absolute left-3 top-1/2 -translate-y-1/2 text-muted-foreground pointer-events-none"
      />
      <Input
        v-model="searchQuery"
        @input="onSearchInput"
        :placeholder="placeholder"
        class="h-9 pl-8 pr-8 text-xs"
      />
      <button
        v-if="searchQuery"
        type="button"
        @click="clearSearch"
        class="absolute right-2.5 top-1/2 -translate-y-1/2 text-muted-foreground hover:text-foreground cursor-pointer"
        aria-label="Hapus pencarian artikel"
      >
        <IconComponent name="X" :size="13" />
      </button>
    </div>

    <!-- Scrollable Checkbox List with Infinite Scroll -->
    <div
      @scroll="onListScroll"
      class="max-h-72 overflow-y-auto rounded-md border border-border bg-background divide-y divide-border/60"
    >
      <div v-if="loading && articles.length === 0" class="p-6 text-center text-xs text-muted-foreground">
        Memuat daftar artikel...
      </div>

      <div v-else-if="loadError" class="p-6 text-center text-xs text-destructive space-y-2">
        <p>{{ loadError }}</p>
        <button
          type="button"
          @click="fetchArticles({ reset: true })"
          class="underline font-semibold cursor-pointer"
        >
          Coba Lagi
        </button>
      </div>

      <div v-else-if="articles.length === 0" class="p-6 text-center text-xs text-muted-foreground">
        Tidak ada artikel terbit yang cocok dengan pencarian.
      </div>

      <template v-else>
        <label
          v-for="art in articles"
          :key="art.id"
          class="flex items-start gap-2.5 px-3 py-2.5 hover:bg-accent/60 transition-colors cursor-pointer select-none"
        >
          <input
            type="checkbox"
            :checked="isSelected(art)"
            @change="toggleArticle(art)"
            class="mt-0.5 h-4 w-4 shrink-0 rounded border-input text-primary focus:ring-ring"
          />
          <div class="min-w-0 flex-1">
            <div class="text-xs font-semibold text-foreground line-clamp-2 leading-snug">
              {{ art.title }}
            </div>
            <div class="flex flex-wrap items-center gap-2 mt-1 text-[10px] text-muted-foreground">
              <span v-if="art.category" class="uppercase font-semibold text-primary">
                {{ art.category }}
              </span>
              <span v-if="art.subcategory">• {{ art.subcategory }}</span>
              <span v-if="art.published_at">• {{ formatDateDisplay(art.published_at) }}</span>
            </div>
            <div v-if="Array.isArray(art.tags) && art.tags.length > 0" class="flex flex-wrap gap-1 mt-1">
              <span
                v-for="tag in art.tags"
                :key="tag.id"
                class="inline-flex items-center rounded bg-muted px-1.5 py-0.5 text-[10px] font-medium text-foreground/80 border border-border/60"
              >
                #{{ tag.name }}
              </span>
            </div>
          </div>
        </label>

        <div v-if="loadingMore" class="py-2.5 text-center text-[11px] text-muted-foreground">
          Memuat artikel lainnya...
        </div>
      </template>
    </div>

    <div class="flex items-center justify-between text-[11px] text-muted-foreground">
      <span>Menampilkan {{ articles.length }} dari {{ totalArticles }} artikel terbit</span>
      <span v-if="currentPage < lastPage">Gulir ke bawah untuk memuat lebih banyak</span>
    </div>
  </div>
</template>
