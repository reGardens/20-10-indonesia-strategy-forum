<script setup>
/**
 * LegalPageView.vue — Halaman Informasi Lembaga, Footer & Dokumen Legalitas Publik ISF
 * Diseragamkan dengan standar tata letak rubrik ISF (header navy editorial full-width,
 * breadcrumb, kicker merah ber-titik, judul headline kapital, serta bingkai konten putih border-t-isf-red).
 *
 * Melayani rute:
 * - /tentang-isf
 * - /dewan-pakar
 * - /event
 * - /policy-brief
 * - /syarat-ketentuan
 * - /privacy-policy / /kebijakan-privasi
 * - /pedoman-media-siber
 * - /cookie-policy
 * - /kontak
 */
import { ref, computed, onMounted } from 'vue'
import { useRoute } from 'vue-router'
import axios from 'axios'
import {
  IconChevronRight,
  IconMail,
  IconPhone,
  IconMapPin,
} from '@tabler/icons-vue'
import { IsfLink, SectionHeading } from '@/Components/Isf'
import LoadingIndicator from '@/Pages/Cms/components/shared/LoadingIndicator.vue'
import { sanitizeHtml } from '@/Utils/sanitizeHtml'

const route = useRoute()
const loading = ref(true)
const footerData = ref(null)

async function fetchFooter() {
  loading.value = true
  try {
    const res = await axios.get('/api/isf/footer')
    if (res.data?.data) {
      footerData.value = res.data.data
    }
  } catch {
    // Tetap gunakan konten fallback bawaan bila API gagal dijangkau
  } finally {
    loading.value = false
  }
}

onMounted(() => {
  fetchFooter()
})

const pageType = computed(() => {
  const p = route.path.toLowerCase()
  if (p.includes('tentang-isf')) return 'tentang'
  if (p.includes('dewan-pakar')) return 'dewan-pakar'
  if (p.includes('/event')) return 'event'
  if (p.includes('policy-brief')) return 'policy-brief'
  if (p.includes('privacy') || p.includes('kebijakan-privasi')) return 'privacy'
  if (p.includes('pedoman-media-siber')) return 'media-siber'
  if (p.includes('cookie')) return 'cookie'
  if (p.includes('kontak')) return 'kontak'
  return 'syarat'
})

