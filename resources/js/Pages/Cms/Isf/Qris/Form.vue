<script setup>
import { computed } from 'vue'
import { Head } from '@inertiajs/vue3'
import CmsLayout from '@/Layouts/CmsLayout.vue'
import { cmsResources } from '@/api/services/isfCmsService'
import { useCmsForm } from '@/Composables/useCmsForm'
import LoadingIndicator from '@/Pages/Cms/components/shared/LoadingIndicator.vue'
import ErrorMessage from '@/Pages/Cms/components/shared/ErrorMessage.vue'
import CmsFormHeader from '@/Pages/Cms/components/shared/CmsFormHeader.vue'
import ImageUploadTab from '@/Components/Cms/ImageUploadTab.vue'
import StatusSelectWithBadge from '@/Components/Cms/StatusSelectWithBadge.vue'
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

const { form, err, loading, loadError, saving, save, load } = useCmsForm({
  resource: cmsResources.qris,
  id: props.id,
  indexHref: '/cms/qris',
  defaults: {
    title: '',
    description: '',
    image_url: '',
    status: 'draf',
  },
})
</script>

<template>
  <Head :title="(isEdit ? 'Edit Image QRIS' : 'Tambah Image QRIS') + ' — Indonesia Strategy Forum'" />

  <div class="p-4 sm:p-6 space-y-6 w-full">
    <CmsFormHeader
      back-href="/cms/qris"
      :title="isEdit ? 'Edit Upload Image QRIS' : 'Tambah Upload Image QRIS'"
      subtitle="Unggah gambar QRIS berasio 1:1 beserta judul, deskripsi, dan status."
      save-label="Simpan QRIS"
      :saving="saving"
      @save="save"
    />

    <LoadingIndicator v-if="loading" text="Memuat data QRIS..." />
    <ErrorMessage v-else-if="loadError" :message="loadError" @retry="load" />

    <form v-else @submit.prevent="save" class="space-y-6">
      <Card class="border border-border/80 shadow-xs">
        <CardHeader class="pb-3">
          <CardTitle class="text-base font-semibold">Data Image QRIS</CardTitle>
          <CardDescription class="text-xs">Lengkapi gambar 1:1, judul, deskripsi, dan status publikasi.</CardDescription>
        </CardHeader>
        <CardContent class="space-y-5">
          <!-- 1. Image 1:1 -->
          <div class="space-y-1.5">
            <Label class="text-xs font-medium">Gambar QRIS (Rasio 1:1) <span class="text-red-500">*</span></Label>
            <div class="max-w-sm">
              <ImageUploadTab
                v-model="form.image_url"
                aspect-class="aspect-square max-w-[260px]"
                preview-label="Pratinjau QRIS (1:1)"
                hint="Gunakan gambar QRIS persegi dengan rasio 1:1 (mis. 800×800 px)."
              />
            </div>
            <p v-if="err('image_url')" class="text-xs text-red-500 font-medium">{{ err('image_url') }}</p>
          </div>

          <!-- 2. Judul -->
          <div class="space-y-1.5">
            <Label for="qris-title" class="text-xs font-medium">Judul <span class="text-red-500">*</span></Label>
            <Input
              id="qris-title"
              v-model="form.title"
              placeholder="Contoh: QRIS Donasi Riset & Publikasi ISF"
              class="h-9 text-sm"
            />
            <p v-if="err('title')" class="text-xs text-red-500 font-medium">{{ err('title') }}</p>
          </div>

          <!-- 3. Description -->
          <div class="space-y-1.5">
            <Label for="qris-description" class="text-xs font-medium">Deskripsi</Label>
            <textarea
              id="qris-description"
              v-model="form.description"
              rows="3"
              placeholder="Deskripsi atau keterangan singkat penggunaan QRIS..."
              class="w-full rounded-md border border-input bg-background p-2.5 text-xs text-foreground focus:outline-none focus:ring-1 focus:ring-ring"
            />
            <p v-if="err('description')" class="text-xs text-red-500 font-medium">{{ err('description') }}</p>
          </div>

          <!-- 4. Status -->
          <div class="max-w-xs">
            <StatusSelectWithBadge
              id="qris-status"
              v-model="form.status"
              label="Status"
              :required="true"
            />
          </div>
        </CardContent>
      </Card>
    </form>
  </div>
</template>
