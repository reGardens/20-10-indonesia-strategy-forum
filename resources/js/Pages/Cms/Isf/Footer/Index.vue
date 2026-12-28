<script setup>
import { ref, computed, onMounted } from 'vue'
import { Head } from '@inertiajs/vue3'
import CmsLayout from '@/Layouts/CmsLayout.vue'
import { footerService, errorMessage } from '@/api/services/isfCmsService'
import { alertSuccess, alertError } from '@/Composables/useAlert'
import { useFeaturePermission } from '@/Composables/useFeaturePermission'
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
import { blockNonNumericKeydown, handleNumericInput, sanitizeDigitsOnly } from '@/Utils/phoneValidation'

defineOptions({ layout: CmsLayout })

const props = defineProps({
  section: {
    type: String,
    default: 'tentang-isf',
  },
})

const { canEdit } = useFeaturePermission('pengaturan_halaman')

const loading = ref(true)
const loadError = ref('')
const saving = ref(false)

const SECTION_META = {
  'tentang-isf': {
    title: 'Tentang ISF',
    icon: 'InfoCircle',
    field: 'tentang_isf',
    cardTitle: 'Naskah Halaman Tentang ISF',
    cardDescription: 'Profil lembaga, visi & misi, dan fokus kajian strategis ISF yang tampil pada halaman publik /tentang-isf.',
    headerDescription: 'Kelola profil lembaga dan isi halaman Tentang ISF untuk landing page publik.',
    publicUrl: '/tentang-isf',
    placeholder: 'Tuliskan profil lengkap Indonesia Strategy Forum (ISF)...',
  },
  'dewan-pakar': {
    title: 'Dewan Pakar',
    icon: 'Users',
    field: 'dewan_pakar',
    cardTitle: 'Naskah Halaman Dewan Pakar',
    cardDescription: 'Profil peran, struktur kepakaran, dan dewan pakar ISF yang tampil pada halaman publik /dewan-pakar.',
    headerDescription: 'Kelola profil dan daftar kepakaran Dewan Pakar pada halaman /dewan-pakar.',
    publicUrl: '/dewan-pakar',
    placeholder: 'Tuliskan informasi Dewan Pakar ISF...',
  },
  event: {
    title: 'Event',
    icon: 'Calendar',
    field: 'event',
    cardTitle: 'Naskah Halaman Event',
    cardDescription: 'Agenda diskusi publik, seminar eksekutif, dan kemitraan acara ISF pada halaman publik /event.',
    headerDescription: 'Kelola agenda kegiatan, forum diskusi, dan informasi Event ISF pada halaman /event.',
    publicUrl: '/event',
    placeholder: 'Tuliskan informasi dan agenda Event ISF...',
  },
  'policy-brief': {
    title: 'Policy Brief',
    icon: 'FileText',
    field: 'policy_brief',
    cardTitle: 'Naskah Halaman Policy Brief',
    cardDescription: 'Pengantar dan informasi dokumen Policy Brief ISF yang dapat diakses dari footer pada halaman /policy-brief.',
    headerDescription: 'Kelola informasi halaman Policy Brief yang tertaut di footer publik.',
    publicUrl: '/policy-brief',
    placeholder: 'Tuliskan naskah pengantar dan ruang lingkup Policy Brief ISF...',
  },
  'syarat-ketentuan': {
    title: 'Syarat & Ketentuan',
    icon: 'Checklist',
    field: 'terms_conditions',
    cardTitle: 'Naskah Syarat & Ketentuan',
    cardDescription: 'Dokumen legalitas syarat dan ketentuan penggunaan portal yang dapat dibaca publik pada halaman /syarat-ketentuan.',
    headerDescription: 'Kelola dokumen legalitas Syarat & Ketentuan untuk footer landing page publik.',
    publicUrl: '/syarat-ketentuan',
    placeholder: 'Tuliskan naskah lengkap syarat & ketentuan penggunaan di sini...',
  },
  'privacy-policy': {
    title: 'Kebijakan Privasi',
    icon: 'ShieldLock',
    field: 'privacy_policy',
    cardTitle: 'Naskah Kebijakan Privasi',
    cardDescription: 'Dokumen perlindungan data pribadi dan privasi pengunjung yang dapat dibaca publik pada halaman /kebijakan-privasi.',
    headerDescription: 'Kelola dokumen Kebijakan Privasi untuk footer landing page publik.',
    publicUrl: '/kebijakan-privasi',
    placeholder: 'Tuliskan naskah lengkap kebijakan privasi dan perlindungan data di sini...',
  },
  'pedoman-media-siber': {
    title: 'Pedoman Pemberitaan Media Siber',
    icon: 'Book',
    field: 'pedoman_media_siber',
    cardTitle: 'Naskah Pedoman Pemberitaan Media Siber',
    cardDescription: 'Standar jurnalistik dan kepatuhan regulasi Dewan Pers yang tampil pada halaman publik /pedoman-media-siber.',
    headerDescription: 'Kelola dokumen Pedoman Pemberitaan Media Siber untuk footer landing page publik.',
    publicUrl: '/pedoman-media-siber',
    placeholder: 'Tuliskan naskah lengkap Pedoman Media Siber...',
  },
  'cookie-policy': {
    title: 'Kebijakan Cookie',
    icon: 'Shield',
    field: 'cookie_policy',
    cardTitle: 'Naskah Kebijakan Cookie',
    cardDescription: 'Informasi penggunaan cookie dan teknologi penyimpanan lokal yang tampil pada halaman publik /kebijakan-cookie.',
    headerDescription: 'Kelola dokumen Kebijakan Cookie untuk footer landing page publik.',
    publicUrl: '/kebijakan-cookie',
    placeholder: 'Tuliskan naskah lengkap Kebijakan Cookie...',
  },
  'contact-us': {
    title: 'Contact Us (WhatsApp)',
    icon: 'Phone',
    field: null,
    cardTitle: 'Tombol Contact Us (WhatsApp) di Footer',
    cardDescription: 'Pengaturan nomor WhatsApp dan pesan pembuka otomatis ketika pengunjung mengklik tombol Contact Us di footer landing page.',
    headerDescription: 'Kelola tombol Contact Us (WhatsApp) pada footer landing page publik.',
    publicUrl: null,
    placeholder: '',
  },
  'hak-cipta': {
    title: 'Hak Cipta (Copyright)',
    icon: 'ShieldCheck',
    field: null,
    cardTitle: 'Teks Hak Cipta (Copyright) Footer',
    cardDescription: 'Kalimat hak cipta yang tampil pada Baris 1 footer landing page publik.',
    headerDescription: 'Kelola teks hak cipta (copyright) pada footer landing page publik.',
    publicUrl: null,
    placeholder: '',
  },
}

