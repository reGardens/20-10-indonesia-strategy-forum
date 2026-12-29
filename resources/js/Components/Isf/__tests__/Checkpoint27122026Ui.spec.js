import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import fs from "node:fs";
import path from "node:path";
import { createApp, h, nextTick } from "vue";
import { createMemoryHistory, createRouter, RouterView } from "vue-router";
import RichTextEditor from "@/Components/UI/RichTextEditor.vue";
import IsfHeader from "@/Components/Isf/IsfHeader.vue";
import IsfFooter from "@/Components/Isf/IsfFooter.vue";
import IsfInsightSlider from "@/Components/Isf/IsfInsightSlider.vue";
import IsfFullLayerSections from "@/Components/Isf/IsfFullLayerSections.vue";
import SurveiCard from "@/Components/Isf/SurveiCard.vue";
import ChannelSurveyStrip from "@/Components/Isf/Survey/ChannelSurveyStrip.vue";
import BerandaView from "@/Pages/Isf/views/BerandaView.vue";
import SosokDetailView from "@/Pages/Isf/views/SosokDetailView.vue";
import SurveiDetailView from "@/Pages/Isf/views/SurveiDetailView.vue";
import AnggotaDashboardView from "@/Pages/Isf/views/AnggotaDashboardView.vue";
import IsfMemberLayout from "@/Layouts/IsfMemberLayout.vue";
import CardSaveLikeActions from "@/Components/Isf/CardSaveLikeActions.vue";
import ArticleDetailView from "@/Pages/Isf/views/ArticleDetailView.vue";
import PolitikView from "@/Pages/Isf/views/PolitikView.vue";
import InsightView from "@/Pages/Isf/views/InsightView.vue";
import http from "@/api/http";
import { useMemberInteractions } from "@/Composables/useMemberInteractions";
import appRouter from "@/router/index.js";
import * as isfPublicService from "@/api/services/isfPublicService";

vi.mock("@/api/services/isfSessionService", () => ({
    getSession: () => Promise.resolve({ authenticated: false, name: null }),
    logout: () => Promise.resolve(),
    default: {
        getSession: () => Promise.resolve({ authenticated: false, name: null }),
        logout: () => Promise.resolve(),
    },
}));

