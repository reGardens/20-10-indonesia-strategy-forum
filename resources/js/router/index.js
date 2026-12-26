import { createRouter, createWebHistory } from 'vue-router'
import { getBeranda, getAnggota, getInfografik, getTokoh, getMediaDetail, getArtikel, getInfografikDetail, getKategori, getPolitik, getSosok, getSosokDetail, getPenulisDetail } from '@/api/services/isfPublicService'
import { useIsfSession } from '@/Composables/useIsfSession'
import { extractDynamicRubrikEntries, buildDynamicRubrikRoutes } from './dynamicRubrikRoutes'

const IsfPublicLayout = () => import('../Layouts/IsfPublicLayout.vue')
const IsfMemberLayout = () => import('../Layouts/IsfMemberLayout.vue')
const BerandaView = () => import('../Pages/Isf/views/BerandaView.vue')
const RubrikView = () => import('../Pages/Isf/views/RubrikView.vue')
const ArticleDetailView = () => import('../Pages/Isf/views/ArticleDetailView.vue')

const routes = [
  {
    path: '/',
    redirect: '/beranda'
  },
  {
    path: '/beranda',
    component: IsfPublicLayout,
    children: [
      {
        path: '',
        name: 'isf-beranda',
        component: BerandaView,
        meta: { title: 'Beranda · Indonesia Strategy Forum' }
      }
    ]
  },
  {
    path: '/register',
    component: IsfPublicLayout,
    children: [
      {
        path: '',
        name: 'isf-register',
        component: () => import('../Pages/Isf/views/RegisterView.vue'),
        meta: { title: 'Pendaftaran Anggota · Indonesia Strategy Forum' }
      }
    ]
  },
  {
    path: '/infografik',
    component: IsfPublicLayout,
    children: [
      {
        path: '',
        name: 'isf-infografik',
        component: () => import('../Pages/Isf/views/InfografikView.vue'),
        meta: { title: 'Infografik Kebijakan & Regulasi · Indonesia Strategy Forum' }
      }
    ]
  },
  {
    path: '/infografik/:slug',
    component: IsfPublicLayout,
    children: [
      {
        path: '',
        name: 'isf-infografik-detail',
        component: () => import('../Pages/Isf/views/InfografikDetailView.vue'),
        meta: { title: 'Infografik · Indonesia Strategy Forum' }
      }
    ]
  },
  {
    path: '/sosok',
    component: IsfPublicLayout,
    children: [
      {
        path: '',
        name: 'isf-sosok',
        component: () => import('../Pages/Isf/views/SosokView.vue'),
        meta: { title: 'Sosok & Tokoh Strategis · Indonesia Strategy Forum' }
      },
      {
        path: ':kategori(eksekutif-birokrat|legislatif-politisi|hukum-yudikatif|akademisi-pakar|ekonom-pelaku-usaha|aktivis-masyarakat-sipil|tokoh-masyarakat-agama|politisi|akademisi|pengamat|aktivis|tokoh-masyarakat)',
        name: 'isf-sosok-kategori',
        component: () => import('../Pages/Isf/views/SosokView.vue'),
        meta: { title: 'Sosok & Tokoh Strategis · Indonesia Strategy Forum' }
      },
      {
        path: ':slug',
        name: 'isf-sosok-detail',
        component: () => import('../Pages/Isf/views/SosokDetailView.vue'),
        meta: { title: 'Detail Tokoh · Indonesia Strategy Forum' }
      },
      {
        path: ':slug/:tab(profil|analisis|jejaring|berita|kontroversi)',
        name: 'isf-sosok-detail-tab',
        component: () => import('../Pages/Isf/views/SosokDetailView.vue'),
        meta: { title: 'Detail Tokoh · Indonesia Strategy Forum' }
      }
    ]
  },
  {
    path: '/tokoh/:slug',
    component: IsfPublicLayout,
    children: [
      {
        path: '',
        name: 'isf-tokoh',
        component: () => import('../Pages/Isf/views/TokohProfileView.vue'),
        meta: { title: 'Profil & Tokoh Pekan Ini · Indonesia Strategy Forum' }
      }
    ]
  },
  {
    path: '/insight',
    component: IsfPublicLayout,
    children: [
      {
        path: '',
        name: 'isf-insight',
        component: () => import('../Pages/Isf/views/InsightView.vue'),
        meta: { title: 'ISF Insight · Arsip Data & Analisis · Indonesia Strategy Forum' }
      }
    ]
  },
  {
    path: '/isf-insight',
    redirect: '/insight'
  },
  {
    path: '/media',
    component: IsfPublicLayout,
    children: [
      {
        path: '',
        name: 'isf-media',
        component: () => import('../Pages/Isf/views/MediaView.vue'),
        meta: { title: 'Multimedia & Video Investigatif · Indonesia Strategy Forum' }
      }
    ]
  },
  {
    path: '/media/:id',
    component: IsfPublicLayout,
    children: [
      {
        path: '',
        name: 'isf-media-detail',
        component: () => import('../Pages/Isf/views/MediaDetailView.vue'),
        meta: { title: 'Media Sorotan & Video Analisis · Indonesia Strategy Forum' }
      }
    ]
  },
  {
    path: '/politik',
    component: IsfPublicLayout,
    children: [
      {
        path: '',
        name: 'isf-politik',
        component: () => import('../Pages/Isf/views/PolitikView.vue'),
        meta: { title: 'Politik · Indonesia Strategy Forum' }
      },
      {
        path: ':subkategori',
        name: 'isf-politik-subkategori',
        component: () => import('../Pages/Isf/views/PolitikView.vue'),
        meta: { title: 'Politik · Indonesia Strategy Forum' }
      }
    ]
  },
  {
    path: '/artikel/politik',
    redirect: '/politik'
  },
  {
    path: '/hukum',
    component: IsfPublicLayout,
    children: [
      {
        path: '',
        name: 'isf-hukum',
        component: () => import('../Pages/Isf/views/HukumView.vue'),
        meta: { title: 'Hukum · Indonesia Strategy Forum' }
      },
      {
        path: ':subkategori',
        name: 'isf-hukum-subkategori',
        component: () => import('../Pages/Isf/views/HukumView.vue'),
        meta: { title: 'Hukum · Indonesia Strategy Forum' }
      }
    ]
  },
  {
    path: '/artikel/hukum',
    redirect: '/hukum'
  },
  {
    path: '/kebijakan',
    component: IsfPublicLayout,
    children: [
      {
        path: '',
        name: 'isf-kebijakan',
        component: () => import('../Pages/Isf/views/KebijakanPublikView.vue'),
        meta: { title: 'Kebijakan · Indonesia Strategy Forum' }
      },
      {
        path: ':subkategori',
        name: 'isf-kebijakan-subkategori',
        component: () => import('../Pages/Isf/views/KebijakanPublikView.vue'),
        meta: { title: 'Kebijakan · Indonesia Strategy Forum' }
      }
    ]
  },
  {
    path: '/kebijakan-publik',
    component: IsfPublicLayout,
    children: [
      {
        path: '',
        name: 'isf-kebijakan-publik',
        component: () => import('../Pages/Isf/views/KebijakanPublikView.vue'),
        meta: { title: 'Kebijakan Publik · Indonesia Strategy Forum' }
      },
      {
        path: ':subkategori',
        name: 'isf-kebijakan-publik-subkategori',
        component: () => import('../Pages/Isf/views/KebijakanPublikView.vue'),
        meta: { title: 'Kebijakan Publik · Indonesia Strategy Forum' }
      }
    ]
  },
  {
    path: '/artikel/kebijakan',
    redirect: '/kebijakan'
  },
  {
    path: '/opini',
    component: IsfPublicLayout,
    children: [
      {
        path: '',
        name: 'isf-opini',
        component: () => import('../Pages/Isf/views/OpiniPublikView.vue'),
        meta: { title: 'Opini Publik · Indonesia Strategy Forum' }
      },
      {
        path: ':subkategori',
        name: 'isf-opini-subkategori',
        component: () => import('../Pages/Isf/views/OpiniPublikView.vue'),
        meta: { title: 'Opini Publik · Indonesia Strategy Forum' }
      }
    ]
  },
  {
    path: '/opini-publik',
    component: IsfPublicLayout,
    children: [
      {
        path: '',
        name: 'isf-opini-publik',
        component: () => import('../Pages/Isf/views/OpiniPublikView.vue'),
        meta: { title: 'Opini Publik · Indonesia Strategy Forum' }
      },
      {
        path: ':subkategori',
        name: 'isf-opini-publik-subkategori',
        component: () => import('../Pages/Isf/views/OpiniPublikView.vue'),
        meta: { title: 'Opini Publik · Indonesia Strategy Forum' }
      }
    ]
  },
  {
    path: '/artikel/opini',
    redirect: '/opini'
  },
  {
    path: '/artikel/opini-publik',
    redirect: '/opini-publik'
  },
  {
    path: '/survei',
    component: IsfPublicLayout,
    children: [
      {
        path: '',
        name: 'isf-survei',
        component: () => import('../Pages/Isf/views/SurveiView.vue'),
        meta: { title: 'Survei Opini Publik · Indonesia Strategy Forum' }
      },
      {
        path: ':slug',
        name: 'isf-survei-detail',
        component: () => import('../Pages/Isf/views/SurveiDetailView.vue'),
        meta: { title: 'Detail Survei · Indonesia Strategy Forum' }
      },
      {
        path: ':slug/isi',
        name: 'isf-survei-isi',
        component: () => import('../Pages/Isf/views/SurveiDetailView.vue'),
        meta: { title: 'Pengisian Kuisioner Survei · Indonesia Strategy Forum' }
      },
      {
        path: ':slug/selesai',
        name: 'isf-survei-selesai',
        component: () => import('../Pages/Isf/views/SurveiDetailView.vue'),
        meta: { title: 'Hasil & Reward Survei · Indonesia Strategy Forum' }
      }
    ]
  },
  {
    path: '/penulis',
    redirect: '/opini-publik'
  },
  {
    path: '/penulis/:slug',
    component: IsfPublicLayout,
    children: [
      {
        path: '',
        name: 'isf-penulis-detail',
        component: () => import('../Pages/Isf/views/PenulisDetailView.vue'),
        meta: { title: 'Profil Penulis · Indonesia Strategy Forum' }
      }
    ]
  },
  {
    // Artikel per kategori: /artikel/{kategori} -> alihkan ke halaman rubrik modern /{kategori};
    // /artikel/{kategori}/{slug} = detail artikel.
    path: '/artikel/:kategori(politik|hukum|kebijakan|opini|opini-publik)',

    component: IsfPublicLayout,
    children: [
      {
        path: '',
        name: 'isf-kategori',
        redirect: (to) => `/${to.params.kategori}`,
      },
      {
        path: ':slug',
        name: 'isf-artikel',
        component: ArticleDetailView,
        meta: { title: 'Artikel · Indonesia Strategy Forum' }
      }
    ]
  },
  {
    // Tautan lama /artikel/{slug} (tanpa kategori): halaman detail mengganti URL ke URL kanonis.
    path: '/artikel/:slug',
    component: IsfPublicLayout,
    children: [
      {
        path: '',
        name: 'isf-artikel-plain',
        component: ArticleDetailView,
        meta: { title: 'Artikel · Indonesia Strategy Forum' }
      }
    ]
  },
  {
    // Tautan lama Anatomi Isu (dihapus di #34) diarahkan ke detail artikel.
    path: '/isu/:slug',
    redirect: (to) => ({ name: 'isf-artikel-plain', params: { slug: to.params.slug } })
  },
  {
    path: '/pencarian',
    component: IsfPublicLayout,
    children: [
      {
        path: '',
        name: 'isf-search',
        component: () => import('../Pages/Isf/views/SearchView.vue'),
        meta: { title: 'Pencarian Terpadu · Indonesia Strategy Forum' }
      }
    ]
  },
  {
    path: '/search',
    redirect: '/pencarian'
  },
  {
    path: '/syarat-ketentuan',
    component: IsfPublicLayout,
    children: [
      {
        path: '',
        name: 'isf-syarat-ketentuan',
        component: () => import('../Pages/Isf/views/LegalPageView.vue'),
        meta: { title: 'Syarat & Ketentuan · Indonesia Strategy Forum' }
      }
    ]
  },
  {
    path: '/privacy-policy',
    component: IsfPublicLayout,
    children: [
      {
        path: '',
        name: 'isf-privacy-policy',
        component: () => import('../Pages/Isf/views/LegalPageView.vue'),
        meta: { title: 'Kebijakan Privasi · Indonesia Strategy Forum' }
      }
    ]
  },
  {
    path: '/kebijakan-privasi',
    component: IsfPublicLayout,
    children: [
      {
        path: '',
        name: 'isf-kebijakan-privasi',
        component: () => import('../Pages/Isf/views/LegalPageView.vue'),
        meta: { title: 'Kebijakan Privasi · Indonesia Strategy Forum' }
      }
    ]
  },
  {
    path: '/pedoman-media-siber',
    component: IsfPublicLayout,
    children: [
      {
        path: '',
        name: 'isf-pedoman-media-siber',
        component: () => import('../Pages/Isf/views/LegalPageView.vue'),
        meta: { title: 'Pedoman Pemberitaan Media Siber · Indonesia Strategy Forum' }
      }
    ]
  },
  {
    path: '/cookie-policy',
    component: IsfPublicLayout,
    children: [
      {
        path: '',
        name: 'isf-cookie-policy',
        component: () => import('../Pages/Isf/views/LegalPageView.vue'),
        meta: { title: 'Kebijakan Cookie · Indonesia Strategy Forum' }
      }
    ]
  },
  {
    path: '/kebijakan-cookie',
    component: IsfPublicLayout,
    children: [
      {
        path: '',
        name: 'isf-kebijakan-cookie',
        component: () => import('../Pages/Isf/views/LegalPageView.vue'),
        meta: { title: 'Kebijakan Cookie · Indonesia Strategy Forum' }
      }
    ]
  },
  {
    path: '/tentang-isf',
    component: IsfPublicLayout,
    children: [
      {
        path: '',
        name: 'isf-tentang-isf',
        component: () => import('../Pages/Isf/views/LegalPageView.vue'),
        meta: { title: 'Tentang ISF · Indonesia Strategy Forum' }
      }
    ]
  },
  {
    path: '/dewan-pakar',
    component: IsfPublicLayout,
    children: [
      {
        path: '',
        name: 'isf-dewan-pakar',
        component: () => import('../Pages/Isf/views/LegalPageView.vue'),
        meta: { title: 'Dewan Pakar · Indonesia Strategy Forum' }
      }
    ]
  },
  {
    path: '/event',
    component: IsfPublicLayout,
    children: [
      {
        path: '',
        name: 'isf-event',
        component: () => import('../Pages/Isf/views/LegalPageView.vue'),
        meta: { title: 'Event · Indonesia Strategy Forum' }
      }
    ]
  },
  {
    path: '/policy-brief',
    component: IsfPublicLayout,
    children: [
      {
        path: '',
        name: 'isf-policy-brief',
        component: () => import('../Pages/Isf/views/LegalPageView.vue'),
        meta: { title: 'Policy Brief · Indonesia Strategy Forum' }
      }
    ]
  },
  {
    path: '/kontak',
    component: IsfPublicLayout,
    children: [
      {
        path: '',
        name: 'isf-kontak',
        component: () => import('../Pages/Isf/views/LegalPageView.vue'),
        meta: { title: 'Kontak Redaksi · Indonesia Strategy Forum' }
      }
    ]
  },
  {
    path: '/anggota',
    component: IsfMemberLayout,
    children: [
      {
        path: '',
        name: 'isf-anggota',
        component: () => import('../Pages/Isf/views/AnggotaDashboardView.vue'),
        meta: { title: 'Dasbor Peringatan Dini · Portal Anggota ISF' }
      },
      {
        path: 'survei',
        redirect: '/member/survei'
      }
    ]
  },
  {
    path: '/member',
    component: IsfMemberLayout,
    meta: { requiresAuth: true },
    children: [
      {
        path: '',
        redirect: '/member/dashboard'
      },
      {
        path: 'dashboard',
        name: 'isf-member-dashboard',
        component: () => import('../Pages/Isf/views/AnggotaDashboardView.vue'),
        meta: { title: 'Dasbor Member · Indonesia Strategy Forum', requiresAuth: true }
      },
      {
        path: 'survei',
        name: 'isf-member-survei-katalog',
        component: () => import('../Pages/Isf/views/MemberSurveiKatalogView.vue'),
        meta: { title: 'Katalog Survei Member · Indonesia Strategy Forum', requiresAuth: true }
      },
      {
        path: 'survei/:id',
        name: 'isf-member-survei-form',
        component: () => import('../Pages/Isf/views/MemberSurveiFormView.vue'),
        meta: { title: 'Pengisian Survei Member · Indonesia Strategy Forum', requiresAuth: true }
      },
      {
        path: 'survei/:id/selesai',
        name: 'isf-member-survei-selesai',
        component: () => import('../Pages/Isf/views/MemberSurveiSelesaiView.vue'),
        meta: { title: 'Hasil & Terima Kasih Survei · Indonesia Strategy Forum', requiresAuth: true }
      }
    ]
  }
]

