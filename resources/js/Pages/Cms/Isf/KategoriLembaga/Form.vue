<script setup>
import { ref, onMounted, computed } from 'vue'
import { Head, Link, router } from '@inertiajs/vue3'
import CmsLayout from '@/Layouts/CmsLayout.vue'
import { cmsResources, errorMessage } from '@/api/services/isfCmsService'
import { alertSuccess, alertError, confirmTaxonomyEdit } from '@/Composables/useAlert'
import { useSlugCheck } from '@/Composables/useSlugCheck'
import { generateSlug } from '@/Utils/slugify'
import LoadingIndicator from '@/Pages/Cms/components/shared/LoadingIndicator.vue'
import ErrorMessage from '@/Pages/Cms/components/shared/ErrorMessage.vue'
import CmsFormHeader from '@/Pages/Cms/components/shared/CmsFormHeader.vue'
import StatusSelectWithBadge from '@/Components/Cms/StatusSelectWithBadge.vue'
import {
  Button,
  Input,
  Label,
  Card,
  CardHeader,
  CardTitle,
  CardDescription,
  CardContent,
} from '@/Components/UI'
import IconComponent from '@/Components/IconComponent/IconComponent.vue'

defineOptions({ layout: CmsLayout })

const props = defineProps({
  id: {
    type: Number,
    default: null,
  },
})

const isEdit = computed(() => Boolean(props.id))

const form = ref({
  nama: '',
  slug: '',
  deskripsi: '',
  urutan: 0,
  status: 'terbit',
})

const loading = ref(false)
const saving = ref(false)
const loadError = ref('')
const errors = ref({})
const usageInfo = ref(null)
const initialSlug = ref('')

const { slugWarning } = useSlugCheck({
  module: 'kategori-sosok',
  slugGetter: () => form.value.slug,
  excludeIdGetter: () => props.id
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
    const data = await cmsResources.kategoriSosok.get(props.id)
    form.value = {
      nama: data.nama || '',
      slug: data.slug || '',
      deskripsi: data.deskripsi || '',
      urutan: Number(data.urutan) || 0,
      status: data.status || 'terbit',
    }
    initialSlug.value = data.slug || ''
    try {
      usageInfo.value = await cmsResources.kategoriSosok.usage(props.id)
    } catch {}
  } catch (err) {
    loadError.value = errorMessage(err, 'Gagal memuat data kategori sosok.')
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
      entityLabel: 'Kategori Sosok',
      name: form.value.nama,
      usage: usageInfo.value,
    })
    if (!ok) return
  }

  saving.value = true
  errors.value = {}

  const payload = {
    ...form.value,
    urutan: Number(form.value.urutan) || 0,
  }

  try {
    if (isEdit.value) {
      await cmsResources.kategoriSosok.update(props.id, payload)
      alertSuccess('Kategori sosok berhasil diperbarui.')
    } else {
      await cmsResources.kategoriSosok.create(payload)
      alertSuccess('Kategori sosok baru berhasil ditambahkan.')
    }
    router.visit('/cms/kategori-sosok')
  } catch (err) {
    if (err?.response?.status === 422 && err.response.data?.errors) {
      errors.value = err.response.data.errors
    } else {
      alertError(errorMessage(err, 'Gagal menyimpan kategori sosok.'))
    }
  } finally {
    saving.value = false
  }
}

onMounted(() => {
  loadData()
})
</script>