const pageInfo = computed(() => {
  const t = pageType.value
  const data = footerData.value || {}

  if (t === 'tentang') {
    const customTentang = String(data.tentang_isf || '').trim()
    const aboutText = String(data.about_us || '').trim() || 'Indonesia Strategy Forum (ISF) adalah kanal referensi independen untuk para pembuat kebijakan, eksekutif puncak korporasi, akademisi, dan profesional hukum yang membentuk arah pembangunan Indonesia.'
    return {
      breadcrumb: 'Tentang ISF',
      kicker: 'PROFIL LEMBAGA',
      heroTitle: 'TENTANG ISF',
      subtitle: 'Pilar referensi strategis independen bagi para pengambil kebijakan dan eksekutif nasional.',
      sectionTitle: 'Profil Indonesia Strategy Forum',
      body: customTentang || `
        <h2>Visi &amp; Misi ISF</h2>
        <p>${aboutText}</p>
        <h2>Fokus Kajian Strategis</h2>
        <p>Kajian ISF berfokus pada empat pilar utama: Dinamika Politik &amp; Parlemen, Hukum &amp; Regulasi, Kebijakan Publik &amp; Fiskal, serta Survei &amp; Opini Pakar Terkurasi.</p>
      `,
    }
  }

  if (t === 'dewan-pakar') {
    return {
      breadcrumb: 'Dewan Pakar',
      kicker: 'STRUKTUR KEPAKARAN & PENASIHAT',
      heroTitle: 'DEWAN PAKAR',
      subtitle: 'Akademisi senior, praktisi hukum tata negara, ekonom, dan pengarah mutu riset Indonesia Strategy Forum.',
      sectionTitle: 'Dewan Pakar & Bidang Kepakaran ISF',
      body: data.dewan_pakar || `
        <h2>Peran Dewan Pakar ISF</h2>
        <p><strong>Dewan Pakar Indonesia Strategy Forum (ISF)</strong> terdiri atas akademisi senior, praktisi hukum tata negara, ekonom, dan mantan pengambil kebijakan yang memberikan telaah mendalam serta menjaga standar integritas riset ISF.</p>
        <h2>Bidang Kepakaran</h2>
        <ul>
          <li>Hukum Tata Negara, Regulasi Korporasi, dan Reformasi Peradilan</li>
          <li>Ekonomi Makro, Kebijakan Fiskal, dan Daya Saing Industri</li>
          <li>Tata Kelola Politik Nasional, Parlemen, dan Kepemiluan</li>
        </ul>
      `,
    }
  }

  if (t === 'event') {
    return {
      breadcrumb: 'Event',
      kicker: 'AGENDA FORUM & DISKUSI PUBLIK',
      heroTitle: 'EVENT ISF',
      subtitle: 'Forum diskusi kebijakan, bedah regulasi nasional, seminar eksekutif, dan kolaborasi pemangku kepentingan.',
      sectionTitle: 'Agenda & Kemitraan Acara ISF',
      body: data.event || `
        <h2>Agenda Forum &amp; Diskusi Publik</h2>
        <p><strong>Indonesia Strategy Forum (ISF)</strong> secara berkala menyelenggarakan forum diskusi kebijakan, bedah regulasi nasional, seminar eksekutif, serta dialog lintas pemangku kepentingan.</p>
        <h2>Partisipasi &amp; Kemitraan Acara</h2>
        <p>Informasi jadwal lengkap, pendaftaran peserta, maupun undangan pembicara dapat dikonfirmasikan melalui sekretariat redaksi ISF melalui saluran Contact Us.</p>
      `,
    }
  }

  if (t === 'policy-brief') {
    return {
      breadcrumb: 'Policy Brief',
      kicker: 'RINGKASAN EKSEKUTIF KEBIJAKAN',
      heroTitle: 'POLICY BRIEF',
      subtitle: 'Ringkasan analisis kebijakan berbasis bukti untuk mendukung pengambilan keputusan strategis.',
      sectionTitle: 'Tentang Policy Brief ISF',
      ctaLink: {
        to: '/kebijakan/policy-brief',
        label: 'Lihat Katalog Policy Brief di Rubrik Kebijakan',
      },
      body: data.policy_brief || `
        <h2>Tentang Policy Brief ISF</h2>
        <p><strong>Policy Brief Indonesia Strategy Forum (ISF)</strong> merupakan ringkasan eksekutif berbasis bukti yang dirancang untuk mendukung perumusan kebijakan pemerintah, parlemen, dan pimpinan industri secara cepat dan akurat.</p>
        <h2>Ruang Lingkup Rekomendasi</h2>
        <p>Setiap dokumen menyajikan identifikasi persoalan regulasi, proyeksi dampak implementasi, serta opsi rekomendasi kebijakan jangka pendek maupun menengah.</p>
      `,
    }
  }

  if (t === 'privacy') {
    return {
      breadcrumb: 'Kebijakan Privasi',
      kicker: 'LEGALITAS & PRIVASI',
      heroTitle: 'KEBIJAKAN PRIVASI',
      subtitle: 'Komitmen perlindungan data pribadi, kerahasiaan informasi pengguna, dan standar keamanan portal Indonesia Strategy Forum.',
      sectionTitle: 'Kebijakan Privasi',
      body: data.privacy_policy || `
        <h2>1. Prinsip Utama</h2>
        <p><strong>Indonesia Strategy Forum (ISF)</strong> berkomitmen penuh untuk menghormati dan melindungi hak privasi setiap pengunjung situs serta anggota terdaftar.</p>
        <h2>2. Data yang Dikumpulkan</h2>
        <p>Kami hanya mengumpulkan informasi yang diberikan secara sukarela, seperti nama lengkap, alamat email resmi, nama instansi/organisasi, dan jabatan profesional saat Anda mendaftar keanggotaan atau berlangganan buletin eksekutif.</p>
        <h2>3. Penggunaan &amp; Keamanan Informasi</h2>
        <p>Data yang dihimpun digunakan khusus untuk kebutuhan autentikasi layanan dan peningkatan kualitas riset. ISF tidak pernah memperjualbelikan data pribadi pengguna.</p>
      `,
    }
  }

  if (t === 'media-siber') {
    return {
      breadcrumb: 'Pedoman Pemberitaan Media Siber',
      kicker: 'STANDAR REDAKSI',
      heroTitle: 'PEDOMAN PEMBERITAAN MEDIA SIBER',
      subtitle: 'Kepatuhan standar jurnalistik dan regulasi Dewan Pers No. 1/Peraturan-DP/III/2012 dalam operasional redaksi digital ISF.',
      sectionTitle: 'Pedoman Pemberitaan Media Siber',
      body: data.pedoman_media_siber || `
        <h2>1. Ruang Lingkup</h2>
        <p>Media Siber adalah segala bentuk media yang menggunakan wahana internet dan melaksanakan kegiatan jurnalistik, serta memenuhi persyaratan Undang-Undang Pers dan Standar Perusahaan Pers yang ditetapkan Dewan Pers.</p>
        <h2>2. Verifikasi dan Keberimbangan Berita</h2>
        <p>Pada prinsipnya setiap artikel, rilis data, dan analisis kebijakan di portal ISF harus melalui proses verifikasi fakta primer dengan mengedepankan asas praduga tak bersalah dan perimbangan sumber.</p>
        <h2>3. Ralat, Koreksi, dan Hak Jawab</h2>
        <p>Ralat, koreksi, dan hak jawab mengacu pada Undang-Undang Pers. Redaksi ISF menautkan ralat atau hak jawab pada artikel yang bersangkutan disertai keterangan waktu pembaruan yang transparan.</p>
      `,
    }
  }

  if (t === 'cookie') {
    return {
      breadcrumb: 'Kebijakan Cookie',
      kicker: 'PENGATURAN TEKNOLOGI',
      heroTitle: 'KEBIJAKAN COOKIE',
      subtitle: 'Informasi penggunaan cookie dan teknologi penyimpanan lokal peramban untuk kenyamanan akses portal ISF.',
      sectionTitle: 'Kebijakan Cookie',
      body: data.cookie_policy || `
        <h2>1. Apa itu Cookie?</h2>
        <p>Cookie adalah berkas teks kecil yang disimpan pada peramban (browser) perangkat Anda saat mengunjungi portal <strong>Indonesia Strategy Forum (ISF)</strong> untuk menyimpan preferensi dan sesi autentikasi.</p>
        <h2>2. Penggunaan Cookie di ISF</h2>
        <p>ISF menggunakan cookie esensial yang diperlukan untuk memastikan fungsi keamanan login anggota, mengingat preferensi tampilan visual, dan menjaga performa layanan portal.</p>
        <h2>3. Mengelola Cookie</h2>
        <p>Anda dapat mengontrol atau menonaktifkan penggunaan cookie melalui pengaturan peramban masing-masing. Menonaktifkan cookie tertentu dapat memengaruhi kelancaran navigasi pada portal anggota.</p>
      `,
    }
  }

  if (t === 'kontak') {
    return {
      breadcrumb: 'Kontak Redaksi',
      kicker: 'HUBUNGI REDAKSI',
      heroTitle: 'KONTAK REDAKSI',
      subtitle: 'Saluran resmi komunikasi redaksi, pengajuan hak jawab, kemitraan strategis, dan audiensi.',
      sectionTitle: 'Saluran Komunikasi & Sekretariat ISF',
      isContactPage: true,
      body: '',
    }
  }

  // Default: Syarat & Ketentuan
  return {
    breadcrumb: 'Syarat & Ketentuan',
    kicker: 'LEGALITAS PENGGUNAAN',
    heroTitle: 'SYARAT & KETENTUAN',
    subtitle: 'Aturan dan pedoman resmi penggunaan layanan informasi, laporan riset, dan portal digital Indonesia Strategy Forum.',
    sectionTitle: 'Naskah Syarat & Ketentuan Penggunaan',
    body: data.terms_conditions || `
      <h2>1. Ketentuan Umum</h2>
      <p>Selamat datang di <strong>Indonesia Strategy Forum (ISF)</strong>. Dengan mengakses dan menggunakan portal ini, Anda menyatakan setuju untuk terikat pada Syarat dan Ketentuan penggunaan yang berlaku.</p>
      <h2>2. Hak Kekayaan Intelektual</h2>
      <p>Seluruh materi publikasi, analisis kebijakan, infografik, basis data peraturan, dan dokumentasi di situs ini dilindungi hak cipta. Pengutipan materi untuk kepentingan akademis dan non-komersial wajib menyertakan atribusi sumber resmi ISF.</p>
      <h2>3. Penafian Tanggung Jawab</h2>
      <p>Informasi dan analisis yang disajikan bertujuan sebagai referensi strategis dan edukasi publik, serta bukan merupakan nasihat hukum atau investasi resmi.</p>
    `,
  }
})
</script>

