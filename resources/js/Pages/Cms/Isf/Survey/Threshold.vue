<script setup>
import { onMounted, ref } from 'vue'
import { Head } from '@inertiajs/vue3'
import CmsLayout from '@/Layouts/CmsLayout.vue'
import http from '@/api/http'
import { errorMessage } from '@/api/services/isfCmsService'
import { alertSuccess, alertError } from '@/Composables/useAlert'
import { useFeaturePermission } from '@/Composables/useFeaturePermission'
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

const { canEdit } = useFeaturePermission('survei')

const loading = ref(true)
const saving = ref(false)
const loadError = ref('')
const form = ref({
  paywall_enabled: true,
  default_min_respondents_threshold: 0,
})

async function loadConfig() {
  loading.value = true
  loadError.value = ''
  try {
    const res = await http.get('/cms/survei-tokoh')
    if (res.data?.config) {
      form.value = {
        paywall_enabled: Boolean(res.data.config.paywall_enabled),
        default_min_respondents_threshold: Number(res.data.config.default_min_respondents_threshold || 0),
      }
    }
  } catch (err) {
    loadError.value = errorMessage(err, 'Gagal memuat pengaturan threshold survei.')
  } finally {
    loading.value = false
  }
}

async function saveConfig() {
  saving.value = true
  try {
    await http.put('/cms/survei-tokoh-config', form.value)
    alertSuccess('Pengaturan Threshold survei sosok berhasil diperbarui.')
  } catch (err) {
    alertError(errorMessage(err, 'Gagal menyimpan pengaturan threshold.'))
  } finally {
    saving.value = false
  }
}

onMounted(loadConfig)
</script>

<template>
  <Head title="Threshold Survei Sosok Politik — CMS ISF" />

  <div class="p-4 sm:p-6 space-y-6 w-full">
    <CmsFormHeader
      back-href="/cms/survei"
      title="Threshold Survei Sosok Politik"
      subtitle="Atur ambang batas minimal jumlah suara member (n) sebelum skor ditampilkan dan berstatus Terkalibrasi."
      :save-label="canEdit ? 'Simpan Threshold' : ''"
      :saving="saving"
      @save="saveConfig"
    />

    <LoadingIndicator v-if="loading" text="Memuat pengaturan threshold..." />
    <ErrorMessage v-else-if="loadError" :message="loadError" retryable @retry="loadConfig" />

    <form v-else class="space-y-6" @submit.prevent="saveConfig">
      <Card class="border border-border/80 shadow-xs">
        <CardHeader class="pb-3">
          <CardTitle class="text-base font-semibold">Ambang Batas Responden (min_respondents_threshold)</CardTitle>
          <CardDescription class="text-xs">
            Menentukan batas minimal jumlah suara member yang wajib terkumpul per sosok sebelum rincian 7 parameter dipublikasikan.
          </CardDescription>
        </CardHeader>
        <CardContent class="space-y-4">
          <div class="max-w-sm space-y-1.5">
            <Label for="threshold-input" class="text-xs font-medium">
              Ambang Batas Minimal Global (Jumlah Suara)
            </Label>
            <Input
              id="threshold-input"
              v-model.number="form.default_min_respondents_threshold"
              type="number"
              min="0"
              max="10000"
              class="h-9 text-sm"
            />
            <p class="text-[11px] text-muted-foreground leading-relaxed">
              Isi <strong>0</strong> agar skor tampil langsung secara real-time sejak suara pertama masuk. Isi misal <strong>10</strong> atau <strong>30</strong> untuk menahan rincian skor sebelum jumlah suara memenuhi ambang batas.
            </p>
          </div>
        </CardContent>
      </Card>
    </form>
  </div>
</template>
