<script setup>
import { useCmsPagination } from '@/Composables/useCmsPagination'
import { useCmsBatchSelection } from '@/Composables/useCmsBatchSelection'
import { useFeaturePermission } from '@/Composables/useFeaturePermission'
import { ref, computed, onMounted } from 'vue'
import { Head, Link } from '@inertiajs/vue3'
import CmsLayout from '@/Layouts/CmsLayout.vue'
import { cmsResources } from '@/api/services/isfCmsService'
import { confirmDelete, alertSuccess, alertError, confirmAction } from '@/Composables/useAlert'
import CmsBatchToolbar from '@/Pages/Cms/components/shared/CmsBatchToolbar.vue'
import StatusBadge from '@/Pages/Cms/components/shared/StatusBadge.vue'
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

const { canCreate, canEdit, canDelete } = useFeaturePermission('alert')

const items = ref([])
const perPage = ref(10)
const meta = ref({ current_page: 1, last_page: 1, total: 0, per_page: 10 })
const loading = ref(true)
const errorMsg = ref('')

const search = ref('')
const statusFilter = ref('')
const page = useCmsPagination()
let searchTimeout = null

const {
  selectionMode,
  selectedIds,
  selectedCount,
  batchBusy,
  toggleSelectionMode,
  clearSelection,
  exitSelectionMode,
  isSelected,
  toggleRow,
  isAllSelected,
  toggleSelectAll,
} = useCmsBatchSelection()
// Data terpilih untuk tabel popup Batch (data di halaman lain tampil sebagai #id).
const batchSelectedItems = computed(() =>
  selectedIds.value.map((id) => {
    const row = (items.value).find((r) => r.id === id)
    return row ? { id, title: row.title, meta: row.sektor || '' } : { id, title: '', meta: '' }
  })
)

const batchSektor = ref('')
const visibleItemIds = computed(() => items.value.map((it) => it.id))
const sektorSuggestions = computed(() => {
  const defaults = [
    'Perbankan & Jasa Keuangan',
    'Energi & Tambang',
    'Teknologi & Telekomunikasi',
    'Kesehatan & Farmasi',
    'Transportasi & Logistik',
  ]
  const fromItems = items.value.map((i) => i.sektor).filter(Boolean)
  return Array.from(new Set([...defaults, ...fromItems]))
})

async function loadData() {
  loading.value = true
  errorMsg.value = ''
  try {
    const res = await cmsResources.alert.list({
      page: page.value,
      per_page: perPage.value,
      q: search.value || undefined,
      status: statusFilter.value || undefined
    })
    items.value = res.data || []
    meta.value = {
      current_page: res.current_page || 1,
      last_page: res.last_page || 1,
      total: res.total || 0,
      per_page: res.per_page || perPage.value
    }
  } catch (err) {
    errorMsg.value = err?.response?.data?.message || 'Gagal memuat alert.'
  } finally {
    loading.value = false
  }
}

function onSearchInput() {
  clearTimeout(searchTimeout)
  searchTimeout = setTimeout(() => {
    page.value = 1
    loadData()
  }, 350)
}

function onStatusChange(val) {
  statusFilter.value = val
  page.value = 1
  loadData()
}

function onPageChange(newPage) {
  page.value = newPage
  loadData()
}

function onPerPageChange(newPerPage) {
  perPage.value = newPerPage
  page.value = 1
  loadData()
}

async function handleDelete(item) {
  const confirmed = await confirmDelete(item.title)
  if (!confirmed) return
  try {
    await cmsResources.alert.remove(item.id)
    alertSuccess('Alert peringatan berhasil dihapus.')
    loadData()
  } catch (err) {
    alertError(err?.response?.data?.message || 'Gagal menghapus alert.')
  }
}

