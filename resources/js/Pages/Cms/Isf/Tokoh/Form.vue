<script setup>
import { computed, ref, onMounted, watch } from 'vue'
import { Head, Link } from '@inertiajs/vue3'
import CmsLayout from '@/Layouts/CmsLayout.vue'
import { useCmsForm } from '@/Composables/useCmsForm'
import { useSlugCheck } from '@/Composables/useSlugCheck'
import { cmsResources } from '@/api/services/isfCmsService'
import { generateSlug } from '@/Utils/slugify'
import LoadingIndicator from '@/Pages/Cms/components/shared/LoadingIndicator.vue'
import ErrorMessage from '@/Pages/Cms/components/shared/ErrorMessage.vue'
import CmsFormHeader from '@/Pages/Cms/components/shared/CmsFormHeader.vue'
import StatusSelectWithBadge from '@/Components/Cms/StatusSelectWithBadge.vue'
import ImageUploadTab from '@/Components/Cms/ImageUploadTab.vue'
import ArticleMultiSelect from '@/Components/Cms/ArticleMultiSelect.vue'
import RepeatableRows from '@/Pages/Cms/components/shared/RepeatableRows.vue'
import StringListEditor from '@/Pages/Cms/components/shared/StringListEditor.vue'
import {
  Button,
  Input,
  Label,
  Card,
  CardHeader,
  CardTitle,
  CardDescription,
  CardContent,
  MultiSelect
} from '@/Components/UI'
import IconComponent from '@/Components/IconComponent/IconComponent.vue'

defineOptions({ layout: CmsLayout })

const props = defineProps({
  id: {
    type: [Number, String],
    default: null
  }
})

const isEdit = computed(() => Boolean(props.id))

const DEFAULT_KATEGORI_OPTIONS = [
  { value: 'eksekutif-birokrat', label: 'Eksekutif & Birokrat' },
  { value: 'legislatif-politisi', label: 'Legislatif & Politisi' },
  { value: 'hukum-yudikatif', label: 'Hukum & Yudikatif' },
  { value: 'akademisi-pakar', label: 'Akademisi & Pakar' },
  { value: 'ekonom-pelaku-usaha', label: 'Ekonom & Pelaku Usaha' },
  { value: 'aktivis-masyarakat-sipil', label: 'Aktivis & Masyarakat Sipil' },
  { value: 'tokoh-masyarakat-agama', label: 'Tokoh Masyarakat & Agama' }
]
const kategoriSosokOptions = ref([...DEFAULT_KATEGORI_OPTIONS])

async function loadKategoriSosokOptions() {
  try {
    const resource = cmsResources.kategoriSosok || cmsResources.kategoriLembaga
    if (!resource) return
    const res = await resource.list({ per_page: 100, status: 'terbit' })
    const data = Array.isArray(res) ? res : (res?.data || [])
    if (data.length > 0) {
      kategoriSosokOptions.value = data.map((item) => ({ value: item.slug, label: item.nama }))
    }
  } catch (e) {}
}

const AVAILABLE_ISSUES = [
  'politik', 'hukum', 'ekonomi', 'kebijakan', 'pertahanan', 'sosial', 'energi', 'pendidikan', 'keamanan', 'digital'
]

const careerFields = [
  { key: 'year', label: 'Tahun / Periode', type: 'year-range', required: true, placeholder: 'Pilih rentang tahun (mis. 2024 - Sekarang)...' },
  { key: 'title', label: 'Posisi / Peran Publik', type: 'text', span: 'sm:col-span-2', required: true, placeholder: 'e.g. Ketua Komisi Hukum DPR RI' },
  { key: 'description', label: 'Keterangan / Dampak Kebijakan', type: 'text', span: 'sm:col-span-3', placeholder: 'Keterangan peran...' }
]

const educationFields = [
  { key: 'degree', label: 'Gelar / Jenjang', type: 'text', required: true, placeholder: 'e.g. Sarjana Hukum (S.H.)' },
  { key: 'institution', label: 'Institusi / Universitas', type: 'text', span: 'sm:col-span-2', required: true, placeholder: 'e.g. Universitas Indonesia' },
  { key: 'year', label: 'Tahun Lulus', type: 'text', placeholder: 'e.g. 1998' }
]

