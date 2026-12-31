<script setup>
import { useCmsPagination } from '@/Composables/useCmsPagination'
import { useCmsBatchSelection } from '@/Composables/useCmsBatchSelection'
import { useFeaturePermission } from '@/Composables/useFeaturePermission'
import { ref, computed, onMounted } from 'vue'
import { Head, Link } from '@inertiajs/vue3'
import CmsLayout from '@/Layouts/CmsLayout.vue'
import { cmsResources } from '@/api/services/isfCmsService'
import { confirmDelete, alertSuccess, alertError, confirmAction } from '@/Composables/useAlert'
import Swal from 'sweetalert2'
import { tokohFocalPosition } from '@/Utils/tokohFocal'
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
  FilterSelect,
  MultiSelect,
  Tooltip,
} from '@/Components/UI'
import IconComponent from '@/Components/IconComponent/IconComponent.vue'
import CmsActionButton from '@/Components/Cms/CmsActionButton.vue'
import TokohImportCsvModal from '@/Components/Cms/Tokoh/TokohImportCsvModal.vue'

defineOptions({ layout: CmsLayout })

const { canCreate, canEdit, canDelete } = useFeaturePermission('tokoh')

const items = ref([])
const perPage = ref(20)
const meta = ref({ current_page: 1, last_page: 1, total: 0, per_page: 20 })
const politikCount = ref(0)
const togglingPolitikId = ref(null)
const downloadingTemplate = ref(false)
const importCsvOpen = ref(false)
const loading = ref(true)
const errorMsg = ref('')

const search = ref('')
const statusFilter = ref('')
const kategoriFilter = ref('')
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
    return row ? { id, title: row.name, meta: row.position || '' } : { id, title: '', meta: '' }
  })
)

const batchKategoriSosok = ref([])
const visibleItemIds = computed(() => items.value.map((it) => it.id))
const batchKategoriOptions = computed(() => kategoriSosokOptions.value.filter((opt) => opt.value !== ''))

const DEFAULT_KATEGORI_OPTIONS = [
  { value: '', label: 'Semua Kategori' },
  { value: 'eksekutif-birokrat', label: 'Eksekutif & Birokrat' },
  { value: 'legislatif-politisi', label: 'Legislatif & Politisi' },
  { value: 'hukum-yudikatif', label: 'Hukum & Yudikatif' },
  { value: 'akademisi-pakar', label: 'Akademisi & Pakar' },
  { value: 'ekonom-pelaku-usaha', label: 'Ekonom & Pelaku Usaha' },
  { value: 'aktivis-masyarakat-sipil', label: 'Aktivis & Masyarakat Sipil' },
  { value: 'tokoh-masyarakat-agama', label: 'Tokoh Masyarakat & Agama' }
]
const kategoriSosokOptions = ref([...DEFAULT_KATEGORI_OPTIONS])

async function loadKategoriSosokOptions() {
  try {
    const resource = cmsResources.kategoriSosok || cmsResources.kategoriLembaga
    if (!resource) return
    const res = await resource.list({ per_page: 100, status: 'terbit' })
    const data = Array.isArray(res) ? res : (res?.data || [])
    if (data.length > 0) {
      kategoriSosokOptions.value = [
        { value: '', label: 'Semua Kategori' },
        ...data.map((item) => ({ value: item.slug, label: item.nama }))
      ]
    }
  } catch (e) {}
}

function getItemRoleCategories(item) {
  const list = Array.isArray(item?.role_categories) ? item.role_categories.filter(Boolean) : []
  const primary = item?.role_category ? String(item.role_category) : ''
  const ordered = primary ? [primary, ...list.filter((c) => c !== primary)] : list
  if (ordered.length > 0) return ordered.slice(0, 2)
  return ['legislatif-politisi']
}

function getCategoryLabel(slug) {
  const found = kategoriSosokOptions.value.find((opt) => opt.value === slug)
  if (found?.label) return found.label
  return String(slug || 'Tokoh').replace(/-/g, ' ')
}

