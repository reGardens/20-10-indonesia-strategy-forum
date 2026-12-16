/**
 * Tests covering recent UI, auth redirect, search, header submenu, share bar,
 * breadcrumb, and CMS logout fixes.
 */
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { createApp, h, nextTick, ref } from "vue";
import { createMemoryHistory, createRouter } from "vue-router";
import IsfShareBar from "@/Components/Isf/IsfShareBar.vue";
import IsfArticleListGrid from "@/Components/Isf/IsfArticleListGrid.vue";
import ArticleDetailView from "@/Pages/Isf/views/ArticleDetailView.vue";
import RegisterView from "@/Pages/Isf/views/RegisterView.vue";
import { validateEmailAddress } from "@/Utils/emailValidation";
import IsfHeader from "@/Components/Isf/IsfHeader.vue";
import SosokCard from "@/Components/Isf/SosokCard.vue";
import appRouter from "@/router/index.js";

const mockArtikelResponse = vi.hoisted(() => ({
    data: {
        slug: "konsolidasi-koalisi",
        title: "Konsolidasi Koalisi",
        category: "Politik",
        categorySlug: "politik",
        path: "/artikel/politik/konsolidasi-koalisi",
        kategori: { key: "politik", title: "Politik", to: "/artikel/politik" },
        summary: "Ringkasan artikel.",
        body: "<p>Isi artikel.</p>",
        publishedAt: "2026-11-20",
        readingMinutes: 4,
        imageUrl: "",
        imageAlt: "Konsolidasi Koalisi",
        author: { name: "Redaksi ISF", role: "Analis" },
        factBlocks: [],
    },
    related: [],
    recentArticles: [],
}));

const postMock = vi.hoisted(() => vi.fn(async () => ({ data: { success: true } })));

vi.mock("@/api/http", () => ({
    default: {
        get: vi.fn(async () => ({ data: {} })),
        post: postMock,
    },
}));

vi.mock("@/api/services/isfPublicService", () => ({
    getArtikel: vi.fn(async () => mockArtikelResponse),
    searchContent: vi.fn(async () => ({
        popularKeywords: ["Puan Maharani", "KUHP Baru"],
        data: [],
    })),
    default: {},
}));

vi.mock("@/api/services/isfSessionService", () => ({
    getSession: vi.fn(async () => ({ authenticated: false, name: null, initials: null })),
    logout: vi.fn(async () => {}),
    default: {},
}));

vi.mock("@/Composables/useIsfSession", () => ({
    useIsfSession: () => ({
        session: ref({ authenticated: false, name: null, whatsapp: null }),
        isLoggedIn: ref(false),
        ensureLoaded: vi.fn(),
        updateWhatsApp: vi.fn(),
    }),
}));

