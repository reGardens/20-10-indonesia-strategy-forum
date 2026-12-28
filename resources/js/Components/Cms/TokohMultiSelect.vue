<script setup>
import { ref, computed, watch, onMounted } from 'vue'
import { cmsResources } from '@/api/services/isfCmsService'
import { tokohFocalPosition } from '@/Utils/tokohFocal'
import { Input } from '@/Components/UI'
import IconComponent from '@/Components/IconComponent/IconComponent.vue'

/**
 * TokohMultiSelect — Komponen multiple checkbox dengan pencarian & infinite scroll
 * (default 10 tokoh per muatan) yang mengambil data dari tabel master Sosok
 * untuk menautkan Sosok Terkait pada Form Artikel.
 *
 * v-model: Array<number> (daftar ID tokoh terpilih)
 */
const props = defineProps({
  modelValue: {
    type: Array,
    default: () => []
  },
  placeholder: {
    type: String,
    default: 'Cari nama atau jabatan tokoh...'
  },
  perPage: {
    type: Number,
    default: 10
  },
  optionsResource: {
    type: String,
    default: 'artikel'
  }
})

const emit = defineEmits(['update:modelValue', 'edit-tokoh', 'delete-tokoh', 'selection-change'])

const tokohList = ref([])
const tokohMetaById = ref({})
const searchQuery = ref('')
const currentPage = ref(1)
const lastPage = ref(1)
const totalTokoh = ref(0)
const loading = ref(false)
const loadingMore = ref(false)
const loadError = ref('')

let searchTimer = null
let tokohFetchSeq = 0

function deduplicateTokohById(rows = []) {
  const seen = new Set()
  const out = []
  for (const row of rows) {
    const id = Number(row?.id)
    if (!Number.isInteger(id) || id <= 0 || seen.has(id)) continue
    seen.add(id)
    out.push(row)
  }
  return out
}

const selectedIds = computed(() =>
  Array.isArray(props.modelValue)
    ? Array.from(new Set(props.modelValue.map((v) => Number(v)).filter((v) => Number.isInteger(v) && v > 0)))
    : []
)

const selectedItems = computed(() =>
  selectedIds.value.map((id) => {
    const meta = tokohMetaById.value[id]
    return meta || { id, name: `Sosok #${id}`, slug: '', position: '', status: 'terbit' }
  })
)

function rememberTokohRows(rows = []) {
  if (!Array.isArray(rows) || rows.length === 0) return
  const next = { ...tokohMetaById.value }
  for (const row of rows) {
    const id = Number(row?.id)
    if (Number.isInteger(id) && id > 0) {
      next[id] = row
    }
  }
  tokohMetaById.value = next
}

async function fetchOptionsRequest(params) {
  if (typeof cmsResources?.[props.optionsResource]?.tokohOptions === 'function') {
    return cmsResources[props.optionsResource].tokohOptions(params)
  }
  if (typeof cmsResources?.artikel?.tokohOptions === 'function') {
    return cmsResources.artikel.tokohOptions(params)
  }
  if (typeof cmsResources?.tokoh?.list === 'function') {
    return cmsResources.tokoh.list(params)
  }
  return { data: [], total: 0, last_page: 1 }
}

watch(
  selectedItems,
  (items) => {
    emit('selection-change', items)
  },
  { immediate: true }
)

async function hydrateMissingSelectedIds() {
  const missing = selectedIds.value.filter((id) => !tokohMetaById.value[id])
  if (missing.length === 0) return
  try {
    const res = await fetchOptionsRequest({ ids: missing.join(','), per_page: Math.max(missing.length, 10) })
    const rows = Array.isArray(res?.data) ? res.data : (Array.isArray(res) ? res : [])
    rememberTokohRows(rows)
  } catch {
    // Fallback tetap tampilkan ID jika gagal memuat metadata
  }
}

function isSelected(tokoh) {
  const id = Number(tokoh?.id)
  return selectedIds.value.includes(id)
}

function toggleTokoh(tokoh) {
  const id = Number(tokoh?.id)
  if (!Number.isInteger(id) || id <= 0) return
  rememberTokohRows([tokoh])

  if (isSelected(tokoh)) {
    emit('update:modelValue', selectedIds.value.filter((item) => item !== id))
  } else {
    emit('update:modelValue', [...selectedIds.value, id])
  }
}

function removeSelected(id) {
  emit('update:modelValue', selectedIds.value.filter((item) => item !== Number(id)))
}

