<script setup>
import { ref, watch } from 'vue'
import Modal from '@/Components/UI/Modal.vue'
import {
  Button,
  Input,
  Label,
  Select,
  SelectTrigger,
  SelectContent,
  SelectItem,
  SelectValue,
  MultiSelect,
  Table,
  TableHeader,
  TableBody,
  TableRow,
  TableHead,
  TableCell,
} from '@/Components/UI'
import CmsActionButton from '@/Components/Cms/CmsActionButton.vue'
import IconComponent from '@/Components/IconComponent/IconComponent.vue'
import { cmsResources, errorMessage } from '@/api/services/isfCmsService'
import { alertSuccess, alertError } from '@/Composables/useAlert'

const OFFICIAL_CATEGORIES = [
  'Eksekutif & Birokrat',
  'Legislatif & Politisi',
  'Hukum & Yudikatif',
  'Akademisi & Pakar',
  'Ekonom & Pelaku Usaha',
  'Aktivis & Masyarakat Sipil',
  'Tokoh Masyarakat & Agama',
]

const OFFICIAL_ISSUES = [
  'Politik',
  'Hukum',
  'Ekonomi',
  'Kebijakan Publik',
  'Pertahanan & Keamanan',
  'Energi & SDA',
  'Pendidikan',
  'Digital & Teknologi',
  'Sosial',
]

const OFFICIAL_ISSUE_OPTIONS = OFFICIAL_ISSUES.map((label) => ({ value: label, label }))

const props = defineProps({
  open: { type: Boolean, default: false },
})

const emit = defineEmits(['update:open', 'imported'])

const fileInputRef = ref(null)
const isDragging = ref(false)
const uploadError = ref('')
const selectedFile = ref(null)
const previewLoading = ref(false)
const revalidating = ref(false)
const importing = ref(false)
const previewData = ref(null)
const previewPage = ref(1)
const previewPerPage = ref(100)

// State sub-modal Edit baris preview
const editModalOpen = ref(false)
const editRowIndex = ref(-1)
const editForm = ref({
  row_number: 2,
  slug: '',
  nama_lengkap_gelar: '',
  primary_category: '',
  secondary_tag: '-',
  jabatan_formal: '',
  status_publikasi: 'Draf',
  sosok_pekan_ini: 'Tidak',
  tampilkan_widget_politik: 'Tidak',
  isu_sektor_list: [],
  isu_sektor_raw: '',
  profil_singkat: '',
  biografi_singkat: '',
  catatan_validasi: '',
})

watch(
  () => props.open,
  (isOpen) => {
    if (!isOpen) {
      isDragging.value = false
      uploadError.value = ''
      selectedFile.value = null
      previewData.value = null
      previewPage.value = 1
      previewPerPage.value = 100
      editModalOpen.value = false
      editRowIndex.value = -1
    }
  }
)

function formatFileSize(bytes) {
  const num = Number(bytes) || 0
  if (num >= 1048576) return `${(num / 1048576).toFixed(2).replace(/\.?0+$/, '')} MB`
  if (num >= 1024) return `${Math.max(1, Math.round(num / 1024))} KB`
  return `${num} B`
}

function triggerFileInput() {
  if (previewLoading.value || importing.value) return
  fileInputRef.value?.click()
}

function onDragOver(e) {
  e.preventDefault()
  isDragging.value = true
}

function onDragLeave() {
  isDragging.value = false
}

function onDrop(e) {
  e.preventDefault()
  isDragging.value = false
  const file = e.dataTransfer?.files?.[0]
  if (file) processFile(file)
}

function onFileChange(e) {
  const file = e?.target?.files?.[0]
  if (file) processFile(file)
  e.target.value = ''
}

function notifyPreviewErrorIfAny(data) {
  if (!data) return
  const errCount = Number(data.summary?.errors || 0)
  if (data.fatal_error) {
    alertError(data.fatal_error)
  } else if (errCount > 0) {
    alertError(`Ditemukan ${errCount} error pada data import. Perbaiki atau hapus baris error sebelum menyimpan.`)
  }
}