<template>
  <Head :title="(isEdit ? 'Edit Kategori Sosok' : 'Tambah Kategori Sosok') + ' — Indonesia Strategy Forum'" />

  <div class="p-4 sm:p-6 space-y-6 w-full">
    <CmsFormHeader
      back-href="/cms/kategori-sosok"
      :title="isEdit ? 'Edit Kategori Sosok' : 'Tambah Kategori Sosok'"
      :subtitle="isEdit ? `Mengubah kategori sosok #${props.id}` : 'Tambahkan kategori sosok baru untuk klasifikasi dan filter figur sosok.'"
      :save-label="isEdit ? 'Simpan Perubahan' : 'Simpan Kategori'"
      :saving="saving"
      @save="handleSubmit"
    />

    <LoadingIndicator v-if="loading" text="Memuat data kategori sosok..." />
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
          Jika Anda mengubah nama/slug kategori sosok ini, seluruh profil sosok yang terhubung akan otomatis diperbarui mengikuti kategori sosok yang baru.
        </p>
      </div>
      <Card class="border border-border shadow-xs">
        <CardHeader class="pb-3 border-b border-border/50">
          <CardTitle class="text-base font-semibold">Informasi Kategori Sosok</CardTitle>
          <CardDescription class="text-xs">
            Data klasifikasi kategori sosok yang digunakan sebagai pilihan pada formulir sosok dan filter publik.
          </CardDescription>
        </CardHeader>
        <CardContent class="pt-5 space-y-4">
          <!-- Nama Kategori -->
          <div class="space-y-1.5">
            <Label for="nama" class="text-xs font-medium">Nama Kategori Sosok <span class="text-red-500">*</span></Label>
            <Input
              id="nama"
              v-model="form.nama"
              type="text"
              placeholder="e.g. Eksekutif & Birokrat, Legislatif & Politisi"
              class="h-9 text-xs"
              required
              @input="autoSlug"
            />
            <p v-if="errors.nama" class="text-xs text-red-500 font-medium">{{ errors.nama[0] }}</p>
          </div>

          <!-- Slug -->
          <div class="space-y-1.5">
            <Label for="slug" class="text-xs font-medium">Slug Identifier <span class="text-red-500">*</span></Label>
            <Input
              id="slug"
              v-model="form.slug"
              type="text"
              disabled
              placeholder="Otomatis dibuat dari nama kategori..."
              class="h-9 text-xs font-mono bg-muted/50 text-muted-foreground"
            />
            <p class="text-[11px] text-muted-foreground">
              Slug unik otomatis dibuat dari nama kategori (contoh: eksekutif-birokrat, legislatif-politisi).
            </p>
            <p v-if="slugWarning" class="text-xs text-amber-600 dark:text-amber-400 font-medium mt-1">
              ⚠ {{ slugWarning }}
            </p>
            <p v-if="errors.slug" class="text-xs text-red-500 font-medium">{{ errors.slug[0] }}</p>
          </div>

          <!-- Deskripsi -->
          <div class="space-y-1.5">
            <Label for="deskripsi" class="text-xs font-medium">Deskripsi Cakupan Kategori</Label>
            <textarea
              id="deskripsi"
              v-model="form.deskripsi"
              rows="3"
              placeholder="Tuliskan keterangan cakupan atau institusi terkait..."
              class="w-full rounded-md border border-input bg-background px-3 py-2 text-xs ring-offset-background placeholder:text-muted-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
            ></textarea>
            <p v-if="errors.deskripsi" class="text-xs text-red-500 font-medium">{{ errors.deskripsi[0] }}</p>
          </div>

          <!-- Grid: Urutan & Status -->
          <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 pt-2">
            <!-- Urutan -->
            <div class="space-y-1.5">
              <Label for="urutan" class="text-xs font-medium">Urutan Tampil</Label>
              <Input
                id="urutan"
                v-model="form.urutan"
                type="number"
                min="0"
                class="h-9 text-xs font-mono"
              />
              <p class="text-[11px] text-muted-foreground">Angka lebih kecil tampil lebih awal pada daftar.</p>
              <p v-if="errors.urutan" class="text-xs text-red-500 font-medium">{{ errors.urutan[0] }}</p>
            </div>

            <!-- Status Publikasi -->
            <div class="space-y-1.5">
              <Label for="status" class="text-xs font-medium">Status Publikasi <span class="text-red-500">*</span></Label>
              <StatusSelectWithBadge
                id="status"
                v-model="form.status"
              />
              <p v-if="errors.status" class="text-xs text-red-500 font-medium">{{ errors.status[0] }}</p>
            </div>
          </div>
        </CardContent>
      </Card>
    </form>
  </div>
</template>

