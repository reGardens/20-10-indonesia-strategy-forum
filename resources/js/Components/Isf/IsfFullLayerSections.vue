<script setup>
/**
 * IsfFullLayerSections.vue
 *
 * Full-Layer Editorial Sections (ala EU Reporter & ISF broadsheet standard):
 * 1. Pilar Politik: 60/40 Split — Hero Lead Story + 3 Ruled Sub-stories
 * 2. Pilar Hukum: 3 kolom (23/54/23) seperti modul ISF Insight / Top News / Media Sorotan:
 *    urut terbaru dari kiri: kiri 2 berita → tengah 1 berita utama → kanan 4 berita
 * 3. Pilar Kebijakan: 3-Column Ruled Grid (In-depth policy, impact bullet matrix, policy brief)
 * 4. Pilar Video: High-contrast ISF Navy (#0B1220) Multimedia Band (Featured Player + Playlist)
 */
import { computed } from "vue";
import SectionHeading from "@/Components/Isf/SectionHeading.vue";
import ImagePlaceholder from "@/Components/Isf/ImagePlaceholder.vue";
import IsfLink from "@/Components/Isf/IsfLink.vue";
import SosokTerkaitLinks from "@/Components/Isf/SosokTerkaitLinks.vue";
import CardSaveLikeActions from "@/Components/Isf/CardSaveLikeActions.vue";

const props = defineProps({
    sections: {
        type: Object,
        default: () => ({}),
    },
    mediaSorotan: {
        type: Array,
        default: () => [],
    },
    cellPad: {
        type: String,
        default: "lg:px-4 xl:px-[30px]",
    },
    linkClass: {
        type: String,
        default: "",
    },
    visibility: {
        type: Object,
        default: () => ({}),
    },
});

const fourColCardClass =
    "isf-card-hover group flex flex-row items-start gap-3 min-w-0 px-3 py-3 lg:flex-col lg:gap-0 lg:border-r lg:border-neutral-300 lg:px-4 lg:py-3.5 lg:last:border-r-0 xl:px-[30px]";

// ─── Formatters ─────────────────────────────────────────────────────────────
function formatDate(dateStr) {
    if (!dateStr) return "";
    try {
        const d = new Date(dateStr);
        if (isNaN(d.getTime())) return dateStr;
        return new Intl.DateTimeFormat("id-ID", {
            day: "numeric",
            month: "short",
            year: "numeric",
        }).format(d);
    } catch {
        return dateStr;
    }
}

function getAuthorName(item) {
    if (!item) return "Redaksi ISF";
    if (typeof item.author === "string") return item.author;
    if (item.author && typeof item.author === "object")
        return item.author.name || "Redaksi ISF";
    return item.penulis || item.author_name || "Redaksi ISF";
}

/**
 * Hides card kicker/category labels that repeat the enclosing section title.
 */
function getSectionCardKicker(rawLabel, sectionAliases = []) {
    const text = String(rawLabel || "").trim();
    if (!text) return "";
    const normalized = text.toLowerCase();
    return sectionAliases.some((alias) => alias.toLowerCase() === normalized)
        ? ""
        : text;
}

// ─── Data Selectors with Robust Fallbacks ────────────────────────────────────
const politikData = computed(() => {
    const sec = props.sections?.politik || {};
    return {
        lead: sec.lead || {
            title: "Konsolidasi Parlemen: Peta Koalisi Pembahasan Agenda Legislasi Prioritas 2026",
            kicker: "ANALISIS POLITIK",
            category: "Politik",
            summary:
                "Dinamika lobi antar-fraksi di Senayan mengindikasikan pergeseran prioritas regulasi strategis. Simak telaah peta kekuatan koalisi dan implikasinya terhadap stabilitas kebijakan nasional.",
            publishedAt: new Date().toISOString(),
            author: {
                name: "Tim Riset Politik ISF",
                role: "Analis Parlemen & Tata Kelola",
            },
            readingMinutes: 5,
            imageUrl:
                "https://images.unsplash.com/photo-1541872703-74c5e44368f9?q=80&w=1200&auto=format&fit=crop",
            to: "/beranda",
        },
        items: sec.items?.length
            ? sec.items
            : [
                  {
                      title: "Penyusunan RUU Prioritas Komisi II: Uji Publik & Evaluasi Sistem Pemilu",
                      kicker: "KOMISI II DPR",
                      publishedAt: new Date(
                          Date.now() - 86400000,
                      ).toISOString(),
                      summary:
                          "Harmonisasi draf revisi regulasi kepemiluan mulai memasuki tahap dengar pendapat bersama pakar tata negara.",
                      imageUrl:
                          "https://images.unsplash.com/photo-1529107386315-e1a2ed48a620?q=80&w=400&auto=format&fit=crop",
                      to: "/beranda",
                  },
                  {
                      title: "Dinamika Badan Anggaran: Harmonisasi Alokasi Dana Alokasi Khusus (DAK)",
                      kicker: "BADAN ANGGARAN",
                      publishedAt: new Date(
                          Date.now() - 172800000,
                      ).toISOString(),
                      summary:
                          "Pemerintah dan Banggar sepakati formula pengawasan realisasi belanja transfer ke daerah berbasis kinerja.",
                      imageUrl:
                          "https://images.unsplash.com/photo-1450133064473-71024230f91b?q=80&w=400&auto=format&fit=crop",
                      to: "/beranda",
                  },
                  {
                      title: "Studi Komparatif Tata Kelola Parlemen Regional: Catatan untuk Reformasi Birokrasi",
                      kicker: "KAJIAN REGIONAL",
                      publishedAt: new Date(
                          Date.now() - 259200000,
                      ).toISOString(),
                      summary:
                          "Benchmarking efektivitas fungsi pengawasan legislatif di tingkat regional untuk meningkatkan akuntabilitas publik.",
                      imageUrl:
                          "https://images.unsplash.com/photo-1434030216411-0b793f4b4173?q=80&w=400&auto=format&fit=crop",
                      to: "/beranda",
                  },
              ],
    };
});

// Kartu Politik untuk layout 4 kolom: berita utama + 3 berita lain.
const politikCards = computed(() =>
    [politikData.value.lead, ...(politikData.value.items || [])]
        .filter(Boolean)
        .slice(0, 4)
        .map((item) => ({
            ...item,
            displayKicker: getSectionCardKicker(item.kicker || item.category, [
                "politik",
            ]),
        })),
);

