/**
 * Dataset default / fallback untuk modul ISF Insight Slider (Politico Poll Style).
 * Digunakan hanya jika API Beranda belum termuat.
 */
export const BERANDA_INSIGHT_DUMMY = [
    {
        id: "insight-kuhp",
        kicker: "ISF INSIGHT",
        sourceType: "internal",
        title: "Topik KUHP yang paling banyak ditanyakan pelaku usaha",
        description:
            "Mayoritas korporasi menyoroti kepastian hukum terkait pertanggungjawaban pidana korporasi, kepatuhan direksi, serta penyesuaian SOP internal pasca berlakunya KUHP nasional.",
        readMoreUrl: "/artikel/hukum",
        author: {
            name: "Budi Santoso",
            role: "Analis Regulasi & Kebijakan",
            avatar: "",
        },
        unit: "%",
        data: [
            { label: "Pidana korporasi", value: 48 },
            { label: "Tanggung jawab direksi", value: 36 },
            { label: "Kepatuhan & audit", value: 29 },
            { label: "Pidana lingkungan", value: 17 },
            { label: "Lainnya", value: 9 },
        ],
        sourceTitle: "Sintesis Kajian KUHP Nasional ISF",
        sourceUrl: "",
        signature: "Pusat Data Kebijakan ISF",
    },
    {
        id: "insight-pajak-karbon",
        kicker: "ISF INSIGHT",
        sourceType: "internal",
        title: "Kesiapan sektor industri hadapi implementasi bursa karbon",
        description:
            "Survei terhadap 120 perusahaan lintas sektor menunjukkan hampir separuh pelaku usaha masih mematangkan metodologi penghitungan emisi GRK dan sertifikasi pelaporan.",
        readMoreUrl: "/artikel/kebijakan",
        author: {
            name: "Dewi Lestari",
            role: "Riset Transisi Energi & ESG",
            avatar: "",
        },
        unit: "%",
        data: [
            { label: "Sangat siap", value: 18 },
            { label: "Tahap penyesuaian", value: 44 },
            { label: "Belum siap", value: 32 },
            { label: "Belum terinformasi", value: 6 },
        ],
        sourceTitle: "Survei Sentimen Anggota ISF",
        sourceUrl: "",
        signature: "Divisi Riset Ekonomi ISF",
    },
    {
        id: "insight-prolegnas",
        kicker: "ISF INSIGHT",
        sourceType: "internal",
        title: "Prioritas RUU ekonomi menurut pandangan dunia usaha",
        description:
            "Kepastian regulasi ketenagakerjaan dan transparansi aset menduduki urutan teratas aspirasi dunia usaha terhadap agenda pembahasan legislasi parlemen tahun ini.",
        readMoreUrl: "/artikel/politik",
        author: {
            name: "Ahmad Fauzi",
            role: "Koresponden Parlemen & Legislasi",
            avatar: "",
        },
        unit: "%",
        data: [
            { label: "RUU Perampasan Aset", value: 58 },
            { label: "RUU Ketenagakerjaan", value: 46 },
            { label: "RUU BUMN", value: 34 },
            { label: "RUU Energi Baru", value: 24 },
        ],
        sourceTitle: "Poling Cepat Jaringan ISF",
        sourceUrl: "",
        signature: "Tim Analis Kebijakan ISF",
    },
];
