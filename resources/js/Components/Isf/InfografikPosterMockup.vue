<script setup>
import { computed } from 'vue'
import {
  IconBuildingBank,
  IconCoins,
  IconShieldCheck,
  IconScale,
  IconGavel,
  IconFileText,
  IconBadge,
  IconUsers,
  IconCheck,
} from '@tabler/icons-vue'

const props = defineProps({
  categoryLabel: { type: String, default: 'KEBIJAKAN PUBLIK' },
  title: { type: String, default: 'SIAPA BERWENANG DALAM PENEGAKAN PIDANA KORPORASI?' },
  subtitle: { type: String, default: 'Pemetaan Kewenangan Lembaga dalam Penanganan Tindak Pidana Korporasi di Indonesia' },
  columns: {
    type: Array,
    default: () => [],
  },
  sourceText: { type: String, default: 'Regulasi & Kitab Undang-Undang Hukum Pidana' },
  creditText: { type: String, default: 'Tim Data & Riset ISF' },
})

const ICON_MAP = {
  bank: IconBuildingBank,
  coins: IconCoins,
  shield: IconShieldCheck,
  scale: IconScale,
  gavel: IconGavel,
  file: IconFileText,
  badge: IconBadge,
  users: IconUsers,
  check: IconCheck,
}

const DEFAULT_COLUMNS = [
  {
    header: 'PENGAWASAN & PENYELIDIKAN',
    accent: 'blue',
    featured: false,
    items: [
      { icon: 'bank', title: 'Kementerian / Lembaga Teknis', subtitle: '' },
      { icon: 'coins', title: 'OJK & PPATK', subtitle: '(Sektor Keuangan)' },
    ],
    keyNote: 'Deteksi awal & pelaporan transaksi mencurigakan',
  },
  {
    header: 'PENYIDIKAN UTAMA',
    accent: 'red',
    featured: true,
    items: [
      { icon: 'badge', title: 'POLRI', subtitle: '(Pidana Umum/Khusus)' },
      { icon: 'users', title: 'Kejaksaan Agung', subtitle: '' },
      { icon: 'shield', title: 'KPK', subtitle: '(Tindak Pidana Korupsi)' },
    ],
    keyNote: 'Penetapan korporasi sebagai tersangka & penyitaan aset',
  },
  {
    header: 'PENUNTUTAN & PUTUSAN',
    accent: 'red',
    featured: false,
    items: [
      { icon: 'gavel', title: 'Jaksa Penuntut Umum', subtitle: '' },
      { icon: 'scale', title: 'Pengadilan Negeri / Tipikor', subtitle: '' },
    ],
    keyNote: 'Tuntutan pidana denda, penutupan, atau ganti rugi',
  },
]

const resolvedColumns = computed(() =>
  Array.isArray(props.columns) && props.columns.length > 0 ? props.columns : DEFAULT_COLUMNS
)

function iconFor(key) {
  return ICON_MAP[key] || IconFileText
}
</script>

