<script setup>
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import axios from 'axios'
import Modal from '@/Components/UI/Modal.vue'
import { Button, Label } from '@/Components/UI'
import IconComponent from '@/Components/IconComponent/IconComponent.vue'
import { normalizeFocalPoint } from '@/Utils/tokohFocal'

const props = defineProps({
  open: { type: Boolean, default: false },
  imageSrc: { type: String, default: '' },
  fileName: { type: String, default: 'foto-sosok' },
  aspectWidth: { type: Number, default: 4 },
  aspectHeight: { type: Number, default: 5 },
  minOutputWidth: { type: Number, default: 800 },
  minOutputHeight: { type: Number, default: 1000 },
  focalPoint: { type: Object, default: () => ({ x: 50, y: 18 }) },
  focalOnly: { type: Boolean, default: false },
})

const emit = defineEmits(['update:open', 'confirm', 'update:focalPoint'])

const FRAME_WIDTH = 256
const FRAME_HEIGHT = computed(() => Math.round((FRAME_WIDTH * props.aspectHeight) / props.aspectWidth))

const imgRef = ref(null)
const previewCanvasRef = ref(null)
const naturalW = ref(0)
const naturalH = ref(0)
const zoom = ref(1)
const rotation = ref(0)
const panX = ref(0)
const panY = ref(0)
const dragging = ref(false)
const dragStart = ref({ x: 0, y: 0, panX: 0, panY: 0 })
const outputFormat = ref('webp')
const processing = ref(false)
const errorMsg = ref('')
const loadFailed = ref(false)
const focal = ref(normalizeFocalPoint(props.focalPoint))
const croppedPreviewUrl = ref('')

const simPreviewSrc = computed(() => {
  if (!props.focalOnly && croppedPreviewUrl.value) {
    return croppedPreviewUrl.value
  }
  return props.imageSrc
})

const coverScale = computed(() => {
  if (!naturalW.value || !naturalH.value) return 1
  return Math.max(FRAME_WIDTH / naturalW.value, FRAME_HEIGHT.value / naturalH.value)
})

const currentScale = computed(() => coverScale.value * zoom.value)
const renderedW = computed(() => naturalW.value * currentScale.value)
const renderedH = computed(() => naturalH.value * currentScale.value)

function clampPan(nextX, nextY) {
  const maxOffsetX = Math.max(0, (renderedW.value - FRAME_WIDTH) / 2)
  const maxOffsetY = Math.max(0, (renderedH.value - FRAME_HEIGHT.value) / 2)
  return {
    x: Math.min(maxOffsetX, Math.max(-maxOffsetX, nextX)),
    y: Math.min(maxOffsetY, Math.max(-maxOffsetY, nextY)),
  }
}

watch(
  () => props.open,
  (isOpen) => {
    if (isOpen) {
      errorMsg.value = ''
      loadFailed.value = false
      zoom.value = 1
      rotation.value = 0
      panX.value = 0
      panY.value = 0
      croppedPreviewUrl.value = ''
      focal.value = normalizeFocalPoint(props.focalPoint)
    }
  }
)

watch(zoom, () => {
  const clamped = clampPan(panX.value, panY.value)
  panX.value = clamped.x
  panY.value = clamped.y
  renderLivePreview()
})

watch([panX, panY, focal, rotation], () => {
  renderLivePreview()
}, { deep: true })

function onImageLoad() {
  const el = imgRef.value
  if (!el) return
  naturalW.value = el.naturalWidth || 0
  naturalH.value = el.naturalHeight || 0
  loadFailed.value = false
  const maxY = Math.max(0, (renderedH.value - FRAME_HEIGHT.value) / 2)
  panX.value = 0
  panY.value = maxY > 0 ? Math.min(maxY, maxY * 0.5) : 0
  renderLivePreview()
}

function startDrag(e) {
  if (props.focalOnly) return
  dragging.value = true
  dragStart.value = {
    x: e.clientX,
    y: e.clientY,
    panX: panX.value,
    panY: panY.value,
  }
  window.addEventListener('pointermove', onPointerMove)
  window.addEventListener('pointerup', stopDrag)
}

