<script setup>
import { useCmsPagination } from '@/Composables/useCmsPagination'
import { useFeaturePermission } from '@/Composables/useFeaturePermission'
import { ref, computed, onMounted } from 'vue'
import { Head, Link, router } from '@inertiajs/vue3'
import CmsLayout from '@/Layouts/CmsLayout.vue'
import { cmsResources, errorMessage } from '@/api/services/isfCmsService'
import { alertSuccess, alertError, confirmDelete, confirmTaxonomyEdit, alertTaxonomyDeleteBlocked } from '@/Composables/useAlert'
import LoadingIndicator from '@/Pages/Cms/components/shared/LoadingIndicator.vue'
import ErrorMessage from '@/Pages/Cms/components/shared/ErrorMessage.vue'
import StatusBadge from '@/Pages/Cms/components/shared/StatusBadge.vue'
import {
  Button,
  Input,
  Badge,
  Table,
  TableHeader,
  TableBody,
  TableHead,
  TableRow,
  TableCell,
  FilterSelect,
} from '@/Components/UI'
import IconComponent from '@/Components/IconComponent/IconComponent.vue'

defineOptions({ layout: CmsLayout })

const { canCreate, canEdit, canDelete } = useFeaturePermission('kategori_sosok')

const items = ref([])
const loading = ref(true)
const loadError = ref('')
const search = ref('')
const statusFilter = ref('')
const currentPage = useCmsPagination()
const perPage = ref(10)
const reordering = ref(false)
let searchTimeout = null

const isFiltered = computed(() => Boolean(search.value || statusFilter.value))

