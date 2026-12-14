const IsfPublicLayout = () => import("../Layouts/IsfPublicLayout.vue");
const RubrikView = () => import("../Pages/Isf/views/RubrikView.vue");
const ArticleDetailView = () => import("../Pages/Isf/views/ArticleDetailView.vue");

const STATIC_RUBRIK_PATHS = new Set([
    "/",
    "/beranda",
    "/politik",
    "/hukum",
    "/kebijakan",
    "/kebijakan-publik",
    "/opini",
    "/opini-publik",
    "/sosok",
    "/survei",
    "/infografik",
    "/pencarian",
    "/search",
    "/anggota",
    "/member",
    "/register",
]);

export function extractDynamicRubrikSlugs(navItems) {
    if (!Array.isArray(navItems)) return [];
    const slugs = [];
    for (const item of navItems) {
        if (!item || typeof item.to !== "string") continue;
        if (item.group !== "rubrik") continue;
        const cleanTo = item.to.replace(/\/+$/, "");
        if (!cleanTo || STATIC_RUBRIK_PATHS.has(cleanTo)) continue;
        const match = cleanTo.match(/^\/([a-z0-9-]+)$/);
        if (match && !slugs.includes(match[1])) {
            slugs.push(match[1]);
        }
    }
    return slugs;
}

export function buildDynamicRubrikRoutes(slug) {
    return [
        {
            path: `/${slug}`,
            name: `isf-dynamic-kategori-${slug}-wrap`,
            component: IsfPublicLayout,
            children: [
                {
                    path: "",
                    name: `isf-dynamic-kategori-${slug}`,
                    component: RubrikView,
                    meta: {
                        title: "Rubrik · Indonesia Strategy Forum",
                        dynamicKategori: slug,
                    },
                },
                {
                    path: ":subkategori([a-z0-9-]+)",
                    name: `isf-dynamic-subkategori-${slug}`,
                    component: RubrikView,
                    meta: {
                        title: "Rubrik · Indonesia Strategy Forum",
                        dynamicKategori: slug,
                    },
                },
            ],
        },
        {
            path: `/artikel/${slug}`,
            name: `isf-dynamic-artikel-${slug}-wrap`,
            component: IsfPublicLayout,
            children: [
                {
                    path: "",
                    name: `isf-dynamic-artikel-kategori-${slug}`,
                    component: RubrikView,
                    meta: {
                        title: "Artikel · Indonesia Strategy Forum",
                        dynamicKategori: slug,
                    },
                },
                {
                    path: ":slug",
                    name: `isf-dynamic-artikel-${slug}`,
                    component: ArticleDetailView,
                    meta: {
                        title: "Artikel · Indonesia Strategy Forum",
                        dynamicKategori: slug,
                    },
                },
            ],
        },
    ];
}

export function syncDynamicRubrikRoutes(routerInstance, navItems) {
    if (!routerInstance || typeof routerInstance.addRoute !== "function") {
        return;
    }
    for (const slug of extractDynamicRubrikSlugs(navItems)) {
        for (const record of buildDynamicRubrikRoutes(slug)) {
            if (!routerInstance.hasRoute?.(record.name)) {
                routerInstance.addRoute(record);
            }
        }
    }
}