async function handleBatchMove() {
  if (!selectedIds.value.length || !batchSektor.value.trim()) return
  const ok = await confirmAction({
    title: 'Pindahkan Sektor Alert',
    text: `Pindahkan sektor untuk ${selectedIds.value.length} alert terpilih ke "${batchSektor.value.trim()}"?`,
    confirmText: 'Ya, Pindahkan',
  })
  if (!ok) return
  batchBusy.value = true
  try {
    const res = await cmsResources.alert.batch({
      action: 'move_category',
      ids: selectedIds.value,
      sektor: batchSektor.value.trim(),
    })
    alertSuccess(res.message || 'Sektor alert berhasil diperbarui.')
    exitSelectionMode()
    batchSektor.value = ''
    loadData()
  } catch (err) {
    alertError(err?.response?.data?.message || 'Gagal memindahkan sektor alert.')
  } finally {
    batchBusy.value = false
  }
}

async function handleBatchDelete() {
  if (!selectedIds.value.length) return
  const ok = await confirmDelete(`${selectedIds.value.length} alert terpilih`)
  if (!ok) return
  batchBusy.value = true
  try {
    const res = await cmsResources.alert.batch({
      action: 'delete',
      ids: selectedIds.value,
    })
    alertSuccess(res.message || 'Alert terpilih berhasil dihapus.')
    exitSelectionMode()
    loadData()
  } catch (err) {
    alertError(err?.response?.data?.message || 'Gagal menghapus alert terpilih.')
  } finally {
    batchBusy.value = false
  }
}

function formatDate(val) {
  if (!val) return '-'
  return new Date(val).toLocaleDateString('id-ID', {
    day: 'numeric',
    month: 'short',
    year: 'numeric'
  })
}

onMounted(() => {
  loadData()
})
</script>

