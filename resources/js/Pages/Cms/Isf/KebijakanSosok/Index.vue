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
import CmsActionButton from '@/Components/Cms/CmsActionButton.vue'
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
} from '@/Components/UI'
import IconComponent from '@/Components/IconComponent/IconComponent.vue'

defineOptions({ layout: CmsLayout })

const { canCreate, canEdit, canDelete } = useFeaturePermission('kebijakan_sosok')

const items = ref([])
const loading = ref(true)
const loadError = ref('')
const search = ref('')
const currentPage = useCmsPagination()
const perPage = ref(10)
let searchTimeout = null

const paginatedItems = computed(() => {
  const start = (currentPage.value - 1) * perPage.value
  return items.value.slice(start, start + perPage.value)
})

async function loadData() {
  loading.value = true
  loadError.value = ''
  try {
    const res = await cmsResources.kebijakanSosok.list({
      q: search.value || undefined,
      per_page: 200,
    })
    items.value = Array.isArray(res) ? res : (res?.data || [])
  } catch (err) {
    loadError.value = errorMessage(err, 'Gagal memuat daftar kebijakan & regulasi.')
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

async function handleEdit(item) {
  try {
    const usage = await cmsResources.kebijakanSosok.usage(item.id)
    if ((usage?.total || 0) > 0) {
      const ok = await confirmTaxonomyEdit({
        entityLabel: 'Kebijakan & Regulasi',
        name: item.nama || 'Kebijakan & Regulasi',
        usage,
      })
      if (!ok) return
    }
  } catch {
    // Tetap izinkan navigasi ke edit
  }
  router.visit(`/cms/kebijakan-sosok/${item.id}/edit`)
}

async function handleDelete(item) {
  try {
    const usage = await cmsResources.kebijakanSosok.usage(item.id)
    if ((usage?.total || 0) > 0) {
      await alertTaxonomyDeleteBlocked({
        entityLabel: 'Kebijakan & Regulasi',
        name: item.nama || 'Kebijakan & Regulasi',
        usage,
      })
      return
    }
  } catch {
    // Fallback ke konfirmasi standar + validasi 422 backend
  }

  const confirmed = await confirmDelete(
    `Hapus kebijakan & regulasi "${item.nama}"?`
  )
  if (!confirmed) return

  try {
    await cmsResources.kebijakanSosok.remove(item.id)
    alertSuccess('Kebijakan & regulasi berhasil dihapus.')
    items.value = items.value.filter((i) => i.id !== item.id)
  } catch (err) {
    alertError(errorMessage(err, 'Gagal menghapus kebijakan & regulasi.'))
  }
}

onMounted(() => {
  loadData()
})
</script>

<template>
  <Head title="Kebijakan & Regulasi (Analisis ISF) — Indonesia Strategy Forum" />

  <div class="p-4 sm:p-6 space-y-6 w-full">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 pb-4 border-b border-border">
      <div>
        <h1 class="text-xl sm:text-2xl font-bold tracking-tight text-foreground flex items-center gap-2 flex-wrap">
          <span>Kebijakan &amp; Regulasi</span>
          <Badge class="bg-red-500/10 text-red-600 dark:text-red-400 border border-red-500/20 text-xs">
            {{ items.length }} Total
          </Badge>
        </h1>
        <p class="text-xs sm:text-sm text-muted-foreground mt-1">
          Master daftar kebijakan, RUU, dan regulasi strategis untuk pilihan dropdown Tab 2 — Analisis ISF pada Direktori Sosok (tanpa batas pilihan).
        </p>
      </div>
      <Link v-if="canCreate" href="/cms/kebijakan-sosok/create" class="shrink-0">
        <Button class="h-8 px-2.5 text-xs sm:h-9 sm:px-4 sm:text-sm bg-red-600 hover:bg-red-700 text-white font-medium shadow-sm inline-flex items-center gap-1.5 cursor-pointer">
          <IconComponent name="Plus" :size="15" />
          <span>Tambah Kebijakan</span>
        </Button>
      </Link>
    </div>

    <div class="cms-sticky-filter flex flex-col sm:flex-row gap-3 items-stretch sm:items-center justify-between">
      <div class="relative w-full sm:w-80">
        <Input
          v-model="search"
          @input="onSearchInput"
          placeholder="Cari nama kebijakan, RUU, atau slug..."
          class="pl-9 h-9 text-xs"
        />
        <IconComponent
          name="Search"
          :size="16"
          class="absolute left-3 top-2.5 text-muted-foreground pointer-events-none"
        />
      </div>
    </div>

    <LoadingIndicator v-if="loading && items.length === 0" text="Memuat daftar kebijakan & regulasi..." />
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
            <TableHead class="w-16 text-center text-xs">#</TableHead>
            <TableHead class="min-w-[200px]">Nama Kebijakan / Regulasi</TableHead>
            <TableHead class="min-w-[160px] w-44 whitespace-nowrap">Slug</TableHead>
            <TableHead class="min-w-[220px]">Deskripsi</TableHead>
            <TableHead class="text-right">Aksi</TableHead>
          </TableRow>
        </TableHeader>
        <TableBody>
          <TableRow v-if="items.length === 0">
            <TableCell colspan="5" class="text-center py-10 text-muted-foreground text-sm">
              Belum ada data kebijakan &amp; regulasi. Klik tombol di atas untuk menambahkan.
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
            <TableCell class="py-3 font-semibold text-foreground text-sm">
              {{ item.nama }}
            </TableCell>
            <TableCell class="font-mono text-xs text-muted-foreground whitespace-nowrap">
              {{ item.slug }}
            </TableCell>
            <TableCell class="text-xs text-muted-foreground line-clamp-2">
              {{ item.deskripsi || '-' }}
            </TableCell>
            <TableCell class="text-right">
              <div class="flex items-center justify-end gap-1.5">
                <CmsActionButton
                  v-if="canEdit"
                  icon="Edit"
                  label="Edit Kebijakan"
                  @click="handleEdit(item)"
                />
                <CmsActionButton
                  v-if="canDelete"
                  icon="Trash"
                  label="Hapus Kebijakan"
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