function onPointerMove(e) {
  if (!dragging.value) return
  const dx = e.clientX - dragStart.value.x
  const dy = e.clientY - dragStart.value.y
  const clamped = clampPan(dragStart.value.panX + dx, dragStart.value.panY + dy)
  panX.value = clamped.x
  panY.value = clamped.y
}

function stopDrag() {
  dragging.value = false
  if (typeof window !== 'undefined') {
    window.removeEventListener('pointermove', onPointerMove)
    window.removeEventListener('pointerup', stopDrag)
  }
}

function onWheelZoom(e) {
  if (props.focalOnly) return
  const delta = e.deltaY < 0 ? 0.1 : -0.1
  zoom.value = Number(Math.min(3, Math.max(1, zoom.value + delta)).toFixed(2))
}

function resetCrop() {
  zoom.value = 1
  rotation.value = 0
  const maxY = Math.max(0, (naturalH.value * coverScale.value - FRAME_HEIGHT.value) / 2)
  panX.value = 0
  panY.value = maxY > 0 ? Math.min(maxY, maxY * 0.5) : 0
  focal.value = { x: 50, y: 18 }
}

function rotateBy(delta) {
  let next = rotation.value + delta
  if (next > 180) next -= 360
  if (next < -180) next += 360
  rotation.value = next
}

function setFocalPreset(x, y) {
  focal.value = { x, y }
}

function onFocalPadClick(e) {
  const rect = e.currentTarget.getBoundingClientRect()
  if (!rect.width || !rect.height) return
  const x = Math.round(((e.clientX - rect.left) / rect.width) * 100)
  const y = Math.round(((e.clientY - rect.top) / rect.height) * 100)
  focal.value = normalizeFocalPoint({ x, y })
}

function computeCropRect() {
  if (!naturalW.value || !naturalH.value) return { sx: 0, sy: 0, sw: 800, sh: 1000 }
  const scale = currentScale.value
  const imgLeft = FRAME_WIDTH / 2 - renderedW.value / 2 + panX.value
  const imgTop = FRAME_HEIGHT.value / 2 - renderedH.value / 2 + panY.value
  const sx = Math.max(0, -imgLeft / scale)
  const sy = Math.max(0, -imgTop / scale)
  const sw = Math.min(naturalW.value - sx, FRAME_WIDTH / scale)
  const sh = Math.min(naturalH.value - sy, FRAME_HEIGHT.value / scale)
  return { sx, sy, sw, sh }
}

const estimatedOutput = computed(() => {
  const { sw } = computeCropRect()
  const outW = Math.max(props.minOutputWidth, Math.min(1200, Math.round(sw || props.minOutputWidth)))
  const outH = Math.round((outW * props.aspectHeight) / props.aspectWidth)
  return { width: outW, height: outH }
})

function drawTransformedCrop(ctx, img, targetW, targetH) {
  const outScale = targetW / FRAME_WIDTH
  ctx.save()
  ctx.translate((FRAME_WIDTH / 2 + panX.value) * outScale, (FRAME_HEIGHT.value / 2 + panY.value) * outScale)
  if (rotation.value !== 0) {
    ctx.rotate((rotation.value * Math.PI) / 180)
  }
  const dw = renderedW.value * outScale
  const dh = renderedH.value * outScale
  ctx.drawImage(img, -dw / 2, -dh / 2, dw, dh)
  ctx.restore()
}

function renderLivePreview() {
  if (props.focalOnly) return
  const canvas = previewCanvasRef.value
  const img = imgRef.value
  if (!canvas || !img || !naturalW.value || !naturalH.value || loadFailed.value) return
  const ctx = canvas.getContext('2d')
  if (!ctx) return
  ctx.clearRect(0, 0, canvas.width, canvas.height)
  try {
    ctx.fillStyle = '#171717'
    ctx.fillRect(0, 0, canvas.width, canvas.height)
    drawTransformedCrop(ctx, img, canvas.width, canvas.height)
    croppedPreviewUrl.value = canvas.toDataURL('image/jpeg', 0.72)
  } catch {
    croppedPreviewUrl.value = ''
  }
}

