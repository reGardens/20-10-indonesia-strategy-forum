<script setup>
import { ref, computed, watch, onMounted } from "vue";
import { Link, usePage } from "@inertiajs/vue3";
import IconComponent from "@/Components/IconComponent/IconComponent.vue";
import { useI18n } from "@/Composables/useI18n";

const { t, locale } = useI18n();
const page = usePage();

const auth = computed(() => page.props.auth);
const userRoles = computed(() => auth.value?.user?.roles || []);

function hasRole(role) {
    return userRoles.value.includes(role);
}

function isActive(path) {
    if (!path) return false;
    // Jika target menu memiliki query param khusus (mis. ?tab=pitch)
    if (path.includes("?")) {
        const [targetPath, targetQuery] = path.split("?");
        const [currentPath, currentQuery] = page.url.split("?");
        if (currentPath === targetPath || currentPath.startsWith(targetPath + "/")) {
            const targetParams = new URLSearchParams(targetQuery);
            const currentParams = new URLSearchParams(currentQuery || "");
            const targetTab = targetParams.get("tab");
            const currentTab = currentParams.get("tab") || "pitch";
            return targetTab === currentTab;
        }
        return false;
    }
    const url = page.url.split(/[?#]/)[0];
    if (url === path) return true;
    if (url.startsWith(path + "/")) {
        const hasMoreSpecificMatch = menuGroups.value.some((g) =>
            (g.items || []).some((it) => {
                const candidate = it?.href;
                if (!candidate || candidate.includes("?") || candidate === path) return false;
                if (candidate.length <= path.length) return false;
                return url === candidate || url.startsWith(candidate + "/");
            }),
        );
        return !hasMoreSpecificMatch;
    }
    return false;
}

const userFeatures = computed(() => auth.value?.user?.features || []);
function hasFeature(feature) {
    if (hasRole("super-admin")) return true;
    return userFeatures.value.includes(feature);
}

const isOnlyMember = computed(() => {
    return hasRole("member") && !hasRole("admin") && !hasRole("editor") && !hasRole("super-admin");
});

const menuGroups = computed(() => {
    return [
    // Role Member murni: pertahankan grup Konten Member (Artikel) sambil tetap mengizinkan modul ACL lain muncul dinamis
    {
        key: "konten-member",
        label: locale.value === "id" ? "Konten Member" : "Member Content",
        collapsible: false,
        items: [
            {
                label: locale.value === "id" ? "Artikel" : "Articles",
                href: "/cms/artikel",
                icon: "Article",
                visible: isOnlyMember.value && hasFeature("artikel"),
            },
        ],
    },
    {
        key: "navigasi-utama",
        label: locale.value === "id" ? "Navigasi Utama" : "Main Navigation",
        collapsible: false,
        items: [
            {
                label: t("nav.dashboard") || "Dasbor",
                href: "/cms/dashboard",
                icon: "LayoutDashboard",
                visible: !isOnlyMember.value,
            },
        ],
    },
    {
        key: "footer",
        label: "Footer",
        icon: "LayoutBottombar",
        collapsible: true,
        items: [
            {
                label: "Tentang ISF",
                href: "/cms/footer/tentang-isf",
                icon: "InfoCircle",
                visible: hasFeature("pengaturan_halaman"),
            },
            {
                label: "Dewan Pakar",
                href: "/cms/footer/dewan-pakar",
                icon: "Users",
                visible: hasFeature("pengaturan_halaman"),
            },
            {
                label: "Event",
                href: "/cms/footer/event",
                icon: "Calendar",
                visible: hasFeature("pengaturan_halaman"),
            },
            {
                label: "Policy Brief",
                href: "/cms/footer/policy-brief",
                icon: "FileText",
                visible: hasFeature("pengaturan_halaman"),
            },
            {
                label: "Syarat & Ketentuan",
                href: "/cms/footer/syarat-ketentuan",
                icon: "Checklist",
                visible: hasFeature("pengaturan_halaman"),
            },
            {
                label: "Kebijakan Privasi",
                href: "/cms/footer/privacy-policy",
                icon: "ShieldLock",
                visible: hasFeature("pengaturan_halaman"),
            },
            {
                label: "Pedoman Pemberitaan Media Siber",
                href: "/cms/footer/pedoman-media-siber",
                icon: "Book",
                visible: hasFeature("pengaturan_halaman"),
            },
            {
                label: "Kebijakan Cookie",
                href: "/cms/footer/cookie-policy",
                icon: "Shield",
                visible: hasFeature("pengaturan_halaman"),
            },
            {
                label: "Contact Us",
                href: "/cms/footer/contact-us",
                icon: "Phone",
                visible: hasFeature("pengaturan_halaman"),
            },
            {
                label: "Hak Cipta",
                href: "/cms/footer/hak-cipta",
                icon: "ShieldCheck",
                visible: hasFeature("pengaturan_halaman"),
            },
        ],
    },
    {
        key: "menu-artikel",
        label: locale.value === "id" ? "Artikel" : "Articles",
        icon: "Article",
        collapsible: true,
        items: [
            {
                label: locale.value === "id" ? "Artikel" : "Articles",
                href: "/cms/artikel",
                icon: "Article",
                visible: !isOnlyMember.value && hasFeature("artikel"),
            },
            {
                label: locale.value === "id" ? "Kategori" : "Categories",
                href: "/cms/kategori",
                icon: "Category",
                visible: hasFeature("kategori"),
            },
        ],
    },
    {
        key: "menu-tags",
        label: "Tags",
        hideLabel: true,
        collapsible: false,
        items: [
            {
                label: "Tags",
                href: "/cms/tags",
                icon: "Tag",
                visible: hasFeature("tags"),
            },
        ],
    },
    {
        key: "beranda-editorial",
        label: locale.value === "id" ? "Beranda & Konten Umum" : "Home & General Content",
        icon: "Article",
        collapsible: true,
        items: [
            {
                label: locale.value === "id" ? "Hero Banner" : "Hero Banners",
                href: "/cms/banner",
                icon: "Slideshow",
                visible: hasFeature("banner"),
            },
            {
                label: locale.value === "id" ? "Media Sorotan" : "Featured Media",
                href: "/cms/media-sorotan",
                icon: "Video",
                visible: hasFeature("pengaturan_halaman"),
            },
            {
                label: "Hot News",
                href: "/cms/hot-news",
                icon: "Sparkles",
                visible: hasFeature("pengaturan_halaman"),
            },
            {
                label: locale.value === "id" ? "Kelola Iklan" : "Manage Ads",
                href: "/cms/iklan",
                icon: "Tag",
                visible: hasFeature("pengaturan_halaman"),
            },
            {
                label: locale.value === "id" ? "Infografik (Poster Visual)" : "Infographics (Visual Posters)",
                href: "/cms/infografik",
                icon: "ChartInfographic",
                visible: hasFeature("infografik"),
            },
            {
                label: locale.value === "id" ? "ISF Insight (Chart Interaktif)" : "ISF Insight (Interactive Charts)",
                href: "/cms/data-grafik",
                icon: "ChartBar",
                visible: hasFeature("data_grafik"),
            },
            {
                label: locale.value === "id" ? "Upload QRIS" : "QRIS Images",
                href: "/cms/qris",
                icon: "Image",
                visible: hasFeature("qris"),
            },
        ],
    },
    {
        key: "rubrik-politik",
        label: locale.value === "id" ? "Politik" : "Politics",
        icon: "BuildingBank",
        collapsible: true,
        items: [
            {
                label: locale.value === "id" ? "Kursi Parlemen" : "Parliament Seats",
                href: "/cms/kursi-parlemen",
                icon: "BuildingBank",
                visible: hasFeature("kursi_parlemen"),
            },
        ],
    },
    {
        key: "rubrik-hukum",
        label: locale.value === "id" ? "Hukum" : "Law",
        icon: "Book",
        collapsible: true,
        items: [
            {
                label: locale.value === "id" ? "Glosarium Hukum" : "Legal Glossary",
                href: "/cms/glosarium-hukum",
                icon: "Book",
                visible: hasFeature("glosarium_hukum"),
            },
            {
                label: locale.value === "id" ? "Istilah" : "Terms",
                href: "/cms/istilah-hukum",
                icon: "Bookmark",
                visible: hasFeature("glosarium_hukum"),
            },
            {
                label: locale.value === "id" ? "Timeline Kasus" : "Case Timeline",
                href: "/cms/timeline-kasus",
                icon: "Clock",
                visible: hasFeature("timeline_kasus"),
            },
        ],
    },
    {
        key: "rubrik-kebijakan-publik",
        label: locale.value === "id" ? "Kebijakan Publik" : "Public Policy",
        icon: "FileText",
        collapsible: true,
        items: [
            {
                label: "Policy Brief",
                href: "/cms/policy-brief",
                icon: "FileText",
                visible: hasFeature("policy_brief"),
            },
        ],
    },
    {
        key: "rubrik-sosok",
        label: locale.value === "id" ? "Sosok" : "Figures",
        icon: "UserStar",
        collapsible: true,
        items: [
            {
                label: locale.value === "id" ? "Direktori Sosok" : "Figures Directory",
                href: "/cms/tokoh",
                icon: "UserStar",
                visible: hasFeature("tokoh"),
            },
            {
                label: locale.value === "id" ? "Kategori Sosok" : "Figure Categories",
                href: "/cms/kategori-sosok",
                icon: "Category",
                visible: hasFeature("kategori_sosok"),
            },
            {
                label: locale.value === "id" ? "Isu & Sektor Terkait" : "Related Issues & Sectors",
                href: "/cms/isu-sosok",
                icon: "Tag",
                visible: hasFeature("isu_sosok"),
            },
            {
                label: locale.value === "id" ? "Kebijakan & Regulasi" : "Policies & Regulations",
                href: "/cms/kebijakan-sosok",
                icon: "FileText",
                visible: hasFeature("kebijakan_sosok"),
            },
        ],
    },
    {
        key: "rubrik-opini-publik",
        label: locale.value === "id" ? "Opini Publik" : "Public Opinion",
        icon: "Quote",
        collapsible: true,
        items: [
            {
                label: locale.value === "id" ? "Artikel by Member" : "Member Articles",
                href: "/cms/surat-pembaca",
                icon: "Mail",
                visible: hasFeature("surat_pembaca"),
            },
            {
                label: "Reader Poll",
                href: "/cms/reader-poll",
                icon: "ChartBar",
                visible: hasFeature("reader_poll"),
            },
            {
                label: locale.value === "id" ? "Kutipan Publik" : "Public Quotes",
                href: "/cms/kutipan-publik",
                icon: "Quote",
                visible: hasFeature("kutipan_publik"),
            },
        ],
    },
    {
        key: "rubrik-survei",
        label: locale.value === "id" ? "Survei" : "Surveys",
        icon: "ChartBar",
        collapsible: true,
        items: [
            {
                label: locale.value === "id" ? "Survei Sosok Politik" : "Political Figure Surveys",
                href: "/cms/survei",
                icon: "ChartBar",
                visible: hasFeature("survei"),
            },
            {
                label: "Threshold",
                href: "/cms/survei/threshold",
                icon: "Settings",
                visible: hasFeature("survei"),
            },
        ],
    },
    {
        key: "portal-anggota",
        label: "Member",
        icon: "AlertTriangle",
        collapsible: true,
        items: [
            {
                label: locale.value === "id" ? "Alert Peringatan Dini" : "Early Warning Alerts",
                href: "/cms/alert",
                icon: "AlertTriangle",
                visible: hasFeature("alert"),
            },
        ],
    },
    {
        key: "aktifitas-monitoring",
        label: locale.value === "id" ? "Aktifitas & Monitoring" : "Activity & Monitoring",
        icon: "Clock",
        collapsible: false,
        items: [
            {
                label: locale.value === "id" ? "Aktifitas" : "Activity",
                href: "/cms/aktifitas",
                icon: "Clock",
                visible: true,
            },
            {
                label: locale.value === "id" ? "Save & Like Member" : "Member Saves & Likes",
                href: "/cms/simpan-suka",
                icon: "Bookmark",
                visible: hasFeature("simpan_suka"),
            },
            {
                label: locale.value === "id" ? "Report" : "Report",
                href: "/cms/laporan-member",
                icon: "AlertTriangle",
                visible: hasRole("member") || hasRole("admin") || hasRole("super-admin"),
            },
            {
                label: locale.value === "id" ? "Test Notifikasi" : "Test Notification",
                href: "/cms/test-notifikasi",
                icon: "Send",
                visible: !isOnlyMember.value,
            },
        ],
    },
    {
        key: "akses-pengguna",
        label: locale.value === "id" ? "Akses & Pengguna" : "Access & Users",
        icon: "Shield",
        collapsible: false,
        items: [
            {
                label: locale.value === "id" ? "Kelola Peran" : "Manage Roles",
                href: "/cms/roles",
                icon: "Shield",
                visible: hasRole("super-admin"),
            },
            {
                label: "Users",
                href: "/cms/users",
                icon: "Users",
                visible: hasRole("super-admin"),
            },
            {
                label: locale.value === "id" ? "ACL & Default Role" : "Role ACL & Defaults",
                href: "/cms/acl",
                icon: "Lock",
                visible: hasRole("super-admin") || hasRole("admin"),
            },
        ],
    },
    {
        key: "situs-publik",
        label: locale.value === "id" ? "Situs Publik" : "Public Sites",
        collapsible: false,
        items: [
            {
                label: locale.value === "id" ? "Beranda ISF" : "ISF Home",
                href: "/",
                icon: "World",
                visible: true,
                external: true,
            },
            {
                label: locale.value === "id" ? "Dasbor Anggota" : "Member Dashboard",
                href: "/anggota",
                icon: "Shield",
                visible: true,
                external: true,
            },
        ],
    },
];
});

const visibleGroups = computed(() =>
    menuGroups.value
        .map((group) => ({
            ...group,
            items: group.items.filter((item) => item.visible !== false),
        }))
        .filter((group) => group.items.length > 0),
);

// State accordion: Simpan key group yang sedang terbuka
const openGroups = ref({
    "menu-artikel": true,
});

function isGroupActive(group) {
    return group.items.some((item) => isActive(item.href));
}

function isGroupOpen(key) {
    return Boolean(openGroups.value[key]);
}

function toggleGroup(key) {
    openGroups.value[key] = !openGroups.value[key];
}

const collapsibleGroups = computed(() => visibleGroups.value.filter(g => g.collapsible));
const isAllExpanded = computed(() => {
    return collapsibleGroups.value.length > 0 && collapsibleGroups.value.every(g => Boolean(openGroups.value[g.key]));
});

function toggleAllGroups() {
    const targetState = !isAllExpanded.value;
    collapsibleGroups.value.forEach(g => {
        openGroups.value[g.key] = targetState;
    });
}

function handleMenuClick() {
    if (typeof sessionStorage !== "undefined") {
        sessionStorage.removeItem("cms_last_active_menu");
    }
}

// Buka otomatis grup yang memiliki menu yang sedang aktif
function syncActiveGroup() {
    visibleGroups.value.forEach((group) => {
        if (group.collapsible && isGroupActive(group)) {
            openGroups.value[group.key] = true;
        }
    });
}

onMounted(() => {
    syncActiveGroup();
});

watch(
    () => page.url,
    () => {
        syncActiveGroup();
    },
);
</script>

<template>
    <nav class="flex flex-col gap-1 p-3 overflow-y-auto">
        <template v-for="group in visibleGroups" :key="group.key || group.label">
            <!-- Non-collapsible Group (e.g. Navigasi Utama, Situs Publik, atau Menu Tunggal Mandiri) -->
            <template v-if="!group.collapsible">
                <div v-if="!group.hideLabel" class="flex items-center justify-between px-3 pt-3 pb-1">
                    <p
                        class="text-[11px] font-semibold uppercase tracking-wider text-muted-foreground/70"
                    >
                        {{ group.label }}
                    </p>
                    <button
                        v-if="group.key === 'navigasi-utama' || group.key === 'main'"
                        type="button"
                        @click="toggleAllGroups"
                        class="h-6 w-6 rounded-md flex items-center justify-center text-muted-foreground hover:text-foreground dark:hover:text-white hover:bg-muted/60 transition-colors cursor-pointer select-none"
                        :title="isAllExpanded ? 'Tutup semua sub menu' : 'Buka semua sub menu'"
                        :aria-label="isAllExpanded ? 'Tutup semua sub menu' : 'Buka semua sub menu'"
                    >
                        <IconComponent
                            :name="isAllExpanded ? 'Minus' : 'Plus'"
                            :size="14"
                            :stroke="2.2"
                        />
                    </button>
                </div>

                <template v-for="item in group.items" :key="item.href || item.key">
                    <!-- External link -->
                    <a
                        v-if="item.external"
                        :href="item.href"
                        target="_blank"
                        class="flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium transition-all text-muted-foreground hover:bg-red-50 hover:text-red-700 dark:hover:bg-red-950/40 dark:hover:text-red-400"
                    >
                        <IconComponent
                            :name="item.icon"
                            class="h-4 w-4 flex-shrink-0"
                        />
                        <span class="truncate flex-1">{{ item.label }}</span>
                        <IconComponent
                            name="ExternalLink"
                            class="h-3 w-3 opacity-40"
                        />
                    </a>

                    <!-- Internal Inertia Link -->
                    <Link
                        v-else
                        :href="item.href"
                        @click="handleMenuClick"
                        :class="[
                            'flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium transition-all w-full text-left',
                            isActive(item.href)
                                ? 'bg-red-600 text-white shadow-sm shadow-red-600/30 dark:bg-red-600 font-semibold'
                                : 'text-muted-foreground hover:bg-red-50 hover:text-red-700 dark:hover:bg-red-950/40 dark:hover:text-red-400',
                        ]"
                    >
                        <IconComponent
                            :name="item.icon"
                            class="h-4 w-4 flex-shrink-0"
                        />
                        <span class="truncate">{{ item.label }}</span>
                    </Link>
                </template>
            </template>

            <!-- Collapsible Accordion Group (e.g. Beranda, Rubrik Politik, Hukum, Kebijakan, Sosok, Opini, Survei) -->
            <div v-else class="flex flex-col mt-1">
                <button
                    type="button"
                    @click="toggleGroup(group.key)"
                    :class="[
                        'flex items-center justify-between w-full px-3 py-2 text-xs font-semibold rounded-lg transition-colors cursor-pointer text-left',
                        isGroupActive(group)
                            ? 'text-red-600 dark:text-red-400 bg-red-500/10 font-bold'
                            : 'text-muted-foreground/80 hover:text-foreground hover:bg-muted/40 font-medium',
                    ]"
                >
                    <div class="flex items-center gap-2.5 truncate">
                        <IconComponent
                            v-if="group.icon"
                            :name="group.icon"
                            :class="[
                                'h-4 w-4 flex-shrink-0',
                                isGroupActive(group)
                                    ? 'text-red-600 dark:text-red-400'
                                    : 'text-muted-foreground/60',
                            ]"
                        />
                        <span class="truncate text-[12px]">{{ group.label }}</span>
                    </div>
                    <div class="flex items-center gap-1.5 flex-shrink-0">
                        <span
                            v-if="isGroupActive(group) && !isGroupOpen(group.key)"
                            class="w-1.5 h-1.5 rounded-full bg-red-600 animate-pulse"
                            title="Menu aktif di dalam grup ini"
                        ></span>
                        <IconComponent
                            name="ChevronDown"
                            :class="[
                                'h-3.5 w-3.5 transition-transform duration-200 text-muted-foreground/70',
                                isGroupOpen(group.key) ? 'rotate-180' : '',
                            ]"
                        />
                    </div>
                </button>

                <!-- Accordion Content -->
                <div
                    v-show="isGroupOpen(group.key)"
                    class="flex flex-col gap-0.5 pl-3 mt-1 border-l-2 border-border/40 ml-4.5 space-y-0.5"
                >
                    <Link
                        v-for="item in group.items"
                        :key="item.href"
                        :href="item.href"
                        @click="handleMenuClick"
                        :class="[
                            'flex items-center gap-2.5 rounded-md px-2.5 py-1.5 text-xs font-medium transition-all w-full text-left',
                            isActive(item.href)
                                ? 'bg-red-600 text-white font-semibold shadow-xs'
                                : 'text-muted-foreground hover:bg-red-50 hover:text-red-700 dark:hover:bg-red-950/40 dark:hover:text-red-400',
                        ]"
                    >
                        <IconComponent
                            :name="item.icon"
                            class="h-3.5 w-3.5 flex-shrink-0"
                        />
                        <span class="truncate">{{ item.label }}</span>
                    </Link>
                </div>
            </div>
        </template>
    </nav>
</template>