<template>
  <Head title="Kelola Alert Peringatan — Indonesia Strategy Forum" />

  <div class="p-4 sm:p-6 space-y-6 w-full">
    <!-- Header -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 pb-4 border-b border-border">
      <div>
        <h1 class="text-xl sm:text-2xl font-bold tracking-tight text-foreground flex items-center gap-2 flex-wrap">
          <span>Kelola Alert Peringatan Dini</span>
          <Badge class="bg-red-500/10 text-red-600 dark:text-red-400 border border-red-500/20 text-xs">
            {{ meta.total }} Total
          </Badge>
        </h1>
        <p class="text-xs sm:text-sm text-muted-foreground mt-1">
          Kelola notifikasi intelijen regulasi B2B untuk Portal Anggota (/anggota).
        </p>
      </div>
      <Link v-if="canCreate" href="/cms/alert/create" class="shrink-0">
        <Button class="h-8 px-2.5 text-xs sm:h-9 sm:px-4 sm:text-sm bg-red-600 hover:bg-red-700 text-white font-medium shadow-sm inline-flex items-center gap-1.5">
          <IconComponent name="Plus" :size="15" />
          <span>Tambah Alert</span>
        </Button>
      </Link>
    </div>

    <!-- Filter and Search -->
    <div class="flex flex-col sm:flex-row gap-3 items-stretch sm:items-center justify-between">
      <div class="relative w-full sm:w-80">
        <Input
          v-model="search"
          @input="onSearchInput"
          placeholder="Cari judul, sektor, atau ringkasan..."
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
          id="filter-status-alert"
          v-model="statusFilter"
          placeholder="Semua Status"
          :options="[
            { value: 'terbit', label: 'Terbit' },
            { value: 'draf', label: 'Draf' }
          ]"
          @change="onStatusChange"
        />

        <CmsBatchToolbar
          v-if="canEdit || canDelete"
          @start="toggleSelectionMode"
          :selection-mode="selectionMode"
          :selected-count="selectedCount"
          :selected-items="batchSelectedItems"
          item-label="alert"
          meta-label="Sektor"
          move-title="Pindah Sektor"
          :busy="batchBusy"
          :can-move="canEdit"
          :can-delete="canDelete"
          :move-disabled="!batchSektor.trim()"
          move-label="Pindahkan Sektor"
          @move="handleBatchMove"
          @delete="handleBatchDelete"
          @close="exitSelectionMode"
        >
          <template #move-controls>
            <Input
              v-model="batchSektor"
              list="alert-sektor-suggestions"
              placeholder="Pindah Sektor (ketik atau pilih)..."
              aria-label="Pindah Sektor"
              class="h-9 w-full text-xs sm:col-span-2"
            />
            <datalist id="alert-sektor-suggestions">
              <option v-for="sec in sektorSuggestions" :key="sec" :value="sec" />
            </datalist>
          </template>
        </CmsBatchToolbar>
      </div>
    </div>


    <!-- Loading & Error -->
    <LoadingIndicator v-if="loading && items.length === 0" text="Memuat alert..." />
    <ErrorMessage v-else-if="errorMsg" :message="errorMsg" @retry="loadData" />

    <!-- Table -->
    <div v-else class="rounded-xl border border-border bg-card overflow-hidden shadow-xs">
      <Table
        :current-page="meta.current_page"
        :per-page="meta.per_page"
        :total="meta.total"
        :total-pages="meta.last_page"
        @update:current-page="onPageChange"
        @update:per-page="onPerPageChange"
      >
        <TableHeader>
          <TableRow class="bg-muted/40 hover:bg-muted/40 border-b border-border">
            <TableHead :class="[selectionMode ? 'w-20' : 'w-12', 'text-center text-xs']">
              <div class="inline-flex items-center justify-center gap-1.5">
                <input
                  v-if="selectionMode"
                  type="checkbox"
                  aria-label="Pilih semua alert di halaman ini"
                  class="h-3.5 w-3.5 rounded border-border accent-red-600 cursor-pointer"
                  :checked="isAllSelected(visibleItemIds)"
                  @change="toggleSelectAll(visibleItemIds)"
                />
                <span>#</span>
              </div>
            </TableHead>
            <TableHead class="w-[40%]">Judul Peringatan</TableHead>
            <TableHead>Prioritas</TableHead>
            <TableHead>Sektor</TableHead>
            <TableHead>Status</TableHead>
            <TableHead>Tanggal</TableHead>
            <TableHead class="text-right">Aksi</TableHead>
          </TableRow>
        </TableHeader>
        <TableBody>
          <TableRow v-if="items.length === 0">
            <TableCell colspan="7" class="text-center py-10 text-muted-foreground text-sm">
              Tidak ada data alert ditemukan.
            </TableCell>
          </TableRow>
          <TableRow
            v-for="(item, idx) in items"
            :key="item.id"
            class="hover:bg-muted/30 transition border-b border-border/50"
          >
            <TableCell class="text-center text-xs font-mono text-muted-foreground">
              <div class="inline-flex items-center justify-center gap-1.5">
                <input
                  v-if="selectionMode"
                  type="checkbox"
                  :aria-label="`Pilih alert ${item.title}`"
                  class="h-3.5 w-3.5 rounded border-border accent-red-600 cursor-pointer"
                  :checked="isSelected(item.id)"
                  @change="toggleRow(item.id)"
                />
                <span>{{ (meta.current_page - 1) * meta.per_page + idx + 1 }}</span>
              </div>
            </TableCell>
            <TableCell class="py-3 font-semibold text-foreground text-sm">
              <div class="line-clamp-2">{{ item.title }}</div>
            </TableCell>
            <TableCell>
              <Badge
                :class="[
                  item.priority === 'merah'
                    ? 'bg-red-500/10 text-red-600 dark:text-red-400 border border-red-500/20'
                    : 'bg-amber-500/10 text-amber-600 dark:text-amber-400 border border-amber-500/20'
                ]"
                class="pointer-events-none select-none text-[11px] font-semibold"
              >
                {{ item.priority === 'merah' ? 'Prioritas Tinggi' : 'Perlu Dipantau' }}
              </Badge>
            </TableCell>
            <TableCell class="text-xs text-foreground font-medium">
              <div class="line-clamp-2">{{ item.sektor }}</div>
            </TableCell>
            <TableCell>
              <StatusBadge :status="item.status" />
            </TableCell>
            <TableCell class="text-xs text-muted-foreground">
              {{ formatDate(item.date) }}
            </TableCell>
            <TableCell class="text-right">
              <div class="flex items-center justify-end gap-1.5">
                <Link v-if="canEdit" :href="`/cms/alert/${item.id}/edit`">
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
