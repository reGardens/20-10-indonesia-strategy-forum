import http from "@/api/http";

/**
 * ISF CMS JSON API (/api/cms/*). Session auth + per-module ACL on the server.
 * Errors are axios errors: 422 → error.response.data.errors (field → messages).
 */

/**
 * CRUD client for one CMS module.
 * @param {string} path URL segment under /api/cms (e.g. "artikel")
 */
export function createCmsResource(path) {
    const base = `/cms/${path}`;
    return {
        /** Paginated list: { data, current_page, last_page, total, ... } */
        list: (params = {}) => http.get(base, { params }).then((r) => r.data),
        get: (id) => http.get(`${base}/${id}`).then((r) => r.data.data),
        create: (data) => http.post(base, data).then((r) => r.data.data),
        update: (id, data) =>
            http.put(`${base}/${id}`, data).then((r) => r.data.data),
        remove: (id) => http.delete(`${base}/${id}`),
        batch: (payload) =>
            http.post(`${base}/batch`, payload).then((r) => r.data),
    };
}

export const cmsResources = {
    banner: {
        ...createCmsResource("banner"),
        reorder: (items) =>
            http.post("/cms/banner/reorder", { items }).then((r) => r.data),
    },
    artikel: {
        ...createCmsResource("artikel"),
        tokohOptions: (params = {}) =>
            http.get("/cms/artikel/tokoh-options", { params }).then((r) => r.data),
        quickTokohStore: (payload) =>
            http.post("/cms/artikel/quick-tokoh", payload).then((r) => r.data?.data ?? r.data),
        quickTokohUpdate: (id, payload) =>
            http.put(`/cms/artikel/quick-tokoh/${id}`, payload).then((r) => r.data?.data ?? r.data),
        quickTokohRemove: (id) =>
            http.delete(`/cms/artikel/quick-tokoh/${id}`).then((r) => r.data),
        tagOptions: (params = {}) =>
            http.get("/cms/artikel/tag-options", { params }).then((r) => r.data),
        setHero: (id, payload = {}) =>
            http.post(`/cms/artikel/${id}/hero`, payload).then((r) => r.data),
        toggleRunningText: (id, payload = {}) =>
            http.post(`/cms/artikel/${id}/toggle-running-text`, payload).then((r) => r.data),
        toggleTopRank: (id, payload = {}) =>
            http.post(`/cms/artikel/${id}/toggle-top-rank`, payload).then((r) => r.data),
    },
    infografik: {
        ...createCmsResource("infografik"),
        toggleBeranda: (id, payload = {}) =>
            http
                .post(`/cms/infografik/${id}/toggle-beranda`, payload)
                .then((r) => r.data),
    },
    tokoh: {
        ...createCmsResource("tokoh"),
        setFeatured: (id) =>
            http.post(`/cms/tokoh/${id}/set-featured`).then((r) => r.data),
        togglePolitik: (id) =>
            http.post(`/cms/tokoh/${id}/toggle-politik`).then((r) => r.data),
        exportCsv: (params = {}) =>
            http.get("/cms/tokoh/export-csv", { params, responseType: "blob" }),
        previewImportCsv: (file) => {
            const fd = new FormData();
            fd.append("file", file);
            return http
                .post("/cms/tokoh/import-csv/preview", fd, {
                    headers: { "Content-Type": "multipart/form-data" },
                })
                .then((r) => r.data);
        },
        previewImportRows: (rows) =>
            http
                .post("/cms/tokoh/import-csv/preview", { rows })
                .then((r) => r.data),
        importCsv: (file) => {
            const fd = new FormData();
            fd.append("file", file);
            return http
                .post("/cms/tokoh/import-csv", fd, {
                    headers: { "Content-Type": "multipart/form-data" },
                })
                .then((r) => r.data);
        },
        importRows: (rows) =>
            http
                .post("/cms/tokoh/import-csv", { rows })
                .then((r) => r.data),
    },
    kategoriSosok: {
        ...createCmsResource("kategori-sosok"),
        usage: (id) =>
            http.get(`/cms/kategori-sosok/${id}/usage`).then((r) => r.data.data),
        reorder: (items) =>
            http.post("/cms/kategori-sosok/reorder", { items }).then((r) => r.data),
    },
    kategoriLembaga: {
        ...createCmsResource("kategori-lembaga"),
        usage: (id) =>
            http.get(`/cms/kategori-lembaga/${id}/usage`).then((r) => r.data.data),
        reorder: (items) =>
            http.post("/cms/kategori-lembaga/reorder", { items }).then((r) => r.data),
    },
    isuSosok: {
        ...createCmsResource("isu-sosok"),
        usage: (id) =>
            http.get(`/cms/isu-sosok/${id}/usage`).then((r) => r.data.data),
        reorder: (items) =>
            http.post("/cms/isu-sosok/reorder", { items }).then((r) => r.data),
        options: (params = {}) =>
            http.get("/cms/options/isu-sosok", { params }).then((r) => r.data),
    },
    kebijakanSosok: {
        ...createCmsResource("kebijakan-sosok"),
        usage: (id) =>
            http.get(`/cms/kebijakan-sosok/${id}/usage`).then((r) => r.data.data),
        reorder: (items) =>
            http.post("/cms/kebijakan-sosok/reorder", { items }).then((r) => r.data),
        options: (params = {}) =>
            http.get("/cms/options/kebijakan-sosok", { params }).then((r) => r.data),
    },
    dataGrafik: {
        ...createCmsResource("data-grafik"),
        tokohOptions: (params = {}) =>
            http
                .get("/cms/data-grafik/tokoh-options", { params })
                .then((r) => r.data),
        reorder: (items) =>
            http
                .post("/cms/data-grafik/reorder", { items })
                .then((r) => r.data),
        toggleBeranda: (id, payload = {}) =>
            http
                .post(`/cms/data-grafik/${id}/toggle-beranda`, payload)
                .then((r) => r.data),
        toggleStatus: (id) =>
            http
                .post(`/cms/data-grafik/${id}/toggle-status`)
                .then((r) => r.data),
    },
    alert: createCmsResource("alert"),
    emailBriefing: createCmsResource("email-briefing"),
    runningText: createCmsResource("running-text"),
    mediaSorotan: {
        ...createCmsResource("media-sorotan"),
        toggleLatest: (id, payload = {}) =>
            http
                .post(`/cms/media-sorotan/${id}/toggle-latest`, payload)
                .then((r) => r.data),
        togglePopular: (id, payload = {}) =>
            http
                .post(`/cms/media-sorotan/${id}/toggle-popular`, payload)
                .then((r) => r.data),
    },
    hotNews: {
        ...createCmsResource("hot-news"),
        saveAll: (items) =>
            http.put("/cms/hot-news", { items }).then((r) => r.data.data),
        getArticleOptions: (params = {}) =>
            http.get("/cms/hot-news/article-options", { params }).then((r) => r.data.data),
        syncArticles: () =>
            http.post("/cms/hot-news/sync-articles").then((r) => r.data.data),
    },
    topRank: {
        get: () => http.get("/cms/top-rank").then((r) => r.data.data),
        update: (items) => http.put("/cms/top-rank", { items }).then((r) => r.data),
        getArticleOptions: () => http.get("/cms/top-rank/article-options").then((r) => r.data.data),
    },
    kategori: {
        ...createCmsResource("kategori"),
        usage: (id) =>
            http.get(`/cms/kategori/${id}/usage`).then((r) => r.data.data),
        deactivateMenu: (id, payload) =>
            http.post(`/cms/kategori/${id}/deactivate-menu`, payload).then((r) => r.data),
    },
    kursiParlemen: {
        ...createCmsResource("kursi-parlemen"),
        reorder: (items) =>
            http
                .post("/cms/kursi-parlemen/reorder", { items })
                .then((r) => r.data),
    },
    glosariumHukum: createCmsResource("glosarium-hukum"),
    istilahHukum: createCmsResource("istilah-hukum"),
    timelineKasus: createCmsResource("timeline-kasus"),
    policyBrief: createCmsResource("policy-brief"),
    kategoriSektor: {
        ...createCmsResource("kategori-sektor"),
        reorder: (items) =>
            http.post("/cms/kategori-sektor/reorder", { items }).then((r) => r.data),
    },
    databasePeraturan: createCmsResource("database-peraturan"),
    monitoringKebijakan: createCmsResource("monitoring-kebijakan"),
    readerPoll: createCmsResource("reader-poll"),
    kutipanPublik: createCmsResource("kutipan-publik"),
    suratPembaca: {
        ...createCmsResource("surat-pembaca"),
        approve: (id, notes = "") =>
            http.post(`/cms/surat-pembaca/${id}/approve`, { notes }).then((r) => r.data),
        reject: (id, notes = "") =>
            http.post(`/cms/surat-pembaca/${id}/reject`, { notes }).then((r) => r.data),
        toggleHide: (id) =>
            http.post(`/cms/surat-pembaca/${id}/toggle-hide`).then((r) => r.data),
    },
    survei: createCmsResource("survei"),
    tags: {
        ...createCmsResource("tags"),
        options: (params = {}) =>
            http.get("/cms/options/tags", { params }).then((r) => r.data),
    },
    qris: createCmsResource("qris"),
    simpanSuka: createCmsResource("simpan-suka"),
    laporanMember: createCmsResource("laporan-member"),
    iklan: {
        ...createCmsResource("iklan"),
        reorder: (items) =>
            http.post("/cms/iklan/reorder", { items }).then((r) => r.data),
        toggleActive: (id) =>
            http.post(`/cms/iklan/${id}/toggle`).then((r) => r.data.data),
    },
};