async function moveOrder(index, direction) {
  const targetIndex = index + direction
  if (targetIndex < 0 || targetIndex >= items.value.length || reordering.value) return
  if (isFiltered.value) {
    alertError('Harap reset pencarian dan filter status untuk mengubah urutan.')
    return
  }

  reordering.value = true
  const original = [...items.value]
  try {
    const updated = [...items.value]
    const temp = updated[index]
    updated[index] = updated[targetIndex]
    updated[targetIndex] = temp

    updated.forEach((it, i) => {
      it.urutan = i + 1
    })
    items.value = updated

    await cmsResources.kategoriSosok.reorder(updated.map((it, i) => ({ id: it.id, urutan: i + 1 })))
    alertSuccess('Urutan kategori sosok berhasil diperbarui.')
  } catch (err) {
    items.value = original
    alertError(errorMessage(err, 'Gagal memperbarui urutan kategori sosok.'))
  } finally {
    reordering.value = false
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
    const res = await cmsResources.kategoriSosok.list({
      q: search.value || undefined,
      status: statusFilter.value || undefined,
      per_page: 100,
    })
    items.value = Array.isArray(res) ? res : (res?.data || [])
  } catch (err) {
    loadError.value = errorMessage(err, 'Gagal memuat kategori sosok.')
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

async function handleEdit(item) {
  try {
    const usage = await cmsResources.kategoriSosok.usage(item.id)
    if ((usage?.total || 0) > 0) {
      const ok = await confirmTaxonomyEdit({
        entityLabel: 'Kategori Sosok',
        name: item.nama || 'Kategori Sosok',
        usage,
      })
      if (!ok) return
    }
  } catch {
    // Tetap izinkan navigasi ke edit
  }
  router.visit(`/cms/kategori-sosok/${item.id}/edit`)
}

async function handleDelete(item) {
  try {
    const usage = await cmsResources.kategoriSosok.usage(item.id)
    if ((usage?.total || 0) > 0) {
      await alertTaxonomyDeleteBlocked({
        entityLabel: 'Kategori Sosok',
        name: item.nama || 'Kategori Sosok',
        usage,
      })
      return
    }
  } catch {
    // Fallback ke konfirmasi standar + validasi 422 backend
  }

  const confirmed = await confirmDelete(
    `Hapus kategori sosok "${item.nama}"? Kategori ini digunakan untuk filter dan klasifikasi sosok.`
  )
  if (!confirmed) return

  try {
    await cmsResources.kategoriSosok.remove(item.id)
    alertSuccess('Kategori sosok berhasil dihapus.')
    items.value = items.value.filter((i) => i.id !== item.id)
  } catch (err) {
    alertError(errorMessage(err, 'Gagal menghapus kategori sosok.'))
  }
}

onMounted(() => {
  loadData()
})
</script>

<template>
  <Head title="Kategori Sosok — Indonesia Strategy Forum" />

  <div class="p-4 sm:p-6 space-y-6 w-full">
    <!-- Header -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 pb-4 border-b border-border">
      <div>
        <h1 class="text-xl sm:text-2xl font-bold tracking-tight text-foreground flex items-center gap-2 flex-wrap">
          <span>Kategori Sosok</span>
          <Badge class="bg-red-500/10 text-red-600 dark:text-red-400 border border-red-500/20 text-xs">
            {{ items.length }} Total
          </Badge>
        </h1>
        <p class="text-xs sm:text-sm text-muted-foreground mt-1">
          Master data taksonomi kategori sosok (Eksekutif & Birokrat, Legislatif & Politisi, Hukum & Yudikatif, dll.) untuk filter dan form sosok.
        </p>
      </div>
      <Link v-if="canCreate" href="/cms/kategori-sosok/create" class="shrink-0">
        <Button class="h-8 px-2.5 text-xs sm:h-9 sm:px-4 sm:text-sm bg-red-600 hover:bg-red-700 text-white font-medium shadow-sm inline-flex items-center gap-1.5 cursor-pointer">
          <IconComponent name="Plus" :size="15" />
          <span>Tambah Kategori Sosok</span>
        </Button>
      </Link>
    </div>

    <!-- Filters -->
    <div class="flex flex-col sm:flex-row gap-3 items-stretch sm:items-center justify-between">
      <div class="relative w-full sm:w-80">
        <Input
          v-model="search"
          @input="onSearchInput"
          placeholder="Cari nama kategori sosok, slug..."
          class="pl-9 h-9 text-xs"
        />
        <IconComponent
          name="Search"
          :size="16"
          class="absolute left-3 top-2.5 text-muted-foreground pointer-events-none"
        />
      </div>

      <div class="flex items-center gap-2 w-full sm:w-auto justify-start">
        <FilterSelect
          id="filter-status-lembaga"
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

    <!-- Table -->
    <LoadingIndicator v-if="loading && items.length === 0" text="Memuat master kategori sosok..." />
    <ErrorMessage v-else-if="loadError" :message="loadError" @retry="loadData" />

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
            <TableHead class="min-w-[180px]">Nama Kategori</TableHead>
            <TableHead class="min-w-[170px] w-48 whitespace-nowrap">Slug</TableHead>
            <TableHead class="min-w-[220px]">Deskripsi Cakupan</TableHead>
            <TableHead class="w-24 text-center">Status</TableHead>
            <TableHead class="text-right">Aksi</TableHead>
          </TableRow>
        </TableHeader>
        <TableBody>
          <TableRow v-if="items.length === 0">
            <TableCell colspan="6" class="text-center py-10 text-muted-foreground text-sm">
              Belum ada kategori sosok. Klik tombol di atas untuk menambahkan.
            </TableCell>
          </TableRow>
          <TableRow
            v-for="(item, idx) in paginatedItems"
            :key="item.id"
            class="hover:bg-muted/30 transition border-b border-border/50"
          >
            <TableCell class="text-center font-mono text-xs text-muted-foreground">
              <div class="inline-flex items-center justify-center gap-1.5">
                <span class="font-bold text-foreground min-w-[1.25rem] text-center">
                  {{ idx + 1 + (currentPage - 1) * perPage }}
                </span>
                <div v-if="canEdit" class="inline-flex flex-col gap-0.5">
                  <button
                    type="button"
                    :title="isFiltered ? 'Reset filter untuk mengubah urutan' : 'Pindah Urutan Naik'"
                    :disabled="(idx + (currentPage - 1) * perPage) === 0 || reordering || isFiltered"
                    @click="moveOrder(idx + (currentPage - 1) * perPage, -1)"
                    class="p-0.5 rounded text-muted-foreground hover:text-foreground hover:bg-muted disabled:opacity-25 disabled:cursor-not-allowed transition cursor-pointer"
                  >
                    <IconComponent name="ChevronUp" :size="13" />
                  </button>
                  <button
                    type="button"
                    :title="isFiltered ? 'Reset filter untuk mengubah urutan' : 'Pindah Urutan Turun'"
                    :disabled="(idx + (currentPage - 1) * perPage) === items.length - 1 || reordering || isFiltered"
                    @click="moveOrder(idx + (currentPage - 1) * perPage, 1)"
                    class="p-0.5 rounded text-muted-foreground hover:text-foreground hover:bg-muted disabled:opacity-25 disabled:cursor-not-allowed transition cursor-pointer"
                  >
                    <IconComponent name="ChevronDown" :size="13" />
                  </button>
                </div>
              </div>
            </TableCell>
            <TableCell class="py-3 font-semibold text-foreground text-sm">
              {{ item.nama }}
            </TableCell>
            <TableCell class="font-mono text-xs text-muted-foreground whitespace-nowrap">
              {{ item.slug }}
            </TableCell>
            <TableCell class="text-xs text-muted-foreground line-clamp-2">
              {{ item.deskripsi || '-' }}
            </TableCell>
            <TableCell class="text-center">
              <StatusBadge :status="item.status" />
            </TableCell>
            <TableCell class="text-right">
              <div class="flex items-center justify-end gap-1.5">
                <Button
                  v-if="canEdit"
                  variant="outline"
                  size="sm"
                  class="h-8 px-2.5 text-xs font-medium hover:bg-red-500/10 hover:text-red-600 hover:border-red-500 inline-flex items-center cursor-pointer"
                  @click="handleEdit(item)"
                >
                  <IconComponent name="Edit" :size="14" class="mr-1" />
                  Edit
                </Button>
                <Button
                  v-if="canDelete"
                  variant="outline"
                  size="sm"
                  class="h-8 px-2.5 text-xs font-medium text-red-500 border-red-500/30 hover:bg-red-500/10 hover:text-red-600 hover:border-red-500 inline-flex items-center cursor-pointer"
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

