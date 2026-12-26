<script setup>
import { ref, computed, onMounted } from 'vue'
import { Head, Link, router, usePage } from '@inertiajs/vue3'
import CmsLayout from '@/Layouts/CmsLayout.vue'
import { cmsResources, errorMessage } from '@/api/services/isfCmsService'
import { formatCmsDate } from '@/Utils/formatters'
import { activeCategories as CATEGORIES, loadCategories, getSubcategoriesFor, getAllSubcategories, getSubcategoryLabel } from '@/Pages/Cms/Isf/options'
import { alertSuccess, alertError, confirmAction, confirmDelete } from '@/Composables/useAlert'
import { useCmsBatchSelection } from '@/Composables/useCmsBatchSelection'
import { useFeaturePermission } from '@/Composables/useFeaturePermission'
import CmsBatchToolbar from '@/Pages/Cms/components/shared/CmsBatchToolbar.vue'
import Swal from 'sweetalert2'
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

const { canEdit, canDelete } = useFeaturePermission('surat_pembaca')

const page = usePage()
const userRoles = computed(() => {
  const roles = page.props.auth?.user?.roles || []
  if (Array.isArray(roles)) {
    return roles.map((r) => (typeof r === 'string' ? r : r.name))
  }
  return []
})
const canApprove = computed(() => {
  return userRoles.value.includes('admin') || userRoles.value.includes('super-admin')
})
const isSuperAdmin = computed(() => userRoles.value.includes('super-admin'))
const togglingHideId = ref(null)

function isPending(item) {
  if (!item) return false
  const modStatus = item.moderation_status
  const status = item.status
  if (modStatus === 'disetujui' || status === 'disetujui' || status === 'terbit') return false
  if (modStatus === 'ditolak' || status === 'ditolak') return false
  return true
}

function isApproved(item) {
  if (!item) return false
  return item.moderation_status === 'disetujui' || item.status === 'disetujui' || item.status === 'terbit'
}

const items = ref([])
const loading = ref(true)
const loadError = ref('')
const search = ref('')
const statusFilter = ref('')
const categoryFilter = ref('')
const subcategoryFilter = ref('')
const currentPage = ref(1)
const perPage = ref(20)
let searchTimeout = null

const subcategoryFilterOptions = computed(() => {
  return categoryFilter.value
    ? getSubcategoriesFor(categoryFilter.value)
    : getAllSubcategories()
})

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
    return row ? { id, title: row.title || row.judul_surat, meta: [row.category, row.subcategory ? getSubcategoryLabel(row.category, row.subcategory) : ''].filter(Boolean).join(' / ') } : { id, title: '', meta: '' }
  })
)

const batchCategory = ref('')
const batchSubcategory = ref('')
const visibleItemIds = computed(() => paginatedItems.value.map((it) => it.id))
const batchSubcategoryOptions = computed(() => (batchCategory.value ? getSubcategoriesFor(batchCategory.value) : []))

function onBatchCategoryChange() {
  if (!batchSubcategoryOptions.value.some((s) => s.value === batchSubcategory.value)) {
    batchSubcategory.value = ''
  }
}

async function handleBatchMove() {
  if (!selectedIds.value.length || !batchCategory.value) return
  const ok = await confirmAction({
    title: 'Pindahkan Kategori Artikel by Member',
    text: `Pindahkan ${selectedIds.value.length} item terpilih ke kategori baru?`,
    confirmText: 'Ya, Pindahkan',
  })
  if (!ok) return
  batchBusy.value = true
  try {
    const res = await cmsResources.suratPembaca.batch({
      action: 'move_category',
      ids: selectedIds.value,
      category: batchCategory.value,
      subcategory: batchSubcategoryOptions.value.length ? (batchSubcategory.value || null) : null,
    })
    alertSuccess(res.message || 'Kategori berhasil diperbarui.')
    exitSelectionMode()
    batchCategory.value = ''
    batchSubcategory.value = ''
    loadData()
  } catch (err) {
    alertError(errorMessage(err, 'Gagal memindahkan kategori.'))
  } finally {
    batchBusy.value = false
  }
}

