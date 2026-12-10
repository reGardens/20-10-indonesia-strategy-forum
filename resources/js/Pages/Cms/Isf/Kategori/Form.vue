<script setup>
import { ref, computed, onMounted } from 'vue'
import { Head, Link } from '@inertiajs/vue3'
import CmsLayout from '@/Layouts/CmsLayout.vue'
import { cmsResources } from '@/api/services/isfCmsService'
import { useCmsForm } from '@/Composables/useCmsForm'
import { confirmTaxonomyEdit } from '@/Composables/useAlert'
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
const allCategories = ref([])
const usageInfo = ref(null)
const initialSlug = ref('')

const { form, err, loading, loadError, saving, save, load } = useCmsForm({
  resource: cmsResources.kategori,
  id: props.id,
  indexHref: '/cms/kategori',
  defaults: {
    parent_id: null,
    name: '',
    slug: '',
    description: '',
    order: 0,
    status: 'terbit',
    show_in_menu: true // tampil di menu header & side menu landing page
  }
})

if (!props.id && typeof window !== 'undefined') {
  const urlParams = new URLSearchParams(window.location.search)
  if (urlParams.has('parent_id')) {
    const pId = Number(urlParams.get('parent_id'))
    if (!isNaN(pId) && pId > 0) {
      form.parent_id = pId
    }
  }
}

const isSubcategoryMode = computed(() => Boolean(form.parent_id))
const parentCategoryName = computed(() => {
  if (!form.parent_id) return ''
  const parent = allCategories.value.find((c) => Number(c.id) === Number(form.parent_id))
  return parent?.name || ''
})

async function loadParentCategories() {
  try {
    const res = await cmsResources.kategori.list({ per_page: 500 })
    allCategories.value = Array.isArray(res) ? res : (res?.data || [])
  } catch {}
  if (isEdit.value && props.id) {
    initialSlug.value = form.slug || ''
    try {
      usageInfo.value = await cmsResources.kategori.usage(props.id)
    } catch {}
  }
}

async function handleSave() {
  if (!form.slug && form.name) {
    form.slug = generateSlug(form.name)
  }
  form.status = 'terbit'

  if (
    isEdit.value &&
    usageInfo.value &&
    (usageInfo.value.total || 0) > 0 &&
    initialSlug.value &&
    form.slug !== initialSlug.value
  ) {
    const ok = await confirmTaxonomyEdit({
      entityLabel: isSubcategoryMode.value ? 'Sub-Kategori' : 'Kategori',
      name: form.name,
      usage: usageInfo.value,
    })
    if (!ok) return
  }

  await save()
}

onMounted(loadParentCategories)

function onNameInput(e) {
  form.slug = generateSlug(e?.target?.value ?? form.name)
}
</script>

