<script setup>
import { RouterLink } from 'vue-router'
import { IconChartBar, IconClock, IconArrowRight } from '@tabler/icons-vue'
import { SectionHeading } from '@/Components/Isf'

defineProps({
  surveys: {
    type: Array,
    default: () => [],
  },
  channelTitle: {
    type: String,
    default: 'Kebijakan Publik',
  },
  headingTitle: {
    type: String,
    default: '',
  },
  sectionPad: {
    type: String,
    default: 'px-3 lg:px-4 xl:px-[30px]',
  },
})
</script>

<template>
  <section
    v-if="surveys && surveys.length > 0"
    :aria-label="`Jajak Pendapat Kanal ${channelTitle}`"
    class="bg-white border border-neutral-300 border-t border-t-isf-red shadow-xs overflow-hidden"
  >
    <div class="border-b border-neutral-200 flex items-center justify-between gap-2">
      <SectionHeading
        :title="headingTitle || `Survei Kanal ${channelTitle}`"
        size="lg"
        :class="sectionPad"
      >
        <template #eyebrow>
          <span>Jajak Pendapat Anggota ISF</span>
        </template>
      </SectionHeading>
      <RouterLink
        to="/survei"
        :class="[sectionPad, 'text-xs font-bold text-isf-red hover:underline whitespace-nowrap shrink-0']"
      >
        Semua Survei →
      </RouterLink>
    </div>

    <div :class="[sectionPad, 'py-4 grid grid-cols-1 md:grid-cols-2 gap-3.5']">
      <RouterLink
        v-for="item in surveys"
        :key="item.id"
        :to="item.member_status === 'selesai' ? `/survei/${item.slug}/selesai` : `/survei/${item.slug}`"
        class="group flex items-center justify-between gap-3 border border-neutral-200 bg-neutral-50/70 p-3.5 hover:border-isf-red hover:bg-white transition-colors"
      >
        <div class="min-w-0 space-y-1">
          <div class="flex items-center gap-1.5 text-[10px] font-bold uppercase tracking-wider text-neutral-500">
            <span class="text-isf-red">{{ item.topic_label || item.topic }}</span>
            <span>·</span>
            <span>{{ item.region_label || 'Nasional' }}</span>
          </div>
          <h3 class="font-headline text-sm sm:text-base font-bold text-neutral-900 group-hover:text-isf-red transition-colors line-clamp-2">
            {{ item.title }}
          </h3>
          <div class="flex items-center gap-2 text-[11px] text-neutral-500">
            <span class="inline-flex items-center gap-1">
              <IconClock class="w-3.5 h-3.5" />
              {{ item.estimated_minutes || 5 }} Menit
            </span>
          </div>
        </div>
        <span class="inline-flex items-center gap-1 px-3 py-1.5 rounded bg-isf-red text-white text-xs font-bold shrink-0">
          <span>{{ item.member_status === 'selesai' ? 'Selesai' : item.member_status === 'draft' ? 'Lanjut' : 'Isi' }}</span>
          <IconArrowRight class="w-3.5 h-3.5" />
        </span>
      </RouterLink>
    </div>
  </section>
</template>
