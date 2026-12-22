<script setup>
import { ref, onMounted, computed } from 'vue'
import { Head, router } from '@inertiajs/vue3'
import CmsLayout from '@/Layouts/CmsLayout.vue'
import { cmsResources, errorMessage } from '@/api/services/isfCmsService'
import { alertSuccess, alertError, confirmTaxonomyEdit } from '@/Composables/useAlert'
import { useSlugCheck } from '@/Composables/useSlugCheck'
import { generateSlug } from '@/Utils/slugify'
import LoadingIndicator from '@/Pages/Cms/components/shared/LoadingIndicator.vue'
import ErrorMessage from '@/Pages/Cms/components/shared/ErrorMessage.vue'
import CmsFormHeader from '@/Pages/Cms/components/shared/CmsFormHeader.vue'
import {
  Input,
  Label,
  Card,
  CardHeader,
  CardTitle,
  CardDescription,
  CardContent,
} from '@/Components/UI'

defineOptions({ layout: CmsLayout })

const props = defineProps({
  id: { type: Number, default: null },
})

const isEdit = computed(() => Boolean(props.id))

const form = ref({
  nama: '',
  slug: '',
  deskripsi: '',
})

const loading = ref(false)
const saving = ref(false)
const loadError = ref('')
const errors = ref({})
const usageInfo = ref(null)
const initialSlug = ref('')

const { slugWarning } = useSlugCheck({
  module: 'kebijakan-sosok',
  slugGetter: () => form.value.slug,
  excludeIdGetter: () => props.id,
})

function autoSlug(e) {
  const source = e?.target?.value ?? form.value.nama
  form.value.slug = generateSlug(source)
}

async function loadData() {
  if (!isEdit.value) return
  loading.value = true
  loadError.value = ''
  try {
    const data = await cmsResources.kebijakanSosok.get(props.id)
    form.value = {
      nama: data.nama || '',
      slug: data.slug || '',
      deskripsi: data.deskripsi || '',
    }
    initialSlug.value = data.slug || ''
    try {
      usageInfo.value = await cmsResources.kebijakanSosok.usage(props.id)
    } catch {}
  } catch (err) {
    loadError.value = errorMessage(err, 'Gagal memuat data kebijakan & regulasi.')
  } finally {
    loading.value = false
  }
}

async function handleSubmit() {
  if (!form.value.slug && form.value.nama) {
    form.value.slug = generateSlug(form.value.nama)
  }

  if (
    isEdit.value &&
    usageInfo.value &&
    (usageInfo.value.total || 0) > 0 &&
    initialSlug.value &&
    form.value.slug !== initialSlug.value
  ) {
    const ok = await confirmTaxonomyEdit({
      entityLabel: 'Kebijakan & Regulasi',
      name: form.value.nama,
      usage: usageInfo.value,
    })
    if (!ok) return
  }

  saving.value = true
  errors.value = {}

  try {
    if (isEdit.value) {
      await cmsResources.kebijakanSosok.update(props.id, form.value)
      alertSuccess('Kebijakan & regulasi berhasil diperbarui.')
    } else {
      await cmsResources.kebijakanSosok.create(form.value)
      alertSuccess('Kebijakan & regulasi baru berhasil ditambahkan.')
    }
    router.visit('/cms/kebijakan-sosok')
  } catch (err) {
    if (err?.response?.status === 422 && err.response.data?.errors) {
      errors.value = err.response.data.errors
    } else {
      alertError(errorMessage(err, 'Gagal menyimpan kebijakan & regulasi.'))
    }
  } finally {
    saving.value = false
  }
}

onMounted(loadData)
</script>

<template>
  <Head :title="(isEdit ? 'Edit Kebijakan & Regulasi' : 'Tambah Kebijakan & Regulasi') + ' — Indonesia Strategy Forum'" />

  <div class="p-4 sm:p-6 space-y-6 w-full">
    <CmsFormHeader
      back-href="/cms/kebijakan-sosok"
      :title="isEdit ? 'Edit Kebijakan & Regulasi' : 'Tambah Kebijakan & Regulasi'"
      :subtitle="isEdit ? `Mengubah kebijakan #${props.id}` : 'Tambahkan daftar kebijakan / RUU / regulasi untuk dropdown Tab 2 Analisis ISF di Direktori Sosok.'"
      :save-label="isEdit ? 'Simpan Perubahan' : 'Simpan Kebijakan'"
      :saving="saving"
      @save="handleSubmit"
    />

    <LoadingIndicator v-if="loading" text="Memuat data kebijakan & regulasi..." />
    <ErrorMessage v-else-if="loadError" :message="loadError" @retry="loadData" />

    <form v-else class="space-y-6" @submit.prevent="handleSubmit">
      <div
        v-if="isEdit && usageInfo && (usageInfo.total || 0) > 0"
        class="rounded-xl border border-amber-500/40 bg-amber-500/10 p-4 text-xs text-amber-800 dark:text-amber-300"
      >
        <p class="font-semibold">
          Peringatan Relasi Profil Sosok <strong>({{ usageInfo.total }} profil terhubung)</strong>
        </p>
        <p class="mt-1 opacity-90">
          Perubahan pada data kebijakan ini akan langsung tercermin pada seluruh profil sosok terkait.
        </p>
      </div>

      <Card class="border border-border shadow-xs">
        <CardHeader class="pb-3 border-b border-border/50">
          <CardTitle class="text-base font-semibold">Informasi Kebijakan &amp; Regulasi</CardTitle>
          <CardDescription class="text-xs">
            Ditampilkan sebagai pilihan pada dropdown Analisis ISF (tidak ada batas maksimal pilihan).
          </CardDescription>
        </CardHeader>
        <CardContent class="pt-5 space-y-4">
          <div class="space-y-1.5">
            <Label for="nama" class="text-xs font-medium">Nama Kebijakan / Regulasi <span class="text-red-500">*</span></Label>
            <Input
              id="nama"
              v-model="form.nama"
              type="text"
              placeholder="e.g. RUU Perampasan Aset Tindak Pidana"
              class="h-9 text-xs"
              required
              @input="autoSlug"
            />
            <p v-if="errors.nama" class="text-xs text-red-500 font-medium">{{ errors.nama[0] }}</p>
          </div>

          <div class="space-y-1.5">
            <Label for="slug" class="text-xs font-medium">Slug Identifier <span class="text-red-500">*</span></Label>
            <Input
              id="slug"
              v-model="form.slug"
              type="text"
              disabled
              placeholder="Otomatis dibuat dari nama kebijakan..."
              class="h-9 text-xs font-mono bg-muted/50 text-muted-foreground"
            />
            <p v-if="slugWarning" class="text-xs text-amber-600 dark:text-amber-400 font-medium mt-1">
              ⚠ {{ slugWarning }}
            </p>
            <p v-if="errors.slug" class="text-xs text-red-500 font-medium">{{ errors.slug[0] }}</p>
          </div>

          <div class="space-y-1.5">
            <Label for="deskripsi" class="text-xs font-medium">Ringkasan / Keterangan</Label>
            <textarea
              id="deskripsi"
              v-model="form.deskripsi"
              rows="3"
              placeholder="Tuliskan keterangan cakupan kebijakan atau nomor regulasi..."
              class="w-full rounded-md border border-input bg-background px-3 py-2 text-xs ring-offset-background placeholder:text-muted-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
            ></textarea>
            <p v-if="errors.deskripsi" class="text-xs text-red-500 font-medium">{{ errors.deskripsi[0] }}</p>
          </div>
        </CardContent>
      </Card>
    </form>
  </div>
</template>
