<script setup>
import { useCmsPagination } from '@/Composables/useCmsPagination'
import { useFeaturePermission } from '@/Composables/useFeaturePermission'
import { ref, computed, onMounted } from 'vue'
import { Head, Link } from '@inertiajs/vue3'
import Swal from 'sweetalert2'
import CmsLayout from '@/Layouts/CmsLayout.vue'
import { cmsResources, errorMessage } from '@/api/services/isfCmsService'
import { formatCmsDate } from '@/Utils/formatters'
import { alertSuccess, alertError, confirmDelete } from '@/Composables/useAlert'
import StatusBadge from '@/Pages/Cms/components/shared/StatusBadge.vue'
import LoadingIndicator from '@/Pages/Cms/components/shared/LoadingIndicator.vue'
import ErrorMessage from '@/Pages/Cms/components/shared/ErrorMessage.vue'
import CmsActionButton from '@/Components/Cms/CmsActionButton.vue'
import {
  Button,
  Input,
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

const { canCreate, canEdit, canDelete } = useFeaturePermission('pengaturan_halaman')

const items = ref([])
const loading = ref(true)
const loadError = ref('')
const search = ref('')
const statusFilter = ref('')
const togglingLatestId = ref(null)
const togglingPopularId = ref(null)
const latestCount = ref(0)
const currentPage = useCmsPagination()
const perPage = ref(20)
let searchTimeout = null

const popularCount = computed(() => items.value.filter((it) => Boolean(it.is_popular)).length)

const paginatedItems = computed(() => {
  const start = (currentPage.value - 1) * perPage.value
  return items.value.slice(start, start + perPage.value)
})

async function loadData() {
  loading.value = true
  loadError.value = ''
  try {
    const res = await cmsResources.mediaSorotan.list({
      per_page: 500,
      q: search.value || undefined,
      status: statusFilter.value || undefined
    })
    const list = Array.isArray(res) ? res : (res?.data || [])
    items.value = [...list].sort((a, b) => (Number(a.order) || 0) - (Number(b.order) || 0))
    latestCount.value = Number(res?.latest_count ?? list.filter((it) => Boolean(it.show_in_latest)).length)
  } catch (err) {
    loadError.value = errorMessage(err, 'Gagal memuat data media sorotan.')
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

async function handleToggleLatest(item) {
  if (item.status !== 'terbit' && !item.show_in_latest) {
    alertError('Terbitkan media sorotan terlebih dahulu sebelum menampilkannya di Tab Latest Beranda.')
    return
  }

  if (item.show_in_latest) {
    const inputOptions = {}
    for (let i = 1; i <= 10; i++) {
      inputOptions[String(i)] = `${i} dipilih`
    }
    inputOptions.off = 'Nonaktifkan / Lepas dari Tab Latest'

    const { value: choice } = await Swal.fire({
      title: 'Atur Urutan Tab Latest Beranda',
      text: item.title,
      input: 'select',
      inputOptions,
      inputValue: String(item.latest_order || 1),
      showCancelButton: true,
      confirmButtonText: 'Simpan',
      cancelButtonText: 'Batal',
      confirmButtonColor: '#e10600',
    })
    if (!choice) return

    togglingLatestId.value = item.id
    try {
      const payload = choice === 'off' ? { action: 'off' } : { order: parseInt(choice, 10) }
      const res = await cmsResources.mediaSorotan.toggleLatest(item.id, payload)
      await loadData()
      alertSuccess(res.message || 'Pilihan Tab Latest Beranda berhasil diperbarui.')
    } catch (err) {
      alertError(err?.response?.data?.message || 'Gagal memperbarui pilihan Tab Latest Beranda.')
    } finally {
      togglingLatestId.value = null
    }
    return
  }

  if (latestCount.value >= 10) {
    alertError('Maksimal 10 media sorotan untuk Tab Latest Beranda. Nonaktifkan salah satu terlebih dahulu.')
    return
  }

  togglingLatestId.value = item.id
  try {
    const res = await cmsResources.mediaSorotan.toggleLatest(item.id, {})
    await loadData()
    alertSuccess(res.message || 'Pilihan Tab Latest Beranda berhasil diperbarui.')
  } catch (err) {
    alertError(err?.response?.data?.message || 'Gagal memperbarui pilihan Tab Latest Beranda.')
  } finally {
    togglingLatestId.value = null
  }
}

async function handleTogglePopular(item) {
  if (item.status !== 'terbit' && !item.is_popular) {
    alertError('Terbitkan media sorotan terlebih dahulu sebelum menandainya sebagai Populer.')
    return
  }

  if (item.is_popular) {
    const { value: choice } = await Swal.fire({
      title: 'Atur Urutan Tab Popular Beranda',
      text: item.title,
      input: 'select',
      inputOptions: {
        '1': '1 dipilih',
        '2': '2 dipilih',
        off: 'Nonaktifkan / Lepas dari Tab Popular',
      },
      inputValue: String(item.popular_order || 1),
      showCancelButton: true,
      confirmButtonText: 'Simpan',
      cancelButtonText: 'Batal',
      confirmButtonColor: '#d97706',
    })
    if (!choice) return

    togglingPopularId.value = item.id
    try {
      const payload = choice === 'off' ? { action: 'off' } : { order: parseInt(choice, 10) }
      const res = await cmsResources.mediaSorotan.togglePopular(item.id, payload)
      await loadData()
      alertSuccess(res.message || 'Pilihan Tab Popular Beranda berhasil diperbarui.')
    } catch (err) {
      alertError(err?.response?.data?.message || 'Gagal memperbarui pilihan Tab Popular Beranda.')
    } finally {
      togglingPopularId.value = null
    }
    return
  }

  if (popularCount.value >= 2) {
    alertError('Maksimal 2 media sorotan untuk Tab Popular Beranda. Nonaktifkan salah satu terlebih dahulu.')
    return
  }

  togglingPopularId.value = item.id
  try {
    const res = await cmsResources.mediaSorotan.togglePopular(item.id, {})
    await loadData()
    alertSuccess(res.message || 'Pilihan Tab Popular Beranda berhasil diperbarui.')
  } catch (err) {
    alertError(err?.response?.data?.message || 'Gagal memperbarui pilihan Tab Popular Beranda.')
  } finally {
    togglingPopularId.value = null
  }
}

async function handleDelete(item) {
  const confirmed = await confirmDelete(item.title || 'Media Sorotan')
  if (!confirmed) return

  try {
    await cmsResources.mediaSorotan.remove(item.id)
    alertSuccess('Media sorotan berhasil dihapus.')
    loadData()
  } catch (err) {
    alertError(errorMessage(err, 'Gagal menghapus media sorotan.'))
  }
}

onMounted(loadData)
</script>

<template>
  <Head title="Kelola Media Sorotan — Indonesia Strategy Forum" />

  <div class="p-4 sm:p-6 space-y-6 w-full">
    <!-- Header -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 pb-4 border-b border-border">
      <div>
        <h1 class="text-xl sm:text-2xl font-bold tracking-tight text-foreground flex items-center gap-2 flex-wrap">
          <IconComponent name="Video" :size="22" class="text-red-500 shrink-0" />
          Kelola Media Sorotan (YouTube / Instagram)
        </h1>
        <p class="text-xs text-muted-foreground mt-0.5">
          Kelola video/konten multimedia yang tampil di sebelah kanan Beranda artikel ISF (maksimal 2 sorotan aktif).
        </p>
      </div>
      <div v-if="canCreate" class="shrink-0">
        <Link href="/cms/media-sorotan/create">
          <Button
            type="button"
            class="h-8 px-2.5 text-xs sm:h-9 sm:px-4 bg-red-600 hover:bg-red-700 text-white font-semibold shadow-sm inline-flex items-center gap-1.5"
          >
            <IconComponent name="Plus" :size="15" />
            <span>Tambah Media Sorotan</span>
          </Button>
        </Link>
      </div>
    </div>

    <!-- Filters & Search -->
    <div class="cms-sticky-filter flex flex-col sm:flex-row gap-3 items-stretch sm:items-center justify-between">
      <div class="relative w-full sm:w-80">
        <IconComponent name="Search" :size="16" class="absolute left-3 top-1/2 -translate-y-1/2 text-muted-foreground" />
        <Input
          v-model="search"
          @input="onSearchInput"
          placeholder="Cari judul, kategori, platform..."
          class="pl-9 h-9 text-xs bg-card/60"
        />
      </div>

      <div class="flex items-center gap-2 w-full sm:w-auto justify-start py-0.5">
        <FilterSelect
          id="filter-status-media"
          v-model="statusFilter"
          placeholder="Semua Status"
          :options="[
            { value: 'terbit', label: 'Terbit' },
            { value: 'draf', label: 'Draft' }
          ]"
          @change="onStatusChange"
        />
      </div>
    </div>

    <!-- Loading / Error states -->
    <LoadingIndicator v-if="loading" text="Memuat data media sorotan..." />
    <ErrorMessage v-else-if="loadError" :message="loadError" @retry="loadData" />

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
            <TableHead class="w-12 text-center text-xs">#</TableHead>
            <TableHead class="w-20 text-center text-xs">Thumbnail</TableHead>
            <TableHead class="text-xs">Judul &amp; Tautan Media</TableHead>
            <TableHead class="w-28 text-xs">Platform</TableHead>
            <TableHead class="w-28 text-xs whitespace-nowrap">Tanggal</TableHead>
            <TableHead class="w-24 text-center text-xs">Status</TableHead>
            <TableHead class="text-center whitespace-nowrap text-xs">Tab Popular ({{ popularCount }}/2)</TableHead>
            <TableHead class="text-center whitespace-nowrap text-xs">Tab Latest ({{ latestCount }}/10)</TableHead>
            <TableHead class="w-36 text-center text-xs">Aksi</TableHead>
          </TableRow>
        </TableHeader>
        <TableBody>
          <TableRow v-if="paginatedItems.length === 0">
            <TableCell colspan="9" class="text-center py-12 text-xs text-muted-foreground">
              <div class="flex flex-col items-center justify-center gap-2">
                <IconComponent name="Video" :size="32" class="text-muted-foreground/40" />
                <p>Belum ada media sorotan yang ditambahkan.</p>
                <Link v-if="canCreate" href="/cms/media-sorotan/create">
                  <Button
                    variant="outline"
                    size="sm"
                    class="mt-2 text-xs"
                  >
                    Tambah Media Pertama
                  </Button>
                </Link>
              </div>
            </TableCell>
          </TableRow>
          <TableRow
            v-for="(item, idx) in paginatedItems"
            :key="item.id || idx"
            class="hover:bg-muted/30 transition border-b border-border/50"
          >
            <TableCell class="text-center text-xs font-mono text-muted-foreground">
              {{ idx + 1 + (currentPage - 1) * perPage }}
            </TableCell>
            <TableCell class="py-2.5 px-2 text-center">
              <div class="w-14 h-10 rounded-md overflow-hidden border border-border bg-muted/60 mx-auto flex items-center justify-center shrink-0">
                <img
                  v-if="item.imageUrl"
                  :src="item.imageUrl"
                  :alt="item.title"
                  class="w-full h-full object-cover"
                />
                <IconComponent v-else name="Image" :size="16" class="text-muted-foreground/40" />
              </div>
            </TableCell>
            <TableCell class="text-xs">
              <div class="font-medium text-foreground line-clamp-2">
                {{ item.title }}
              </div>
              <a
                v-if="item.mediaUrl"
                :href="item.mediaUrl"
                target="_blank"
                rel="noopener noreferrer"
                class="text-[11px] text-blue-500 hover:underline flex items-center gap-1 mt-0.5 line-clamp-2"
              >
                <span>{{ item.mediaUrl }}</span>
                <IconComponent name="ExternalLink" :size="12" class="shrink-0" />
              </a>
              <span v-else class="text-[11px] text-muted-foreground">Tanpa tautan</span>
            </TableCell>
            <TableCell>
              <span
                :class="[
                  'inline-flex items-center px-2 py-0.5 rounded text-[11px] font-bold uppercase tracking-wider border pointer-events-none select-none',
                  item.category === 'YouTube'
                    ? 'bg-red-500/10 text-red-500 border-red-500/30'
                    : (item.category === 'TikTok'
                        ? 'bg-cyan-500/10 text-cyan-600 dark:text-cyan-400 border-cyan-500/30'
                        : (item.category === 'Instagram'
                            ? 'bg-pink-500/10 text-pink-500 border-pink-500/30'
                            : 'bg-muted text-foreground border-border'))
                ]"
              >
                {{ item.category || 'YouTube' }}
              </span>
            </TableCell>
            <TableCell class="text-xs text-muted-foreground whitespace-nowrap">
              {{ formatCmsDate(item.publishedAt || item.published_at || item.created_at) }}
            </TableCell>
            <TableCell class="text-center">
              <StatusBadge :status="item.status || 'terbit'" />
            </TableCell>
            <TableCell class="text-center whitespace-nowrap">
              <span v-if="(item.status || 'terbit') !== 'terbit'" class="text-xs text-muted-foreground/60">-</span>
              <div v-else-if="canEdit" class="inline-flex justify-center">
                <Button
                  v-if="item.is_popular"
                  type="button"
                  size="sm"
                  variant="outline"
                  :disabled="togglingPopularId === item.id"
                  class="h-7 px-2.5 text-[11px] bg-amber-600 text-white font-bold hover:bg-amber-700 border-amber-600 shadow-xs inline-flex items-center cursor-pointer"
                  @click="handleTogglePopular(item)"
                >
                  <IconComponent v-if="togglingPopularId === item.id" name="Refresh" :size="12" class="mr-1 animate-spin" />
                  <template v-else>
                    <IconComponent name="Check" :size="12" class="mr-1" />
                    <span>dipilih</span>
                  </template>
                </Button>
                <Button
                  v-else
                  type="button"
                  size="sm"
                  variant="outline"
                  :disabled="togglingPopularId === item.id"
                  class="h-7 px-2.5 text-[11px] border-dashed border-amber-600/60 text-amber-600 dark:text-amber-400 hover:bg-amber-50 dark:hover:bg-amber-950/40 inline-flex items-center font-medium cursor-pointer"
                  @click="handleTogglePopular(item)"
                >
                  <IconComponent v-if="togglingPopularId === item.id" name="Refresh" :size="12" class="mr-1 animate-spin" />
                  <span v-else>Pilih</span>
                </Button>
              </div>
              <span v-else class="text-xs text-muted-foreground">
                {{ item.is_popular ? 'Populer' : '-' }}
              </span>
            </TableCell>
            <TableCell class="text-center whitespace-nowrap">
              <span v-if="(item.status || 'terbit') !== 'terbit'" class="text-xs text-muted-foreground/60">-</span>
              <div v-else-if="canEdit" class="inline-flex justify-center">
                <Button
                  v-if="item.show_in_latest"
                  type="button"
                  size="sm"
                  variant="outline"
                  :disabled="togglingLatestId === item.id"
                  class="h-7 px-2.5 text-[11px] bg-red-600 text-white font-bold hover:bg-red-700 border-red-600 shadow-xs inline-flex items-center cursor-pointer"
                  @click="handleToggleLatest(item)"
                >
                  <IconComponent v-if="togglingLatestId === item.id" name="Refresh" :size="12" class="mr-1 animate-spin" />
                  <template v-else>
                    <IconComponent name="Check" :size="12" class="mr-1" />
                    <span>dipilih</span>
                  </template>
                </Button>
                <Button
                  v-else
                  type="button"
                  size="sm"
                  variant="outline"
                  :disabled="togglingLatestId === item.id"
                  class="h-7 px-2.5 text-[11px] border-dashed border-red-600/60 text-red-600 dark:text-red-400 hover:bg-red-50 dark:hover:bg-red-950/40 inline-flex items-center font-medium cursor-pointer"
                  @click="handleToggleLatest(item)"
                >
                  <IconComponent v-if="togglingLatestId === item.id" name="Refresh" :size="12" class="mr-1 animate-spin" />
                  <span v-else>Pilih</span>
                </Button>
              </div>
              <span v-else class="text-xs text-muted-foreground">
                {{ item.show_in_latest ? 'Tampil' : '-' }}
              </span>
            </TableCell>
            <TableCell class="text-right">
              <div class="flex items-center justify-end gap-1.5">
                <a
                  :href="`/media/${item.id}`"
                  target="_blank"
                  class="inline-flex"
                >
                  <CmsActionButton
                    icon="Eye"
                    label="Lihat Halaman Publik Embed & Ulasan"
                  />
                </a>
                <Link v-if="canEdit" :href="`/cms/media-sorotan/${item.id}/edit`">
                  <CmsActionButton icon="Edit" label="Edit Media Sorotan" />
                </Link>
                <CmsActionButton
                  v-if="canDelete"
                  icon="Trash"
                  label="Hapus Media Sorotan"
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