const imageTransformStyle = computed(() => ({
  width: `${renderedW.value}px`,
  height: `${renderedH.value}px`,
  left: `${FRAME_WIDTH / 2 - renderedW.value / 2 + panX.value}px`,
  top: `${FRAME_HEIGHT.value / 2 - renderedH.value / 2 + panY.value}px`,
  transform: rotation.value !== 0 ? `rotate(${rotation.value}deg)` : undefined,
  transformOrigin: 'center center',
}))

async function handleApplyCrop() {
  errorMsg.value = ''
  if (props.focalOnly) {
    emit('update:focalPoint', { ...focal.value })
    emit('update:open', false)
    return
  }

  const img = imgRef.value
  if (!img || !naturalW.value || !naturalH.value) {
    errorMsg.value = 'Gambar belum siap diproses.'
    return
  }

  processing.value = true
  try {
    const outW = estimatedOutput.value.width
    const outH = estimatedOutput.value.height

    const outCanvas = document.createElement('canvas')
    outCanvas.width = outW
    outCanvas.height = outH
    const ctx = outCanvas.getContext('2d')
    if (!ctx) throw new Error('Canvas tidak didukung browser.')

    ctx.fillStyle = '#ffffff'
    ctx.fillRect(0, 0, outW, outH)
    drawTransformedCrop(ctx, img, outW, outH)

    const mimeType = outputFormat.value === 'jpg' ? 'image/jpeg' : 'image/webp'
    const ext = outputFormat.value === 'jpg' ? 'jpg' : 'webp'

    const toBlobWithLimit = async (quality) =>
      new Promise((resolve) => outCanvas.toBlob(resolve, mimeType, quality))

    let blob = await toBlobWithLimit(0.9)
    if (blob && blob.size > 2.9 * 1024 * 1024) {
      blob = await toBlobWithLimit(0.78)
    }
    if (!blob) {
      throw new Error('Gagal merender hasil crop. Gunakan tab URL atau unggah file lokal.')
    }

    const baseName = String(props.fileName || 'foto-sosok').replace(/\.[^.]+$/, '')
    const uploadFile = new File([blob], `${baseName}.${ext}`, { type: mimeType })
    const formData = new FormData()
    formData.append('image', uploadFile)
    formData.append('format', outputFormat.value)

    const res = await axios.post('/api/cms/media/upload', formData, {
      headers: {
        'Content-Type': 'multipart/form-data',
        'X-Requested-With': 'XMLHttpRequest',
      },
    })

    if (!res.data?.url) {
      throw new Error('Server tidak mengembalikan URL hasil unggahan.')
    }

    emit('confirm', {
      url: res.data.url,
      name: `${baseName}.${ext}`,
      size: res.data.size || `${Math.max(1, Math.round(blob.size / 1024))} KB`,
      sizeBytes: res.data.size_bytes ?? blob.size,
      focalPoint: { ...focal.value },
      width: outW,
      height: outH,
    })
    emit('update:open', false)
  } catch (err) {
    errorMsg.value = err?.response?.data?.message || err?.message || 'Gagal memproses crop gambar.'
  } finally {
    processing.value = false
  }
}

onBeforeUnmount(stopDrag)
</script>