/** Pengaturan Halaman (singleton): { beranda, anggota } */
export const settings = {
    get: () => http.get("/cms/pengaturan-halaman").then((r) => r.data.data),
    put: (data) =>
        http.put("/cms/pengaturan-halaman", data).then((r) => r.data.data),
    update: (data) =>
        http.put("/cms/pengaturan-halaman", data).then((r) => r.data.data),
};

/** Running Text (Teks Sorotan) standalone service */
export const runningTextService = {
    ...cmsResources.runningText,
    saveAll: (items) =>
        http.put("/cms/running-text", { items }).then((r) => r.data.data),
};

/** Media Sorotan standalone service */
export const hotNewsService = {
    ...cmsResources.hotNews,
};

export const mediaSorotanService = {
    ...cmsResources.mediaSorotan,
    saveAll: (items) =>
        http.put("/cms/media-sorotan", { items }).then((r) => r.data.data),
};

/** Manajemen Iklan standalone service (Banner Slot & Popup Modal) */
export const iklanService = {
    get: (params) => http.get("/cms/iklan", { params }).then((r) => r.data),
    list: (params) =>
        http.get("/cms/iklan", { params }).then((r) => r.data.data || r.data),
    show: (id) => http.get(`/cms/iklan/${id}`).then((r) => r.data.data),
    create: (data) => http.post("/cms/iklan", data).then((r) => r.data.data),
    updateItem: (id, data) =>
        http.put(`/cms/iklan/${id}`, data).then((r) => r.data.data),
    remove: (id) => http.delete(`/cms/iklan/${id}`).then((r) => r.data),
    reorder: (items) =>
        http.post("/cms/iklan/reorder", { items }).then((r) => r.data),
    toggleActive: (id) =>
        http.post(`/cms/iklan/${id}/toggle`).then((r) => r.data.data),
};

/** Footer Setting standalone service (Issue #99) */
export const footerService = {
    get: () => http.get("/cms/footer").then((r) => r.data.data),
    update: (data) => http.put("/cms/footer", data).then((r) => r.data),
};

/** Category options for dropdown pickers across CMS modules: [{ id, value, label, color }] */
export function categoryOptions() {
    return http.get("/cms/options/categories").then((r) => r.data.data);
}

/** First readable message from an API error. */
export function errorMessage(
    error,
    fallback = "Terjadi kesalahan. Silakan coba lagi.",
) {
    const status = error?.response?.status;
    if (status === 403) return "Anda tidak memiliki akses ke modul ini.";
    if (status === 404) return "Data tidak ditemukan.";
    if (status === 419)
        return "Sesi kedaluwarsa. Muat ulang halaman lalu coba lagi.";
    return error?.response?.data?.message || fallback;
}
