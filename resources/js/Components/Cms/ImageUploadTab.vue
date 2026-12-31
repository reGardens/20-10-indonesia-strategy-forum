<script setup>
/**
 * ImageUploadTab — composit: Tabs (URL Gambar | Pratinjau Tampilan) + ImageUpload + preview.
 *
 * Mendukung cropper interaktif + focal point opsional saat `enableCrop = true`
 * (digunakan di Direktori Sosok rasio terkunci 4:5 min. 800×1000 px).
 */
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import http from '@/api/http'
import { Tabs, ImageUpload } from '@/Components/UI'
import ImageCropperModal from '@/Components/Cms/ImageCropperModal.vue'
import IconComponent from '@/Components/IconComponent/IconComponent.vue'
import { normalizeFocalPoint, tokohFocalPosition } from '@/Utils/tokohFocal'

const props = defineProps({
  modelValue: { type: String, default: '' },
  aspectClass: { type: String, default: 'aspect-[16/9]' },
  placeholder: { type: String, default: 'https://images.unsplash.com/...' },
  previewLabel: { type: String, default: 'Pratinjau Gambar' },
  showHint: { type: Boolean, default: true },
  hint: { type: String, default: '' },
  enableCrop: { type: Boolean, default: false },
  enableYoutubeImport: { type: Boolean, default: false },
  youtubeSourceUrl: { type: String, default: '' },
  enableTiktokImport: { type: Boolean, default: false },
  tiktokSourceUrl: { type: String, default: '' },
  cropAspectWidth: { type: Number, default: 4 },
  cropAspectHeight: { type: Number, default: 5 },
  cropMinWidth: { type: Number, default: 800 },
  cropMinHeight: { type: Number, default: 1000 },
  focalPoint: { type: Object, default: () => ({ x: 50, y: 18 }) },
})

const emit = defineEmits(['update:modelValue', 'update:focalPoint'])

const activeTab = ref(props.modelValue ? 'preview' : 'url')
const uploadComponentRef = ref(null)
const imageLoadError = ref(false)
const fileMeta = ref({ url: '', name: '', size: '' })

const cropperOpen = ref(false)
const cropSourceSrc = ref('')
const cropSourceName = ref('foto-sosok')
const cropFocalOnly = ref(false)
let objectUrlToRevoke = ''

const IMAGE_TABS = computed(() => {
  const tabs = [
    { key: 'url', label: 'URL Gambar' },
    { key: 'preview', label: 'Pratinjau Tampilan' },
  ]
  if (props.enableYoutubeImport) {
    tabs.push({ key: 'youtube', label: 'Generate YouTube' })
  }
  if (props.enableTiktokImport) {
    tabs.push({ key: 'tiktok', label: 'Generate TikTok' })
  }
  return tabs
})

const youtubeUrl = ref('')
const youtubeQuality = ref('maxresdefault')
const youtubeImporting = ref(false)
const youtubeError = ref('')

const extractedYoutubeId = computed(() => {
  const raw = String(youtubeUrl.value || '').trim()
  if (!raw) return ''
  if (/^[a-zA-Z0-9_-]{11}$/.test(raw)) return raw
  const m = raw.match(/(?:youtu\.be\/|youtube(?:-nocookie)?\.com\/(?:embed\/|shorts\/|live\/|v\/|watch\?v=|watch\?.+&v=))([a-zA-Z0-9_-]{11})/)
  return m ? m[1] : ''
})

const youtubePreviewUrl = computed(() => {
  if (!extractedYoutubeId.value) return ''
  return `https://i.ytimg.com/vi/${extractedYoutubeId.value}/${youtubeQuality.value}.jpg`
})

function onYoutubePreviewError() {
  if (youtubeQuality.value === 'maxresdefault') {
    youtubeQuality.value = 'sddefault'
  } else if (youtubeQuality.value === 'sddefault') {
    youtubeQuality.value = 'hqdefault'
  }
}

watch(extractedYoutubeId, () => {
  youtubeQuality.value = 'maxresdefault'
})

