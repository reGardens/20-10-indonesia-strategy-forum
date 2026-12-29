const IsfPublicLayout = () => import("../Layouts/IsfPublicLayout.vue");
const PolitikView = () => import("../Pages/Isf/views/PolitikView.vue");
const HukumView = () => import("../Pages/Isf/views/HukumView.vue");
const KebijakanPublikView = () => import("../Pages/Isf/views/KebijakanPublikView.vue");
const OpiniPublikView = () => import("../Pages/Isf/views/OpiniPublikView.vue");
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
    "/media",
    "/survei",
    "/infografik",
    "/pencarian",
    "/search",
    "/anggota",
    "/member",
    "/register",
]);

function resolveComponentByRubrikKey(rubrikKey) {
    const key = String(rubrikKey || "").trim().toLowerCase();
    if (key === "hukum" || key === "ruu") return HukumView;
    if (key === "kebijakan" || key === "kebijakan-publik" || key === "ekonomi") {
        return KebijakanPublikView;
    }
    if (key === "opini" || key === "opini-publik") return OpiniPublikView;
    // Default selalu pakai layout modern terbaru (PolitikView), tidak pernah lagi tampilan lama RubrikView.
    return PolitikView;
}

export function extractDynamicRubrikEntries(navItems) {
    if (!Array.isArray(navItems)) return [];
    const entries = [];
    const seen = new Set();
    for (const item of navItems) {
        if (!item || typeof item.to !== "string") continue;
        if (item.group !== "rubrik") continue;
        const cleanTo = item.to.replace(/\/+$/, "");
        if (!cleanTo || STATIC_RUBRIK_PATHS.has(cleanTo)) continue;
        const match = cleanTo.match(/^\/([a-z0-9-]+)$/);
        if (match && !seen.has(match[1])) {
            seen.add(match[1]);
            entries.push({
                slug: match[1],
                rubrikKey: item.rubrikKey || match[1],
            });
        }
    }
    return entries;
}

export function extractDynamicRubrikSlugs(navItems) {
    return extractDynamicRubrikEntries(navItems).map((e) => e.slug);
}

export function buildDynamicRubrikRoutes(slug, rubrikKey = null) {
    const viewComponent = resolveComponentByRubrikKey(rubrikKey || slug);
    const resolvedKey = rubrikKey || slug;
    return [
        {
            path: `/${slug}`,
            name: `isf-dynamic-kategori-${slug}-wrap`,
            component: IsfPublicLayout,
            children: [
                {
                    path: "",
                    name: `isf-dynamic-kategori-${slug}`,
                    component: viewComponent,
                    meta: {
                        title: "Indonesia Strategy Forum",
                        dynamicKategori: slug,
                        rubrikKey: resolvedKey,
                    },
                },
                {
                    path: ":subkategori([a-z0-9-]+)",
                    name: `isf-dynamic-subkategori-${slug}`,
                    component: viewComponent,
                    meta: {
                        title: "Indonesia Strategy Forum",
                        dynamicKategori: slug,
                        rubrikKey: resolvedKey,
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
                    redirect: `/${slug}`,
                },
                {
                    path: ":slug",
                    name: `isf-dynamic-artikel-${slug}`,
                    component: ArticleDetailView,
                    meta: {
                        title: "Artikel · Indonesia Strategy Forum",
                        dynamicKategori: slug,
                        rubrikKey: resolvedKey,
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
    for (const entry of extractDynamicRubrikEntries(navItems)) {
        for (const record of buildDynamicRubrikRoutes(entry.slug, entry.rubrikKey)) {
            if (!routerInstance.hasRoute?.(record.name)) {
                routerInstance.addRoute(record);
            }
        }
    }
}
