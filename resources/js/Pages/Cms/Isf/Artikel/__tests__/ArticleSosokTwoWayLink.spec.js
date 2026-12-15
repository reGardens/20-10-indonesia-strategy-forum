import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { createApp, h, nextTick } from "vue";
import { createMemoryHistory, createRouter } from "vue-router";
import TokohMultiSelect from "@/Components/Cms/TokohMultiSelect.vue";
import SosokTerkaitLinks from "@/Components/Isf/SosokTerkaitLinks.vue";
import IsfArticleListGrid from "@/Components/Isf/IsfArticleListGrid.vue";
import SosokDetailView from "@/Pages/Isf/views/SosokDetailView.vue";
import ArticleDetailView from "@/Pages/Isf/views/ArticleDetailView.vue";

const tokohOptionsMock = vi.hoisted(() =>
    vi.fn(async ({ q, ids } = {}) => {
        const all = [
            {
                id: 11,
                slug: "nadia-prakarsa",
                name: "Ir. Nadia Prakarsa",
                position: "Menteri Energi",
                role_category: "eksekutif-birokrat",
                photo_url: null,
                status: "terbit",
            },
            {
                id: 12,
                slug: "budi-legislatif",
                name: "Dr. Budi Legislatif",
                position: "Anggota DPR RI",
                role_category: "legislatif-politisi",
                photo_url: null,
                status: "draf",
            },
        ];

        if (ids) {
            const set = new Set(String(ids).split(",").map((x) => Number(x)));
            const rows = all.filter((r) => set.has(r.id));
            return { data: rows, total: rows.length, current_page: 1, last_page: 1 };
        }

        const filtered = q
            ? all.filter((r) => r.name.toLowerCase().includes(String(q).toLowerCase()))
            : all;

        return {
            data: filtered,
            total: filtered.length,
            current_page: 1,
            last_page: 1,
        };
    })
);

vi.mock("@/api/services/isfCmsService", () => ({
    errorMessage: (e, fallback = "Gagal") => e?.message || fallback,
    cmsResources: {
        artikel: {
            tokohOptions: tokohOptionsMock,
        },
        tokoh: {
            list: tokohOptionsMock,
        },
    },
}));

vi.mock("@/api/services/isfPublicService", () => ({
    getSosokDetail: vi.fn(async () => ({
        tokoh: {
            id: 11,
            slug: "nadia-prakarsa",
            name: "Ir. Nadia Prakarsa",
            position: "Menteri Energi",
            role_category: "eksekutif-birokrat",
            role_categories: ["eksekutif-birokrat"],
            role_category_label: "Eksekutif & Birokrat",
            role_category_labels: ["Eksekutif & Birokrat"],
            summary_analysis: "Tokoh kebijakan transisi energi.",
            issues: ["energi"],
        },
        tabs: {
            profil: {
                bio: "Biografi ringkas tokoh.",
                career_timeline: [],
                education: [],
            },
            analisis: {
                policyMatrix: { columns: [], rows: [] },
                ratingSummary: { average: 4.5, total: 2 },
            },
            berita: {
                articles: [
                    {
                        slug: "peta-jalan-energi-2026",
                        title: "Peta Jalan Transisi Energi Nasional 2026",
                        category: "Kebijakan",
                        subcategory: "energi",
                        summary: "Ulasan transisi energi terbarukan.",
                        publishedAt: "2026-12-15",
                        readingMinutes: 5,
                        imageUrl: "",
                        to: "/artikel/kebijakan/peta-jalan-energi-2026",
                    },
                ],
            },
        },
        tokohEksekutif: [],
        tokohLegislatif: [],
        relatedTokoh: [],
    })),
    getTokohReviews: vi.fn(async () => ({
        reviews: { data: [] },
        summary: { average: 4.5, total: 2, distribution: {}, suka: 2, tidakSuka: 0 },
        viewer: { authenticated: false, myReview: null },
    })),
    postTokohReview: vi.fn(),
    putTokohReview: vi.fn(),
    deleteTokohReview: vi.fn(),
    getArtikel: vi.fn(async () => ({
        data: {
            slug: "peta-jalan-energi-2026",
            title: "Peta Jalan Transisi Energi Nasional 2026",
            category: "Kebijakan",
            categorySlug: "kebijakan",
            path: "/artikel/kebijakan/peta-jalan-energi-2026",
            kategori: { key: "kebijakan", title: "Kebijakan Publik", to: "/artikel/kebijakan" },
            summary: "Ringkasan kebijakan energi nasional.",
            body: "<p>Isi artikel.</p>",
            publishedAt: "2026-12-15",
            readingMinutes: 5,
            imageUrl: "",
            imageAlt: "Energi",
            author: { name: "Tim Riset ISF", role: "Peneliti" },
            factBlocks: [],
            relatedTokoh: [
                { id: 11, name: "Ir. Nadia Prakarsa", slug: "nadia-prakarsa", position: "Menteri Energi", to: "/sosok/nadia-prakarsa" },
            ],
        },
        related: [],
        recentArticles: [],
    })),
}));

