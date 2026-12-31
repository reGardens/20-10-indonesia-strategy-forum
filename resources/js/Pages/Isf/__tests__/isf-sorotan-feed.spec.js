import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { createApp, nextTick } from "vue";
import { createMemoryHistory, createRouter } from "vue-router";
import BerandaView from "../views/BerandaView.vue";
import appRouter from "@/router/index.js";
import { syncDynamicRubrikRoutes } from "@/router/dynamicRubrikRoutes";
import * as isfPublicService from "@/api/services/isfPublicService";

let app;
let root;
let router;

const mockBerandaData = {
    topBars: [{ badge: "Sorotan", announcement: "Berita Kilat", info: "Edisi", status: "terbit" }],
    banners: [],
    hotNews: [],
    hero: {
        id: "hero-1",
        title: "Headline Berita Utama Hero",
        summary: "Ringkasan hero",
        category: "Politik",
        publishedAt: "2026-11-19",
        author: { name: "Tim Redaksi ISF", role: "Analis Utama" },
        readingMinutes: 5,
        to: "/artikel/politik/headline-utama",
    },
    factBlocks: [],
    chart: null,
    charts: [],
    mediaSorotan: [
        {
            id: 101,
            title: "Sorotan Regulasi Terbaru 2026",
            category: "YouTube",
            badge: "Hukum & Regulasi",
            publishedAt: "2026-11-19",
            published_at: "2026-11-19",
            duration: "12:30",
            author: "Dewan Pakar Hukum",
            is_popular: true,
            order: 1,
        },
        {
            id: 102,
            title: "Sorotan Video Pendek Kebijakan Fiskal",
            category: "TikTok",
            badge: "Kebijakan Publik",
            publishedAt: "2026-11-18",
            published_at: "2026-11-18",
            duration: "01:00",
            author: "Divisi Riset",
            is_popular: true,
            order: 2,
        },
        {
            id: 103,
            title: "Sorotan Ketiga Default Media Path",
            category: "YouTube",
            publishedAt: "2026-11-17",
            published_at: "2026-11-17",
            duration: "05:20",
            author: "Redaksi ISF",
            is_popular: false,
            order: 3,
        },
    ],
    sections: {},
};

beforeEach(() => {
    document.body.innerHTML = "";
    vi.spyOn(isfPublicService, "getBeranda").mockResolvedValue(mockBerandaData);
    vi.spyOn(isfPublicService, "getAds").mockResolvedValue([]);
});

afterEach(() => {
    vi.restoreAllMocks();
    app?.unmount();
    app = undefined;
    document.body.innerHTML = "";
});

async function mountBeranda() {
    router = createRouter({
        history: createMemoryHistory(),
        routes: appRouter.options.routes,
    });
    await router.push("/beranda");
    await router.isReady();

    root = document.createElement("div");
    document.body.appendChild(root);

    app = createApp(BerandaView);
    app.use(router);
    app.mount(root);

    await nextTick();
    // Allow useIsfContent async load to resolve
    await new Promise((r) => setTimeout(r, 100));
    await nextTick();
}