async function fetchTokoh({ reset = false } = {}) {
  const reqSeq = ++tokohFetchSeq
  if (reset) {
    currentPage.value = 1
    loading.value = true
  } else {
    loadingMore.value = true
  }
  loadError.value = ''

  try {
    const res = await fetchOptionsRequest({
      page: currentPage.value,
      per_page: props.perPage,
      q: searchQuery.value.trim() || undefined
    })

    if (reqSeq !== tokohFetchSeq) return

    const rawRows = Array.isArray(res?.data) ? res.data : (Array.isArray(res) ? res : [])
    const rows = deduplicateTokohById(rawRows)
    const meta = res?.meta || {}
    lastPage.value = Number(meta.last_page ?? res?.last_page) || 1
    totalTokoh.value = Number(meta.total ?? res?.total) || rows.length

    rememberTokohRows(rows)

    if (reset) {
      tokohList.value = rows
    } else {
      const existingIds = new Set(tokohList.value.map((t) => Number(t.id)))
      const appended = rows.filter((t) => !existingIds.has(Number(t.id)))
      tokohList.value = [...tokohList.value, ...appended]
    }
  } catch {
    if (reqSeq !== tokohFetchSeq) return
    loadError.value = 'Gagal memuat daftar master Sosok.'
  } finally {
    if (reqSeq === tokohFetchSeq) {
      loading.value = false
      loadingMore.value = false
    }
  }
}

function onSearchInput() {
  clearTimeout(searchTimer)
  searchTimer = setTimeout(() => {
    fetchTokoh({ reset: true })
  }, 250)
}

function clearSearch() {
  searchQuery.value = ''
  fetchTokoh({ reset: true })
}

function onListScroll(e) {
  const el = e?.target
  if (!el || loading.value || loadingMore.value) return
  if (currentPage.value >= lastPage.value) return

  const nearBottom = el.scrollTop + el.clientHeight >= el.scrollHeight - 40
  if (nearBottom) {
    currentPage.value += 1
    fetchTokoh({ reset: false })
  }
}

watch(
  selectedIds,
  () => {
    hydrateMissingSelectedIds()
  },
  { immediate: true }
)

function addCreatedTokoh(tokoh) {
  const id = Number(tokoh?.id)
  if (!Number.isInteger(id) || id <= 0) return
  rememberTokohRows([tokoh])
  if (!tokohList.value.some((t) => Number(t.id) === id)) {
    tokohList.value = [tokoh, ...tokohList.value]
  }
  if (!selectedIds.value.includes(id)) {
    emit('update:modelValue', [...selectedIds.value, id])
  }
}

function updateTokohItem(tokoh) {
  const id = Number(tokoh?.id)
  if (!Number.isInteger(id) || id <= 0) return
  rememberTokohRows([tokoh])
  tokohList.value = tokohList.value.map((t) => (Number(t.id) === id ? { ...t, ...tokoh } : t))
}

function removeDeletedTokoh(tokohId) {
  const id = Number(tokohId)
  if (!Number.isInteger(id) || id <= 0) return
  const nextMeta = { ...tokohMetaById.value }
  delete nextMeta[id]
  tokohMetaById.value = nextMeta
  tokohList.value = tokohList.value.filter((t) => Number(t.id) !== id)
  if (selectedIds.value.includes(id)) {
    emit('update:modelValue', selectedIds.value.filter((item) => item !== id))
  }
}

defineExpose({ addCreatedTokoh, updateTokohItem, removeDeletedTokoh, refresh: () => fetchTokoh({ reset: true }) })

onMounted(() => {
  fetchTokoh({ reset: true })
})
</script>