function getCategoryColor(cat) {
  switch (cat) {
    case 'eksekutif-birokrat':
    case 'eksekutif':
      return 'bg-red-50 text-red-700 border-red-200 dark:bg-red-950/40 dark:text-red-300 dark:border-red-900/60'
    case 'legislatif-politisi':
    case 'politisi':
    case 'legislatif':
      return 'bg-rose-50 text-rose-700 border-rose-200 dark:bg-rose-950/40 dark:text-rose-300 dark:border-rose-900/60'
    case 'hukum-yudikatif':
    case 'yudikatif':
      return 'bg-indigo-50 text-indigo-700 border-indigo-200 dark:bg-indigo-950/40 dark:text-indigo-300 dark:border-indigo-900/60'
    case 'akademisi-pakar':
    case 'akademisi':
    case 'pengamat':
    case 'pakar':
      return 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-950/40 dark:text-emerald-300 dark:border-emerald-900/60'
    case 'ekonom-pelaku-usaha':
    case 'ekonom':
    case 'pengusaha':
      return 'bg-blue-50 text-blue-700 border-blue-200 dark:bg-blue-950/40 dark:text-blue-300 dark:border-blue-900/60'
    case 'aktivis-masyarakat-sipil':
    case 'aktivis':
      return 'bg-amber-50 text-amber-700 border-amber-200 dark:bg-amber-950/40 dark:text-amber-300 dark:border-amber-900/60'
    case 'tokoh-masyarakat-agama':
    case 'tokoh-masyarakat':
      return 'bg-purple-50 text-purple-700 border-purple-200 dark:bg-purple-950/40 dark:text-purple-300 dark:border-purple-900/60'
    default:
      return 'bg-muted text-muted-foreground border-border'
  }
}

function buildFilterParams() {
  const isQueueStatus = statusFilter.value === 'belum_ada_foto' || statusFilter.value === 'perlu_review'
  return {
    q: search.value || undefined,
    status: isQueueStatus ? undefined : (statusFilter.value || undefined),
    photo_queue: isQueueStatus ? statusFilter.value : undefined,
    role_category: kategoriFilter.value || undefined,
  }
}

async function loadData() {
  loading.value = true
  errorMsg.value = ''
  try {
    const res = await cmsResources.tokoh.list({
      page: page.value,
      per_page: perPage.value,
      ...buildFilterParams(),
    })
    items.value = res.data || []
    meta.value = {
      current_page: res.current_page || 1,
      last_page: res.last_page || 1,
      total: res.total || 0,
      per_page: res.per_page || perPage.value
    }
    politikCount.value = res.politik_count ?? 0
  } catch (err) {
    errorMsg.value = err?.response?.data?.message || 'Gagal memuat daftar sosok.'
  } finally {
    loading.value = false
  }
}

