<script setup>
import { useCmsPagination } from '@/Composables/useCmsPagination'
import { useCmsBatchSelection } from '@/Composables/useCmsBatchSelection'
import { useFeaturePermission } from '@/Composables/useFeaturePermission'
import { ref, computed, onMounted } from 'vue'
import { Head, Link } from '@inertiajs/vue3'
import CmsLayout from '@/Layouts/CmsLayout.vue'
import { cmsResources, errorMessage } from '@/api/services/isfCmsService'
import { formatCmsDate } from '@/Utils/formatters'
import { alertSuccess, alertError, confirmDelete, confirmAction } from '@/Composables/useAlert'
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
import CmsActionButton from '@/Components/Cms/CmsActionButton.vue'

defineOptions({ layout: CmsLayout })

const { canCreate, canEdit, canDelete } = useFeaturePermission('survei')

const items = ref([])
const loading = ref(true)
const loadError = ref('')
const search = ref('')
const topicFilter = ref('')
const regionFilter = ref('')
const statusFilter = ref('')
const currentPage = useCmsPagination()
const perPage = ref(20)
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
    return row ? { id, title: row.title, meta: row.topic || '' } : { id, title: '', meta: '' }
  })
)

const batchTopic = ref('')
const visibleItemIds = computed(() => paginatedItems.value.map((it) => it.id))

const paginatedItems = computed(() => {
  const start = (currentPage.value - 1) * perPage.value
  return items.value.slice(start, start + perPage.value)
})

const topicOptions = [
  { value: '', label: 'Semua Isu' },
  { value: 'politik', label: 'Politik & Tata Kelola' },
  { value: 'ekonomi', label: 'Ekonomi & Kesejahteraan' },
  { value: 'sosial', label: 'Sosial & Budaya' },
  { value: 'hukum', label: 'Hukum & HAM' },
]

const regionOptions = [
  { value: '', label: 'Semua Wilayah' },
  { value: 'nasional', label: 'Nasional' },
  { value: 'jawa', label: 'Pulau Jawa' },
  { value: 'sumatera', label: 'Sumatera' },
  { value: 'kalimantan', label: 'Kalimantan' },
  { value: 'sulawesi', label: 'Sulawesi' },
  { value: 'bali_nusra', label: 'Bali & Nusa Tenggara' },
  { value: 'maluku_papua', label: 'Maluku & Papua' },
]

const REGION_LABEL_MAP = {
  nasional: 'Nasional',
  jawa: 'Pulau Jawa',
  sumatera: 'Sumatera',
  kalimantan: 'Kalimantan',
  sulawesi: 'Sulawesi',
  bali_nusra: 'Bali & Nusa Tenggara',
  maluku_papua: 'Maluku & Papua',
}

const TOPIC_LABEL_MAP = {
  politik: 'Politik',
  ekonomi: 'Ekonomi',
  sosial: 'Sosial',
  hukum: 'Hukum',
}

const CHANNEL_LABEL_MAP = {
  politik: 'Kanal Politik',
  hukum: 'Kanal Hukum',
  ekonomi: 'Kanal Kebijakan Publik',
  sosial: 'Kanal Kebijakan Publik',
}

function getRegionLabel(item) {
  if (item?.region_label) return item.region_label
  const key = String(item?.region || '').toLowerCase()
  return REGION_LABEL_MAP[key] || item?.region || '-'
}

function getTopicLabel(item) {
  if (item?.topic_label) return item.topic_label
  const key = String(item?.topic || '').toLowerCase()
  return TOPIC_LABEL_MAP[key] || item?.topic || '-'
}

function getChannelLabel(item) {
  if (item?.channel_label) return `Kanal ${item.channel_label}`
  const key = String(item?.topic || '').toLowerCase()
  return CHANNEL_LABEL_MAP[key] || 'Kanal Kebijakan Publik'
}

function isMemberPoll(item) {
  if (item?.mode_survei) return item.mode_survei === 'member_poll'
  return Boolean(item?.is_member_active)
}

