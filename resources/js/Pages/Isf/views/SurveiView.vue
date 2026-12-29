<script setup>
/**
 * SurveiView.vue — Halaman Survei Sosok Politik ISF (/survei).
 * Selaras dengan layout standar rubrik ISF tanpa bar search dan tanpa data survei lama.
 * CTA kategori di hero sinkron langsung dari window.__ISF_NAVIGATION__ agar konsisten saat loading maupun selesai loading.
 */
import { computed, ref, watch } from 'vue'
import { useRoute, useRouter, RouterLink } from 'vue-router'
import { IconChevronRight } from '@tabler/icons-vue'
import { SectionHeading } from '@/Components/Isf'
import SurveiTokohPolitikSection from '@/Components/Isf/Survey/SurveiTokohPolitikSection.vue'
import { getSurvei } from '@/api/services/isfPublicService'
import { useLandingContentVisibility } from '@/Composables/useLandingContentVisibility'

const route = useRoute()
const router = useRouter()
const { isContentVisible } = useLandingContentVisibility()

const currentKategori = computed(() => {
  const q = String(route.query.kategori || '').toLowerCase().trim()
  return q && q !== 'semua' ? q : 'sosok'
})
const data = ref(null)

function getSyncedRubrikArticleCategories() {
  if (typeof window === 'undefined') return []
  const nav = window.__ISF_NAVIGATION__
  if (!Array.isArray(nav) || nav.length === 0) return []

  const excludePaths = new Set(['/beranda', '/sosok', '/media', '/survei', '/anggota'])
  const out = []
  const seen = new Set()
  for (const item of nav) {
    const to = String(item?.to || '').trim().toLowerCase().replace(/\/+$/, '')
    if (!to || excludePaths.has(to)) continue
    const slug = String(item?.rubrikKey || to.replace(/^\//, '')).toLowerCase()
    if (!slug || seen.has(slug)) continue
    seen.add(slug)
    out.push({ slug, name: String(item.label || slug), type: 'artikel' })
  }
  return out
}

const syncedInitialCategories = getSyncedRubrikArticleCategories()

async function loadMeta() {
  try {
    const res = await getSurvei({
      kategori: currentKategori.value,
      page: 1,
      limit: 1,
    })
    data.value = res
  } catch {
    if (!data.value) {
      data.value = { rubrik: {} }
    }
  }
}

const categories = computed(() => {
  const baseLeft = [
    { slug: 'sosok', name: 'Sosok', type: 'sosok' },
  ]
  const apiCats = Array.isArray(data.value?.rubrik?.categories)
    ? data.value.rubrik.categories.filter((c) => c.slug !== 'semua' && c.slug !== 'sosok')
    : []

  if (apiCats.length > 0) {
    return [...baseLeft, ...apiCats]
  }

  if (syncedInitialCategories.length > 0) {
    return [...baseLeft, ...syncedInitialCategories]
  }

  return baseLeft
})

const activeCategoryMeta = computed(() => {
  return categories.value.find((c) => c.slug === currentKategori.value) || { slug: currentKategori.value, name: currentKategori.value }
})

function selectKategori(slug) {
  const newQuery = { ...route.query }
  if (!slug || slug === 'sosok') {
    delete newQuery.kategori
  } else {
    newQuery.kategori = slug
  }
  router.push({ query: newQuery })
}

watch(
  () => route.query.kategori,
  () => {
    if (!data.value) loadMeta()
  },
  { immediate: true },
)
</script>

<template>
  <div class="isf-content-layer font-ui min-h-screen bg-white text-neutral-900 antialiased pb-20">
    <!-- ═══ HEADER HERO RUBRIK SURVEI (GAYA EDITORIAL NAVY SERAGAM) ═══ -->
    <header class="bg-isf-navy text-white border-b border-neutral-800 pt-2.5 sm:pt-6 lg:pt-8 pb-3.5 sm:pb-6">
      <div class="isf-mobile-gutter mx-auto w-full max-w-[1920px] px-4 sm:px-6 md:px-8 xl:px-12">
        <!-- Breadcrumb -->
        <nav aria-label="Breadcrumb" class="flex flex-wrap items-center gap-x-1.5 gap-y-1 text-[10px] sm:text-xs text-neutral-400 mb-1.5 sm:mb-3 select-none min-w-0 leading-none">
          <RouterLink to="/beranda" class="whitespace-nowrap shrink-0 hover:text-white transition-colors">Beranda</RouterLink>
          <IconChevronRight class="w-3 h-3 opacity-60 shrink-0" />
          <span class="text-white font-bold whitespace-nowrap shrink-0">Survei</span>
        </nav>

        <!-- Headline -->
        <div class="flex items-center gap-2 text-[10px] sm:text-xs font-ui tabular-nums font-bold tracking-widest text-isf-red uppercase mb-1">
          <span class="isf-dot-outline" style="width: 0.5rem; height: 0.5rem" aria-hidden="true"></span>
          <span>SURVEI SOSOK POLITIK &amp; INDEKS PERSEPSI ISF</span>
        </div>
        <h1 class="isf-rubrik-hero-title font-headline text-2xl sm:text-4xl lg:text-[42px] font-black tracking-[0.04em] leading-tight text-white">
          SURVEI
        </h1>
        <p class="text-xs sm:text-sm text-neutral-300 mt-1 sm:mt-1.5 max-w-2xl leading-relaxed line-clamp-3">
          Perbandingan transparan antara Persepsi Member Login (Netizen) dan Analisis AI Berbasis Bukti Publik untuk sosok strategis nasional.
        </p>

        <!-- CTA Kategori Survei (Sosok paling kiri; konsisten saat loading & selesai loading) -->
        <div
          class="mt-3 sm:mt-4 flex items-center gap-1.5 sm:gap-2 overflow-x-auto isf-no-scrollbar -mx-1 px-1 py-0.5"
          role="tablist"
          aria-label="Filter Kategori Survei"
        >
          <button
            v-for="cat in categories"
            :key="cat.slug"
            type="button"
            :data-testid="`survei-kategori-cta-${cat.slug}`"
            @click="selectKategori(cat.slug)"
            :class="[
              'px-3 py-1.5 rounded text-[10px] sm:text-xs font-ui font-bold transition-colors shrink-0 cursor-pointer border',
              currentKategori === cat.slug
                ? 'bg-isf-red text-white border-isf-red'
                : 'bg-[#1a2333] text-neutral-300 hover:bg-[#253247] hover:text-white border-neutral-700/60',
            ]"
          >
            {{ cat.name }}
          </button>
        </div>
      </div>
    </header>

    <!-- ═══ KONTEN UTAMA: KATEGORI SOSOK ATAU KANAL LAINNYA ═══ -->
    <main
      v-if="isContentVisible('halaman_survei')"
      class="isf-mobile-gutter mx-auto w-full max-w-[1920px] px-4 sm:px-6 md:px-8 xl:px-12 mt-4 sm:mt-6 space-y-5 sm:space-y-8"
    >
      <SurveiTokohPolitikSection v-if="currentKategori === 'sosok'" kategori="sosok" />

      <section
        v-else
        data-testid="survei-kanal-modular-notice"
        class="bg-white border border-neutral-300 border-t border-t-isf-red shadow-xs overflow-hidden"
      >
        <div class="border-b border-neutral-200">
          <SectionHeading
            :title="`Survei ${activeCategoryMeta.name}`"
            size="lg"
            class="px-3 lg:px-4 xl:px-[30px]"
          >
            <template #eyebrow>
              <span>Kanal {{ activeCategoryMeta.name }}</span>
            </template>
          </SectionHeading>
        </div>
        <div class="py-16 text-center px-4">
          <p class="text-neutral-500 text-sm font-ui">
            Belum ada survei yang diterbitkan untuk kategori ini.
          </p>
        </div>
      </section>
    </main>
  </div>
</template>