async function importYoutubeThumbnail() {
  if (!extractedYoutubeId.value || youtubeImporting.value) return
  youtubeImporting.value = true
  youtubeError.value = ''
  try {
    const res = await http.post('/cms/media/youtube-thumbnail', {
      url: youtubeUrl.value.trim(),
      quality: youtubeQuality.value,
    })
    const payload = res?.data || {}
    if (payload.url) {
      onUpload(payload.url, {
        name: payload.filename || `youtube-${extractedYoutubeId.value}.webp`,
        size: payload.size || '',
        sizeBytes: payload.size_bytes || null,
      })
      youtubeUrl.value = ''
    }
  } catch (error) {
    youtubeError.value = error?.response?.data?.message || 'Gagal mengunduh thumbnail YouTube.'
  } finally {
    youtubeImporting.value = false
  }
}

const tiktokUrl = ref('')
const tiktokImporting = ref(false)
const tiktokError = ref('')
const tiktokPreviewUrl = ref('')
const tiktokPreviewLoading = ref(false)
let tiktokPreviewTimer = null
let tiktokPreviewRequestId = 0
let lastPreviewedTiktokUrl = ''

function clearTiktokPreviewTimer() {
  if (tiktokPreviewTimer) {
    clearTimeout(tiktokPreviewTimer)
    tiktokPreviewTimer = null
  }
}

function normalizeClientTiktokUrl(raw) {
  const trimmed = String(raw || '').trim()
  if (!trimmed) return ''
  if (!/^https?:\/\//i.test(trimmed) && /^(?:(?:www|m|vt|vm)\.)?tiktok\.com\//i.test(trimmed)) {
    return `https://${trimmed}`
  }
  return trimmed
}

const isValidTiktokUrl = computed(() => {
  const normalized = normalizeClientTiktokUrl(tiktokUrl.value)
  if (!normalized) return false
  try {
    const parsed = new URL(normalized)
    const host = parsed.hostname.toLowerCase()
    const path = parsed.pathname.replace(/^\/+|\/+$/g, '')
    const allowedHosts = ['tiktok.com', 'www.tiktok.com', 'm.tiktok.com', 'vt.tiktok.com', 'vm.tiktok.com']
    return ['http:', 'https:'].includes(parsed.protocol) && allowedHosts.includes(host) && path.length > 0
  } catch {
    return false
  }
})

async function fetchTiktokPreview(normalizedUrl) {
  const reqId = ++tiktokPreviewRequestId
  tiktokPreviewLoading.value = true
  tiktokError.value = ''
  try {
    const res = await http.post('/cms/media/tiktok-thumbnail', {
      url: normalizedUrl,
      preview: true,
    })
    if (reqId !== tiktokPreviewRequestId) return
    const previewUrl = String(res?.data?.preview_url || '').trim()
    tiktokPreviewUrl.value = previewUrl
    lastPreviewedTiktokUrl = previewUrl ? normalizedUrl : ''
  } catch (error) {
    if (reqId !== tiktokPreviewRequestId) return
    tiktokPreviewUrl.value = ''
    lastPreviewedTiktokUrl = ''
    tiktokError.value = error?.response?.data?.message || 'Gagal memuat pratinjau thumbnail TikTok.'
  } finally {
    if (reqId === tiktokPreviewRequestId) {
      tiktokPreviewLoading.value = false
    }
  }
}

async function importTiktokThumbnail() {
  if (!isValidTiktokUrl.value || tiktokImporting.value) return
  clearTiktokPreviewTimer()
  tiktokImporting.value = true
  tiktokError.value = ''
  try {
    const res = await http.post('/cms/media/tiktok-thumbnail', {
      url: normalizeClientTiktokUrl(tiktokUrl.value),
    })
    const payload = res?.data || {}
    if (payload.url) {
      onUpload(payload.url, {
        name: payload.filename || 'tiktok-thumbnail.webp',
        size: payload.size || '',
        sizeBytes: payload.size_bytes || null,
      })
      tiktokUrl.value = ''
      tiktokPreviewUrl.value = ''
      lastPreviewedTiktokUrl = ''
    }
  } catch (error) {
    tiktokError.value = error?.response?.data?.message || 'Gagal mengunduh thumbnail TikTok.'
  } finally {
    tiktokImporting.value = false
  }
}