const activeSectionKey = computed(() => {
  const key = String(props.section || 'tentang-isf').toLowerCase()
  return SECTION_META[key] ? key : 'tentang-isf'
})

const currentMeta = computed(() => SECTION_META[activeSectionKey.value])

const form = ref({
  about_us: '',
  tentang_isf: '',
  dewan_pakar: '',
  event: '',
  policy_brief: '',
  terms_conditions: '',
  privacy_policy: '',
  pedoman_media_siber: '',
  cookie_policy: '',
  contact_phone: '+62 812-3456-7890',
  whatsapp_label: 'Contact Us',
  whatsapp_message: 'Halo Tim Indonesia Strategy Forum (ISF), saya ingin menghubungi redaksi / berkonsultasi.',
  copyright: '',
})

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
        about_us: data.about_us ?? '',
        tentang_isf: data.tentang_isf ?? '',
        dewan_pakar: data.dewan_pakar ?? '',
        event: data.event ?? '',
        policy_brief: data.policy_brief ?? '',
        terms_conditions: data.terms_conditions ?? '',
        privacy_policy: data.privacy_policy ?? '',
        pedoman_media_siber: data.pedoman_media_siber ?? '',
        cookie_policy: data.cookie_policy ?? '',
        contact_phone: data.contact_phone ?? '+62 812-3456-7890',
        whatsapp_label: data.whatsapp_label ?? 'Contact Us',
        whatsapp_message: data.whatsapp_message ?? 'Halo Tim Indonesia Strategy Forum (ISF), saya ingin menghubungi redaksi / berkonsultasi.',
        copyright: data.copyright ?? '',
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
    alertSuccess(`Pengaturan footer (${currentMeta.value.title}) berhasil disimpan.`)
  } catch (err) {
    alertError(errorMessage(err, 'Gagal menyimpan pengaturan footer.'))
  } finally {
    saving.value = false
  }
}

onMounted(() => {
  fetchFooter()
})
</script>

