import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { createApp, h, nextTick } from "vue";
import KategoriIndex from "../Index.vue";
import KategoriForm from "../Form.vue";

const kategoriCreateMock = vi.hoisted(() => vi.fn(async (payload) => ({ data: payload })));
const kategoriUpdateMock = vi.hoisted(() => vi.fn(async (_id, payload) => ({ data: payload })));
const kategoriGetMock = vi.hoisted(() =>
    vi.fn(async (id) => {
        if (Number(id) === 11) {
            return {
                id: 11,
                parent_id: 1,
                name: "Sorotan",
                slug: "sorotan",
                description: "Sorotan politik",
                order: 1,
                status: "terbit",
            };
        }
        return {
            id: 1,
            parent_id: null,
            name: "Politik",
            slug: "politik",
            description: "Dinamika politik nasional",
            order: 1,
            status: "terbit",
        };
    }),
);
const kategoriListMock = vi.hoisted(() =>
    vi.fn(async () => ({
        data: [
            {
                id: 1,
                parent_id: null,
                name: "Politik",
                slug: "politik",
                description: "Dinamika politik nasional",
                status: "terbit",
            },
            {
                id: 11,
                parent_id: 1,
                name: "Sorotan",
                slug: "sorotan",
                description: "Sorotan politik",
                status: "terbit",
            },
            {
                id: 2,
                parent_id: null,
                name: "Hukum",
                slug: "hukum",
                description: "Kajian hukum",
                status: "terbit",
            },
        ],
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
        props: { auth: { user: { name: "Admin", roles: ["admin"], permissions: ["*"] } } },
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
    alertSuccess: vi.fn(),
    alertError: vi.fn(),
}));

vi.mock("@/api/services/isfCmsService", () => ({
    errorMessage: (e, fallback = "Gagal") => e?.message || fallback,
    cmsResources: {
        kategori: {
            list: kategoriListMock,
            get: kategoriGetMock,
            create: kategoriCreateMock,
            update: kategoriUpdateMock,
            remove: vi.fn(async () => ({})),
        },
    },
}));

describe("CMS Kategori UI: 2 Button Create + Tanpa Status", () => {
    let root;
    let app;

    beforeEach(() => {
        root = document.createElement("div");
        document.body.appendChild(root);
        kategoriCreateMock.mockClear();
        kategoriUpdateMock.mockClear();
        kategoriGetMock.mockClear();
        kategoriListMock.mockClear();
        window.history.replaceState({}, "", "/cms/kategori");
    });

    afterEach(() => {
        app?.unmount();
        app = undefined;
        root.remove();
    });

    it("Index menampilkan Tambah Kategori di header, Tambah Sub-Kategori di dropdown, dan tanpa kolom/filter Status", async () => {
        app = createApp({ render: () => h(KategoriIndex) });
        app.mount(root);
        await nextTick();
        await new Promise((r) => setTimeout(r, 20));
        await nextTick();

        expect(root.querySelector("#filter-status-kategori")).toBeNull();
        expect(root.textContent).not.toContain("Semua Status");

        const headerHeaders = Array.from(root.querySelectorAll("thead th")).map((th) =>
            th.textContent.trim(),
        );
        expect(headerHeaders).not.toContain("Status");

        const topCreateLink = root.querySelector('a[href="/cms/kategori/create"]');
        expect(topCreateLink).toBeTruthy();
        expect(topCreateLink.textContent).toContain("Tambah Kategori");

        const toggleBtn = Array.from(root.querySelectorAll("button")).find((b) =>
            b.textContent.includes("1 Sub-Kategori"),
        );
        expect(toggleBtn).toBeTruthy();
        toggleBtn.click();
        await nextTick();

        const subCreateLink = root.querySelector('a[href="/cms/kategori/create?parent_id=1"]');
        expect(subCreateLink).toBeTruthy();
        expect(subCreateLink.textContent).toContain("Tambah Sub-Kategori");

        // Expand kategori tanpa sub-kategori ("Hukum"), pastikan hanya ada 1 button Tambah Sub-Kategori (tidak double di tengah)
        const emptyToggleBtn = Array.from(root.querySelectorAll("button")).find((b) =>
            b.textContent.includes("0 Sub-Kategori"),
        );
        expect(emptyToggleBtn).toBeTruthy();
        emptyToggleBtn.click();
        await nextTick();

        const emptySubCreateLinks = root.querySelectorAll('a[href="/cms/kategori/create?parent_id=2"]');
        expect(emptySubCreateLinks).toHaveLength(1);
        expect(root.textContent).toContain("belum memiliki sub-kategori.");
    });

    it("Form create sub-kategori via ?parent_id=1 tidak menampilkan input Status atau select parent_id, dan menyimpan status terbit", async () => {
        window.history.replaceState({}, "", "/cms/kategori/create?parent_id=1");
        app = createApp({ render: () => h(KategoriForm) });
        app.mount(root);
        await nextTick();
        await new Promise((r) => setTimeout(r, 20));
        await nextTick();

        expect(root.textContent).toContain("Tambah Sub-Kategori Baru");
        expect(root.textContent).toContain("Politik");
        expect(root.querySelector("#status-kategori")).toBeNull();
        expect(root.querySelector("#parent_id")).toBeNull();
        expect(root.textContent).not.toContain("Status Publikasi");

        const nameInput = root.querySelector("#name");
        nameInput.value = "Ekonomi Politik";
        nameInput.dispatchEvent(new Event("input"));
        await nextTick();

        const formEl = root.querySelector("form");
        formEl.dispatchEvent(new Event("submit", { cancelable: true }));
        await nextTick();
        await new Promise((r) => setTimeout(r, 20));

        expect(kategoriCreateMock).toHaveBeenCalledTimes(1);
        expect(kategoriCreateMock.mock.calls[0][0]).toMatchObject({
            parent_id: 1,
            name: "Ekonomi Politik",
            status: "terbit",
        });
    });

    it("Form edit kategori mengubah slug otomatis saat nama diubah", async () => {
        window.history.replaceState({}, "", "/cms/kategori/1/edit");
        app = createApp({ render: () => h(KategoriForm, { id: 1 }) });
        app.mount(root);
        await nextTick();
        await new Promise((r) => setTimeout(r, 20));
        await nextTick();

        const nameInput = root.querySelector("#name");
        nameInput.value = "Politik Nasional";
        nameInput.dispatchEvent(new Event("input"));
        await nextTick();

        expect(root.querySelector("#slug").value).toBe("politik-nasional");

        const formEl = root.querySelector("form");
        formEl.dispatchEvent(new Event("submit", { cancelable: true }));
        await nextTick();
        await new Promise((r) => setTimeout(r, 20));

        expect(kategoriUpdateMock).toHaveBeenCalledTimes(1);
        expect(kategoriUpdateMock.mock.calls[0][0]).toBe(1);
        expect(kategoriUpdateMock.mock.calls[0][1]).toMatchObject({
            name: "Politik Nasional",
            slug: "politik-nasional",
            status: "terbit",
        });
    });

    it("Form edit sub-kategori men-disable input slug dan mengubah slug otomatis saat nama diubah", async () => {
        window.history.replaceState({}, "", "/cms/kategori/11/edit");
        app = createApp({ render: () => h(KategoriForm, { id: 11 }) });
        app.mount(root);
        await nextTick();
        await new Promise((r) => setTimeout(r, 20));
        await nextTick();

        const slugInput = root.querySelector("#slug");
        expect(slugInput.disabled).toBe(true);

        const nameInput = root.querySelector("#name");
        nameInput.value = "Sorotan Utama";
        nameInput.dispatchEvent(new Event("input"));
        await nextTick();

        expect(slugInput.value).toBe("sorotan-utama");

        const formEl = root.querySelector("form");
        formEl.dispatchEvent(new Event("submit", { cancelable: true }));
        await nextTick();
        await new Promise((r) => setTimeout(r, 20));

        expect(kategoriUpdateMock).toHaveBeenCalledTimes(1);
        expect(kategoriUpdateMock.mock.calls[0][0]).toBe(11);
        expect(kategoriUpdateMock.mock.calls[0][1]).toMatchObject({
            parent_id: 1,
            name: "Sorotan Utama",
            slug: "sorotan-utama",
            status: "terbit",
        });
    });
});
