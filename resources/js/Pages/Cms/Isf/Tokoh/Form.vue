<script setup>
import { computed, ref, onMounted, watch } from 'vue'
import { Head } from '@inertiajs/vue3'
import CmsLayout from '@/Layouts/CmsLayout.vue'
import { useCmsForm } from '@/Composables/useCmsForm'
import { useSlugCheck } from '@/Composables/useSlugCheck'
import { cmsResources } from '@/api/services/isfCmsService'
import { generateSlug, generateTokohSlug } from '@/Utils/slugify'
import LoadingIndicator from '@/Pages/Cms/components/shared/LoadingIndicator.vue'
import ErrorMessage from '@/Pages/Cms/components/shared/ErrorMessage.vue'
import CmsFormHeader from '@/Pages/Cms/components/shared/CmsFormHeader.vue'
import StatusSelectWithBadge from '@/Components/Cms/StatusSelectWithBadge.vue'
import ImageUploadTab from '@/Components/Cms/ImageUploadTab.vue'
import ArticleMultiSelect from '@/Components/Cms/ArticleMultiSelect.vue'
import RepeatableRows from '@/Pages/Cms/components/shared/RepeatableRows.vue'
import {
  Input,
  Label,
  Card,
  CardHeader,
  CardTitle,
  CardDescription,
  CardContent,
  MultiSelect
} from '@/Components/UI'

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
const isuSosokMasterOptions = ref([])
const kebijakanSosokMasterOptions = ref([])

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

async function loadIsuSosokOptions() {
  try {
    if (!cmsResources.isuSosok?.options) return
    const res = await cmsResources.isuSosok.options({ per_page: 200 })
    const data = Array.isArray(res) ? res : (res?.data || [])
    if (data.length > 0) {
      isuSosokMasterOptions.value = data.map((item) => ({ value: item.slug, label: item.nama }))
    }
  } catch (e) {}
}

async function loadKebijakanSosokOptions() {
  try {
    if (!cmsResources.kebijakanSosok?.options) return
    const res = await cmsResources.kebijakanSosok.options({ per_page: 200 })
    const data = Array.isArray(res) ? res : (res?.data || [])
    if (data.length > 0) {
      kebijakanSosokMasterOptions.value = data.map((item) => ({ value: item.id, label: item.nama }))
    }
  } catch (e) {}
}

const careerFields = [
  {
    key: 'year',
    label: 'Periode (Tanggal / Bulan / Tahun)',
    type: 'year-range',
    componentProps: { allowMonthDay: true },
    required: true,
    placeholder: 'Contoh: Februari 2023 - Sekarang...'
  },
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
    issues: [],
    policy_ids: [],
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
    photo_focal: { x: 50, y: 18 },
    stats: [],
    skor_value: 82,
    skor_period: 'Pekan 41 / 2026',
    skor_explanation: '',
    matrix_columns: [],
    matrix_rows: [],
    related_articles: [],
    calendar_year: 2026,
    calendar_month: 11,
    calendar_events: [],
    teaser: '',
    is_featured: false,
    show_in_politik: false,
    status: 'draf',
    catatan_validasi: ''
  }
})

const slugManuallyEdited = ref(false)

const { slugWarning } = useSlugCheck({
  module: 'tokoh',
  slugGetter: () => form.slug,
  excludeIdGetter: () => props.id
})

onMounted(() => {
  loadKategoriSosokOptions()
  loadIsuSosokOptions()
  loadKebijakanSosokOptions()
  if (props.id) {
    load()
  }
})

function onNameInput(e) {
  const val = e?.target?.value ?? form.name
  if (slugManuallyEdited.value) return
  form.slug = generateTokohSlug(val)
}

function onSlugInput(e) {
  const raw = String(e?.target?.value ?? form.slug ?? '')
  const sanitized = raw
    .toLowerCase()
    .replace(/\s+/g, '-')
    .replace(/[^a-z0-9-]/g, '')
    .replace(/-+/g, '-')
  form.slug = sanitized
  slugManuallyEdited.value = sanitized.trim() !== ''
}