describe("CHECKPOINT 27/12/2026 UI Requirements", () => {
    let root;
    let app;

    beforeEach(() => {
        root = document.createElement("div");
        document.body.appendChild(root);
        if (typeof window !== "undefined") {
            window.scrollTo = vi.fn();
        }
    });

    afterEach(() => {
        app?.unmount();
        app = undefined;
        root.remove();
        vi.restoreAllMocks();
    });

    it("RichTextEditor kembali ke kondisi awal tanpa toolbar sticky, fontFamily, atau sisipan Baca Juga yang mengubah gap", async () => {
        app = createApp({
            render: () =>
                h(RichTextEditor, {
                    modelValue: "<p>Paragraf satu.</p><p>Paragraf dua.</p>",
                }),
        });
        app.mount(root);
        await nextTick();

        expect(root.querySelector(".rich-text-editor")).toBeTruthy();
        expect(root.querySelector('[data-testid="rte-toolbar"]')).toBeNull();
        expect(root.querySelector('[data-testid="rte-font-trigger"]')).toBeNull();
        expect(root.querySelector('[data-testid="rte-heading-trigger"]')).toBeNull();
        expect(root.querySelector('[data-testid="rte-baca-juga-btn"]')).toBeNull();
    });

    it("ArticleDetailView memberi padding horizontal sejajar pada gambar sampul & isi artikel, merender font DINish, dan menyisipkan Baca Juga antara paragraf 2 dan 3", async () => {
        vi.spyOn(isfPublicService, "getArtikel").mockResolvedValue({
            data: {
                id: 99,
                slug: "artikel-baca-juga",
                title: "Artikel Uji Baca Juga",
                category: "Politik",
                categorySlug: "politik",
                path: "/artikel/politik/artikel-baca-juga",
                kategori: { key: "politik", title: "Politik", to: "/politik" },
                summary: "Ringkasan.",
                body: '<p><span style="font-family: DINish, Helvetica Neue, sans-serif">Paragraf satu naskah.</span></p><p>Paragraf dua naskah.</p><p>Paragraf tiga naskah.</p>',
                imageUrl: "/images/test.jpg",
                imageAlt: "Gambar Uji",
                author: { name: "Redaksi ISF", role: "Tim" },
                bacaJuga: [
                    {
                        id: 100,
                        title: "Kajian RUU Perampasan Aset Terkini",
                        slug: "kajian-ruu",
                        category: "hukum",
                        to: "/artikel/hukum/kajian-ruu",
                    },
                    {
                        id: 101,
                        title: "Artikel Kedua Tidak Ditampilkan",
                        slug: "artikel-kedua",
                        category: "hukum",
                        to: "/artikel/hukum/artikel-kedua",
                    },
                ],
                relatedTokoh: [],
                factBlocks: [],
                tags: [],
            },
            related: [],
            recentArticles: [],
        });

        const router = createRouter({
            history: createMemoryHistory(),
            routes: appRouter.options.routes,
        });
        await router.push("/artikel/politik/artikel-baca-juga");
        await router.isReady();

        app = createApp({ render: () => h(ArticleDetailView) });
        app.use(router);
        app.mount(root);
        await nextTick();
        await new Promise((r) => setTimeout(r, 40));
        await nextTick();

        const bodyEl = root.querySelector('[data-testid="artikel-body"]');
        const figureEl = root.querySelector("article figure");
        expect(bodyEl).toBeTruthy();
        // Gambar besar dan isi artikel harus sama-sama menggunakan padding sectionPad sejajar
        expect(figureEl?.className || "").toContain("xl:px-[30px]");
        expect(bodyEl.parentElement?.className || "").toContain("xl:px-[30px]");
        expect(bodyEl.innerHTML).toContain("font-family: DINish");

        const childrenHtml = bodyEl.innerHTML;
        const p2Pos = childrenHtml.indexOf("Paragraf dua naskah.");
        const bjPos = childrenHtml.indexOf("Baca juga:");
        const p3Pos = childrenHtml.indexOf("Paragraf tiga naskah.");
        expect(p2Pos).toBeGreaterThan(-1);
        expect(bjPos).toBeGreaterThan(p2Pos);
        expect(p3Pos).toBeGreaterThan(bjPos);

        const bjLinks = bodyEl.querySelectorAll('[data-testid="artikel-baca-juga"] a');
        expect(bjLinks.length).toBe(1);
        expect(bjLinks[0]?.textContent?.trim()).toBe("Kajian RUU Perampasan Aset Terkini");
        expect(bjLinks[0]?.className || "").toContain("text-isf-red");

        // Uji juga naskah yang terbungkus wrapper <div> tunggal -> Baca Juga tetap di antara paragraf 2 dan 3
        app.unmount();
        vi.spyOn(isfPublicService, "getArtikel").mockResolvedValue({
            data: {
                id: 102,
                slug: "artikel-baca-juga-wrapper",
                title: "Artikel Wrapper Div",
                category: "Politik",
                categorySlug: "politik",
                path: "/artikel/politik/artikel-baca-juga-wrapper",
                kategori: { key: "politik", title: "Politik", to: "/politik" },
                body: '<div><p>Paragraf satu wrapper.</p><p>Paragraf dua wrapper.</p><p>Paragraf tiga wrapper.</p></div>',
                author: { name: "Redaksi ISF", role: "Tim" },
                bacaJuga: [{ id: 100, title: "Rujukan Wrapper", slug: "rujukan-wrapper", category: "hukum", to: "/artikel/hukum/rujukan-wrapper" }],
                relatedTokoh: [],
                factBlocks: [],
                tags: [],
            },
            related: [],
            recentArticles: [],
        });
        await router.push("/artikel/politik/artikel-baca-juga-wrapper");
        await router.isReady();
        app = createApp({ render: () => h(ArticleDetailView) });
        app.use(router);
        app.mount(root);
        await nextTick();
        await new Promise((r) => setTimeout(r, 40));
        await nextTick();
        const wrappedBodyHtml = root.querySelector('[data-testid="artikel-body"]')?.innerHTML || "";
        expect(wrappedBodyHtml.indexOf("Baca juga:")).toBeGreaterThan(wrappedBodyHtml.indexOf("Paragraf dua wrapper."));
        expect(wrappedBodyHtml.indexOf("Paragraf tiga wrapper.")).toBeGreaterThan(wrappedBodyHtml.indexOf("Baca juga:"));

        // Uji juga naskah 1x Enter / Shift+Enter (<p><span style="font-family: Georgia, serif">P1<br>P2<br>P3</span></p>)
        app.unmount();
        vi.spyOn(isfPublicService, "getArtikel").mockResolvedValue({
            data: {
                id: 103,
                slug: "artikel-single-enter-br",
                title: "Artikel Single Enter",
                category: "Hukum",
                categorySlug: "hukum",
                path: "/artikel/hukum/artikel-single-enter-br",
                kategori: { key: "hukum", title: "Hukum", to: "/hukum" },
                body: '<p><span style="font-family: Georgia, serif">Paragraf satu br.<br>Paragraf dua br.<br>Paragraf tiga br.</span></p>',
                author: { name: "Redaksi ISF", role: "Tim" },
                bacaJuga: [{ id: 100, title: "Rujukan Single Enter", slug: "rujukan-br", category: "hukum", to: "/artikel/hukum/rujukan-br" }],
                relatedTokoh: [],
                factBlocks: [],
                tags: [],
            },
            related: [],
            recentArticles: [],
        });
        await router.push("/artikel/hukum/artikel-single-enter-br");
        await router.isReady();
        app = createApp({ render: () => h(ArticleDetailView) });
        app.use(router);
        app.mount(root);
        await nextTick();
        await new Promise((r) => setTimeout(r, 40));
        await nextTick();
        const brBodyHtml = root.querySelector('[data-testid="artikel-body"]')?.innerHTML || "";
        expect(brBodyHtml.indexOf("Baca juga:")).toBeGreaterThan(brBodyHtml.indexOf("Paragraf dua br."));
        expect(brBodyHtml.indexOf("Paragraf tiga br.")).toBeGreaterThan(brBodyHtml.indexOf("Baca juga:"));
    });

    it("IsfInsightSlider menonaktifkan tautan judul jika tidak ditautkan ke artikel dan tetap menggunakan equal-height grid stack", async () => {
        const router = createRouter({
            history: createMemoryHistory(),
            routes: appRouter.options.routes,
        });
        await router.push("/beranda");
        await router.isReady();

        app = createApp({
            render: () =>
                h(IsfInsightSlider, {
                    insights: [
                        {
                            id: "insight-1",
                            title: "Evaluasi Kabinet Tanpa Artikel Tertaut",
                            description: "Ringkasan",
                            sourceType: "internal",
                            unit: "%",
                            data: [
                                { label: "Kinerja Kabinet", role_label: "Eksekusi", row_verdict: "Baik", value: 78 },
                                { label: "Komunikasi Publik", role_label: "Narasi", row_verdict: "Biasa Saja", value: 62 },
                            ],
                        },
                        {
                            id: "insight-2",
                            title: "Slide Kedua Tertaut Artikel",
                            sourceType: "internal",
                            unit: "%",
                            readMoreUrl: "/artikel/politik/slide-2",
                            data: [{ label: "Opsi A", value: 70 }],
                        },
                    ],
                }),
        });
        app.use(router);
        app.mount(root);
        await nextTick();

        expect(root.querySelector('[data-testid="insight-equal-height-stack"]')?.className).toContain("grid");
        expect(root.querySelectorAll('[data-testid="insight-equal-height-stack"] > figure').length).toBe(2);

        // Slide 1 tanpa readMoreUrl / sourceUrl tidak boleh memiliki tautan <a> pada judul
        expect(root.querySelector('[data-testid="insight-chart"] h3 a')).toBeNull();
        expect(root.querySelector('[data-testid="insight-chart"] [data-testid="insight-unlinked-title"]')).toBeTruthy();

        // Slide 2 yang tertaut artikel memiliki link ke /artikel/politik/slide-2
        const linkedSlide = root.querySelector('[data-testid="insight-chart-slide-1"]');
        expect(linkedSlide?.querySelector("h3 a")?.getAttribute("href")).toBe("/artikel/politik/slide-2");

        expect(root.textContent).toContain("Kinerja Kabinet");
        expect(root.textContent).toContain("Komunikasi Publik");
    });

    it("SurveiCard mengarahkan klik ke halaman deskripsi survei (/survei/:slug) sebelum mengisi", async () => {
        const router = createRouter({
            history: createMemoryHistory(),
            routes: appRouter.options.routes,
        });
        await router.push("/survei");
        await router.isReady();

        const pollSurvey = {
            id: 77,
            title: "Survei Anggota Kepuasan Kebijakan",
            slug: "survei-anggota-kepuasan",
            topic: "politik",
            region: "nasional",
            is_member_active: true,
            mode_survei: "member_poll",
            member_status: "belum_diisi",
            summary: "Deskripsi ringkas survei anggota.",
            editorial_intro: "Pengantar lengkap jajak pendapat.",
            estimated_minutes: 5,
            questions: [{ id: "q1", type: "scale", question: "Skala?" }],
        };

        vi.spyOn(isfPublicService, "getSurveiDetail").mockResolvedValue({
            survey: pollSurvey,
            relatedSurveys: [],
            is_completed: false,
            can_view_results: false,
        });

        app = createApp({ render: () => h(SurveiCard, { survey: pollSurvey }) });
        app.use(router);
        app.mount(root);
        await nextTick();

        const cardLink = root.querySelector('[data-testid="survei-card-link"]');
        expect(cardLink).toBeTruthy();
        expect(cardLink.getAttribute("href")).toBe("/survei/survei-anggota-kepuasan");
        // Card SurveiCard tidak menampilkan tombol CTA "Isi Survei" dan menempatkan estimasi menit di baris status atas
        expect(root.textContent).not.toContain("Isi Survei");
        expect(cardLink.textContent).toContain("5 Menit");
        expect(cardLink.textContent).toContain("Belum Diisi");

        // Render halaman deskripsi /survei/:slug
        app.unmount();
        await router.push("/survei/survei-anggota-kepuasan");
        await router.isReady();
        app = createApp({ render: () => h(SurveiDetailView) });
        app.use(router);
        app.mount(root);
        await nextTick();
        await new Promise((r) => setTimeout(r, 40));
        await nextTick();

        const descPage = root.querySelector('[data-testid="survei-description-page"]');
        expect(descPage).toBeTruthy();
        expect(descPage.textContent).toContain("Deskripsi Survei");
        expect(descPage.textContent).toContain("Pengantar lengkap jajak pendapat.");
        expect(root.querySelector("header h1")?.textContent?.trim()).toBe("Detail Survei");
        expect(root.querySelector('nav[aria-label="Breadcrumb"]')?.textContent).toContain("Detail Survei");
        expect(root.textContent).not.toContain("Kembali ke Daftar Survei");
        expect(root.textContent).not.toContain("Jajak Pendapat Anggota ISF (Non-Representatif)");
        expect(root.textContent).not.toContain("Privasi & Ketentuan");
        const startBtn = root.querySelector('[data-testid="survei-start-btn"]');
        expect(startBtn?.getAttribute("href")).toBe("/survei/survei-anggota-kepuasan/isi");
    });

    it("PolitikView merender judul Survei Tokoh Politik dan IsfFooter full-width dengan copyright sejajar baris bawah", async () => {
        const router = createRouter({
            history: createMemoryHistory(),
            routes: appRouter.options.routes,
        });
        await router.push("/politik");
        await router.isReady();

        vi.spyOn(isfPublicService, "getFooter").mockResolvedValue({ data: null });
        app = createApp({
            render: () =>
                h("div", [
                    h(ChannelSurveyStrip, {
                        surveys: [{ id: 1, title: "Poll Politik", slug: "poll-politik", topic: "politik" }],
                        channelTitle: "Politik",
                        headingTitle: "Survei Tokoh Politik",
                    }),
                    h(IsfFooter),
                ]),
        });
        app.use(router);
        app.mount(root);
        await nextTick();

        expect(root.textContent).toContain("Survei Tokoh Politik");
        expect(root.textContent).not.toContain("Survei Kanal Politik");

        const footerContainers = Array.from(root.querySelectorAll("footer > div"));
        expect(footerContainers[0]?.className || "").toContain("w-full");
        expect(footerContainers[0]?.className || "").not.toContain("max-w-[1400px]");
        // Copyright harus berada di baris ke-2 (pojok kanan sejajar dengan Syarat & Ketentuan)
        expect(footerContainers[0]?.querySelector('[data-testid="footer-copyright"]')).toBeNull();
        expect(footerContainers[1]?.querySelector('[data-testid="footer-copyright"]')).toBeTruthy();
    });

    it("IsfInsightSlider memosisikan ikon Multi-Sosok sesuai halaman, meniadakan komponen Kesimpulan/Peringkat, menghilangkan link footer, & menyembunyikan row_note di Beranda", async () => {
        const router = createRouter({
            history: createMemoryHistory(),
            routes: appRouter.options.routes,
        });
        await router.push("/beranda");
        await router.isReady();

        const insightData = {
            id: "mbg-3layer",
            aspekEvaluasi: "Program Strategis",
            title: "Kesiapan Koordinasi Program Strategis",
            description: "Pemetaan kesiapan lintas kementerian.",
            sourceType: "internal",
            sourceTitle: "Judul Sumber Yang Tidak Boleh Muncul",
            unit: "%",
            sosoks: [
                { id: 1, name: "Budi Teknokrat", slug: "budi-teknokrat", position: "Kepala BGN", photoUrl: null, initials: "BT", to: "/sosok/budi-teknokrat" },
                { id: 2, name: "Sri Fiskal", slug: "sri-fiskal", position: "Menkeu", photoUrl: "/images/sri.jpg", initials: "SF", to: "/sosok/sri-fiskal" },
                { id: 3, name: "Ahmad Koordinasi", slug: "ahmad-koordinasi", position: "Menko", photoUrl: null, initials: "AK", to: "/sosok/ahmad-koordinasi" },
                { id: 4, name: "Dina Pendidikan", slug: "dina-pendidikan", position: "Mendikdasmen", photoUrl: null, initials: "DP", to: "/sosok/dina-pendidikan" },
            ],
            verdict: {
                label: "Baik",
                mode: "auto",
                avg: 3.75,
                basis: "Survei panel ahli ISF Kuartal I.",
            },
            data: [
                {
                    label: "Budi Teknokrat",
                    role_label: "Kesiapan Teknis",
                    row_note: "SOP teknis paling siap diuji coba.",
                    sosok: { id: 1, name: "Budi Teknokrat", slug: "budi-teknokrat", position: "Kepala BGN", photoUrl: null, initials: "BT", to: "/sosok/budi-teknokrat" },
                    value: 82,
                },
                {
                    label: "Sri Fiskal",
                    role_label: "Skema Anggaran",
                    row_note: "Alokasi fiskal terpetakan.",
                    sosok: { id: 2, name: "Sri Fiskal", slug: "sri-fiskal", position: "Menkeu", photoUrl: "/images/sri.jpg", initials: "SF", to: "/sosok/sri-fiskal" },
                    value: 76,
                },
            ],
        };

        // 1. Mode Slider Beranda (hideDescription=true, detailed=false) -> icon sosok tepat di bawah judul, tanpa verdict box & tanpa link sumber bawah
        app = createApp({
            render: () => h(IsfInsightSlider, { insights: [insightData], hideDescription: true, detailed: false }),
        });
        app.use(router);
        app.mount(root);
        await nextTick();

        expect(root.querySelector('[data-testid="insight-aspek-chips"]')?.textContent).toContain("Program Strategis");
        const stackBeranda = root.querySelector('[data-testid="insight-avatar-stack"]');
        const titleEl = root.querySelector('[data-testid="insight-chart"] figcaption h3');
        expect(stackBeranda).toBeTruthy();
        expect(stackBeranda.textContent).toContain("BT");
        expect(stackBeranda.textContent).toContain("+1");
        expect(Boolean(titleEl.compareDocumentPosition(stackBeranda) & Node.DOCUMENT_POSITION_FOLLOWING)).toBe(true);
        expect(root.querySelector('[data-testid="insight-unit-badge"]')).toBeNull();
        expect(root.textContent).not.toContain("Satuan:");
        expect(root.querySelector('[data-testid="insight-verdict-box"]')).toBeNull();
        expect(root.querySelector('[data-testid="insight-row-verdict"]')).toBeNull();
        expect(root.textContent).not.toContain("Judul Sumber Yang Tidak Boleh Muncul");
        expect(root.querySelector('[data-testid="insight-row-note"]')).toBeNull();

        // 2. Mode Detail / Insight (hideDescription=false, detailed=true) -> icon sosok di bawah deskripsi, row_note tampil
        app.unmount();
        app = createApp({
            render: () => h(IsfInsightSlider, { insights: [insightData], hideDescription: false, detailed: true }),
        });
        app.use(router);
        app.mount(root);
        await nextTick();
        const stackDetail = root.querySelector('[data-testid="insight-avatar-stack"]');
        const descEl = root.querySelector('[data-testid="insight-chart"] figcaption p.line-clamp-2');
        expect(descEl && stackDetail).toBeTruthy();
        expect(Boolean(descEl.compareDocumentPosition(stackDetail) & Node.DOCUMENT_POSITION_FOLLOWING)).toBe(true);
        const figure = root.querySelector('[data-testid="insight-chart"]');
        expect(figure?.className || "").not.toContain("rounded-xl");
        expect(figure?.innerHTML || "").not.toContain("bg-gradient-to-r");
        expect(titleEl?.className || "").toContain("sm:text-[20px]");
        expect(descEl?.parentElement?.className || "").toContain("sm:text-[14.5px]");
        expect(root.querySelector('[data-testid="insight-row-note"]')?.textContent).toContain("SOP teknis paling siap diuji coba.");
    });

    it("InsightView menyediakan filter dinamis Aspek Evaluasi dan meneruskan query aspek ke API", async () => {
        const getInsightSpy = vi.spyOn(isfPublicService, "getInsight").mockResolvedValue({
            data: [],
            meta: { currentPage: 1, lastPage: 1, perPage: 9, total: 0 },
            aspekOptions: ["Program Strategis", "Kinerja"],
        });

        const router = createRouter({
            history: createMemoryHistory(),
            routes: appRouter.options.routes,
        });
        await router.push({ path: "/insight", query: { aspek: "Program Strategis" } });
        await router.isReady();

        app = createApp({ render: () => h(InsightView) });
        app.use(router);
        app.mount(root);
        await nextTick();
        await new Promise((r) => setTimeout(r, 40));
        await nextTick();

        expect(getInsightSpy).toHaveBeenCalledWith(expect.objectContaining({ aspek: "Program Strategis" }));
        expect(root.querySelector('button[aria-label="Filter Aspek Evaluasi ISF Insight"]')).toBeTruthy();
    });

    it("IsfFullLayerSections bagian Hukum memakai flex-col (maksimal 5 item kolom 3) serta menyembunyikan Sosok Terkait", async () => {
        const router = createRouter({
            history: createMemoryHistory(),
            routes: appRouter.options.routes,
        });
        await router.push("/beranda");
        await router.isReady();

        app = createApp({
            render: () =>
                h(IsfFullLayerSections, {
                    mediaSorotan: [],
                    sections: {
                        hukum: {
                            title: "Hukum",
                            to: "/artikel/hukum",
                            items: [
                                { id: 1, title: "Kiri 1 Hukum", slug: "kiri-1", to: "/artikel/hukum/kiri-1" },
                                { id: 2, title: "Kiri 2 Hukum", slug: "kiri-2", to: "/artikel/hukum/kiri-2" },
                                { id: 3, title: "Lead Hukum", slug: "lead-hukum", to: "/artikel/hukum/lead" },
                                {
                                    id: 4,
                                    title: "Kanan 1 Hukum",
                                    slug: "kanan-1",
                                    to: "/artikel/hukum/kanan-1",
                                    relatedTokoh: [{ id: 11, name: "Prof. Jimly", slug: "jimly", to: "/sosok/jimly" }],
                                },
                                { id: 5, title: "Kanan 2 Hukum", slug: "kanan-2", to: "/artikel/hukum/kanan-2" },
                                { id: 6, title: "Kanan 3 Hukum", slug: "kanan-3", to: "/artikel/hukum/kanan-3" },
                                { id: 7, title: "Kanan 4 Hukum", slug: "kanan-4", to: "/artikel/hukum/kanan-4" },
                                { id: 8, title: "Kanan 5 Hukum", slug: "kanan-5", to: "/artikel/hukum/kanan-5" },
                                { id: 9, title: "Kanan 6 Terpotong", slug: "kanan-6", to: "/artikel/hukum/kanan-6" },
                            ],
                        },
                    },
                }),
        });
        app.use(router);
        app.mount(root);
        await nextTick();

        const hukumSection = root.querySelector('section[aria-labelledby="section-hukum"]');
        expect(hukumSection).toBeTruthy();
        const rightCol = hukumSection.querySelector(".order-2.lg\\:order-3");
        expect(rightCol?.className || "").toContain("flex-col");
        expect(rightCol?.className || "").not.toContain("grid-cols-1");
        expect(rightCol?.querySelectorAll("article").length).toBe(5);
        expect(rightCol?.textContent).not.toContain("Kanan 6 Terpotong");
        expect(hukumSection.textContent).not.toContain("Prof. Jimly");
        expect(hukumSection.textContent).not.toContain("Sosok Terkait:");
        expect(hukumSection.querySelector('[data-testid="sosok-terkait-links"]')).toBeNull();
        const rightCard = rightCol?.querySelector("article");
        expect(rightCard?.className || "").toContain("isf-card-hover");
        expect(rightCard?.querySelector("h3")?.className || "").toContain("lg:text-[14px]");
    });

    it("ArticleDetailView mendahulukan marker eksplisit data-baca-juga dari RichTextEditor sebelum fallback paragraf ke-2", async () => {
        const router = createRouter({
            history: createMemoryHistory(),
            routes: appRouter.options.routes,
        });
        await router.push("/artikel/hukum/uji-baca-juga-opsi-b");
        await router.isReady();

        vi.spyOn(isfPublicService, "getArtikel").mockResolvedValue({
            data: {
                id: 91,
                title: "Artikel Dengan Marker Baca Juga",
                slug: "uji-baca-juga-opsi-b",
                path: "/artikel/hukum/uji-baca-juga-opsi-b",
                category: "Hukum",
                author: { name: "Tim Hukum ISF", role: "Redaksi" },
                body: '<p>Paragraf pembuka tunggal.</p><div data-baca-juga="true" class="isf-baca-juga-marker">SISIPAN</div><p>Paragraf penutup.</p>',
                bacaJuga: [{ id: 92, title: "Rujukan Pilihan Editor", slug: "rujukan", to: "/artikel/hukum/rujukan" }],
            },
            related: [],
            recentArticles: [],
        });

        app = createApp({ render: () => h(ArticleDetailView) });
        app.use(router);
        app.mount(root);
        await nextTick();
        await new Promise((r) => setTimeout(r, 40));
        await nextTick();

        const bodyWrap = root.querySelector('[data-testid="artikel-body"]');
        expect(bodyWrap).toBeTruthy();
        const children = Array.from(bodyWrap.children);
        expect(children.length).toBe(3);
        expect(children[0].textContent).toContain("Paragraf pembuka tunggal.");
        expect(children[1].getAttribute("data-testid")).toBe("artikel-baca-juga");
        expect(children[1].textContent).toContain("Rujukan Pilihan Editor");
        expect(children[2].textContent).toContain("Paragraf penutup.");
        expect(bodyWrap.textContent).not.toContain("SISIPAN");
    });

    it("IsfHeader menempatkan drawer menu mobile secara absolute di luar tinggi header agar spacer body tidak ikut naik/turun", async () => {
        const router = createRouter({
            history: createMemoryHistory(),
            routes: appRouter.options.routes,
        });
        await router.push("/beranda");
        await router.isReady();

        app = createApp({ render: () => h(IsfHeader) });
        app.use(router);
        app.mount(root);
        await nextTick();

        const spacer = root.querySelector(".isf-header-spacer");
        const panel = root.querySelector("#isf-menu-panel");
        const toggleBtn = root.querySelector('button[aria-controls="isf-menu-panel"]');
        expect(spacer).toBeTruthy();
        expect(panel).toBeTruthy();
        expect(toggleBtn).toBeTruthy();

        const initialHeight = spacer.style.height;
        expect(panel.className).toContain("absolute");
        expect(panel.className).toContain("top-full");

        toggleBtn.click();
        await nextTick();
        expect(spacer.style.height).toBe(initialHeight);

        toggleBtn.click();
        await nextTick();
        expect(spacer.style.height).toBe(initialHeight);
    });

    it("BerandaView baris 2 Infografik Terbaru tidak memakai margin negatif -m-1.5 agar 4 kartu sejajar penuh dengan baris 1", async () => {
        const router = createRouter({
            history: createMemoryHistory(),
            routes: appRouter.options.routes,
        });
        await router.push("/beranda");
        await router.isReady();

        const infografikItems = Array.from({ length: 6 }, (_, i) => ({
            id: i + 1,
            title: `Infografik ${i + 1}`,
            category: "Kebijakan",
            imageUrl: "/images/test.jpg",
            to: `/infografik/item-${i + 1}`,
            publishedAt: "2026-12-28",
        }));

        vi.spyOn(isfPublicService, "getBeranda").mockResolvedValue({
            infografik: infografikItems,
            banners: [],
            topBars: [],
            hotNews: [],
            topRank: [],
            topNews: [],
            mediaSorotan: [],
            mediaPopular: [],
            mediaLatest: [],
            pekanIni: { items: [] },
            sections: {},
            charts: [],
        });

        app = createApp({ render: () => h(BerandaView) });
        app.use(router);
        app.mount(root);
        await nextTick();
        await new Promise((r) => setTimeout(r, 40));
        await nextTick();

        const infSection = root.querySelector('section[aria-labelledby="infografik-terbaru"]');
        expect(infSection).toBeTruthy();
        const row2Cards = infSection.querySelectorAll(".lg\\:grid-cols-4 a");
        expect(row2Cards.length).toBe(4);
        row2Cards.forEach((card) => {
            expect(card.className).toContain("isf-card-hover");
            expect(card.className).not.toContain("-m-1.5");
            const bodyPad = card.querySelector("div.px-3\\.5");
            expect(bodyPad).toBeTruthy();
            expect(bodyPad.className).toContain("pb-3.5");
        });
    });

    it("SosokDetailView menggunakan efek hover kartu standar isf-card-hover pada kartu terkait", async () => {
        const router = createRouter({
            history: createMemoryHistory(),
            routes: appRouter.options.routes,
        });
        await router.push("/sosok/budi-teknokrat");
        await router.isReady();

        vi.spyOn(isfPublicService, "getSosokDetail").mockResolvedValue({
            tokoh: {
                id: 1,
                slug: "budi-teknokrat",
                name: "Budi Teknokrat",
                position: "Kepala BGN",
                role_category: "eksekutif-birokrat",
                bio: "Biografi uji.",
            },
            tabs: {
                profil: {
                    bio: "Biografi uji.",
                    career_timeline: [],
                    education: [{ degree: "S3 Ekonomi", institution: "UI", year: "2018" }],
                },
                analisis: {
                    selectedPolicies: [{ id: 1, nama: "Kebijakan Pangan", deskripsi: "Ringkasan kebijakan" }],
                },
                berita: {
                    articles: [{ slug: "berita-uji", title: "Berita Terkait Uji", category: "Politik", to: "/artikel/politik/berita-uji" }],
                },
            },
            tokohEksekutif: [{ id: 2, slug: "eksek-1", name: "Tokoh Eksekutif Uji", position: "Menteri" }],
            tokohLegislatif: [{ id: 3, slug: "leg-1", name: "Tokoh Legislatif Uji", position: "Anggota DPR" }],
        });

        app = createApp({ render: () => h(SosokDetailView) });
        app.use(router);
        app.mount(root);
        await nextTick();
        await new Promise((r) => setTimeout(r, 40));
        await nextTick();

        const eksekCard = root.querySelector('section[aria-labelledby="tokoh-eksekutif-title"] a');
        const legCard = root.querySelector('section[aria-labelledby="tokoh-legislatif-title"] a');
        const artikelCard = root.querySelector('section[aria-labelledby="profil-artikel-terkait-title"] a');
        expect(eksekCard?.className || "").toContain("isf-card-hover");
        expect(legCard?.className || "").toContain("isf-card-hover");
        expect(artikelCard?.className || "").toContain("isf-card-hover");
    });

    it("RichTextEditor tidak lagi menyusutkan paragraf kosong ke line-height 0.4 agar kursor tidak bergeser turun saat mengetik", async () => {
        app = createApp({
            render: () =>
                h(RichTextEditor, {
                    modelValue: "<p>Paragraf satu.</p><p></p>",
                }),
        });
        app.mount(root);
        await nextTick();

        const rteSource = fs.readFileSync(
            path.resolve(process.cwd(), "resources/js/Components/UI/RichTextEditor.vue"),
            "utf8",
        );
        const cssSource = fs.readFileSync(
            path.resolve(process.cwd(), "resources/css/isf.css"),
            "utf8",
        );
        expect(rteSource).not.toContain("line-height: 0.4");
        expect(rteSource).toContain("margin-bottom: 1.35rem !important;");
        expect(cssSource).toContain("margin-bottom: 1.35rem;");
    });

    it("Role 'user' di Portal Anggota hanya melihat menu Aktifitas & Profile, dapat Save/Like konten, dan diblokir mengisi Survei", async () => {
        const router = createRouter({
            history: createMemoryHistory(),
            routes: appRouter.options.routes,
        });
        await router.push("/anggota");
        await router.isReady();

        const { useIsfSession } = await import("@/Composables/useIsfSession");
        const { session, clearSession } = useIsfSession();
        session.value = {
            ...session.value,
            authenticated: true,
            name: "Pengguna Uji",
        };

        vi.spyOn(http, "get").mockImplementation((url) => {
            if (String(url).includes("/isf/member/interactions/summary")) {
                return Promise.resolve({
                    data: {
                        is_member: false,
                        can_save_like: true,
                        can_fill_survey: false,
                        roles: ["user"],
                        saved: { artikel: [12], sosok: [], survei: [] },
                        liked: { artikel: [], sosok: [5], survei: [] },
                        saved_slugs: { artikel: ["artikel-uji"], sosok: [], survei: [] },
                        liked_slugs: { artikel: [], sosok: ["tokoh-uji"], survei: [] },
                    },
                });
            }
            if (String(url).includes("/isf/profile")) {
                return Promise.resolve({
                    data: { data: { id: 9, name: "Pengguna Uji", roles: ["user"], features: [] } },
                });
            }
            if (String(url).includes("/isf/member/activities")) {
                return Promise.resolve({ data: { logs: [], letters: [], reviews: [], surveys: [], reports: [] } });
            }
            if (String(url).includes("/isf/anggota")) {
                return Promise.resolve({ data: { alerts: [], user: { name: "Pengguna Uji" } } });
            }
            return Promise.resolve({ data: {} });
        });

        await useMemberInteractions().refreshSummary();

        // 1. Cek Sidebar IsfMemberLayout + tab AnggotaDashboardView via RouterView
        app = createApp({
            render: () => h(RouterView),
        });
        app.use(router);
        app.mount(root);
        await nextTick();
        await new Promise((r) => setTimeout(r, 40));
        await nextTick();

        const navLabels = Array.from(root.querySelectorAll('nav[aria-label="Menu anggota"] a')).map((a) =>
            a.textContent.trim(),
        );
        expect(navLabels).toEqual(["Aktifitas", "Profile"]);

        const tabLabels = Array.from(root.querySelectorAll("#konten-utama button")).map((b) =>
            b.textContent.trim(),
        );
        expect(tabLabels).not.toContain("Alerts");
        expect(tabLabels).not.toContain("Buat Artikel");
        expect(tabLabels).not.toContain("Daftar Save & Like");

        // 2. Cek CardSaveLikeActions tetap aktif untuk role 'user'
        app.unmount();
        app = createApp({
            render: () =>
                h(CardSaveLikeActions, {
                    itemType: "artikel",
                    itemId: 12,
                    itemSlug: "artikel-uji",
                }),
        });
        app.use(router);
        app.mount(root);
        await nextTick();
        expect(root.querySelectorAll("button").length).toBe(2);

        // 3. Cek SurveiDetailView memblokir halaman isi survei untuk role 'user'
        app.unmount();
        vi.spyOn(isfPublicService, "getSurveiDetail").mockResolvedValue({
            can_participate: false,
            survey: {
                id: 77,
                slug: "survei-uji-user",
                title: "Survei Khusus Member",
                mode_survei: "member_poll",
                is_member_active: true,
                questions: [{ id: "q1", type: "radio", question: "Tes?", options: ["A", "B"] }],
            },
        });
        await router.push("/survei/survei-uji-user/isi");
        await router.isReady();
        app = createApp({ render: () => h(SurveiDetailView) });
        app.use(router);
        app.mount(root);
        await nextTick();
        await new Promise((r) => setTimeout(r, 40));
        await nextTick();

        expect(root.querySelector('[data-testid="survei-user-restricted"]')).toBeTruthy();

        clearSession();
        useMemberInteractions().reset();
    });

    it("ArticleMultiSelect, MultiSelect, dan FilterSelect menolak duplikasi opsi serta race condition saat memuat daftar", async () => {
        const ArticleMultiSelect = (await import("@/Components/Cms/ArticleMultiSelect.vue")).default;
        const { MultiSelect, FilterSelect } = await import("@/Components/UI");
        const { cmsResources } = await import("@/api/services/isfCmsService");

        let resolveFirst;
        const listSpy = vi.spyOn(cmsResources.artikel, "list").mockImplementationOnce(
            () =>
                new Promise((resolve) => {
                    resolveFirst = resolve;
                }),
        ).mockImplementationOnce(() =>
            Promise.resolve({
                data: [
                    { id: 10, title: "Artikel Hukum Satu", slug: "hukum-1", category: "hukum" },
                    { id: 10, title: "Artikel Hukum Satu", slug: "hukum-1", category: "hukum" },
                    { id: 11, title: "Artikel Hukum Dua", slug: "hukum-2", category: "hukum" },
                ],
                meta: { last_page: 1, total: 2 },
            }),
        );

        app = createApp({
            render: () =>
                h(ArticleMultiSelect, {
                    modelValue: [],
                    category: "kebijakan",
                }),
        });
        app.mount(root);
        await nextTick();

        // Trigger perubahan kategori sebelum request pertama selesai (race condition)
        app.unmount();
        app = createApp({
            render: () =>
                h(ArticleMultiSelect, {
                    modelValue: [],
                    category: "hukum",
                }),
        });
        // Uji langsung list yang mengandung id ganda
        listSpy.mockResolvedValueOnce({
            data: [
                { id: 10, title: "Artikel Hukum Satu", slug: "hukum-1", category: "hukum" },
                { id: 10, title: "Artikel Hukum Satu", slug: "hukum-1", category: "hukum" },
                { id: 11, title: "Artikel Hukum Dua", slug: "hukum-2", category: "hukum" },
            ],
            meta: { last_page: 1, total: 2 },
        });
        app.mount(root);
        await nextTick();
        resolveFirst?.({
            data: [{ id: 999, title: "Artikel Lama Kebijakan", slug: "lama", category: "kebijakan" }],
            meta: { last_page: 1, total: 1 },
        });
        await new Promise((r) => setTimeout(r, 40));
        await nextTick();

        const checkboxes = root.querySelectorAll('input[type="checkbox"]');
        expect(checkboxes.length).toBe(2);

        // Uji MultiSelect tidak menampilkan opsi duplikat dengan value yang sama
        app.unmount();
        app = createApp({
            render: () =>
                h(MultiSelect, {
                    modelValue: [],
                    options: [
                        { value: "a", label: "Opsi A" },
                        { value: "a", label: "Opsi A Duplikat" },
                        { value: "b", label: "Opsi B" },
                    ],
                }),
        });
        app.mount(root);
        await nextTick();
        root.querySelector("button").click();
        await nextTick();
        expect(root.querySelectorAll('input[type="checkbox"]').length).toBe(2);

        // Uji FilterSelect menyaring value ganda & label duplikat emptyLabel
        const filterSrc = fs.readFileSync(
            path.resolve(process.cwd(), "resources/js/Components/UI/FilterSelect.vue"),
            "utf8",
        );
        expect(filterSrc).toContain("const seenValues = new Set()");
    });

    it("Semua form modul CMS menampilkan tanda * merah (<span class=\"text-red-500\">*</span>) pada field mandatory", () => {
        const checks = [
            ["resources/js/Pages/Cms/Isf/Banner/Form.vue", 'Nama / Judul Banner <span class="text-red-500">*</span>'],
            ["resources/js/Pages/Cms/Isf/DatabasePeraturan/Form.vue", 'Tautan Dokumen Resmi (PDF / peraturan.bpk.go.id) <span class="text-red-500">*</span>'],
            ["resources/js/Pages/Cms/Isf/DatabasePeraturan/Form.vue", 'Status Publikasi <span class="text-red-500">*</span>'],
            ["resources/js/Pages/Cms/Isf/PolicyBrief/Form.vue", 'Penulis Utama / Tim Peneliti <span class="text-red-500">*</span>'],
            ["resources/js/Pages/Cms/Isf/PolicyBrief/Form.vue", 'Slug URL / Identifikasi Dokumen <span class="text-red-500">*</span>'],
            ["resources/js/Pages/Cms/Isf/GlosariumHukum/Form.vue", 'Status Publikasi <span class="text-red-500">*</span>'],
            ["resources/js/Pages/Cms/Isf/IstilahHukum/Form.vue", 'Status Istilah <span class="text-red-500">*</span>'],
            ["resources/js/Pages/Cms/Isf/Iklan/Form.vue", 'Judul Iklan / Kampanye <span class="text-red-500">*</span>'],
            ["resources/js/Pages/Cms/Isf/MediaSorotan/Form.vue", 'Judul Media / Tayangan <span class="text-red-500">*</span>'],
            ["resources/js/Pages/Cms/Isf/KursiParlemen/Form.vue", 'Nama Partai / Fraksi <span class="text-red-500">*</span>'],
            ["resources/js/Pages/Cms/Isf/PublicQuote/Form.vue", 'Status Publikasi <span class="text-red-500">*</span>'],
            ["resources/js/Pages/Cms/Isf/ReaderPoll/Form.vue", 'Status Publikasi <span class="text-red-500">*</span>'],
            ["resources/js/Pages/Cms/Isf/TimelineKasus/Form.vue", 'Status Publikasi <span class="text-red-500">*</span>'],
            ["resources/js/Pages/Cms/Isf/Footer/Index.vue", 'Nomor WhatsApp <span class="text-red-500">*</span>'],
            ["resources/js/Pages/Cms/Roles/Create.vue", '<span class="text-red-500">*</span>'],
            ["resources/js/Pages/Cms/Roles/Edit.vue", '<span class="text-red-500">*</span>'],
        ];

        for (const [relPath, expectedSnippet] of checks) {
            const content = fs.readFileSync(path.resolve(process.cwd(), relPath), "utf8");
            expect(content, `Missing red asterisk in ${relPath}: ${expectedSnippet}`).toContain(expectedSnippet);
        }
    });
});
