<script setup>
import { useCmsPagination } from '@/Composables/useCmsPagination'
import { useFeaturePermission } from '@/Composables/useFeaturePermission'
import { ref, onMounted } from 'vue'
import { Head, Link } from '@inertiajs/vue3'
import Swal from 'sweetalert2'
import CmsLayout from '@/Layouts/CmsLayout.vue'
import { cmsResources } from '@/api/services/isfCmsService'
import { formatCmsDate } from '@/Utils/formatters'
import { confirmDelete, alertSuccess, alertError } from '@/Composables/useAlert'
import StatusBadge from '@/Pages/Cms/components/shared/StatusBadge.vue'
import LoadingIndicator from '@/Pages/Cms/components/shared/LoadingIndicator.vue'
import ErrorMessage from '@/Pages/Cms/components/shared/ErrorMessage.vue'
import CmsActionButton from '@/Components/Cms/CmsActionButton.vue'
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

const { canCreate, canEdit, canDelete } = useFeaturePermission('infografik')

const items = ref([])
const perPage = ref(20)
const meta = ref({ current_page: 1, last_page: 1, total: 0, per_page: 20 })
const berandaCount = ref(0)
const togglingBerandaId = ref(null)
const loading = ref(true)
const errorMsg = ref('')

const search = ref('')
const statusFilter = ref('')
const page = useCmsPagination()
let searchTimeout = null