<template>
  <div class="isf-content-layer font-ui min-h-screen bg-white text-neutral-900 antialiased pb-20">
    <!-- Header Hero Editorial Navy seragam dengan rubrik ISF lain -->
    <header class="bg-isf-navy text-white border-b border-neutral-800 pt-2.5 sm:pt-6 lg:pt-8 pb-3.5 sm:pb-6">
      <div class="isf-mobile-gutter mx-auto w-full max-w-[1920px] px-4 sm:px-6 md:px-8 xl:px-12">
        <nav
          aria-label="Breadcrumb"
          class="flex flex-wrap items-center gap-x-1.5 gap-y-1 text-[10px] sm:text-xs text-neutral-400 mb-1.5 sm:mb-3 select-none min-w-0 leading-none"
        >
          <router-link to="/beranda" class="whitespace-nowrap shrink-0 hover:text-white transition-colors">
            Beranda
          </router-link>
          <IconChevronRight class="w-3.5 h-3.5 opacity-60 shrink-0" />
          <span class="text-white font-bold whitespace-nowrap shrink-0">{{ pageInfo.breadcrumb }}</span>
        </nav>

        <div>
          <div class="flex items-center gap-2 text-[10px] sm:text-xs font-ui tabular-nums font-bold tracking-widest text-isf-red uppercase mb-1">
            <span class="isf-dot-outline" aria-hidden="true"></span>
            <span>{{ pageInfo.kicker }}</span>
          </div>
          <h1 class="isf-rubrik-hero-title font-headline text-2xl sm:text-4xl lg:text-[42px] font-black tracking-[0.04em] leading-none text-white uppercase">
            {{ pageInfo.heroTitle }}
          </h1>
          <p class="text-xs sm:text-sm text-neutral-300 mt-1 sm:mt-1.5 max-w-3xl leading-snug sm:leading-relaxed line-clamp-3">
            {{ pageInfo.subtitle }}
          </p>
        </div>
      </div>
    </header>

    <!-- Main Content Body seragam dengan panel rubrik ISF -->
    <main class="isf-mobile-gutter mx-auto w-full max-w-[1920px] px-4 sm:px-6 md:px-8 xl:px-12 mt-4 sm:mt-6">
      <section
        aria-labelledby="footer-page-section-heading"
        class="bg-white border border-neutral-300 border-t border-t-isf-red shadow-xs overflow-hidden"
      >
        <div class="border-b border-neutral-200">
          <SectionHeading
            id="footer-page-section-heading"
            :title="pageInfo.sectionTitle"
            size="lg"
            class="px-4 sm:px-5 lg:px-6 pt-3 pb-2.5 lg:pt-4 lg:pb-3"
          >
            <template v-if="pageInfo.ctaLink" #action>
              <IsfLink
                :to="pageInfo.ctaLink.to"
                class="font-ui text-[11px] sm:text-xs font-bold uppercase tracking-[0.08em] text-isf-red hover:text-isf-red-dark"
              >
                {{ pageInfo.ctaLink.label }}
              </IsfLink>
            </template>
          </SectionHeading>
        </div>

        <div class="p-4 sm:p-6 lg:p-8 space-y-6">
          <LoadingIndicator v-if="loading && !footerData" text="Memuat konten halaman..." />

          <!-- Kontak Cards -->
          <div v-else-if="pageInfo.isContactPage" class="space-y-8">
            <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
              <div class="p-5 border border-neutral-200 bg-neutral-50/50 space-y-2">
                <div class="h-10 w-10 bg-red-100 flex items-center justify-center text-isf-red">
                  <IconMail class="h-5 w-5" />
                </div>
                <h2 class="text-sm font-bold text-neutral-900">Email Redaksi</h2>
                <p class="text-xs text-neutral-600">Untuk korespondensi naskah, opini, dan ralat pemberitaan.</p>
                <a
                  :href="'mailto:' + (footerData?.contact_email || 'kontak@indonesiastrategyforum.com')"
                  class="inline-block text-xs font-semibold text-isf-red hover:underline pt-1 break-all"
                >
                  {{ footerData?.contact_email || 'kontak@indonesiastrategyforum.com' }}
                </a>
              </div>

              <div class="p-5 border border-neutral-200 bg-neutral-50/50 space-y-2">
                <div class="h-10 w-10 bg-red-100 flex items-center justify-center text-isf-red">
                  <IconPhone class="h-5 w-5" />
                </div>
                <h2 class="text-sm font-bold text-neutral-900">Telepon Kantor</h2>
                <p class="text-xs text-neutral-600">Hotline sekretariat dan konfirmasi audiensi.</p>
                <p class="text-xs font-semibold text-neutral-900 pt-1">
                  {{ footerData?.contact_phone || '+62 812-3456-7890' }}
                </p>
              </div>

              <div class="p-5 border border-neutral-200 bg-neutral-50/50 space-y-2">
                <div class="h-10 w-10 bg-red-100 flex items-center justify-center text-isf-red">
                  <IconMapPin class="h-5 w-5" />
                </div>
                <h2 class="text-sm font-bold text-neutral-900">Alamat Kantor</h2>
                <p class="text-xs text-neutral-600">Pusat operasional dan dewan pakar ISF.</p>
                <p class="text-xs font-semibold text-neutral-900 pt-1">
                  {{ footerData?.contact_address || 'Jakarta, Indonesia' }}
                </p>
              </div>
            </div>

            <div class="pt-6 border-t border-neutral-200 text-xs text-neutral-600 leading-relaxed">
              <h2 class="text-sm font-bold text-neutral-900 mb-2">Pedoman Korespondensi Redaksi</h2>
              <p>
                Seluruh surat pembaca atau permohonan hak jawab wajib menyertakan identitas resmi (KTP/kartu identitas institusi) serta nomor kontak yang dapat diverifikasi oleh tim redaksi kami.
              </p>
            </div>
          </div>

          <!-- Rich Content Document Body -->
          <article
            v-else
            class="cms-content max-w-none w-full text-neutral-800 text-sm sm:text-[15px] leading-relaxed space-y-4 [&_h2]:font-headline [&_h2]:text-lg sm:[&_h2]:text-xl [&_h2]:font-bold [&_h2]:text-neutral-950 [&_h2]:pt-3 [&_h2]:pb-1 [&_ul]:list-disc [&_ul]:pl-5 [&_ul]:space-y-1.5 [&_ol]:list-decimal [&_ol]:pl-5 [&_ol]:space-y-1.5 [&_a]:text-isf-red [&_a]:underline [&_blockquote]:border-l-2 [&_blockquote]:border-isf-red [&_blockquote]:pl-4 [&_blockquote]:italic [&_blockquote]:text-neutral-600"
            v-html="sanitizeHtml(pageInfo.body)"
          />
        </div>
      </section>
    </main>
  </div>
</template>