const hukumItems = computed(() => {
    const items = props.sections?.hukum?.items;
    const rawItems =
        items && items.length > 0
            ? items
            : [
                  {
                      title: "Pembaruan KUHP Nasional: Standardisasi Penilaian Risiko Pidana Korporasi",
                      kicker: "PIDANA KORPORASI",
                      publishedAt: new Date().toISOString(),
                      summary:
                          "Pedoman operasional kepatuhan bagi organ perseroan guna memitigasi risiko delik korporasi pasca berlakunya KUHP baru.",
                      imageUrl:
                          "https://images.unsplash.com/photo-1589829545856-d10d557cf95f?q=80&w=800&auto=format&fit=crop",
                      to: "/beranda",
                  },
                  {
                      title: "Yurisprudensi Mahkamah Agung tentang Batasan Tanggung Jawab Direksi",
                      kicker: "YURISPRUDENSI",
                      publishedAt: new Date(
                          Date.now() - 86400000,
                      ).toISOString(),
                      summary:
                          "Analisis doktrin Business Judgment Rule dalam putusan perdata mutakhir yang memperkuat perlindungan itikad baik direksi.",
                      imageUrl:
                          "https://images.unsplash.com/photo-1505664194779-8beaceb93744?q=80&w=800&auto=format&fit=crop",
                      to: "/beranda",
                  },
                  {
                      title: "Pelacakan RUU Perampasan Aset: Harmonisasi Mekanisme Non-Conviction",
                      kicker: "LEGISLASI TRACKER",
                      publishedAt: new Date(
                          Date.now() - 172800000,
                      ).toISOString(),
                      summary:
                          "Mekanisme non-conviction based asset forfeiture ditinjau dari prinsip perlindungan hak kepemilikan dan hukum acara peradilan.",
                      imageUrl:
                          "https://images.unsplash.com/photo-1453728013993-6d66e9c9123a?q=80&w=800&auto=format&fit=crop",
                      to: "/beranda",
                  },
                  {
                      title: "Kepatuhan Regulasi ESG & Audit Lingkungan: Kewajiban Pelaporan Emiten 2026",
                      kicker: "KEPATUHAN TATA KELOLA",
                      publishedAt: new Date(
                          Date.now() - 259200000,
                      ).toISOString(),
                      summary:
                          "Regulator pertegas sanksi administratif bagi keterlambatan pengungkapan jejak karbon dan dampak sosial operasional industri.",
                      imageUrl:
                          "https://images.unsplash.com/photo-1497366216548-37526070297c?q=80&w=800&auto=format&fit=crop",
                      to: "/beranda",
                  },
                  {
                      title: "Evaluasi Reformasi Peradilan Niaga dalam Penyelesaian Sengketa Investasi",
                      kicker: "PERADILAN NIAGA",
                      publishedAt: new Date(
                          Date.now() - 345600000,
                      ).toISOString(),
                      summary:
                          "Modernisasi mekanisme eksekusi putusan niaga untuk memperkuat kepastian hukum iklim investasi nasional.",
                      imageUrl:
                          "https://images.unsplash.com/photo-1589391886645-d51941baf7fb?q=80&w=800&auto=format&fit=crop",
                      to: "/beranda",
                  },
                  {
                      title: "Harmonisasi Sanksi Administratif dan Pidana Sektor Sumber Daya Alam",
                      kicker: "PENEGAKAN HUKUM",
                      publishedAt: new Date(
                          Date.now() - 432000000,
                      ).toISOString(),
                      summary:
                          "Sinkronisasi kewenangan penindakan lintas kementerian guna mempercepat pemulihan kerugian negara dan lingkungan.",
                      imageUrl:
                          "https://images.unsplash.com/photo-1479142506502-19b3a3b7ff33?q=80&w=800&auto=format&fit=crop",
                      to: "/beranda",
                  },
                  {
                      title: "Digitalisasi Berkas Perkara dan Transparansi Akses Putusan Pengadilan",
                      kicker: "PUTUSAN PERADILAN",
                      publishedAt: new Date(
                          Date.now() - 518400000,
                      ).toISOString(),
                      summary:
                          "Standarisasi keterbukaan dokumen peradilan mendorong akuntabilitas hakim dan kemudahan riset praktisi hukum.",
                      imageUrl:
                          "https://images.unsplash.com/photo-1521587760476-6c12a4b040da?q=80&w=800&auto=format&fit=crop",
                      to: "/beranda",
                  },
                  {
                      title: "Kepatuhan Perlindungan Data Pribadi bagi Penyelenggara Sistem Elektronik",
                      kicker: "REGULASI DIGITAL",
                      publishedAt: new Date(
                          Date.now() - 604800000,
                      ).toISOString(),
                      summary:
                          "Tantangan kesiapan tata kelola keamanan siber serta penunjukan pejabat pelindung data menjelang penerapan penuh aturan UU PDP.",
                      imageUrl:
                          "https://images.unsplash.com/photo-1563986768494-4dee2763ff3f?q=80&w=800&auto=format&fit=crop",
                      to: "/beranda",
                  },
              ];

    return rawItems.map((item) => ({
        ...item,
        displayKicker: getSectionCardKicker(item.kicker || item.category, [
            "hukum",
        ]),
    }));
});

// Hukum 3 kolom, urut terbaru dari kiri: [0..1] = kiri (2 baris), [2] = tengah (utama),
// [3..7] = kanan (maksimal 5 item). Backend memastikan artikel Top News tidak berada di slot tengah.
const hukumLeft = computed(() => hukumItems.value.slice(0, 2));
const hukumLead = computed(() => hukumItems.value[2] || null);
const hukumRight = computed(() => hukumItems.value.slice(3, 8));