<template>
  <Head :title="`Footer: ${currentMeta.title} — Indonesia Strategy Forum`" />

  <div class="p-4 sm:p-6 space-y-6 w-full">
    <!-- Header Standar CMS -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 pb-4 border-b border-border">
      <div>
        <h1 class="text-xl sm:text-2xl font-bold tracking-tight text-foreground flex items-center gap-2">
          <IconComponent :name="currentMeta.icon" :size="22" class="text-red-500 shrink-0" />
          Kelola Footer — {{ currentMeta.title }}
        </h1>
        <p class="text-xs text-muted-foreground mt-0.5">
          {{ currentMeta.headerDescription }}
        </p>
      </div>

      <div v-if="canEdit" class="flex flex-wrap items-center gap-2 shrink-0">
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
    <LoadingIndicator v-if="loading" text="Memuat pengaturan footer..." />
    <ErrorMessage v-else-if="loadError" :message="loadError" @retry="fetchFooter" />

    <!-- Active Submenu Content -->
    <div v-else class="space-y-4">
      <!-- Contact Us (WhatsApp) Form -->
      <Card v-if="activeSectionKey === 'contact-us'" class="border border-border/80 shadow-xs">
        <CardHeader class="pb-3">
          <CardTitle class="text-base font-semibold">{{ currentMeta.cardTitle }}</CardTitle>
          <CardDescription class="text-xs">
            {{ currentMeta.cardDescription }}
          </CardDescription>
        </CardHeader>
        <CardContent class="space-y-4">
          <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div class="space-y-1.5">
              <Label for="contact_phone" class="text-xs font-medium">Nomor WhatsApp <span class="text-red-500">*</span></Label>
              <Input
                id="contact_phone"
                :model-value="form.contact_phone"
                type="tel"
                inputmode="numeric"
                pattern="[0-9]*"
                maxlength="13"
                placeholder="Contoh: 6281234567890 atau 081234567890"
                class="h-9 text-xs font-mono"
                @keydown="blockNonNumericKeydown"
                @update:model-value="(val) => { form.contact_phone = sanitizeDigitsOnly(val) }"
                @input="handleNumericInput($event, (val) => { form.contact_phone = val })"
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

      <!-- Hak Cipta (Copyright) Submenu Form -->
      <Card v-else-if="activeSectionKey === 'hak-cipta'" class="border border-border/80 shadow-xs">
        <CardHeader class="pb-3">
          <CardTitle class="text-base font-semibold">{{ currentMeta.cardTitle }}</CardTitle>
          <CardDescription class="text-xs">
            {{ currentMeta.cardDescription }}
          </CardDescription>
        </CardHeader>
        <CardContent class="space-y-1.5">
          <Label for="footer_copyright" class="text-xs font-medium">Teks Hak Cipta</Label>
          <Input
            id="footer_copyright"
            v-model="form.copyright"
            placeholder="© 2027 Indonesia Strategy Forum. Hak cipta dilindungi."
            class="h-9 text-xs"
          />
          <p class="text-[11px] text-muted-foreground">
            Kosongkan untuk menggunakan format standar tahun berjalan secara otomatis.
          </p>
        </CardContent>
      </Card>

      <!-- Rich Text Document Editor for Active Footer Submenu -->
      <Card v-else class="border border-border/80 shadow-xs">
        <CardHeader class="pb-3">
          <CardTitle class="text-base font-semibold">{{ currentMeta.cardTitle }}</CardTitle>
          <CardDescription class="text-xs">
            {{ currentMeta.cardDescription }}
          </CardDescription>
        </CardHeader>
        <CardContent class="space-y-4">
          <div v-if="activeSectionKey === 'tentang-isf'" class="space-y-1.5">
            <Label for="about_us" class="text-xs font-medium">Ringkasan Profil ISF</Label>
            <textarea
              id="about_us"
              v-model="form.about_us"
              rows="2"
              placeholder="Deskripsi singkat profil Indonesia Strategy Forum..."
              class="w-full rounded-md border border-input bg-background px-3 py-2 text-xs text-foreground shadow-sm placeholder:text-muted-foreground focus-visible:outline-none focus-visible:ring-1 focus-visible:ring-ring"
            ></textarea>
          </div>

          <RichTextEditor
            v-model="form[currentMeta.field]"
            :placeholder="currentMeta.placeholder"
          />
        </CardContent>
      </Card>
    </div>
  </div>
</template>