async function handleDownloadTemplate() {
  if (downloadingTemplate.value) return
  downloadingTemplate.value = true
  try {
    const res = await cmsResources.tokoh.exportCsv({ template: 1, format: 'xlsx' })
    const blob = new Blob([res.data], { type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' })
    const url = window.URL.createObjectURL(blob)
    const link = document.createElement('a')
    link.href = url
    link.download = 'template-sosok-master.xlsx'
    document.body.appendChild(link)
    link.click()
    link.remove()
    window.URL.revokeObjectURL(url)
  } catch (err) {
    alertError(err?.response?.data?.message || 'Gagal mengunduh template Excel sosok.')
  } finally {
    downloadingTemplate.value = false
  }
}

async function handleTogglePolitik(item) {
  if (item.show_in_politik) {
    const labels = {
      '1': 'Profil Politik 1 (Kartu ke-1)',
      '2': 'Profil Politik 2 (Kartu ke-2)',
      '3': 'Profil Politik 3 (Kartu ke-3)',
      '4': 'Profil Politik 4 (Kartu ke-4)',
    }
    const inputOptions = {}
    const count = Math.max(politikCount.value, item.politik_order || 1)
    for (let i = 1; i <= Math.min(4, Math.max(count, 1)); i++) {
      inputOptions[String(i)] = labels[String(i)]
    }
    inputOptions.off = 'Nonaktifkan / Lepas dari Profil Sosok Politik'

    const { value: choice } = await Swal.fire({
      title: 'Atur Urutan Profil Sosok Politik',
      text: item.name,
      input: 'select',
      inputOptions,
      inputValue: String(item.politik_order || 1),
      showCancelButton: true,
      confirmButtonText: 'Simpan',
      cancelButtonText: 'Batal',
      confirmButtonColor: '#059669',
    })

    if (!choice) return

    togglingPolitikId.value = item.id
    try {
      const payload = choice === 'off' ? { action: 'off' } : { order: parseInt(choice, 10) }
      const res = await cmsResources.tokoh.togglePolitik(item.id, payload)
      await loadData()
      alertSuccess(res.message || 'Status Profil Sosok Politik berhasil diperbarui.')
    } catch (err) {
      alertError(err?.response?.data?.message || 'Gagal mengubah status Profil Sosok Politik.')
    } finally {
      togglingPolitikId.value = null
    }
    return
  }

  if (politikCount.value >= 4) {
    alertError('Maksimal 4 Profil Sosok Politik. Harap nonaktifkan salah satu yang dipilih terlebih dahulu.')
    return
  }
  togglingPolitikId.value = item.id
  try {
    const res = await cmsResources.tokoh.togglePolitik(item.id, {})
    await loadData()
    alertSuccess(res.message || 'Sosok berhasil dipilih untuk Profil Sosok Politik.')
  } catch (err) {
    alertError(err?.response?.data?.message || 'Gagal mengubah status Profil Sosok Politik.')
  } finally {
    togglingPolitikId.value = null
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

function onKategoriChange(val) {
  kategoriFilter.value = val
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
  const confirmed = await confirmDelete(item.name)
  if (!confirmed) return
  try {
    await cmsResources.tokoh.remove(item.id)
    alertSuccess('Sosok berhasil dihapus.')
    loadData()
  } catch (err) {
    alertError(err?.response?.data?.message || 'Gagal menghapus sosok.')
  }
}

async function handleBatchMove() {
  if (!selectedIds.value.length || !batchKategoriSosok.value.length) return
  const ok = await confirmAction({
    title: 'Pindahkan Kategori Sosok',
    text: `Perbarui kategori sosok untuk ${selectedIds.value.length} sosok terpilih?`,
    confirmText: 'Ya, Pindahkan',
  })
  if (!ok) return
  batchBusy.value = true
  try {
    const res = await cmsResources.tokoh.batch({
      action: 'move_category',
      ids: selectedIds.value,
      role_categories: batchKategoriSosok.value.slice(0, 2),
    })
    alertSuccess(res.message || 'Kategori sosok berhasil diperbarui.')
    exitSelectionMode()
    batchKategoriSosok.value = []
    loadData()
  } catch (err) {
    alertError(err?.response?.data?.message || 'Gagal memindahkan kategori sosok.')
  } finally {
    batchBusy.value = false
  }
}

async function handleBatchDelete() {
  if (!selectedIds.value.length) return
  const ok = await confirmDelete(`${selectedIds.value.length} profil sosok terpilih`)
  if (!ok) return
  batchBusy.value = true
  try {
    const res = await cmsResources.tokoh.batch({
      action: 'delete',
      ids: selectedIds.value,
    })
    alertSuccess(res.message || 'Sosok terpilih berhasil dihapus.')
    exitSelectionMode()
    loadData()
  } catch (err) {
    alertError(err?.response?.data?.message || 'Gagal menghapus sosok terpilih.')
  } finally {
    batchBusy.value = false
  }
}

onMounted(() => {
  loadKategoriSosokOptions()
  loadData()
})
</script>

<template>
  <Head title="Direktori Sosok — Indonesia Strategy Forum" />

  <div class="p-4 sm:p-6 space-y-6 w-full">
    <!-- Header -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 pb-4 border-b border-border">
      <div>
        <h1 class="text-xl sm:text-2xl font-bold tracking-tight text-foreground flex items-center gap-2 flex-wrap">
          <span>Direktori Sosok</span>
          <Badge class="bg-red-500/10 text-red-600 dark:text-red-400 border border-red-500/20 text-xs">
            {{ meta.total }} Total
          </Badge>
        </h1>
        <p class="text-xs sm:text-sm text-muted-foreground mt-1">
          Kelola profil figur pengambil kebijakan, skor sorotan, policy matrix, dan profil sosok politik.
        </p>
      </div>
      <div class="flex flex-wrap items-center gap-2 shrink-0">
        <Button
          type="button"
          variant="outline"
          data-testid="tokoh-download-template-btn"
          :disabled="downloadingTemplate"
          class="h-8 px-2.5 text-xs sm:h-9 sm:px-3.5 sm:text-sm inline-flex items-center gap-1.5 cursor-pointer"
          @click="handleDownloadTemplate"
        >
          <IconComponent name="Download" :size="15" />
          <span>{{ downloadingTemplate ? 'Mengunduh...' : 'Download Template' }}</span>
        </Button>

        <Button
          v-if="canCreate"
          type="button"
          variant="outline"
          data-testid="tokoh-import-csv-btn"
          class="h-8 px-2.5 text-xs sm:h-9 sm:px-3.5 sm:text-sm inline-flex items-center gap-1.5 cursor-pointer"
          @click="importCsvOpen = true"
        >
          <IconComponent name="Upload" :size="15" />
          <span>Import Excel / CSV</span>
        </Button>

        <Link v-if="canCreate" href="/cms/tokoh/create" class="shrink-0">
          <Button class="h-8 px-2.5 text-xs sm:h-9 sm:px-4 sm:text-sm bg-red-600 hover:bg-red-700 text-white font-medium shadow-sm inline-flex items-center gap-1.5">
            <IconComponent name="Plus" :size="15" />
            <span>Tambah Sosok</span>
          </Button>
        </Link>
      </div>
    </div>

    <!-- Filter and Search -->
    <div class="cms-sticky-filter flex flex-col sm:flex-row gap-3 items-stretch sm:items-center justify-between">
      <div class="relative w-full sm:w-80">
        <Input
          v-model="search"
          @input="onSearchInput"
          placeholder="Cari nama atau jabatan sosok..."
          class="pl-9 h-9 text-xs"
        />
        <IconComponent
          name="Search"
          :size="16"
          class="absolute left-3 top-2.5 text-muted-foreground pointer-events-none"
        />
      </div>

      <div class="flex flex-wrap items-center gap-2 sm:gap-3 w-full sm:w-auto justify-start py-0.5">
        <FilterSelect
          id="filter-lembaga"
          v-model="kategoriFilter"
          placeholder="Semua Kategori"
          :options="kategoriSosokOptions"
          @change="onKategoriChange"
        />

        <FilterSelect
          id="filter-status-tokoh"
          v-model="statusFilter"
          placeholder="Semua Status"
          :options="[
            { value: 'terbit', label: 'Terbit' },
            { value: 'draf', label: 'Draf' },
            { value: 'belum_ada_foto', label: 'Belum Ada Foto' },
            { value: 'perlu_review', label: 'Perlu Review' }
          ]"
          @change="onStatusChange"
        />

        <CmsBatchToolbar
          v-if="canEdit || canDelete"
          @start="toggleSelectionMode"
          :selection-mode="selectionMode"
          :selected-count="selectedCount"
          :selected-items="batchSelectedItems"
          item-label="sosok"
          meta-label="Jabatan"
          move-title="Pindah Kategori Sosok"
          :busy="batchBusy"
          :can-move="canEdit"
          :can-delete="canDelete"
          :move-disabled="batchKategoriSosok.length === 0"
          move-label="Pindahkan Kategori"
          @move="handleBatchMove"
          @delete="handleBatchDelete"
          @close="exitSelectionMode"
        >
          <template #move-controls>
            <div class="sm:col-span-2">
              <MultiSelect
                id="batch-tokoh-lembaga"
                v-model="batchKategoriSosok"
                :options="batchKategoriOptions"
                :max-selected="2"
                :selection-role-labels="['Primary Category', 'Secondary Tag']"
                placeholder="Pilih Kategori Sosok (maks. 2)..."
              />
            </div>
          </template>
        </CmsBatchToolbar>
      </div>
    </div>


    <!-- Loading & Error -->
    <LoadingIndicator v-if="loading && items.length === 0" text="Memuat daftar sosok..." />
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
                  aria-label="Pilih semua sosok di halaman ini"
                  class="h-3.5 w-3.5 rounded border-border accent-red-600 cursor-pointer"
                  :checked="isAllSelected(visibleItemIds)"
                  @change="toggleSelectAll(visibleItemIds)"
                />
                <span>#</span>
              </div>
            </TableHead>
            <TableHead class="w-16 text-center text-xs">Foto</TableHead>
            <TableHead class="min-w-[190px] w-[24%]">Sosok & Profil</TableHead>
            <TableHead class="w-40">Kategori Sosok</TableHead>
            <TableHead class="min-w-[150px] w-[18%]">Jabatan / Posisi</TableHead>
            <TableHead class="w-20 text-center">Status</TableHead>
            <TableHead class="w-44 text-center whitespace-nowrap">
              <div class="inline-flex items-center justify-center gap-1.5">
                <span>Profil Sosok Politik ({{ politikCount }}/4)</span>
                <Tooltip
                  content="Menampilkan hingga 4 sosok pilihan di section Profil Sosok Politik pada halaman publik /politik sesuai urutan 1–4."
                  side="top"
                >
                  <span
                    class="inline-flex items-center justify-center w-3.5 h-3.5 rounded-full bg-muted text-muted-foreground hover:text-foreground text-[10px] font-bold border border-border cursor-help"
                    tabindex="0"
                    aria-label="Penjelasan Profil Sosok Politik"
                  >?</span>
                </Tooltip>
              </div>
            </TableHead>
            <TableHead class="w-32 text-right">Aksi</TableHead>
          </TableRow>
        </TableHeader>
        <TableBody>
          <TableRow v-if="items.length === 0">
            <TableCell colspan="8" class="text-center py-10 text-muted-foreground text-sm">
              Tidak ada data sosok ditemukan.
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
                  :aria-label="`Pilih sosok ${item.name}`"
                  class="h-3.5 w-3.5 rounded border-border accent-red-600 cursor-pointer"
                  :checked="isSelected(item.id)"
                  @change="toggleRow(item.id)"
                />
                <span>{{ (meta.current_page - 1) * meta.per_page + idx + 1 }}</span>
              </div>
            </TableCell>
            <TableCell class="py-2.5 px-2 text-center">
              <div class="w-11 aspect-[4/5] rounded-md overflow-hidden border border-border bg-muted/60 mx-auto flex items-center justify-center shrink-0 shadow-2xs">
                <img
                  v-if="item.photo_url"
                  :src="item.photo_url"
                  :alt="item.name"
                  :style="{ objectPosition: tokohFocalPosition(item) }"
                  class="w-full h-full object-cover"
                  loading="lazy"
                />
                <div v-else class="w-full h-full flex items-center justify-center text-muted-foreground/40 bg-muted/30">
                  <IconComponent name="User" :size="18" />
                </div>
              </div>
            </TableCell>
            <TableCell class="py-3">
              <div class="font-semibold text-foreground text-sm leading-snug line-clamp-2">
                {{ item.name }}
              </div>
              <div class="text-xs text-muted-foreground font-mono mt-0.5 truncate">
                /sosok/{{ item.slug }}
              </div>
              <div
                v-if="item.catatan_validasi"
                class="text-[11px] text-amber-700 dark:text-amber-300 mt-1 line-clamp-1"
                :title="item.catatan_validasi"
              >
                Catatan: {{ item.catatan_validasi }}
              </div>
            </TableCell>
            <TableCell>
              <div class="flex flex-wrap gap-1">
                <span
                  v-for="catSlug in getItemRoleCategories(item)"
                  :key="catSlug"
                  class="text-[9px] font-semibold px-1.5 py-0.5 rounded border capitalize leading-tight whitespace-nowrap"
                  :class="getCategoryColor(catSlug)"
                >
                  {{ getCategoryLabel(catSlug) }}
                </span>
              </div>
            </TableCell>
            <TableCell class="text-xs text-foreground font-medium">
              <div class="line-clamp-2">{{ item.position }}</div>
            </TableCell>
            <TableCell class="text-center">
              <StatusBadge :status="item.status" />
            </TableCell>
            <!-- Profil Sosok Politik CTA (4/4) -->
            <TableCell class="text-center py-2.5 whitespace-nowrap">
              <div class="inline-flex flex-col items-center gap-1">
                <Tooltip
                  v-if="item.show_in_politik"
                  content="Klik untuk mengatur urutan tampil (1–4) atau melepas dari section Profil Sosok Politik di halaman /politik"
                  side="top"
                >
                  <Button
                    size="sm"
                    variant="outline"
                    :disabled="togglingPolitikId === item.id"
                    data-testid="tokoh-toggle-politik-active"
                    class="h-7 px-2.5 text-[11px] bg-emerald-600 text-white font-bold hover:bg-emerald-700 border-emerald-600 shadow-xs inline-flex items-center cursor-pointer"
                    @click="handleTogglePolitik(item)"
                  >
                    <IconComponent v-if="togglingPolitikId === item.id" name="Refresh" :size="12" class="mr-1 animate-spin" />
                    <span v-else>✓ Profil Politik {{ item.politik_order || 1 }}</span>
                  </Button>
                </Tooltip>
                <Tooltip
                  v-else
                  content="Pilih untuk ditampilkan pada section Profil Sosok Politik di halaman /politik (maksimal 4)"
                  side="top"
                >
                  <Button
                    size="sm"
                    variant="outline"
                    :disabled="togglingPolitikId === item.id"
                    data-testid="tokoh-toggle-politik-inactive"
                    class="h-7 px-2.5 text-[11px] border-dashed border-emerald-600/60 text-emerald-700 hover:bg-emerald-50 dark:hover:bg-emerald-950/40 inline-flex items-center font-medium cursor-pointer"
                    @click="handleTogglePolitik(item)"
                  >
                    <IconComponent v-if="togglingPolitikId === item.id" name="Refresh" :size="12" class="mr-1 animate-spin" />
                    <span v-else>Pilih Profil Politik</span>
                  </Button>
                </Tooltip>
              </div>
            </TableCell>
            <TableCell class="text-right">
              <div class="flex items-center justify-end gap-1.5">
                <Link v-if="canEdit" :href="`/cms/tokoh/${item.id}/edit`">
                  <CmsActionButton icon="Edit" label="Edit" />
                </Link>
                <CmsActionButton
                  v-if="canDelete"
                  icon="Trash"
                  label="Hapus"
                  tone="danger"
                  @click="handleDelete(item)"
                />
              </div>
            </TableCell>
          </TableRow>
        </TableBody>
      </Table>
    </div>

    <TokohImportCsvModal
      v-model:open="importCsvOpen"
      @imported="loadData"
    />
  </div>
</template>