function makeTestRouter(initialPath = "/") {
    const router = createRouter({
        history: createMemoryHistory(),
        routes: [
            { path: "/", component: { render: () => null } },
            { path: "/sosok/:slug", component: { render: () => null } },
            { path: "/sosok/:slug/:tab", component: { render: () => null } },
            { path: "/artikel/:kategori/:slug", component: { render: () => null } },
        ],
    });
    router.push(initialPath);
    return router;
}

const activeApps = [];

function mountComponent(Component, props = {}, router = null) {
    const host = document.createElement("div");
    document.body.appendChild(host);
    const app = createApp({ render: () => h(Component, props) });
    if (router) {
        app.use(router);
    }
    app.mount(host);
    activeApps.push({ app, host });
    return { app, host };
}

beforeEach(() => {
    tokohOptionsMock.mockClear();
});

afterEach(() => {
    while (activeApps.length > 0) {
        const { app, host } = activeApps.pop();
        app.unmount();
        host.remove();
    }
});

describe("Relasi Dua Arah Artikel <-> Sosok", () => {
    it("TokohMultiSelect mengambil data master Sosok dan memilih/menghapus tokoh", async () => {
        const onUpdate = vi.fn();
        const { host } = mountComponent(TokohMultiSelect, {
            modelValue: [],
            "onUpdate:modelValue": onUpdate,
        });

        await nextTick();
        await new Promise((r) => setTimeout(r, 20));

        expect(tokohOptionsMock).toHaveBeenCalled();
        expect(host.textContent).toContain("Ir. Nadia Prakarsa");
        expect(host.textContent).toContain("Dr. Budi Legislatif");

        const checkboxes = host.querySelectorAll('input[type="checkbox"]');
        expect(checkboxes.length).toBe(2);

        checkboxes[0].checked = true;
        checkboxes[0].dispatchEvent(new Event("change"));
        expect(onUpdate).toHaveBeenCalledWith([11]);
    });

    it("SosokTerkaitLinks merender tautan /sosok/[slug] dan menyembunyikan diri jika kosong", async () => {
        const router = makeTestRouter("/");
        await router.isReady();

        const empty = mountComponent(SosokTerkaitLinks, { items: [] }, router);
        expect(empty.host.textContent.trim()).toBe("");

        const filled = mountComponent(
            SosokTerkaitLinks,
            {
                items: [
                    { id: 11, name: "Ir. Nadia Prakarsa", slug: "nadia-prakarsa", to: "/sosok/nadia-prakarsa" },
                    { id: 12, name: "Dr. Budi", slug: "budi", to: "/sosok/budi" },
                    { id: 13, name: "Prof. Citra", slug: "citra", to: "/sosok/citra" },
                ],
                maxItems: 2,
            },
            router
        );

        expect(filled.host.textContent).toContain("Sosok Terkait:");
        expect(filled.host.textContent).toContain("+1 lainnya");
        const links = Array.from(filled.host.querySelectorAll("a"));
        expect(links[0].getAttribute("href")).toBe("/sosok/nadia-prakarsa");

        // Mode icon untuk mobile card: hanya icon, klik -> muncul tooltip daftar sosok dengan link /sosok/[slug]
        const iconTrigger = mountComponent(
            SosokTerkaitLinks,
            {
                mode: "icon",
                items: [
                    { id: 11, name: "Ir. Nadia Prakarsa", slug: "nadia-prakarsa", position: "Menteri Energi", to: "/sosok/nadia-prakarsa" },
                    { id: 12, name: "Dr. Budi", slug: "budi", to: "/sosok/budi" },
                ],
            },
            router
        );
        expect(iconTrigger.host.querySelector('[data-testid="sosok-terkait-tooltip"]')).toBeNull();
        expect(iconTrigger.host.textContent.trim()).toBe("");
        const btn = iconTrigger.host.querySelector("button");
        btn.click();
        await nextTick();
        const tooltip = iconTrigger.host.querySelector('[data-testid="sosok-terkait-tooltip"]');
        expect(tooltip).not.toBeNull();
        expect(tooltip.textContent).toContain("Ir. Nadia Prakarsa");
        expect(tooltip.textContent).toContain("Dr. Budi");
        expect(tooltip.querySelector('a[href="/sosok/nadia-prakarsa"]')).not.toBeNull();
    });

    it("IsfArticleListGrid menempatkan icon Sosok Terkait di baris bawah mobile & chips di desktop", async () => {
        const router = makeTestRouter("/politik");
        await router.isReady();

        const { host } = mountComponent(
            IsfArticleListGrid,
            {
                items: [
                    {
                        slug: "peta-jalan-energi-2026",
                        title: "Peta Jalan Transisi Energi Nasional 2026",
                        subcategory: "eksekutif",
                        publishedAt: "2026-12-15",
                        author: "Tim Riset ISF",
                        to: "/artikel/politik/peta-jalan-energi-2026",
                        relatedTokoh: [
                            { id: 11, name: "Ir. Nadia Prakarsa", slug: "nadia-prakarsa", to: "/sosok/nadia-prakarsa" },
                        ],
                    },
                ],
            },
            router
        );

        const mobileSection = host.querySelector("div.lg\\:hidden");
        expect(mobileSection.querySelector('[data-testid="sosok-terkait-icon-trigger"]')).not.toBeNull();
        expect(mobileSection.querySelector('[data-testid="sosok-terkait-links"]')).toBeNull();

        const desktopSection = host.querySelector("div.hidden.lg\\:block");
        expect(desktopSection.querySelector('a[href="/sosok/nadia-prakarsa"]')).not.toBeNull();
    });

    it("ArticleDetailView memakai ukuran mobile judul 24px dan deskripsi 14px", async () => {
        const router = makeTestRouter("/artikel/kebijakan/peta-jalan-energi-2026");
        await router.isReady();

        const { host } = mountComponent(ArticleDetailView, {}, router);
        await nextTick();
        await new Promise((r) => setTimeout(r, 30));

        const titleEl = host.querySelector("#judul-artikel");
        expect(titleEl).not.toBeNull();
        expect(titleEl.className).toContain("text-[24px]");
        expect(titleEl.className).toContain("sm:text-[38px]");

        const summaryEl = Array.from(host.querySelectorAll("p")).find((p) =>
            p.textContent.includes("Ringkasan kebijakan energi nasional.")
        );
        expect(summaryEl).not.toBeNull();
        expect(summaryEl.className).toContain("text-[14px]");
        expect(summaryEl.className).toContain("sm:text-[18px]");
    });

    it("SosokDetailView otomatis menampilkan daftar artikel terkait langsung di /sosok/[slug]", async () => {
        const router = makeTestRouter("/sosok/nadia-prakarsa");
        await router.isReady();

        const { host } = mountComponent(SosokDetailView, {}, router);
        await nextTick();
        await new Promise((r) => setTimeout(r, 30));

        expect(host.textContent).toContain("Artikel Terkait");
        expect(host.textContent).toContain("Peta Jalan Transisi Energi Nasional 2026");
        const artLink = host.querySelector('a[href="/artikel/kebijakan/peta-jalan-energi-2026"]');
        expect(artLink).not.toBeNull();
    });
});
