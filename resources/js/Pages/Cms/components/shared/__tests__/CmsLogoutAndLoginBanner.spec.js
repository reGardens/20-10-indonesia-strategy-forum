/**
 * Tests for CmsLayout logout button (no stale/undefined csrfToken form) and
 * Login.vue post-registration verification alert text.
 */
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { createApp, h, nextTick, ref } from "vue";

vi.mock("@inertiajs/vue3", () => ({
    Head: { name: "Head", render: () => null },
    Link: {
        name: "Link",
        props: ["href"],
        render() {
            return h("a", { href: this.href }, this.$slots.default?.());
        },
    },
    router: {
        post: vi.fn(),
        reload: vi.fn(),
        visit: vi.fn(),
    },
    useForm: (initial) => ({
        ...initial,
        processing: false,
        errors: {},
        post: vi.fn(),
        reset: vi.fn(),
    }),
    usePage: () => ({
        url: "/cms/dashboard",
        props: {
            auth: {
                user: {
                    name: "Admin ISF",
                    email: "admin@isf.test",
                    roles: ["super-admin"],
                    features: ["artikel"],
                    whatsapp: "628123456789",
                    whatsapp_verified: true,
                    whatsapp_verification: false,
                },
            },
            flash: {},
        },
    }),
}));

vi.mock("@/Composables/useI18n", () => ({
    useI18n: () => ({
        t: (key) => (key === "common.logout" ? "Keluar" : key),
        locale: ref("id"),
        toggleLocale: vi.fn(),
    }),
}));

vi.mock("@/Composables/useDarkMode", () => ({
    useDarkMode: () => ({
        isDark: { value: false },
        toggleDarkMode: vi.fn(),
    }),
}));

vi.mock("@/Composables/useIsfPushNotification", () => ({
    useIsfPushNotification: () => ({
        isSupported: { value: false },
        isSubscribed: { value: false },
        isLoading: { value: false },
        initPush: vi.fn(),
        subscribe: vi.fn(),
        unsubscribe: vi.fn(),
    }),
}));

vi.mock("@/Components/IconComponent/IconComponent.vue", () => ({
    default: {
        name: "IconComponent",
        props: ["name"],
        render() {
            return h("span");
        },
    },
}));

vi.mock("@/Components/Cms/Sidebar.vue", () => ({
    default: {
        name: "Sidebar",
        render: () => h("nav"),
    },
}));

vi.mock("@/Components/Isf/WhatsAppVerifyDialog.vue", () => ({
    default: { name: "WhatsAppVerifyDialog", render: () => null },
}));

vi.mock("@/Components/Isf/IsfLogo.vue", () => ({
    default: { name: "IsfLogo", render: () => h("div") },
}));

vi.mock("@/api/http", () => ({
    default: {
        get: vi.fn(async () => ({ data: { data: [] } })),
        post: vi.fn(async () => ({ data: {} })),
    },
}));

import CmsLayout from "@/Layouts/CmsLayout.vue";
import Login from "@/Pages/Auth/Login.vue";

describe("CMS Logout & Login Verification Banner", () => {
    let app;
    let root;

    beforeEach(() => {
        document.body.innerHTML = "";
        root = document.createElement("div");
        document.body.appendChild(root);
        vi.restoreAllMocks();
    });

    afterEach(() => {
        app?.unmount();
        app = undefined;
        document.body.innerHTML = "";
    });

    it("CmsLayout menggunakan tombol logout dengan fetch POST /logout beserta CSRF token", async () => {
        const meta = document.createElement("meta");
        meta.setAttribute("name", "csrf-token");
        meta.setAttribute("content", "test-csrf-token");
        document.head.appendChild(meta);

        const fetchSpy = vi
            .spyOn(globalThis, "fetch")
            .mockResolvedValue({ status: 200, ok: true });

        app = createApp({ render: () => h(CmsLayout) });
        app.mount(root);
        await nextTick();

        // Buka dropdown profil
        const profileBtn = Array.from(root.querySelectorAll("button")).find((b) =>
            b.textContent.includes("Admin ISF"),
        );
        expect(profileBtn).toBeDefined();
        profileBtn.dispatchEvent(new MouseEvent("click", { bubbles: true }));
        await nextTick();

        expect(root.querySelector('form[action="/logout"]')).toBeNull();
        const logoutBtn = root.querySelector('[data-testid="cms-logout-btn"]');
        expect(logoutBtn).not.toBeNull();

        logoutBtn.dispatchEvent(new MouseEvent("click", { bubbles: true }));
        await nextTick();

        expect(fetchSpy).toHaveBeenCalledWith(
            "/logout",
            expect.objectContaining({
                method: "POST",
                headers: expect.objectContaining({
                    "X-CSRF-TOKEN": "test-csrf-token",
                }),
            }),
        );
    });

    it("CmsLayout memprioritaskan cookie XSRF-TOKEN daripada meta csrf-token agar logout tidak butuh 2x klik", async () => {
        const meta = document.createElement("meta");
        meta.setAttribute("name", "csrf-token");
        meta.setAttribute("content", "stale-meta-token");
        document.head.appendChild(meta);
        document.cookie = "XSRF-TOKEN=fresh-cookie-token; path=/";

        const fetchSpy = vi
            .spyOn(globalThis, "fetch")
            .mockResolvedValue({ status: 200, ok: true });

        app = createApp({ render: () => h(CmsLayout) });
        app.mount(root);
        await nextTick();

        const profileBtn = Array.from(root.querySelectorAll("button")).find((b) =>
            b.textContent.includes("Admin ISF"),
        );
        profileBtn.dispatchEvent(new MouseEvent("click", { bubbles: true }));
        await nextTick();

        const logoutBtn = root.querySelector('[data-testid="cms-logout-btn"]');
        logoutBtn.dispatchEvent(new MouseEvent("click", { bubbles: true }));
        await nextTick();

        expect(fetchSpy).toHaveBeenCalledWith(
            "/logout",
            expect.objectContaining({
                method: "POST",
                headers: expect.objectContaining({
                    "X-XSRF-TOKEN": "fresh-cookie-token",
                }),
            }),
        );
        const callHeaders = fetchSpy.mock.calls[0][1].headers;
        expect(callHeaders["X-CSRF-TOKEN"]).toBeUndefined();
    });

    it("Login.vue menampilkan pesan pendaftaran member berhasil dengan baris baru dan menonaktifkan autofill", async () => {
        window.history.replaceState({}, "", "/login?registered=true&redirect=/cms/artikel");

        app = createApp({ render: () => h(Login) });
        app.mount(root);
        await nextTick();

        expect(root.textContent).toContain("Pendaftaran member berhasil!");
        expect(root.textContent).toContain("Email verifikasi sudah dikirimkan ke email Anda.");
        const form = root.querySelector("form");
        const email = root.querySelector("#email");
        const password = root.querySelector("#password");
        expect(form?.getAttribute("autocomplete")).toBe("off");
        expect(email?.getAttribute("autocomplete")).toBe("off");
        expect(password?.getAttribute("autocomplete")).toBe("new-password");
    });
});