const normalizedFocal = computed(() => normalizeFocalPoint(props.focalPoint))

function extractFileNameFromUrl(url) {
  const raw = String(url || '').trim()
  if (!raw) return ''
  try {
    const clean = raw.split('?')[0].split('#')[0]
    const last = clean.split('/').filter(Boolean).pop() || ''
    return decodeURIComponent(last)
  } catch {
    return raw.split('/').pop() || ''
  }
}

function formatBytes(bytes) {
  const num = Number(bytes) || 0
  if (num <= 0) return ''
  if (num >= 1048576) {
    return `${(num / 1048576).toFixed(2).replace(/\.?0+$/, '')} MB`
  }
  if (num >= 1024) {
    return `${Math.max(1, Math.round(num / 1024))} KB`
  }
  return `${num} B`
}

async function resolveExistingFileSize(url) {
  const raw = String(url || '').trim()
  if (!raw || typeof window === 'undefined' || typeof window.fetch !== 'function') return
  const isLocal = raw.startsWith('/') || raw.startsWith(window.location.origin)
  if (!isLocal) return
  try {
    const res = await window.fetch(raw, { method: 'HEAD' })
    if (!res.ok) return
    const len = Number(res.headers.get('content-length') || 0)
    if (len > 0 && fileMeta.value.url === raw) {
      fileMeta.value = {
        ...fileMeta.value,
        size: formatBytes(len),
      }
    }
  } catch {
    // Abaikan jika browser/test tidak mendukung HEAD
  }
}

watch(
  () => props.modelValue,
  (val) => {
    const clean = String(val || '').trim()
    if (!clean) {
      fileMeta.value = { url: '', name: '', size: '' }
      return
    }
    if (fileMeta.value.url === clean) {
      return
    }
    fileMeta.value = {
      url: clean,
      name: extractFileNameFromUrl(clean),
      size: '',
    }
    resolveExistingFileSize(clean)
  },
  { immediate: true }
)

const displayFileName = computed(() => fileMeta.value.name || extractFileNameFromUrl(props.modelValue))
const displayFileSize = computed(() => fileMeta.value.size)

function onUrlInput(e) {
  imageLoadError.value = false
  emit('update:modelValue', e.target.value)
}

function onUpload(url, meta = null) {
  imageLoadError.value = false
  fileMeta.value = {
    url,
    name: meta?.name || extractFileNameFromUrl(url),
    size: meta?.size || '',
  }
  emit('update:modelValue', url)
  activeTab.value = 'preview'
}

function revokeTempObjectUrl() {
  if (objectUrlToRevoke && typeof URL !== 'undefined') {
    URL.revokeObjectURL(objectUrlToRevoke)
    objectUrlToRevoke = ''
  }
}

function onSelectFileForCrop(file) {
  revokeTempObjectUrl()
  cropFocalOnly.value = false
  cropSourceName.value = file?.name || 'foto-sosok'
  if (typeof URL !== 'undefined' && typeof URL.createObjectURL === 'function') {
    objectUrlToRevoke = URL.createObjectURL(file)
    cropSourceSrc.value = objectUrlToRevoke
  } else {
    cropSourceSrc.value = ''
  }
  cropperOpen.value = true
}

function openExistingCropOrFocal() {
  const url = String(props.modelValue || '').trim()
  if (!url) return
  const isSameOrigin = url.startsWith('/') || (typeof window !== 'undefined' && url.startsWith(window.location.origin))
  cropFocalOnly.value = !isSameOrigin
  cropSourceName.value = displayFileName.value || 'foto-sosok'
  cropSourceSrc.value = url
  cropperOpen.value = true
}

