<script setup>
import { computed } from 'vue'
import { Head } from '@inertiajs/vue3'
import CmsLayout from '@/Layouts/CmsLayout.vue'
import { cmsResources } from '@/api/services/isfCmsService'
import { useCmsForm } from '@/Composables/useCmsForm'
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
  CardContent
} from '@/Components/UI'

defineOptions({ layout: CmsLayout })

const props = defineProps({
  id: { type: Number, default: null }
})

const isEdit = computed(() => Boolean(props.id))

const { form, err, loading, loadError, saving, save, load } = useCmsForm({
  resource: cmsResources.tags,
  id: props.id,
  indexHref: '/cms/tags',
  defaults: {
    name: '',
    slug: '',
    status: 'terbit'
  }
})

const { slugWarning } = useSlugCheck({
  module: 'tags',
  slugGetter: () => form.slug,
  excludeIdGetter: () => props.id
})

function onNameInput(e) {
  const val = e?.target?.value ?? form.name
  form.slug = generateSlug(val).slice(0, 500).replace(/-+$/g, '')
}

async function handleSave() {
  if (!form.slug && form.name) {
    form.slug = generateSlug(form.name).slice(0, 500).replace(/-+$/g, '')
  } else if (form.slug) {
    form.slug = generateSlug(form.slug).slice(0, 500).replace(/-+$/g, '')
  }
  form.status = 'terbit'
  await save()
}
</script>

<template>
  <Head :title="(isEdit ? 'Edit Tag' : 'Tambah Tag') + ' — Indonesia Strategy Forum'" />

  <div class="p-4 sm:p-6 space-y-6 w-full">
    <CmsFormHeader
      back-href="/cms/tags"
      :title="isEdit ? 'Edit Tag' : 'Tambah Tag Baru'"
      :subtitle="isEdit ? `Mengubah data tag #${props.id}` : 'Tambahkan tag topik baru untuk pengelompokan artikel & pencarian.'"
      save-label="Simpan Tag"
      :saving="saving"
      @save="handleSave"
    />

    <LoadingIndicator v-if="loading" text="Memuat data tag..." />
    <ErrorMessage v-else-if="loadError" :message="loadError" @retry="load" />

    <form v-else @submit.prevent="handleSave" class="space-y-6">
      <Card class="bg-card border-border shadow-sm">
        <CardHeader class="pb-4">
          <CardTitle class="text-base font-semibold text-foreground">Informasi Tag</CardTitle>
          <CardDescription class="text-xs text-muted-foreground">
            Masukkan nama tag dan slug uniknya.
          </CardDescription>
        </CardHeader>
        <CardContent class="space-y-4">
          <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div class="space-y-1.5">
              <div class="flex items-center justify-between gap-2">
                <Label for="name" class="text-xs font-medium text-foreground">
                  Nama Tag <span class="text-red-500">*</span>
                </Label>
                <span class="text-[11px] text-muted-foreground tabular-nums">
                  {{ String(form.name || '').length }}/500
                </span>
              </div>
              <Input
                id="name"
                v-model="form.name"
                @input="onNameInput"
                maxlength="500"
                placeholder="Contoh: Transisi Energi, RUU Perampasan Aset"
                class="h-9 text-xs font-medium"
              />
              <p v-if="err('name')" class="text-xs text-red-400 mt-1">{{ err('name') }}</p>
            </div>

            <div class="space-y-1.5">
              <Label for="slug" class="text-xs font-medium text-foreground">
                Slug Tag <span class="text-red-500">*</span>
              </Label>
              <Input
                id="slug"
                v-model="form.slug"
                disabled
                placeholder="otomatis-dari-nama"
                class="h-9 text-xs font-mono bg-muted/50 text-muted-foreground cursor-not-allowed"
              />
              <p class="text-[11px] text-muted-foreground">
                Dibuat otomatis dari Nama Tag.
              </p>
              <p v-if="slugWarning" class="text-xs text-amber-600 dark:text-amber-400 font-medium mt-1">
                ⚠ {{ slugWarning }}
              </p>
              <p v-if="err('slug')" class="text-xs text-red-400 mt-1">{{ err('slug') }}</p>
            </div>
          </div>
        </CardContent>
      </Card>
    </form>
  </div>
</template>
