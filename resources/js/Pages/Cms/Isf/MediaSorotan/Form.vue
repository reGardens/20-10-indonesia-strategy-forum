<script setup>
import { computed } from 'vue'
import { Head, Link } from '@inertiajs/vue3'
import CmsLayout from '@/Layouts/CmsLayout.vue'
import { cmsResources } from '@/api/services/isfCmsService'
import { useCmsForm } from '@/Composables/useCmsForm'
import LoadingIndicator from '@/Pages/Cms/components/shared/LoadingIndicator.vue'
import ErrorMessage from '@/Pages/Cms/components/shared/ErrorMessage.vue'
import CmsFormHeader from '@/Pages/Cms/components/shared/CmsFormHeader.vue'
import ImageUploadTab from '@/Components/Cms/ImageUploadTab.vue'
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
  DatePicker,
  Select,
  SelectTrigger,
  SelectContent,
  SelectItem,
  SelectValue,
  RichTextEditor
} from '@/Components/UI'
import IconComponent from '@/Components/IconComponent/IconComponent.vue'

defineOptions({ layout: CmsLayout })

const props = defineProps({
  id: { type: Number, default: null }
})

const isEdit = computed(() => Boolean(props.id))

function defaultPublishDateTime() {
  const now = new Date()
  const y = now.getFullYear()
  const m = String(now.getMonth() + 1).padStart(2, '0')
  const d = String(now.getDate()).padStart(2, '0')
  const hh = String(now.getHours()).padStart(2, '0')
  const mm = String(now.getMinutes()).padStart(2, '0')
  return `${y}-${m}-${d} ${hh}:${mm}`
}

const { form, err, loading, loadError, saving, save, load } = useCmsForm({
  resource: cmsResources.mediaSorotan,
  id: props.id,
  indexHref: '/cms/media-sorotan',
  defaults: {
    title: '',
    imageUrl: '',
    mediaUrl: '',
    category: 'YouTube',
    publishedAt: defaultPublishDateTime(),
    order: 1,
    status: 'terbit',
    author: 'Tim Redaksi & Dewan Pakar ISF',
    summary: '',
    content: '',
    is_popular: false,
    // Tampilan section "Multimedia & Video" di Beranda (kosong = nilai bawaan)
    label: '',
    duration: ''
  }
})

const publishedDate = computed({
  get: () => {
    const raw = String(form.publishedAt || '').trim()
    const m = raw.match(/^(\d{4}-\d{2}-\d{2})/)
    return m ? m[1] : ''
  },
  set: (val) => {
    const time = publishedTime.value || '00:00'
    form.publishedAt = val ? `${val} ${time}` : ''
  }
})

const publishedTime = computed({
  get: () => {
    const raw = String(form.publishedAt || '').trim()
    const m = raw.match(/(?:T|\s)(\d{2}:\d{2})/)
    if (m) return m[1]
    const created = String(form.created_at || form.createdAt || '').trim()
    if (created) {
      const dt = new Date(created)
      if (!Number.isNaN(dt.getTime())) {
        try {
          const parts = new Intl.DateTimeFormat('en-GB', {
            timeZone: 'Asia/Jakarta',
            hour: '2-digit',
            minute: '2-digit',
            hour12: false,
          }).formatToParts(dt)
          const hh = parts.find((p) => p.type === 'hour')?.value
          const mm = parts.find((p) => p.type === 'minute')?.value
          if (hh && mm) return `${hh === '24' ? '00' : hh}:${mm}`
        } catch {
          // Fallback below
        }
        return `${String(dt.getHours()).padStart(2, '0')}:${String(dt.getMinutes()).padStart(2, '0')}`
      }
    }
    return '00:00'
  },
  set: (val) => {
    const date = publishedDate.value || new Date().toISOString().slice(0, 10)
    form.publishedAt = val ? `${date} ${val}` : date
  }
})

const isVertical = computed(() => {
  const cat = (form?.category || '').toLowerCase()
  return cat.includes('instagram') || cat.includes('tiktok')
})

const isYoutubePlatform = computed(() => {
  const cat = (form?.category || '').trim().toLowerCase()
  return cat === 'youtube' || cat.includes('youtube')
})

const isTiktokPlatform = computed(() => {
  const cat = (form?.category || '').trim().toLowerCase()
  return cat === 'tiktok' || cat.includes('tiktok')
})
</script>

