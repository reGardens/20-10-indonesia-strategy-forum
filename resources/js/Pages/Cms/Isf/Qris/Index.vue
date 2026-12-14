<script setup>
import { useCmsPagination } from '@/Composables/useCmsPagination'
import { useFeaturePermission } from '@/Composables/useFeaturePermission'
import { ref, computed, onMounted } from 'vue'
import { Head, Link } from '@inertiajs/vue3'
import CmsLayout from '@/Layouts/CmsLayout.vue'
import { cmsResources, errorMessage } from '@/api/services/isfCmsService'
import { confirmDelete, alertSuccess, alertError } from '@/Composables/useAlert'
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
  Pagination,
  FilterSelect,
} from '@/Components/UI'
import IconComponent from '@/Components/IconComponent/IconComponent.vue'

defineOptions({ layout: CmsLayout })

const { canCreate, canEdit, canDelete } = useFeaturePermission('qris')

const items = ref([])
const loading = ref(true)
const errorMsg = ref('')

const search = ref('')
const statusFilter = ref('')
const currentPage = useCmsPagination()
const perPage = ref(10)
let searchTimeout = null

const paginatedItems = computed(() => {
  const start = (currentPage.value - 1) * perPage.value
  return items.value.slice(start, start + perPage.value)
})

async function loadData() {
  loading.value = true
  errorMsg.value = ''
  try {
    const res = await cmsResources.qris.list({
      per_page: 200,
      q: search.value || undefined,
      status: statusFilter.value || undefined,
    })
    items.value = Array.isArray(res) ? res : (res?.data || [])
  } catch (err) {
    errorMsg.value = errorMessage(err, 'Gagal memuat data QRIS.')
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

async function handleDelete(item) {
  const confirmed = await confirmDelete(item.title)
  if (!confirmed) return
  try {
    await cmsResources.qris.remove(item.id)
    alertSuccess('Data QRIS berhasil dihapus.')
    loadData()
  } catch (err) {
    alertError(errorMessage(err, 'Gagal menghapus data QRIS.'))
  }
}

onMounted(loadData)
</script>

<template>
  <Head title="Kelola Upload Image QRIS — Indonesia Strategy Forum" />

  <div class="p-4 sm:p-6 space-y-6 w-full">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 pb-4 border-b border-border">
      <div>
        <h1 class="text-xl sm:text-2xl font-bold tracking-tight text-foreground flex items-center gap-2 flex-wrap">
          <IconComponent name="Image" :size="22" class="text-red-500 shrink-0" />
          <span>Upload Image QRIS</span>
          <Badge class="bg-red-500/10 text-red-600 dark:text-red-400 border border-red-500/20 text-xs">
            {{ items.length }} QRIS
          </Badge>
        </h1>
        <p class="text-xs text-muted-foreground mt-0.5">
          Kelola gambar QRIS (rasio 1:1), judul, deskripsi, dan status publikasi di CMS.
        </p>
      </div>
      <Link v-if="canCreate" href="/cms/qris/create" class="shrink-0">
        <Button type="button" class="h-8 px-2.5 text-xs sm:h-9 sm:px-4 bg-red-600 hover:bg-red-700 text-white font-semibold shadow-sm inline-flex items-center gap-1.5">
          <IconComponent name="Plus" :size="15" />
          <span>Tambah QRIS</span>
        </Button>
      </Link>
    </div>

    <div class="flex flex-col sm:flex-row gap-3 items-stretch sm:items-center justify-between">
      <div class="relative w-full sm:w-80">
        <IconComponent name="Search" :size="16" class="absolute left-3 top-1/2 -translate-y-1/2 text-muted-foreground" />
        <Input
          v-model="search"
          @input="onSearchInput"
          placeholder="Cari judul atau deskripsi QRIS..."
          class="pl-9 h-9 text-xs bg-card/60"
        />
      </div>

      <FilterSelect
        :model-value="statusFilter"
        :options="[
          { value: '', label: 'Semua Status' },
          { value: 'terbit', label: 'Terbit' },
          { value: 'draf', label: 'Draf' },
        ]"
        placeholder="Semua Status"
        class="w-full sm:w-44"
        @update:model-value="onStatusChange"
      />
    </div>

    <LoadingIndicator v-if="loading" text="Memuat data QRIS..." />
    <ErrorMessage v-else-if="errorMsg" :message="errorMsg" @retry="loadData" />

    <div v-else-if="items.length === 0" class="rounded-xl border border-dashed border-border py-12 text-center bg-card/40">
      <IconComponent name="Image" :size="36" class="mx-auto text-muted-foreground/50 mb-2" />
      <p class="text-sm font-medium text-foreground">Belum ada data QRIS</p>
      <p class="text-xs text-muted-foreground mt-0.5 mb-4">Unggah gambar QRIS 1:1 pertama melalui tombol di bawah.</p>
      <Link v-if="canCreate" href="/cms/qris/create">
        <Button type="button" size="sm" class="bg-red-600 hover:bg-red-700 text-white">
          + Tambah QRIS
        </Button>
      </Link>
    </div>

    <div v-else class="rounded-xl border border-border bg-card shadow-xs overflow-hidden">
      <Table>
        <TableHeader>
          <TableRow>
            <TableHead class="w-12 text-center">#</TableHead>
            <TableHead class="w-20 text-center">Gambar 1:1</TableHead>
            <TableHead>Judul &amp; Deskripsi</TableHead>
            <TableHead class="w-28 text-center">Status</TableHead>
            <TableHead class="w-40 text-right">Aksi</TableHead>
          </TableRow>
        </TableHeader>
        <TableBody>
          <TableRow v-for="(item, idx) in paginatedItems" :key="item.id">
            <TableCell class="text-center font-mono text-xs text-muted-foreground">
              {{ (currentPage - 1) * perPage + idx + 1 }}
            </TableCell>
            <TableCell class="text-center">
              <div class="mx-auto w-12 h-12 aspect-square rounded-md overflow-hidden border border-border bg-muted">
                <img
                  v-if="item.image_url"
                  :src="item.image_url"
                  :alt="item.title"
                  class="w-full h-full object-cover"
                />
              </div>
            </TableCell>
            <TableCell>
              <div class="space-y-0.5">
                <p class="text-sm font-semibold text-foreground">{{ item.title }}</p>
                <p v-if="item.description" class="text-xs text-muted-foreground line-clamp-2">
                  {{ item.description }}
                </p>
              </div>
            </TableCell>
            <TableCell class="text-center">
              <StatusBadge :status="item.status" />
            </TableCell>
            <TableCell class="text-right">
              <div class="flex items-center justify-end gap-1.5">
                <Link v-if="canEdit" :href="`/cms/qris/${item.id}/edit`">
                  <Button type="button" variant="outline" size="sm" class="h-7 px-2 text-[11px] inline-flex items-center gap-1">
                    <IconComponent name="Edit" :size="12" />
                    Edit
                  </Button>
                </Link>
                <Button
                  v-if="canDelete"
                  type="button"
                  variant="outline"
                  size="sm"
                  @click="handleDelete(item)"
                  class="h-7 px-2 text-[11px] text-red-500 border-red-500/30 hover:bg-red-500/10 inline-flex items-center gap-1"
                >
                  <IconComponent name="Trash" :size="12" />
                  Hapus
                </Button>
              </div>
            </TableCell>
          </TableRow>
        </TableBody>
      </Table>
    </div>

    <Pagination
      v-if="items.length > perPage"
      :current-page="currentPage"
      :total-pages="Math.ceil(items.length / perPage)"
      :total-items="items.length"
      :per-page="perPage"
      @page-change="(p) => { currentPage = p }"
    />
  </div>
</template>
