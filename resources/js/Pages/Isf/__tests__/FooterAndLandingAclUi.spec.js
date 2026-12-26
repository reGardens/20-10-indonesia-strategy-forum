import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { createApp, h, nextTick, reactive } from "vue";
import { createMemoryHistory, createRouter } from "vue-router";
import { VueQueryPlugin } from "@tanstack/vue-query";
import appRouter from "@/router/index.js";

const mockGetFooterCms = vi.hoisted(() => {
    if (typeof window !== "undefined" && typeof window.matchMedia !== "function") {
        window.matchMedia = () => ({
            matches: false,
            media: "",
            onchange: null,
            addListener: () => {},
            removeListener: () => {},
            addEventListener: () => {},
            removeEventListener: () => {},
            dispatchEvent: () => false,
        });
    }
    return vi.fn();
});
const mockUpdateFooterCms = vi.hoisted(() => vi.fn());
const mockGetBeranda = vi.hoisted(() => vi.fn());
const mockGetAds = vi.hoisted(() => vi.fn());
const mockAxiosGet = vi.hoisted(() => vi.fn());
const mockInertiaPost = vi.hoisted(() => vi.fn());

const inertiaPageState = reactive({
    url: "/cms/footer/tentang-isf",
    props: {
        auth: {
            user: {
                roles: ["super-admin"],
                features: ["pengaturan_halaman", "artikel", "banner"],
                feature_permissions: {
                    pengaturan_halaman: { create: true, edit: true, delete: true },
                },
            },
        },
        flash: {},
    },
});

vi.mock("@inertiajs/vue3", () => ({
    Head: { render: () => null },
    Link: {
        name: "Link",
        props: ["href"],
        render() {
            return h("a", { href: this.href }, this.$slots.default?.());
        },
    },
    router: {
        post: (...args) => mockInertiaPost(...args),
        put: vi.fn(),
    },
    usePage: () => inertiaPageState,
}));

vi.mock("axios", async (importOriginal) => {
    const actual = await importOriginal();
    const mockCreate = (...args) => actual.default.create(...args);
    return {
        ...actual,
        default: {
            ...actual.default,
            create: mockCreate,
            get: (...args) => mockAxiosGet(...args),
        },
    };
});

vi.mock("@/api/services/isfCmsService", () => ({
    footerService: {
        get: (...args) => mockGetFooterCms(...args),
        update: (...args) => mockUpdateFooterCms(...args),
    },
    errorMessage: (_err, fallback) => fallback || "Error",
}));

vi.mock("@/api/services/isfPublicService", async (importOriginal) => {
    const actual = await importOriginal();
    return {
        ...actual,
        getBeranda: (...args) => mockGetBeranda(...args),
        getAds: (...args) => mockGetAds(...args),
        trackAdClick: vi.fn(),
        trackAdImpression: vi.fn(),
    };
});

vi.mock("@/Composables/useAlert", () => ({
    alertSuccess: vi.fn(),
    alertError: vi.fn(),
    confirmAction: vi.fn(),
}));

vi.mock("@/Composables/useI18n", () => ({
    useI18n: () => ({
        t: (k) => k,
        locale: { value: "id" },
    }),
}));

vi.mock("@/Components/UI", async (importOriginal) => {
    const actual = await importOriginal();
    return {
        ...actual,
        RichTextEditor: {
            props: ["modelValue", "placeholder"],
            emits: ["update:modelValue"],
            render() {
                return h("textarea", {
                    "data-testid": "mock-rich-editor",
                    value: this.modelValue,
                });
            },
        },
    };
});

import Sidebar from "@/Components/Cms/Sidebar.vue";
import FooterCmsIndex from "@/Pages/Cms/Isf/Footer/Index.vue";
import AclIndex from "@/Pages/Cms/Acl/Index.vue";
import LegalPageView from "@/Pages/Isf/views/LegalPageView.vue";
import BerandaView from "@/Pages/Isf/views/BerandaView.vue";

let app;
let root;

async function mountSimple(Component, props = {}) {
    root = document.createElement("div");
    document.body.appendChild(root);
    app = createApp({
        render: () => h(Component, props),
    });
    app.mount(root);
    for (let i = 0; i < 4; i++) {
        await nextTick();
        await new Promise((r) => setTimeout(r, 10));
    }
    return root;
}

