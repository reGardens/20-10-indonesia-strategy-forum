<script setup>
import { useCmsPagination } from '@/Composables/useCmsPagination'
import { useFeaturePermission } from '@/Composables/useFeaturePermission'
import { ref, onMounted } from 'vue'
import { Head, Link, router } from '@inertiajs/vue3'
import CmsLayout from '@/Layouts/CmsLayout.vue'
import { cmsResources, errorMessage } from '@/api/services/isfCmsService'
import { confirmDelete, alertSuccess, alertError } from '@/Composables/useAlert'
import LoadingIndicator from '@/Pages/Cms/components/shared/LoadingIndicator.vue'
import ErrorMessage from '@/Pages/Cms/components/shared/ErrorMessage.vue'
import {
  Button,
  Input,
  Table,
  TableHeader,
  TableBody,
  TableRow,
  TableHead,
  TableCell,
} from '@/Components/UI'
import IconComponent from '@/Components/IconComponent/IconComponent.vue'
import CmsActionButton from '@/Components/Cms/CmsActionButton.vue'

defineOptions({ layout: CmsLayout })

const { canCreate, canEdit, canDelete } = useFeaturePermission('tags')

const items = ref([])
const loading = ref(true)
const loadError = ref('')
const search = ref('')
const currentPage = useCmsPagination('/cms/tags')
const perPage = ref(20)
const meta = ref({ current_page: 1, last_page: 1, total: 0, per_page: 20 })
let searchTimeout = null

async function loadData() {
  loading.value = true
  loadError.value = ''
  try {
    const res = await cmsResources.tags.list({
      page: currentPage.value,
      per_page: perPage.value,
      q: search.value.trim() || undefined,
    })
    items.value = Array.isArray(res?.data) ? res.data : (Array.isArray(res) ? res : [])
    meta.value = {
      current_page: Number(res?.current_page ?? res?.meta?.current_page ?? currentPage.value) || 1,
      last_page: Number(res?.last_page ?? res?.meta?.last_page ?? 1) || 1,
      total: Number(res?.total ?? res?.meta?.total ?? items.value.length) || 0,
      per_page: Number(res?.per_page ?? res?.meta?.per_page ?? perPage.value) || 10,
    }
  } catch (err) {
    loadError.value = errorMessage(err, 'Gagal memuat daftar tags.')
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

function onPageChange(p) {
  currentPage.value = p
  loadData()
}

function onPerPageChange(size) {
  perPage.value = size
  currentPage.value = 1
  loadData()
}

async function handleDelete(item) {
  const confirmed = await confirmDelete(item.name || 'Tag')
  if (!confirmed) return
  try {
    await cmsResources.tags.remove(item.id)
    alertSuccess('Tag berhasil dihapus.')
    loadData()
  } catch (err) {
    alertError(errorMessage(err, 'Gagal menghapus tag.'))
  }
}

onMounted(loadData)
</script>

<template>
  <Head title="Kelola Tags — Indonesia Strategy Forum" />

  <div class="p-4 sm:p-6 space-y-6 w-full">
    <!-- Header -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 pb-4 border-b border-border">
      <div>
        <h1 class="text-xl sm:text-2xl font-bold tracking-tight text-foreground flex items-center gap-2 flex-wrap">
          <IconComponent name="Tag" :size="22" class="text-red-500 shrink-0" />
          <span>Kelola Tags Artikel</span>
          <Badge class="bg-red-500/10 text-red-600 dark:text-red-400 border border-red-500/20 text-xs">
            {{ meta.total }} Tag
          </Badge>
        </h1>
        <p class="text-xs text-muted-foreground mt-0.5">
          Kelola daftar tags untuk penanda topik artikel di halaman detail artikel dan pencarian terpadu.
        </p>
      </div>
      <Link v-if="canCreate" href="/cms/tags/create" class="shrink-0">
        <Button
          type="button"
          class="h-8 px-2.5 text-xs sm:h-9 sm:px-4 bg-red-600 hover:bg-red-700 text-white font-semibold shadow-sm inline-flex items-center gap-1.5"
        >
          <IconComponent name="Plus" :size="15" />
          <span>Tambah Tag</span>
        </Button>
      </Link>
    </div>

    <!-- Sticky Filter Panel -->
    <div class="cms-sticky-filter flex flex-col sm:flex-row items-stretch sm:items-center justify-between gap-3">
      <div class="relative w-full sm:w-80">
        <IconComponent
          name="Search"
          :size="16"
          class="absolute left-3 top-1/2 -translate-y-1/2 text-muted-foreground pointer-events-none"
        />
        <Input
          v-model="search"
          placeholder="Cari nama atau slug tag..."
          class="pl-9 h-9 text-xs"
          @input="onSearchInput"
        />
      </div>
    </div>

    <ErrorMessage v-if="loadError" :message="loadError" @retry="loadData" />

    <!-- Table -->
    <div class="rounded-xl border border-border bg-card overflow-hidden shadow-xs">
      <LoadingIndicator v-if="loading && items.length === 0" text="Memuat daftar tags..." class="py-12" />

      <Table
        v-else
        :current-page="meta.current_page"
        :per-page="meta.per_page"
        :total="meta.total"
        :total-pages="meta.last_page"
        @update:current-page="onPageChange"
        @update:per-page="onPerPageChange"
      >
        <TableHeader>
          <TableRow class="bg-muted/40 hover:bg-muted/40 border-b border-border">
            <TableHead class="w-12 text-center text-xs font-semibold">#</TableHead>
            <TableHead class="min-w-[200px] text-xs font-semibold">Nama Tag</TableHead>
            <TableHead class="min-w-[200px] text-xs font-semibold">Slug</TableHead>
            <TableHead class="w-[1%] whitespace-nowrap text-center text-xs font-semibold">Aksi</TableHead>
          </TableRow>
        </TableHeader>
        <TableBody>
          <TableRow v-if="items.length === 0">
            <TableCell colspan="4" class="text-center py-10 text-muted-foreground text-xs">
              Belum ada tag ditemukan.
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
            <TableCell class="font-semibold text-sm text-foreground">
              #{{ item.name }}
            </TableCell>
            <TableCell class="font-mono text-xs text-muted-foreground whitespace-nowrap">
              <span class="bg-muted px-2 py-0.5 rounded">/{{ item.slug }}</span>
            </TableCell>
            <TableCell class="text-center">
              <div class="flex items-center justify-center gap-1.5 whitespace-nowrap">
                <CmsActionButton
                  v-if="canEdit"
                  icon="Edit"
                  label="Edit"
                  @click="router.visit(`/cms/tags/${item.id}/edit`)"
                />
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