async function handleBatchDelete() {
  if (!selectedIds.value.length) return
  const ok = await confirmDelete(`${selectedIds.value.length} artikel by member terpilih`)
  if (!ok) return
  batchBusy.value = true
  try {
    const res = await cmsResources.suratPembaca.batch({
      action: 'delete',
      ids: selectedIds.value,
    })
    alertSuccess(res.message || 'Item terpilih berhasil dihapus.')
    exitSelectionMode()
    loadData()
  } catch (err) {
    alertError(errorMessage(err, 'Gagal menghapus item terpilih.'))
  } finally {
    batchBusy.value = false
  }
}

const paginatedItems = computed(() => {
  const start = (currentPage.value - 1) * perPage.value
  return items.value.slice(start, start + perPage.value)
})

async function loadData() {
  loading.value = true
  loadError.value = ''
  try {
    const res = await cmsResources.suratPembaca.list({
      q: search.value || undefined,
      status: statusFilter.value || undefined,
      category: categoryFilter.value || undefined,
      subcategory: subcategoryFilter.value || undefined,
    })
    items.value = res.data?.data || res.data || []
  } catch (err) {
    loadError.value = errorMessage(err, 'Gagal memuat antrean artikel by member.')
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

function onStatusChange(status) {
  statusFilter.value = status
  currentPage.value = 1
  loadData()
}

function onCategoryChange() {
  if (
    subcategoryFilter.value &&
    !subcategoryFilterOptions.value.some((s) => s.value === subcategoryFilter.value)
  ) {
    subcategoryFilter.value = ''
  }
  currentPage.value = 1
  loadData()
}

function onSubcategoryChange() {
  currentPage.value = 1
  loadData()
}

async function handleApprove(item) {
  if (!canApprove.value) {
    alertError('Hanya role Admin dan Super Admin yang memiliki wewenang untuk menyetujui artikel.')
    return
  }

  try {
    await cmsResources.suratPembaca.approve(item.id)
    alertSuccess(`Artikel "${item.title || item.judul_surat}" berhasil disetujui untuk tayang.`)
    loadData()
  } catch (err) {
    alertError(errorMessage(err, 'Gagal menyetujui artikel.'))
  }
}

async function handleReject(item) {
  const result = await Swal.fire({
    title: 'Tolak Naskah Artikel',
    html: `
      <div class="text-left text-xs text-muted-foreground space-y-1 mb-3">
        <p>Tuliskan alasan penolakan atau catatan evaluasi redaksi untuk artikel <strong>"${item.title || item.judul_surat}"</strong>.</p>
        <p class="text-red-500 font-medium">Catatan ini akan dikirimkan otomatis ke email penulis (${item.sender_email || item.email_pengirim || 'penulis'}). Artikel yang ditolak tidak dapat disetujui lagi.</p>
      </div>
    `,
    input: 'textarea',
    inputPlaceholder: 'Tuliskan alasan penolakan naskah (mis. topik belum sesuai fokus editorial, data rujukan kurang valid, dll)...',
    inputAttributes: {
      'aria-label': 'Alasan penolakan',
      rows: '4',
      class: 'swal2-textarea text-xs'
    },
    inputValidator: (value) => {
      if (!value || !value.trim()) {
        return 'Alasan penolakan wajib diisi sebagai catatan evaluasi bagi penulis!'
      }
    },
    showCancelButton: true,
    confirmButtonText: 'Tolak & Kirim Catatan',
    cancelButtonText: 'Batal',
    confirmButtonColor: '#dc2626',
    cancelButtonColor: '#6b7280',
    reverseButtons: true,
  })

  if (!result.isConfirmed) return
  const reason = result.value

  // Tampilkan loading modal selama backend memproses penolakan dan mengirim email SMTP
  Swal.fire({
    title: 'Memproses Penolakan...',
    html: '<p class="text-xs text-muted-foreground mt-1">Menyimpan status dan mengirim catatan evaluasi ke email penulis...</p>',
    allowOutsideClick: false,
    allowEscapeKey: false,
    showConfirmButton: false,
    didOpen: () => {
      Swal.showLoading()
    }
  })

  try {
    await cmsResources.suratPembaca.reject(item.id, reason)
    Swal.close()
    alertSuccess(`Artikel "${item.title || item.judul_surat}" telah ditolak dan catatan evaluasi telah dikirimkan ke email penulis.`)
    loadData()
  } catch (err) {
    Swal.close()
    alertError(errorMessage(err, 'Gagal menolak artikel.'))
  }
}

async function handleToggleHide(item) {
  if (!isSuperAdmin.value) {
    alertError('Hanya Super Admin yang berwenang menyembunyikan artikel member.')
    return
  }
  togglingHideId.value = item.id
  try {
    const res = await cmsResources.suratPembaca.toggleHide(item.id)
    const updated = res?.data || {}
    item.is_hidden = Boolean(updated.is_hidden ?? !item.is_hidden)
    alertSuccess(res?.message || (item.is_hidden ? 'Artikel disembunyikan dari publik.' : 'Artikel ditampilkan kembali di publik.'))
  } catch (err) {
    alertError(errorMessage(err, 'Gagal mengubah visibilitas artikel member.'))
  } finally {
    togglingHideId.value = null
  }
}

function formatDate(val) {
  return formatCmsDate(val)
}

function categoryBadgeClass(cat) {
  const c = String(cat || '').toLowerCase()
  if (c === 'politik') return 'bg-blue-500/10 text-blue-600 dark:text-blue-400 border-blue-500/20'
  if (c === 'hukum') return 'bg-amber-500/10 text-amber-600 dark:text-amber-400 border-amber-500/20'
  return 'bg-emerald-500/10 text-emerald-600 dark:text-emerald-400 border-emerald-500/20'
}

function getInitials(name) {
  if (!name) return 'M'
  return name
    .split(' ')
    .slice(0, 2)
    .map(w => w[0])
    .join('')
    .toUpperCase()
}

onMounted(async () => {
  await loadCategories()
  loadData()
})
</script>

<template>
  <Head title="Moderasi Artikel by Member — Indonesia Strategy Forum" />

  <div class="p-4 sm:p-6 space-y-6 w-full">
    <!-- Header (No Manual Add Button per requirement) -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 pb-4 border-b border-border">
      <div>
        <h1 class="text-xl sm:text-2xl font-bold tracking-tight text-foreground flex items-center gap-2 flex-wrap">
          <span>Moderasi Artikel by Member</span>
          <Badge class="bg-red-500/10 text-red-600 dark:text-red-400 border border-red-500/20 text-xs">
            {{ items.length }} Total
          </Badge>
        </h1>
        <p class="text-xs sm:text-sm text-muted-foreground mt-1">
          Antrean artikel opini dari kontribusi member terverifikasi. Hanya artikel berstatus disetujui yang tampil di portal publik ISF.
        </p>
      </div>
    </div>

    <!-- Filters: Search + Kategori + Status Dropdown -->
    <div class="cms-sticky-filter flex flex-col md:flex-row gap-3 items-stretch md:items-center justify-between">
      <div class="relative w-full md:w-72">
        <Input
          v-model="search"
          placeholder="Cari nama penulis, kota, atau judul artikel..."
          @input="onSearchInput"
          class="pl-9 h-9 text-xs"
        />
        <IconComponent
          name="Search"
          :size="16"
          class="absolute left-3 top-2.5 text-muted-foreground pointer-events-none"
        />
      </div>

      <div class="flex flex-wrap items-center gap-2 sm:gap-3 w-full md:w-auto justify-start md:justify-end py-0.5">
        <FilterSelect
          id="filter-kategori-letter"
          v-model="categoryFilter"
          placeholder="Semua Kategori"
          :options="CATEGORIES"
          class="w-full sm:w-44 lg:w-48"
          @change="onCategoryChange"
        />

        <FilterSelect
          id="filter-subkategori-letter"
          v-model="subcategoryFilter"
          placeholder="Semua Sub-Kategori"
          :options="subcategoryFilterOptions"
          class="w-full sm:w-48 lg:w-52"
          @change="onSubcategoryChange"
        />

        <FilterSelect
          id="filter-status-letter"
          v-model="statusFilter"
          placeholder="Semua Status"
          :options="[
            { value: 'pending', label: 'Pending' },
            { value: 'disetujui', label: 'Disetujui' },
            { value: 'ditolak', label: 'Ditolak' }
          ]"
          class="w-full sm:w-44 lg:w-48"
          @change="onStatusChange"
        />

        <CmsBatchToolbar
          v-if="canEdit || canDelete"
          @start="toggleSelectionMode"
          :selection-mode="selectionMode"
          :selected-count="selectedCount"
          :selected-items="batchSelectedItems"
          item-label="surat"
          meta-label="Kategori"
          move-title="Pindah Kategori & Sub-Kategori"
          :busy="batchBusy"
          :can-move="canEdit"
          :can-delete="canDelete"
          :move-disabled="!batchCategory"
          move-label="Pindahkan Kategori"
          @move="handleBatchMove"
          @delete="handleBatchDelete"
          @close="exitSelectionMode"
        >
          <template #move-controls>
            <FilterSelect
              id="batch-letter-kategori"
              v-model="batchCategory"
              placeholder="Pindah Kategori"
              aria-label="Pindah Kategori"
              :options="CATEGORIES.filter((c) => c.value)"
              class="w-full"
              @change="onBatchCategoryChange"
            />
            <FilterSelect
              id="batch-letter-subkategori"
              v-model="batchSubcategory"
              :placeholder="!batchCategory ? 'Pindah Sub-Kategori (pilih kategori dulu)' : (batchSubcategoryOptions.length ? 'Pindah Sub-Kategori (opsional)' : 'Kategori ini tanpa sub-kategori')"
              aria-label="Pindah Sub-Kategori"
              :options="batchSubcategoryOptions"
              :disabled="batchSubcategoryOptions.length === 0"
              class="w-full"
            />
          </template>
        </CmsBatchToolbar>
      </div>
    </div>


    <!-- Table Container -->
    <LoadingIndicator v-if="loading && items.length === 0" text="Memuat antrean artikel by member..." />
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
                  aria-label="Pilih semua artikel by member di halaman ini"
                  class="h-3.5 w-3.5 rounded border-border accent-red-600 cursor-pointer"
                  :checked="isAllSelected(visibleItemIds)"
                  @change="toggleSelectAll(visibleItemIds)"
                />
                <span>#</span>
              </div>
            </TableHead>
            <TableHead class="w-60 max-w-[240px]">Penulis</TableHead>
            <TableHead class="min-w-[340px]">Artikel & Kategori</TableHead>
            <TableHead class="w-36">Waktu Masuk</TableHead>
            <TableHead class="w-28 text-center">Status</TableHead>
            <TableHead v-if="isSuperAdmin" class="w-24 text-center">Hide</TableHead>
            <TableHead class="w-[1%] whitespace-nowrap text-center">Aksi</TableHead>
          </TableRow>
        </TableHeader>
        <TableBody>
          <TableRow v-if="items.length === 0">
            <TableCell :colspan="isSuperAdmin ? 7 : 6" class="text-center py-10 text-muted-foreground text-sm">
              Tidak ada antrean artikel by member ditemukan.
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
                  :aria-label="`Pilih artikel ${item.title || item.judul_surat}`"
                  class="h-3.5 w-3.5 rounded border-border accent-red-600 cursor-pointer"
                  :checked="isSelected(item.id)"
                  @change="toggleRow(item.id)"
                />
                <span>{{ idx + 1 + (currentPage - 1) * perPage }}</span>
              </div>
            </TableCell>

            <!-- Penulis + Foto Penulis -->
            <TableCell class="py-3 max-w-[240px]">
              <div class="flex items-center gap-3">
                <!-- Square Avatar with subtle rounded-lg -->
                <div class="w-11 h-11 rounded-lg overflow-hidden border border-border bg-muted shrink-0 flex items-center justify-center">
                  <img
                    v-if="item.author_avatar"
                    :src="item.author_avatar"
                    :alt="item.sender_name || 'Penulis'"
                    class="w-full h-full object-cover"
                  />
                  <div
                    v-else
                    class="w-full h-full flex items-center justify-center font-bold text-xs bg-red-600/10 text-red-600 font-space-grotesk"
                  >
                    {{ getInitials(item.sender_name || item.nama_pengirim) }}
                  </div>
                </div>

                <div class="min-w-0 max-w-[170px]">
                  <div class="font-semibold text-foreground text-sm leading-snug truncate max-w-[170px]" :title="item.sender_name || item.nama_pengirim">
                    {{ item.sender_name || item.nama_pengirim }}
                  </div>
                  <div v-if="item.author_role" class="text-[11px] text-muted-foreground truncate max-w-[170px] font-medium" :title="item.author_role">
                    {{ item.author_role }}
                  </div>
                  <div class="text-xs text-muted-foreground mt-0.5 truncate max-w-[170px]">
                    {{ item.sender_city || item.kota_domisili || 'Indonesia' }}
                  </div>
                  <div class="text-[11px] text-muted-foreground font-mono truncate max-w-[170px]" :title="item.sender_email || item.email_pengirim">
                    {{ item.sender_email || item.email_pengirim }}
                  </div>
                </div>
              </div>
            </TableCell>

            <!-- Judul, Kategori & Cuplikan Konten -->
            <TableCell>
              <div class="flex items-start gap-3">
                <div
                  v-if="item.image_url"
                  class="w-16 h-11 rounded-md overflow-hidden border border-border bg-neutral-900 shrink-0 mt-0.5 hidden sm:block"
                >
                  <img
                    :src="item.image_url"
                    :alt="item.image_alt || item.title || 'Sampul'"
                    class="w-full h-full object-cover"
                  />
                </div>

                <div class="space-y-1 min-w-0 flex-1">
                  <div class="flex items-center gap-1.5 flex-wrap">
                    <span
                      class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wider border"
                      :class="categoryBadgeClass(item.category)"
                    >
                      {{ item.category || 'Kebijakan' }}
                    </span>
                    <span v-if="item.subcategory" class="text-[10px] text-muted-foreground font-mono">
                      · {{ getSubcategoryLabel(item.category, item.subcategory) }}
                    </span>
                    <span v-if="item.reading_minutes" class="text-[10px] text-muted-foreground">
                      · {{ item.reading_minutes }} mnt baca
                    </span>
                  </div>

                  <div>
                    <Link
                      :href="`/cms/surat-pembaca/${item.id}`"
                      class="font-semibold text-foreground text-xs sm:text-sm leading-snug hover:underline hover:text-red-600 transition inline-block"
                      title="Buka Detail Artikel"
                    >
                      {{ item.title || item.judul_surat }}
                    </Link>
                  </div>

                  <p class="text-xs text-muted-foreground line-clamp-2 leading-relaxed">
                    {{ item.summary || item.body || item.isi_surat }}
                  </p>

                  <div
                    v-if="(item.moderation_status === 'ditolak' || item.status === 'ditolak') && (item.moderation_notes || item.catatan_redaksi)"
                    class="mt-1 text-[11px] text-rose-600 bg-rose-500/10 px-2 py-0.5 rounded border border-rose-500/20 inline-block font-medium"
                  >
                    Alasan Ditolak: {{ item.moderation_notes || item.catatan_redaksi }}
                  </div>
                  <div
                    v-else-if="item.moderation_notes || item.catatan_redaksi"
                    class="mt-1 text-[11px] text-amber-600 bg-amber-500/10 px-2 py-0.5 rounded border border-amber-500/20 inline-block"
                  >
                    Catatan: {{ item.moderation_notes || item.catatan_redaksi }}
                  </div>
                </div>
              </div>
            </TableCell>

            <!-- Waktu Masuk -->
            <TableCell class="text-xs text-muted-foreground whitespace-nowrap">
              {{ formatDate(item.created_at) }}
            </TableCell>

            <!-- Status Badge (No Animation per requirement) -->
            <TableCell class="text-center">
              <span
                v-if="item.moderation_status === 'disetujui' || item.status === 'disetujui'"
                class="inline-block px-2.5 py-0.5 text-xs font-semibold rounded bg-emerald-500/10 text-emerald-600 border border-emerald-500/20"
              >
                Disetujui
              </span>
              <span
                v-else-if="item.moderation_status === 'ditolak' || item.status === 'ditolak'"
                class="inline-block px-2.5 py-0.5 text-xs font-semibold rounded bg-rose-500/10 text-rose-600 border border-rose-500/20"
              >
                Ditolak
              </span>
              <span
                v-else
                class="inline-block px-2.5 py-0.5 text-xs font-semibold rounded bg-amber-500/10 text-amber-600 border border-amber-500/20"
              >
                Pending
              </span>
            </TableCell>

            <!-- Kolom Toggle Hide (Khusus Super Admin & hanya jika sudah Disetujui) -->
            <TableCell v-if="isSuperAdmin" class="text-center whitespace-nowrap">
              <div v-if="isApproved(item)" class="inline-flex flex-col items-center gap-1">
                <button
                  type="button"
                  role="switch"
                  :aria-checked="!item.is_hidden"
                  :aria-label="!item.is_hidden ? `Sembunyikan artikel ${item.title || item.judul_surat}` : `Tampilkan artikel ${item.title || item.judul_surat}`"
                  :data-testid="`letter-toggle-hide-${item.id}`"
                  :disabled="togglingHideId === item.id"
                  :title="item.is_hidden ? 'Disembunyikan di publik (klik untuk tampilkan)' : 'Tampil di publik (klik untuk sembunyikan)'"
                  :class="[
                    'relative inline-flex h-5 w-9 shrink-0 cursor-pointer rounded-full border-2 border-transparent transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring disabled:opacity-50',
                    !item.is_hidden ? 'bg-emerald-500' : 'bg-muted-foreground/30',
                  ]"
                  @click="handleToggleHide(item)"
                >
                  <span
                    :class="[
                      'pointer-events-none inline-block h-4 w-4 transform rounded-full bg-white shadow-sm ring-0 transition-transform',
                      !item.is_hidden ? 'translate-x-4' : 'translate-x-0',
                    ]"
                  />
                </button>
                <span class="text-[10px] font-medium" :class="!item.is_hidden ? 'text-emerald-600 dark:text-emerald-400' : 'text-muted-foreground'">
                  {{ item.is_hidden ? 'Hide' : 'Tampil' }}
                </span>
              </div>
              <span v-else class="text-xs text-muted-foreground/60" title="Toggle Hide hanya aktif untuk artikel berstatus Disetujui">-</span>
            </TableCell>

            <!-- Aksi: CTA Detail, Setujui (Hanya jika pending), Tolak (Hanya jika pending) -->
            <TableCell class="text-right whitespace-nowrap">
              <div class="flex items-center justify-end gap-1.5">
                <CmsActionButton
                  icon="Eye"
                  label="Lihat Detail Naskah"
                  @click="router.visit(`/cms/surat-pembaca/${item.id}`)"
                />

                <!-- Quick Approve Button (Hanya jika pending & belum pernah ditolak/disetujui) -->
                <CmsActionButton
                  v-if="canApprove && canEdit && isPending(item)"
                  icon="Check"
                  label="Setujui & Terbitkan Artikel"
                  tone="success"
                  @click="handleApprove(item)"
                />

                <!-- Status note if not admin/super-admin -->
                <span
                  v-else-if="!canApprove && isPending(item)"
                  class="text-[10px] text-muted-foreground italic px-1"
                  title="Persetujuan hanya dapat dilakukan oleh Admin dan Super Admin"
                >
                  Butuh Admin
                </span>

                <!-- Quick Reject Button (Hanya jika pending & belum pernah disetujui/ditolak) -->
                <CmsActionButton
                  v-if="canEdit && isPending(item)"
                  icon="X"
                  label="Tolak Naskah"
                  tone="warning"
                  @click="handleReject(item)"
                />
              </div>
            </TableCell>
          </TableRow>
        </TableBody>
      </Table>
    </div>
  </div>
</template>