const { form, loading, saving, loadError, err, load, save } = useCmsForm({
  resource: cmsResources.tokoh,
  id: props.id,
  indexHref: '/cms/tokoh',
  defaults: {
    slug: '',
    name: '',
    position: '',
    role_category: 'legislatif-politisi',
    role_categories: ['legislatif-politisi'],
    issues: ['politik', 'hukum'],
    summary_analysis: '',
    bio: '',
    career_timeline: [],
    education: [],
    positions_history: [],
    influence_score: 80,
    affiliations: [],
    allies: [],
    critics: [],
    quotes: [],
    controversies: [],
    aliases: [],
    is_influential_weekly: false,
    photo_alt: '',
    photo_url: '',
    stats: [],
    skor_value: 82,
    skor_period: 'Pekan 41 / 2026',
    skor_explanation: '',
    matrix_columns: ['Inisiasi', 'Pembahasan', 'Implementasi'],
    matrix_rows: [],
    related_articles: [],
    calendar_year: 2026,
    calendar_month: 11,
    calendar_events: [],
    teaser: '',
    is_featured: false,
    show_in_politik: false,
    status: 'draf'
  }
})

const { slugWarning } = useSlugCheck({
  module: 'tokoh',
  slugGetter: () => form.slug,
  excludeIdGetter: () => props.id
})

onMounted(() => {
  loadKategoriSosokOptions()
  if (props.id) {
    load()
  }
})

function onNameInput(e) {
  form.slug = generateSlug(e?.target?.value ?? form.name)
}

async function handleSave() {
  if (!form.slug && form.name) {
    form.slug = generateSlug(form.name)
  }
  const cleaned = Array.isArray(form.role_categories)
    ? Array.from(new Set(form.role_categories.filter(Boolean))).slice(0, 2)
    : []
  form.role_categories = cleaned
  form.role_category = cleaned[0] || form.role_category || ''
  await save()
}

const roleCategoriesModel = computed({
  get() {
    if (Array.isArray(form.role_categories) && form.role_categories.length > 0) {
      return form.role_categories.filter(Boolean).slice(0, 2)
    }
    return form.role_category ? [form.role_category] : []
  },
  set(next) {
    const cleaned = Array.isArray(next) ? Array.from(new Set(next.filter(Boolean))).slice(0, 2) : []
    form.role_categories = cleaned
    form.role_category = cleaned[0] || ''
  }
})

watch(
  () => loading.value,
  (isLoading) => {
    if (!isLoading && props.id) {
      const list = Array.isArray(form.role_categories) ? form.role_categories.filter(Boolean) : []
      const primary = form.role_category || list[0] || 'legislatif-politisi'
      const ordered = primary ? [primary, ...list.filter((c) => c !== primary)] : list
      const normalized = Array.from(new Set(ordered)).slice(0, 2)
      form.role_category = normalized[0] || 'legislatif-politisi'
      form.role_categories = normalized.length > 0 ? normalized : ['legislatif-politisi']
    }
  }
)

const issueOptions = computed(() => {
  const base = AVAILABLE_ISSUES.map((iss) => ({
    value: iss,
    label: iss.charAt(0).toUpperCase() + iss.slice(1)
  }))
  const current = Array.isArray(form.issues) ? form.issues : []
  for (const val of current) {
    if (val && !base.some((o) => o.value === val)) {
      base.push({ value: val, label: String(val).replace(/-/g, ' ') })
    }
  }
  return base
})

const issuesModel = computed({
  get: () => (Array.isArray(form.issues) ? form.issues : []),
  set: (vals) => {
    form.issues = Array.isArray(vals) ? vals : []
  }
})

function addMatrixRow() {
  const involvement = form.matrix_columns.map(() => false)
  form.matrix_rows.push({
    kebijakan: '',
    tahap: 'Dalam Pembahasan',
    involvement
  })
}