describe("BerandaView - Section Sorotan & Link Management", () => {
    it("menampilkan Media Terbaru tanpa tab Popular/Latest, dengan label platform, judul tajam, dan tanggal publish", async () => {
        await mountBeranda();

        expect(root.textContent).toContain("Sorotan");
        expect(root.textContent).toContain("Media Terbaru");
        expect(root.textContent).not.toContain("Popular");
        expect(root.textContent).not.toContain("Latest");

        // Memuat judul berita sorotan dari data API
        expect(root.textContent).toContain("Sorotan Regulasi Terbaru 2026");
        expect(root.textContent).toContain("Sorotan Video Pendek Kebijakan Fiskal");

        // Memuat badge topik / kategori
        expect(root.textContent).toContain("Hukum & Regulasi");
        expect(root.textContent).toContain("Kebijakan Publik");

        // Memuat penanda waktu terformat bahasa Indonesia
        expect(root.textContent).toContain("19 November 2026");
    });

    it("mengarahkan klik kartu sorotan ke link detail /media/:id", async () => {
        await mountBeranda();

        // Kartu 1 memiliki link detail ke /media/101
        const mediaLink1 = root.querySelector('a[href="/media/101"]');
        expect(mediaLink1).not.toBeNull();

        // Kartu 2 (TikTok) memiliki link detail ke /media/102; di desktop (match ke-2) memakai wadah 9:16 tanpa items-stretch
        const mediaLinks2 = Array.from(root.querySelectorAll('a[href="/media/102"]'));
        expect(mediaLinks2.length).toBeGreaterThanOrEqual(2);
        const desktopLink2 = mediaLinks2[1];
        expect(desktopLink2.className).toContain("items-start");
        expect(desktopLink2.className).not.toContain("items-stretch");
        expect(desktopLink2.querySelector(".aspect-\\[9\\/16\\]")).not.toBeNull();
    });

    it("menampilkan seluruh item media pada Media Terbaru dengan fallback rute /media/:id", async () => {
        await mountBeranda();

        // Memuat item ketiga dalam Media Terbaru
        expect(root.textContent).toContain("Sorotan Ketiga Default Media Path");

        // Item tanpa target URL kustom menggunakan fallback /media/:id
        const fallbackLink = root.querySelector('a[href="/media/103"]');
        expect(fallbackLink).not.toBeNull();
    });

    it("menjaga label kiri tetap Sorotan dan mengatur durasi marquee dinamis meski badge item pertama berbeda", async () => {
        vi.spyOn(isfPublicService, "getBeranda").mockResolvedValue({
            ...mockBerandaData,
            topBars: [
                {
                    badge: "HMM",
                    announcement: "test notifikasi artikel 1",
                    info: "25 Nov 2026",
                    status: "terbit",
                },
            ],
        });

        await mountBeranda();

        const sorotanLine = root.querySelector('[data-testid="sorotan-line"]');
        expect(sorotanLine).not.toBeNull();
        expect(sorotanLine.querySelector(".isf-label")?.textContent?.trim()).toBe("Sorotan");
        const track = sorotanLine.querySelector(".isf-marquee-track");
        expect(track).not.toBeNull();
        expect(track.textContent).toContain("HMM");
        expect(track.style.animationDuration).toMatch(/^\d+s$/);
    });

    it("Media Terbaru mengurutkan berdasarkan tanggal publish terbaru bukan toggle CMS, dan klik media selalu mengarah ke /media/:id", async () => {
        vi.spyOn(isfPublicService, "getBeranda").mockResolvedValue({
            ...mockBerandaData,
            mediaSorotan: [
                {
                    id: 201,
                    title: "Video Lama Tapi ShowInLatest",
                    category: "YouTube",
                    publishedAt: "2026-11-10",
                    published_at: "2026-11-10",
                    show_in_latest: true,
                    is_popular: true,
                    url: "https://youtube.com/watch?v=old201",
                },
                {
                    id: 202,
                    title: "Video Terbaru Tanpa Flag Latest",
                    category: "TikTok",
                    publishedAt: "2026-11-25",
                    published_at: "2026-11-25",
                    show_in_latest: false,
                    is_popular: false,
                    url: "https://tiktok.com/@isf/video/new202",
                },
            ],
        });

        await mountBeranda();

        // Klik media harus selalu mengarah ke /media/:id meskipun ada url eksternal
        expect(root.querySelector('a[href="/media/201"]')).not.toBeNull();
        expect(root.querySelector('a[href="/media/202"]')).not.toBeNull();
        expect(root.querySelector('a[href="https://youtube.com/watch?v=old201"]')).toBeNull();
        expect(root.querySelector('a[href="https://tiktok.com/@isf/video/new202"]')).toBeNull();

        const mediaLinks = Array.from(root.querySelectorAll('a[href^="/media/20"]'));
        expect(mediaLinks[0]?.getAttribute("href")).toBe("/media/202");
    });

    it("syncDynamicRubrikRoutes tidak menimpa rute /media/:id ke PolitikView", async () => {
        const testRouter = createRouter({
            history: createMemoryHistory(),
            routes: appRouter.options.routes.map((r) => ({ ...r })),
        });

        syncDynamicRubrikRoutes(testRouter, [
            {
                label: "Media",
                to: "/media",
                group: "rubrik",
                children: [{ label: "YouTube", to: "/media?platform=YouTube" }],
            },
        ]);

        const resolved = testRouter.resolve("/media/101");
        expect(resolved.name).toBe("isf-media-detail");
    });
});

