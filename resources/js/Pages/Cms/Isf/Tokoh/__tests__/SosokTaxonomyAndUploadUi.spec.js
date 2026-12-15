import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { createApp, h, nextTick } from "vue";
import { createMemoryHistory, createRouter } from "vue-router";
import SosokCard from "@/Components/Isf/SosokCard.vue";
import SosokView from "@/Pages/Isf/views/SosokView.vue";
import ImageUploadTab from "@/Components/Cms/ImageUploadTab.vue";
import ImageUpload from "@/Components/UI/ImageUpload.vue";
import QrisIndex from "@/Pages/Cms/Isf/Qris/Index.vue";
import Sidebar from "@/Components/Cms/Sidebar.vue";

const swalFireMock = vi.hoisted(() => vi.fn(async () => ({ isConfirmed: true })));

vi.mock("sweetalert2", () => ({
    default: {
        mixin: () => ({ fire: vi.fn() }),
        fire: swalFireMock,
    },
}));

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
        url: "/cms/kategori-sosok",
        props: {
            auth: {
                user: {
                    name: "Super Admin",
                    roles: ["super-admin"],
                    features: ["tokoh", "kategori_sosok", "qris"],
                    feature_permissions: { qris: { create: true, edit: true, delete: true } },
                },
            },
        },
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

vi.mock("@/api/services/isfCmsService", () => ({
    errorMessage: (e, fallback = "Gagal") => e?.message || fallback,
    cmsResources: {
        qris: {
            list: vi.fn(async () => ({ data: [] })),
            remove: vi.fn(async () => ({})),
        },
    },
}));

vi.mock("@/api/services/isfPublicService", () => ({
    getSosok: vi.fn(async () => null),
}));

vi.mock("@/Composables/useIsfContent", () => ({
    useIsfContent: () => ({
        data: { value: null },
        status: { value: "ready" },
        load: vi.fn(),
    }),
}));