async function mountWithRouter(Component, initialPath) {
    const router = createRouter({
        history: createMemoryHistory(),
        routes: appRouter.options.routes,
    });
    await router.push(initialPath);
    await router.isReady();

    root = document.createElement("div");
    document.body.appendChild(root);
    app = createApp({
        render: () => h(Component),
    });
    app.use(router);
    app.use(VueQueryPlugin);
    app.mount(root);
    for (let i = 0; i < 5; i++) {
        await nextTick();
        await new Promise((r) => setTimeout(r, 15));
    }
    return { root, router };
}

beforeEach(() => {
    document.body.innerHTML = "";
    vi.clearAllMocks();
    inertiaPageState.url = "/cms/footer/tentang-isf";
    inertiaPageState.props.auth.user.roles = ["super-admin"];
    inertiaPageState.props.auth.user.features = ["pengaturan_halaman", "artikel", "banner"];
    mockGetAds.mockResolvedValue(null);
});

afterEach(() => {
    app?.unmount();
    app = undefined;
    document.body.innerHTML = "";
});

describe("Footer CMS Submenu, Halaman Footer Publik, dan ACL Konten Landing Page", () => {
    it("Sidebar menampilkan grup Footer dengan 9 submenu (Tentang ISF, Dewan Pakar, Event, Policy Brief, legal, Contact Us)", async () => {
        const el = await mountSimple(Sidebar);
        const html = el.innerHTML;

        expect(html).toContain("/cms/footer/tentang-isf");
        expect(html).toContain("/cms/footer/dewan-pakar");
        expect(html).toContain("/cms/footer/event");
        expect(html).toContain("/cms/footer/policy-brief");
        expect(html).toContain("/cms/footer/syarat-ketentuan");
        expect(html).toContain("/cms/footer/privacy-policy");
        expect(html).toContain("/cms/footer/pedoman-media-siber");
        expect(html).toContain("/cms/footer/cookie-policy");
        expect(html).toContain("/cms/footer/contact-us");
        expect(html).toContain("/cms/footer/hak-cipta");
    });

    it("CMS Footer tidak memakai tab, tidak menampilkan tombol Reset Default, dan tidak menampilkan CTA Buka Halaman Publik", async () => {
        mockGetFooterCms.mockResolvedValue({
            tentang_isf: "<p>Tentang ISF custom</p>",
            dewan_pakar: "<p>Dewan Pakar custom</p>",
            event: "<p>Event custom</p>",
            policy_brief: "<p>Policy Brief custom</p>",
            terms_conditions: "<p>Syarat custom</p>",
            privacy_policy: "<p>Privacy custom</p>",
            pedoman_media_siber: "<p>Pedoman custom</p>",
            cookie_policy: "<p>Cookie custom</p>",
        });

        const el = await mountSimple(FooterCmsIndex, { section: "dewan-pakar" });
        expect(el.textContent).toContain("Kelola Footer — Dewan Pakar");
        expect(el.textContent).not.toContain("Reset Default");
        expect(el.textContent).not.toContain("Buka Halaman Publik");
        expect(el.querySelector('[role="tablist"]')).toBeNull();
        expect(el.querySelector('[data-testid="mock-rich-editor"]')?.value).toContain("Dewan Pakar custom");
    });

    it("Halaman Tentang ISF, Dewan Pakar, Event, Policy Brief, Pedoman Media Siber, dan Cookie Policy memakai layout rubrik seragam tanpa Edisi Tahun, Kembali ke Beranda, dan copyright di konten", async () => {
        mockAxiosGet.mockResolvedValue({
            data: {
                data: {
                    tentang_isf: "<p>Konten dinamis Tentang ISF</p>",
                    dewan_pakar: "<p>Konten dinamis Dewan Pakar</p>",
                    event: "<p>Konten dinamis Event</p>",
                    policy_brief: "<p>Konten dinamis Policy Brief</p>",
                    pedoman_media_siber: "<p>Konten dinamis Media Siber</p>",
                    cookie_policy: "<p>Konten dinamis Cookie</p>",
                },
            },
        });

        for (const [path, heading, expectedBody] of [
            ["/tentang-isf", "TENTANG ISF", "Konten dinamis Tentang ISF"],
            ["/dewan-pakar", "DEWAN PAKAR", "Konten dinamis Dewan Pakar"],
            ["/event", "EVENT ISF", "Konten dinamis Event"],
            ["/policy-brief", "POLICY BRIEF", "Konten dinamis Policy Brief"],
            ["/pedoman-media-siber", "PEDOMAN PEMBERITAAN MEDIA SIBER", "Konten dinamis Media Siber"],
            ["/cookie-policy", "KEBIJAKAN COOKIE", "Konten dinamis Cookie"],
            ["/kebijakan-cookie", "KEBIJAKAN COOKIE", "Konten dinamis Cookie"],
            ["/kebijakan-privasi", "KEBIJAKAN PRIVASI", ""],
        ]) {
            const { root: el } = await mountWithRouter(LegalPageView, path);
            expect(el.querySelector("header")?.className).toContain("bg-isf-navy");
            expect(el.querySelector("h1")?.className).toContain("isf-rubrik-hero-title");
            expect(el.querySelector("h1")?.textContent?.trim()).toBe(heading);
            expect(el.textContent).toContain(expectedBody);
            expect(el.textContent).not.toContain("Edisi Tahun");
            expect(el.textContent).not.toContain("Kembali ke Beranda");
            expect(el.textContent).not.toContain("© ");
            app?.unmount();
            app = undefined;
            document.body.innerHTML = "";
        }
    });

    it("Halaman ACL menampilkan accordion Daftar Content Landing Page tanpa kata Rubrik dengan label/route dinamis dan memicu toggle", async () => {
        const el = await mountSimple(AclIndex, {
            landingContents: [
                { key: "running_text", group: "Beranda", group_route: "/beranda", label: "Running Text (Sorotan)", route: "/beranda", desc: "Marquee", visible: true },
                { key: "kebijakan_policy_brief", group: "Kebijakan Publik", group_route: "/kebijakan-publik", label: "Policy Brief & Rekomendasi Kebijakan", route: "/kebijakan-publik/policy-brief", desc: "Policy Brief", visible: false },
                { key: "hukum_timeline_kasus", group: "Hukum", group_route: "/hukum", label: "Linimasa / Timeline Kasus Hukum Besar", route: "/hukum", desc: "Linimasa", visible: true },
            ],
            roles: [
                { id: 2, name: "admin", users_count: 1, active_features: ["artikel"], is_modified_from_default: false },
            ],
            users: [],
        });

        const html = el.innerHTML;
        const landingPos = html.indexOf("Daftar Content Landing Page");
        const rolePos = html.indexOf("Daftar Role yang Dapat Dikelola");
        expect(landingPos).toBeGreaterThan(-1);
        expect(rolePos).toBeGreaterThan(landingPos);
        expect(el.textContent).toContain("2 / 3 Tampil");

        const card = el.querySelector('[data-testid="acl-landing-content-card"]');
        expect(card.textContent.toLowerCase()).not.toContain("rubrik");

        const trigger = el.querySelector('[data-testid="acl-landing-content-accordion-trigger"]');
        const body = el.querySelector('[data-testid="acl-landing-content-accordion-body"]');
        expect(trigger).not.toBeNull();
        expect(trigger.getAttribute("aria-expanded")).toBe("false");
        expect(body.style.display).toBe("none");

        trigger.click();
        await nextTick();
        expect(trigger.getAttribute("aria-expanded")).toBe("true");
        expect(body.style.display).not.toBe("none");
        expect(body.textContent).toContain("Kebijakan Publik");
        expect(body.textContent).toContain("/kebijakan-publik");

        const groupTrigger = el.querySelector('[data-testid="acl-landing-group-trigger-Kebijakan Publik"]');
        const groupBody = el.querySelector('[data-testid="acl-landing-group-body-Kebijakan Publik"]');
        expect(groupTrigger).not.toBeNull();
        expect(groupTrigger.getAttribute("aria-expanded")).toBe("false");
        expect(groupBody.style.display).toBe("none");

        groupTrigger.click();
        await nextTick();
        expect(groupTrigger.getAttribute("aria-expanded")).toBe("true");
        expect(groupBody.style.display).not.toBe("none");
        expect(groupBody.textContent).toContain("Policy Brief & Rekomendasi Kebijakan");
        expect(groupBody.textContent).toContain("/kebijakan-publik/policy-brief");

        const switchBtn = el.querySelector('[data-testid="landing-content-switch-kebijakan_policy_brief"]');
        expect(switchBtn).not.toBeNull();
        switchBtn.click();
        expect(mockInertiaPost).toHaveBeenCalledWith(
            "/cms/acl/landing-content/toggle",
            { key: "kebijakan_policy_brief" },
            expect.objectContaining({ preserveScroll: true }),
        );
    });

    it("BerandaView menyembunyikan section saat contentVisibility di-set false dari ACL", async () => {
        mockGetBeranda.mockResolvedValue({
            topBars: [{ badge: "Sorotan", announcement: "Marquee Uji" }],
            banners: [{ id: "1", title: "Banner Uji", to: "/beranda" }],
            hotNews: [{ id: "1", title: "Hot News Uji", to: "/beranda" }],
            hero: { id: 1, title: "Top News Utama", summary: "Ringkasan", category: "Politik", to: "/artikel/politik/top" },
            topNews: [{ id: 1, title: "Top News Utama" }],
            charts: [{ id: 1, title: "Insight Uji", data: [{ label: "A", value: 50 }] }],
            topRank: [{ id: 1, rank: 1, title: "Rank 1", to: "/beranda" }],
            mediaSorotan: [{ id: 1, title: "Video Sorotan 1", category: "YouTube", is_popular: true }],
            infografik: [{ id: 1, title: "Infografik Uji", to: "/infografik/uji", category: "Hukum" }],
            sections: {
                politik: { title: "Politik", cards: [{ id: 1, title: "Politik Uji", to: "/artikel/politik/1" }] },
                hukum: { title: "Hukum", cards: [{ id: 2, title: "Hukum Uji", to: "/artikel/hukum/2" }] },
                kebijakan: { title: "Kebijakan", cards: [{ id: 3, title: "Kebijakan Uji", to: "/artikel/kebijakan/3" }] },
            },
            pekanIni: { items: [{ title: "Pekan Ini Uji", summary: "Ringkas", to: "/artikel/politik/pekan" }] },
            contentVisibility: {
                running_text: false,
                banner: true,
                hot_news: false,
                isf_insight: true,
                top_rank: true,
                iklan: false,
                top_news: true,
                media_sorotan: true,
                infografik: false,
                politik: false,
                hukum: true,
                kebijakan: true,
                video: true,
                pekan_ini: false,
            },
        });

        const { root: el } = await mountWithRouter(BerandaView, "/beranda");
        expect(el.querySelector('[data-testid="sorotan-line"]')).toBeNull();
        expect(el.textContent).not.toContain("Infografik Terbaru");
        expect(el.querySelector('[aria-labelledby="section-politik"]')).toBeNull();
        expect(el.querySelector('[aria-labelledby="section-hukum"]')).not.toBeNull();
        expect(el.querySelector('[aria-labelledby="pekan-ini"]')).toBeNull();
        expect(el.textContent).toContain("Top News Utama");
    });

    it("CMS Footer memisahkan submenu Hak Cipta (Copyright) dan Contact Us dengan input teks Hak Cipta", async () => {
        mockGetFooterCms.mockResolvedValue({
            contact_phone: "6281234567890",
            whatsapp_label: "Contact Us",
            whatsapp_message: "Halo",
            copyright: "© 2027 Indonesia Strategy Forum. Hak cipta dilindungi.",
        });

        const contactEl = await mountSimple(FooterCmsIndex, { section: "contact-us" });
        expect(contactEl.querySelector("#footer_copyright")).toBeNull();
        app?.unmount();
        app = undefined;

        const cmsEl = await mountSimple(FooterCmsIndex, { section: "hak-cipta" });
        expect(cmsEl.textContent).toContain("Kelola Footer — Hak Cipta (Copyright)");
        const copyInput = cmsEl.querySelector("#footer_copyright");
        expect(copyInput).not.toBeNull();
        expect(copyInput.value).toContain("© 2027 Indonesia Strategy Forum");
    });
});