<template>
  <div
    class="w-full rounded-xl border border-neutral-200 bg-gradient-to-br from-[#F8FAFC] via-[#F2F5F9] to-[#EBF0F6] p-5 sm:p-7 text-neutral-900 shadow-xs"
  >
    <!-- Header Badge + Logo ISF -->
    <div class="flex flex-wrap items-center gap-3">
      <span class="inline-flex items-center rounded bg-[#DC2626] px-3 py-1 font-ui text-[11px] font-extrabold uppercase tracking-[0.08em] text-white shadow-2xs">
        {{ categoryLabel || 'KEBIJAKAN PUBLIK' }}
      </span>
      <div class="inline-flex items-center gap-2">
        <span class="inline-flex h-6 items-center justify-center rounded-xs bg-[#DC2626] px-1.5 font-ui text-xs font-black tracking-tight text-white">
          ISF
        </span>
        <span class="font-ui text-[10px] font-bold leading-[1.05] text-neutral-900">
          Indonesia<br />Strategy<br />Forum
        </span>
      </div>
    </div>

    <!-- Main Headline & Subtitle -->
    <div class="mt-3.5">
      <h2 class="font-ui text-[20px] sm:text-[26px] font-black uppercase leading-[1.1] tracking-tight text-neutral-950">
        {{ title }}
      </h2>
      <p v-if="subtitle" class="mt-1.5 font-ui text-xs sm:text-sm text-neutral-700 leading-snug">
        {{ subtitle }}
      </p>
    </div>

    <!-- 3 Pilar Cards Grid dengan panah alur antar kolom -->
    <div class="mt-5 grid grid-cols-1 md:grid-cols-3 gap-4 sm:gap-5 items-stretch">
      <div
        v-for="(col, cIdx) in resolvedColumns"
        :key="cIdx"
        class="relative flex flex-col"
      >
        <!-- Arrow connecting previous pillar -->
        <div
          v-if="cIdx > 0"
          aria-hidden="true"
          class="hidden md:flex absolute -left-4 top-1/2 -translate-y-1/2 z-10 h-6 w-3 items-center justify-center text-[#1F3652]"
        >
          <svg viewBox="0 0 16 24" class="w-4 h-6 fill-none stroke-[#1F3652]" stroke-width="2">
            <path d="M2 18 H8 V6 H13" stroke-linecap="round" stroke-linejoin="round" />
            <path d="M10 3 L14 6 L10 9" stroke-linecap="round" stroke-linejoin="round" />
          </svg>
        </div>

        <div
          :class="[
            'flex-1 flex flex-col rounded-xl bg-white overflow-hidden shadow-sm transition-all',
            col.featured ? 'border-2 border-[#1F3652] shadow-md' : 'border border-neutral-200/90'
          ]"
        >
          <!-- Colored top accent strip -->
          <div
            :class="[
              'h-1.5 w-full',
              col.accent === 'blue' ? 'bg-[#2F6690]' : 'bg-[#DC2626]'
            ]"
          ></div>

          <!-- Navy pillar header + downward notch -->
          <div class="relative bg-[#1F3652] px-3 py-3 text-center">
            <h3 class="font-ui text-xs sm:text-[13px] font-extrabold uppercase tracking-wide text-white leading-tight">
              {{ col.header }}
            </h3>
            <div
              class="absolute left-1/2 -bottom-2 -translate-x-1/2 w-0 h-0 border-l-[8px] border-l-transparent border-r-[8px] border-r-transparent border-t-[8px] border-t-[#1F3652]"
            ></div>
          </div>

          <!-- Points list -->
          <div class="px-4 pt-5 pb-3 space-y-3 flex-1">
            <div
              v-for="(item, iIdx) in (col.items || [])"
              :key="iIdx"
              class="flex items-start gap-2.5"
            >
              <component
                :is="iconFor(item.icon)"
                class="h-5 w-5 shrink-0 text-[#1F3652] mt-0.5"
                stroke-width="1.8"
                aria-hidden="true"
              />
              <div class="min-w-0 leading-snug">
                <div class="font-ui text-xs font-bold text-neutral-900">{{ item.title }}</div>
                <div v-if="item.subtitle" class="font-ui text-[11px] text-neutral-600">{{ item.subtitle }}</div>
              </div>
            </div>
          </div>

          <!-- Key note footer inside card -->
          <div v-if="col.keyNote" class="mx-4 mt-auto border-t border-neutral-200 py-3">
            <div class="font-ui text-[11px] font-extrabold text-neutral-900">Key note:</div>
            <p class="mt-0.5 font-ui text-[11px] leading-snug text-neutral-700">
              {{ col.keyNote }}
            </p>
          </div>
        </div>
      </div>
    </div>

    <!-- Bottom Source Pill -->
    <div class="mt-5 rounded-lg border border-neutral-300/80 bg-white/80 px-4 py-2 text-center font-ui text-[11px] text-neutral-700">
      <span class="font-semibold">Sumber:</span> {{ sourceText || 'Tim Data & Riset ISF' }}
      <span v-if="creditText"> | {{ creditText }}</span>
    </div>
  </div>
</template>
