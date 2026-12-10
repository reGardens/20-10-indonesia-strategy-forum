<script setup>
import { ref, computed, onMounted } from 'vue'
import { Head } from '@inertiajs/vue3'
import CmsLayout from '@/Layouts/CmsLayout.vue'
import { footerService, errorMessage } from '@/api/services/isfCmsService'
import { alertSuccess, alertError, confirmAction } from '@/Composables/useAlert'
import LoadingIndicator from '@/Pages/Cms/components/shared/LoadingIndicator.vue'
import ErrorMessage from '@/Pages/Cms/components/shared/ErrorMessage.vue'
import {
  Button,
  Card,
  CardHeader,
  CardTitle,
  CardDescription,
  CardContent,
  Input,
  Label,
  RichTextEditor,
} from '@/Components/UI'
import IconComponent from '@/Components/IconComponent/IconComponent.vue'

defineOptions({ layout: CmsLayout })

const loading = ref(true)
const loadError = ref('')
const saving = ref(false)
const activeTab = ref('syarat-ketentuan') // 'syarat-ketentuan' | 'privacy-policy' | 'contact-us'

const DEFAULT_FORM = {
  terms_conditions: '<h2>1. Ketentuan Umum</h2><p>Selamat datang di <strong>Indonesia Strategy Forum (ISF)</strong>. Dengan mengakses dan menggunakan portal ini, Anda menyatakan setuju untuk terikat pada Syarat dan Ketentuan penggunaan yang berlaku.</p><h2>2. Hak Kekayaan Intelektual</h2><p>Seluruh materi publikasi, analisis kebijakan, infografik, basis data peraturan, dan dokumentasi di situs ini dilindungi hak cipta. Pengutipan materi untuk kepentingan akademis dan non-komersial wajib menyertakan atribusi sumber resmi ISF.</p><h2>3. Penafian Tanggung Jawab</h2><p>Informasi dan analisis yang disajikan bertujuan sebagai referensi strategis dan edukasi publik, serta bukan merupakan nasihat hukum atau investasi resmi.</p>',
  privacy_policy: '<h2>1. Kebijakan Privasi ISF</h2><p><strong>Indonesia Strategy Forum (ISF)</strong> berkomitmen penuh menjaga kerahasiaan dan keamanan data pribadi seluruh pembaca, anggota portal, dan mitra institusi.</p><h2>2. Data yang Dikumpulkan</h2><p>Kami hanya mengumpulkan data yang diberikan secara sadar oleh pengguna, seperti nama, kontak surat elektronik (email), instansi, dan sektor kerja saat melakukan registrasi akun anggota atau berlangganan buletin.</p><h2>3. Penggunaan & Keamanan Informasi</h2><p>Data yang dihimpun digunakan semata-mata untuk kebutuhan autentikasi layanan, pengiriman briefing kebijakan berkala, dan peningkatan kualitas konten analitik. Kami tidak memperjualbelikan data pribadi kepada pihak ketiga.</p>',
  contact_phone: '+62 812-3456-7890',
  whatsapp_label: 'Contact Us',
  whatsapp_message: 'Halo Tim Indonesia Strategy Forum (ISF), saya ingin menghubungi redaksi / berkonsultasi.',
}

const form = ref(JSON.parse(JSON.stringify(DEFAULT_FORM)))

const whatsappPreviewUrl = computed(() => {
  const digits = String(form.value.contact_phone || '').replace(/\D+/g, '')
  if (!digits) return ''
  const normalized = digits.startsWith('0') ? `62${digits.slice(1)}` : digits
  const msg = String(form.value.whatsapp_message || '').trim()
  return msg
    ? `https://wa.me/${normalized}?text=${encodeURIComponent(msg)}`
    : `https://wa.me/${normalized}`
})

async function fetchFooter() {
  loading.value = true
  loadError.value = ''
  try {
    const data = await footerService.get()
    if (data) {
      form.value = {
        terms_conditions: data.terms_conditions ?? DEFAULT_FORM.terms_conditions,
        privacy_policy: data.privacy_policy ?? DEFAULT_FORM.privacy_policy,
        contact_phone: data.contact_phone ?? DEFAULT_FORM.contact_phone,
        whatsapp_label: data.whatsapp_label ?? DEFAULT_FORM.whatsapp_label,
        whatsapp_message: data.whatsapp_message ?? DEFAULT_FORM.whatsapp_message,
      }
    }
  } catch (err) {
    loadError.value = errorMessage(err, 'Gagal memuat dokumen footer.')
  } finally {
    loading.value = false
  }
}

async function handleSave() {
  saving.value = true
  try {
    await footerService.update(form.value)
    alertSuccess('Pengaturan footer & Contact Us berhasil disimpan.')
  } catch (err) {
    alertError(errorMessage(err, 'Gagal menyimpan pengaturan footer.'))
  } finally {
    saving.value = false
  }
}

