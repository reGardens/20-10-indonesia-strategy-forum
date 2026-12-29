<script setup>
/**
 * TokohSurveyDiscoveryStrip.vue — Strip kartu Survei Sosok Politik di bagian bawah halaman Politik & Sosok.
 * Sesuai Brief Teknis Final (Arsitektur Multi-Pintu Masuk Survei): menampilkan sosok berstatus Open,
 * predikat ringkas, jumlah suara, dan tautan menuju halaman Survei / Profil Sosok.
 */
import { RouterLink } from 'vue-router'
import { IconArrowRight, IconUser, IconUsers } from '@tabler/icons-vue'
import { SectionHeading } from '@/Components/Isf'
import { Badge } from '@/Components/UI'
import { tokohFocalPosition } from '@/Utils/tokohFocal'

defineProps({
  items: { type: Array, default: () => [] },
  title: { type: String, default: 'Survei Sosok Politik' },
  sectionPad: { type: String, default: 'px-3 lg:px-4 xl:px-[30px]' },
})

function getPredicate(score100) {
  if (score100 === null || score100 === undefined || Number.isNaN(Number(score100))) {
    return { label: 'Data Belum Cukup', cls: 'bg-neutral-500/10 text-neutral-600 border-neutral-500/20' }
  }
  const s = Number(score100)
  if (s >= 81) return { label: 'Sangat Baik', cls: 'bg-emerald-700 text-white border-emerald-800' }
  if (s >= 61) return { label: 'Baik', cls: 'bg-emerald-500/10 text-emerald-700 border-emerald-500/30' }
  if (s >= 41) return { label: 'Biasa Saja', cls: 'bg-amber-500/10 text-amber-700 border-amber-500/30' }
  if (s >= 21) return { label: 'Buruk', cls: 'bg-orange-500/10 text-orange-700 border-orange-500/30' }
  return { label: 'Buruk Sekali', cls: 'bg-red-500/10 text-red-700 border-red-500/30' }
}
</script>

<template>
  <section
    v-if="items && items.length > 0"
    aria-label="Survei Sosok Politik ISF"
    class="bg-white border border-neutral-300 border-t border-t-isf-red shadow-xs overflow-hidden"
  >
    <div class="border-b border-neutral-200 flex items-center justify-between gap-2">
      <SectionHeading
        :title="title"
        size="lg"
        :class="sectionPad"
      >
        <template #eyebrow>
          <span>Evaluasi Persepsi Anggota ISF</span>
        </template>
      </SectionHeading>
      <RouterLink
        to="/survei?kategori=sosok"
        :class="[sectionPad, 'text-xs font-bold text-isf-red hover:underline whitespace-nowrap shrink-0']"
      >
        Lihat Survei Sosok →
      </RouterLink>
    </div>

    <div :class="[sectionPad, 'py-4 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3.5']">
      <RouterLink
        v-for="item in items"
        :key="item.id || item.slug"
        :to="item.survey_url || `/survei?kategori=sosok`"
        class="isf-card-hover group flex flex-col justify-between gap-3 bg-neutral-50/70 p-3.5 transition-all"
      >
        <div class="flex items-start gap-3">
          <div class="w-12 h-14 bg-neutral-200 border border-neutral-200 overflow-hidden shrink-0 flex items-center justify-center">
            <img
              v-if="item.photo_url"
              :src="item.photo_url"
              :alt="item.name"
              :style="{ objectPosition: tokohFocalPosition(item) }"
              class="w-full h-full object-cover"
            />
            <IconUser v-else class="w-5 h-5 text-neutral-400" />
          </div>
          <div class="min-w-0 flex-1">
            <h3 class="font-headline text-sm font-bold text-neutral-900 group-hover:text-isf-red transition-colors line-clamp-1">
              {{ item.name }}
            </h3>
            <p class="text-[11px] text-neutral-500 line-clamp-1 mt-0.5">
              {{ item.role_label }}
            </p>
            <div class="mt-2 flex flex-wrap items-center gap-1.5">
              <Badge
                variant="outline"
                :class="['text-[10px] font-semibold', getPredicate(item.member_average_100).cls]"
              >
                {{ getPredicate(item.member_average_100).label }}
              </Badge>
            </div>
          </div>
        </div>

        <div class="pt-2.5 border-t border-neutral-200 flex items-center justify-between text-[11px]">
          <span class="inline-flex items-center gap-1 text-neutral-600 font-medium tabular-nums">
            <IconUsers class="w-3.5 h-3.5 text-isf-navy" />
            <span>{{ Number(item.member_count || 0).toLocaleString('id-ID') }} suara</span>
          </span>
          <span class="inline-flex items-center gap-1 font-bold text-isf-red">
            <span>Evaluasi</span>
            <IconArrowRight class="w-3.5 h-3.5" />
          </span>
        </div>
      </RouterLink>
    </div>
  </section>
</template>