<template>
  <Modal
    :open="open"
    @update:open="emit('update:open', $event)"
    :title="focalOnly ? 'Atur Focal Point Foto Sosok' : 'Crop & Atur Focal Point Foto Profil (4:5)'"
    :description="focalOnly
      ? 'Klik area wajah atau bagian atas kepala pada foto agar potongan thumbnail tabel dan kartu tidak terpotong.'
      : 'Sesuaikan bingkai 4:5 (min. 800×1000 px) dan klik titik wajah pada pratinjau agar thumbnail grid dan tabel tidak terpotong.'"
    :content-class="focalOnly ? 'max-w-2xl w-[95vw]' : 'max-w-4xl w-[95vw]'"
  >
    <div class="grid grid-cols-1 md:grid-cols-12 gap-5 items-start min-w-0 py-1">
      <!-- Kiri: Area Crop Interaktif (mode crop) / Area Klik Focal Point (mode focalOnly) -->
      <div class="md:col-span-5 flex flex-col items-center space-y-2.5 min-w-0">
        <div
          class="relative overflow-hidden rounded-lg border-2 border-red-500/80 bg-neutral-950 select-none shadow-md shrink-0"
          :class="focalOnly ? 'cursor-crosshair' : 'cursor-grab active:cursor-grabbing'"
          :style="{ width: `${FRAME_WIDTH}px`, height: `${FRAME_HEIGHT}px` }"
          @pointerdown="startDrag"
          @wheel.prevent="onWheelZoom"
          @click="focalOnly ? onFocalPadClick($event) : null"
        >
          <img
            v-if="imageSrc && !loadFailed"
            ref="imgRef"
            :src="imageSrc"
            :crossorigin="focalOnly ? undefined : 'anonymous'"
            alt="Area crop foto"
            draggable="false"
            class="select-none"
            :class="focalOnly ? 'w-full h-full object-cover' : 'absolute max-w-none pointer-events-none'"
            :style="focalOnly
              ? { objectPosition: `${focal.x}% ${focal.y}%` }
              : imageTransformStyle"
            @load="onImageLoad"
            @error="loadFailed = true"
          />

          <span
            v-if="focalOnly && !loadFailed"
            class="pointer-events-none absolute w-4 h-4 -ml-2 -mt-2 rounded-full border-2 border-white bg-red-600/85 shadow"
            :style="{ left: `${focal.x}%`, top: `${focal.y}%` }"
          ></span>

          <!-- Rule of thirds + Garis bantu area aman kepala -->
          <div class="pointer-events-none absolute inset-0 grid grid-cols-3 grid-rows-3">
            <div v-for="n in 9" :key="n" class="border border-white/15"></div>
          </div>
          <div
            class="pointer-events-none absolute left-0 right-0 border-t border-dashed border-amber-400/75 flex justify-end px-1.5"
            style="top: 16%"
          >
            <span class="bg-black/60 text-amber-300 text-[9px] font-semibold px-1 rounded -mt-2.5">
              Area Aman Kepala
            </span>
          </div>
        </div>

        <!-- Koordinat & instruksi di bawah frame -->
        <p v-if="focalOnly" class="text-[11px] font-mono font-semibold text-muted-foreground text-center">
          Klik titik pada foto • Focal: {{ focal.x }}% · {{ focal.y }}%
        </p>

        <!-- Kontrol Zoom & Reset (hanya mode crop) -->
        <div v-else class="w-full max-w-[256px] space-y-1.5">
          <div class="flex items-center justify-between gap-2 text-xs">
            <Label class="text-[11px] font-semibold text-muted-foreground">Zoom: {{ zoom.toFixed(2) }}x</Label>
            <button
              type="button"
              @click="resetCrop"
              class="text-[11px] font-medium text-red-600 hover:underline cursor-pointer"
            >
              Reset Posisi
            </button>
          </div>
          <input
            v-model.number="zoom"
            type="range"
            min="1"
            max="3"
            step="0.05"
            aria-label="Zoom crop"
            class="w-full accent-red-600 cursor-pointer"
          />
          <div class="pt-1 space-y-1">
            <div class="flex items-center justify-between gap-2 text-xs">
              <Label class="text-[11px] font-semibold text-muted-foreground">Rotasi: {{ rotation }}°</Label>
              <div class="flex items-center gap-1">
                <button
                  type="button"
                  @click="rotateBy(-90)"
                  class="px-1.5 py-0.5 text-[10.5px] rounded border border-border bg-background hover:bg-accent cursor-pointer"
                  title="Putar 90° kiri"
                >
                  -90°
                </button>
                <button
                  type="button"
                  @click="rotateBy(90)"
                  class="px-1.5 py-0.5 text-[10.5px] rounded border border-border bg-background hover:bg-accent cursor-pointer"
                  title="Putar 90° kanan"
                >
                  +90°
                </button>
              </div>
            </div>
            <input
              v-model.number="rotation"
              type="range"
              min="-180"
              max="180"
              step="1"
              aria-label="Rotasi crop"
              class="w-full accent-red-600 cursor-pointer"
            />
          </div>
          <p class="text-[10.5px] text-muted-foreground text-center leading-snug">
            Seret gambar untuk menggeser posisi, scroll/geser slider untuk zoom dan rotasi.
          </p>
        </div>
      </div>

      <!-- Kanan: Preview Hasil, Simulasi Thumbnail & Format Output -->
      <div class="md:col-span-7 space-y-3.5 min-w-0">
        <div class="rounded-lg border border-border bg-muted/30 p-4 space-y-3.5">
          <div class="flex flex-wrap items-center justify-between gap-2 border-b border-border/60 pb-2">
            <span class="text-xs font-semibold text-foreground">
              {{ focalOnly ? 'Simulasi Tampilan & Preset Focal Point' : 'Preview Hasil & Focal Point' }}
            </span>
            <span class="text-[10.5px] font-mono text-muted-foreground">
              {{ focalOnly ? `Focal: ${focal.x}% · ${focal.y}%` : `${estimatedOutput.width} × ${estimatedOutput.height} px` }}
            </span>
          </div>

          <div class="flex flex-col sm:flex-row items-start gap-4">
            <!-- Preview Hasil Crop 4:5 (hanya saat mode crop; saat focalOnly, frame kiri sudah interaktif) -->
            <div v-if="!focalOnly" class="space-y-1.5 shrink-0">
              <div class="text-[10.5px] font-medium text-muted-foreground">Klik titik wajah:</div>
              <div
                @click="onFocalPadClick"
                title="Klik untuk memindahkan titik fokus (focal point)"
                class="relative w-28 aspect-[4/5] rounded-md overflow-hidden border border-border bg-neutral-900 cursor-crosshair shadow-xs"
              >
                <canvas
                  ref="previewCanvasRef"
                  width="224"
                  height="280"
                  class="w-full h-full block"
                />
                <span
                  class="pointer-events-none absolute w-4 h-4 -ml-2 -mt-2 rounded-full border-2 border-white bg-red-600/85 shadow"
                  :style="{ left: `${focal.x}%`, top: `${focal.y}%` }"
                ></span>
              </div>
              <div class="text-[10.5px] font-mono text-muted-foreground text-center">
                Focal: {{ focal.x }}% · {{ focal.y }}%
              </div>
            </div>

            <!-- Simulasi Thumbnail Tabel / Card Sosok / Detail -->
            <div class="space-y-3 flex-1 min-w-0 w-full">
              <div class="space-y-1.5">
                <div class="text-[10.5px] font-medium text-muted-foreground">Simulasi Card Sosok, Detail &amp; Tabel:</div>
                <div class="flex flex-wrap items-end gap-3.5">
                  <div class="space-y-1 text-center">
                    <div class="relative w-14 aspect-[4/5] rounded overflow-hidden border border-border bg-muted mx-auto">
                      <img
                        v-if="simPreviewSrc"
                        :src="simPreviewSrc"
                        alt="Tabel 4:5"
                        class="absolute inset-0 w-full h-full object-cover"
                        :style="{ objectPosition: `${focal.x}% ${focal.y}%` }"
                      />
                    </div>
                    <span class="text-[10px] text-muted-foreground block">Tabel 4:5</span>
                  </div>
                  <div class="space-y-1 text-center">
                    <div class="w-14 rounded overflow-hidden border border-border bg-background mx-auto shadow-2xs">
                      <div class="relative w-full aspect-square bg-muted overflow-hidden">
                        <img
                          v-if="simPreviewSrc"
                          :src="simPreviewSrc"
                          alt="Card Sosok 1:1"
                          class="absolute inset-0 w-full h-full object-cover"
                          :style="{ objectPosition: `${focal.x}% ${focal.y}%` }"
                        />
                        <span class="absolute top-0.5 left-0.5 rounded bg-white/90 px-1 py-0.2 text-[5.5px] font-bold uppercase text-neutral-900">
                          Sosok
                        </span>
                      </div>
                      <div class="px-1 py-0.5 space-y-0.5 bg-card">
                        <div class="h-0.5 w-4/5 rounded bg-foreground/70"></div>
                        <div class="h-0.5 w-3/5 rounded bg-muted-foreground/40"></div>
                      </div>
                    </div>
                    <span class="text-[10px] font-medium text-foreground block">Card Sosok</span>
                  </div>
                  <div class="space-y-1 text-center">
                    <div class="relative w-14 aspect-[4/5] rounded overflow-hidden border border-border bg-muted mx-auto">
                      <img
                        v-if="simPreviewSrc"
                        :src="simPreviewSrc"
                        alt="Detail 4:5"
                        class="absolute inset-0 w-full h-full object-cover"
                        :style="{ objectPosition: `${focal.x}% ${focal.y}%` }"
                      />
                    </div>
                    <span class="text-[10px] text-muted-foreground block">Detail 4:5</span>
                  </div>
                  <div class="space-y-1 text-center">
                    <div class="relative w-14 aspect-square rounded-md overflow-hidden border border-border bg-muted mx-auto">
                      <img
                        v-if="simPreviewSrc"
                        :src="simPreviewSrc"
                        alt="Thumb 1:1"
                        class="absolute inset-0 w-full h-full object-cover"
                        :style="{ objectPosition: `${focal.x}% ${focal.y}%` }"
                      />
                    </div>
                    <span class="text-[10px] text-muted-foreground block">Grid 1:1</span>
                  </div>
                </div>
              </div>

              <div class="space-y-1.5 pt-2 border-t border-border/50">
                <div class="text-[10.5px] font-medium text-muted-foreground">Preset Cepat:</div>
                <div class="flex flex-wrap gap-1.5">
                  <button
                    type="button"
                    @click="setFocalPreset(50, 18)"
                    class="px-2.5 py-1 rounded border border-border bg-background hover:bg-accent text-[10.5px] font-medium cursor-pointer"
                  >
                    Atas-Tengah (Kepala)
                  </button>
                  <button
                    type="button"
                    @click="setFocalPreset(50, 35)"
                    class="px-2.5 py-1 rounded border border-border bg-background hover:bg-accent text-[10.5px] font-medium cursor-pointer"
                  >
                    Wajah Tengah
                  </button>
                  <button
                    type="button"
                    @click="setFocalPreset(50, 50)"
                    class="px-2.5 py-1 rounded border border-border bg-background hover:bg-accent text-[10.5px] font-medium cursor-pointer"
                  >
                    Center
                  </button>
                </div>
              </div>
            </div>
          </div>
        </div>

        <!-- Format Output Selector -->
        <div v-if="!focalOnly" class="rounded-lg border border-border bg-card p-3.5 space-y-2">
          <Label class="text-xs font-semibold">Format Output Hasil Crop</Label>
          <div class="grid grid-cols-2 gap-2.5">
            <label
              :class="[
                'flex items-center gap-2 rounded-md border px-3 py-2 text-xs cursor-pointer transition',
                outputFormat === 'webp' ? 'border-red-500 bg-red-500/5 font-semibold' : 'border-border'
              ]"
            >
              <input type="radio" v-model="outputFormat" value="webp" class="accent-red-600" />
              <span>WebP (Ringan)</span>
            </label>
            <label
              :class="[
                'flex items-center gap-2 rounded-md border px-3 py-2 text-xs cursor-pointer transition',
                outputFormat === 'jpg' ? 'border-red-500 bg-red-500/5 font-semibold' : 'border-border'
              ]"
            >
              <input type="radio" v-model="outputFormat" value="jpg" class="accent-red-600" />
              <span>JPG (Standar)</span>
            </label>
          </div>
        </div>

        <p v-if="errorMsg" class="text-xs text-red-500 font-medium">
          {{ errorMsg }}
        </p>
      </div>
    </div>

    <template #footer>
      <Button
        type="button"
        variant="outline"
        size="sm"
        @click="emit('update:open', false)"
      >
        Batal
      </Button>
      <Button
        type="button"
        size="sm"
        :disabled="processing || loadFailed"
        class="bg-red-600 hover:bg-red-700 text-white"
        @click="handleApplyCrop"
      >
        <IconComponent v-if="processing" name="Refresh" :size="14" class="mr-1.5 animate-spin" />
        <span>{{ processing ? 'Mengunggah...' : (focalOnly ? 'Simpan Focal Point' : 'Terapkan & Unggah Crop (4:5)') }}</span>
      </Button>
    </template>
  </Modal>
</template>