if (typeof window !== 'undefined' && Array.isArray(window.__ISF_NAVIGATION__)) {
  for (const entry of extractDynamicRubrikEntries(window.__ISF_NAVIGATION__)) {
    routes.push(...buildDynamicRubrikRoutes(entry.slug, entry.rubrikKey))
  }
}

const router = createRouter({
  history: createWebHistory(),
  routes,
  // Pindah halaman → mulai dari atas (detail tidak lagi terbuka di posisi scroll halaman sebelumnya).
  // Tombol Kembali/Maju memulihkan posisi lama; ganti query/hash di halaman yang sama tidak menggulir.
  scrollBehavior(to, from, savedPosition) {
    if (savedPosition) return savedPosition
    if (to.hash) return { el: to.hash }
    if (to.path === from.path) return false
    // Jangan scroll saat berganti tab di dalam halaman detail tokoh yang sama
    const isSosokDetail = (name) => name === 'isf-sosok-detail' || name === 'isf-sosok-detail-tab'
    if (isSosokDetail(to.name) && isSosokDetail(from.name) && to.params.slug === from.params.slug) {
      return false
    }
    return { top: 0, left: 0, behavior: 'instant' }
  }
})

// Auth Guard: Proteksi rute khusus member (Wajib Login)
router.beforeEach(async (to, from, next) => {
  if (to.matched.some((record) => record.meta?.requiresAuth)) {
    const { isLoggedIn, ensureLoaded } = useIsfSession()
    await ensureLoaded()
    if (!isLoggedIn.value) {
      const redirect = encodeURIComponent(to.fullPath)
      window.location.href = `/login?redirect=${redirect}`
      return
    }
  }
  next()
})

