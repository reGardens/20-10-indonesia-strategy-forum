import { afterEach, beforeEach, describe, expect, it } from "vitest";
import { createApp, h, nextTick } from "vue";
import { createMemoryHistory, createRouter } from "vue-router";
import IsfInsightSlider from "../IsfInsightSlider.vue";
import appRouter from "@/router/index.js";

let app;
let root;

async function renderSlider(props = {}) {
    const router = createRouter({
        history: createMemoryHistory(),
        routes: appRouter.options.routes,
    });
    await router.push("/beranda");
    await router.isReady();

    root = document.createElement("div");
    document.body.appendChild(root);
    app = createApp({
        render: () => h(IsfInsightSlider, props),
    });
    app.use(router);
    app.mount(root);
    await nextTick();
    return { root };
}

beforeEach(() => {
    document.body.innerHTML = "";
});

afterEach(() => {
    app?.unmount();
    app = undefined;
    document.body.innerHTML = "";
});

const sampleInsights = [
    {
        title: "Survei Ketahanan Fiskal 2026",
        description: "Ringkasan narasi panjang untuk halaman sub-rubrik.",
        readMoreUrl: "/isu/kuhp-baru-pelaku-usaha",
        data: [
            { label: "Setuju", value: 64 },
            { label: "Netral", value: 20 },
        ],
        unit: "%",
    },
];

describe("IsfInsightSlider", () => {
    it("renders description by default and omits it when hideDescription is true", async () => {
        const defaultRender = await renderSlider({ insights: sampleInsights });
        expect(defaultRender.root.textContent).toContain("Ringkasan narasi panjang");
        expect(defaultRender.root.textContent).toContain("Baca selengkapnya.");

        app.unmount();
        document.body.innerHTML = "";

        const hiddenRender = await renderSlider({
            insights: sampleInsights,
            hideDescription: true,
        });
        expect(hiddenRender.root.textContent).toContain("Survei Ketahanan Fiskal 2026");
        expect(hiddenRender.root.textContent).not.toContain("Ringkasan narasi panjang");
        expect(hiddenRender.root.textContent).not.toContain("Baca selengkapnya.");
        const titleLink = hiddenRender.root.querySelector("figcaption h3 a");
        expect(titleLink?.getAttribute("href")).toBe("/isu/kuhp-baru-pelaku-usaha");
    });
});