<template>
  <Head :title="(isEdit ? 'Edit Media Sorotan' : 'Tambah Media Sorotan') + ' — Indonesia Strategy Forum'" />

  <div class="p-4 sm:p-6 space-y-6 w-full">
    <CmsFormHeader
      back-href="/cms/media-sorotan"
      :title="isEdit ? 'Edit Media Sorotan' : 'Tambah Media Sorotan Baru'"
      :subtitle="isEdit ? `Mengubah data media sorotan #${props.id}` : 'Tambahkan media video sorotan (YouTube / TikTok) dengan embed dan naskah ulasan pendamping.'"
    >
      <template #actions>
        <Link href="/cms/media-sorotan">
          <Button variant="outline" size="sm" class="h-8 px-2.5 text-xs sm:h-9 sm:px-3">
            Batal
          </Button>
        </Link>
        <Button
          type="button"
          @click="save"
          :disabled="saving"
          class="h-8 px-3 text-xs sm:h-9 sm:px-4 bg-red-600 hover:bg-red-700 text-white font-semibold shadow-sm"
        >
          <IconComponent v-if="saving" name="Refresh" :size="14" class="mr-1.5 animate-spin" />
          <IconComponent v-else name="Check" :size="14" class="mr-1.5" />
          {{ saving ? 'Menyimpan...' : 'Simpan Media Sorotan' }}
        </Button>
      </template>
    </CmsFormHeader>

    <!-- Loading / Error states -->
    <LoadingIndicator v-if="loading" text="Memuat data media sorotan..." />
    <ErrorMessage v-else-if="loadError" :message="loadError" @retry="load" />

    <!-- Form Content -->
    <form v-else @submit.prevent="save" class="space-y-6">
      <Card class="bg-card border-border shadow-sm">
        <CardHeader class="pb-4">
          <CardTitle class="text-base font-semibold text-foreground">Informasi Media &amp; Tautan</CardTitle>
          <CardDescription class="text-xs text-muted-foreground">
            Judul tayangan, kategori platform (YouTube / TikTok), analis penyusun, dan tautan video asli.
          </CardDescription>
        </CardHeader>
        <CardContent class="space-y-4">
          <!-- Title -->
          <div class="space-y-1.5">
            <Label for="title" class="text-xs font-medium text-foreground">Judul Media / Tayangan <span class="text-red-500">*</span></Label>
            <Input
              id="title"
              v-model="form.title"
              placeholder="Contoh: Diskusi Panel: Transformasi Digital dan Kepatuhan Regulasi Perbankan..."
              class="h-9 text-xs font-medium"
            />
            <p v-if="err('title')" class="text-xs text-red-400 mt-1">{{ err('title') }}</p>
          </div>

          <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <!-- Category / Platform -->
            <div class="space-y-1.5">
              <Label for="category" class="text-xs font-medium text-foreground">Kategori Platform</Label>
              <Select v-model="form.category">
                <SelectTrigger id="category" class="h-9 text-xs">
                  <SelectValue placeholder="Pilih Kategori Platform..." />
                </SelectTrigger>
                <SelectContent>
                  <SelectItem value="YouTube" class="text-xs font-medium">YouTube (Horizontal 16:9)</SelectItem>
                  <SelectItem value="TikTok" class="text-xs font-medium">TikTok (Vertikal 9:16)</SelectItem>
                  <SelectItem value="Instagram" class="text-xs font-medium">Instagram Reels (Vertikal 9:16)</SelectItem>
                </SelectContent>
              </Select>
              <p v-if="err('category')" class="text-xs text-red-400 mt-1">{{ err('category') }}</p>
            </div>

            <!-- Published Date & Time -->
            <div class="space-y-1.5">
              <Label class="text-xs font-medium text-foreground">Tanggal &amp; Jam Publikasi</Label>
              <div class="flex items-center gap-2">
                <DatePicker
                  v-model="publishedDate"
                  placeholder="Pilih tanggal upload..."
                  class="flex-1"
                />
                <Input
                  id="publishedTime"
                  type="time"
                  v-model="publishedTime"
                  aria-label="Jam Publikasi"
                  class="h-9 text-xs w-28 shrink-0"
                />
              </div>
              <p v-if="err('publishedAt')" class="text-xs text-red-400 mt-1">{{ err('publishedAt') }}</p>
            </div>
          </div>

          <!-- Author / Analis -->
          <div class="space-y-1.5">
            <Label for="author" class="text-xs font-medium text-foreground">Nama Analis / Tim Redaksi</Label>
            <Input
              id="author"
              v-model="form.author"
              placeholder="Contoh: Tim Redaksi ISF, Dewan Pakar Hukum ISF..."
              class="h-9 text-xs"
            />
            <p v-if="err('author')" class="text-xs text-red-400 mt-1">{{ err('author') }}</p>
          </div>

          <!-- Media URL -->
          <div class="space-y-1.5">
            <Label for="mediaUrl" class="text-xs font-medium text-foreground">Tautan Video Asli (YouTube / TikTok / Embed)</Label>
            <Input
              id="mediaUrl"
              v-model="form.mediaUrl"
              placeholder="https://www.youtube.com/watch?v=... atau https://www.tiktok.com/@.../video/..."
              class="h-9 text-xs font-mono"
            />
            <p class="text-[11px] text-muted-foreground">
              Sistem secara otomatis akan mengekstrak video ID untuk disematkan (embed player) di halaman detail publik ISF.
            </p>
            <p v-if="err('mediaUrl')" class="text-xs text-red-400 mt-1">{{ err('mediaUrl') }}</p>
          </div>

          <!-- Summary / Deskripsi Singkat Analisis -->
          <div class="space-y-1.5">
            <Label for="summary" class="text-xs font-medium text-foreground">Ringkasan Eksekutif &amp; Deskripsi Analisis</Label>
            <textarea
              id="summary"
              v-model="form.summary"
              rows="3"
              placeholder="Jelaskan ringkasan analisis, topik utama diskusi meja bundar, atau poin penting video..."
              class="w-full rounded-md border border-input bg-background p-3 text-xs text-foreground focus:outline-none focus:ring-1 focus:ring-ring leading-relaxed"
            />
            <p class="text-[11px] text-muted-foreground">
              Ringkasan ini akan tampil sebagai quote sorotan kunci di halaman detail video.
            </p>
            <p v-if="err('summary')" class="text-xs text-red-400 mt-1">{{ err('summary') }}</p>
          </div>
        </CardContent>
      </Card>

      <!-- Thumbnail & Display Settings Card -->
      <Card class="bg-card border-border shadow-sm">
        <CardHeader class="pb-4">
          <CardTitle class="text-base font-semibold text-foreground">Thumbnail &amp; Pengaturan Tampilan</CardTitle>
          <CardDescription class="text-xs text-muted-foreground">
            {{ isVertical ? 'Visual cover thumbnail vertikal (rasio 9:16 untuk TikTok / Reels) dan status penayangan.' : 'Visual cover thumbnail video horizontal (1280x720 px — rasio 16:9 untuk YouTube) dan status penayangan.' }}
          </CardDescription>
        </CardHeader>
        <CardContent class="space-y-4">
          <!-- Thumbnail Image Upload -->
          <div class="space-y-1.5">
            <Label class="text-xs font-medium text-foreground">
              Thumbnail Gambar {{ isVertical ? '(Rasio 9:16 Vertikal — TikTok / Reels)' : '(1280x720 px — Rasio 16:9 YouTube)' }} <span class="text-red-500">*</span>
            </Label>
            <ImageUploadTab
              v-model="form.imageUrl"
              :aspect-class="isVertical ? 'aspect-[9/16] max-w-[240px]' : 'aspect-video'"
              placeholder="https://... atau /images/..."
              :hint="isVertical ? 'Rekomendasi ukuran rasio 9:16 vertikal (contoh 720×1280 px), format JPG, PNG, atau WebP (maks. 3 MB).' : 'Rekomendasi ukuran rasio 16:9 horizontal (contoh 1280×720 px), format JPG, PNG, atau WebP (maks. 3 MB).'"
              :enable-youtube-import="isYoutubePlatform"
              :youtube-source-url="form.mediaUrl"
              :enable-tiktok-import="isTiktokPlatform"
              :tiktok-source-url="form.mediaUrl"
            />
            <p v-if="err('imageUrl')" class="text-xs text-red-400 mt-1">{{ err('imageUrl') }}</p>
          </div>

          <div class="pt-2 max-w-xs">
            <!-- Status with badge -->
            <StatusSelectWithBadge
              id="status-media"
              v-model="form.status"
              label="Status Publikasi"
              :required="true"
            />
          </div>
        </CardContent>
      </Card>

      <!-- Card: Naskah Artikel Pendamping (Companion Article) -->
      <Card class="bg-card border-border shadow-sm">
        <CardHeader class="pb-3">
          <CardTitle class="text-base font-semibold text-foreground">Naskah Ulasan &amp; Artikel Pendamping (Format Meja Bundar)</CardTitle>
          <CardDescription class="text-xs text-muted-foreground">
            Artikel pendamping mendalam yang mendampingi pemutar video di halaman detail publik (format tata letak ala EU Reporter Roundtable Article). Jika dikosongkan, sistem akan menyediakan format analisis standar secara otomatis.
          </CardDescription>
        </CardHeader>
        <CardContent>
          <RichTextEditor
            v-model="form.content"
            placeholder="Tuliskan naskah ulasan, poin perdebatan panelis, konteks regulasi, dan implikasi kebijakan di sini..."
          />
          <p v-if="err('content')" class="text-xs text-red-500 font-medium mt-1">{{ err('content') }}</p>
        </CardContent>
      </Card>
    </form>
  </div>
</template>