function removeMatrixRow(index) {
  form.matrix_rows.splice(index, 1)
}

function onMatrixColumnsChange(newColumns) {
  form.matrix_columns = newColumns
  form.matrix_rows = form.matrix_rows.map(row => {
    const nextInv = newColumns.map((_, i) => Boolean(row.involvement?.[i]))
    return { ...row, involvement: nextInv }
  })
}
</script>

<template>
  <Head :title="(isEdit ? 'Edit Sosok' : 'Tambah Sosok') + ' — Indonesia Strategy Forum'" />

  <div class="p-4 sm:p-6 space-y-6 w-full">
    <CmsFormHeader
      back-href="/cms/tokoh"
      :title="isEdit ? 'Edit Sosok' : 'Tambah Sosok Baru'"
      :subtitle="isEdit ? `Mengubah profil ${form.name || ''}` : 'Isi formulir berikut untuk menerbitkan figur pembuat kebijakan pada Rubrik Sosok.'"
      save-label="Simpan Sosok"
      :saving="saving"
      @save="handleSave"
    />

    <!-- Loading / Error states -->
    <LoadingIndicator v-if="loading" text="Memuat data sosok..." />
    <ErrorMessage v-else-if="loadError" :message="loadError" @retry="load" />

    <!-- Form Content -->
    <form v-else @submit.prevent="handleSave" class="space-y-6">
      <!-- 1. Identitas & Klasifikasi Sosok -->
      <Card class="border border-border/80 shadow-xs">
        <CardHeader class="pb-3">
          <CardTitle class="text-base font-semibold">Identitas & Klasifikasi Sosok</CardTitle>
          <CardDescription class="text-xs">Nama lengkap, kategori sosok (1 utama + maks. 1 tambahan), jabatan formal, foto profil, dan status publikasi.</CardDescription>
        </CardHeader>
        <CardContent class="space-y-4">
          <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div class="space-y-1.5">
              <Label for="name" class="text-xs font-medium">Nama Lengkap & Gelar <span class="text-red-500">*</span></Label>
              <Input
                id="name"
                v-model="form.name"
                @input="onNameInput"
                placeholder="e.g. Dr. Budi Santoso, S.H., M.H."
                class="h-9 text-sm"
              />
              <p v-if="err('name')" class="text-xs text-red-500 font-medium">{{ err('name') }}</p>
            </div>

            <div class="space-y-1.5">
              <Label for="slug" class="text-xs font-medium">Slug URL <span class="text-red-500">*</span></Label>
              <Input
                id="slug"
                v-model="form.slug"
                disabled
                placeholder="Otomatis dibuat dari nama..."
                class="h-9 font-mono text-xs bg-muted/50 text-muted-foreground"
              />
              <p class="text-[11px] text-muted-foreground">URL profil publik (otomatis dari nama): <code>/sosok/{{ form.slug || 'nama-tokoh' }}</code></p>
              <p v-if="slugWarning" class="text-xs text-amber-600 dark:text-amber-400 font-medium mt-1">
                ⚠ {{ slugWarning }}
              </p>
              <p v-if="err('slug')" class="text-xs text-red-500 font-medium">{{ err('slug') }}</p>
            </div>
          </div>

          <div class="space-y-1.5">
            <Label for="role-categories-select" class="text-xs font-medium">
              Kategori Sosok <span class="text-red-500">*</span>
              <span class="text-[11px] font-normal text-muted-foreground ml-1">(Pilih 1 Primary Category wajib + maksimal 1 Secondary Tag opsional)</span>
            </Label>
            <MultiSelect
              id="role-categories-select"
              v-model="roleCategoriesModel"
              :options="kategoriSosokOptions"
              :max-selected="2"
              :selection-role-labels="['Primary Category', 'Secondary Tag']"
              placeholder="Pilih kategori sosok (maks. 2)..."
            />
            <p class="text-[11px] text-muted-foreground">
              Catatan: Pilihan pertama menjadi <strong>Primary Category</strong> (label utama pada kartu tokoh) dan pilihan kedua menjadi <strong>Secondary Tag</strong> (opsional, maksimal 1).
            </p>
            <p v-if="err('role_categories') || err('role_category')" class="text-xs text-red-500 font-medium">
              {{ err('role_categories') || err('role_category') }}
            </p>
          </div>

          <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div class="space-y-1.5">
              <Label for="position" class="text-xs font-medium">Jabatan / Posisi Formal <span class="text-red-500">*</span></Label>
              <Input
                id="position"
                v-model="form.position"
                placeholder="e.g. Ketua Komisi III DPR RI"
                class="h-9 text-xs"
              />
              <p v-if="err('position')" class="text-xs text-red-500 font-medium">{{ err('position') }}</p>
            </div>

            <StatusSelectWithBadge
              id="status-tokoh"
              v-model="form.status"
              label="Status Publikasi"
              :required="true"
            />
          </div>

          <div class="space-y-1.5">
            <Label class="text-xs font-medium">URL Foto Profil <span class="text-red-500">*</span></Label>
            <ImageUploadTab
              v-model="form.photo_url"
              aspect-class="aspect-square"
              placeholder="https://..."
              preview-label="Pratinjau Foto Profil"
              hint="Rekomendasi rasio 1:1 (contoh 600×600 px), format JPG, PNG, atau WebP (maks. 3 MB). Wajib diisi."
            />
            <p v-if="err('photo_url')" class="text-xs text-red-500 font-medium">{{ err('photo_url') }}</p>
          </div>

          <div v-if="form.photo_url" class="space-y-1.5">
            <Label for="photo_alt" class="text-xs font-medium">Alt Text Foto <span class="text-red-500">*</span></Label>
            <Input
              id="photo_alt"
              v-model="form.photo_alt"
              placeholder="Foto profil tokoh saat memimpin rapat kerja"
              class="h-9 text-xs"
            />
            <p v-if="err('photo_alt')" class="text-xs text-red-500 font-medium">{{ err('photo_alt') }}</p>
          </div>

          <!-- Highlight Checkboxes -->
          <div class="pt-2 grid grid-cols-1 sm:grid-cols-2 gap-3">
            <label class="flex items-start gap-2.5 p-3 rounded-lg border border-border bg-card cursor-pointer hover:border-red-500/50 transition">
              <input
                type="checkbox"
                v-model="form.is_featured"
                class="mt-0.5 rounded border-input text-red-600 focus:ring-red-500 h-4 w-4"
              />
              <div>
                <div class="text-xs font-semibold text-foreground">Sosok Pekan Ini (Beranda)</div>
                <div class="text-[11px] text-muted-foreground mt-0.5">Tampilkan sebagai 1 sosok utama di section "Pekan Ini" halaman depan Beranda (otomatis menggantikan sosok pekan sebelumnya).</div>
              </div>
            </label>

            <div class="space-y-1">
              <label class="flex items-start gap-2.5 p-3 rounded-lg border border-border bg-card cursor-pointer hover:border-red-500/50 transition">
                <input
                  type="checkbox"
                  v-model="form.show_in_politik"
                  class="mt-0.5 rounded border-input text-red-600 focus:ring-red-500 h-4 w-4"
                />
                <div>
                  <div class="text-xs font-semibold text-foreground">Tampilkan di Widget Politik (/politik)</div>
                  <div class="text-[11px] text-muted-foreground mt-0.5">Tampilkan kartu profil sosok ini pada section "Profil Tokoh Politik" di halaman publik /politik (maksimal 4 sosok aktif).</div>
                </div>
              </label>
              <p v-if="err('show_in_politik')" class="text-xs text-red-500 font-medium px-1">{{ err('show_in_politik') }}</p>
            </div>
          </div>

          <!-- Profil Singkat (Ringkasan) -->
          <div class="space-y-1.5 pt-1">
            <Label for="summary_analysis" class="text-xs font-medium">Profil Singkat (Ringkasan 1 Kalimat)</Label>
            <textarea
              id="summary_analysis"
              v-model="form.summary_analysis"
              rows="2"
              placeholder="e.g. Tokoh kunci dalam percepatan pembahasan revisi perundang-undangan strategis dan penegakan hukum nasional."
              class="w-full rounded-md border border-input bg-background p-2.5 text-xs text-foreground focus:outline-none focus:ring-1 focus:ring-ring"
            />
            <p class="text-[11px] text-muted-foreground">Ditampilkan sebagai catatan profil singkat pada card profil direktori dan box analisis header sosok.</p>
            <p v-if="err('summary_analysis')" class="text-xs text-red-500 font-medium">{{ err('summary_analysis') }}</p>
          </div>

          <!-- Isu / Tag Isu Terkait -->
          <div class="space-y-1.5 pt-1">
            <Label for="issues-select" class="text-xs font-medium">Isu & Sektor Terkait</Label>
            <MultiSelect
              id="issues-select"
              v-model="issuesModel"
              :options="issueOptions"
              placeholder="Pilih isu & sektor terkait..."
            />
            <p class="text-[11px] text-muted-foreground">Pilih isu kebijakan yang diasosiasikan dengan sosok untuk filter dan rekomendasi.</p>
          </div>
        </CardContent>
      </Card>

      <!-- 2. Tab 1 — Profil & Rekam Jejak -->
      <Card class="border border-border/80 shadow-xs">
        <CardHeader class="pb-3">
          <CardTitle class="text-base font-semibold">Tab 1 — Profil & Rekam Jejak</CardTitle>
          <CardDescription class="text-xs">Biografi perjalanan kepemimpinan, linimasa jabatan, dan latar belakang pendidikan formal.</CardDescription>
        </CardHeader>
        <CardContent class="space-y-5">
          <!-- Biografi & Perjalanan Karier -->
          <div class="space-y-1.5">
            <Label for="bio" class="text-xs font-medium">Biografi & Perjalanan Karier</Label>
            <textarea
              id="bio"
              v-model="form.bio"
              rows="4"
              placeholder="Uraikan latar belakang tokoh, perjalanan kepemimpinan, dan fokus kebijakan..."
              class="w-full rounded-md border border-input bg-background p-2.5 text-xs text-foreground focus:outline-none focus:ring-1 focus:ring-ring"
            />
            <p v-if="err('bio')" class="text-xs text-red-500 font-medium">{{ err('bio') }}</p>
          </div>

          <!-- Linimasa Jabatan & Peran -->
          <RepeatableRows
            v-model="form.career_timeline"
            :fields="careerFields"
            legend="Linimasa Jabatan & Peran"
            description="Kronologi perjalanan jabatan dan peran publik tokoh dari masa ke masa."
            addLabel="Tambah Linimasa"
          />

          <!-- Latar Belakang Pendidikan -->
          <RepeatableRows
            v-model="form.education"
            :fields="educationFields"
            legend="Latar Belakang Pendidikan"
            description="Jenjang pendidikan formal dan universitas tempat belajar."
            addLabel="Tambah Pendidikan"
          />
        </CardContent>
      </Card>

      <!-- 3. Tab 2 — Analisis ISF (Policy Matrix) -->
      <Card class="border border-border/80 shadow-xs">
        <CardHeader class="pb-3">
          <CardTitle class="text-base font-semibold">Tab 2 — Analisis ISF (Policy Matrix)</CardTitle>
          <CardDescription class="text-xs">Jejak regulasi kebijakan publik dan pemetaan tahapan perundang-undangan (Policy Matrix).</CardDescription>
        </CardHeader>
        <CardContent class="space-y-4">
          <!-- Jejak Kebijakan Publik (Policy Matrix) -->
          <div class="space-y-4">
            <!-- Matrix Columns -->
            <StringListEditor
              :modelValue="form.matrix_columns"
              @update:modelValue="onMatrixColumnsChange"
              label="Kolom Tahapan Regulasi"
              description="Daftar kolom tahapan regulasi, e.g. Inisiasi, Pembahasan, Implementasi."
              placeholder="Tambah nama kolom tahapan..."
              addLabel="Tambah Kolom"
            />

            <!-- Matrix Rows -->
            <div class="space-y-3 pt-2">
              <div class="flex items-center justify-between">
                <Label class="text-xs font-semibold text-foreground">Daftar Regulasi & Kebijakan</Label>
                <Button
                  type="button"
                  size="sm"
                  variant="outline"
                  @click="addMatrixRow"
                  class="border-dashed border-red-500/50 text-red-600 dark:text-red-400 text-xs"
                >
                  <IconComponent name="Plus" :size="14" class="mr-1" />
                  Tambah Regulasi
                </Button>
              </div>

              <div v-if="form.matrix_rows.length === 0" class="text-xs text-muted-foreground py-4 text-center border border-dashed border-border rounded-lg">
                Belum ada baris regulasi. Klik "Tambah Regulasi" di atas.
              </div>

              <div
                v-for="(row, rIdx) in form.matrix_rows"
                :key="rIdx"
                class="border border-border bg-card/60 rounded-lg p-3 space-y-3"
              >
                <div class="flex items-center justify-between">
                  <span class="text-xs font-semibold text-foreground">#{{ rIdx + 1 }}</span>
                  <button
                    type="button"
                    @click="removeMatrixRow(rIdx)"
                    class="p-1 rounded text-red-500 hover:bg-red-500/10 text-xs"
                  >
                    <IconComponent name="Trash" :size="14" />
                  </button>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                  <div class="space-y-1">
                    <Label class="text-[11px] text-muted-foreground">Nama Regulasi / Kebijakan</Label>
                    <Input v-model="row.kebijakan" placeholder="e.g. RUU Perampasan Aset Tindak Pidana" class="h-8 text-xs" />
                  </div>
                  <div class="space-y-1">
                    <Label class="text-[11px] text-muted-foreground">Keterangan Tahap Pembahasan</Label>
                    <Input v-model="row.tahap" placeholder="e.g. Pembahasan Tingkat I" class="h-8 text-xs" />
                  </div>
                </div>

                <!-- Involvement checkboxes per column -->
                <div class="space-y-1 pt-1">
                  <div class="text-[11px] text-muted-foreground font-medium">Keterlibatan di Kolom Tahapan:</div>
                  <div class="flex flex-wrap gap-4 pt-1">
                    <label
                      v-for="(col, cIdx) in form.matrix_columns"
                      :key="cIdx"
                      class="flex items-center gap-1.5 cursor-pointer text-xs"
                    >
                      <input
                        type="checkbox"
                        v-model="row.involvement[cIdx]"
                        class="rounded border-input text-red-600 focus:ring-red-500 h-3.5 w-3.5"
                      />
                      <span class="text-foreground text-xs">{{ col }}</span>
                    </label>
                  </div>
                </div>
              </div>
            </div>
          </div>
        </CardContent>
      </Card>

      <!-- 4. Tab 3 — Berita & Aktivitas -->
      <Card class="border border-border/80 shadow-xs">
        <CardHeader class="pb-3">
          <CardTitle class="text-base font-semibold">Tab 3 — Berita & Aktivitas</CardTitle>
          <CardDescription class="text-xs">
            Feed berita dan liputan media terkait: kurasi artikel analisis yang disematkan langsung pada profil sosok ini.
          </CardDescription>
        </CardHeader>
        <CardContent class="space-y-4">
          <div class="space-y-1.5">
            <Label class="text-xs font-medium">Pilih Artikel Terkait (Berita & Aktivitas)</Label>
            <ArticleMultiSelect
              v-model="form.related_articles"
              placeholder="Cari judul artikel atau tag terbit untuk ditautkan ke sosok ini..."
            />
            <p class="text-[11px] text-muted-foreground">
              Centang artikel yang relevan (default memuat 10 artikel per halaman, gulir ke bawah untuk memuat artikel lainnya).
            </p>
          </div>
        </CardContent>
      </Card>
    </form>
  </div>
</template>