describe("Sosok Taxonomy, Popup Bold, QRIS & Image Upload UI", () => {
    let root;
    let app;

    beforeEach(() => {
        root = document.createElement("div");
        document.body.appendChild(root);
        swalFireMock.mockClear();
    });

    afterEach(() => {
        app?.unmount();
        app = undefined;
        root.remove();
    });

    it("SosokCard membatasi label kategori maksimal 2 (1 Kategori Utama + 1 Kategori Tambahan)", async () => {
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
                        slug: "tokoh-tiga-tag",
                        name: "Tokoh Peran Ganda",
                        position: "Anggota DPR RI & Mantan Menko PMK",
                        role_category: "legislatif-politisi",
                        role_category_label: "Legislatif & Politisi",
                        role_categories: ["legislatif-politisi", "eksekutif-birokrat", "akademisi-pakar"],
                        role_category_labels: ["Legislatif & Politisi", "Eksekutif & Birokrat", "Akademisi & Pakar"],
                        rating_average: 4.8,
                    },
                }),
        });
        app.use(router);
        app.mount(root);
        await nextTick();

        expect(root.textContent).toContain("Legislatif & Politisi");
        expect(root.textContent).toContain("Eksekutif & Birokrat");
        expect(root.textContent).not.toContain("Akademisi & Pakar");
    });

    it("SosokView menampilkan 8 tab filter utama sesuai urutan taksonomi", async () => {
        const router = createRouter({
            history: createMemoryHistory(),
            routes: [{ path: "/:pathMatch(.*)*", component: { render: () => h("div") } }],
        });
        await router.push("/sosok");
        await router.isReady();

        app = createApp(SosokView);
        app.use(router);
        app.mount(root);
        await nextTick();

        const tabButtons = Array.from(root.querySelectorAll('[role="tablist"] button')).map((btn) =>
            btn.textContent.trim(),
        );
        expect(tabButtons).toEqual([
            "Semua Tokoh",
            "Eksekutif & Birokrat",
            "Legislatif & Politisi",
            "Hukum & Yudikatif",
            "Akademisi & Pakar",
            "Ekonom & Pelaku Usaha",
            "Aktivis & Masyarakat Sipil",
            "Tokoh Masyarakat & Agama",
        ]);
    });

    it("ImageUploadTab menampilkan preview di tengah, utuh (object-contain), tanpa background hitam, serta nama file & ukuran", async () => {
        app = createApp({
            render: () =>
                h(ImageUploadTab, {
                    modelValue: "/storage/uploads/2026/12/banner-uji-artikel.webp",
                    aspectClass: "aspect-[3/2]",
                }),
        });
        app.mount(root);
        await nextTick();

        const previewWrapper = root.querySelector(".w-fit.mx-auto");
        expect(previewWrapper).toBeTruthy();
        expect(previewWrapper.className).not.toContain("bg-neutral-950");

        const img = root.querySelector("img");
        expect(img).toBeTruthy();
        expect(img.className).toContain("object-contain");
        expect(img.className).not.toContain("object-cover");

        const meta = root.querySelector('[data-testid="image-file-meta"]');
        expect(meta).toBeTruthy();
        expect(meta.textContent).toContain("banner-uji-artikel.webp");
    });

    it("ImageUpload membatasi ukuran maksimal 3 MB dan menolak file > 3 MB", async () => {
        app = createApp(ImageUpload);
        app.mount(root);
        await nextTick();

        expect(root.textContent).toContain("maks. 3 MB");

        const input = root.querySelector('input[type="file"]');
        const bigFile = new File([new Uint8Array(3 * 1024 * 1024 + 1024)], "terlalu-besar.png", {
            type: "image/png",
        });
        Object.defineProperty(input, "files", { value: [bigFile], configurable: true });
        input.dispatchEvent(new Event("change"));
        await nextTick();

        expect(root.textContent).toContain("Ukuran file tidak boleh melebihi 3 MB.");
    });

    it("Qris Index hanya memiliki 1 tombol Tambah QRIS (tidak ada tombol duplikat di tengah)", async () => {
        app = createApp(QrisIndex);
        app.mount(root);
        await nextTick();
        await new Promise((r) => setTimeout(r, 15));
        await nextTick();

        const addLinks = Array.from(root.querySelectorAll('a[href="/cms/qris/create"]'));
        expect(addLinks.length).toBe(1);
    });

    it("Sidebar menampilkan Kategori Sosok dan popup warning taxonomy menebalkan teks dalam kurung", async () => {
        app = createApp(Sidebar);
        app.mount(root);
        await nextTick();

        expect(root.textContent).toContain("Kategori Sosok");
        expect(root.textContent).not.toContain("Kategori Lembaga");

        const { confirmTaxonomyEdit, alertTaxonomyDeleteBlocked, confirmTaxonomyToggleDeactivate } = await import("@/Composables/useAlert");
        await confirmTaxonomyEdit({
            entityLabel: "Kategori Sosok",
            name: "Eksekutif & Birokrat",
            usage: { tokoh: 1, total: 1 },
        });
        await alertTaxonomyDeleteBlocked({
            entityLabel: "Kategori Sosok",
            name: "Eksekutif & Birokrat",
            usage: { tokoh: 2, total: 2 },
        });
        await confirmTaxonomyToggleDeactivate({
            entityLabel: "Sub-Kategori",
            name: "Sorotan",
            usage: { articles: 3, total: 3 },
        });

        expect(swalFireMock).toHaveBeenCalledTimes(3);
        expect(swalFireMock.mock.calls[0][0].html).toContain("<strong>(1 Profil Sosok)</strong>");
        expect(swalFireMock.mock.calls[1][0].html).toContain("<strong>(2 Profil Sosok)</strong>");
        expect(swalFireMock.mock.calls[2][0].html).toContain("<strong>(3 Artikel)</strong>");
    });
});