async function handleSave() {
  if (!form.slug && form.name) {
    form.slug = generateTokohSlug(form.name)
  } else if (form.slug) {
    form.slug = generateSlug(form.slug)
  }
  const cleaned = Array.isArray(form.role_categories)
    ? Array.from(new Set(form.role_categories.filter(Boolean))).slice(0, 2)
    : []
  form.role_categories = cleaned
  form.role_category = cleaned[0] || form.role_category || ''
  form.issues = Array.isArray(form.issues)
    ? Array.from(new Set(form.issues.filter(Boolean))).slice(0, 3)
    : []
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
      slugManuallyEdited.value = false
      const list = Array.isArray(form.role_categories) ? form.role_categories.filter(Boolean) : []
      const primary = form.role_category || list[0] || 'legislatif-politisi'
      const ordered = primary ? [primary, ...list.filter((c) => c !== primary)] : list
      const normalized = Array.from(new Set(ordered)).slice(0, 2)
      form.role_category = normalized[0] || 'legislatif-politisi'
      form.role_categories = normalized.length > 0 ? normalized : ['legislatif-politisi']
      if (Array.isArray(form.issues)) {
        form.issues = Array.from(new Set(form.issues.filter(Boolean))).slice(0, 3)
      }
      if (!Array.isArray(form.policy_ids)) {
        form.policy_ids = []
      }
    }
  }
)

const issueOptions = computed(() => {
  const base = [...isuSosokMasterOptions.value]
  const current = Array.isArray(form.issues) ? form.issues : []
  for (const val of current) {
    if (val && !base.some((o) => o.value === val)) {
      base.push({ value: val, label: String(val).replace(/-/g, ' ') })
    }
  }
  return base
})

const issuesModel = computed({
  get: () => (Array.isArray(form.issues) ? form.issues.slice(0, 3) : []),
  set: (vals) => {
    const cleaned = Array.isArray(vals) ? Array.from(new Set(vals.filter(Boolean))).slice(0, 3) : []
    form.issues = cleaned
  }
})

const policyOptions = computed(() => {
  const base = [...kebijakanSosokMasterOptions.value]
  const loaded = Array.isArray(form.policies) ? form.policies : []
  for (const pol of loaded) {
    if (pol?.id && !base.some((o) => Number(o.value) === Number(pol.id))) {
      base.push({ value: pol.id, label: pol.nama || `Kebijakan #${pol.id}` })
    }
  }
  return base
})