async function processFile(file) {
  uploadError.value = ''
  const lowerName = String(file.name || '').toLowerCase()
  const isCsv = lowerName.endsWith('.csv') || file.type === 'text/csv'
  const isXlsx = lowerName.endsWith('.xlsx') || file.type === 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
  if (!isCsv && !isXlsx) {
    uploadError.value = 'File harus berformat .csv (UTF-8) atau .xlsx.'
    return
  }
  if (file.size > 5 * 1024 * 1024) {
    uploadError.value = 'Ukuran file tidak boleh melebihi 5 MB.'
    return
  }

  selectedFile.value = file
  previewLoading.value = true
  previewData.value = null
  previewPage.value = 1
  try {
    const res = await cmsResources.tokoh.previewImportCsv(file)
    previewData.value = res
    notifyPreviewErrorIfAny(res)
  } catch (err) {
    const msg = errorMessage(err, 'Gagal membaca file upload.')
    uploadError.value = msg
    alertError(msg)
  } finally {
    previewLoading.value = false
  }
}

function rowMessageText(row) {
  const msgs = []
  if (Array.isArray(row.errors)) {
    row.errors.forEach((e) => msgs.push({ type: 'error', text: e }))
  }
  if (Array.isArray(row.warnings)) {
    row.warnings.forEach((w) => msgs.push({ type: 'warning', text: w }))
  }
  return msgs
}

function openEditRow(row, index) {
  editRowIndex.value = index
  const parsedIssues = String(row.isu_sektor || '')
    .split('|')
    .map((s) => s.trim())
    .filter((s) => OFFICIAL_ISSUES.includes(s))
    .slice(0, 3)

  editForm.value = {
    row_number: row.row_number ?? index + 2,
    slug: row.slug || '',
    nama_lengkap_gelar: row.nama_lengkap_gelar || '',
    primary_category: row.primary_category || '',
    secondary_tag: row.secondary_tag || '-',
    jabatan_formal: row.jabatan_formal || '',
    status_publikasi: row.status_publikasi || 'Draf',
    sosok_pekan_ini: row.sosok_pekan_ini || 'Tidak',
    tampilkan_widget_politik: row.tampilkan_widget_politik || 'Tidak',
    isu_sektor_list: parsedIssues,
    isu_sektor_raw: row.isu_sektor || '',
    profil_singkat: row.profil_singkat || '',
    biografi_singkat: row.biografi_singkat || '',
    catatan_validasi: row.catatan_validasi || '',
  }
  editModalOpen.value = true
}

function serializePreviewRow(row) {
  return {
    row_number: row.row_number,
    slug: row.slug || '',
    nama_lengkap_gelar: row.nama_lengkap_gelar || '',
    primary_category: row.primary_category || '',
    secondary_tag: row.secondary_tag || '-',
    jabatan_formal: row.jabatan_formal || '',
    status_publikasi: row.status_publikasi || 'Draf',
    sosok_pekan_ini: row.sosok_pekan_ini || 'Tidak',
    tampilkan_widget_politik: row.tampilkan_widget_politik || 'Tidak',
    isu_sektor: row.isu_sektor || '',
    profil_singkat: row.profil_singkat || '',
    biografi_singkat: row.biografi_singkat || '',
    catatan_validasi: row.catatan_validasi || '',
  }
}

