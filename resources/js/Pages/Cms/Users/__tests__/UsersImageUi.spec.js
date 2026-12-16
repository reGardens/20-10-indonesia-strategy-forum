import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { createApp, h, nextTick, reactive } from "vue";
import UsersIndex from "@/Pages/Cms/Users/Index.vue";
import UsersCreate from "@/Pages/Cms/Users/Create.vue";
import UsersEdit from "@/Pages/Cms/Users/Edit.vue";

vi.hoisted(() => {
    if (typeof window !== "undefined" && !window.matchMedia) {
        window.matchMedia = vi.fn().mockImplementation((query) => ({
            matches: false,
            media: query,
            onchange: null,
            addListener: vi.fn(),
            removeListener: vi.fn(),
            addEventListener: vi.fn(),
            removeEventListener: vi.fn(),
            dispatchEvent: vi.fn(),
        }));
    }
});

vi.mock("@inertiajs/vue3", () => ({
    Head: { render: () => null },
    Link: { template: "<a><slot /></a>" },
    router: { get: vi.fn(), delete: vi.fn(), reload: vi.fn() },
    usePage: () => ({ props: { auth: { user: { id: 1, whatsapp_verification: false } } } }),
    useForm: (initial) => reactive({
        ...initial,
        errors: {},
        processing: false,
        post: vi.fn(),
        put: vi.fn(),
    }),
}));

vi.mock("@/Composables/useI18n", () => ({
    useI18n: () => ({ t: (k) => k }),
}));

vi.mock("@/Composables/useAlert", () => ({
    confirmDelete: vi.fn(async () => false),
    confirmSave: vi.fn(async () => true),
    alertSuccess: vi.fn(),
    alertError: vi.fn(),
}));

describe("CMS Users Table Image & Upload Form", () => {
    let app;
    let root;

    beforeEach(() => {
        document.body.innerHTML = "";
        root = document.createElement("div");
        document.body.appendChild(root);
    });

    afterEach(() => {
        app?.unmount();
        app = undefined;
        document.body.innerHTML = "";
    });

    it("menampilkan kolom Foto dengan avatar user dan inisial fallback di tabel Users", async () => {
        app = createApp({
            render: () =>
                h(UsersIndex, {
                    users: {
                        current_page: 1,
                        per_page: 10,
                        total: 2,
                        last_page: 1,
                        data: [
                            {
                                id: 10,
                                name: "Sinta Dewi",
                                email: "sinta@example.test",
                                avatar_url: "/storage/uploads/sinta.webp",
                                roles: [{ id: 2, name: "admin" }],
                                whatsapp: "081234567890",
                                created_at: "2026-12-16T00:00:00Z",
                            },
                            {
                                id: 11,
                                name: "Budi Santoso",
                                email: "budi@example.test",
                                avatar_url: null,
                                roles: [{ id: 3, name: "member" }],
                                whatsapp: null,
                                created_at: "2026-12-16T00:00:00Z",
                            },
                        ],
                    },
                }),
        });
        app.config.globalProperties.$page = {
            props: { auth: { user: { id: 1, whatsapp_verification: false } } },
        };
        app.mount(root);
        await nextTick();

        const headers = Array.from(root.querySelectorAll("th")).map((th) => th.textContent.trim());
        expect(headers[1]).toBe("Foto");

        const img = root.querySelector('img[alt="Sinta Dewi"]');
        expect(img).not.toBeNull();
        expect(img.getAttribute("src")).toBe("/storage/uploads/sinta.webp");
        expect(root.textContent).toContain("BS");
    });

    it("menampilkan section upload foto profil (ImageUploadTab) di form Create User", async () => {
        app = createApp({
            render: () =>
                h(UsersCreate, {
                    roles: [
                        { id: 2, name: "admin" },
                        { id: 3, name: "member" },
                    ],
                }),
        });
        app.mount(root);
        await nextTick();

        expect(root.textContent).toContain("Foto Profil (Opsional)");
        expect(root.textContent).toContain("URL Gambar");
        expect(root.textContent).toContain("Pratinjau Tampilan");
    });

    it("menampilkan preview foto profil existing pada form Edit User", async () => {
        app = createApp({
            render: () =>
                h(UsersEdit, {
                    user: {
                        id: 10,
                        name: "Sinta Dewi",
                        first_name: "Sinta",
                        last_name: "Dewi",
                        email: "sinta@example.test",
                        whatsapp: "081234567890",
                        avatar_url: "/storage/uploads/sinta.webp",
                        roles: [{ id: 2, name: "admin" }],
                    },
                    roles: [
                        { id: 2, name: "admin" },
                        { id: 3, name: "member" },
                    ],
                }),
        });
        app.mount(root);
        await nextTick();

        expect(root.textContent).toContain("Foto Profil (Opsional)");
        const previewImg = root.querySelector('img[alt="Pratinjau Gambar"]');
        expect(previewImg).not.toBeNull();
        expect(previewImg.getAttribute("src")).toBe("/storage/uploads/sinta.webp");
    });
});
