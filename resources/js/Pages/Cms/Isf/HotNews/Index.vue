<script setup>
import { useCmsPagination } from '@/Composables/useCmsPagination'
import { useFeaturePermission } from '@/Composables/useFeaturePermission'
import { ref, computed, onMounted } from 'vue'
import { Head, Link } from '@inertiajs/vue3'
import CmsLayout from '@/Layouts/CmsLayout.vue'
import { cmsResources, errorMessage } from '@/api/services/isfCmsService'
import { formatCmsDate } from '@/Utils/formatters'
import { alertSuccess, alertError, confirmDelete } from '@/Composables/useAlert'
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
} from '@/Components/UI'
import IconComponent from '@/Components/IconComponent/IconComponent.vue'

defineOptions({ layout: CmsLayout })

const { canCreate, canEdit, canDelete } = useFeaturePermission('pengaturan_halaman')

const items = ref([])
const loading = ref(true)
const loadError = ref('')
const search = ref('')
const currentPage = useCmsPagination()
const perPage = ref(20)
let searchTimeout = null

const paginatedItems = computed(() => {
  const start = (currentPage.value - 1) * perPage.value
  return items.value.slice(start, start + perPage.value)
})

async function loadData() {
  loading.value = true
  loadError.value = ''
  try {
    const res = await cmsResources.hotNews.list({
      per_page: 500,
      q: search.value || undefined,
    })
    items.value = Array.isArray(res) ? res : (res?.data || [])
  } catch (err) {
    loadError.value = errorMessage(err, 'Gagal memuat data hot news.')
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

async function handleDelete(item) {
  const confirmed = await confirmDelete(item.title || 'Item Hot News')
  if (!confirmed) return

  try {
    await cmsResources.hotNews.remove(item.id)
    alertSuccess('Hot news berhasil dihapus.')
    loadData()
  } catch (err) {
    alertError(errorMessage(err, 'Gagal menghapus hot news.'))
  }
}

onMounted(loadData)
</script>

<template>
  <Head title="Kelola Hot News — Indonesia Strategy Forum" />

  <div class="p-4 sm:p-6 space-y-6 w-full">
    <!-- Header -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 pb-4 border-b border-border">
      <div>
        <h1 class="text-xl sm:text-2xl font-bold tracking-tight text-foreground flex items-center gap-2">
          <IconComponent name="Sparkles" :size="22" class="text-red-500 shrink-0" />
          Kelola Hot News (Berita Kilat)
        </h1>
        <p class="text-xs text-muted-foreground mt-0.5">
          Kelola berita kilat interaktif yang tampil tepat pada bilah bawah banner sorotan Beranda publik ISF.
        </p>
      </div>
      <div v-if="canCreate" class="shrink-0">
        <Link href="/cms/hot-news/create">
          <Button
            type="button"
            class="h-8 px-2.5 text-xs sm:h-9 sm:px-4 bg-red-600 hover:bg-red-700 text-white font-semibold shadow-sm inline-flex items-center gap-1.5"
          >
            <IconComponent name="Plus" :size="15" />
            <span>Tambah Hot News</span>
          </Button>
        </Link>
      </div>
    </div>

    <!-- Sticky Filters -->
    <div class="cms-sticky-filter flex flex-col sm:flex-row items-stretch sm:items-center justify-between gap-3">
      <div class="relative w-full lg:w-80">
        <IconComponent
          name="Search"
          :size="16"
          class="absolute left-3 top-1/2 -translate-y-1/2 text-muted-foreground"
        />
        <Input
          v-model="search"
          placeholder="Cari berdasarkan judul atau kategori..."
          class="pl-9 h-9 text-xs"
          @input="onSearchInput"
        />
      </div>
    </div>

    <ErrorMessage v-if="loadError" :message="loadError" />

    <!-- Table -->
    <div class="rounded-xl border border-border bg-card overflow-hidden shadow-xs">
      <LoadingIndicator v-if="loading" class="py-12" />

      <Table
        v-else
        :current-page="currentPage"
        :per-page="perPage"
        :total="items.length"
        @update:current-page="currentPage = $event"
        @update:per-page="perPage = $event; currentPage = 1"
      >
        <TableHeader>
          <TableRow class="bg-muted/40 hover:bg-muted/40 border-b border-border">
            <TableHead class="w-12 text-center text-xs font-semibold">#</TableHead>
            <TableHead class="text-xs font-semibold">Judul Headline</TableHead>
            <TableHead class="w-40 text-xs font-semibold">Kategori</TableHead>
            <TableHead class="w-72 min-w-[260px] text-xs font-semibold">Tags</TableHead>
            <TableHead class="w-48 text-xs font-semibold">Target Tautan</TableHead>
            <TableHead class="w-36 text-xs font-semibold">Tanggal Publish</TableHead>
            <TableHead class="w-[1%] whitespace-nowrap text-center text-xs font-semibold">Aksi</TableHead>
          </TableRow>
        </TableHeader>

        <TableBody>
          <TableRow v-if="paginatedItems.length === 0">
            <TableCell colspan="7" class="text-center py-10 text-muted-foreground text-xs">
              Belum ada data hot news. Klik <strong>"Tambah Hot News"</strong> untuk memilih artikel terbit.
            </TableCell>
          </TableRow>

          <TableRow
            v-for="(item, index) in paginatedItems"
            :key="item.id || index"
            class="hover:bg-muted/30 transition border-b border-border/50"
          >
            <TableCell class="text-center text-xs text-muted-foreground font-mono">
              {{ index + 1 + (currentPage - 1) * perPage }}
            </TableCell>

            <TableCell class="font-medium text-xs text-foreground">
              <span class="line-clamp-2" :title="item.title">{{ item.title }}</span>
            </TableCell>

            <TableCell>
              <Badge
                variant="outline"
                class="pointer-events-none select-none bg-blue-500/10 text-blue-600 dark:text-blue-400 border border-blue-500/20 text-[9.5px] px-1.5 py-0.5 capitalize font-medium"
              >
                {{ item.category || 'Berita Utama' }}
              </Badge>
            </TableCell>

            <TableCell>
              <div v-if="item.tags && item.tags.length > 0" class="flex flex-wrap gap-1">
                <span
                  v-for="tag in item.tags.slice(0, 10)"
                  :key="tag.id || tag.slug"
                  class="px-1.5 py-0.2 rounded text-[9.5px] font-medium bg-red-500/10 text-red-600 dark:text-red-300 border border-red-500/20 whitespace-nowrap"
                >
                  #{{ tag.name }}
                </span>
                <span
                  v-if="item.tags.length > 10"
                  class="px-1.5 py-0.2 rounded text-[9.5px] font-semibold bg-muted text-muted-foreground border border-border whitespace-nowrap"
                >
                  +{{ item.tags.length - 10 }} more
                </span>
              </div>
              <span v-else class="text-xs text-muted-foreground">-</span>
            </TableCell>

            <TableCell class="text-xs text-muted-foreground font-mono truncate max-w-[180px]" :title="item.to || item.url">
              {{ item.to || item.url || '-' }}
            </TableCell>

            <TableCell class="text-xs text-muted-foreground whitespace-nowrap">
              {{ formatCmsDate(item.published_at) }}
            </TableCell>

            <TableCell class="text-center">
              <div class="flex items-center justify-center gap-1.5 whitespace-nowrap">
                <Link v-if="canEdit" :href="`/cms/hot-news/${item.id}/edit`">
                  <CmsActionButton icon="Edit" label="Edit Hot News" />
                </Link>
                <CmsActionButton
                  v-if="canDelete"
                  icon="Trash"
                  label="Hapus Hot News"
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

