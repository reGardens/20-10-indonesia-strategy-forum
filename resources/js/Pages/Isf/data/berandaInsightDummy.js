/**
 * Dataset default / fallback untuk modul ISF Insight Slider (Evaluasi 3-Lapis + Hierarchical Rating).
 * Digunakan hanya jika API Beranda belum termuat.
 */
export const BERANDA_INSIGHT_DUMMY = [
    {
        id: "insight-kuhp",
        kicker: "ISF INSIGHT",
        aspekEvaluasi: "Pelayanan Publik",
        sourceType: "internal",
        title: "Topik KUHP yang paling banyak ditanyakan pelaku usaha",
        description:
            "Mayoritas korporasi menyoroti kepastian hukum terkait pertanggungjawaban pidana korporasi, kepatuhan direksi, serta penyesuaian SOP internal.",
        readMoreUrl: "/artikel/hukum",
        author: {
            name: "Budi Santoso",
            role: "Analis Regulasi & Kebijakan",
            avatar: "",
        },
        unit: "%",
        verdict: {
            label: "Baik",
            mode: "auto",
            avg: 3.6,
            basis: "Sintesis pemetaan tingkat urgensi adaptasi regulasi pelaku usaha kuartal III-2026.",
        },
        data: [
            {
                label: "Pidana korporasi",
                role_label: "Risiko Kepatuhan Utama",
                row_verdict: "Sangat Baik",
                value: 48,
            },
            {
                label: "Tanggung jawab direksi",
                role_label: "Tata Kelola Direksi",
                row_verdict: "Baik",
                value: 36,
            },
            {
                label: "Kepatuhan & audit",
                role_label: "Protokol SOP Internal",
                row_verdict: "Baik",
                value: 29,
            },
            {
                label: "Pidana lingkungan",
                role_label: "Kepatuhan Sektoral",
                row_verdict: "Biasa Saja",
                value: 17,
            },
        ],
        sourceTitle: "Sintesis Kajian KUHP Nasional ISF",
        sourceUrl: "",
        signature: "Pusat Data Kebijakan ISF",
    },
    {
        id: "insight-program-strategis",
        kicker: "ISF INSIGHT",
        aspekEvaluasi: "Program Strategis",
        sourceType: "internal",
        title: "Kesiapan Koordinasi & Eksekusi Program Strategis Lintas Lembaga",
        description:
            "Penilaian kesiapan teknis operasional, skema anggaran fiskal, serta sinkronisasi kebijakan antar kementerian pelaksana.",
        readMoreUrl: "/artikel/politik",
        author: {
            name: "Dewi Lestari",
            role: "Riset Tata Kelola & Kebijakan",
            avatar: "",
        },
        unit: "%",
        verdict: {
            label: "Baik",
            mode: "auto",
            avg: 4.0,
            basis: "Rata-rata penilaian kesiapan 4 klaster kementerian/lembaga pelaksana.",
        },
        data: [
            {
                label: "Kesiapan Teknis Operasional",
                role_label: "Standar & SOP Pelaksanaan",
                row_verdict: "Sangat Baik",
                value: 82,
            },
            {
                label: "Kesiapan Skema Anggaran",
                role_label: "Dukungan Fiskal & Termin",
                row_verdict: "Baik",
                value: 76,
            },
            {
                label: "Kesiapan Distribusi Daerah",
                role_label: "Jaringan Pelaksana Lapangan",
                row_verdict: "Baik",
                value: 70,
            },
            {
                label: "Sinkronisasi Lintas Sektor",
                role_label: "Koordinasi Regulasi Pusat-Daerah",
                row_verdict: "Biasa Saja",
                value: 58,
            },
        ],
        sourceTitle: "Evaluasi Berkala Jaringan ISF",
        sourceUrl: "",
        signature: "Divisi Riset Kebijakan ISF",
    },
    {
        id: "insight-prolegnas",
        kicker: "ISF INSIGHT",
        aspekEvaluasi: "Kinerja",
        sourceType: "internal",
        title: "Prioritas RUU ekonomi menurut pandangan dunia usaha",
        description:
            "Kepastian regulasi ketenagakerjaan dan transparansi aset menduduki urutan teratas aspirasi dunia usaha terhadap agenda legislasi parlemen.",
        readMoreUrl: "/artikel/politik",
        author: {
            name: "Ahmad Fauzi",
            role: "Koresponden Parlemen & Legislasi",
            avatar: "",
        },
        unit: "%",
        verdict: {
            label: "Baik",
            mode: "auto",
            avg: 3.75,
            basis: "Urgensi harmonisasi legislasi berdasarkan survei pelaku usaha nasional.",
        },
        data: [
            {
                label: "RUU Perampasan Aset",
                role_label: "Integritas Tata Kelola",
                row_verdict: "Sangat Baik",
                value: 58,
            },
            {
                label: "RUU Ketenagakerjaan",
                role_label: "Kepastian Hubungan Industrial",
                row_verdict: "Baik",
                value: 46,
            },
            {
                label: "RUU BUMN",
                role_label: "Reformasi Korporasi Negara",
                row_verdict: "Baik",
                value: 34,
            },
            {
                label: "RUU Energi Baru",
                role_label: "Transisi Iklim & Investasi",
                row_verdict: "Biasa Saja",
                value: 24,
            },
        ],
        sourceTitle: "Poling Cepat Jaringan ISF",
        sourceUrl: "",
        signature: "Tim Analis Kebijakan ISF",
    },
];
