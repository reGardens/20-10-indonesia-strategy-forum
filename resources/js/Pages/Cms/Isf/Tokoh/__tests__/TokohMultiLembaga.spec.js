import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { createApp, h, nextTick } from "vue";
import TokohForm from "../Form.vue";
import TokohIndex from "../Index.vue";

const tokohCreateMock = vi.hoisted(() =>
    vi.fn(async (payload) => ({ data: payload })),
);
const tokohListMock = vi.hoisted(() =>
    vi.fn(async () => ({
        data: [
            {
                id: 1,
                slug: "tokoh-ganda",
                name: "Dr. Tokoh Ganda",
                position: "Ketua Komisi DPR & Mantan Menko PMK",
                role_category: "legislatif-politisi",
                role_categories: [
                    "legislatif-politisi",
                    "eksekutif-birokrat",
                    "akademisi-pakar",
                ],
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
    usePage: () => ({
        props: { auth: { user: { name: "Admin", permissions: ["*"] } } },
    }),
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
    confirmAction: vi.fn(async () => false),
    alertSuccess: vi.fn(),
    alertError: vi.fn(),
}));

vi.mock("@/api/services/isfCmsService", () => ({
    errorMessage: (e, fallback = "Gagal") => e?.message || fallback,
    cmsResources: {
        kategoriSosok: {
            list: vi.fn(async () => ({
                data: [
                    {
                        slug: "eksekutif-birokrat",
                        nama: "Eksekutif & Birokrat",
                    },
                    {
                        slug: "legislatif-politisi",
                        nama: "Legislatif & Politisi",
                    },
                    { slug: "akademisi-pakar", nama: "Akademisi & Pakar" },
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
            batch: vi.fn(async () => ({})),
        },
    },
}));

describe("CMS Tokoh Taksonomi Kategori Utama & Tambahan (MultiSelect)", () => {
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

    it("Form create Tokoh memakai 1 MultiSelect dengan label Primary Category & Secondary Tag sejajar checkbox dan batas maks. 2", async () => {
        app = createApp({ render: () => h(TokohForm) });
        app.mount(root);
        await nextTick();
        await new Promise((r) => setTimeout(r, 15));
        await nextTick();

        const triggerBtn = root.querySelector("#role-categories-select");
        expect(triggerBtn).toBeTruthy();
        triggerBtn.click();
        await nextTick();

        const labels = Array.from(
            root.querySelectorAll('[role="listbox"] label'),
        );
        const legislatifRow = labels.find((el) =>
            el.textContent.includes("Legislatif & Politisi"),
        );
        const eksekutifRow = labels.find((el) =>
            el.textContent.includes("Eksekutif & Birokrat"),
        );
        const akademisiRow = labels.find((el) =>
            el.textContent.includes("Akademisi & Pakar"),
        );

        expect(legislatifRow).toBeTruthy();
        expect(eksekutifRow).toBeTruthy();
        expect(akademisiRow).toBeTruthy();

        // Pilihan pertama default = Primary Category
        expect(
            legislatifRow.querySelector('input[type="checkbox"]').checked,
        ).toBe(true);
        expect(legislatifRow.textContent).toContain("Primary Category");

        // Centang pilihan kedua = Secondary Tag, pilihan ke-3 otomatis nonaktif (maks. 2)
        const eksekutifCb = eksekutifRow.querySelector(
            'input[type="checkbox"]',
        );
        eksekutifCb.checked = true;
        eksekutifCb.dispatchEvent(new Event("change"));
        await nextTick();

        expect(eksekutifRow.textContent).toContain("Secondary Tag");
        expect(
            akademisiRow.querySelector('input[type="checkbox"]').disabled,
        ).toBe(true);
    });

    it("Table Index Tokoh membatasi badge kategori sosok maksimal 2 label", async () => {
        app = createApp({ render: () => h(TokohIndex) });
        app.mount(root);
        await nextTick();
        await new Promise((r) => setTimeout(r, 15));
        await nextTick();

        const spans = Array.from(root.querySelectorAll("td span"));
        const badgePrimary = spans.find(
            (s) => s.textContent.trim() === "Legislatif & Politisi",
        );
        const badgeSecondary = spans.find(
            (s) => s.textContent.trim() === "Eksekutif & Birokrat",
        );
        const badgeThird = spans.find(
            (s) => s.textContent.trim() === "Akademisi & Pakar",
        );

        expect(badgePrimary).toBeTruthy();
        expect(badgeSecondary).toBeTruthy();
        expect(badgeThird).toBeUndefined();
        expect(badgePrimary.className).toContain("text-[9px]");
        expect(badgeSecondary.className).toContain("text-[9px]");

        const photoCell = root.querySelectorAll("td")[1];
        expect(photoCell?.querySelector(".rounded-md")).toBeTruthy();
        expect(photoCell?.querySelector(".rounded-full")).toBeNull();
    });
});
