<script setup>
import { useCmsPagination } from '@/Composables/useCmsPagination'
import { ref, computed, onMounted } from 'vue'
import { Head, Link } from '@inertiajs/vue3'
import CmsLayout from '@/Layouts/CmsLayout.vue'
import { cmsResources, errorMessage } from '@/api/services/isfCmsService'
import { alertSuccess, alertError, confirmDelete } from '@/Composables/useAlert'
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

const items = ref([])
const loading = ref(true)
const loadError = ref('')
const search = ref('')
const topicFilter = ref('')
const regionFilter = ref('')
const statusFilter = ref('')
const currentPage = useCmsPagination()
const perPage = ref(10)
let searchTimeout = null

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
    await cmsResources.survei.delete(item.id)
    alertSuccess('Laporan survei berhasil dihapus.')
    loadData()
  } catch (err) {
    alertError(errorMessage(err, 'Gagal menghapus survei.'))
  }
}

function formatDate(val) {
  if (!val) return '-'
  try {
    return new Intl.DateTimeFormat('id-ID', {
      day: 'numeric',
      month: 'short',
      year: 'numeric'
    }).format(new Date(val))
  } catch {
    return val
  }
}

onMounted(() => {
  loadData()
})
</script>

<template>
  <Head title="Kelola Survei Opini Publik — Indonesia Strategy Forum" />

  <div class="p-6 space-y-6 w-full">
    <!-- Header -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 pb-4 border-b border-border">
      <div>
        <h1 class="text-2xl font-bold tracking-tight text-foreground flex items-center gap-2">
          <span>Kelola Survei Opini Publik</span>
          <Badge class="bg-red-500/10 text-red-600 dark:text-red-400 border border-red-500/20 text-xs">
            {{ items.length }} Total
          </Badge>
        </h1>
        <p class="text-sm text-muted-foreground mt-1">
          Kelola rilis survei opini publik ISF dan lembaga kredibel, metodologi, visualisasi data, dan berkas PDF.
        </p>
      </div>
      <Link href="/cms/survei/create">
        <Button class="bg-red-600 hover:bg-red-700 text-white font-medium text-sm shadow-sm inline-flex items-center gap-1.5">
          <IconComponent name="Plus" :size="16" />
          <span>Tambah Survei Baru</span>
        </Button>
      </Link>
    </div>

    <!-- Filters -->
    <div class="flex flex-col sm:flex-row gap-3 items-stretch sm:items-center justify-between">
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

      <div class="flex flex-wrap items-center gap-x-4 gap-y-2 w-full sm:w-auto justify-start py-0.5">
        <div class="flex items-center gap-2">
          <label for="filter-topik" class="text-xs text-muted-foreground whitespace-nowrap">Isu:</label>
          <FilterSelect
            id="filter-topik"
            v-model="topicFilter"
            placeholder="Semua Isu"
            :options="topicOptions"
            @change="onTopicChange"
          />
        </div>

        <div class="flex items-center gap-2">
          <label for="filter-wilayah" class="text-xs text-muted-foreground whitespace-nowrap">Wilayah:</label>
          <FilterSelect
            id="filter-wilayah"
            v-model="regionFilter"
            placeholder="Semua Wilayah"
            :options="regionOptions"
            @change="onRegionChange"
          />
        </div>

        <div class="flex items-center gap-2 overflow-x-auto justify-start">
          <span class="text-xs text-muted-foreground whitespace-nowrap">Status:</span>
          <div class="flex gap-1">
            <button
              type="button"
              @click="onStatusChange('')"
              :class="[
                'px-2.5 py-1 text-xs rounded-md font-medium transition-colors',
                statusFilter === ''
                  ? 'bg-red-600 text-white'
                  : 'bg-card text-muted-foreground hover:bg-accent border border-border'
              ]"
            >
              Semua
            </button>
            <button
              type="button"
              @click="onStatusChange('terbit')"
              :class="[
                'px-2.5 py-1 text-xs rounded-md font-medium transition-colors',
                statusFilter === 'terbit'
                  ? 'bg-emerald-600 text-white'
                  : 'bg-card text-muted-foreground hover:bg-accent border border-border'
              ]"
            >
              Terbit
            </button>
            <button
              type="button"
              @click="onStatusChange('draf')"
              :class="[
                'px-2.5 py-1 text-xs rounded-md font-medium transition-colors',
                statusFilter === 'draf'
                  ? 'bg-amber-600 text-white'
                  : 'bg-card text-muted-foreground hover:bg-accent border border-border'
              ]"
            >
              Draf
            </button>
          </div>
        </div>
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
            <TableHead class="w-12 text-center text-xs">#</TableHead>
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
              {{ idx + 1 + (currentPage - 1) * perPage }}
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
              <Badge variant="outline" class="text-xs capitalize font-normal">
                {{ item.topic }}
              </Badge>
            </TableCell>

            <TableCell>
              <span class="text-xs text-muted-foreground capitalize">
                {{ item.region }}
              </span>
            </TableCell>

            <TableCell>
              <div class="font-bold text-red-600 dark:text-red-400 font-mono text-base">
                {{ item.headline_stat_value }}
              </div>
              <div class="text-[11px] text-muted-foreground line-clamp-1">
                {{ item.headline_stat_label }}
              </div>
            </TableCell>

            <TableCell class="text-xs text-muted-foreground font-mono">
              <div>{{ item.sample_size ? `${item.sample_size.toLocaleString('id-ID')} Rsp.` : '-' }}</div>
              <div class="text-[11px]">MoE: {{ item.margin_of_error || '-' }}</div>
            </TableCell>

            <TableCell class="text-center">
              <StatusBadge :status="item.status" />
            </TableCell>

            <TableCell class="text-right">
              <div class="flex items-center justify-end gap-1.5">
                <Link :href="`/cms/survei/${item.id}/edit`">
                  <Button variant="outline" size="sm" class="h-8 px-2.5 text-xs font-medium hover:bg-red-500/10 hover:text-red-600 hover:border-red-500 inline-flex items-center">
                    <IconComponent name="Edit" :size="14" class="mr-1" />
                    Edit
                  </Button>
                </Link>
                <Button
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