async function revalidateRows(rowsPayload) {
  if (!rowsPayload.length) {
    previewData.value = null
    selectedFile.value = null
    return
  }

  revalidating.value = true
  try {
    if (typeof cmsResources.tokoh.previewImportRows === 'function') {
      previewData.value = await cmsResources.tokoh.previewImportRows(rowsPayload)
    } else {
      previewData.value = {
        ...previewData.value,
        summary: {
          ...previewData.value?.summary,
          total: rowsPayload.length,
        },
        rows: rowsPayload,
      }
    }
    const maxPage = Math.max(1, Math.ceil((previewData.value?.rows?.length || 0) / previewPerPage.value))
    if (previewPage.value > maxPage) {
      previewPage.value = maxPage
    }
  } catch (err) {
    alertError(errorMessage(err, 'Gagal memvalidasi ulang data baris.'))
  } finally {
    revalidating.value = false
  }
}

function onPreviewPerPageChange(size) {
  previewPerPage.value = Number(size) || 100
  previewPage.value = 1
}

async function saveEditRow() {
  if (editRowIndex.value < 0 || !previewData.value?.rows) return

  const issuesJoined = editForm.value.isu_sektor_list.length > 0
    ? editForm.value.isu_sektor_list.join('|')
    : editForm.value.isu_sektor_raw

  const updatedRow = {
    row_number: editForm.value.row_number,
    slug: editForm.value.slug,
    nama_lengkap_gelar: editForm.value.nama_lengkap_gelar,
    primary_category: editForm.value.primary_category,
    secondary_tag: editForm.value.secondary_tag || '-',
    jabatan_formal: editForm.value.jabatan_formal,
    status_publikasi: editForm.value.status_publikasi || 'Draf',
    sosok_pekan_ini: editForm.value.sosok_pekan_ini || 'Tidak',
    tampilkan_widget_politik: editForm.value.tampilkan_widget_politik || 'Tidak',
    isu_sektor: issuesJoined,
    profil_singkat: editForm.value.profil_singkat,
    biografi_singkat: editForm.value.biografi_singkat,
    catatan_validasi: editForm.value.catatan_validasi,
  }

  const nextRows = previewData.value.rows.map((r, i) =>
    i === editRowIndex.value ? updatedRow : serializePreviewRow(r)
  )

  await revalidateRows(nextRows)
  editModalOpen.value = false
  editRowIndex.value = -1
}

async function handleDeleteRow(index) {
  if (!previewData.value?.rows || revalidating.value || importing.value) return
  const nextRows = previewData.value.rows
    .filter((_, i) => i !== index)
    .map(serializePreviewRow)

  await revalidateRows(nextRows)
}

async function handleConfirmOk() {
  const rows = previewData.value?.rows || []
  if (!previewData.value?.valid || rows.length === 0 || importing.value || revalidating.value) return
  importing.value = true
  try {
    const res = typeof cmsResources.tokoh.importRows === 'function'
      ? await cmsResources.tokoh.importRows(rows.map(serializePreviewRow))
      : await cmsResources.tokoh.importCsv(selectedFile.value)
    alertSuccess(res.message || 'Data sosok berhasil disimpan.')
    emit('imported', res)
    emit('update:open', false)
  } catch (err) {
    const resData = err?.response?.data
    if (resData && resData.rows) {
      previewData.value = resData
    }
    alertError(resData?.fatal_error || resData?.message || errorMessage(err, 'Gagal menyimpan data import.'))
  } finally {
    importing.value = false
  }
}
</script>

