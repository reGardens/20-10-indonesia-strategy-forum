import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { createApp, nextTick } from "vue";
import { createMemoryHistory, createRouter } from "vue-router";
import IsfHeader from "@/Components/Isf/IsfHeader.vue";
import IsfFullLayerSections from "@/Components/Isf/IsfFullLayerSections.vue";
import SurveiCard from "@/Components/Isf/SurveiCard.vue";
import UserFormFields from "@/Pages/Cms/Users/UserFormFields.vue";

vi.mock("@/api/services/isfPublicService", () => ({
    getNavigation: () => Promise.resolve([]),
}));

vi.mock("@/Composables/useIsfSession", async () => {
    const { ref } = await import("vue");
    return {
        useIsfSession: () => ({
            user: ref(null),
            isLoggedIn: ref(false),
            loaded: ref(true),
            loadSession: () => Promise.resolve(),
            ensureLoaded: () => Promise.resolve(),
            logout: () => Promise.resolve(),
        }),
    };
});

let app;
let root;

beforeEach(() => {
    root = document.createElement("div");
    document.body.appendChild(root);
});

afterEach(() => {
    if (app) app.unmount();
    if (root && root.parentNode) root.parentNode.removeChild(root);
    app = null;
    root = null;
});

async function createTestRouter() {
    const router = createRouter({
        history: createMemoryHistory(),
        routes: [
            { path: "/beranda", component: { template: "<div />" } },
            { path: "/survei/:slug*", component: { template: "<div />" } },
            { path: "/artikel/:slug*", component: { template: "<div />" } },
            { path: "/:pathMatch(.*)*", component: { template: "<div />" } },
        ],
    });
    await router.push("/beranda");
    await router.isReady();
    return router;
}

describe("Checkpoint 13/12/2026 UI requirements", () => {
    it("renders Beranda header with responsive 5rem wordmark, separated left ISF logo, and 3-line stacked name on mobile", async () => {
        const router = await createTestRouter();
        app = createApp(IsfHeader);
        app.use(router);
        app.mount(root);
        await nextTick();

        const html = root.innerHTML;
        expect(html).toContain("/images/isf/ISF-Logo-Header.png");
        expect(html).toContain("font-black");
        expect(html).toContain("5rem");
        expect(html).toContain("self-stretch");
        const navList = root.querySelector('nav[aria-label="Navigasi utama"] ul');
        expect(navList?.classList.contains("mx-auto")).toBe(true);
        const wordmarkText = root.querySelector(".isf-wordmark")?.textContent?.replace(/\s+/g, " ").trim();
        expect(wordmarkText).toBe("Indonesia Strategy Forum");
        const stackedLines = Array.from(root.querySelectorAll(".isf-wordmark span.flex-col > span")).map((el) =>
            el.textContent?.trim(),
        );
        expect(stackedLines).toEqual(["Indonesia", "Strategy", "Forum"]);
    });

    it("renders dynamic CMS category titles on Beranda sections", async () => {
        const router = await createTestRouter();
        app = createApp(IsfFullLayerSections, {
            sections: {
                politik: { title: "Politik Kustom", items: [] },
                hukum: { title: "Hukum Kustom", items: [] },
                kebijakan: { title: "Kebijakan Kustom", items: [] },
            },
        });
        app.use(router);
        app.mount(root);
        await nextTick();

        const text = root.textContent || "";
        expect(text).toContain("Politik Kustom");
        expect(text).toContain("Hukum Kustom");
        expect(text).toContain("Kebijakan Kustom");
    });

    it("renders SurveiCard in list layout with 1:1 square thumbnail", async () => {
        const router = await createTestRouter();
        app = createApp(SurveiCard, {
            survey: {
                id: 1,
                slug: "survei-test",
                title: "Survei Kepercayaan Publik",
                summary: "Ringkasan survei singkat.",
                topic: "politik",
                estimated_minutes: 5,
                is_member_active: true,
                member_status: "belum_diisi",
            },
        });
        app.use(router);
        app.mount(root);
        await nextTick();

        expect(root.innerHTML).toContain("aspect-square");
        expect(root.textContent).toContain("Survei Kepercayaan Publik");
    });

    it("renders UserFormFields without name field, without super-admin role, with Pilih Peran default, and with autocomplete disabled", async () => {
        const form = {
            first_name: "",
            last_name: "",
            whatsapp: "",
            email: "",
            password: "",
            password_confirmation: "",
            role: "",
            errors: {},
        };

        app = createApp(UserFormFields, {
            form,
            roles: [
                { id: 1, name: "super-admin" },
                { id: 2, name: "admin" },
                { id: 3, name: "member" },
            ],
            isEdit: false,
        });
        app.mount(root);
        await nextTick();

        expect(root.querySelector('input[name="name"]')).toBeNull();
        expect(root.querySelector('input[id="user-first-name"]')).not.toBeNull();
        expect(root.querySelector('input[id="user-last-name"]')).not.toBeNull();
        expect(root.querySelector('input[id="user-email"]')?.getAttribute("autocomplete")).toBe("off");
        expect(root.querySelector('input[id="user-password"]')?.getAttribute("autocomplete")).toBe("new-password");
        expect(root.textContent).toContain("Pilih Peran");
        expect(root.textContent).not.toContain("super-admin");
    });
});
