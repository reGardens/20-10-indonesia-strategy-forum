<script setup>
import { useCmsPagination } from '@/Composables/useCmsPagination'
import { useFeaturePermission } from '@/Composables/useFeaturePermission'
import { ref, computed, onMounted } from 'vue'
import { Head, Link } from '@inertiajs/vue3'
import Swal from 'sweetalert2'
import CmsLayout from '@/Layouts/CmsLayout.vue'
import { cmsResources } from '@/api/services/isfCmsService'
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

const { canCreate, canEdit, canDelete } = useFeaturePermission('data_grafik')

const items = ref([])
const currentPage = useCmsPagination('/cms/data-grafik')
const perPage = ref(20)
const sliderCount = ref(0)
const loading = ref(true)
const errorMsg = ref('')
const reordering = ref(false)
const togglingSliderId = ref(null)
const togglingStatusId = ref(null)

const search = ref('')
const statusFilter = ref('')
const sliderFilter = ref('')
const sourceTypeFilter = ref('')
const aspekFilter = ref('')
let searchTimeout = null

const isFiltered = computed(() => Boolean(search.value || statusFilter.value || sliderFilter.value || sourceTypeFilter.value || aspekFilter.value))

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
      status: statusFilter.value || undefined,
      slider: sliderFilter.value || undefined,
      source_type: sourceTypeFilter.value || undefined,
      aspek: aspekFilter.value || undefined,
    })
    items.value = res.data || []
    sliderCount.value = Number(res.slider_count ?? 0)
  } catch (err) {
    errorMsg.value = err?.response?.data?.message || 'Gagal memuat daftar ISF Insight.'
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

function onFilterChange() {
  currentPage.value = 1
  loadData()
}

function setQuickSliderTab(val) {
  sliderFilter.value = val
  currentPage.value = 1
  loadData()
}

async function moveOrder(index, direction) {
  const targetIndex = index + direction
  if (targetIndex < 0 || targetIndex >= items.value.length) return
  if (reordering.value) return

  if (isFiltered.value) {
    alertError('Harap reset pencarian dan filter untuk mengubah urutan.')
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
    alertSuccess('Urutan ISF Insight berhasil diperbarui.')
  } catch (err) {
    items.value = original
    alertError(err?.response?.data?.message || 'Gagal memperbarui urutan grafik.')
  } finally {
    reordering.value = false
  }
}

async function handleToggleSlider(item) {
  if (item.is_sample) {
    alertError('Data uji (sample) tidak dapat ditampilkan di Slider Beranda.')
    return
  }
  if (item.status !== 'terbit' && !item.is_beranda) {
    alertError('Terbitkan grafik terlebih dahulu sebelum mengaktifkannya di Slider Beranda.')
    return
  }

  if (item.is_beranda) {
    const { value: choice } = await Swal.fire({
      title: 'Atur Slot Slider Beranda',
      text: item.title,
      input: 'select',
      inputOptions: {
        '1': 'Slot Slider #1',
        '2': 'Slot Slider #2',
        '3': 'Slot Slider #3',
        off: 'Nonaktifkan / Lepas dari Slider Beranda',
      },
      inputValue: String(Math.min(3, Math.max(1, Number(item.order) || 1))),
      showCancelButton: true,
      confirmButtonText: 'Simpan',
      cancelButtonText: 'Batal',
      confirmButtonColor: '#e10600',
    })
    if (!choice) return

    togglingSliderId.value = item.id
    try {
      const payload = choice === 'off' ? { action: 'off' } : { order: parseInt(choice, 10) }
      const res = await cmsResources.dataGrafik.toggleBeranda(item.id, payload)
      await loadData()
      alertSuccess(res.message || 'Slider Beranda berhasil diperbarui.')
    } catch (err) {
      alertError(err?.response?.data?.message || 'Gagal mengubah slot Slider Beranda.')
    } finally {
      togglingSliderId.value = null
    }
    return
  }

  if (sliderCount.value >= 3) {
    alertError('Maksimal 3 ISF Insight aktif di Slider Beranda. Nonaktifkan salah satu terlebih dahulu.')
    return
  }

  togglingSliderId.value = item.id
  try {
    const res = await cmsResources.dataGrafik.toggleBeranda(item.id, {})
    await loadData()
    alertSuccess(res.message || 'ISF Insight berhasil ditambahkan ke Slider Beranda.')
  } catch (err) {
    alertError(err?.response?.data?.message || 'Gagal mengaktifkan di Slider Beranda.')
  } finally {
    togglingSliderId.value = null
  }
}

async function handleToggleStatus(item) {
  togglingStatusId.value = item.id
  try {
    const res = await cmsResources.dataGrafik.toggleStatus(item.id)
    await loadData()
    alertSuccess(res.message || 'Status grafik diperbarui.')
  } catch (err) {
    alertError(err?.response?.data?.message || 'Gagal mengubah status grafik.')
  } finally {
    togglingStatusId.value = null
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

onMounted(loadData)
</script>

<template>
  <Head title="Kelola ISF Insight & Data Grafik — Indonesia Strategy Forum" />

  <div class="p-4 sm:p-6 space-y-6 w-full">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 pb-4 border-b border-border">
      <div>
        <h1 class="text-xl sm:text-2xl font-bold tracking-tight text-foreground flex items-center gap-2 flex-wrap">
          <span>Kelola ISF Insight &amp; Data Grafik</span>
          <Badge class="bg-red-500/10 text-red-600 dark:text-red-400 border border-red-500/20 text-xs">
            {{ items.length }} Total
          </Badge>
          <Badge class="bg-emerald-500/10 text-emerald-600 dark:text-emerald-400 border border-emerald-500/20 text-xs">
            Slider Beranda: {{ sliderCount }}/3
          </Badge>
        </h1>
        <p class="text-xs sm:text-sm text-muted-foreground mt-1">
          Pilih hingga <strong>3 ISF Insight</strong> aktif dari kolom Slider Beranda pada tabel untuk ditayangkan di Beranda publik.
        </p>
      </div>
      <Link v-if="canCreate" href="/cms/data-grafik/create" class="shrink-0">
        <Button class="h-8 px-2.5 text-xs sm:h-9 sm:px-4 sm:text-sm bg-red-600 hover:bg-red-700 text-white font-medium shadow-sm inline-flex items-center gap-1.5">
          <IconComponent name="Plus" :size="15" />
          <span>Tambah Insight Baru</span>
        </Button>
      </Link>
    </div>

    <!-- Filters (tanpa tab filter) -->
    <div class="cms-sticky-filter space-y-3">
      <div class="flex flex-col sm:flex-row gap-3 items-stretch sm:items-center justify-between">
        <div class="relative w-full sm:w-80">
          <Input
            v-model="search"
            @input="onSearchInput"
            placeholder="Cari judul grafik atau analis..."
            class="pl-9 h-9 text-xs"
          />
          <IconComponent
            name="Search"
            :size="16"
            class="absolute left-3 top-2.5 text-muted-foreground pointer-events-none"
          />
        </div>

        <div class="flex flex-wrap items-center gap-2 w-full sm:w-auto justify-start py-0.5">
          <FilterSelect
            id="filter-aspek-grafik"
            v-model="aspekFilter"
            placeholder="Semua Aspek"
            :options="[
              { value: 'Komunikasi Pemerintah', label: 'Komunikasi Pemerintah' },
              { value: 'Kinerja', label: 'Kinerja' },
              { value: 'Program Strategis', label: 'Program Strategis' },
              { value: 'Pelayanan Publik', label: 'Pelayanan Publik' },
              { value: 'Capaian', label: 'Capaian' }
            ]"
            @change="onFilterChange"
          />
          <FilterSelect
            id="filter-source-grafik"
            v-model="sourceTypeFilter"
            placeholder="Semua Sumber"
            :options="[
              { value: 'internal', label: 'Internal ISF' },
              { value: 'eksternal', label: 'Eksternal' }
            ]"
            @change="onFilterChange"
          />
          <FilterSelect
            id="filter-status-grafik"
            v-model="statusFilter"
            placeholder="Semua Status"
            :options="[
              { value: 'terbit', label: 'Terbit' },
              { value: 'draf', label: 'Draf' }
            ]"
            @change="onFilterChange"
          />
        </div>
      </div>
    </div>

    <LoadingIndicator v-if="loading && items.length === 0" text="Memuat grafik..." />
    <ErrorMessage v-else-if="errorMsg" :message="errorMsg" @retry="loadData" />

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
            <TableHead class="w-[36%]">Judul Grafik &amp; Sumber</TableHead>
            <TableHead>Satuan</TableHead>
            <TableHead>Status</TableHead>
            <TableHead class="text-center whitespace-nowrap">Slider Beranda ({{ sliderCount }}/3)</TableHead>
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
              <span class="font-bold text-foreground min-w-[1.5rem] text-center">
                {{ (currentPage - 1) * perPage + idx + 1 }}
              </span>
            </TableCell>
            <TableCell class="py-3 text-foreground text-sm">
              <div class="font-semibold line-clamp-2">{{ item.title }}</div>
              <div class="flex flex-wrap items-center gap-1.5 mt-1">
                <Badge
                  variant="outline"
                  :class="[
                    'text-[9.5px] px-1.5 py-0 font-semibold',
                    item.source_type === 'eksternal'
                      ? 'bg-sky-500/10 text-sky-600 dark:text-sky-400 border-sky-500/20'
                      : 'bg-red-500/10 text-red-600 dark:text-red-400 border-red-500/20'
                  ]"
                >
                  {{ item.source_type === 'eksternal' ? 'Data Eksternal' : 'Sintesis ISF' }}
                </Badge>
                <Badge
                  v-if="item.aspek_evaluasi"
                  variant="outline"
                  class="text-[9.5px] px-1.5 py-0 font-semibold bg-neutral-500/10 text-foreground border-border"
                >
                  {{ item.aspek_evaluasi }}
                </Badge>
                <Badge
                  v-if="item.overall_verdict"
                  variant="outline"
                  class="text-[9.5px] px-1.5 py-0 font-semibold bg-emerald-500/10 text-emerald-700 dark:text-emerald-300 border-emerald-500/20"
                >
                  {{ item.overall_verdict }}
                </Badge>
                <Badge
                  v-if="item.sosoks && item.sosoks.length > 0"
                  variant="outline"
                  class="text-[9.5px] px-1.5 py-0 font-semibold bg-blue-500/10 text-blue-700 dark:text-blue-300 border-blue-500/20"
                >
                  {{ item.sosoks.length }} Sosok
                </Badge>
                <Badge
                  v-if="item.is_sample"
                  variant="outline"
                  class="text-[9.5px] px-1.5 py-0 font-semibold bg-amber-500/10 text-amber-600 dark:text-amber-400 border-amber-500/20"
                >
                  Data Uji
                </Badge>
                <span v-if="item.article?.title" class="text-[11px] text-muted-foreground truncate max-w-[220px]">
                  → {{ item.article.title }}
                </span>
                <span v-else-if="item.author_name" class="text-[11px] text-muted-foreground">
                  — {{ item.author_name }}
                </span>
              </div>
            </TableCell>
            <TableCell class="text-xs text-muted-foreground font-mono">
              {{ item.unit || '-' }}
            </TableCell>
            <TableCell>
              <button
                v-if="canEdit"
                type="button"
                :disabled="togglingStatusId === item.id"
                title="Klik untuk ubah cepat status Terbit / Draf"
                class="cursor-pointer hover:opacity-80 transition disabled:opacity-50"
                @click="handleToggleStatus(item)"
              >
                <StatusBadge :status="item.status" />
              </button>
              <StatusBadge v-else :status="item.status" />
            </TableCell>
            <TableCell class="text-center whitespace-nowrap">
              <span v-if="item.is_sample || item.status !== 'terbit'" class="text-xs text-muted-foreground/60">
                -
              </span>
              <div v-else-if="canEdit" class="inline-flex justify-center">
                <Button
                  v-if="item.is_beranda"
                  type="button"
                  size="sm"
                  variant="outline"
                  :disabled="togglingSliderId === item.id"
                  class="h-7 px-2.5 text-[11px] bg-emerald-600 text-white font-bold hover:bg-emerald-700 border-emerald-600 shadow-xs inline-flex items-center cursor-pointer"
                  @click="handleToggleSlider(item)"
                >
                  <IconComponent v-if="togglingSliderId === item.id" name="Refresh" :size="12" class="mr-1 animate-spin" />
                  <span v-else>✓ Slider #{{ Math.max(1, Number(item.order) || 1) }}</span>
                </Button>
                <Button
                  v-else
                  type="button"
                  size="sm"
                  variant="outline"
                  :disabled="togglingSliderId === item.id"
                  class="h-7 px-2.5 text-[11px] border-dashed border-emerald-600/60 text-emerald-700 dark:text-emerald-400 hover:bg-emerald-50 dark:hover:bg-emerald-950/40 inline-flex items-center font-medium cursor-pointer"
                  @click="handleToggleSlider(item)"
                >
                  <IconComponent v-if="togglingSliderId === item.id" name="Refresh" :size="12" class="mr-1 animate-spin" />
                  <span v-else>Pilih Slider</span>
                </Button>
              </div>
              <span v-else class="text-xs text-muted-foreground">
                {{ item.is_beranda ? `Slider #${Math.max(1, Number(item.order) || 1)}` : '-' }}
              </span>
            </TableCell>
            <TableCell class="text-right">
              <div class="flex items-center justify-end gap-1.5">
                <Link v-if="canEdit" :href="`/cms/data-grafik/${item.id}/edit`">
                  <CmsActionButton icon="Edit" label="Edit Grafik" />
                </Link>
                <CmsActionButton
                  v-if="canDelete"
                  icon="Trash"
                  label="Hapus Grafik"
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