async function handleResetDefault() {
  const confirmed = await confirmAction({
    title: 'Reset Dokumen Legalitas',
    text: 'Kembalikan teks naskah ke template default ISF? Perubahan yang belum disimpan akan digantikan.',
    confirmText: 'Ya, Reset ke Default',
  })
  if (confirmed) {
    form.value = JSON.parse(JSON.stringify(DEFAULT_FORM))
    alertSuccess('Formulir telah dikembalikan ke template default.')
  }
}

onMounted(() => {
  fetchFooter()
})
</script>

<template>
  <Head title="Kelola Footer — Indonesia Strategy Forum" />

  <div class="p-4 sm:p-6 space-y-6 w-full">
    <!-- Header Standar CMS -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 pb-4 border-b border-border">
      <div>
        <h1 class="text-xl sm:text-2xl font-bold tracking-tight text-foreground flex items-center gap-2">
          <IconComponent name="LayoutBottombar" :size="22" class="text-red-500 shrink-0" />
          Kelola Footer
        </h1>
        <p class="text-xs text-muted-foreground mt-0.5">
          Kelola dokumen hukum footer dan tombol Contact Us (WhatsApp) untuk landing page publik.
        </p>
      </div>

      <div class="flex flex-wrap items-center gap-2 shrink-0">
        <Button
          variant="outline"
          size="sm"
          class="text-xs h-8 px-2.5 sm:h-9 sm:px-3"
          :disabled="saving || loading"
          @click="handleResetDefault"
        >
          <IconComponent name="Refresh" :size="14" class="mr-1.5" />
          Reset Default
        </Button>
        <Button
          class="bg-red-600 hover:bg-red-700 text-white text-xs font-semibold h-8 px-3 sm:h-9 sm:px-4 shadow-sm"
          :disabled="saving || loading"
          @click="handleSave"
        >
          <IconComponent
            v-if="saving"
            name="Refresh"
            :size="14"
            class="mr-1.5 animate-spin"
          />
          <IconComponent
            v-else
            name="DeviceFloppy"
            :size="14"
            class="mr-1.5"
          />
          {{ saving ? 'Menyimpan...' : 'Simpan Perubahan' }}
        </Button>
      </div>
    </div>

    <!-- Loading / Error States -->
    <LoadingIndicator v-if="loading" text="Memuat dokumen footer..." />
    <ErrorMessage v-else-if="loadError" :message="loadError" @retry="fetchFooter" />

    <!-- Content Tabs -->
    <div v-else class="space-y-6">
      <!-- Tab Navigation -->
      <div class="flex border-b border-border gap-2 overflow-x-auto pb-0">
        <button
          type="button"
          @click="activeTab = 'syarat-ketentuan'"
          class="flex items-center gap-2 px-4 py-2.5 text-xs font-semibold border-b-2 transition-all -mb-px shrink-0"
          :class="
            activeTab === 'syarat-ketentuan'
              ? 'border-red-600 text-red-600 dark:text-red-400 font-semibold'
              : 'border-transparent text-muted-foreground hover:text-foreground'
          "
        >
          <IconComponent name="FileText" :size="15" />
          <span>Syarat &amp; Ketentuan</span>
        </button>

        <button
          type="button"
          @click="activeTab = 'privacy-policy'"
          class="flex items-center gap-2 px-4 py-2.5 text-xs font-semibold border-b-2 transition-all -mb-px shrink-0"
          :class="
            activeTab === 'privacy-policy'
              ? 'border-red-600 text-red-600 dark:text-red-400 font-semibold'
              : 'border-transparent text-muted-foreground hover:text-foreground'
          "
        >
          <IconComponent name="ShieldLock" :size="15" />
          <span>Kebijakan Privasi</span>
        </button>

        <button
          type="button"
          @click="activeTab = 'contact-us'"
          class="flex items-center gap-2 px-4 py-2.5 text-xs font-semibold border-b-2 transition-all -mb-px shrink-0"
          :class="
            activeTab === 'contact-us'
              ? 'border-red-600 text-red-600 dark:text-red-400 font-semibold'
              : 'border-transparent text-muted-foreground hover:text-foreground'
          "
        >
          <IconComponent name="Phone" :size="15" />
          <span>Contact Us (WhatsApp)</span>
        </button>
      </div>

      <!-- Tab 1: Syarat & Ketentuan -->
      <div v-show="activeTab === 'syarat-ketentuan'" class="space-y-4">
        <Card class="border border-border/80 shadow-xs">
          <CardHeader class="pb-3 flex flex-row items-center justify-between">
            <div>
              <CardTitle class="text-base font-semibold">Naskah Syarat &amp; Ketentuan</CardTitle>
              <CardDescription class="text-xs">
                Dokumen legalitas syarat dan ketentuan penggunaan portal yang dapat dibaca publik pada halaman /syarat-ketentuan.
              </CardDescription>
            </div>
            <a
              href="/syarat-ketentuan"
              target="_blank"
              class="text-xs text-red-600 hover:text-red-700 dark:text-red-400 font-medium inline-flex items-center gap-1"
            >
              <span>Buka Halaman Publik</span>
              <IconComponent name="ExternalLink" :size="12" />
            </a>
          </CardHeader>
          <CardContent class="space-y-3">
            <RichTextEditor
              v-model="form.terms_conditions"
              placeholder="Tuliskan naskah lengkap syarat & ketentuan penggunaan di sini..."
            />
          </CardContent>
        </Card>
      </div>

      <!-- Tab 2: Kebijakan Privasi -->
      <div v-show="activeTab === 'privacy-policy'" class="space-y-4">
        <Card class="border border-border/80 shadow-xs">
          <CardHeader class="pb-3 flex flex-row items-center justify-between">
            <div>
              <CardTitle class="text-base font-semibold">Naskah Kebijakan Privasi (Privacy Policy)</CardTitle>
              <CardDescription class="text-xs">
                Dokumen perlindungan data pribadi dan privasi pengunjung yang dapat dibaca publik pada halaman /privacy-policy.
              </CardDescription>
            </div>
            <a
              href="/privacy-policy"
              target="_blank"
              class="text-xs text-red-600 hover:text-red-700 dark:text-red-400 font-medium inline-flex items-center gap-1"
            >
              <span>Buka Halaman Publik</span>
              <IconComponent name="ExternalLink" :size="12" />
            </a>
          </CardHeader>
          <CardContent class="space-y-3">
            <RichTextEditor
              v-model="form.privacy_policy"
              placeholder="Tuliskan naskah lengkap kebijakan privasi dan perlindungan data di sini..."
            />
          </CardContent>
        </Card>
      </div>

      <!-- Tab 3: Contact Us (WhatsApp) -->
      <div v-show="activeTab === 'contact-us'" class="space-y-4">
        <Card class="border border-border/80 shadow-xs">
          <CardHeader class="pb-3">
            <CardTitle class="text-base font-semibold">Tombol Contact Us (WhatsApp) di Footer</CardTitle>
            <CardDescription class="text-xs">
              Pengaturan nomor WhatsApp dan pesan pembuka otomatis ketika pengunjung mengklik tombol Contact Us di footer landing page.
            </CardDescription>
          </CardHeader>
          <CardContent class="space-y-4">
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
              <div class="space-y-1.5">
                <Label for="contact_phone" class="text-xs font-medium">Nomor WhatsApp *</Label>
                <Input
                  id="contact_phone"
                  v-model="form.contact_phone"
                  placeholder="Contoh: +62 812-3456-7890 atau 6281234567890"
                  class="h-9 text-xs font-mono"
                />
                <p class="text-[11px] text-muted-foreground">
                  Gunakan format internasional (628...) atau awalan 08... yang akan otomatis dinormalisasi ke tautan wa.me.
                </p>
              </div>
              <div class="space-y-1.5">
                <Label for="whatsapp_label" class="text-xs font-medium">Label Tombol</Label>
                <Input
                  id="whatsapp_label"
                  v-model="form.whatsapp_label"
                  placeholder="Contact Us"
                  class="h-9 text-xs"
                />
                <p class="text-[11px] text-muted-foreground">
                  Teks yang tampil pada tombol WhatsApp di footer (default: Contact Us).
                </p>
              </div>
            </div>

            <div class="space-y-1.5">
              <Label for="whatsapp_message" class="text-xs font-medium">Pesan Pembuka Otomatis (Opsional)</Label>
              <textarea
                id="whatsapp_message"
                v-model="form.whatsapp_message"
                rows="3"
                placeholder="Halo Tim Indonesia Strategy Forum (ISF)..."
                class="w-full rounded-md border border-input bg-background px-3 py-2 text-xs text-foreground shadow-sm placeholder:text-muted-foreground focus-visible:outline-none focus-visible:ring-1 focus-visible:ring-ring"
              ></textarea>
            </div>

            <div v-if="whatsappPreviewUrl" class="rounded-lg border border-border bg-muted/30 p-3 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
              <div class="min-w-0">
                <p class="text-[11px] font-semibold text-foreground">Pratinjau Tautan WhatsApp:</p>
                <p class="text-[11px] font-mono text-muted-foreground truncate">{{ whatsappPreviewUrl }}</p>
              </div>
              <a
                :href="whatsappPreviewUrl"
                target="_blank"
                rel="noopener noreferrer"
                class="inline-flex items-center gap-1.5 rounded-md bg-emerald-600 hover:bg-emerald-700 text-white px-3 py-1.5 text-xs font-semibold shrink-0 transition-colors"
              >
                <IconComponent name="ExternalLink" :size="13" />
                <span>Uji Tautan WA</span>
              </a>
            </div>
          </CardContent>
        </Card>
      </div>
    </div>
  </div>
</template>