const defaultKebijakanCards = [
    {
        title: "Kebijakan Fiskal Hijau: Skema Insentif Pajak & Transisi Energi Bersih 2026",
        kicker: "ANALISIS FISKAL",
        category: "Kebijakan",
        summary:
            "Pemerintah mematangkan peta jalan insentif perpajakan bagi industri pelopor energi baru terbarukan sembari mempersiapkan pemberlakuan tarif pajak karbon secara bertahap.",
        imageUrl:
            "https://images.unsplash.com/photo-1473341304170-971dccb5ac1e?q=80&w=600&auto=format&fit=crop",
        publishedAt: new Date().toISOString(),
        author: { name: "Dr. Hendra Wijaya", role: "Dewan Pakar Fiskal ISF" },
        to: "/beranda",
    },
    {
        title: "Pemetaan Dampak Regulasi Moneter & Suku Bunga Sektoral",
        kicker: "DAMPAK REGULASI",
        category: "Kebijakan",
        summary:
            "Ketahanan rasio kecukupan modal perbankan dan efisiensi beban pinjaman modal kerja industri berorientasi ekspor.",
        imageUrl:
            "https://images.unsplash.com/photo-1590283603385-17ffb3a7f29f?q=80&w=600&auto=format&fit=crop",
        publishedAt: new Date(Date.now() - 86400000).toISOString(),
        author: { name: "Tim Riset Kebijakan", role: "Analis Makroekonomi" },
        to: "/beranda",
    },
    {
        title: "Rekomendasi Kebijakan: Akselerasi Deregulasi Perizinan Berbasis Risiko",
        kicker: "POLICY BRIEF",
        category: "Kebijakan",
        summary:
            "Kepastian regulasi dan simplifikasi birokrasi digital adalah pilar fundamental untuk mendongkrak daya saing investasi Indonesia.",
        imageUrl:
            "https://images.unsplash.com/photo-1451187580459-43490279c0fa?q=80&w=600&auto=format&fit=crop",
        publishedAt: new Date(Date.now() - 172800000).toISOString(),
        author: {
            name: "Prof. Siti Rahmawati",
            role: "Ketua Tim Kajian Deregulasi ISF",
        },
        to: "/beranda",
    },
    {
        title: "Harmonisasi Belanja Pusat & Transfer Daerah: Penguatan Fiskal 2026",
        kicker: "KEBIJAKAN FISKAL",
        category: "Kebijakan",
        summary:
            "Pemerintah mempercepat konsolidasi transfer ke daerah guna menjaga sinkronisasi target pembangunan nasional dan stabilitas moneter.",
        imageUrl:
            "https://images.unsplash.com/photo-1486406146926-c627a92ad1ab?q=80&w=600&auto=format&fit=crop",
        publishedAt: new Date(Date.now() - 259200000).toISOString(),
        author: { name: "Analis Kebijakan Publik", role: "Dewan Riset ISF" },
        to: "/beranda",
    },
];

const kebijakanCards = computed(() => {
    const sec = props.sections?.kebijakan || {};
    let list = defaultKebijakanCards;

    if (Array.isArray(sec.items) && sec.items.length >= 4) {
        list = sec.items.slice(0, 4);
    } else if (Array.isArray(sec.items) && sec.items.length > 0) {
        list = [...sec.items];
        while (list.length < 4) {
            list.push(defaultKebijakanCards[list.length]);
        }
    } else if (sec.lead) {
        list = [sec.lead];
        if (sec.impact) list.push(sec.impact);
        if (sec.brief) list.push(sec.brief);
        while (list.length < 4) {
            list.push(defaultKebijakanCards[list.length]);
        }
    }

    return list.map((item) => ({
        ...item,
        displayKicker: getSectionCardKicker(item.kicker || item.category, [
            "kebijakan publik",
            "kebijakan",
        ]),
    }));
});

const kebijakanData = computed(() => {
    const sec = props.sections?.kebijakan || {};
    return {
        lead: sec.lead || {
            title: "Kebijakan Fiskal Hijau: Skema Insentif Pajak & Transisi Energi Bersih 2026",
            kicker: "ANALISIS FISKAL",
            category: "Kebijakan",
            summary:
                "Pemerintah mematangkan peta jalan insentif perpajakan bagi industri pelopor energi baru terbarukan sembari mempersiapkan pemberlakuan tarif pajak karbon secara bertahap.",
            imageUrl:
                "https://images.unsplash.com/photo-1473341304170-971dccb5ac1e?q=80&w=1000&auto=format&fit=crop",
            publishedAt: new Date().toISOString(),
            author: "Dr. Hendra Wijaya, Dewan Pakar Fiskal ISF",
            to: "/beranda",
        },
        impact: sec.impact || {
            title: "Pemetaan Dampak Regulasi Moneter & Suku Bunga Sektoral",
            kicker: "DAMPAK REGULASI",
            publishedAt: new Date(Date.now() - 86400000).toISOString(),
            keyPoints: [
                "Likuiditas Perbankan: Ketahanan rasio kecukupan modal menghadapi volatilitas pasar global.",
                "Sektor Riil & Manufaktur: Efisiensi beban pinjaman modal kerja industri berorientasi ekspor.",
                "Iklim Investasi Domestik: Dampak stabilisasi nilai tukar terhadap arus penanaman modal asing.",
            ],
            to: "/beranda",
        },
        brief: sec.brief || {
            title: "Rekomendasi Kebijakan: Akselerasi Deregulasi Perizinan Berbasis Risiko",
            kicker: "POLICY BRIEF",
            publishedAt: new Date(Date.now() - 172800000).toISOString(),
            author: "Prof. Siti Rahmawati",
            authorRole: "Ketua Tim Kajian Deregulasi ISF",
            quote: "Kepastian regulasi dan simplifikasi birokrasi digital adalah pilar fundamental untuk mendongkrak daya saing investasi Indonesia.",
            to: "/beranda",
        },
    };
});

const VIDEO_FALLBACK_THUMBS = [
    "https://images.unsplash.com/photo-1517048676732-d65bc937f952?q=80&w=1200&auto=format&fit=crop",
    "https://images.unsplash.com/photo-1497435334941-8c899ee9e8e9?q=80&w=600&auto=format&fit=crop",
    "https://images.unsplash.com/photo-1451187580459-43490279c0fa?q=80&w=600&auto=format&fit=crop",
    "https://images.unsplash.com/photo-1590283603385-17ffb3a7f29f?q=80&w=600&auto=format&fit=crop",
    "https://images.unsplash.com/photo-1526374965328-7f61d4dc18c5?q=80&w=600&auto=format&fit=crop",
    "https://images.unsplash.com/photo-1507679799987-c73779587ccf?q=80&w=600&auto=format&fit=crop",
    "https://images.unsplash.com/photo-1551288049-bebda4e38f71?q=80&w=600&auto=format&fit=crop",
];

function extractYoutubeThumbUrl(mediaUrl) {
    if (!mediaUrl || typeof mediaUrl !== "string") return "";
    const match = mediaUrl.match(
        /(?:youtube\.com\/(?:watch\?(?:.*&)?v=|shorts\/|embed\/|live\/)|youtu\.be\/)([a-zA-Z0-9_-]{11})/,
    );
    return match ? `https://i.ytimg.com/vi/${match[1]}/hqdefault.jpg` : "";
}

function resolveVideoThumb(rawUrl, mediaUrl = "", idx = 0) {
    const clean = typeof rawUrl === "string" ? rawUrl.trim() : "";
    if (clean && !/^\/images\/isf\/ruu-[^/]+\.jpe?g$/i.test(clean)) {
        return clean;
    }
    const yt = extractYoutubeThumbUrl(mediaUrl);
    if (yt) return yt;
    return VIDEO_FALLBACK_THUMBS[idx % VIDEO_FALLBACK_THUMBS.length];
}

function onVideoThumbError(event, idx = 0) {
    const img = event?.target;
    if (!img) return;
    if (img.dataset.fallbackApplied === "1") return;
    img.dataset.fallbackApplied = "1";
    img.src = VIDEO_FALLBACK_THUMBS[idx % VIDEO_FALLBACK_THUMBS.length];
}

