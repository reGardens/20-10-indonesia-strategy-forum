<script setup>
import { ref, onMounted, computed } from 'vue'
import { Head, Link, router } from '@inertiajs/vue3'
import CmsLayout from '@/Layouts/CmsLayout.vue'
import { cmsResources, errorMessage } from '@/api/services/isfCmsService'
import { alertSuccess, alertError } from '@/Composables/useAlert'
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
  Select,
  SelectTrigger,
  SelectContent,
  SelectItem,
  SelectValue,
  MultiSelect,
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
  istilah: '',
  slug: '',
  abjad: '',
  definisi: '',
  dasar_hukum: '',
  istilah_terkait: [],
  urutan: 0,
  status: 'terbit',
})

const masterIstilahList = ref([])
const loading = ref(false)
const saving = ref(false)
const loadError = ref('')
const errors = ref({})

const relatedTermOptions = computed(() => {
  const seen = new Set()
  const opts = []
  const currentTerm = String(form.value.istilah || '').trim().toLowerCase()

  for (const item of masterIstilahList.value) {
    const label = String(item?.istilah || item?.nama || '').trim()
    if (!label) continue
    const key = label.toLowerCase()
    if (key === currentTerm || seen.has(key)) continue
    seen.add(key)
    opts.push({ value: label, label })
  }

  for (const existing of form.value.istilah_terkait || []) {
    const label = String(existing || '').trim()
    if (!label) continue
    const key = label.toLowerCase()
    if (!seen.has(key)) {
      seen.add(key)
      opts.push({ value: label, label })
    }
  }

  return opts
})

function syncAbjad() {
  if (form.value.istilah && !form.value.abjad) {
    form.value.abjad = form.value.istilah.trim().charAt(0).toUpperCase()
  }
}

function onSelectMasterIstilah(chosen) {
  if (!chosen) return
  form.value.istilah = chosen
  const found = masterIstilahList.value.find((t) => (t.istilah || t.nama) === chosen)
  if (found) {
    form.value.abjad = found.abjad || chosen.charAt(0).toUpperCase()
    if (found.keterangan && !form.value.definisi) {
      form.value.definisi = found.keterangan
    }
  } else {
    syncAbjad()
  }
}

async function loadMasterIstilah() {
  try {
    const res = await cmsResources.istilahHukum.list({ per_page: 200 })
    masterIstilahList.value = Array.isArray(res) ? res : (res?.data || [])
  } catch {}
}

async function loadData() {
  if (!isEdit.value) return
  loading.value = true
  loadError.value = ''
  try {
    const data = await cmsResources.glosariumHukum.get(props.id)
    form.value = {
      istilah: data.istilah || '',
      slug: data.slug || '',
      abjad: data.abjad || '',
      definisi: data.definisi || '',
      dasar_hukum: data.dasar_hukum || '',
      istilah_terkait: Array.isArray(data.istilah_terkait) ? data.istilah_terkait : [],
      urutan: Number(data.urutan) || 0,
      status: data.status || 'terbit',
    }
  } catch (err) {
    loadError.value = errorMessage(err, 'Gagal memuat data istilah glosarium.')
  } finally {
    loading.value = false
  }
}

async function handleSubmit() {
  saving.value = true
  errors.value = {}

  const related = Array.isArray(form.value.istilah_terkait)
    ? form.value.istilah_terkait.map((s) => String(s).trim()).filter(Boolean)
    : []

  const payload = {
    ...form.value,
    abjad: form.value.abjad ? form.value.abjad.toUpperCase().charAt(0) : (form.value.istilah.trim().charAt(0).toUpperCase() || 'A'),
    istilah_terkait: related,
    urutan: Number(form.value.urutan) || 0,
  }

  try {
    if (isEdit.value) {
      await cmsResources.glosariumHukum.update(props.id, payload)
      alertSuccess('Istilah glosarium berhasil diperbarui.')
    } else {
      await cmsResources.glosariumHukum.create(payload)
      alertSuccess('Istilah glosarium baru berhasil ditambahkan.')
    }
    router.visit('/cms/glosarium-hukum')
  } catch (err) {
    if (err?.response?.status === 422 && err.response.data?.errors) {
      errors.value = err.response.data.errors
    } else {
      alertError(errorMessage(err, 'Gagal menyimpan istilah glosarium.'))
    }
  } finally {
    saving.value = false
  }
}

onMounted(() => {
  loadMasterIstilah()
  loadData()
})
</script>

