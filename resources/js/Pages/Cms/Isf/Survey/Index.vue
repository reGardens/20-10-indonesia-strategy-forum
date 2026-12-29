<script setup>
import { useCmsPagination } from '@/Composables/useCmsPagination'
import { useFeaturePermission } from '@/Composables/useFeaturePermission'
import { ref, computed, onMounted } from 'vue'
import { Head, Link } from '@inertiajs/vue3'
import CmsLayout from '@/Layouts/CmsLayout.vue'
import http from '@/api/http'
import { errorMessage } from '@/api/services/isfCmsService'
import { alertError } from '@/Composables/useAlert'
import { tokohFocalPosition } from '@/Utils/tokohFocal'
import LoadingIndicator from '@/Pages/Cms/components/shared/LoadingIndicator.vue'
import ErrorMessage from '@/Pages/Cms/components/shared/ErrorMessage.vue'
import {
  Input,
  Badge,
  Card,
  CardContent,
  Table,
  TableHeader,
  TableBody,
  TableRow,
  TableHead,
  TableCell,
  FilterSelect,
  Tooltip,
} from '@/Components/UI'
import IconComponent from '@/Components/IconComponent/IconComponent.vue'
import CmsActionButton from '@/Components/Cms/CmsActionButton.vue'

defineOptions({ layout: CmsLayout })

const { canEdit } = useFeaturePermission('survei')

const items = ref([])
const stats = ref({
  total_tokoh: 0,
  total_tokoh_aktif: 0,
  total_suara_member: 0,
  sosok_belum_lengkap: 0,
  top_surveyed: null,
})
const categoryOptions = ref([])
const loading = ref(true)
const loadError = ref('')

const search = ref('')
const categoryFilter = ref('')
const statusFilter = ref('')
const currentPage = useCmsPagination()
const perPage = ref(20)
let searchTimeout = null

const paginatedItems = computed(() => {
  const start = (currentPage.value - 1) * perPage.value
  return items.value.slice(start, start + perPage.value)
})

const statusOptions = [
  { value: 'open', label: 'Open' },
  { value: 'closed', label: 'Closed' },
  { value: 'hidden', label: 'Hidden' },
]

function getInitials(name) {
  const parts = String(name || '').trim().split(/\s+/).filter(Boolean)
  if (parts.length === 0) return 'IS'
  if (parts.length === 1) return parts[0].slice(0, 2).toUpperCase()
  return (parts[0][0] + parts[parts.length - 1][0]).toUpperCase()
}

