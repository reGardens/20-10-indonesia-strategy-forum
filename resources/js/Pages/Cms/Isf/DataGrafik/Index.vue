<script setup>
import { useCmsPagination } from '@/Composables/useCmsPagination'
import { useFeaturePermission } from '@/Composables/useFeaturePermission'
import { ref, computed, onMounted } from 'vue'
import { Head, Link } from '@inertiajs/vue3'
import CmsLayout from '@/Layouts/CmsLayout.vue'
import { cmsResources } from '@/api/services/isfCmsService'
import { confirmDelete, alertSuccess, alertError } from '@/Composables/useAlert'
import StatusBadge from '@/Pages/Cms/components/shared/StatusBadge.vue'
import LiveBadge from '@/Pages/Cms/components/shared/LiveBadge.vue'
import LoadingIndicator from '@/Pages/Cms/components/shared/LoadingIndicator.vue'
import ErrorMessage from '@/Pages/Cms/components/shared/ErrorMessage.vue'
import {
  Button,
  Input,
  Badge,
  Table,
  TableHeader,
  TableBody,
  TableRow,
  TableHead,
  TableCell,
  FilterSelect
} from '@/Components/UI'
import IconComponent from '@/Components/IconComponent/IconComponent.vue'

defineOptions({ layout: CmsLayout })

const { canCreate, canEdit, canDelete } = useFeaturePermission('data_grafik')

const items = ref([])
const currentPage = useCmsPagination('/cms/data-grafik')
const perPage = ref(10)
const liveId = ref(null)
const loading = ref(true)
const errorMsg = ref('')
const reordering = ref(false)

const search = ref('')
const statusFilter = ref('')
let searchTimeout = null

const isFiltered = computed(() => Boolean(search.value || statusFilter.value))

const paginatedItems = computed(() => {
  const start = (currentPage.value - 1) * perPage.value
  return items.value.slice(start, start + perPage.value)
})

async function loadData() {
  loading.value = true
  errorMsg.value = ''
  try {
    const res = await cmsResources.dataGrafik.list({
      per_page: 500,
      q: search.value || undefined,
      status: statusFilter.value || undefined
    })
    const list = res.data || []
    items.value = [...list].sort((a, b) => (Number(a.order) || 0) - (Number(b.order) || 0))
    liveId.value = res.live_id || null
  } catch (err) {
    errorMsg.value = err?.response?.data?.message || 'Gagal memuat daftar data grafik.'
  } finally {
    loading.value = false
  }
}

function onSearchInput() {
  clearTimeout(searchTimeout)
  searchTimeout = setTimeout(() => {
    currentPage.value = 1
    loadData()
  }, 350)
}

function onStatusChange(val) {
  statusFilter.value = val
  currentPage.value = 1
  loadData()
}

async function moveOrder(index, direction) {
  const targetIndex = index + direction
  if (targetIndex < 0 || targetIndex >= items.value.length) return
  if (reordering.value) return

  if (isFiltered.value) {
    alertError('Harap reset pencarian dan filter status untuk mengubah urutan.')
    return
  }

  reordering.value = true
  const original = [...items.value]

  try {
    const updated = [...items.value]
    const temp = updated[index]
    updated[index] = updated[targetIndex]
    updated[targetIndex] = temp

    updated.forEach((it, idx) => {
      it.order = idx + 1
    })

    items.value = updated

    const payload = updated.map((it) => ({ id: it.id, order: it.order }))
    await cmsResources.dataGrafik.reorder(payload)
    alertSuccess('Urutan ISF Insight (grafik) berhasil diperbarui.')
  } catch (err) {
    items.value = original
    alertError(err?.response?.data?.message || 'Gagal memperbarui urutan grafik.')
  } finally {
    reordering.value = false
  }
}

async function handleDelete(item) {
  const confirmed = await confirmDelete(item.title)
  if (!confirmed) return
  try {
    await cmsResources.dataGrafik.remove(item.id)
    alertSuccess('Data grafik berhasil dihapus.')
    loadData()
  } catch (err) {
    alertError(err?.response?.data?.message || 'Gagal menghapus data grafik.')
  }
}