async function loadData() {
  loading.value = true
  errorMsg.value = ''
  try {
    const res = await cmsResources.infografik.list({
      page: page.value,
      per_page: perPage.value,
      q: search.value || undefined,
      status: statusFilter.value || undefined
    })
    items.value = res.data || []
    berandaCount.value = Number(res.beranda_count ?? 0)
    meta.value = {
      current_page: res.current_page || 1,
      last_page: res.last_page || 1,
      total: res.total || 0,
      per_page: res.per_page || perPage.value
    }
  } catch (err) {
    errorMsg.value = err?.response?.data?.message || 'Gagal memuat infografik.'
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

function berandaSlotLabel(order) {
  const n = Number(order) || 1
  return `${n} dipilih`
}

async function handleToggleBeranda(item) {
  if (item.status !== 'terbit' && !item.show_in_beranda) {
    alertError('Terbitkan infografik terlebih dahulu sebelum memilihnya ke Beranda.')
    return
  }

  if (item.show_in_beranda) {
    const { value: choice } = await Swal.fire({
      title: 'Atur Urutan Infografik Beranda',
      text: item.title,
      input: 'select',
      inputOptions: {
        '1': '✓ 1 dipilih',
        '2': '✓ 2 dipilih',
        '3': '✓ 3 dipilih',
        '4': '✓ 4 dipilih',
        '5': '✓ 5 dipilih',
        '6': '✓ 6 dipilih',
        off: 'Nonaktifkan / Lepas dari Beranda',
      },
      inputValue: String(item.beranda_order || 1),
      showCancelButton: true,
      confirmButtonText: 'Simpan',
      cancelButtonText: 'Batal',
      confirmButtonColor: '#e10600',
    })
    if (!choice) return

    togglingBerandaId.value = item.id
    try {
      const payload = choice === 'off' ? { action: 'off' } : { order: parseInt(choice, 10) }
      const res = await cmsResources.infografik.toggleBeranda(item.id, payload)
      await loadData()
      alertSuccess(res.message || 'Infografik Beranda berhasil diperbarui.')
    } catch (err) {
      alertError(err?.response?.data?.message || 'Gagal memperbarui pilihan Beranda.')
    } finally {
      togglingBerandaId.value = null
    }
    return
  }

  if (berandaCount.value >= 6) {
    alertError('Maksimal 6 infografik tampil di Beranda (2 kartu besar + 4 kartu kecil). Nonaktifkan salah satu terlebih dahulu.')
    return
  }

  togglingBerandaId.value = item.id
  try {
    const res = await cmsResources.infografik.toggleBeranda(item.id, {})
    await loadData()
    alertSuccess(res.message || 'Infografik berhasil dipilih untuk Beranda.')
  } catch (err) {
    alertError(err?.response?.data?.message || 'Gagal memilih infografik untuk Beranda.')
  } finally {
    togglingBerandaId.value = null
  }
}

async function handleDelete(item) {
  const confirmed = await confirmDelete(item.title)
  if (!confirmed) return
  try {
    await cmsResources.infografik.remove(item.id)
    alertSuccess('Infografik berhasil dihapus.')
    loadData()
  } catch (err) {
    alertError(err?.response?.data?.message || 'Gagal menghapus infografik.')
  }
}

function formatDate(val) {
  return formatCmsDate(val)
}

const CATEGORY_LABELS = {
  politik: 'Politik',
  hukum: 'Hukum',
  ruu: 'Hukum',
  kebijakan: 'Kebijakan Publik',
  ekonomi: 'Kebijakan Publik',
  'kebijakan-publik': 'Kebijakan Publik',
  opini: 'Opini Publik',
  'opini-publik': 'Opini Publik',
}

function getCategoryLabel(cat) {
  const key = String(cat || '').toLowerCase().trim()
  return CATEGORY_LABELS[key] || cat || '-'
}

const failedThumbIds = ref({})
function markThumbFailed(id) {
  failedThumbIds.value = { ...failedThumbIds.value, [id]: true }
}

onMounted(() => {
  loadData()
})
</script>

<template>
  <Head title="Kelola Infografik — Indonesia Strategy Forum" />

  <div class="p-4 sm:p-6 space-y-6 w-full">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 pb-4 border-b border-border">
      <div>
        <h1 class="text-xl sm:text-2xl font-bold tracking-tight text-foreground flex items-center gap-2 flex-wrap">
          <span>Kelola Infografik</span>
          <Badge class="bg-red-500/10 text-red-600 dark:text-red-400 border border-red-500/20 text-xs">
            {{ meta.total }} Total
          </Badge>
          <Badge class="bg-amber-500/10 text-amber-600 dark:text-amber-400 border border-amber-500/20 text-xs">
            Tampil Beranda: {{ berandaCount }}/6
          </Badge>
        </h1>
        <p class="text-xs sm:text-sm text-muted-foreground mt-1">
          Pilih hingga <strong>6 Infografik</strong> dari tabel untuk section Beranda (urutan #1–2 kartu besar, #3–6 kartu kecil).
        </p>
      </div>
      <Link v-if="canCreate" href="/cms/infografik/create" class="shrink-0">
        <Button class="h-8 px-2.5 text-xs sm:h-9 sm:px-4 sm:text-sm bg-red-600 hover:bg-red-700 text-white font-medium shadow-sm inline-flex items-center gap-1.5">
          <IconComponent name="Plus" :size="15" />
          <span>Tambah Infografik</span>
        </Button>
      </Link>
    </div>

    <div class="cms-sticky-filter flex flex-col sm:flex-row gap-3 items-stretch sm:items-center justify-between">
      <div class="relative w-full sm:w-80">
        <Input
          v-model="search"
          @input="onSearchInput"
          placeholder="Cari judul infografik..."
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
          id="filter-status-infografik"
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

    <LoadingIndicator v-if="loading && items.length === 0" text="Memuat daftar infografik..." />
    <ErrorMessage v-else-if="errorMsg" :message="errorMsg" @retry="loadData" />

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
            <TableHead class="w-12 text-center text-xs">#</TableHead>
            <TableHead class="w-20 text-center text-xs">Gambar</TableHead>
            <TableHead class="w-[38%]">Judul &amp; Slug</TableHead>
            <TableHead>Kategori</TableHead>
            <TableHead>Status</TableHead>
            <TableHead class="text-center whitespace-nowrap">Tampil di Beranda ({{ berandaCount }}/6)</TableHead>
            <TableHead>Tanggal</TableHead>
            <TableHead class="text-right">Aksi</TableHead>
          </TableRow>
        </TableHeader>
        <TableBody>
          <TableRow v-if="items.length === 0">
            <TableCell colspan="8" class="text-center py-10 text-muted-foreground text-sm">
              Tidak ada infografik ditemukan.
            </TableCell>
          </TableRow>
          <TableRow
            v-for="(item, idx) in items"
            :key="item.id"
            class="hover:bg-muted/30 transition border-b border-border/50"
          >
            <TableCell class="text-center text-xs font-mono text-muted-foreground">
              {{ (meta.current_page - 1) * meta.per_page + idx + 1 }}
            </TableCell>
            <TableCell class="py-2.5 px-2 text-center">
              <div class="w-14 h-10 rounded-md overflow-hidden border border-border bg-muted/60 mx-auto flex items-center justify-center shrink-0">
                <img
                  v-if="(item.thumbnail_url || item.image_url) && !failedThumbIds[item.id]"
                  :src="item.thumbnail_url || item.image_url"
                  :alt="item.image_alt || item.title"
                  class="w-full h-full object-cover"
                  loading="lazy"
                  @error="markThumbFailed(item.id)"
                />
                <IconComponent v-else name="Image" :size="16" class="text-muted-foreground/40" />
              </div>
            </TableCell>
            <TableCell class="py-3">
              <div class="font-semibold text-foreground text-sm leading-snug line-clamp-2">
                {{ item.title }}
              </div>
              <div class="text-xs text-muted-foreground font-mono mt-0.5 truncate">
                /infografik/{{ item.slug }}
              </div>
            </TableCell>
            <TableCell>
              <Badge
                variant="outline"
                class="pointer-events-none select-none bg-blue-500/10 text-blue-600 dark:text-blue-400 border border-blue-500/20 text-[9.5px] px-1.5 py-0.5 font-medium whitespace-nowrap"
              >
                {{ getCategoryLabel(item.category) }}
              </Badge>
            </TableCell>
            <TableCell>
              <StatusBadge :status="item.status" />
            </TableCell>
            <TableCell class="text-center whitespace-nowrap">
              <span v-if="item.status !== 'terbit'" class="text-xs text-muted-foreground/60">-</span>
              <div v-else-if="canEdit" class="inline-flex justify-center">
                <Button
                  v-if="item.show_in_beranda"
                  type="button"
                  size="sm"
                  variant="outline"
                  :disabled="togglingBerandaId === item.id"
                  class="h-7 px-2.5 text-[11px] bg-emerald-600 text-white font-bold hover:bg-emerald-700 border-emerald-600 shadow-xs inline-flex items-center cursor-pointer"
                  @click="handleToggleBeranda(item)"
                >
                  <IconComponent v-if="togglingBerandaId === item.id" name="Refresh" :size="12" class="mr-1 animate-spin" />
                  <span v-else>✓ {{ berandaSlotLabel(item.beranda_order) }}</span>
                </Button>
                <Button
                  v-else
                  type="button"
                  size="sm"
                  variant="outline"
                  :disabled="togglingBerandaId === item.id"
                  class="h-7 px-2.5 text-[11px] border-dashed border-emerald-600/60 text-emerald-700 dark:text-emerald-400 hover:bg-emerald-50 dark:hover:bg-emerald-950/40 inline-flex items-center font-medium cursor-pointer"
                  @click="handleToggleBeranda(item)"
                >
                  <IconComponent v-if="togglingBerandaId === item.id" name="Refresh" :size="12" class="mr-1 animate-spin" />
                  <span v-else>Pilih</span>
                </Button>
              </div>
              <span v-else class="text-xs text-muted-foreground">
                {{ item.show_in_beranda ? berandaSlotLabel(item.beranda_order) : '-' }}
              </span>
            </TableCell>
            <TableCell class="text-xs text-muted-foreground">
              {{ formatDate(item.published_at) }}
            </TableCell>
            <TableCell class="text-right">
              <div class="flex items-center justify-end gap-1.5">
                <Link v-if="canEdit" :href="`/cms/infografik/${item.id}/edit`">
                  <CmsActionButton icon="Edit" label="Edit Infografik" />
                </Link>
                <CmsActionButton
                  v-if="canDelete"
                  icon="Trash"
                  label="Hapus Infografik"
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