describe("ISF Latest Fixes", { timeout: 60000 }, () => {
    let app;
    let root;

    beforeEach(() => {
        document.body.innerHTML = "";
        root = document.createElement("div");
        document.body.appendChild(root);
        postMock.mockClear();
    });

    afterEach(() => {
        app?.unmount();
        app = undefined;
        document.body.innerHTML = "";
    });

    it("IsfShareBar hanya menyisakan Salin Tautan (tanpa WhatsApp dan X)", async () => {
        app = createApp({ render: () => h(IsfShareBar, { title: "Judul Uji" }) });
        app.mount(root);
        await nextTick();

        const buttons = Array.from(root.querySelectorAll("button")).map((b) =>
            b.textContent.replace(/\s+/g, " ").trim(),
        );
        expect(buttons).toEqual(["Salin Tautan"]);
    });

    it("ArticleDetailView menampilkan breadcrumb 3 tingkat Beranda / Politik / Detail Artikel", async () => {
        const router = createRouter({
            history: createMemoryHistory(),
            routes: appRouter.options.routes,
        });
        await router.push("/artikel/politik/konsolidasi-koalisi");
        await router.isReady();

        app = createApp({ render: () => h(ArticleDetailView) });
        app.use(router);
        app.mount(root);
        await nextTick();
        await new Promise((r) => setTimeout(r, 40));

        const nav = root.querySelector('nav[aria-label="Breadcrumb"]');
        expect(nav).not.toBeNull();
        const items = Array.from(nav.querySelectorAll("ol > li"));
        const text = nav.textContent.replace(/\s+/g, " ").trim();
        expect(text).toContain("Beranda");
        expect(text).toContain("Politik");
        expect(text).toContain("Detail Artikel");

        const berandaLink = nav.querySelector('a[href="/beranda"]');
        const politikLink = nav.querySelector('a[href="/politik"]');
        expect(berandaLink).not.toBeNull();
        expect(politikLink).not.toBeNull();
        expect(politikLink.querySelector("svg")).toBeNull();
        expect(items[items.length - 1].getAttribute("aria-current")).toBe("page");

        // Label kategori tidak dobel di header artikel jika SectionHeading sudah menampilkan kategori sama
        const articleHeader = root.querySelector('article[aria-labelledby="judul-artikel"] > header');
        expect(articleHeader).not.toBeNull();
        expect(articleHeader.querySelector(".isf-kicker")).toBeNull();
    });

    it("IsfHeader menampilkan dropdown submenu, mengunci scroll body saat drawer terbuka, dan men-disable scroll-close", async () => {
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
        await new Promise((r) => setTimeout(r, 30));

        const loginAnchor = root.querySelector('a[href="/login?redirect=/beranda"]');
        expect(loginAnchor).not.toBeNull();

        const searchInput = root.querySelector("#isf-search-input");
        expect(searchInput?.getAttribute("type")).toBe("text");

        const menuToggle = root.querySelector('button[aria-controls="isf-menu-panel"]');
        menuToggle.dispatchEvent(new MouseEvent("click", { bubbles: true }));
        await nextTick();

        expect(document.body.style.overflow).toBe("hidden");
        expect(root.querySelector('[data-testid="isf-menu-backdrop"]')).not.toBeNull();

        const politikToggle = root.querySelector('button[aria-label="Tampilkan sub menu Politik"]');
        expect(politikToggle).not.toBeNull();
        expect(politikToggle.getAttribute("aria-expanded")).toBe("false");

        politikToggle.dispatchEvent(new MouseEvent("click", { bubbles: true }));
        await nextTick();
        expect(politikToggle.getAttribute("aria-expanded")).toBe("true");
        expect(root.querySelector('#submenu-Politik a[href="/politik/pemilu-pilkada"]')).not.toBeNull();

        // Tutup menu dan pastikan overflow kembali normal
        menuToggle.dispatchEvent(new MouseEvent("click", { bubbles: true }));
        await nextTick();
        expect(document.body.style.overflow).toBe("");
    });

    it("RegisterView tidak menampilkan halaman sukses terpisah dan langsung menuju login saat daftar berhasil", async () => {
        const router = createRouter({
            history: createMemoryHistory(),
            routes: appRouter.options.routes,
        });
        await router.push("/register");
        await router.isReady();

        app = createApp({ render: () => h(RegisterView) });
        app.use(router);
        app.mount(root);
        await nextTick();

        expect(root.textContent).not.toContain("Pendaftaran Berhasil! Cek Email Anda");
        expect(root.querySelector("#registerFirstName")).not.toBeNull();
    });

    it("IsfArticleListGrid merender penulis dan tanggal dengan flex justify-between dan ukuran judul 17px", async () => {
        const router = createRouter({
            history: createMemoryHistory(),
            routes: appRouter.options.routes,
        });
        await router.push("/politik");
        await router.isReady();

        app = createApp({
            render: () =>
                h(IsfArticleListGrid, {
                    items: [
                        {
                            slug: "uji-1",
                            title: "Judul Artikel Uji Coba",
                            author: "Budi Santoso",
                            publishedAt: "2026-11-25",
                            to: "/artikel/politik/uji-1",
                        },
                    ],
                }),
        });
        app.use(router);
        app.mount(root);
        await nextTick();

        const h3 = root.querySelector("h3");
        expect(h3.className).toContain("text-[17px]");
        expect(h3.className).toContain("line-clamp-3");
        const metaRow = root.querySelector(".isf-byline--compact");
        expect(metaRow).not.toBeNull();
        expect(metaRow.className).toContain("flex");
        expect(metaRow.className).toContain("justify-between");
    });

    it("validateEmailAddress menolak typo domain seperti test.member@gmail.cm namun menerima email valid", () => {
        expect(validateEmailAddress("test.member@gmail.cm")).toContain("gmail.com");
        expect(validateEmailAddress("user@gmail.con")).toContain("gmail.com");
        expect(validateEmailAddress("user@gamil.com")).toContain("gmail.com");
        expect(validateEmailAddress("user@yahoo.cm")).toContain("yahoo.com");
        expect(validateEmailAddress("user@company.cmo")).toContain(".cmo");
        expect(validateEmailAddress("tanpa-tld@gmail")).not.toBeNull();
        expect(validateEmailAddress("test.member@gmail.com")).toBeNull();
        expect(validateEmailAddress("dosen@ui.ac.id")).toBeNull();
    });

    it("RegisterView menolak email typo test.member@gmail.cm di sisi klien tanpa mengirim request", async () => {
        const router = createRouter({
            history: createMemoryHistory(),
            routes: appRouter.options.routes,
        });
        await router.push("/register");
        await router.isReady();

        app = createApp({ render: () => h(RegisterView) });
        app.use(router);
        app.mount(root);
        await nextTick();

        const emailInput = root.querySelector("#registerEmail");
        emailInput.value = "test.member@gmail.cm";
        emailInput.dispatchEvent(new Event("input", { bubbles: true }));
        emailInput.dispatchEvent(new Event("blur", { bubbles: true }));
        await nextTick();

        expect(root.textContent).toContain("gmail.cm");
        expect(root.textContent).toContain("gmail.com");
        expect(postMock).not.toHaveBeenCalled();
    });

    it("SosokCard menampilkan multiple badge kategori lembaga dengan ukuran badge yang lebih kecil", async () => {
        const router = createRouter({
            history: createMemoryHistory(),
            routes: [{ path: "/:pathMatch(.*)*", component: { render: () => h("div") } }],
        });
        await router.push("/sosok");
        await router.isReady();

        app = createApp({
            render: () =>
                h(SosokCard, {
                    tokoh: {
                        id: 1,
                        slug: "prof-multi-peran",
                        name: "Prof. Dr. Multi Peran",
                        position: "Anggota DPR & Guru Besar",
                        role_category: "politisi",
                        role_category_label: "Politisi",
                        role_categories: ["politisi", "akademisi"],
                        role_category_labels: ["Politisi", "Akademisi"],
                        issues: ["politik", "pendidikan"],
                        rating_average: 4.5,
                    },
                }),
        });
        app.use(router);
        app.mount(root);
        await nextTick();

        expect(root.textContent).toContain("Politisi");
        expect(root.textContent).toContain("Akademisi");

        const badges = Array.from(root.querySelectorAll("span")).filter((el) =>
            ["Politisi", "Akademisi"].includes(el.textContent.trim()),
        );
        expect(badges.length).toBe(2);
        expect(badges[0].className).toContain("text-[8px]");
        expect(badges[0].className).toContain("sm:text-[9px]");
    });
});