<template>
  <Modal
    :open="open"
    @update:open="emit('update:open', $event)"
    title="Import Data Sosok (Excel / CSV)"
    description="Unggah file Excel (.xlsx) atau CSV (.csv UTF-8) 12 kolom untuk menambahkan atau memperbarui data sosok."
    content-class="sm:max-w-5xl w-[95vw]"
  >
    <div class="space-y-4 min-w-0">
      <!-- Dropzone Upload File (selaras dengan style ImageUpload) -->
      <div class="space-y-1">
        <input
          ref="fileInputRef"
          type="file"
          accept=".csv,.xlsx,text/csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"
          class="sr-only"
          @change="onFileChange"
        />

        <div
          data-testid="csv-dropzone"
          @dragover="onDragOver"
          @dragleave="onDragLeave"
          @drop="onDrop"
          @click="triggerFileInput"
          :class="[
            'border-2 border-dashed rounded-lg p-5 flex flex-col items-center justify-center cursor-pointer transition-colors',
            isDragging
              ? 'border-red-500 bg-red-500/5'
              : 'border-border hover:border-red-500/50 hover:bg-muted/30'
          ]"
        >
          <div v-if="previewLoading" class="text-center space-y-2">
            <IconComponent name="Refresh" :size="24" class="mx-auto text-red-500 animate-spin" />
            <p class="text-xs text-muted-foreground font-medium">Memproses pratinjau data...</p>
          </div>

          <div v-else class="text-center space-y-1.5">
            <IconComponent name="Upload" :size="26" class="mx-auto text-muted-foreground/60" />
            <div class="text-xs font-medium text-foreground">
              {{ selectedFile ? `${selectedFile.name} (${formatFileSize(selectedFile.size)})` : 'Klik atau seret file Excel / CSV ke sini' }}
            </div>
            <p class="text-[11px] text-muted-foreground">
              Format .xlsx / .csv (UTF-8) — maks. 5 MB
            </p>
          </div>
        </div>

        <p v-if="uploadError" class="text-xs text-red-500 font-medium">
          {{ uploadError }}
        </p>
      </div>

      <!-- Label & Preview Table (Standar Tabel CMS: Sticky Action + Pagination Default 100 + Ringkasan Tunggal di Bawah) -->
      <div v-if="!previewLoading && previewData" class="space-y-2.5 min-w-0">
        <div class="flex items-center justify-between gap-2">
          <div data-testid="import-preview-label" class="text-xs font-semibold text-foreground uppercase tracking-wide">
            Preview
          </div>
        </div>

        <!-- Table menggunakan komponen & style standar tabel CMS (sticky action column + pagination) -->
        <div
          v-if="(previewData.rows || []).length > 0"
          class="w-full min-w-0 rounded-xl border border-border bg-card overflow-hidden shadow-xs [&>div>div:first-child]:max-h-[40vh] [&>div>div:first-child]:overflow-y-auto"
        >
          <Table
            :items="previewData.rows"
            :current-page="previewPage"
            :per-page="previewPerPage"
            :total="previewData.rows.length"
            class="whitespace-nowrap text-xs"
            @update:current-page="previewPage = $event"
            @update:per-page="onPreviewPerPageChange"
          >
            <template #default="{ paginatedItems }">
              <TableHeader class="sticky top-0 z-20 bg-muted [&_th]:sticky [&_th]:top-0 [&_th]:z-20 [&_th]:bg-muted [&_th]:text-muted-foreground [&_th:last-child]:!bg-muted [&_th:last-child]:!z-30 border-b border-border shadow-[0_1px_0_0_hsl(var(--border))]">
                <TableRow class="bg-muted hover:bg-muted border-b border-border">
                  <TableHead class="w-10 text-center text-xs">#</TableHead>
                  <TableHead class="w-14 text-center text-xs">Valid</TableHead>
                  <TableHead class="min-w-[200px] text-xs">Message</TableHead>
                  <TableHead class="min-w-[160px] text-xs">slug</TableHead>
                  <TableHead class="min-w-[210px] text-xs">nama_lengkap_gelar</TableHead>
                  <TableHead class="min-w-[170px] text-xs">primary_category</TableHead>
                  <TableHead class="min-w-[160px] text-xs">secondary_tag</TableHead>
                  <TableHead class="min-w-[210px] text-xs">jabatan_formal</TableHead>
                  <TableHead class="text-center text-xs">status_publikasi</TableHead>
                  <TableHead class="text-center text-xs">sosok_pekan_ini</TableHead>
                  <TableHead class="text-center text-xs">tampilkan_widget_politik</TableHead>
                  <TableHead class="min-w-[190px] text-xs">isu_sektor</TableHead>
                  <TableHead class="min-w-[250px] text-xs">profil_singkat</TableHead>
                  <TableHead class="min-w-[250px] text-xs">biografi_singkat</TableHead>
                  <TableHead class="min-w-[210px] text-xs">catatan_validasi</TableHead>
                  <TableHead class="w-24 text-center text-xs">Aksi</TableHead>
                </TableRow>
              </TableHeader>
              <TableBody>
                <TableRow
                  v-for="(row, idx) in paginatedItems"
                  :key="`${row.row_number}-${(previewPage - 1) * previewPerPage + idx}`"
                  :class="[
                    'border-b border-border/50 transition-colors',
                    row.action === 'error' ? 'bg-red-500/5 hover:bg-red-500/10' : 'bg-card hover:bg-muted/30'
                  ]"
                >
                  <TableCell class="text-center text-xs font-mono text-muted-foreground align-top">
                    {{ row.row_number }}
                  </TableCell>
                  <TableCell class="text-center align-top" :data-testid="`preview-valid-cell-${(previewPage - 1) * previewPerPage + idx}`">
                    <span
                      v-if="row.action !== 'error'"
                      class="inline-flex items-center justify-center h-6 w-6 rounded-full bg-emerald-500/10 text-emerald-600 dark:text-emerald-400"
                      title="Valid"
                    >
                      <IconComponent name="Check" :size="15" />
                    </span>
                    <span
                      v-else
                      class="inline-flex items-center justify-center h-6 w-6 rounded-full bg-red-500/10 text-red-600 dark:text-red-400"
                      title="Error"
                    >
                      <IconComponent name="X" :size="15" />
                    </span>
                  </TableCell>
                  <TableCell class="align-top whitespace-normal min-w-[200px] space-y-0.5 text-xs">
                    <div
                      v-for="(item, mIdx) in rowMessageText(row)"
                      :key="mIdx"
                      :class="item.type === 'error' ? 'text-red-600 dark:text-red-400' : 'text-amber-600 dark:text-amber-400'"
                    >
                      {{ item.type === 'error' ? '•' : '⚠' }} {{ item.text }}
                    </div>
                    <span
                      v-if="rowMessageText(row).length === 0"
                      class="text-emerald-600 dark:text-emerald-400"
                    >
                      Siap disimpan
                    </span>
                  </TableCell>
                  <TableCell class="align-top font-mono text-xs text-muted-foreground">{{ row.slug || '-' }}</TableCell>
                  <TableCell class="align-top font-semibold text-xs text-foreground">{{ row.nama_lengkap_gelar || '-' }}</TableCell>
                  <TableCell class="align-top text-xs text-foreground">{{ row.primary_category || '-' }}</TableCell>
                  <TableCell class="align-top text-xs text-muted-foreground">{{ row.secondary_tag || '-' }}</TableCell>
                  <TableCell class="align-top text-xs text-foreground">{{ row.jabatan_formal || '-' }}</TableCell>
                  <TableCell class="align-top text-center text-xs">{{ row.status_publikasi || '-' }}</TableCell>
                  <TableCell class="align-top text-center text-xs">{{ row.sosok_pekan_ini || 'Tidak' }}</TableCell>
                  <TableCell class="align-top text-center text-xs">{{ row.tampilkan_widget_politik || 'Tidak' }}</TableCell>
                  <TableCell class="align-top font-mono text-xs text-foreground">{{ row.isu_sektor || '-' }}</TableCell>
                  <TableCell class="align-top whitespace-normal min-w-[250px] text-xs text-foreground">{{ row.profil_singkat || '-' }}</TableCell>
                  <TableCell class="align-top whitespace-normal min-w-[250px] text-xs text-muted-foreground">{{ row.biografi_singkat || '-' }}</TableCell>
                  <TableCell class="align-top whitespace-normal min-w-[210px] text-xs text-muted-foreground">{{ row.catatan_validasi || '-' }}</TableCell>
                  <TableCell class="align-top text-center">
                    <div class="inline-flex items-center justify-center gap-1">
                      <CmsActionButton
                        icon="Edit"
                        label="Edit"
                        :disabled="revalidating || importing"
                        @click="openEditRow(row, (previewPage - 1) * previewPerPage + idx)"
                      />
                      <CmsActionButton
                        icon="Trash"
                        label="Hapus"
                        tone="danger"
                        :disabled="revalidating || importing"
                        @click="handleDeleteRow((previewPage - 1) * previewPerPage + idx)"
                      />
                    </div>
                  </TableCell>
                </TableRow>
              </TableBody>
            </template>
          </Table>
        </div>

        <!-- Ringkasan & Status Error Simple Satu Div di Bawah Tabel -->
        <div
          data-testid="import-preview-summary"
          class="flex flex-wrap items-center gap-1 text-xs text-muted-foreground"
        >
          <template v-if="previewData.fatal_error && (previewData.summary?.total || 0) === 0">
            <span class="text-red-600 dark:text-red-400 font-medium">{{ previewData.fatal_error }}</span>
          </template>
          <template v-else>
            <span>
              {{ previewData.summary?.total || 0 }} data · {{ (previewData.summary?.create || 0) + (previewData.summary?.update || 0) }} valid
            </span>
            <span
              v-if="(previewData.summary?.errors || 0) > 0"
              data-testid="import-error-count"
              class="text-red-600 dark:text-red-400 font-semibold"
            >
              - {{ previewData.summary.errors }} error
            </span>
          </template>
        </div>
      </div>

      <!-- Footer: Batal & Oke -->
      <div class="flex items-center justify-end gap-2 pt-2 border-t border-border">
        <Button
          type="button"
          variant="outline"
          size="sm"
          class="h-8 text-xs cursor-pointer"
          @click="emit('update:open', false)"
        >
          Batal
        </Button>
        <Button
          type="button"
          size="sm"
          data-testid="import-csv-ok-btn"
          class="h-8 text-xs bg-red-600 hover:bg-red-700 text-white font-semibold cursor-pointer"
          :disabled="!previewData?.valid || importing || previewLoading || revalidating"
          @click="handleConfirmOk"
        >
          <IconComponent v-if="importing || revalidating" name="Refresh" :size="14" class="mr-1.5 animate-spin" />
          <span>{{ importing ? 'Menyimpan...' : revalidating ? 'Memvalidasi...' : 'Oke' }}</span>
        </Button>
      </div>
    </div>
  </Modal>

  <!-- Sub-Popup Edit Langsung Baris Preview -->
  <Modal
    :open="editModalOpen"
    @update:open="editModalOpen = $event"
    :title="`Edit Baris #${editForm.row_number}`"
    description="Perbaiki data baris sosok lalu klik Simpan untuk memvalidasi ulang."
    content-class="sm:max-w-xl w-[95vw]"
  >
    <div class="space-y-3">
      <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
        <div class="space-y-1">
          <Label class="text-xs">Nama Lengkap & Gelar *</Label>
          <Input v-model="editForm.nama_lengkap_gelar" class="h-8 text-xs" />
        </div>
        <div class="space-y-1">
          <Label class="text-xs">Slug</Label>
          <Input v-model="editForm.slug" class="h-8 text-xs font-mono" />
        </div>
      </div>

      <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
        <div class="space-y-1">
          <Label class="text-xs">Primary Category *</Label>
          <Select v-model="editForm.primary_category">
            <SelectTrigger class="h-8 text-xs">
              <SelectValue :placeholder="editForm.primary_category || 'Pilih Kategori Utama'" />
            </SelectTrigger>
            <SelectContent>
              <SelectItem v-for="cat in OFFICIAL_CATEGORIES" :key="cat" :value="cat">
                {{ cat }}
              </SelectItem>
            </SelectContent>
          </Select>
        </div>

        <div class="space-y-1">
          <Label class="text-xs">Secondary Tag</Label>
          <Select v-model="editForm.secondary_tag">
            <SelectTrigger class="h-8 text-xs">
              <SelectValue placeholder="-" />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value="-">- (Tidak Ada)</SelectItem>
              <SelectItem
                v-for="cat in OFFICIAL_CATEGORIES.filter((c) => c !== editForm.primary_category)"
                :key="cat"
                :value="cat"
              >
                {{ cat }}
              </SelectItem>
            </SelectContent>
          </Select>
        </div>
      </div>

      <div class="space-y-1">
        <Label class="text-xs">Jabatan Formal *</Label>
        <Input v-model="editForm.jabatan_formal" class="h-8 text-xs" />
      </div>

      <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
        <div class="space-y-1">
          <Label class="text-xs">Status Publikasi</Label>
          <Select v-model="editForm.status_publikasi">
            <SelectTrigger class="h-8 text-xs">
              <SelectValue placeholder="Draf" />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value="Draf">Draf</SelectItem>
              <SelectItem value="Terbit">Terbit</SelectItem>
            </SelectContent>
          </Select>
        </div>

        <div class="space-y-1">
          <Label class="text-xs">Sosok Pekan Ini</Label>
          <Select v-model="editForm.sosok_pekan_ini">
            <SelectTrigger class="h-8 text-xs">
              <SelectValue placeholder="Tidak" />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value="Tidak">Tidak</SelectItem>
              <SelectItem value="Ya">Ya</SelectItem>
            </SelectContent>
          </Select>
        </div>

        <div class="space-y-1">
          <Label class="text-xs">Widget Politik</Label>
          <Select v-model="editForm.tampilkan_widget_politik">
            <SelectTrigger class="h-8 text-xs">
              <SelectValue placeholder="Tidak" />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value="Tidak">Tidak</SelectItem>
              <SelectItem value="Ya">Ya</SelectItem>
            </SelectContent>
          </Select>
        </div>
      </div>

      <div class="space-y-1">
        <Label class="text-xs">Isu & Sektor Terkait (maks. 3) *</Label>
        <MultiSelect
          v-model="editForm.isu_sektor_list"
          :options="OFFICIAL_ISSUE_OPTIONS"
          :max-selected="3"
          placeholder="Pilih 1-3 isu/sektor..."
        />
        <p v-if="editForm.isu_sektor_list.length === 0 && editForm.isu_sektor_raw" class="text-[11px] text-amber-600 dark:text-amber-400">
          Nilai di file saat ini: "{{ editForm.isu_sektor_raw }}"
        </p>
      </div>

      <div class="space-y-1">
        <Label class="text-xs">Profil Singkat *</Label>
        <textarea
          v-model="editForm.profil_singkat"
          rows="2"
          class="flex w-full rounded-md border border-input bg-background px-3 py-1.5 text-xs focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
        />
      </div>

      <div class="space-y-1">
        <Label class="text-xs">Biografi Singkat</Label>
        <textarea
          v-model="editForm.biografi_singkat"
          rows="2"
          class="flex w-full rounded-md border border-input bg-background px-3 py-1.5 text-xs focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
        />
      </div>

      <div class="space-y-1">
        <Label class="text-xs">Catatan Validasi</Label>
        <Input v-model="editForm.catatan_validasi" class="h-8 text-xs" />
      </div>

      <div class="flex items-center justify-end gap-2 pt-2 border-t border-border">
        <Button type="button" variant="outline" size="sm" class="h-8 text-xs" @click="editModalOpen = false">
          Batal
        </Button>
        <Button
          type="button"
          size="sm"
          data-testid="save-edit-preview-row-btn"
          class="h-8 text-xs bg-red-600 hover:bg-red-700 text-white font-semibold"
          :disabled="revalidating"
          @click="saveEditRow"
        >
          Simpan Perubahan
        </Button>
      </div>
    </div>
  </Modal>
</template>
