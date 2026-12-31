import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { createApp, h, nextTick } from "vue";
import { createMemoryHistory, createRouter } from "vue-router";
import { VueQueryPlugin } from "@tanstack/vue-query";
import appRouter from "@/router/index.js";
import InfografikView from "@/Pages/Isf/views/InfografikView.vue";
import MediaView from "@/Pages/Isf/views/MediaView.vue";
import InsightView from "@/Pages/Isf/views/InsightView.vue";
import ArticleDetailView from "@/Pages/Isf/views/ArticleDetailView.vue";
import IsfFullLayerSections from "@/Components/Isf/IsfFullLayerSections.vue";
import IsfInsightSlider from "@/Components/Isf/IsfInsightSlider.vue";
import IsfHeader from "@/Components/Isf/IsfHeader.vue";
import RubrikSearchDateBar from "@/Components/Isf/RubrikSearchDateBar.vue";
import TokohSurveyDiscoveryStrip from "@/Components/Isf/Survey/TokohSurveyDiscoveryStrip.vue";
import IsfMemberLayout from "@/Layouts/IsfMemberLayout.vue";
import { setLandingContentVisibility } from "@/Composables/useLandingContentVisibility";

const mockGetInfografik = vi.hoisted(() => vi.fn());
const mockGetMediaSorotan = vi.hoisted(() => vi.fn());
const mockGetInsight = vi.hoisted(() => vi.fn());
const mockGetArtikel = vi.hoisted(() => vi.fn());

vi.mock("@/api/services/isfPublicService", async (importOriginal) => {
    const actual = await importOriginal();
    return {
        ...actual,
        getInfografik: (...args) => mockGetInfografik(...args),
        getMediaSorotan: (...args) => mockGetMediaSorotan(...args),
        getInsight: (...args) => mockGetInsight(...args),
        getArtikel: (...args) => mockGetArtikel(...args),
    };
});

let app;
let root;

async function mountView(Component, props = {}, initialPath = "/beranda") {
    const router = createRouter({
        history: createMemoryHistory(),
        routes: appRouter.options.routes,
    });
    await router.push(initialPath);
    await router.isReady();

    root = document.createElement("div");
    document.body.appendChild(root);
    app = createApp({
        render: () => h(Component, props),
    });
    app.use(router);
    app.use(VueQueryPlugin);
    app.mount(root);
    for (let i = 0; i < 4; i++) {
        await nextTick();
        await new Promise((r) => setTimeout(r, 15));
    }
    return { root, router };
}

beforeEach(() => {
    document.body.innerHTML = "";
    vi.clearAllMocks();
});

afterEach(() => {
    app?.unmount();
    app = undefined;
    document.body.innerHTML = "";
});