<template>
  <Head :title="(isEdit ? (isSubcategoryMode ? 'Edit Sub-Kategori' : 'Edit Kategori') : (isSubcategoryMode ? 'Tambah Sub-Kategori' : 'Tambah Kategori')) + ' — Indonesia Strategy Forum'" />

  <div class="p-4 sm:p-6 space-y-6 w-full">
    <CmsFormHeader
      back-href="/cms/kategori"
      :title="isEdit ? (isSubcategoryMode ? 'Edit Sub-Kategori' : 'Edit Kategori') : (isSubcategoryMode ? 'Tambah Sub-Kategori Baru' : 'Tambah Kategori Baru')"
      :subtitle="isEdit
        ? `Mengubah data ${isSubcategoryMode ? 'sub-kategori' : 'kategori'} #${props.id}${parentCategoryName ? ` di bawah kategori &quot;${parentCategoryName}&quot;` : ''}.`
        : (isSubcategoryMode
          ? `Tambahkan sub-kategori baru${parentCategoryName ? ` di bawah kategori &quot;${parentCategoryName}&quot;` : ''}. Otomatis aktif setelah disimpan.`
          : 'Tambahkan kategori utama baru untuk pengelompokan konten. Otomatis aktif setelah disimpan.')"
      :save-label="isSubcategoryMode ? 'Simpan Sub-Kategori' : 'Simpan Kategori'"
      :saving="saving"
      @save="handleSave"
    />

    <!-- Loading / Error states -->
    <LoadingIndicator v-if="loading" text="Memuat data kategori..." />
    <ErrorMessage v-else-if="loadError" :message="loadError" @retry="load" />

    <!-- Form Content -->
    <form v-else @submit.prevent="handleSave" class="space-y-6">
      <div
        v-if="isEdit && usageInfo && ((usageInfo.total || 0) > 0 || (usageInfo.subcategories || 0) > 0)"
        class="rounded-xl border border-amber-500/40 bg-amber-500/10 p-4 text-xs text-amber-800 dark:text-amber-300"
      >
        <p class="font-semibold">
          Peringatan Relasi Konten ({{ usageInfo.total || 0 }} konten terhubung{{ usageInfo.subcategories ? `, ${usageInfo.subcategories} sub-kategori` : '' }})
        </p>
        <p class="mt-1 opacity-90">
          Jika Anda mengubah nama/slug {{ isSubcategoryMode ? 'sub-kategori' : 'kategori' }} ini, seluruh artikel dan konten lain yang terhubung akan otomatis diperbarui mengikuti {{ isSubcategoryMode ? 'sub-kategori' : 'kategori' }} yang baru.
        </p>
      </div>
      <Card class="bg-card border-border shadow-sm">
        <CardHeader class="pb-4">
          <CardTitle class="text-base font-semibold text-foreground">
            {{ isSubcategoryMode ? 'Informasi Sub-Kategori' : 'Informasi Kategori' }}
          </CardTitle>
          <CardDescription class="text-xs text-muted-foreground">
            {{ isSubcategoryMode
              ? `Nama sub-kategori${parentCategoryName ? ` untuk ${parentCategoryName}` : ''}, slug sistem, dan deskripsi.`
              : 'Nama kategori, slug sistem, dan deskripsi kategori. (Kategori baru otomatis berstatus aktif.)' }}
          </CardDescription>
        </CardHeader>
        <CardContent class="space-y-4">
          <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <!-- Nama Kategori -->
            <div class="space-y-1.5">
              <Label for="name" class="text-xs font-medium text-foreground">
                {{ isSubcategoryMode ? 'Nama Sub-Kategori *' : 'Nama Kategori *' }}
              </Label>
              <Input
                id="name"
                v-model="form.name"
                @input="onNameInput"
                :placeholder="isSubcategoryMode ? 'Contoh: Pendidikan, Pemilu, Hukum...' : 'Contoh: Politik, Hukum, Kebijakan Publik...'"
                class="h-9 text-xs font-medium"
              />
              <p v-if="err('name')" class="text-xs text-red-400 mt-1">{{ err('name') }}</p>
            </div>

            <!-- Slug -->
            <div class="space-y-1.5">
              <Label for="slug" class="text-xs font-medium text-foreground">Slug Identifikasi *</Label>
              <Input
                id="slug"
                v-model="form.slug"
                disabled
                placeholder="Otomatis dibuat dari nama..."
                class="h-9 text-xs font-mono bg-muted/50 text-muted-foreground"
              />
              <p class="text-[11px] text-muted-foreground">
                Pengenal unik {{ isSubcategoryMode ? 'sub-kategori' : 'kategori' }} dalam sistem (otomatis dibuat dari nama).
              </p>
              <p v-if="err('slug')" class="text-xs text-red-400 mt-1">{{ err('slug') }}</p>
            </div>
          </div>

          <!-- Deskripsi -->
          <div class="space-y-1.5">
            <Label for="description" class="text-xs font-medium text-foreground">
              {{ isSubcategoryMode ? 'Deskripsi Sub-Kategori (Opsional)' : 'Deskripsi Kategori (Opsional)' }}
            </Label>
            <textarea
              id="description"
              v-model="form.description"
              rows="3"
              placeholder="Jelaskan cakupan topik atau fokus dari kategori ini..."
              class="w-full rounded-md border border-input bg-background px-3 py-2 text-xs text-foreground shadow-sm placeholder:text-muted-foreground focus-visible:outline-none focus-visible:ring-1 focus-visible:ring-ring"
            ></textarea>
            <p v-if="err('description')" class="text-xs text-red-400 mt-1">{{ err('description') }}</p>
          </div>

          <!-- Tampil di menu landing page -->
          <div class="space-y-1">
            <label class="flex items-start gap-2.5 p-3 rounded-lg border border-border bg-card cursor-pointer hover:border-red-500/50 transition">
              <input
                id="show_in_menu"
                type="checkbox"
                v-model="form.show_in_menu"
                class="mt-0.5 rounded border-input text-red-600 focus:ring-red-500 h-4 w-4"
              />
              <div>
                <div class="text-xs font-semibold text-foreground">Tampilkan di menu landing page</div>
                <div class="text-[11px] text-muted-foreground mt-0.5">
                  {{ isSubcategoryMode
                    ? 'Sub-kategori ini muncul di submenu header dan side menu (menu samping) landing page. Hilangkan centang untuk menyembunyikannya dari menu; halaman dan kontennya tetap ada.'
                    : 'Kategori ini muncul di menu header dan side menu (menu samping) landing page. Hilangkan centang untuk menyembunyikannya dari menu; halaman dan kontennya tetap ada.' }}
                </div>
              </div>
            </label>
            <p v-if="err('show_in_menu')" class="text-xs text-red-400 px-1">{{ err('show_in_menu') }}</p>
          </div>
        </CardContent>
      </Card>
    </form>
  </div>
</template>