<template>
  <Head :title="isEdit ? 'Edit Glosarium Hukum — Indonesia Strategy Forum' : 'Tambah Glosarium Hukum — Indonesia Strategy Forum'" />

  <div class="p-4 sm:p-6 space-y-6 w-full">
    <CmsFormHeader
      back-href="/cms/glosarium-hukum"
      :title="isEdit ? 'Edit Glosarium Hukum' : 'Tambah Glosarium Hukum'"
      :subtitle="isEdit ? `Mengubah data entri glosarium hukum #${props.id}` : 'Tambahkan entri kamus istilah hukum interaktif dan dasar hukum perundang-undangan.'"
      :save-label="isEdit ? 'Perbarui Glosarium' : 'Simpan Glosarium'"
      :saving="saving"
      @save="handleSubmit"
    />

    <!-- Loading / Error states -->
    <LoadingIndicator v-if="loading" text="Memuat data istilah glosarium..." />
    <ErrorMessage v-else-if="loadError" :message="loadError" @retry="loadData" />

    <!-- Form Content in Cards -->
    <form v-else @submit.prevent="handleSubmit" class="space-y-6">
      <Card class="bg-card border-border shadow-sm">
        <CardHeader class="pb-4">
          <CardTitle class="text-base font-semibold text-foreground">Informasi Istilah & Abjad</CardTitle>
          <CardDescription class="text-xs text-muted-foreground">
            Pilih dari master istilah atau ketik istilah hukum baru beserta inisial abjadnya.
          </CardDescription>
        </CardHeader>
        <CardContent class="space-y-4">
          <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
            <!-- Istilah with dropdown from master istilah -->
            <div class="space-y-1.5 sm:col-span-2">
              <Label for="istilah" class="text-xs font-medium text-foreground">
                Kata / Istilah Hukum <span class="text-red-500">*</span>
              </Label>
              <Select
                :model-value="form.istilah"
                @update:model-value="onSelectMasterIstilah"
              >
                <SelectTrigger id="istilah" class="h-9 text-xs font-medium">
                  <SelectValue placeholder="Pilih Kata / Istilah Hukum..." />
                </SelectTrigger>
                <SelectContent>
                  <SelectItem
                    v-if="form.istilah && !masterIstilahList.some((t) => (t.istilah || t.nama) === form.istilah)"
                    :value="form.istilah"
                    class="text-xs font-medium"
                  >
                    {{ form.istilah }} (Tersimpan)
                  </SelectItem>
                  <SelectItem
                    v-for="t in masterIstilahList"
                    :key="t.id"
                    :value="t.istilah || t.nama"
                    class="text-xs font-medium"
                  >
                    {{ t.istilah || t.nama }}
                  </SelectItem>
                </SelectContent>
              </Select>
              <p v-if="errors.istilah" class="text-xs text-red-600 font-medium">{{ errors.istilah[0] }}</p>
            </div>

            <!-- Inisial Abjad -->
            <div class="space-y-1.5">
              <Label for="abjad" class="text-xs font-medium text-foreground">
                Inisial Abjad <span class="text-red-500">*</span>
              </Label>
              <Input
                id="abjad"
                v-model="form.abjad"
                maxlength="2"
                placeholder="A-Z"
                class="h-9 text-xs font-mono uppercase text-center font-bold"
              />
              <p v-if="errors.abjad" class="text-xs text-red-600 font-medium">{{ errors.abjad[0] }}</p>
            </div>
          </div>

          <!-- Definisi Lengkap -->
          <div class="space-y-1.5">
            <Label for="definisi" class="text-xs font-medium text-foreground">
              Definisi Yuridis / Makna Istilah <span class="text-red-500">*</span>
            </Label>
            <textarea
              id="definisi"
              v-model="form.definisi"
              required
              rows="4"
              placeholder="Jelaskan definisi istilah secara komprehensif, jelas, dan mudah dipahami publik..."
              class="w-full rounded-md border border-input bg-background p-3 text-xs text-foreground focus:outline-none focus:ring-1 focus:ring-ring leading-relaxed"
            ></textarea>
            <p v-if="errors.definisi" class="text-xs text-red-600 font-medium">{{ errors.definisi[0] }}</p>
          </div>

          <!-- Dasar Hukum & Istilah Terkait -->
          <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <!-- Dasar Hukum -->
            <div class="space-y-1.5">
              <Label for="dasar_hukum" class="text-xs font-medium text-foreground">
                Dasar Hukum / Peraturan Rujukan
              </Label>
              <Input
                id="dasar_hukum"
                v-model="form.dasar_hukum"
                placeholder="Contoh: Pasal 77 KUHAP, UU No. 24 Tahun 2003"
                class="h-9 text-xs"
              />
              <p v-if="errors.dasar_hukum" class="text-xs text-red-600 font-medium">{{ errors.dasar_hukum[0] }}</p>
            </div>

            <!-- Istilah Terkait -->
            <div class="space-y-1.5">
              <Label for="istilah_terkait" class="text-xs font-medium text-foreground">
                Istilah Terkait
              </Label>
              <MultiSelect
                id="istilah_terkait"
                v-model="form.istilah_terkait"
                :options="relatedTermOptions"
                placeholder="Pilih istilah terkait..."
              />
              <p class="text-[11px] text-muted-foreground">
                Pilih satu atau lebih istilah hukum terkait dari daftar master istilah.
              </p>
            </div>
          </div>
        </CardContent>
      </Card>

      <!-- Status Publikasi -->
      <Card class="bg-card border-border shadow-sm">
        <CardContent class="py-4">
          <div class="flex items-center justify-between">
            <div>
              <Label class="text-xs font-medium text-foreground">Status Publikasi <span class="text-red-500">*</span></Label>
              <p class="text-[11px] text-muted-foreground">Hanya istilah berstatus "Terbit" yang ditampilkan di landing page Glosarium Hukum.</p>
            </div>
            <StatusSelectWithBadge v-model="form.status" />
          </div>
        </CardContent>
      </Card>
    </form>
  </div>
</template>