async function loadData() {
  loading.value = true
  loadError.value = ''
  try {
    const res = await cmsResources.survei.list({
      q: search.value || undefined,
      topic: topicFilter.value || undefined,
      region: regionFilter.value || undefined,
      status: statusFilter.value || undefined,
    })
    items.value = res.data?.data || res.data || []
  } catch (err) {
    loadError.value = errorMessage(err, 'Gagal memuat daftar survei.')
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

function onTopicChange() {
  currentPage.value = 1
  loadData()
}

function onRegionChange() {
  currentPage.value = 1
  loadData()
}

function onStatusChange(status) {
  statusFilter.value = status
  currentPage.value = 1
  loadData()
}

async function handleDelete(item) {
  const confirmed = await confirmDelete(
    `Apakah Anda yakin ingin menghapus laporan survei "${item.title}"?`
  )
  if (!confirmed) return

  try {
    await cmsResources.survei.remove(item.id)
    alertSuccess('Laporan survei berhasil dihapus.')
    loadData()
  } catch (err) {
    alertError(errorMessage(err, 'Gagal menghapus survei.'))
  }
}

async function handleBatchMove() {
  if (!selectedIds.value.length || !batchTopic.value) return
  const ok = await confirmAction({
    title: 'Pindahkan Kategori Isu Survei',
    text: `Pindahkan ${selectedIds.value.length} survei terpilih ke isu yang baru?`,
    confirmText: 'Ya, Pindahkan',
  })
  if (!ok) return
  batchBusy.value = true
  try {
    const res = await cmsResources.survei.batch({
      action: 'move_category',
      ids: selectedIds.value,
      topic: batchTopic.value,
    })
    alertSuccess(res.message || 'Kategori isu survei berhasil diperbarui.')
    exitSelectionMode()
    batchTopic.value = ''
    loadData()
  } catch (err) {
    alertError(errorMessage(err, 'Gagal memindahkan isu survei.'))
  } finally {
    batchBusy.value = false
  }
}

async function handleBatchDelete() {
  if (!selectedIds.value.length) return
  const ok = await confirmDelete(`${selectedIds.value.length} laporan survei terpilih`)
  if (!ok) return
  batchBusy.value = true
  try {
    const res = await cmsResources.survei.batch({
      action: 'delete',
      ids: selectedIds.value,
    })
    alertSuccess(res.message || 'Survei terpilih berhasil dihapus.')
    exitSelectionMode()
    loadData()
  } catch (err) {
    alertError(errorMessage(err, 'Gagal menghapus survei terpilih.'))
  } finally {
    batchBusy.value = false
  }
}

function formatDate(val) {
  return formatCmsDate(val)
}

onMounted(() => {
  loadData()
})
</script>

<template>
  <Head title="Kelola Survei Opini Publik — Indonesia Strategy Forum" />

  <div class="p-4 sm:p-6 space-y-6 w-full">
    <!-- Header -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 pb-4 border-b border-border">
      <div>
        <h1 class="text-xl sm:text-2xl font-bold tracking-tight text-foreground flex items-center gap-2 flex-wrap">
          <span>Kelola Survei Opini Publik</span>
          <Badge class="bg-red-500/10 text-red-600 dark:text-red-400 border border-red-500/20 text-xs">
            {{ items.length }} Total
          </Badge>
        </h1>
        <p class="text-xs sm:text-sm text-muted-foreground mt-1">
          Kelola rilis survei opini publik ISF dan lembaga kredibel, metodologi, visualisasi data, dan berkas PDF.
        </p>
      </div>
      <Link v-if="canCreate" href="/cms/survei/create" class="shrink-0">
        <Button class="h-8 px-2.5 text-xs sm:h-9 sm:px-4 sm:text-sm bg-red-600 hover:bg-red-700 text-white font-medium shadow-sm inline-flex items-center gap-1.5">
          <IconComponent name="Plus" :size="15" />
          <span>Tambah Survei Baru</span>
        </Button>
      </Link>
    </div>

    <!-- Filters -->
    <div class="cms-sticky-filter flex flex-col sm:flex-row gap-3 items-stretch sm:items-center justify-between">
      <div class="relative w-full sm:w-80">
        <Input
          v-model="search"
          placeholder="Cari judul, lembaga, temuan..."
          @input="onSearchInput"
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
          id="filter-topik"
          v-model="topicFilter"
          placeholder="Semua Isu"
          :options="topicOptions"
          @change="onTopicChange"
        />

        <FilterSelect
          id="filter-wilayah"
          v-model="regionFilter"
          placeholder="Semua Wilayah"
          :options="regionOptions"
          @change="onRegionChange"
        />

        <FilterSelect
          id="filter-status-survei"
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
          item-label="survei"
          meta-label="Isu"
          move-title="Pindah Isu"
          :busy="batchBusy"
          :can-move="canEdit"
          :can-delete="canDelete"
          :move-disabled="!batchTopic"
          move-label="Pindahkan Isu"
          @move="handleBatchMove"
          @delete="handleBatchDelete"
          @close="exitSelectionMode"
        >
          <template #move-controls>
            <FilterSelect
              id="batch-survei-topik"
              v-model="batchTopic"
              placeholder="Pindah Isu"
              aria-label="Pindah Isu"
              :options="topicOptions.filter((t) => t.value)"
              class="w-full"
            />
          </template>
        </CmsBatchToolbar>
      </div>
    </div>


    <!-- Table Container -->
    <LoadingIndicator v-if="loading && items.length === 0" text="Memuat daftar survei..." />
    <ErrorMessage
      v-else-if="loadError"
      :message="loadError"
      @retry="loadData"
    />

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
            <TableHead :class="[selectionMode ? 'w-20' : 'w-12', 'text-center text-xs']">
              <div class="inline-flex items-center justify-center gap-1.5">
                <input
                  v-if="selectionMode"
                  type="checkbox"
                  aria-label="Pilih semua survei di halaman ini"
                  class="h-3.5 w-3.5 rounded border-border accent-red-600 cursor-pointer"
                  :checked="isAllSelected(visibleItemIds)"
                  @change="toggleSelectAll(visibleItemIds)"
                />
                <span>#</span>
              </div>
            </TableHead>
            <TableHead class="min-w-[260px]">Judul & Penyelenggara</TableHead>
            <TableHead class="w-32">Isu</TableHead>
            <TableHead class="w-32">Wilayah</TableHead>
            <TableHead class="w-36">Statistik Utama</TableHead>
            <TableHead class="w-32">Sampel / MoE</TableHead>
            <TableHead class="w-24 text-center">Status</TableHead>
            <TableHead class="text-right">Aksi</TableHead>
          </TableRow>
        </TableHeader>
        <TableBody>
          <TableRow v-if="items.length === 0">
            <TableCell colspan="8" class="text-center py-10 text-muted-foreground text-sm">
              Tidak ada data survei ditemukan.
            </TableCell>
          </TableRow>
          <TableRow
            v-for="(item, idx) in paginatedItems"
            :key="item.id"
            class="hover:bg-muted/30 transition border-b border-border/50"
          >
            <TableCell class="text-center font-mono text-xs text-muted-foreground">
              <div class="inline-flex items-center justify-center gap-1.5">
                <input
                  v-if="selectionMode"
                  type="checkbox"
                  :aria-label="`Pilih survei ${item.title}`"
                  class="h-3.5 w-3.5 rounded border-border accent-red-600 cursor-pointer"
                  :checked="isSelected(item.id)"
                  @change="toggleRow(item.id)"
                />
                <span>{{ idx + 1 + (currentPage - 1) * perPage }}</span>
              </div>
            </TableCell>

            <TableCell class="py-3">
              <div class="flex items-start gap-3">
                <div class="w-16 h-10 rounded border border-border bg-muted overflow-hidden shrink-0 flex items-center justify-center">
                  <img
                    v-if="item.thumbnail_url"
                    :src="item.thumbnail_url"
                    :alt="item.title"
                    class="w-full h-full object-cover"
                  />
                  <IconComponent v-else name="Image" :size="15" class="text-muted-foreground" />
                </div>
                <div class="min-w-0">
                  <div class="font-semibold text-foreground text-sm leading-snug line-clamp-2">
                    {{ item.title }}
                  </div>
                  <div class="text-xs text-muted-foreground mt-0.5">
                    {{ item.institution || 'ISF Research' }} · {{ formatDate(item.release_date) }}
                  </div>
                </div>
              </div>
            </TableCell>

            <TableCell>
              <div class="space-y-1">
                <Badge variant="outline" class="text-xs font-normal">
                  {{ getTopicLabel(item) }}
                </Badge>
                <div class="text-[10px] text-muted-foreground">
                  {{ getChannelLabel(item) }}
                </div>
              </div>
            </TableCell>

            <TableCell>
              <span class="text-xs text-muted-foreground">
                {{ getRegionLabel(item) }}
              </span>
            </TableCell>

            <TableCell>
              <template v-if="isMemberPoll(item) && item.result_visibility !== 'visible'">
                <span class="text-[11px] font-medium text-muted-foreground">
                  Polling Anggota
                </span>
                <div class="text-[10px] text-muted-foreground/80">
                  Hasil disembunyikan
                </div>
              </template>
              <template v-else>
                <div class="font-bold text-red-600 dark:text-red-400 font-mono text-base">
                  {{ item.headline_stat_value || '-' }}
                </div>
                <div class="text-[11px] text-muted-foreground line-clamp-1">
                  {{ item.headline_stat_label }}
                </div>
              </template>
            </TableCell>

            <TableCell class="text-xs text-muted-foreground font-mono">
              <template v-if="isMemberPoll(item) && item.result_visibility !== 'visible'">
                <div>Mode Polling</div>
                <div class="text-[11px]">{{ item.is_closed ? 'Ditutup' : 'Aktif' }}</div>
              </template>
              <template v-else>
                <div>{{ item.sample_size ? `${item.sample_size.toLocaleString('id-ID')} Rsp.` : '-' }}</div>
                <div class="text-[11px]">MoE: {{ item.margin_of_error || '-' }}</div>
              </template>
            </TableCell>

            <TableCell class="text-center">
              <div class="flex flex-col items-center gap-1">
                <StatusBadge :status="item.status" />
                <Badge
                  v-if="item.is_closed"
                  variant="outline"
                  class="text-[10px] bg-neutral-500/10 text-neutral-600 dark:text-neutral-300 border-neutral-500/30"
                >
                  Ditutup
                </Badge>
              </div>
            </TableCell>

            <TableCell class="text-right">
              <div class="flex items-center justify-end gap-1.5">
                <Link v-if="canEdit" :href="`/cms/survei/${item.id}/edit`">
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
  </div>
</template>