function onCropConfirm(result) {
  revokeTempObjectUrl()
  if (result?.focalPoint) {
    emit('update:focalPoint', result.focalPoint)
  }
  onUpload(result.url, {
    name: result.name,
    size: result.size,
    sizeBytes: result.sizeBytes,
  })
}

function triggerReplace() {
  uploadComponentRef.value?.triggerFileInput()
}

function removeImage() {
  imageLoadError.value = false
  fileMeta.value = { url: '', name: '', size: '' }
  emit('update:modelValue', '')
}

watch(activeTab, (tab) => {
  if (tab === 'youtube' && !String(youtubeUrl.value || '').trim() && props.youtubeSourceUrl) {
    const raw = String(props.youtubeSourceUrl).trim()
    if (/(?:youtu\.be\/|youtube(?:-nocookie)?\.com\/|^[a-zA-Z0-9_-]{11}$)/.test(raw)) {
      youtubeUrl.value = raw
    }
  } else if (tab === 'tiktok' && !String(tiktokUrl.value || '').trim() && props.tiktokSourceUrl) {
    const raw = String(props.tiktokSourceUrl).trim()
    if (/(?:tiktok\.com\/)/i.test(raw)) {
      tiktokUrl.value = raw
    }
  }
})

watch(
  () => props.enableYoutubeImport,
  (enabled) => {
    if (!enabled && activeTab.value === 'youtube') {
      activeTab.value = props.modelValue ? 'preview' : 'url'
    }
  },
)

watch(
  () => props.enableTiktokImport,
  (enabled) => {
    if (!enabled && activeTab.value === 'tiktok') {
      activeTab.value = props.modelValue ? 'preview' : 'url'
    }
  },
)

watch(
  [tiktokUrl, activeTab, () => props.enableTiktokImport],
  ([_url, tab, enabled]) => {
    clearTiktokPreviewTimer()
    if (!enabled || tab !== 'tiktok') {
      return
    }
    if (!isValidTiktokUrl.value) {
      tiktokPreviewRequestId += 1
      tiktokPreviewUrl.value = ''
      tiktokPreviewLoading.value = false
      lastPreviewedTiktokUrl = ''
      if (!String(tiktokUrl.value || '').trim()) {
        tiktokError.value = ''
      }
      return
    }
    const normalized = normalizeClientTiktokUrl(tiktokUrl.value)
    if (normalized === lastPreviewedTiktokUrl && (tiktokPreviewUrl.value || tiktokPreviewLoading.value)) {
      return
    }
    tiktokPreviewTimer = setTimeout(() => {
      fetchTiktokPreview(normalized)
    }, 450)
  },
)

watch(cropperOpen, (open) => {
  if (!open) revokeTempObjectUrl()
})

onBeforeUnmount(() => {
  clearTiktokPreviewTimer()
  revokeTempObjectUrl()
})
</script>

