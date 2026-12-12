import { afterEach, beforeEach, describe, expect, it } from "vitest";
import { createApp, h, nextTick } from "vue";
import { createMemoryHistory, createRouter } from "vue-router";
import IsfHeader from "@/Components/Isf/IsfHeader.vue";
import IsfBannerCarousel from "@/Components/Isf/IsfBannerCarousel.vue";
import RichTextEditor from "@/Components/UI/RichTextEditor.vue";
import appRouter from "@/router/index.js";

let app;
let root;

beforeEach(() => {
    localStorage.clear();
    document.body.innerHTML = "";
    document.documentElement.classList.remove("dark");
});

afterEach(() => {
    app?.unmount();
    app = undefined;
    document.body.innerHTML = "";
    document.documentElement.classList.remove("dark");
});

describe("Issue #123 UI & CMS additions", () => {
    it("reveals nav row immediately when scrolling up after scrolling down", async () => {
        const origRaf = window.requestAnimationFrame;
        window.requestAnimationFrame = (cb) => {
            cb();
            return 1;
        };
        Object.defineProperty(window, "scrollY", { value: 0, writable: true, configurable: true });

        try {
            const router = createRouter({
                history: createMemoryHistory(),
                routes: appRouter.options.routes,
            });
            await router.push("/beranda");
            await router.isReady();

            root = document.createElement("div");
            document.body.appendChild(root);
            app = createApp({ render: () => h(IsfHeader) });
            app.use(router);
            app.mount(root);
            await nextTick();

            window.scrollY = 250;
            window.dispatchEvent(new Event("scroll"));
            await nextTick();

            const header = root.querySelector("header");
            expect(header.classList.contains("isf-header--scrolled")).toBe(true);
            expect(header.classList.contains("isf-header--nav-hidden")).toBe(true);

            // Scroll up mid-page (not back to 0)
            window.scrollY = 180;
            window.dispatchEvent(new Event("scroll"));
            await nextTick();

            expect(header.classList.contains("isf-header--nav-hidden")).toBe(false);
            expect(header.classList.contains("isf-header--scrolled")).toBe(true);
        } finally {
            window.scrollY = 0;
            window.requestAnimationFrame = origRaf;
        }
    });

    it("renders desktop and mobile Hero Banner images with single alt text", async () => {
        const router = createRouter({
            history: createMemoryHistory(),
            routes: appRouter.options.routes,
        });
        await router.push("/beranda");
        await router.isReady();

        root = document.createElement("div");
        document.body.appendChild(root);
        app = createApp({
            render: () =>
                h(IsfBannerCarousel, {
                    slides: [
                        {
                            id: "1",
                            title: "Slide Satu",
                            desktopImageUrl: "/images/hero-desktop.webp",
                            mobileImageUrl: "/images/hero-mobile.webp",
                            imageUrl: "/images/hero-mobile.webp",
                            imageLabel: "Alt Hero Tunggal",
                            to: "/beranda",
                        },
                    ],
                }),
        });
        app.use(router);
        app.mount(root);
        await nextTick();

        const imgs = Array.from(root.querySelectorAll("img"));
        expect(imgs.map((img) => img.getAttribute("src"))).toEqual([
            "/images/hero-desktop.webp",
            "/images/hero-mobile.webp",
        ]);
        imgs.forEach((img) => {
            expect(img.getAttribute("alt")).toBe("Alt Hero Tunggal");
        });
    });

    it("toggles RichTextEditor dark mode independently from global CMS dark mode", async () => {
        document.documentElement.classList.add("dark");

        root = document.createElement("div");
        document.body.appendChild(root);
        app = createApp({
            render: () => h(RichTextEditor, { modelValue: "<p>Tes Artikel</p>" }),
        });
        app.mount(root);
        await nextTick();

        const surface = root.querySelector(".isf-rte-surface");
        expect(surface.classList.contains("isf-rte-surface--light")).toBe(true);
        expect(document.documentElement.classList.contains("dark")).toBe(true);

        const toggleBtn = root.querySelector('[data-testid="rte-theme-toggle"]');
        toggleBtn.click();
        await nextTick();

        expect(surface.classList.contains("isf-rte-surface--dark")).toBe(true);
        expect(document.documentElement.classList.contains("dark")).toBe(true);
        expect(localStorage.getItem("isf_rte_dark")).toBe("true");
    });
});