const videoData = computed(() => {
    const sec = props.sections?.video || {};
    const featured =
        sec.featured ||
        (props.mediaSorotan?.length
            ? {
                  id: props.mediaSorotan[0].id,
                  title: props.mediaSorotan[0].title,
                  summary:
                      props.mediaSorotan[0].summary ||
                      "Kajian mendalam pakar regulator dan praktisi terkait kepatuhan tata kelola.",
                  category:
                      props.mediaSorotan[0].category ||
                      "YouTube",
                  duration: props.mediaSorotan[0].duration || "18:45",
                  author: props.mediaSorotan[0].author || "Dewan Pakar ISF",
                  publishedAt:
                      props.mediaSorotan[0].publishedAt ||
                      props.mediaSorotan[0].published_at ||
                      new Date().toISOString(),
                  imageUrl: resolveVideoThumb(
                      props.mediaSorotan[0].imageUrl || props.mediaSorotan[0].thumbnail,
                      props.mediaSorotan[0].mediaUrl || props.mediaSorotan[0].url || props.mediaSorotan[0].link,
                      0,
                  ),
                  to:
                      props.mediaSorotan[0].to && String(props.mediaSorotan[0].to).startsWith("/media/")
                          ? props.mediaSorotan[0].to
                          : props.mediaSorotan[0].id
                            ? `/media/${props.mediaSorotan[0].id}`
                            : props.mediaSorotan[0].to || props.mediaSorotan[0].url || props.mediaSorotan[0].link || "#",
              }
            : {
                  id: 1,
                  title: "Diskusi Panel: Transformasi Digital dan Kepatuhan Regulasi Perbankan",
                  summary:
                      "Kajian mendalam regulator dan praktisi perbankan terkait kepatuhan tata kelola AI, perlindungan privasi data nasabah, dan kesiapan sistem pembayaran nasional.",
                  category: "Diskusi Strategis",
                  duration: "18:45",
                  author: "Dewan Pakar Ekonomi & Regulasi ISF",
                  publishedAt: new Date().toISOString(),
                  imageUrl: VIDEO_FALLBACK_THUMBS[0],
                  to: "/media/1",
              });

    const playlist = sec.playlist?.length
        ? sec.playlist
        : props.mediaSorotan?.length > 1
          ? props.mediaSorotan.slice(1, 7).map((m, idx) => ({
                id: m.id,
                title: m.title,
                category: m.category || "YouTube",
                duration:
                    m.duration ||
                    (idx === 0 ? "08:20" : idx === 1 ? "12:15" : "05:40"),
                author: m.author || "Redaksi ISF",
                publishedAt:
                    m.publishedAt || m.published_at || new Date().toISOString(),
                imageUrl: resolveVideoThumb(
                    m.imageUrl || m.thumbnail,
                    m.mediaUrl || m.url || m.link,
                    idx + 1,
                ),
                to:
                    m.to && String(m.to).startsWith("/media/")
                        ? m.to
                        : m.id
                          ? `/media/${m.id}`
                          : m.to || m.url || m.link || "#",
            }))
          : [
                {
                    id: 2,
                    title: "Sorotan Kilat: Implikasi Regulasi Transisi Energi Terbarukan bagi Industri",
                    category: "Video Analisis",
                    duration: "08:20",
                    author: "Divisi Riset ISF",
                    publishedAt: new Date(Date.now() - 172800000).toISOString(),
                    imageUrl: VIDEO_FALLBACK_THUMBS[1],
                    to: "/media/2",
                },
                {
                    id: 3,
                    title: "Kupas Tuntas: RUU Perampasan Aset dan Efek Jeranya bagi Koruptor",
                    category: "Wawancara Eksklusif",
                    duration: "14:10",
                    author: "Dewan Pakar Hukum ISF",
                    publishedAt: new Date(Date.now() - 345600000).toISOString(),
                    imageUrl: VIDEO_FALLBACK_THUMBS[2],
                    to: "/media/3",
                },
                {
                    id: 4,
                    title: "Briefing Redaksi: Tinjauan Ketahanan Moneter & Kebijakan Likuiditas",
                    category: "Editorial Briefing",
                    duration: "06:45",
                    author: "Redaksi ISF",
                    publishedAt: new Date(Date.now() - 432000000).toISOString(),
                    imageUrl: VIDEO_FALLBACK_THUMBS[3],
                    to: "/media/4",
                },
                {
                    id: 5,
                    title: "Bedah Kebijakan: Strategi Ketahanan Pangan dan Stabilitas Harga Komoditas",
                    category: "Video Analisis",
                    duration: "10:15",
                    author: "Divisi Ekonomi ISF",
                    publishedAt: new Date(Date.now() - 518400000).toISOString(),
                    imageUrl: VIDEO_FALLBACK_THUMBS[4],
                    to: "/media/5",
                },
                {
                    id: 6,
                    title: "Forum Strategis: Tata Kelola Mineral Kritis dan Hilirisasi Industri 2026",
                    category: "Investigasi Khusus",
                    duration: "11:30",
                    author: "Tim Riset Industri ISF",
                    publishedAt: new Date(Date.now() - 604800000).toISOString(),
                    imageUrl: VIDEO_FALLBACK_THUMBS[5],
                    to: "/media/6",
                },
                {
                    id: 7,
                    title: "Catatan Hukum: Evaluasi Penerapan KUHP Nasional di Tahun Pertama",
                    category: "Briefing Hukum",
                    duration: "09:10",
                    author: "Dewan Pakar Hukum ISF",
                    publishedAt: new Date(Date.now() - 691200000).toISOString(),
                    imageUrl: VIDEO_FALLBACK_THUMBS[6],
                    to: "/media/7",
                },
            ];

    const videoAliases = [
        "multimedia & video investigatif",
        "multimedia",
        "video",
    ];
    return {
        featured: {
            ...featured,
            imageUrl: resolveVideoThumb(featured.imageUrl || featured.thumbnail, featured.to, 0),
            displayCategory: getSectionCardKicker(
                featured.category || "Video Utama",
                videoAliases,
            ),
        },
        playlist: playlist.slice(0, 6).map((item, idx) => ({
            ...item,
            imageUrl: resolveVideoThumb(item.imageUrl || item.thumbnail, item.to, idx + 1),
            displayCategory: getSectionCardKicker(item.category, videoAliases),
        })),
    };
});
</script>