<template>
  <div class="space-y-3">
    <!-- Tab bar -->
    <Tabs v-model="activeTab" :tabs="IMAGE_TABS" />

    <!-- Tab 1: URL Gambar -->
    <div v-if="activeTab === 'url'" class="space-y-2">
      <input
        type="text"
        :value="modelValue"
        @input="onUrlInput"
        :placeholder="placeholder"
        class="w-full h-9 rounded-md border border-input bg-background px-3 text-xs font-mono text-foreground focus:outline-none focus:ring-1 focus:ring-ring"
      />
      <div class="flex flex-wrap items-center justify-between gap-2">
        <p class="text-[11px] text-muted-foreground">
          Masukkan URL gambar eksternal atau beralih ke tab <strong>Pratinjau Tampilan</strong> untuk mengunggah file.
        </p>
        <button
          v-if="enableCrop && modelValue"
          type="button"
          @click="openExistingCropOrFocal"
          class="text-[11px] font-semibold text-red-600 hover:underline cursor-pointer"
        >
          Atur Focal Point ({{ normalizedFocal.x }}% · {{ normalizedFocal.y }}%)
        </button>
      </div>
    </div>

    <!-- Tab 3: Ambil Thumbnail dari YouTube -->
    <div v-else-if="activeTab === 'youtube' && enableYoutubeImport" class="space-y-3 rounded-lg border border-border bg-muted/20 p-3.5">
      <div class="space-y-1.5">
        <label for="yt-thumb-url" class="block text-xs font-medium text-foreground">
          Tempel Link Video YouTube
        </label>
        <div class="flex flex-col sm:flex-row gap-2">
          <input
            id="yt-thumb-url"
            v-model="youtubeUrl"
            type="text"
            placeholder="https://www.youtube.com/watch?v=... atau https://youtu.be/..."
            class="flex-1 h-9 rounded-md border border-input bg-background px-3 text-xs font-mono text-foreground focus:outline-none focus:ring-1 focus:ring-ring"
          />
          <button
            type="button"
            data-testid="yt-thumb-import-btn"
            :disabled="!extractedYoutubeId || youtubeImporting"
            @click="importYoutubeThumbnail"
            class="h-9 px-3.5 rounded-md bg-red-600 hover:bg-red-700 disabled:opacity-50 text-white text-xs font-semibold inline-flex items-center justify-center gap-1.5 shrink-0 cursor-pointer transition-colors"
          >
            <IconComponent v-if="youtubeImporting" name="Refresh" :size="14" class="animate-spin" />
            <IconComponent v-else name="Download" :size="14" />
            <span>{{ youtubeImporting ? 'Mengunduh...' : 'Simpan ke Petinjau Tampilan' }}</span>
          </button>
        </div>
        <p class="text-[11px] text-muted-foreground">
          Thumbnail video YouTube otomatis diunduh pada resolusi optimal (16:9 terkompresi WebP agar tetap tajam &amp; efisien) dan disimpan ke server ISF.
        </p>
        <p v-if="youtubeUrl && !extractedYoutubeId" class="text-[11px] text-amber-600 dark:text-amber-400">
          URL YouTube belum dikenali. Pastikan menyertakan ID video 11 karakter (watch?v=..., youtu.be/..., atau shorts/...).
        </p>
        <p v-if="youtubeError" class="text-[11px] text-red-500 font-medium">
          {{ youtubeError }}
        </p>
      </div>

      <div v-if="extractedYoutubeId" class="space-y-2 pt-1">
        <div class="rounded-md overflow-hidden border border-border bg-black/90 max-w-md">
          <img
            :src="youtubePreviewUrl"
            :alt="`Pratinjau Thumbnail YouTube ${extractedYoutubeId}`"
            class="w-full aspect-video object-cover"
            @error="onYoutubePreviewError"
          />
        </div>
      </div>
    </div>

    <!-- Tab 4: Ambil Thumbnail Resmi dari TikTok oEmbed -->
    <div v-else-if="activeTab === 'tiktok' && enableTiktokImport" class="space-y-3 rounded-lg border border-border bg-muted/20 p-3.5">
      <div class="space-y-1.5">
        <label for="tt-thumb-url" class="block text-xs font-medium text-foreground">
          Tempel Link Video TikTok
        </label>
        <div class="flex flex-col sm:flex-row gap-2">
          <input
            id="tt-thumb-url"
            v-model="tiktokUrl"
            type="text"
            placeholder="https://www.tiktok.com/@akun/video/... atau https://vt.tiktok.com/..."
            class="flex-1 h-9 rounded-md border border-input bg-background px-3 text-xs font-mono text-foreground focus:outline-none focus:ring-1 focus:ring-ring"
          />
          <button
            type="button"
            data-testid="tt-thumb-import-btn"
            :disabled="!isValidTiktokUrl || tiktokImporting"
            @click="importTiktokThumbnail"
            class="h-9 px-3.5 rounded-md bg-red-600 hover:bg-red-700 disabled:opacity-50 text-white text-xs font-semibold inline-flex items-center justify-center gap-1.5 shrink-0 cursor-pointer transition-colors"
          >
            <IconComponent v-if="tiktokImporting" name="Refresh" :size="14" class="animate-spin" />
            <IconComponent v-else name="Download" :size="14" />
            <span>{{ tiktokImporting ? 'Mengunduh...' : 'Simpan ke Petinjau Tampilan' }}</span>
          </button>
        </div>
        <p class="text-[11px] text-muted-foreground">
          Thumbnail video TikTok publik diambil resmi lewat TikTok oEmbed API dan disimpan ke server ISF sebagai file lokal.
        </p>
        <p v-if="tiktokUrl && !isValidTiktokUrl" class="text-[11px] text-amber-600 dark:text-amber-400">
          URL TikTok belum valid. Pastikan menggunakan domain resmi tiktok.com (contoh: https://www.tiktok.com/@akun/video/...).
        </p>
        <p v-if="tiktokError" class="text-[11px] text-red-500 font-medium">
          {{ tiktokError }}
        </p>
      </div>

      <div v-if="tiktokPreviewLoading" data-testid="tt-thumb-preview-loading" class="flex items-center gap-2 rounded-md border border-border bg-background/80 px-3 py-2.5 text-xs text-muted-foreground max-w-xs">
        <IconComponent name="Refresh" :size="14" class="animate-spin text-red-500 shrink-0" />
        <span>Mengambil pratinjau thumbnail TikTok...</span>
      </div>

      <div v-else-if="tiktokPreviewUrl" class="space-y-1.5 pt-1">
        <p class="text-[11px] font-medium text-muted-foreground">Pratinjau Thumbnail TikTok:</p>
        <div class="rounded-md overflow-hidden border border-border bg-black/90 max-w-xs inline-block">
          <img
            :src="tiktokPreviewUrl"
            data-testid="tt-thumb-preview"
            alt="Pratinjau Thumbnail TikTok"
            class="max-h-72 w-auto h-auto object-contain block mx-auto"
          />
        </div>
      </div>
    </div>

    <!-- Tab 2: Pratinjau Tampilan & Upload -->
    <div v-else class="space-y-3">
      <div v-if="modelValue && !imageLoadError" class="space-y-2">
        <div class="flex items-center justify-between gap-2">
          <p class="text-[11px] text-muted-foreground font-medium">{{ previewLabel }}:</p>
          <span v-if="showHint" class="text-[10px] text-muted-foreground italic">Arahkan kursor ke gambar untuk mengganti, atur focal point, atau menghapus</span>
        </div>

        <div class="w-full flex flex-col items-center justify-center gap-2 text-center">
          <div
            :class="[
              'relative inline-flex mx-auto rounded-lg overflow-hidden border border-border items-center justify-center shadow-xs group cursor-pointer',
              enableCrop ? 'w-52 aspect-[4/5] bg-muted/40' : 'w-fit max-w-xl',
              aspectClass.includes('max-h-24') ? 'w-24 h-24 max-h-24' : ''
            ]"
          >
            <img
              :src="modelValue"
              alt="Pratinjau Gambar"
              :style="enableCrop ? { objectPosition: tokohFocalPosition(normalizedFocal) } : undefined"
              :class="[
                'block transition duration-300 group-hover:scale-102',
                enableCrop
                  ? 'w-full h-full object-cover'
                  : (aspectClass.includes('max-h-24') ? 'w-full h-full object-contain' : 'object-contain max-w-full w-auto h-auto max-h-80')
              ]"
              @error="imageLoadError = true"
            />

            <!-- Overlay saat hover -->
            <div
              class="absolute inset-0 bg-neutral-950/70 backdrop-blur-xs flex flex-col items-center justify-center gap-2 p-3 opacity-0 group-hover:opacity-100 transition-opacity duration-200"
            >
              <button
                v-if="enableCrop"
                type="button"
                @click.stop="openExistingCropOrFocal"
                class="w-32 inline-flex items-center justify-center gap-1.5 px-3 py-1.5 rounded-md bg-amber-500 text-white text-xs font-semibold shadow hover:bg-amber-600 transition cursor-pointer"
                title="Crop Ulang / Atur Focal Point"
              >
                <IconComponent name="Adjustments" :size="13" />
                <span>Crop / Focal</span>
              </button>
              <div class="flex items-center justify-center gap-1.5">
                <button
                  type="button"
                  @click.stop="triggerReplace"
                  class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-md bg-white text-neutral-900 text-xs font-semibold shadow hover:bg-neutral-100 transition cursor-pointer"
                  title="Ganti Gambar"
                >
                  <IconComponent name="Pencil" :size="13" />
                  <span>Ganti</span>
                </button>
                <button
                  type="button"
                  @click.stop="removeImage"
                  class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-md bg-red-600 text-white text-xs font-semibold shadow hover:bg-red-700 transition cursor-pointer"
                  title="Hapus Gambar"
                >
                  <IconComponent name="Trash" :size="13" />
                  <span>Hapus</span>
                </button>
              </div>
            </div>
          </div>

          <!-- Informasi Nama File, Ukuran & Focal Point -->
          <div
            v-if="displayFileName || displayFileSize || enableCrop"
            data-testid="image-file-meta"
            class="inline-flex max-w-xl mx-auto flex-wrap items-center justify-center gap-x-3 gap-y-1 rounded-md border border-border/80 bg-muted/40 px-3 py-1.5 text-[11px] text-muted-foreground"
          >
            <div v-if="displayFileName" class="flex items-center gap-1.5 min-w-0">
              <IconComponent name="Image" :size="13" class="text-red-500 shrink-0" />
              <span class="font-medium text-foreground truncate max-w-[240px] sm:max-w-md" :title="displayFileName">
                {{ displayFileName }}
              </span>
            </div>
            <span
              v-if="displayFileSize"
              class="font-mono text-[11px] font-semibold text-foreground shrink-0"
            >
              {{ displayFileSize }}
            </span>
            <span
              v-if="enableCrop"
              class="font-mono text-[10.5px] font-semibold text-amber-700 dark:text-amber-300 select-text"
            >
              Focal: {{ normalizedFocal.x }}% · {{ normalizedFocal.y }}%
            </span>
          </div>
        </div>
      </div>

      <!-- Kondisi gambar BELUM ADA atau gagal dimuat -->
      <div v-if="!modelValue || imageLoadError" class="space-y-2">
        <div v-if="imageLoadError" class="p-2.5 rounded-md border border-red-500/20 bg-red-500/5 text-xs text-red-500 flex items-center justify-between">
          <span>Gambar tidak dapat dimuat dari tautan. Silakan unggah gambar baru.</span>
          <button type="button" @click="removeImage" class="font-semibold underline ml-2">Reset</button>
        </div>
        <ImageUpload
          ref="uploadComponentRef"
          :defer-upload="enableCrop"
          @upload="onUpload"
          @select-file="onSelectFileForCrop"
        />
      </div>

      <div v-else class="hidden">
        <ImageUpload
          ref="uploadComponentRef"
          :defer-upload="enableCrop"
          @upload="onUpload"
          @select-file="onSelectFileForCrop"
        />
      </div>
    </div>

    <p v-if="hint" class="text-[11px] text-muted-foreground leading-relaxed">
      {{ hint }}
    </p>

    <ImageCropperModal
      v-if="enableCrop"
      v-model:open="cropperOpen"
      :image-src="cropSourceSrc"
      :file-name="cropSourceName"
      :aspect-width="cropAspectWidth"
      :aspect-height="cropAspectHeight"
      :min-output-width="cropMinWidth"
      :min-output-height="cropMinHeight"
      :focal-point="normalizedFocal"
      :focal-only="cropFocalOnly"
      @confirm="onCropConfirm"
      @update:focal-point="emit('update:focalPoint', $event)"
    />
  </div>
</template>