function getCategoryLabel(slug) {
  const found = (categoryOptions.value || []).find((opt) => opt.value === slug)
  if (found?.label) return found.label
  return String(slug || 'Sosok').replace(/-/g, ' ')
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

function getRowCategories(row) {
  const list = Array.isArray(row?.role_categories) ? row.role_categories.filter(Boolean) : []
  if (list.length > 0) return list.slice(0, 2)
  return row?.role_category ? [row.role_category] : ['legislatif-politisi']
}

function getScoreTier(score10Scale) {
  if (score10Scale === null || score10Scale === undefined || Number.isNaN(Number(score10Scale))) {
    return { label: '—', cls: 'bg-neutral-500/10 text-neutral-600 dark:text-neutral-300 border-neutral-500/20' }
  }
  const score100 = Number(score10Scale) * 10
  if (score100 >= 81) return { label: 'Sangat Baik', cls: 'bg-emerald-700 text-white border-emerald-800' }
  if (score100 >= 61) return { label: 'Baik', cls: 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-300 border-emerald-500/30' }
  if (score100 >= 41) return { label: 'Biasa Saja', cls: 'bg-amber-500/10 text-amber-700 dark:text-amber-300 border-amber-500/30' }
  if (score100 >= 21) return { label: 'Buruk', cls: 'bg-orange-500/10 text-orange-700 dark:text-orange-300 border-orange-500/30' }
  return { label: 'Buruk Sekali', cls: 'bg-red-500/10 text-red-700 dark:text-red-300 border-red-500/30' }
}

function formatScore100(val) {
  if (val === null || val === undefined || Number.isNaN(Number(val))) return '—'
  return (Number(val) * 10).toFixed(1)
}

function formatGap100(gap) {
  if (gap === null || gap === undefined || Number.isNaN(Number(gap))) return '—'
  const num = Number(gap) * 10
  if (num > 0) return `+${num.toFixed(1)}`
  return num.toFixed(1)
}

function getStatusBadge(status) {
  if (status === 'open') {
    return { label: 'Open', cls: 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-300 border-emerald-500/30' }
  }
  if (status === 'closed') {
    return { label: 'Closed', cls: 'bg-amber-500/10 text-amber-700 dark:text-amber-300 border-amber-500/30' }
  }
  return { label: 'Hidden', cls: 'bg-neutral-500/10 text-neutral-600 dark:text-neutral-300 border-neutral-500/20' }
}

async function loadData() {
  loading.value = true
  loadError.value = ''
  try {
    const res = await http.get('/cms/survei-tokoh', {
      params: {
        q: search.value || undefined,
        role_category: categoryFilter.value || undefined,
        survey_status: statusFilter.value || undefined,
      },
    })
    items.value = res.data?.data || []
    if (res.data?.stats) stats.value = res.data.stats
    if (Array.isArray(res.data?.categories)) categoryOptions.value = res.data.categories
  } catch (err) {
    loadError.value = errorMessage(err, 'Gagal memuat daftar Survei Sosok Politik.')
  } finally {
    loading.value = false
  }
}

function onSearchInput() {
  clearTimeout(searchTimeout)
  searchTimeout = setTimeout(() => {
    currentPage.value = 1
    loadData()
  }, 300)
}

function onFilterChange() {
  currentPage.value = 1
  loadData()
}

onMounted(() => {
  loadData()
})
</script>

<template>
  <Head title="Kelola Survei Sosok Politik — Indonesia Strategy Forum" />

  <div class="p-4 sm:p-6 space-y-5 w-full">
    <!-- Header (Tanpa Tombol Tambah / Create) -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 pb-4 border-b border-border">
      <div>
        <h1 class="text-xl sm:text-2xl font-bold tracking-tight text-foreground flex items-center gap-2 flex-wrap">
          <span>Survei Sosok Politik</span>
          <Badge class="bg-red-500/10 text-red-600 dark:text-red-400 border border-red-500/20 text-xs">
            {{ items.length }} Sosok
          </Badge>
        </h1>
        <p class="text-xs sm:text-sm text-muted-foreground mt-1">
          Monitoring persepsi Member Login (Netizen) dan skor Analisis AI (Jejak Media) untuk seluruh profil di Direktori Sosok.
        </p>
      </div>
    </div>

    <!-- 2 Summary KPI Cards (Non-clickable) -->
    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
      <Card data-testid="kpi-total-sosok" class="border-border bg-card">
        <CardContent class="p-4 flex items-center justify-between gap-3">
          <div class="min-w-0">
            <p class="text-xs font-medium text-muted-foreground">Total Sosok</p>
            <p class="text-2xl font-bold text-foreground mt-1 tabular-nums">
              {{ Number(stats.total_tokoh || 0).toLocaleString('id-ID') }}
            </p>
            <p class="text-[11px] text-amber-600 dark:text-amber-400 font-medium mt-1">
              Informasi sosok belum lengkap: {{ Number(stats.sosok_belum_lengkap || 0).toLocaleString('id-ID') }}
            </p>
          </div>
          <div class="w-10 h-10 rounded-lg bg-emerald-500/10 text-emerald-600 flex items-center justify-center shrink-0">
            <IconComponent name="Users" :size="20" class="block" />
          </div>
        </CardContent>
      </Card>

      <Card data-testid="kpi-suara-member" class="border-border bg-card">
        <CardContent class="p-4 flex items-center justify-between gap-3">
          <div class="min-w-0">
            <p class="text-xs font-medium text-muted-foreground">Total Suara Member (Netizen)</p>
            <p class="text-2xl font-bold text-foreground mt-1 tabular-nums">
              {{ Number(stats.total_suara_member || 0).toLocaleString('id-ID') }}
            </p>
            <p class="text-[11px] text-muted-foreground mt-1 truncate">
              <template v-if="stats.top_surveyed">
                Sosok terbanyak disurvei: <span class="font-semibold text-foreground">{{ stats.top_surveyed.name }}</span> ({{ stats.top_surveyed.count }} suara)
              </template>
              <template v-else>
                Belum ada suara member yang tercatat
              </template>
            </p>
          </div>
          <div class="w-10 h-10 rounded-lg bg-blue-500/10 text-blue-600 flex items-center justify-center shrink-0">
            <IconComponent name="ChartBar" :size="20" class="block" />
          </div>
        </CardContent>
      </Card>
    </div>

    <!-- Filters (Standard CMS Components) -->
    <div class="cms-sticky-filter flex flex-col sm:flex-row gap-3 items-stretch sm:items-center justify-between">
      <div class="relative w-full sm:w-80">
        <Input
          v-model="search"
          placeholder="Cari nama sosok atau jabatan..."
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
          id="filter-kategori-sosok"
          v-model="categoryFilter"
          placeholder="Semua Kategori"
          :options="categoryOptions"
          @change="onFilterChange"
        />

        <FilterSelect
          id="filter-status-survei"
          v-model="statusFilter"
          placeholder="Semua Status"
          :options="statusOptions"
          @change="onFilterChange"
        />
      </div>
    </div>

    <!-- Table Container -->
    <LoadingIndicator v-if="loading && items.length === 0" text="Memuat daftar Survei Sosok Politik..." />
    <ErrorMessage
      v-else-if="loadError"
      :message="loadError"
      @retry="loadData"
    />

    <div v-else class="rounded-xl border border-border bg-card overflow-hidden shadow-xs">
      <Table
        class="cms-table-sticky-actions"
        :current-page="currentPage"
        :per-page="perPage"
        :total="items.length"
        @update:current-page="currentPage = $event"
        @update:per-page="perPage = $event; currentPage = 1"
      >
        <TableHeader>
          <TableRow class="bg-muted/40 hover:bg-muted/40 border-b border-border">
            <TableHead class="w-12 text-center text-xs">#</TableHead>
            <TableHead class="min-w-[270px]">Sosok</TableHead>
            <TableHead class="min-w-[160px]">Kategori</TableHead>
            <TableHead class="min-w-[245px]">Skor Member (Netizen)</TableHead>
            <TableHead class="min-w-[245px]">Skor AI (Jejak Media)</TableHead>
            <TableHead class="min-w-[125px]">Selisih (Gap)</TableHead>
            <TableHead class="min-w-[115px] text-center">Threshold</TableHead>
            <TableHead class="w-32 text-center">Status Survei</TableHead>
            <TableHead class="text-right">Aksi</TableHead>
          </TableRow>
        </TableHeader>
        <TableBody>
          <TableRow v-if="items.length === 0">
            <TableCell colspan="9" class="text-center py-10 text-muted-foreground text-sm">
              Tidak ada data sosok yang sesuai filter.
            </TableCell>
          </TableRow>
          <TableRow
            v-for="(row, idx) in paginatedItems"
            :key="row.id"
            class="hover:bg-muted/30 transition border-b border-border/50"
          >
            <TableCell class="text-center font-mono text-xs text-muted-foreground">
              {{ idx + 1 + (currentPage - 1) * perPage }}
            </TableCell>

            <!-- Sosok (Foto Kotak 4:5 + Nama + Jabatan, selaras tabel Direktori Sosok) -->
            <TableCell class="py-2.5">
              <div class="flex items-center gap-3">
                <div class="w-11 aspect-[4/5] rounded-md border border-border bg-muted/60 overflow-hidden shrink-0 flex items-center justify-center text-xs font-bold text-muted-foreground shadow-2xs">
                  <img
                    v-if="row.photo_url"
                    :src="row.photo_url"
                    :alt="row.name"
                    :style="{ objectPosition: tokohFocalPosition(row) }"
                    class="w-full h-full object-cover"
                    loading="lazy"
                  />
                  <span v-else>{{ getInitials(row.name) }}</span>
                </div>
                <div class="min-w-0">
                  <div class="font-semibold text-foreground text-sm leading-snug line-clamp-1 flex items-center gap-1.5">
                    <span class="truncate">{{ row.name }}</span>
                    <Tooltip v-if="row.is_incomplete" :content="(row.incomplete_reasons || []).join(', ') || 'Profil belum lengkap'" side="top">
                      <Badge
                        variant="outline"
                        class="text-[10px] px-1.5 py-0 bg-amber-500/10 text-amber-700 dark:text-amber-300 border-amber-500/30 shrink-0 cursor-help"
                      >
                        Belum Lengkap
                      </Badge>
                    </Tooltip>
                  </div>
                  <div class="text-xs text-muted-foreground line-clamp-1 mt-0.5">
                    {{ row.position }}
                  </div>
                </div>
              </div>
            </TableCell>

            <!-- Kategori Sosok (Badge sama persis tabel Direktori Sosok) -->
            <TableCell>
              <div class="flex flex-wrap gap-1">
                <span
                  v-for="catSlug in getRowCategories(row)"
                  :key="catSlug"
                  class="text-[9px] font-semibold px-1.5 py-0.5 rounded border capitalize leading-tight whitespace-nowrap"
                  :class="getCategoryColor(catSlug)"
                >
                  {{ getCategoryLabel(catSlug) }}
                </span>
              </div>
            </TableCell>

            <!-- Skor Member (Netizen) -->
            <TableCell class="min-w-[245px]">
              <div class="flex items-center justify-between gap-2.5">
                <div class="whitespace-nowrap">
                  <div class="font-bold text-foreground text-sm tabular-nums">
                    {{ formatScore100(row.member_average) }} / 100
                  </div>
                  <div class="text-[11px] text-muted-foreground tabular-nums">
                    {{ Number(row.member_count || 0).toLocaleString('id-ID') }} suara
                  </div>
                </div>
                <Badge
                  v-if="row.member_average !== null"
                  variant="outline"
                  :class="['text-[10px] font-semibold shrink-0', getScoreTier(row.member_average).cls]"
                >
                  {{ getScoreTier(row.member_average).label }}
                </Badge>
              </div>
            </TableCell>

            <!-- Skor AI (Jejak Media) -->
            <TableCell class="min-w-[245px]">
              <div class="flex items-center justify-between gap-2.5">
                <div class="whitespace-nowrap">
                  <div class="font-bold text-foreground text-sm tabular-nums">
                    {{ formatScore100(row.ai_average) }} / 100
                  </div>
                  <div class="text-[11px] text-muted-foreground tabular-nums">
                    {{ row.ai_citations_count || 0 }} Bukti
                  </div>
                </div>
                <Badge
                  v-if="row.ai_average !== null"
                  variant="outline"
                  :class="['text-[10px] font-semibold shrink-0', getScoreTier(row.ai_average).cls]"
                >
                  {{ getScoreTier(row.ai_average).label }}
                </Badge>
              </div>
            </TableCell>

            <!-- Selisih (Gap) -->
            <TableCell>
              <div v-if="row.gap !== null" class="text-xs tabular-nums">
                <div
                  class="font-bold text-sm"
                  :class="row.gap > 0 ? 'text-emerald-600 dark:text-emerald-400' : (row.gap < 0 ? 'text-red-600 dark:text-red-400' : 'text-muted-foreground')"
                >
                  {{ formatGap100(row.gap) }}
                </div>
                <div class="text-[10px] text-muted-foreground">
                  {{ row.gap > 0 ? '(AI > Member)' : (row.gap < 0 ? '(Member > AI)' : '(Seimbang)') }}
                </div>
              </div>
              <span v-else class="text-xs text-muted-foreground">—</span>
            </TableCell>

            <!-- Threshold -->
            <TableCell class="text-center text-xs tabular-nums">
              <div class="font-semibold text-foreground">
                {{ Number(row.member_count || 0).toLocaleString('id-ID') }} / {{ Number(row.effective_threshold || 0).toLocaleString('id-ID') }}
              </div>
              <div class="text-[10px] text-muted-foreground">
                {{ Number(row.effective_threshold || 0) === 0 ? 'Real-time' : (Number(row.member_count || 0) >= Number(row.effective_threshold || 0) ? 'Tercapai' : 'Menunggu') }}
              </div>
            </TableCell>

            <!-- Status Survei -->
            <TableCell class="text-center">
              <Badge variant="outline" :class="['text-[11px] font-semibold', getStatusBadge(row.survey_status).cls]">
                {{ getStatusBadge(row.survey_status).label }}
              </Badge>
            </TableCell>

            <!-- Actions: Hanya Edit (Tanpa Create & Delete) -->
            <TableCell class="text-right">
              <div class="flex items-center justify-end gap-1.5">
                <Link v-if="canEdit" :href="`/cms/survei/${row.id}/edit`">
                  <CmsActionButton icon="Edit" label="Edit" />
                </Link>
              </div>
            </TableCell>
          </TableRow>
        </TableBody>
      </Table>
    </div>
  </div>
</template>