const policiesModel = computed({
  get: () => (Array.isArray(form.policy_ids) ? form.policy_ids : []),
  set: (vals) => {
    form.policy_ids = Array.isArray(vals)
      ? Array.from(new Set(vals.map((v) => Number(v)).filter((v) => Number.isFinite(v) && v > 0)))
      : []
  }
})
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
          <CardDescription class="text-xs">Nama lengkap, kategori sosok (1 utama + maks. 1 tambahan), jabatan formal, foto profil 4:5, dan status publikasi.</CardDescription>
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
                @input="onSlugInput"
                placeholder="Dibuat otomatis dari nama atau ketik slug..."
                class="h-9 font-mono text-xs bg-background text-foreground"
              />
              <p class="text-[11px] text-muted-foreground">
                Otomatis terisi dari nama, dapat diedit sesuai kebutuhan URL: <code>/sosok/{{ form.slug || 'nama-tokoh' }}</code>
              </p>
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
            <Label class="text-xs font-medium">Foto Profil 4:5 <span class="text-[11px] font-normal text-muted-foreground">(Opsional saat draf; unggah &amp; crop 4:5 sebelum terbit)</span></Label>
            <ImageUploadTab
              v-model="form.photo_url"
              v-model:focal-point="form.photo_focal"
              :enable-crop="true"
              :crop-aspect-width="4"
              :crop-aspect-height="5"
              :crop-min-width="800"
              :crop-min-height="1000"
              aspect-class="aspect-[4/5] max-w-[260px]"
              placeholder="https://..."
              preview-label="Pratinjau Foto Profil (4:5)"
              hint="Cropper interaktif rasio terkunci 4:5 (output min. 800×1000 px, WebP/JPG), dilengkapi zoom/pan manual dan pengaturan focal point agar bagian kepala tidak terpotong."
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
                <div class="text-[11px] text-muted-foreground mt-0.5">Tampilkan pada section "Pekan Ini" halaman depan Beranda (maksimal 2 sosok aktif).</div>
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

          <!-- Isu / Tag Isu Terkait (Relasi Master Isu & Sektor Terkait, maks. 3) -->
          <div class="space-y-1.5 pt-1">
            <Label for="issues-select" class="text-xs font-medium">
              Isu &amp; Sektor Terkait
              <span class="text-[11px] font-normal text-muted-foreground ml-1">(Maksimal pilih 3)</span>
            </Label>
            <MultiSelect
              id="issues-select"
              v-model="issuesModel"
              :options="issueOptions"
              :max-selected="3"
              :searchable="true"
              search-placeholder="Cari isu & sektor..."
              placeholder="Pilih isu & sektor terkait (maks. 3)..."
            />
            <p class="text-[11px] text-muted-foreground">
              Data diambil dari modul master <strong>Isu &amp; Sektor Terkait</strong> (maksimal 3 pilihan per sosok).
            </p>
            <p v-if="err('issues')" class="text-xs text-red-500 font-medium">{{ err('issues') }}</p>
          </div>

          <!-- Catatan Validasi Internal (Brief CSV Kolom 12) -->
          <div class="space-y-1.5 pt-1">
            <Label for="catatan_validasi" class="text-xs font-medium">Catatan Validasi (Internal Redaksi)</Label>
            <textarea
              id="catatan_validasi"
              v-model="form.catatan_validasi"
              rows="2"
              placeholder="Catatan verifikasi sumber data atau kelengkapan jabatan sebelum dipublikasikan..."
              class="w-full rounded-md border border-input bg-background p-2.5 text-xs text-foreground focus:outline-none focus:ring-1 focus:ring-ring"
            />
            <p v-if="err('catatan_validasi')" class="text-xs text-red-500 font-medium">{{ err('catatan_validasi') }}</p>
          </div>
        </CardContent>
      </Card>

      <!-- 2. Tab 1 — Profil & Rekam Jejak -->
      <Card class="border border-border/80 shadow-xs">
        <CardHeader class="pb-3">
          <CardTitle class="text-base font-semibold">Tab 1 — Profil & Rekam Jejak</CardTitle>
          <CardDescription class="text-xs">Biografi perjalanan kepemimpinan, linimasa jabatan (mendukung tanggal/bulan/tahun opsional), dan latar belakang pendidikan formal.</CardDescription>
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
            description="Kronologi perjalanan jabatan dan peran publik tokoh. Bulan dan tanggal bersifat opsional (mis. Februari 2023 - Sekarang)."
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

      <!-- 3. Tab 2 — Analisis ISF (Kebijakan & Regulasi Terkait) -->
      <Card class="border border-border/80 shadow-xs">
        <CardHeader class="pb-3">
          <CardTitle class="text-base font-semibold">Tab 2 — Analisis ISF (Kebijakan &amp; Regulasi)</CardTitle>
          <CardDescription class="text-xs">Pilih kebijakan, RUU, atau regulasi terkait dari master modul Kebijakan &amp; Regulasi (tanpa batas maksimal pilihan).</CardDescription>
        </CardHeader>
        <CardContent class="space-y-4">
          <div class="space-y-1.5">
            <Label for="policies-select" class="text-xs font-medium">
              Daftar Kebijakan &amp; Regulasi Terkait
            </Label>
            <MultiSelect
              id="policies-select"
              v-model="policiesModel"
              :options="policyOptions"
              :searchable="true"
              search-placeholder="Cari nama kebijakan atau RUU..."
              placeholder="Pilih kebijakan & regulasi terkait..."
            />
            <p class="text-[11px] text-muted-foreground">
              Data diambil dari modul master <strong>Kebijakan &amp; Regulasi</strong> dan dapat dipilih sebanyak yang dibutuhkan untuk ditampilkan pada Tab Analisis ISF publik.
            </p>
            <p v-if="err('policy_ids')" class="text-xs text-red-500 font-medium">{{ err('policy_ids') }}</p>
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
