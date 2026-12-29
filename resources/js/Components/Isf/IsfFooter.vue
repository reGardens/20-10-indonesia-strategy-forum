<script setup>
/**
 * Reusable editorial footer for ISF layouts.
 * Matches original design across public and member portal pages:
 * - Row 1: Nav links + Contact Us (WhatsApp) CTA + Copyright
 * - Row 2: Legal links
 * Synced dynamically with GET /api/isf/footer from CMS Footer Settings.
 */
import { computed, onMounted, ref } from 'vue';
import IsfLink from '@/Components/Isf/IsfLink.vue';
import { getFooter } from '@/api/services/isfPublicService';
import { useLandingContentVisibility } from '@/Composables/useLandingContentVisibility';

const { isContentVisible } = useLandingContentVisibility();

const currentYear = new Date().getFullYear();

const DEFAULT_NAV_LINKS = [
    { label: 'Tentang ISF', url: '/tentang-isf' },
    { label: 'Dewan Pakar', url: '/dewan-pakar' },
    { label: 'Event', url: '/event' },
    { label: 'Policy Brief', url: '/policy-brief' },
];

const DEFAULT_LEGAL_LINKS = [
    { label: 'Syarat & Ketentuan', url: '/syarat-ketentuan' },
    { label: 'Kebijakan Privasi', url: '/kebijakan-privasi' },
    { label: 'Kebijakan Cookie', url: '/kebijakan-cookie' },
    { label: 'Pedoman Pemberitaan Media Siber', url: '/pedoman-media-siber' },
];

const footerData = ref(null);

onMounted(async () => {
    try {
        const res = await getFooter();
        if (res?.data) {
            footerData.value = res.data;
        }
    } catch {
        // Fallback to defaults silently if offline/test mock without footer endpoint
    }
});

const navLinks = computed(() => {
    const raw = Array.isArray(footerData.value?.nav_links) && footerData.value.nav_links.length > 0
        ? footerData.value.nav_links
        : DEFAULT_NAV_LINKS;
    return raw.filter((item) => {
        const label = String(item?.label || '').trim().toLowerCase();
        const url = String(item?.url || '').trim().toLowerCase();
        return label !== 'kontak' && url !== '/kontak' && url !== '/media-kit' && label !== 'iklan & kemitraan';
    });
});

const LEGAL_LINK_LOCALIZATION = {
    '/privacy-policy': { label: 'Kebijakan Privasi', url: '/kebijakan-privasi' },
    '/cookie-policy': { label: 'Kebijakan Cookie', url: '/kebijakan-cookie' },
    '/pedoman-media-siber': { label: 'Pedoman Pemberitaan Media Siber', url: '/pedoman-media-siber' },
};

const legalLinks = computed(() => {
    const raw = footerData.value?.legal_links;
    const list = Array.isArray(raw) && raw.length > 0 ? raw : DEFAULT_LEGAL_LINKS;
    return list.map((item) => {
        const url = String(item?.url || '').trim().toLowerCase();
        if (LEGAL_LINK_LOCALIZATION[url]) {
            return { ...item, ...LEGAL_LINK_LOCALIZATION[url] };
        }
        return item;
    });
});

const copyrightText = computed(() => {
    const custom = String(footerData.value?.copyright || '').trim();
    return custom || `© ${currentYear} Indonesia Strategy Forum. Hak cipta dilindungi.`;
});

const contactPhone = computed(() => footerData.value?.contact_phone || '+62 812-3456-7890');
const whatsappLabel = computed(() => (footerData.value?.whatsapp_label || '').trim() || 'Contact Us');
const whatsappUrl = computed(() => {
    const digits = String(contactPhone.value || '').replace(/\D+/g, '');
    if (!digits) return '';
    const normalized = digits.startsWith('0') ? `62${digits.slice(1)}` : digits;
    const message = String(
        footerData.value?.whatsapp_message
            ?? 'Halo Tim Indonesia Strategy Forum (ISF), saya ingin menghubungi redaksi / berkonsultasi.'
    ).trim();
    return message
        ? `https://wa.me/${normalized}?text=${encodeURIComponent(message)}`
        : `https://wa.me/${normalized}`;
});
</script>

