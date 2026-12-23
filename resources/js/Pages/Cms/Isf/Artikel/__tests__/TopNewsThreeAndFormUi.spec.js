import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { createApp, h, nextTick } from "vue";
import { createMemoryHistory, createRouter } from "vue-router";
import ArtikelTableManager from "@/Components/Cms/Artikel/ArtikelTableManager.vue";
import ArtikelFormManager from "@/Components/Cms/Artikel/ArtikelFormManager.vue";
import BerandaView from "@/Pages/Isf/views/BerandaView.vue";

const mockArtikelList = vi.hoisted(() => vi.fn());
const mockSetHero = vi.hoisted(() => vi.fn());
const mockGetBeranda = vi.hoisted(() => vi.fn());

vi.mock("@inertiajs/vue3", () => ({
    Head: { render: () => null },
    Link: {
        props: ["href"],
        setup(props, { slots }) {
            return () => h("a", { href: props.href }, slots.default?.());
        },
    },
    router: { visit: vi.fn() },
    usePage: () => ({
        props: {
            auth: {
                user: { id: 1, name: "Super Admin", roles: ["super-admin"], permissions: ["*"] },
            },
        },
    }),
}));

vi.mock("@/Composables/useAlert", () => ({
    confirmDelete: vi.fn(async () => false),
    confirmAction: vi.fn(async () => true),
    alertSuccess: vi.fn(),
    alertError: vi.fn(),
}));

vi.mock("@/Composables/useSlugCheck", () => ({
    useSlugCheck: () => ({ slugWarning: "", checking: false }),
}));

vi.mock("@/api/http", () => ({
    default: {
        get: vi.fn(async () => ({ data: { data: [] } })),
    },
}));

vi.mock("@/api/services/isfCmsService", () => ({
    errorMessage: (e, fallback = "Gagal") => e?.message || fallback,
    cmsResources: {
        artikel: {
            list: mockArtikelList,
            setHero: mockSetHero,
            toggleRunningText: vi.fn(),
            toggleTopRank: vi.fn(),
            get: vi.fn(),
            create: vi.fn(),
            update: vi.fn(),
            tokohOptions: vi.fn(async () => ({ data: [] })),
            tagOptions: vi.fn(async () => ({ data: [] })),
        },
    },
}));

vi.mock("@/api/services/isfPublicService", () => ({
    getBeranda: (...args) => mockGetBeranda(...args),
    getAds: vi.fn(async () => []),
    trackAdImpression: vi.fn(),
    trackAdClick: vi.fn(),
    isNotFound: () => false,
}));

let root;
let app;

async function flushUi() {
    for (let i = 0; i < 4; i++) {
        await Promise.resolve();
        await nextTick();
        await new Promise((r) => setTimeout(r, 10));
    }
}