onMounted(() => {
  loadData()
})
</script>

<template>
  <Head title="Kelola Data Grafik — Indonesia Strategy Forum" />

  <div class="p-4 sm:p-6 space-y-6 w-full">
    <!-- Header -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 pb-4 border-b border-border">
      <div>
        <h1 class="text-xl sm:text-2xl font-bold tracking-tight text-foreground flex items-center gap-2 flex-wrap">
          <span>Kelola ISF Insight & Data Grafik</span>
          <Badge class="bg-red-500/10 text-red-600 dark:text-red-400 border border-red-500/20 text-xs">
            {{ items.length }} Total
          </Badge>
        </h1>
        <p class="text-xs sm:text-sm text-muted-foreground mt-1">
          Kelola dataset grafik interaktif untuk slider ISF Insight di Beranda publik.
        </p>
      </div>
      <Link v-if="canCreate" href="/cms/data-grafik/create" class="shrink-0">
        <Button class="h-8 px-2.5 text-xs sm:h-9 sm:px-4 sm:text-sm bg-red-600 hover:bg-red-700 text-white font-medium shadow-sm inline-flex items-center gap-1.5">
          <IconComponent name="Plus" :size="15" />
          <span>Tambah Grafik Baru</span>
        </Button>
      </Link>
    </div>

    <!-- Filter and Search -->
    <div class="flex flex-col sm:flex-row gap-3 items-stretch sm:items-center justify-between">
      <div class="relative w-full sm:w-80">
        <Input
          v-model="search"
          @input="onSearchInput"
          placeholder="Cari judul grafik..."
          class="pl-9 h-9 text-xs"
        />
        <IconComponent
          name="Search"
          :size="16"
          class="absolute left-3 top-2.5 text-muted-foreground pointer-events-none"
        />
      </div>

      <div class="flex items-center gap-2 w-full sm:w-auto justify-start py-0.5">
        <FilterSelect
          id="filter-status-grafik"
          v-model="statusFilter"
          placeholder="Semua Status"
          :options="[
            { value: 'terbit', label: 'Terbit' },
            { value: 'draf', label: 'Draf' }
          ]"
          @change="onStatusChange"
        />
      </div>
    </div>

    <!-- Loading & Error -->
    <LoadingIndicator v-if="loading && items.length === 0" text="Memuat grafik..." />
    <ErrorMessage v-else-if="errorMsg" :message="errorMsg" @retry="loadData" />

    <!-- Table -->
    <div v-else class="rounded-xl border border-border bg-card overflow-hidden shadow-xs">
      <Table
        :current-page="currentPage"
        :per-page="perPage"
        :total="items.length"
        @update:current-page="currentPage = $event"
        @update:per-page="perPage = $event; currentPage = 1"
      >
        <TableHeader>
          <TableRow class="bg-muted/40 hover:bg-muted/40 border-b border-border">
            <TableHead class="w-20 text-center text-xs">#</TableHead>
            <TableHead class="w-[40%]">Judul Grafik & Analis</TableHead>
            <TableHead>Satuan</TableHead>
            <TableHead>Status</TableHead>
            <TableHead>Slider Beranda</TableHead>
            <TableHead class="text-right">Aksi</TableHead>
          </TableRow>
        </TableHeader>
        <TableBody>
          <TableRow v-if="items.length === 0">
            <TableCell colspan="6" class="text-center py-10 text-muted-foreground text-sm">
              Tidak ada dataset grafik ditemukan.
            </TableCell>
          </TableRow>
          <TableRow
            v-for="(item, idx) in paginatedItems"
            :key="item.id"
            class="hover:bg-muted/30 transition border-b border-border/50"
          >
            <TableCell class="text-center text-xs font-mono text-muted-foreground">
              <div class="inline-flex items-center justify-center gap-1.5">
                <span class="font-bold text-foreground min-w-[1.25rem] text-center">
                  {{ (currentPage - 1) * perPage + idx + 1 }}
                </span>
                <div v-if="canEdit" class="inline-flex flex-col gap-0.5">
                  <button
                    type="button"
                    :title="isFiltered ? 'Reset filter untuk mengubah urutan' : 'Pindah Urutan Naik'"
                    :disabled="(currentPage - 1) * perPage + idx === 0 || reordering || isFiltered"
                    @click="moveOrder((currentPage - 1) * perPage + idx, -1)"
                    class="p-0.5 rounded text-muted-foreground hover:text-foreground hover:bg-muted disabled:opacity-25 disabled:cursor-not-allowed transition cursor-pointer"
                  >
                    <IconComponent name="ChevronUp" :size="13" />
                  </button>
                  <button
                    type="button"
                    :title="isFiltered ? 'Reset filter untuk mengubah urutan' : 'Pindah Urutan Turun'"
                    :disabled="(currentPage - 1) * perPage + idx === items.length - 1 || reordering || isFiltered"
                    @click="moveOrder((currentPage - 1) * perPage + idx, 1)"
                    class="p-0.5 rounded text-muted-foreground hover:text-foreground hover:bg-muted disabled:opacity-25 disabled:cursor-not-allowed transition cursor-pointer"
                  >
                    <IconComponent name="ChevronDown" :size="13" />
                  </button>
                </div>
              </div>
            </TableCell>
            <TableCell class="py-3 text-foreground text-sm">
              <div class="font-semibold line-clamp-2">{{ item.title }}</div>
              <div v-if="item.author_name" class="text-xs text-muted-foreground mt-0.5 flex items-center gap-1">
                <span class="text-neutral-400">Analis:</span>
                <span class="font-medium text-foreground/80 line-clamp-2">{{ item.author_name }}</span>
              </div>
            </TableCell>
            <TableCell class="text-xs text-muted-foreground font-mono">
              {{ item.unit || '-' }}
            </TableCell>
            <TableCell>
              <StatusBadge :status="item.status" />
            </TableCell>
            <TableCell>
              <span
                v-if="item.is_beranda && item.status === 'terbit'"
                class="inline-flex items-center gap-1.5 text-[9.5px] font-medium px-2 py-0.5 rounded-full bg-emerald-500/10 text-emerald-600 dark:text-emerald-400 border border-emerald-500/20 pointer-events-none select-none"
              >
                <span class="h-1.5 w-1.5 rounded-full bg-emerald-500"></span>
                Slider Beranda (#{{ item.order ?? 0 }})
              </span>
              <span
                v-else-if="item.is_beranda"
                class="inline-flex items-center gap-1.5 text-[9.5px] font-medium px-2 py-0.5 rounded-full bg-amber-500/10 text-amber-600 dark:text-amber-400 border border-amber-500/20 pointer-events-none select-none"
              >
                <span class="h-1.5 w-1.5 rounded-full bg-amber-500"></span>
                Slider (Status: {{ item.status }})
              </span>
              <span v-else class="text-xs text-muted-foreground">-</span>
            </TableCell>
            <TableCell class="text-right">
              <div class="flex items-center justify-end gap-1.5">
                <Link v-if="canEdit" :href="`/cms/data-grafik/${item.id}/edit`">
                  <Button variant="outline" size="sm" class="h-8 px-2.5 text-xs font-medium hover:bg-red-500/10 hover:text-red-600 hover:border-red-500 inline-flex items-center">
                    <IconComponent name="Edit" :size="14" class="mr-1" />
                    Edit
                  </Button>
                </Link>
                <Button
                  v-if="canDelete"
                  variant="outline"
                  size="sm"
                  class="h-8 px-2.5 text-xs font-medium text-red-500 border-red-500/30 hover:bg-red-500/10 hover:text-red-600 hover:border-red-500 inline-flex items-center"
                  @click="handleDelete(item)"
                >
                  <IconComponent name="Trash" :size="14" class="mr-1" />
                  Hapus
                </Button>
              </div>
            </TableCell>
          </TableRow>
        </TableBody>
      </Table>
    </div>
  </div>
</template>