<template>
    <footer
        v-if="isContentVisible('footer_section')"
        class="mt-8 border-t border-neutral-800 bg-neutral-950 text-white"
    >
        <!-- Row 1: Main nav links -->
        <div
            class="isf-mobile-gutter mx-auto w-full max-w-[1920px] px-4 py-5 sm:py-6 sm:px-6 md:px-8 xl:px-12"
        >
            <div
                class="flex flex-wrap items-center justify-between gap-x-6 gap-y-2 w-full"
            >
                <nav
                    aria-label="Footer utama"
                    class="flex flex-wrap items-center gap-x-0 gap-y-1.5 text-xs sm:text-[13px]"
                >
                    <template v-for="(link, idx) in navLinks" :key="idx">
                        <span v-if="idx > 0" class="text-neutral-600 select-none">|</span>
                        <IsfLink
                            :to="link.url"
                            class="px-2.5 py-1 text-white hover:text-neutral-300 transition-colors first:pl-0 inline-block"
                        >
                            {{ link.label }}
                        </IsfLink>
                    </template>
                    <template v-if="whatsappUrl">
                        <span v-if="navLinks.length > 0" class="text-neutral-600 select-none mr-2">|</span>
                        <a
                            :href="whatsappUrl"
                            target="_blank"
                            rel="noopener noreferrer"
                            data-testid="footer-contact-us-wa"
                            class="inline-flex items-center gap-1.5 rounded bg-emerald-600 px-3 py-1.5 text-xs font-semibold text-white transition-colors hover:bg-emerald-500 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-400"
                        >
                            <svg
                                class="h-3.5 w-3.5 shrink-0"
                                viewBox="0 0 24 24"
                                fill="currentColor"
                                aria-hidden="true"
                            >
                                <path d="M20.52 3.48A11.86 11.86 0 0 0 12.06 0C5.49 0 .15 5.34.15 11.91c0 2.1.55 4.15 1.59 5.96L0 24l6.31-1.65a11.87 11.87 0 0 0 5.75 1.47h.01c6.57 0 11.91-5.34 11.91-11.91 0-3.18-1.24-6.17-3.46-8.43Zm-8.46 18.32h-.01a9.89 9.89 0 0 1-5.04-1.38l-.36-.21-3.74.98 1-3.65-.23-.37a9.87 9.87 0 0 1-1.52-5.26c0-5.46 4.44-9.9 9.9-9.9 2.64 0 5.13 1.03 7 2.9a9.84 9.84 0 0 1 2.9 7c0 5.46-4.44 9.9-9.9 9.9Zm5.43-7.42c-.3-.15-1.76-.87-2.03-.97-.27-.1-.47-.15-.67.15-.2.3-.77.97-.94 1.17-.17.2-.35.22-.65.07-.3-.15-1.26-.46-2.4-1.48-.89-.79-1.48-1.77-1.66-2.07-.17-.3-.02-.46.13-.61.14-.14.3-.35.45-.52.15-.17.2-.3.3-.5.1-.2.05-.37-.02-.52-.08-.15-.67-1.62-.92-2.22-.24-.58-.49-.5-.67-.51h-.57c-.2 0-.52.07-.79.37-.27.3-1.04 1.02-1.04 2.48 0 1.46 1.06 2.88 1.21 3.08.15.2 2.09 3.19 5.06 4.47.71.31 1.26.49 1.69.63.71.22 1.35.19 1.86.12.57-.09 1.76-.72 2.01-1.41.25-.7.25-1.3.17-1.42-.07-.12-.27-.2-.57-.35Z" />
                            </svg>
                            <span>{{ whatsappLabel }}</span>
                        </a>
                    </template>
                </nav>
            </div>
        </div>

        <!-- Row 2: Legal links + Copyright sejajar di pojok kanan -->
        <div class="border-t border-neutral-800">
            <div
                class="isf-mobile-gutter mx-auto w-full max-w-[1920px] px-4 py-4 sm:py-5 sm:px-6 md:px-8 xl:px-12"
            >
                <div
                    class="flex flex-wrap items-center justify-between gap-x-6 gap-y-2 w-full"
                >
                    <nav
                        aria-label="Footer legal"
                        class="flex flex-wrap items-center gap-x-0 text-xs sm:text-[13px]"
                    >
                        <template v-for="(link, idx) in legalLinks" :key="idx">
                            <span v-if="idx > 0" class="text-neutral-600 select-none">|</span>
                            <IsfLink
                                :to="link.url"
                                class="px-2.5 py-0.5 text-white hover:text-neutral-300 transition-colors first:pl-0 inline-block"
                            >
                                {{ link.label }}
                            </IsfLink>
                        </template>
                    </nav>
                    <p class="text-xs sm:text-[13px] text-white shrink-0" data-testid="footer-copyright">
                        {{ copyrightText }}
                    </p>
                </div>
            </div>
        </div>
    </footer>
</template>