<template>
    <div class="isf-full-layer-sections">
        <!-- =================================================================== -->
        <!-- PILAR 1: POLITIK & PARLEMEN (EU Reporter 60/40 Split)              -->
        <!-- =================================================================== -->
        <section
            v-if="visibility?.politik !== false"
            aria-labelledby="section-politik"
            class="isf-full-layer-section isf-full-layer-section--accent"
        >
            <SectionHeading
                id="section-politik"
                :title="sections?.politik?.title || 'Politik'"
                size="lg"
                :class="cellPad"
            >
                <template #action>
                    <IsfLink
                        :to="sections?.politik?.to || '/artikel/politik'"
                        :class="[
                            linkClass,
                            'font-ui text-[12px] font-bold uppercase tracking-[0.12em] text-isf-red hover:text-isf-red-dark whitespace-nowrap',
                        ]"
                    >
                        Lihat semua
                    </IsfLink>
                </template>
            </SectionHeading>

            <!-- Mobile: list seperti tab Latest | Desktop: Layout 4 kolom bergaris -->
            <div
                class="divide-y divide-neutral-300 lg:divide-y-0 lg:grid lg:grid-cols-4"
            >
                <article
                    v-for="(item, idx) in politikCards"
                    :key="item.id || item.title || idx"
                    :class="fourColCardClass"
                >
                    <IsfLink
                        :to="item.to || '#'"
                        :class="[linkClass, 'block w-20 shrink-0 overflow-hidden lg:w-full']"
                    >
                        <ImagePlaceholder
                            :label="item.title"
                            :src="item.imageUrl || ''"
                            aspect="photo"
                            bare
                            :priority="idx === 0"
                            class="[&_img]:max-lg:aspect-square [&>div]:max-lg:aspect-square"
                        />
                    </IsfLink>
                    <div class="min-w-0 flex-1 flex flex-col lg:w-full">
                        <span
                            v-if="item.displayKicker"
                            class="isf-kicker isf-kicker--compact lg:text-[10px] block leading-none lg:mt-2.5"
                            >{{ item.displayKicker }}</span
                        >
                        <h3
                            :class="[
                                'isf-headline line-clamp-3 text-[17px] leading-[1.18] group-hover:text-isf-red lg:line-clamp-none lg:text-[18px] lg:leading-[1.18] xl:text-[19px]',
                                item.displayKicker
                                    ? 'mt-0.5 lg:mt-1'
                                    : 'lg:mt-2.5',
                            ]"
                        >
                            <IsfLink :to="item.to || '#'" :class="linkClass">
                                {{ item.title }}
                            </IsfLink>
                        </h3>
                        <SosokTerkaitLinks
                            :items="item.relatedTokoh"
                            variant="compact"
                            :max-items="2"
                            class="hidden lg:flex mt-1.5"
                        />
                        <div
                            class="isf-byline isf-byline--compact mt-2.5 lg:mt-auto lg:pt-2.5 flex flex-wrap items-center justify-between gap-x-2 gap-y-0.5 text-neutral-600"
                        >
                            <span
                                class="max-w-full truncate font-semibold text-neutral-700"
                            >
                                {{ getAuthorName(item) }}
                            </span>
                            <div class="flex items-center gap-1.5 shrink-0">
                                <time :datetime="item.publishedAt" class="isf-date shrink-0 font-semibold text-neutral-600">
                                    {{ formatDate(item.publishedAt) }}
                                </time>
                                <SosokTerkaitLinks
                                    :items="item.relatedTokoh"
                                    mode="icon"
                                    class="lg:hidden"
                                />
                                <CardSaveLikeActions
                                    item-type="artikel"
                                    :item-id="item.id"
                                    :item-slug="item.slug"
                                    :item-to="item.to"
                                    size="xs"
                                />
                            </div>
                        </div>
                    </div>
                </article>
            </div>
        </section>

        <!-- =================================================================== -->
        <!-- PILAR 2: HUKUM (3 kolom 23/54/23, urut terbaru: kiri 2 → tengah 1 → kanan 4) -->
        <!-- =================================================================== -->
        <section
            v-if="visibility?.hukum !== false"
            aria-labelledby="section-hukum"
            class="isf-full-layer-section isf-full-layer-section--navy isf-full-layer-section--accent"
        >
            <SectionHeading
                id="section-hukum"
                :title="sections?.hukum?.title || 'Hukum'"
                size="lg"
                :class="cellPad"
            >
                <template #action>
                    <IsfLink
                        :to="sections?.hukum?.to || '/artikel/hukum'"
                        :class="[
                            linkClass,
                            'font-ui text-[12px] font-bold uppercase tracking-[0.12em] text-isf-red hover:text-isf-red-dark whitespace-nowrap',
                        ]"
                    >
                        Lihat semua
                    </IsfLink>
                </template>
            </SectionHeading>

            <!-- Grid = modul ISF Insight / Top News / Media Sorotan (23 / 54 / 23).
                 Mobile: utama → kanan → kiri (urutan sama dengan modul tersebut). -->
            <div
                class="grid grid-cols-1 lg:grid-cols-[minmax(0,23fr)_minmax(0,54fr)_minmax(0,23fr)]"
            >
                <!-- TENGAH: berita utama (penuh) -->
                <article
                    v-if="hukumLead"
                    :class="[
                        'isf-card-hover order-1 min-w-0 px-3 py-3.5 lg:order-2 lg:border-x lg:border-neutral-300 lg:py-4',
                        cellPad,
                    ]"
                >
                    <!-- Teks di dalam gambar (= kartu Infografik Terbaru) -->
                    <div v-if="hukumLead.imageUrl" class="relative min-w-0">
                        <CardSaveLikeActions
                            item-type="artikel"
                            :item-id="hukumLead.id"
                            :item-slug="hukumLead.slug"
                            :item-to="hukumLead.to"
                            size="xs"
                            variant="dark"
                            class="absolute top-2.5 right-2.5 z-10"
                        />
                        <IsfLink
                            :to="hukumLead.to || '#'"
                            :class="[
                                linkClass,
                                'group relative block min-w-0 overflow-hidden bg-isf-navy',
                            ]"
                        ><ImagePlaceholder
                            :label="hukumLead.title"
                            :src="hukumLead.imageUrl"
                            aspect="photo"
                            bare
                            priority
                            class="transition-transform duration-500 group-hover:scale-[1.03]"
                        />
                        <div
                            class="pointer-events-none absolute inset-0 flex flex-col justify-end overflow-hidden bg-gradient-to-t from-black/90 via-black/45 to-transparent p-4 sm:p-5"
                        >
                            <span
                                v-if="hukumLead.displayKicker"
                                class="isf-kicker block leading-none !text-[#f87171]"
                            >
                                {{ hukumLead.displayKicker }}
                            </span>
                            <h3
                                :class="[
                                    'isf-headline font-zilla-slab text-[24px] leading-[1.08] !text-white sm:text-[30px] xl:text-[34px]',
                                    hukumLead.displayKicker ? 'mt-1' : '',
                                ]"
                            >
                                {{ hukumLead.title }}
                            </h3>
                            <time
                                v-if="hukumLead.publishedAt"
                                :datetime="hukumLead.publishedAt"
                                class="isf-byline isf-date mt-1.5 block !text-neutral-200"
                            >
                                {{ formatDate(hukumLead.publishedAt) }}
                            </time>
                        </div></IsfLink>
                    </div>
                    <template v-else>
                        <span
                            v-if="hukumLead.displayKicker"
                            class="isf-kicker block leading-none text-isf-red"
                            >{{ hukumLead.displayKicker }}</span
                        >
                        <h3
                            :class="[
                                'isf-headline font-zilla-slab text-[24px] leading-[1.08] sm:text-[30px] xl:text-[34px]',
                                hukumLead.displayKicker ? 'mt-1' : '',
                            ]"
                        >
                            <IsfLink
                                :to="hukumLead.to || '#'"
                                :class="[linkClass, 'hover:text-isf-red']"
                            >
                                {{ hukumLead.title }}
                            </IsfLink>
                        </h3>
                        <div class="mt-2 flex items-center justify-between gap-2 border-t border-neutral-200 pt-1.5">
                            <time
                                v-if="hukumLead.publishedAt"
                                :datetime="hukumLead.publishedAt"
                                class="isf-byline isf-date block"
                            >
                                {{ formatDate(hukumLead.publishedAt) }}
                            </time>
                            <CardSaveLikeActions
                                item-type="artikel"
                                :item-id="hukumLead.id"
                                :item-slug="hukumLead.slug"
                                :item-to="hukumLead.to"
                                size="xs"
                            />
                        </div>
                    </template>
                </article>

                <!-- KANAN: 5-6 baris (flex-col rapat dengan garis pemisah jelas di antara setiap kartu) -->
                <div
                    v-if="hukumRight.length"
                    class="order-2 flex flex-col min-w-0 border-t border-white/15 lg:order-3 lg:border-t-0"
                >
                    <article
                        v-for="(item, idx) in hukumRight"
                        :key="item.id || idx"
                        :class="[
                            'isf-card-hover group px-3 py-2.5 border-b border-white/15 last:border-b-0 lg:py-3',
                            cellPad,
                        ]"
                    >
                        <div
                            :class="
                                item.imageUrl
                                    ? 'flex items-start gap-3 lg:grid lg:grid-cols-[4.5rem_minmax(0,1fr)] lg:items-start lg:gap-3'
                                    : 'flex items-start gap-3 lg:block'
                            "
                        >
                            <div
                                :class="[
                                    'w-20 shrink-0 aspect-square overflow-hidden lg:w-auto',
                                    !item.imageUrl ? 'lg:hidden' : '',
                                ]"
                            >
                                <ImagePlaceholder
                                    :label="item.title"
                                    :src="item.imageUrl || ''"
                                    aspect="square"
                                    bare
                                />
                            </div>
                            <div class="min-w-0 flex-1 flex flex-col">
                                <span
                                    v-if="item.displayKicker"
                                    class="isf-kicker isf-kicker--compact lg:text-[10px] block leading-none text-isf-red"
                                    >{{ item.displayKicker }}</span
                                >
                                <h3
                                    :class="[
                                        'isf-headline line-clamp-3 text-[15px] leading-snug sm:text-[16px] lg:line-clamp-none lg:text-[14px]',
                                        item.displayKicker ? 'mt-0.5 lg:mt-1' : '',
                                    ]"
                                >
                                    <IsfLink
                                        :to="item.to || '#'"
                                        :class="[
                                            linkClass,
                                            'hover:text-isf-red',
                                        ]"
                                    >
                                        {{ item.title }}
                                    </IsfLink>
                                </h3>
                                <div class="mt-2 flex flex-wrap items-center justify-between gap-x-2 gap-y-0.5">
                                    <time
                                        :datetime="item.publishedAt"
                                        class="isf-byline isf-date block"
                                    >
                                        {{ formatDate(item.publishedAt) }}
                                    </time>
                                    <div class="flex items-center gap-1.5 shrink-0">
                                        <CardSaveLikeActions
                                            item-type="artikel"
                                            :item-id="item.id"
                                            :item-slug="item.slug"
                                            :item-to="item.to"
                                            size="xs"
                                        />
                                    </div>
                                </div>
                            </div>
                        </div>
                    </article>
                </div>

                <!-- KIRI: 2 baris (Mobile: list 1 kolom kotak/persegi; Desktop: overlay tanpa description) -->
                <div
                    v-if="hukumLeft.length"
                    class="order-3 flex flex-col divide-y divide-neutral-300 min-w-0 border-t border-neutral-300 lg:divide-y-0 lg:order-1 lg:border-t-0"
                >
                    <article
                        v-for="(item, idx) in hukumLeft"
                        :key="item.id || idx"
                        :class="[
                            'isf-card-hover group px-3 py-2.5 lg:border-b lg:border-neutral-300 lg:last:border-b-0 lg:py-3.5',
                            cellPad,
                        ]"
                    >
                        <!-- Mobile (< lg): list dengan thumbnail kotak di kiri, judul + tanggal di kanan -->
                        <div class="flex items-start gap-3 lg:hidden">
                            <IsfLink
                                :to="item.to || '#'"
                                :class="[
                                    linkClass,
                                    'block w-20 shrink-0 aspect-square overflow-hidden',
                                ]"
                            >
                                <ImagePlaceholder
                                    :label="item.title"
                                    :src="item.imageUrl || ''"
                                    aspect="square"
                                    bare
                                />
                            </IsfLink>
                            <div class="min-w-0 flex-1 flex flex-col">
                                <span
                                    v-if="item.displayKicker"
                                    class="isf-kicker isf-kicker--compact block leading-none text-isf-red"
                                    >{{ item.displayKicker }}</span
                                >
                                <h3
                                    :class="[
                                        'isf-headline line-clamp-3 text-[17px] leading-[1.18] sm:text-[18px]',
                                        item.displayKicker ? 'mt-0.5' : '',
                                    ]"
                                >
                                    <IsfLink
                                        :to="item.to || '#'"
                                        :class="[
                                            linkClass,
                                            'hover:text-isf-red',
                                        ]"
                                    >
                                        {{ item.title }}
                                    </IsfLink>
                                </h3>
                                <div class="mt-2 flex flex-wrap items-center justify-between gap-x-2 gap-y-0.5">
                                    <time
                                        :datetime="item.publishedAt"
                                        class="isf-byline isf-date block"
                                    >
                                        {{ formatDate(item.publishedAt) }}
                                    </time>
                                    <div class="flex items-center gap-1.5 shrink-0">
                                        <CardSaveLikeActions
                                            item-type="artikel"
                                            :item-id="item.id"
                                            :item-slug="item.slug"
                                            :item-to="item.to"
                                            size="xs"
                                        />
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Desktop (lg+): Teks di dalam gambar tanpa description, tanggal di bawah judul -->
                        <div class="hidden lg:block relative">
                            <template v-if="item.imageUrl">
                                <CardSaveLikeActions
                                    item-type="artikel"
                                    :item-id="item.id"
                                    :item-slug="item.slug"
                                    :item-to="item.to"
                                    size="xs"
                                    variant="dark"
                                    class="absolute top-2 right-2 z-10"
                                />
                                <IsfLink
                                    :to="item.to || '#'"
                                    :class="[
                                        linkClass,
                                        'group relative block min-w-0 overflow-hidden bg-isf-navy',
                                    ]"
                                    ><ImagePlaceholder
                                        :label="item.title"
                                        :src="item.imageUrl"
                                        aspect="card"
                                        bare
                                        class="transition-transform duration-500 group-hover:scale-[1.03]"
                                    />
                                    <div
                                        class="pointer-events-none absolute inset-0 flex flex-col justify-end overflow-hidden bg-gradient-to-t from-black/90 via-black/55 to-transparent p-3 xl:p-4"
                                    >
                                        <span
                                            v-if="item.displayKicker"
                                            class="isf-kicker block leading-none !text-[#f87171]"
                                        >
                                            {{ item.displayKicker }}
                                        </span>
                                        <h3
                                            :class="[
                                                'isf-headline text-[17px] leading-[1.15] !text-white line-clamp-3 xl:text-[19px]',
                                                item.displayKicker ? 'mt-0.5' : '',
                                            ]"
                                        >
                                            {{ item.title }}
                                        </h3>
                                        <time
                                            v-if="item.publishedAt"
                                            :datetime="item.publishedAt"
                                            class="isf-byline isf-date mt-1 block !text-neutral-200"
                                        >
                                            {{ formatDate(item.publishedAt) }}
                                        </time>
                                    </div></IsfLink
                                >
                            </template>
                            <template v-else>
                                <span
                                    v-if="item.displayKicker"
                                    class="isf-kicker text-isf-red"
                                    >{{ item.displayKicker }}</span
                                >
                                <h3
                                    :class="[
                                        'isf-headline text-[17px] leading-[1.16] xl:text-[19px]',
                                        item.displayKicker ? 'mt-0.5' : '',
                                    ]"
                                >
                                    <IsfLink
                                        :to="item.to || '#'"
                                        :class="[
                                            linkClass,
                                            'hover:text-isf-red',
                                        ]"
                                    >
                                        {{ item.title }}
                                    </IsfLink>
                                </h3>
                                <time
                                    v-if="item.publishedAt"
                                    :datetime="item.publishedAt"
                                    class="isf-byline isf-date mt-2.5 block border-t border-neutral-200 pt-1.5"
                                >
                                    {{ formatDate(item.publishedAt) }}
                                </time>
                            </template>
                        </div>
                    </article>
                </div>
            </div>
        </section>

        <!-- =================================================================== -->
        <!-- PILAR 3: KEBIJAKAN PUBLIK (EU Reporter 3-Column Ruled Feature)      -->
        <!-- =================================================================== -->
        <section
            v-if="visibility?.kebijakan !== false"
            aria-labelledby="section-kebijakan"
            class="isf-full-layer-section isf-full-layer-section--accent"
        >
            <SectionHeading
                id="section-kebijakan"
                :title="sections?.kebijakan?.title || 'Kebijakan Publik'"
                size="lg"
                :class="cellPad"
            >
                <template #action>
                    <IsfLink
                        :to="sections?.kebijakan?.to || '/artikel/kebijakan'"
                        :class="[
                            linkClass,
                            'font-ui text-[12px] font-bold uppercase tracking-[0.12em] text-isf-red hover:text-isf-red-dark whitespace-nowrap',
                        ]"
                    >
                        Lihat semua
                    </IsfLink>
                </template>
            </SectionHeading>

            <!-- Mobile: list seperti tab Latest | Desktop: Layout 4 kolom bergaris -->
            <div
                class="divide-y divide-neutral-300 lg:divide-y-0 lg:grid lg:grid-cols-4"
            >
                <article
                    v-for="(item, idx) in kebijakanCards"
                    :key="item.id || item.title || idx"
                    :class="fourColCardClass"
                >
                    <IsfLink
                        :to="item.to || '#'"
                        :class="[linkClass, 'block w-20 shrink-0 overflow-hidden lg:w-full']"
                    >
                        <ImagePlaceholder
                            :label="item.title"
                            :src="item.imageUrl || ''"
                            aspect="photo"
                            bare
                            :priority="idx === 0"
                            class="[&_img]:max-lg:aspect-square [&>div]:max-lg:aspect-square"
                        />
                    </IsfLink>
                    <div class="min-w-0 flex-1 flex flex-col lg:w-full">
                        <span
                            v-if="item.displayKicker"
                            class="isf-kicker isf-kicker--compact lg:text-[10px] block leading-none lg:mt-2.5 text-isf-red"
                            >{{ item.displayKicker }}</span
                        >
                        <h3
                            :class="[
                                'isf-headline line-clamp-3 text-[17px] leading-[1.18] group-hover:text-isf-red lg:line-clamp-none lg:text-[18px] lg:leading-[1.18] xl:text-[19px]',
                                item.displayKicker
                                    ? 'mt-0.5 lg:mt-1'
                                    : 'lg:mt-2.5',
                            ]"
                        >
                            <IsfLink :to="item.to || '#'" :class="linkClass">
                                {{ item.title }}
                            </IsfLink>
                        </h3>
                        <SosokTerkaitLinks
                            :items="item.relatedTokoh"
                            variant="compact"
                            :max-items="2"
                            class="hidden lg:flex mt-1.5"
                        />
                        <div
                            class="isf-byline isf-byline--compact mt-2.5 lg:mt-auto lg:pt-2.5 flex flex-wrap items-center justify-between gap-x-2 gap-y-0.5 text-neutral-600"
                        >
                            <span
                                class="max-w-full truncate font-semibold text-neutral-700"
                            >
                                {{ getAuthorName(item) }}
                            </span>
                            <div class="flex items-center gap-1.5 shrink-0">
                                <time :datetime="item.publishedAt" class="isf-date shrink-0 font-semibold text-neutral-600">
                                    {{ formatDate(item.publishedAt) }}
                                </time>
                                <SosokTerkaitLinks
                                    :items="item.relatedTokoh"
                                    mode="icon"
                                    class="lg:hidden"
                                />
                                <CardSaveLikeActions
                                    item-type="artikel"
                                    :item-id="item.id"
                                    :item-slug="item.slug"
                                    :item-to="item.to"
                                    size="xs"
                                />
                            </div>
                        </div>
                    </div>
                </article>
            </div>
        </section>

        <!-- =================================================================== -->
        <!-- PILAR 4: MULTIMEDIA & VIDEO INVESTIGATIF (ISF Navy Editorial Band)   -->
        <!-- =================================================================== -->
        <section
            v-if="visibility?.video !== false"
            aria-labelledby="section-video"
            class="isf-full-layer-section isf-full-layer-section--video isf-full-layer-section--accent text-white"
        >
            <div
                :class="[
                    'isf-col-head--section border-b border-white/10 flex items-center justify-between gap-3',
                    cellPad,
                ]"
            >
                <div class="flex min-w-0 items-center">
                    <h2 id="section-video" class="isf-label isf-label--section">
                        Multimedia &amp; Video Investigatif
                    </h2>
                </div>
                <IsfLink
                    to="/media"
                    :class="[
                        linkClass,
                        'font-ui text-[12px] font-bold uppercase tracking-[0.12em] text-isf-red hover:text-red-400 transition-colors whitespace-nowrap shrink-0',
                    ]"
                >
                    Lihat semua
                </IsfLink>
            </div>

            <div
                class="grid grid-cols-1 lg:grid-cols-12 divide-y lg:divide-y-0 lg:divide-x divide-white/10"
            >
                <!-- Sisi Kiri: Featured Video Showcase (7 cols di lg, 8 cols di xl) -->
                <article
                    class="isf-card-hover lg:col-span-7 xl:col-span-8 py-4 lg:py-6 flex flex-col justify-between"
                    :class="cellPad"
                >
                    <IsfLink
                        :to="videoData.featured.to || '#'"
                        :class="[linkClass, 'group block']"
                    >
                        <div
                            class="relative overflow-hidden aspect-video bg-neutral-950 shadow-sm"
                        >
                            <img
                                :src="videoData.featured.imageUrl"
                                alt=""
                                aria-hidden="true"
                                class="absolute inset-0 w-full h-full object-cover blur-xl scale-110 opacity-40 pointer-events-none select-none"
                                loading="lazy"
                            />
                            <img
                                :src="videoData.featured.imageUrl"
                                :alt="videoData.featured.title"
                                class="relative z-10 w-full h-full object-contain group-hover:scale-105 transition-transform duration-500"
                                loading="lazy"
                                @error="(e) => onVideoThumbError(e, 0)"
                            />
                            <div
                                class="absolute inset-0 z-10 bg-gradient-to-t from-black/70 via-transparent to-transparent pointer-events-none"
                            />
                            <div
                                class="absolute bottom-2.5 right-2.5 z-20 bg-black/80 text-white text-[10px] font-bold px-2 py-0.5 rounded font-ui"
                            >
                                {{ videoData.featured.duration || "18:45" }}
                            </div>
                            <div
                                v-if="videoData.featured.displayCategory"
                                class="absolute top-2.5 left-2.5 z-20 bg-isf-red text-white text-[10px] font-bold uppercase tracking-wider px-2 py-0.5 rounded font-ui"
                            >
                                {{ videoData.featured.displayCategory }}
                            </div>
                        </div>

                        <h3
                            class="font-headline mt-2.5 lg:mt-3.5 text-[22px] sm:text-[26px] leading-tight text-white group-hover:text-red-400 transition-colors"
                        >
                            {{ videoData.featured.title }}
                        </h3>

                        <div
                            class="mt-2.5 lg:mt-3.5 flex flex-wrap items-center justify-between gap-x-2 gap-y-0.5 text-[8px] font-semibold text-neutral-400 font-ui"
                        >
                            <span class="max-w-full truncate">{{
                                videoData.featured.author || "Dewan Pakar ISF"
                            }}</span>
                            <time :datetime="videoData.featured.publishedAt" class="isf-date shrink-0 font-semibold text-[8px]">{{
                                formatDate(videoData.featured.publishedAt)
                            }}</time>
                        </div>
                    </IsfLink>
                </article>

                <!-- Sisi Kanan: Video Playlist Queue (5 cols di lg, 4 cols di xl) -->
                <div
                    class="lg:col-span-5 xl:col-span-4 flex flex-col divide-y divide-white/10 py-2 lg:py-3"
                    :class="cellPad"
                >
                    <p
                        class="text-[11px] font-bold uppercase tracking-wider text-neutral-400 font-ui py-2"
                    >
                        Daftar Putar Terkait
                    </p>
                    <article
                        v-for="(item, idx) in videoData.playlist"
                        :key="item.id || idx"
                        class="isf-card-hover py-3 px-2 -mx-2 first:pt-2 last:pb-2"
                    >
                        <IsfLink
                            :to="item.to || '#'"
                            :class="[
                                linkClass,
                                'group flex gap-3.5 items-start',
                            ]"
                        >
                            <div
                                class="relative w-20 aspect-square lg:w-28 lg:aspect-video shrink-0 overflow-hidden bg-neutral-950"
                            >
                                <img
                                    :src="item.imageUrl"
                                    alt=""
                                    aria-hidden="true"
                                    class="absolute inset-0 w-full h-full object-cover blur-lg scale-110 opacity-40 pointer-events-none select-none"
                                    loading="lazy"
                                />
                                <img
                                    :src="item.imageUrl"
                                    :alt="item.title"
                                    class="relative z-10 w-full h-full object-contain group-hover:scale-105 transition-transform"
                                    loading="lazy"
                                    @error="(e) => onVideoThumbError(e, idx + 1)"
                                />
                                <div
                                    class="absolute bottom-1 right-1 z-20 bg-black/85 text-[9px] text-white px-1 py-0.2 rounded font-ui font-semibold"
                                >
                                    {{ item.duration }}
                                </div>
                            </div>
                            <div class="min-w-0 flex-1 flex flex-col">
                                <span
                                    v-if="item.displayCategory"
                                    class="text-[9px] font-bold uppercase tracking-wider text-red-400 font-ui block leading-none"
                                >
                                    {{ item.displayCategory }}
                                </span>
                                <h4
                                    :class="[
                                        'text-[15px] sm:text-[16px] lg:text-[14px] font-bold leading-snug text-white group-hover:text-red-300 transition-colors line-clamp-3',
                                        item.displayCategory ? 'mt-0.5' : '',
                                    ]"
                                >
                                    {{ item.title }}
                                </h4>
                                <time
                                    :datetime="item.publishedAt"
                                    class="isf-date font-semibold text-[8px] text-neutral-400 font-ui mt-2 lg:mt-2.5 block"
                                >
                                    {{ formatDate(item.publishedAt) }}
                                </time>
                            </div>
                        </IsfLink>
                    </article>
                </div>
            </div>
        </section>
    </div>
</template>