describe("Revisi Infografik, Multimedia, dan ISF Insight", () => {
    it("InfografikView menggunakan layout penuh seperti rubrik artikel, tab kategori dinamis dari data, filter search & tanggal di kanan, dan pagination", async () => {
        const items = Array.from({ length: 14 }, (_, idx) => ({
            id: idx + 1,
            slug: `apbn-2026-${idx + 1}`,
            to: `/infografik/apbn-2026-${idx + 1}`,
            title: `Postur APBN 2026 #${idx + 1}`,
            category: idx % 2 === 0 ? "kebijakan" : "hukum",
            categoryLabel: idx % 2 === 0 ? "Kebijakan Publik" : "Hukum",
            creditTeam: "Tim Editorial ISF",
            publishedAt: "2026-12-22",
            imageUrl: "https://example.test/1.png",
            thumbnailUrl: "https://example.test/1.png",
        }));
        mockGetInfografik.mockResolvedValue({
            data: items,
        });

        await mountView(InfografikView, {}, "/infografik");
        const header = root.querySelector("header");
        expect(header.classList.contains("bg-isf-navy")).toBe(true);
        expect(root.querySelector("h1.isf-rubrik-hero-title")?.textContent.trim()).toBe("INFOGRAFIK");
        expect(root.querySelector('select[aria-label="Filter Isu dan Sektor Terkait"]')).toBeNull();
        expect(root.querySelector('select[aria-label="Filter Tipe Visual"]')).toBeNull();

        // Tab kategori dinamis berdasarkan data yang tersedia (Semua, Kebijakan Publik, Hukum)
        const tablist = root.querySelector('[role="tablist"]');
        expect(tablist).not.toBeNull();
        const tabLabels = Array.from(tablist.querySelectorAll("button")).map((b) => b.textContent.trim());
        expect(tabLabels).toEqual(["Semua", "Kebijakan Publik", "Hukum"]);

        // Search & DatePicker di sebelah kanan
        expect(root.querySelector('input[aria-label="Cari judul infografik"]')).not.toBeNull();
        expect(root.querySelector('input[aria-label="Filter tanggal publikasi infografik"]')).not.toBeNull();

        expect(root.textContent).not.toContain("Menampilkan");
        expect(root.textContent).not.toContain("Lihat detail");
        expect(root.textContent).toContain("Tim Editorial ISF");
        expect(root.querySelectorAll("article").length).toBe(12);
        expect(root.querySelector('nav[aria-label="pagination"]')).not.toBeNull();
    });

    it("Multimedia & Video Investigatif memakai label 'Lihat semua' merah identitas menuju /media, 7 item beranda tanpa icon play merah, dan MediaView berlayout seragam", async () => {
        await mountView(IsfFullLayerSections, { sections: {}, mediaSorotan: [] }, "/beranda");
        const videoSection = root.querySelector('section[aria-labelledby="section-video"]');
        const actionLink = videoSection.querySelector("a");
        expect(actionLink.textContent.trim()).toBe("Lihat semua");
        expect(actionLink.className).toContain("text-isf-red");
        expect(actionLink.getAttribute("href")).toBe("/media");
        // 1 featured + 6 playlist = 7 article
        expect(videoSection.querySelectorAll("article").length).toBe(7);

        app.unmount();
        document.body.innerHTML = "";

        const mediaItems = Array.from({ length: 14 }, (_, idx) => {
            const category = idx === 12 ? "Instagram" : idx === 13 ? "TikTok" : "YouTube";
            return {
                id: idx + 1,
                title: `Liputan Investigasi Tata Kelola Sawit ${idx + 1}`,
                category,
                duration: "14:20",
                summary: "Ringkasan video tidak boleh tampil pada kartu.",
                author: "Tim Investigasi ISF",
                publishedAt: "2026-12-22",
                imageUrl: `https://example.test/media-${idx + 1}.jpg`,
                to: `/media/${idx + 1}`,
            };
        });
        mockGetMediaSorotan.mockResolvedValue({ data: mediaItems });

        await mountView(MediaView, {}, "/media");
        expect(root.querySelector("header.bg-isf-navy")).not.toBeNull();
        expect(root.textContent).toContain("MULTIMEDIA & VIDEO INVESTIGATIF");
        expect(root.textContent).toContain("Liputan Investigasi Tata Kelola Sawit 1");
        expect(root.textContent).not.toContain("Semua Media");
        expect(root.textContent).not.toContain("Menampilkan");
        expect(root.textContent).not.toContain("Ringkasan video tidak boleh tampil");
        expect(root.textContent).not.toContain("Muat Lebih Banyak");
        expect(root.textContent).not.toContain("Reset");
        expect(root.querySelector('input[aria-label="Cari judul video atau topik diskusi"]')).not.toBeNull();
        expect(root.querySelector('input[aria-label="Filter tanggal publikasi media"]')).not.toBeNull();
        expect(root.querySelector(".xl\\:grid-cols-4")).not.toBeNull();
        expect(root.querySelectorAll("article").length).toBe(12);
        // YouTube default menggunakan object-cover dan tanpa label overlay merah di thumbnail
        const youtubeCardImg = root.querySelector("article img");
        expect(youtubeCardImg.className).toContain("object-cover");
        const mediaTabLabels = Array.from(root.querySelectorAll('[role="tablist"] button')).map((b) => b.textContent.trim());
        expect(mediaTabLabels).toEqual(["YouTube", "Instagram", "TikTok"]);
        expect(root.querySelector('[data-testid="media-platform-subscribe-btn"]')?.textContent).toContain("Subscribe");

        const flushAsync = async () => {
            await nextTick();
            await new Promise((r) => setTimeout(r, 25));
            await nextTick();
        };

        // Beralih ke tab Instagram (9:16) dan TikTok (9:16) untuk memverifikasi card image overlay seragam tanpa border + tinggi CTA seragam h-6
        const igTab = Array.from(root.querySelectorAll('[role="tablist"] button')).find((b) => b.textContent.trim() === "Instagram");
        igTab.click();
        await flushAsync();
        const igCard = root.querySelector('[data-testid="media-portrait-overlay-card"]');
        expect(igCard).not.toBeNull();
        expect(igCard.className).not.toContain("border-neutral-300");
        expect(igCard.querySelector("a")?.className).toContain("aspect-[9/16]");
        expect(igCard.querySelector("h2")?.className).toContain("!text-white");
        expect(igCard.querySelector("h2")?.className).not.toContain("group-hover:!text-isf-red");
        const igImg = igCard.querySelector("img");
        expect(igImg.className).toContain("object-contain");
        expect(igImg.className).toContain("group-hover:scale-105");
        const igBtn = root.querySelector('[data-testid="media-platform-instagram-btn"]');
        expect(igBtn?.textContent).toContain("Follow us on");
        expect(igBtn?.className).toContain("h-6");

        const tkTab = Array.from(root.querySelectorAll('[role="tablist"] button')).find((b) => b.textContent.trim() === "TikTok");
        tkTab.click();
        await flushAsync();
        const tkCard = root.querySelector('[data-testid="media-portrait-overlay-card"]');
        expect(tkCard).not.toBeNull();
        expect(tkCard.className).not.toContain("border-neutral-300");
        expect(tkCard.querySelector("a")?.className).toContain("aspect-[9/16]");
        expect(tkCard.querySelector("h2")?.className).toContain("!text-white");
        expect(tkCard.querySelector("h2")?.className).not.toContain("group-hover:!text-isf-red");
        const tkImg = tkCard.querySelector("img");
        expect(tkImg.className).toContain("object-contain");
        expect(tkImg.className).toContain("group-hover:scale-105");
        const tkBtn = root.querySelector('[data-testid="media-platform-tiktok-btn"]');
        expect(tkBtn?.textContent).toContain("FOLLOW");
        expect(tkBtn?.className).toContain("h-6");

        // Verifikasi skeleton card saat loading menyesuaikan rasio platform: Instagram & TikTok (9:16), YouTube (16:9)
        let resolvePending;
        mockGetMediaSorotan.mockImplementation(
            () =>
                new Promise((resolve) => {
                    resolvePending = resolve;
                }),
        );

        app.unmount();
        document.body.innerHTML = "";
        await mountView(MediaView, {}, "/media?platform=instagram");
        expect(root.querySelectorAll('[data-testid="media-portrait-skeleton-card"]').length).toBe(8);
        expect(root.querySelector('[data-testid="media-youtube-skeleton-card"]')).toBeNull();
        expect(root.querySelector('[data-testid="media-portrait-skeleton-card"]')?.className).toContain("aspect-[9/16]");

        app.unmount();
        document.body.innerHTML = "";
        await mountView(MediaView, {}, "/media?platform=tiktok");
        expect(root.querySelectorAll('[data-testid="media-portrait-skeleton-card"]').length).toBe(8);
        expect(root.querySelector('[data-testid="media-youtube-skeleton-card"]')).toBeNull();

        app.unmount();
        document.body.innerHTML = "";
        await mountView(MediaView, {}, "/media");
        expect(root.querySelectorAll('[data-testid="media-youtube-skeleton-card"]').length).toBe(8);
        expect(root.querySelector('[data-testid="media-portrait-skeleton-card"]')).toBeNull();
        if (resolvePending) resolvePending({ data: [] });
    });

    it("IsfInsightSlider menampilkan badge Sintesis ISF / Data Eksternal, inisial 2 huruf, dan tombol Lihat semua rata kanan tanpa border", async () => {
        await mountView(
            IsfInsightSlider,
            {
                insights: [
                    {
                        id: "1",
                        title: "Insight Internal 1",
                        sourceType: "internal",
                        readMoreUrl: "/artikel/kebijakan/uji",
                        author: { name: "Johan Prasetia", role: "Analis", avatar: "" },
                        unit: "%",
                        data: [{ label: "Setuju", value: 72 }],
                    },
                    {
                        id: "2",
                        title: "Insight Eksternal 2",
                        sourceType: "eksternal",
                        sourceUrl: "https://bps.go.id/data",
                        author: { name: "Dewi Lestari", role: "Peneliti", avatar: "" },
                        unit: "%",
                        data: [{ label: "Rilis", value: 55 }],
                    },
                ],
                showMoreButton: true,
            },
            "/beranda",
        );

        expect(root.querySelector('[data-testid="insight-counter"]')?.textContent.trim()).toBe("1/2");
        expect(root.querySelector('[data-testid="insight-source-badge"]')?.textContent.trim()).toBe("Sintesis ISF");
        expect(root.textContent).toContain("JP");
        const moreBtn = root.querySelector('[data-testid="more-insight-btn"]');
        expect(moreBtn).not.toBeNull();
        expect(moreBtn.textContent.trim()).toBe("Lihat semua");
        expect(moreBtn.getAttribute("href")).toBe("/insight");
        expect(moreBtn.parentElement?.className).toContain("justify-end");
        expect(moreBtn.className).not.toContain("border-neutral-300");

        // Judul pada Beranda / Insight dapat diklik menuju artikel tertaut
        const titleLink = root.querySelector("figcaption h3 a");
        expect(titleLink).not.toBeNull();
        expect(titleLink.getAttribute("href")).toBe("/artikel/kebijakan/uji");

        // Geser ke slide ke-2 (Eksternal)
        root.querySelector('button[aria-label="Insight berikutnya"]').click();
        await nextTick();
        expect(root.querySelector('[data-testid="insight-source-badge"]')?.textContent.trim()).toBe("Data Eksternal");

        // Preview mode hideTopStat menyembunyikan statistik atas chart
        app.unmount();
        document.body.innerHTML = "";
        await mountView(
            IsfInsightSlider,
            {
                insights: [
                    {
                        id: "1",
                        title: "Preview Insight",
                        sourceType: "internal",
                        unit: "%",
                        data: [{ label: "Keuangan", value: 64 }],
                    },
                ],
                hideTopStat: true,
            },
            "/beranda",
        );
        expect(root.querySelector('[data-testid="insight-top-stat"]')).toBeNull();
    });

    it("ArticleDetailView menyembunyikan link baca selengkapnya & footer link di bawah ISF Insight, dan InsightView berlayout seragam dengan pagination", async () => {
        mockGetArtikel.mockResolvedValue({
            data: {
                id: 55,
                slug: "artikel-dengan-insight",
                title: "Artikel Dengan Insight Terkait",
                category: "Kebijakan Publik",
                categorySlug: "kebijakan",
                path: "/artikel/kebijakan/artikel-dengan-insight",
                publishedAt: "2026-12-22",
                author: { name: "Analis ISF", role: "Peneliti Kebijakan" },
                body: "<p>Isi utama artikel.</p>",
                tags: [{ id: 1, name: "Regulasi", slug: "regulasi" }],
                insight: {
                    id: "99",
                    title: "Grafik Pendukung Artikel",
                    description: "Ringkasan grafik.",
                    sourceType: "internal",
                    sourceTitle: "Judul Artikel Rujukan Tidak Tampil",
                    readMoreUrl: "/artikel/kebijakan/artikel-dengan-insight",
                    unit: "%",
                    data: [{ label: "Mendukung", value: 64 }],
                },
            },
            related: [],
            recentArticles: [],
        });

        await mountView(ArticleDetailView, {}, "/artikel/kebijakan/artikel-dengan-insight");
        const insightEl = root.querySelector('[data-testid="artikel-insight"]');
        const tagsEl = root.querySelector('[data-testid="artikel-tags"]');
        expect(insightEl).not.toBeNull();
        expect(tagsEl).not.toBeNull();
        expect(insightEl.textContent).toContain("Grafik Pendukung Artikel");
        expect(insightEl.textContent).not.toContain("Baca selengkapnya");
        expect(insightEl.textContent).not.toContain("Judul Artikel Rujukan Tidak Tampil");
        // Pastikan posisi insight sebelum tags di DOM
        expect(Boolean(insightEl.compareDocumentPosition(tagsEl) & Node.DOCUMENT_POSITION_FOLLOWING)).toBe(true);

        app.unmount();
        document.body.innerHTML = "";

        mockGetInsight.mockResolvedValue({
            data: [
                {
                    id: "99",
                    title: "Arsip Insight Kebijakan",
                    description: "Deskripsi arsip insight tetap tampil tanpa tautan baca selengkapnya.",
                    sourceType: "internal",
                    sourceTitle: "Judul Artikel Tertaut Harus Tersembunyi",
                    readMoreUrl: "/artikel/kebijakan/arsip",
                    unit: "%",
                    data: [{ label: "Poin", value: 80 }],
                },
            ],
            meta: { currentPage: 1, lastPage: 2, perPage: 9, total: 12 },
            sectors: ["kebijakan"],
        });

        await mountView(InsightView, {}, "/insight");
        const header = root.querySelector("header.bg-isf-navy");
        expect(header).not.toBeNull();
        expect(header.querySelector("p.text-neutral-300")).toBeNull();
        expect(root.querySelector('select[aria-label="Filter Topik Kebijakan"]')).toBeNull();
        expect(root.textContent).toContain("Arsip Insight Kebijakan");
        expect(root.textContent).not.toContain("Baca selengkapnya");
        expect(root.textContent).not.toContain("Judul Artikel Tertaut Harus Tersembunyi");
        expect(root.querySelector("figcaption h3 a")?.getAttribute("href")).toBe("/artikel/kebijakan/arsip");
        expect(root.textContent).not.toContain("Muat Lebih Banyak");
        expect(root.querySelector('input[aria-label="Filter tanggal publikasi insight"]')).not.toBeNull();
        expect(root.querySelector('nav[aria-label="pagination"]')).not.toBeNull();
    });

    it("Multimedia memakai object-contain + blur backdrop, Header memfilter submenu tersembunyi tanpa tanggal/IHSG mobile, dan komponen responsif baru sesuai", async () => {
        await mountView(IsfFullLayerSections, { sections: {}, mediaSorotan: [] }, "/beranda");
        const videoSection = root.querySelector('section[aria-labelledby="section-video"]');
        const videoImgs = Array.from(videoSection.querySelectorAll("article img"));
        expect(videoImgs.some((img) => img.className.includes("object-contain"))).toBe(true);
        expect(videoImgs.some((img) => img.className.includes("blur-"))).toBe(true);

        app.unmount();
        document.body.innerHTML = "";

        setLandingContentVisibility({
            hukum_glosarium: false,
            kebijakan_policy_brief: false,
            halaman_media: false,
            halaman_survei: false,
        });
        await mountView(IsfHeader, {}, "/beranda");
        const headerNavLinks = Array.from(root.querySelectorAll("header nav a")).map((a) =>
            a.getAttribute("href"),
        );
        expect(headerNavLinks).not.toContain("/hukum/glosarium");
        expect(headerNavLinks).not.toContain("/kebijakan/policy-brief");
        expect(headerNavLinks).not.toContain("/media");
        expect(headerNavLinks).not.toContain("/survei");
        expect(root.querySelector(".sm\\:hidden")?.textContent || "").not.toContain("IHSG");
        expect(root.querySelector(".isf-nav-row > .hidden.sm\\:block.lg\\:hidden")).not.toBeNull();

        setLandingContentVisibility({
            hukum_glosarium: true,
            kebijakan_policy_brief: true,
            halaman_media: true,
            halaman_survei: true,
        });

        app.unmount();
        document.body.innerHTML = "";

        await mountView(
            TokohSurveyDiscoveryStrip,
            {
                items: Array.from({ length: 4 }, (_, i) => ({
                    id: i + 1,
                    slug: `tokoh-${i + 1}`,
                    name: `Tokoh Uji ${i + 1}`,
                    role_label: "Menteri",
                    member_count: 12,
                    member_average_100: 78,
                })),
            },
            "/politik",
        );
        expect(root.querySelector('[data-testid="survei-sosok-slider-track"]')).toBeNull();
        expect(root.textContent).toContain("Lihat Survei Sosok");
        expect(root.querySelector(".w-12.h-14")).not.toBeNull();

        app.unmount();
        document.body.innerHTML = "";

        await mountView(RubrikSearchDateBar, { searchQuery: "", selectedDate: "" }, "/politik");
        expect(root.querySelector(".flex-col.sm\\:flex-row")).not.toBeNull();

        app.unmount();
        document.body.innerHTML = "";

        await mountView(IsfMemberLayout, {}, "/anggota");
        expect(root.querySelector(".isf-mobile-gutter")?.className).toContain("pt-2");
    });
});