// Prefetch ISF public content in parallel with chunk downloads
router.beforeResolve((to) => {
  try {
    if (to.name === 'isf-home' || to.path === '/' || to.path === '/beranda') {
      getBeranda()
    } else if (to.name === 'isf-anggota' || to.path.startsWith('/anggota')) {
      getAnggota()
    } else if (to.name === 'isf-infografik' || to.path === '/infografik') {
      getInfografik()
    } else if (to.name === 'isf-tokoh' && to.params.slug) {
      getTokoh(to.params.slug)
    } else if (to.name === 'isf-media-detail' && to.params.id) {
      getMediaDetail(to.params.id)
    } else if ((to.name === 'isf-artikel' || to.name === 'isf-artikel-plain') && to.params.slug) {
      getArtikel(to.params.slug)
    } else if (to.name === 'isf-infografik-detail' && to.params.slug) {
      getInfografikDetail(to.params.slug)
    } else if ((to.name === 'isf-kategori' || Boolean(to.meta?.dynamicKategori)) && (to.params.kategori || to.meta?.dynamicKategori)) {
      getKategori(to.params.kategori || to.meta?.dynamicKategori, 0, 7, to.params.subkategori || null)
    } else if (to.name === 'isf-politik' || to.name === 'isf-politik-subkategori') {
      getPolitik(to.params.subkategori)
    } else if (to.name === 'isf-sosok' || to.name === 'isf-sosok-kategori') {
      getSosok({ kategori: to.params.kategori })
    } else if ((to.name === 'isf-sosok-detail' || to.name === 'isf-sosok-detail-tab') && to.params.slug) {
      getSosokDetail(to.params.slug)
    } else if (to.name === 'isf-penulis-detail' && to.params.slug) {
      getPenulisDetail(to.params.slug)
    }
  } catch {}
})

router.afterEach((to) => {
  if (to.meta?.title && typeof document !== 'undefined') {
    document.title = to.meta.title
  }
})

export default router