describe("Top News Beranda (3 Urutan), Peta Layout Tooltip & Form Penempatan Removal", () => {
    beforeEach(() => {
        vi.clearAllMocks();
        root = document.createElement("div");
        document.body.appendChild(root);
    });

    afterEach(() => {
        app?.unmount();
        app = undefined;
        root?.remove();
    });

    it("ArtikelTableManager merender kolom Top News (X/3), urutan 1-3, dan tooltip peta layout Beranda", async () => {
        mockArtikelList.mockResolvedValue({
            data: [
                {
                    id: 101,
                    slug: "top-news-satu",
                    title: "Berita Top News Utama",
                    category: "politik",
                    status: "terbit",
                    published_at: "2026-12-20",
                    is_hero: true,
                    hero_order: 1,
                },
                {
                    id: 102,
                    slug: "top-news-dua",
                    title: "Berita Top News Sekunder",
                    category: "hukum",
                    status: "terbit",
                    published_at: "2026-12-21",
                    is_hero: true,
                    hero_order: 2,
                },
                {
                    id: 103,
                    slug: "artikel-biasa",
                    title: "Artikel Reguler",
                    category: "kebijakan",
                    status: "terbit",
                    published_at: "2026-12-22",
                    is_hero: false,
                    hero_order: null,
                },
            ],
            current_page: 1,
            last_page: 1,
            total: 3,
            per_page: 20,
            live_id: 101,
            top_news_count: 2,
            running_text_count: 0,
            top_rank_count: 0,
        });

        app = createApp({ render: () => h(ArtikelTableManager) });
        app.mount(root);
        await flushUi();

        expect(root.textContent).toContain("Top News (2/3)");
        expect(root.textContent).not.toContain("Tayang Hero");
        expect(root.textContent).not.toContain("Penempatan");
        // Tooltip Peta Layout Beranda
        expect(root.textContent).toContain("Posisi Tayang: Top News Beranda (Maks. 3)");
        expect(root.textContent).toContain("1. TOP NEWS UTAMA");
        expect(root.textContent).toContain("2. Top News 2");
        expect(root.textContent).toContain("3. Top News 3");

        // Badge urutan & CTA tabel
        expect(root.textContent).toContain("✓ Top News 1");
        expect(root.textContent).toContain("✓ Top News 2");
        expect(root.textContent).toContain("Pilih Top News");
    });

    it("ArtikelFormManager tidak lagi menampilkan section Penempatan Halaman Publik", async () => {
        app = createApp({ render: () => h(ArtikelFormManager) });
        app.mount(root);
        await flushUi();

        expect(root.textContent).not.toContain("Penempatan Halaman Publik");
        expect(root.textContent).not.toContain("Artikel Utama (Hero)");
    });

    it("BerandaView merender 1 Top News utama besar dan 2 Top News 2 kolom di bawahnya (gambar, judul, penulis & tanggal publish sejajar between)", async () => {
        mockGetBeranda.mockResolvedValue({
            banners: [],
            hotNews: [],
            topRank: [],
            charts: [],
            mediaSorotan: [],
            terkini: [],
            infografik: [],
            sections: {},
            hero: {
                id: 1,
                slug: "top-utama",
                to: "/artikel/politik/top-utama",
                category: "politik",
                publishedAt: "2026-12-23",
                title: "Judul Top News Utama Besar",
                summary: "Ringkasan top news utama.",
                author: { name: "Redaksi ISF", role: "" },
                imageUrl: "https://example.test/hero1.jpg",
                infographicAlt: "Hero 1",
                relatedTokoh: [],
            },
            topNews: [
                {
                    id: 1,
                    slug: "top-utama",
                    to: "/artikel/politik/top-utama",
                    category: "politik",
                    publishedAt: "2026-12-23",
                    title: "Judul Top News Utama Besar",
                    summary: "Ringkasan top news utama.",
                    imageUrl: "https://example.test/hero1.jpg",
                },
                {
                    id: 2,
                    slug: "top-sekunder-2",
                    to: "/artikel/hukum/top-sekunder-2",
                    category: "hukum",
                    publishedAt: "2026-12-22",
                    title: "Judul Top News Dua Kolom Kiri",
                    summary: "Ringkasan tidak boleh tampil di kartu sekunder.",
                    author: { name: "Penulis Rahasia", role: "" },
                    imageUrl: "https://example.test/hero2.jpg",
                },
                {
                    id: 3,
                    slug: "top-sekunder-3",
                    to: "/artikel/kebijakan/top-sekunder-3",
                    category: "kebijakan",
                    publishedAt: "2026-12-21",
                    title: "Judul Top News Tiga Kolom Kanan",
                    summary: "Ringkasan tiga juga tidak boleh tampil.",
                    author: { name: "Penulis Tiga", role: "" },
                    imageUrl: "https://example.test/hero3.jpg",
                },
            ],
        });

        const router = createRouter({
            history: createMemoryHistory(),
            routes: [{ path: "/:pathMatch(.*)*", component: { render: () => h("div") } }],
        });
        await router.push("/beranda");
        await router.isReady();

        app = createApp({ render: () => h(BerandaView) });
        app.use(router);
        app.mount(root);
        await flushUi();

        expect(root.querySelector("#hero-title")?.textContent).toContain("Judul Top News Utama Besar");

        const secondaryWrap = root.querySelector('[data-testid="beranda-top-news-secondary"]');
        expect(secondaryWrap).not.toBeNull();
        expect(secondaryWrap.className).toContain("grid-cols-2");

        const secondaryArticles = secondaryWrap.querySelectorAll("article");
        expect(secondaryArticles.length).toBe(2);
        expect(secondaryArticles[0].textContent).toContain("Judul Top News Dua Kolom Kiri");
        expect(secondaryArticles[0].textContent).toContain("22 Desember 2026");
        expect(secondaryArticles[0].textContent).not.toContain("Ringkasan tidak boleh tampil");
        expect(secondaryArticles[0].textContent).toContain("Penulis Rahasia");
        expect(secondaryArticles[1].textContent).toContain("Judul Top News Tiga Kolom Kanan");
        expect(secondaryArticles[1].textContent).toContain("Penulis Tiga");
        expect(secondaryArticles[1].textContent).toContain("21 Desember 2026");
    });
});
