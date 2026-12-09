import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { createApp, h, nextTick } from "vue";
import TokohForm from "../Form.vue";
import TokohIndex from "../Index.vue";

const tokohCreateMock = vi.hoisted(() => vi.fn(async (payload) => ({ data: payload })));
const tokohListMock = vi.hoisted(() =>
    vi.fn(async () => ({
        data: [
            {
                id: 1,
                slug: "tokoh-ganda",
                name: "Dr. Tokoh Ganda",
                position: "Anggota Komisi X & Dosen",
                role_category: "politisi",
                role_categories: ["politisi", "akademisi"],
                status: "terbit",
                is_featured: false,
                show_in_politik: true,
            },
        ],
        current_page: 1,
        last_page: 1,
        total: 1,
        per_page: 10,
        politik_count: 1,
        featured_id: null,
    })),
);

vi.mock("@inertiajs/vue3", () => ({
    Head: { name: "Head", render: () => null },
    Link: {
        name: "Link",
        props: ["href"],
        render() {
            return h("a", { href: this.href }, this.$slots.default?.());
        },
    },
    router: { visit: vi.fn() },
    usePage: () => ({ props: { auth: { user: { name: "Admin", permissions: ["*"] } } } }),
}));

vi.mock("@/Layouts/CmsLayout.vue", () => ({
    default: {
        name: "CmsLayout",
        render() {
            return h("div", this.$slots.default?.());
        },
    },
}));

vi.mock("@/Composables/useAlert", () => ({
    confirmDelete: vi.fn(async () => false),
    alertSuccess: vi.fn(),
    alertError: vi.fn(),
}));

vi.mock("@/api/services/isfCmsService", () => ({
    errorMessage: (e, fallback = "Gagal") => e?.message || fallback,
    cmsResources: {
        kategoriLembaga: {
            list: vi.fn(async () => ({
                data: [
                    { slug: "politisi", nama: "Politisi" },
                    { slug: "akademisi", nama: "Akademisi" },
                    { slug: "pengamat", nama: "Pengamat" },
                ],
            })),
        },
        tokoh: {
            list: tokohListMock,
            get: vi.fn(async () => ({})),
            create: tokohCreateMock,
            update: vi.fn(async () => ({})),
            remove: vi.fn(async () => ({})),
            setFeatured: vi.fn(async () => ({})),
            togglePolitik: vi.fn(async () => ({})),
        },
    },
}));

describe("CMS Tokoh Multi Kategori Lembaga", () => {
    let root;
    let app;

    beforeEach(() => {
        root = document.createElement("div");
        document.body.appendChild(root);
        tokohCreateMock.mockClear();
        tokohListMock.mockClear();
    });

    afterEach(() => {
        app?.unmount();
        app = undefined;
        root.remove();
    });

    it("Form create Tokoh menggunakan select multiple checkbox kategori lembaga dan bisa memilih lebih dari 1", async () => {
        app = createApp({ render: () => h(TokohForm) });
        app.mount(root);
        await nextTick();
        await new Promise((r) => setTimeout(r, 15));
        await nextTick();

        const triggerBtn = root.querySelector("#role-categories-select");
        expect(triggerBtn).toBeTruthy();
        triggerBtn.click();
        await nextTick();

        const checkboxes = Array.from(root.querySelectorAll('[role="listbox"] input[type="checkbox"]'));
        const politisiCb = checkboxes.find((cb) =>
            cb.parentElement?.textContent?.includes("Politisi"),
        );
        const akademisiCb = checkboxes.find((cb) =>
            cb.parentElement?.textContent?.includes("Akademisi"),
        );

        expect(politisiCb).toBeTruthy();
        expect(akademisiCb).toBeTruthy();
        expect(politisiCb.checked).toBe(true);
        expect(akademisiCb.checked).toBe(false);

        akademisiCb.click();
        await nextTick();
        expect(akademisiCb.checked).toBe(true);
    });

    it("Table Index Tokoh menampilkan beberapa badge kategori lembaga berukuran kecil", async () => {
        app = createApp({ render: () => h(TokohIndex) });
        app.mount(root);
        await nextTick();
        await new Promise((r) => setTimeout(r, 15));
        await nextTick();

        const spans = Array.from(root.querySelectorAll("td span"));
        const badgePolitisi = spans.find((s) => s.textContent.trim() === "Politisi");
        const badgeAkademisi = spans.find((s) => s.textContent.trim() === "Akademisi");

        expect(badgePolitisi).toBeTruthy();
        expect(badgeAkademisi).toBeTruthy();
        expect(badgePolitisi.className).toContain("text-[9px]");
        expect(badgeAkademisi.className).toContain("text-[9px]");
    });
});