<template>
  <div class="space-y-3 rounded-lg border border-border bg-card p-3.5">
    <!-- Daftar Sosok Terpilih -->
    <div v-if="selectedItems.length > 0" class="space-y-1.5">
      <div class="text-[11px] font-semibold text-muted-foreground uppercase tracking-wider">
        Sosok Terpilih ({{ selectedItems.length }})
      </div>
      <div class="flex flex-wrap gap-1.5">
        <span
          v-for="item in selectedItems"
          :key="item.id"
          class="inline-flex items-center gap-1.5 rounded-md bg-muted px-2 py-1 text-xs font-medium text-foreground border border-border max-w-full"
        >
          <span class="truncate max-w-[260px]">{{ item.name }}</span>
          <span
            v-if="item.status && item.status !== 'terbit'"
            class="text-[10px] font-normal text-amber-600 dark:text-amber-400"
          >
            ({{ item.status }})
          </span>
          <button
            type="button"
            @click="removeSelected(item.id)"
            class="inline-flex items-center justify-center text-muted-foreground hover:text-destructive transition-colors cursor-pointer shrink-0"
            title="Lepas dari artikel"
            :aria-label="`Hapus ${item.name}`"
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
        aria-label="Hapus pencarian tokoh"
      >
        <IconComponent name="X" :size="13" />
      </button>
    </div>

    <!-- Scrollable Checkbox List with Infinite Scroll -->
    <div
      @scroll="onListScroll"
      class="max-h-72 overflow-y-auto rounded-md border border-border bg-background divide-y divide-border/60"
    >
      <div v-if="loading && tokohList.length === 0" class="p-6 text-center text-xs text-muted-foreground">
        Memuat daftar tokoh...
      </div>

      <div v-else-if="loadError" class="p-6 text-center text-xs text-destructive space-y-2">
        <p>{{ loadError }}</p>
        <button
          type="button"
          @click="fetchTokoh({ reset: true })"
          class="underline font-semibold cursor-pointer"
        >
          Coba Lagi
        </button>
      </div>

      <div v-else-if="tokohList.length === 0" class="p-6 text-center text-xs text-muted-foreground">
        Tidak ada tokoh pada master Sosok yang cocok dengan pencarian.
      </div>

      <template v-else>
        <label
          v-for="tokoh in tokohList"
          :key="tokoh.id"
          class="flex items-center gap-2.5 px-3 py-2.5 hover:bg-accent/60 transition-colors cursor-pointer select-none"
        >
          <input
            type="checkbox"
            :checked="isSelected(tokoh)"
            @change="toggleTokoh(tokoh)"
            class="h-4 w-4 shrink-0 rounded border-input text-primary focus:ring-ring"
          />
          <div class="w-8 aspect-[4/5] rounded-md overflow-hidden bg-muted border border-border shrink-0 flex items-center justify-center">
            <img
              v-if="tokoh.photo_url"
              :src="tokoh.photo_url"
              :alt="tokoh.name"
              :style="{ objectPosition: tokohFocalPosition(tokoh) }"
              class="w-full h-full object-cover"
              loading="lazy"
            />
            <IconComponent v-else name="User" :size="14" class="text-muted-foreground" />
          </div>
          <div class="min-w-0 flex-1">
            <div class="flex items-center gap-1.5 flex-wrap">
              <span class="text-xs font-semibold text-foreground leading-snug">
                {{ tokoh.name }}
              </span>
              <span
                v-if="tokoh.status && tokoh.status !== 'terbit'"
                class="px-1.5 py-0.5 rounded text-[9px] font-semibold uppercase bg-amber-500/10 text-amber-700 dark:text-amber-300 border border-amber-500/30"
              >
                {{ tokoh.status }}
              </span>
            </div>
            <div class="flex flex-wrap items-center gap-1.5 mt-0.5 text-[10px] text-muted-foreground">
              <span v-if="tokoh.position" class="truncate max-w-full">{{ tokoh.position }}</span>
              <span v-if="tokoh.role_category" class="uppercase font-semibold text-primary">
                • {{ tokoh.role_category.replace(/-/g, ' ') }}
              </span>
            </div>
          </div>
          <div v-if="tokoh.is_quick_created" class="flex items-center justify-center gap-1 shrink-0 self-center" @click.stop.prevent>
            <button
              type="button"
              @click.stop.prevent="emit('edit-tokoh', tokoh)"
              class="inline-flex items-center justify-center p-1.5 rounded border border-border bg-background text-muted-foreground hover:text-blue-600 hover:border-blue-500/50 transition-colors cursor-pointer"
              title="Edit sosok cepat"
              :aria-label="`Edit ${tokoh.name}`"
            >
              <IconComponent name="Edit" :size="12" />
            </button>
            <button
              type="button"
              @click.stop.prevent="emit('delete-tokoh', tokoh)"
              class="inline-flex items-center justify-center p-1.5 rounded border border-red-500/30 bg-background text-red-500 hover:bg-red-500/10 hover:text-red-600 transition-colors cursor-pointer"
              title="Hapus permanen sosok cepat"
              :aria-label="`Hapus permanen ${tokoh.name}`"
            >
              <IconComponent name="Trash" :size="12" />
            </button>
          </div>
        </label>

        <div v-if="loadingMore" class="py-2.5 text-center text-[11px] text-muted-foreground">
          Memuat tokoh lainnya...
        </div>
      </template>
    </div>

    <div class="flex items-center justify-between text-[11px] text-muted-foreground">
      <span>Menampilkan {{ tokohList.length }} dari {{ totalTokoh }} tokoh</span>
      <span v-if="currentPage < lastPage">Gulir ke bawah untuk memuat lebih banyak</span>
    </div>
  </div>
</template>
