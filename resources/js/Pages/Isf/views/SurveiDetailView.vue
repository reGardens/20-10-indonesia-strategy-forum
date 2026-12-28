<script setup>
/**
 * SurveiDetailView.vue — Halaman Pengisian Survei & Hasil Sementara (/survei/:slug)
 * Didesain sederhana, jelas, dan ramah pengguna segala usia dengan identitas visual ISF.
 */
import { computed, ref, watch } from "vue";
import { useRoute, useRouter, RouterLink } from "vue-router";
import {
    IconChevronRight,
    IconDownload,
    IconFileText,
    IconCheck,
    IconArrowLeft,
    IconArrowRight,
    IconClock,
    IconCircleCheck,
    IconLock,
    IconDeviceFloppy,
    IconSend,
    IconAlertCircle,
    IconChartBar,
} from "@tabler/icons-vue";
import {
    SectionHeading,
    ImagePlaceholder,
    SurveiCard,
    SurveiChart,
    TimelineMetodologi,
} from "@/Components/Isf";
import SurveyProgressBar from "@/Components/Isf/Survey/SurveyProgressBar.vue";
import SurveyQuestionScale from "@/Components/Isf/Survey/SurveyQuestionScale.vue";
import SurveyQuestionRadio from "@/Components/Isf/Survey/SurveyQuestionRadio.vue";
import SurveyQuestionCheckbox from "@/Components/Isf/Survey/SurveyQuestionCheckbox.vue";
import SurveyQuestionText from "@/Components/Isf/Survey/SurveyQuestionText.vue";
import SurveyDemographicsForm from "@/Components/Isf/Survey/SurveyDemographicsForm.vue";
import ErrorMessage from "@/Pages/Cms/components/shared/ErrorMessage.vue";
import { getSurveiDetail } from "@/api/services/isfPublicService";
import {
    saveSurveiDraft,
    submitSurvei,
} from "@/api/services/isfMemberSurveyService";
import { useIsfContent } from "@/Composables/useIsfContent";
import { useIsfSession } from "@/Composables/useIsfSession";
import { useMemberInteractions } from "@/Composables/useMemberInteractions";
import { generateSurveyReportPdf } from "@/Utils/surveyPdfGenerator";

const route = useRoute();
const router = useRouter();
const { isLoggedIn } = useIsfSession();
const { canFillSurvey, isOnlyUser, ensureLoaded: ensureInteractionsLoaded } =
    useMemberInteractions();

const canParticipateSurvey = computed(
    () =>
        data.value?.can_participate !== false &&
        canFillSurvey.value &&
        !isOnlyUser.value,
);

const sectionPad = "px-3 lg:px-4 xl:px-[30px]";
const slug = computed(() => route.params.slug);

const { data, status, load } = useIsfContent(() => getSurveiDetail(slug.value));

const survey = computed(() => data.value?.survey || null);
const relatedSurveys = computed(() => data.value?.relatedSurveys || []);
const stats = computed(
    () => data.value?.stats || { total_member_respondents: 0 },
);

// State Formulir Survei
const answers = ref({});
const demographics = ref({
    age: "",
    domicile: "",
    profession: "",
});
const currentStep = ref(1);
const isCompleted = ref(false);
const isSaving = ref(false);
const isSubmitting = ref(false);
const draftSavedExiting = ref(false);
const lastSavedAt = ref("");
const submitError = ref("");
const validationErrors = ref({});

const isPollMode = computed(() => {
    if (!survey.value) return false;
    if (survey.value.mode_survei === "research_archive") return false;
    if (survey.value.mode_survei === "member_poll") return true;
    return Boolean(survey.value.is_member_active);
});

const isDescriptionPage = computed(() => route.name === "isf-survei-detail");

const canViewResults = computed(() => {
    if (!survey.value) return false;
    if (!isPollMode.value) return true;
    if (survey.value.can_view_results === false) return false;
    return survey.value.result_visibility === "visible" || Boolean(data.value?.can_view_results);
});

const questions = computed(() =>
    (survey.value?.questions || []).map((q) => ({
        ...q,
        question: q.question || q.text || "",
        context: q.context || q.intro || "",
        scale_min_label: q.scale_min_label || q.min_label || "Sangat Tidak Setuju",
        scale_max_label: q.scale_max_label || q.max_label || "Sangat Setuju",
    })),
);
const totalQuestions = computed(() => questions.value.length);

const progressPercentage = computed(() => {
    if (isCompleted.value) return 100;
    if (totalQuestions.value === 0) return 0;

    let answered = 0;
    for (const q of questions.value) {
        const val = answers.value[q.id];
        if (val !== undefined && val !== null && val !== "") {
            if (Array.isArray(val)) {
                if (val.length > 0) answered++;
            } else {
                answered++;
            }
        }
    }

    let demoPoints = 0;
    if (demographics.value.age) demoPoints += 0.33;
    if (demographics.value.domicile) demoPoints += 0.33;
    if (demographics.value.profession) demoPoints += 0.34;

    return Math.min(
        100,
        Math.round(
            ((answered + demoPoints) / (totalQuestions.value + 1)) * 100,
        ),
    );
});

function getDraftStorageKey() {
    return survey.value?.id ? `isf_survey_draft_${survey.value.id}` : null;
}

function saveToLocalStorage() {
    const key = getDraftStorageKey();
    if (typeof localStorage === "undefined" || !key || isCompleted.value) return;
    try {
        localStorage.setItem(
            key,
            JSON.stringify({
                answers: answers.value,
                demographics: demographics.value,
                current_step: currentStep.value,
                updatedAt: Date.now(),
            }),
        );
    } catch {}
}

function readFromLocalStorage() {
    const key = getDraftStorageKey();
    if (typeof localStorage === "undefined" || !key) return null;
    try {
        const raw = localStorage.getItem(key);
        return raw ? JSON.parse(raw) : null;
    } catch {
        return null;
    }
}

function clearLocalStorage() {
    const key = getDraftStorageKey();
    if (typeof localStorage === "undefined" || !key) return;
    try {
        localStorage.removeItem(key);
    } catch {}
}

function loadFromLocalStorage() {
    const parsed = readFromLocalStorage();
    if (!parsed) return;
    if (parsed.answers && typeof parsed.answers === "object") {
        answers.value = { ...answers.value, ...parsed.answers };
    }
    if (parsed.demographics && typeof parsed.demographics === "object") {
        demographics.value = {
            age: parsed.demographics.age || demographics.value.age || "",
            domicile: parsed.demographics.domicile || demographics.value.domicile || "",
            profession: parsed.demographics.profession || demographics.value.profession || "",
        };
    }
    if (
        Number(parsed.current_step) === 2 &&
        demographics.value.age &&
        demographics.value.domicile &&
        demographics.value.profession
    ) {
        currentStep.value = 2;
    }
}

let autoSaveTimeout = null;
function triggerAutoSave() {
    if (isCompleted.value) return;
    saveToLocalStorage();
    if (autoSaveTimeout) clearTimeout(autoSaveTimeout);
    autoSaveTimeout = setTimeout(() => {
        saveDraftSilent();
    }, 800);
}

watch(
    () => [answers.value, demographics.value, currentStep.value],
    () => {
        if (
            status.value === "success" &&
            !isCompleted.value &&
            isPollMode.value
        ) {
            triggerAutoSave();
        }
    },
    { deep: true },
);

async function saveDraftSilent() {
    if (isCompleted.value || !survey.value?.id || !isLoggedIn.value || survey.value?.is_closed) return;
    isSaving.value = true;
    try {
        await saveSurveiDraft(survey.value.id, {
            answers: answers.value,
            demographics: demographics.value,
            current_step: currentStep.value,
        });
        lastSavedAt.value = new Date().toLocaleTimeString("id-ID", {
            hour: "2-digit",
            minute: "2-digit",
        });
    } catch {
    } finally {
        isSaving.value = false;
    }
}

async function saveDraftAndExit() {
    if (isCompleted.value || !survey.value?.id || !isLoggedIn.value || survey.value?.is_closed) return;
    isSaving.value = true;
    submitError.value = "";
    saveToLocalStorage();
    try {
        await saveSurveiDraft(survey.value.id, {
            answers: answers.value,
            demographics: demographics.value,
            current_step: currentStep.value,
        });
        lastSavedAt.value = new Date().toLocaleTimeString("id-ID", {
            hour: "2-digit",
            minute: "2-digit",
        });
        draftSavedExiting.value = true;
        setTimeout(() => {
            router.push("/survei");
        }, 500);
    } catch (err) {
        submitError.value =
            err.response?.data?.message || "Gagal menyimpan draft.";
    } finally {
        isSaving.value = false;
    }
}

function validateDemographicsStep() {
    const errs = {};
    if (!demographics.value.age) {
        errs["demographics.age"] = "Silakan pilih usia Anda.";
    }
    if (!demographics.value.domicile) {
        errs["demographics.domicile"] = "Silakan pilih domisili Anda.";
    }
    if (!demographics.value.profession) {
        errs["demographics.profession"] = "Silakan pilih pekerjaan Anda.";
    }
    validationErrors.value = errs;
    return Object.keys(errs).length === 0;
}

function goToQuestionsStep() {
    submitError.value = "";
    if (!validateDemographicsStep()) {
        submitError.value =
            "Mohon lengkapi Data Diri Singkat sebelum melanjutkan ke pertanyaan.";
        if (typeof window !== "undefined") {
            window.scrollTo({ top: 240, behavior: "smooth" });
        }
        return;
    }
    currentStep.value = 2;
    saveDraftSilent();
    if (typeof window !== "undefined") {
        window.scrollTo({ top: 240, behavior: "smooth" });
    }
}

async function handleSubmit() {
    submitError.value = "";
    validationErrors.value = {};

    if (!isLoggedIn.value) {
        submitError.value = "Silakan masuk terlebih dahulu.";
        return;
    }

    let hasError = false;
    for (const q of questions.value) {
        if (q.required) {
            const val = answers.value[q.id];
            if (
                val === undefined ||
                val === null ||
                val === "" ||
                (Array.isArray(val) && val.length === 0)
            ) {
                validationErrors.value[q.id] = "Pertanyaan ini wajib diisi.";
                hasError = true;
            }
        }
    }

    if (!demographics.value.age) {
        validationErrors.value["demographics.age"] = "Silakan pilih usia Anda.";
        hasError = true;
    }
    if (!demographics.value.domicile) {
        validationErrors.value["demographics.domicile"] =
            "Silakan pilih domisili Anda.";
        hasError = true;
    }
    if (!demographics.value.profession) {
        validationErrors.value["demographics.profession"] =
            "Silakan pilih pekerjaan Anda.";
        hasError = true;
    }

    if (hasError) {
        submitError.value =
            "Mohon lengkapi pertanyaan wajib yang masih kosong di atas.";
        if (typeof window !== "undefined") {
            window.scrollTo({ top: 300, behavior: "smooth" });
        }
        return;
    }

    isSubmitting.value = true;
    try {
        await submitSurvei(survey.value.id, {
            answers: answers.value,
            demographics: demographics.value,
        });
        isCompleted.value = true;
        if (typeof localStorage !== "undefined") {
            localStorage.removeItem(`isf_survey_draft_${survey.value.id}`);
        }
        if (typeof window !== "undefined") {
            window.scrollTo({ top: 0, behavior: "smooth" });
        }
    } catch (err) {
        if (
            err.response?.status === 409 ||
            err.response?.data?.message?.includes("sudah pernah mengisi")
        ) {
            isCompleted.value = true;
        } else {
            submitError.value =
                err.response?.data?.message ||
                "Gagal mengirim jawaban. Silakan coba lagi.";
        }
    } finally {
        isSubmitting.value = false;
    }
}

watch(
    () => data.value,
    (val) => {
        if (val) {
            isCompleted.value = Boolean(val.is_completed);
            if (isCompleted.value) {
                clearLocalStorage();
            }
            const serverResp = val.user_response;
            const localDraft = !isCompleted.value ? readFromLocalStorage() : null;

            const mergedAnswers = {
                ...(serverResp?.answers || {}),
                ...(localDraft?.answers || {}),
            };
            const mergedDemographics = {
                age: localDraft?.demographics?.age || serverResp?.demographics?.age || "",
                domicile: localDraft?.demographics?.domicile || serverResp?.demographics?.domicile || "",
                profession: localDraft?.demographics?.profession || serverResp?.demographics?.profession || "",
            };

            answers.value = mergedAnswers;
            demographics.value = mergedDemographics;

            const desiredStep = Number(localDraft?.current_step || serverResp?.current_step || 1);
            if (
                desiredStep === 2 &&
                mergedDemographics.age &&
                mergedDemographics.domicile &&
                mergedDemographics.profession
            ) {
                currentStep.value = 2;
            } else {
                currentStep.value = 1;
            }
        }
    },
    { immediate: true },
);

const topicLabel = computed(() => {
    if (survey.value?.topic_label) return survey.value.topic_label;
    const map = {
        politik: "Politik",
        ekonomi: "Ekonomi",
        sosial: "Sosial",
        hukum: "Hukum",
    };
    return (
        map[survey.value?.topic?.toLowerCase()] || survey.value?.topic || "Umum"
    );
});

const regionLabel = computed(() => {
    if (survey.value?.region_label) return survey.value.region_label;
    const map = {
        nasional: "Nasional",
        jawa: "Pulau Jawa",
        sumatera: "Sumatera",
        kalimantan: "Kalimantan",
        sulawesi: "Sulawesi",
        bali_nusra: "Bali & Nusa Tenggara",
        maluku_papua: "Maluku & Papua",
    };
    return map[survey.value?.region?.toLowerCase()] || survey.value?.region || "Nasional";
});

const isExternalPdf = computed(() => {
    const p = String(survey.value?.pdf_path || "").trim();
    return /^https?:\/\//i.test(p);
});

const canDownloadPdf = computed(() =>
    Boolean(
        survey.value &&
            (survey.value.chart_data?.segments?.length > 0 ||
                survey.value.summary ||
                survey.value.pdf_path ||
                isCompleted.value),
    ),
);

const downloadingPdf = ref(false);

async function handleDownloadPdf() {
    if (!survey.value || downloadingPdf.value) return;
    if (isExternalPdf.value) {
        window.open(survey.value.pdf_path, "_blank", "noopener,noreferrer");
        return;
    }
    downloadingPdf.value = true;
    try {
        await generateSurveyReportPdf(survey.value, stats.value);
    } catch {
        if (survey.value.slug) {
            window.open(
                `/api/isf/survei/${encodeURIComponent(survey.value.slug)}/pdf`,
                "_blank",
                "noopener,noreferrer",
            );
        }
    } finally {
        downloadingPdf.value = false;
    }
}

watch(
    () => route.params.slug,
    () => {
        load();
        ensureInteractionsLoaded();
        if (typeof window !== "undefined") {
            window.scrollTo({ top: 0, behavior: "smooth" });
        }
    },
    { immediate: true },
);

watch(
    () => survey.value?.title,
    (title) => {
        if (typeof document !== "undefined") {
            document.title = title
                ? `${title} · Survei · Indonesia Strategy Forum`
                : "Survei · Indonesia Strategy Forum";
        }
    },
    { immediate: true },
);
</script>

<template>
    <div
        class="isf-content-layer font-ui min-h-screen bg-white text-neutral-900 antialiased pb-20"
    >
        <!-- ═══ HEADER HERO ═══ -->
        <header
            class="bg-isf-navy text-white border-b border-neutral-800 pt-2.5 sm:pt-6 pb-3.5 sm:pb-6"
        >
            <div class="isf-mobile-gutter mx-auto w-full max-w-[1920px] px-4 sm:px-6 md:px-8 xl:px-12">
                <nav
                    aria-label="Breadcrumb"
                    class="flex flex-wrap items-center gap-1.5 text-[10px] sm:text-xs text-neutral-400 mb-1.5 sm:mb-3 leading-none"
                >
                    <RouterLink
                        to="/beranda"
                        class="hover:text-white transition-colors"
                        >Beranda</RouterLink
                    >
                    <IconChevronRight class="w-3 h-3 opacity-60" />
                    <RouterLink
                        to="/survei"
                        class="hover:text-white transition-colors"
                        >Survei</RouterLink
                    >
                    <IconChevronRight class="w-3 h-3 opacity-60" />
                    <span
                        class="text-white font-bold truncate max-w-[200px] sm:max-w-md"
                        >{{ isDescriptionPage ? "Detail Survei" : (survey?.title || "Detail Survei") }}</span
                    >
                </nav>

                <div v-if="survey">
                    <div
                        v-if="!isDescriptionPage"
                        class="flex flex-wrap items-center gap-1.5 mb-2"
                    >
                        <span
                            class="inline-flex items-center gap-1 px-2 py-0.5 text-[10px] font-medium bg-white/10 text-neutral-200"
                        >
                            <IconClock class="w-3 h-3" />
                            {{ survey.estimated_minutes || 5 }} Menit
                        </span>
                    </div>

                    <h1
                        class="font-headline text-xl sm:text-3xl lg:text-4xl font-black tracking-tight text-white leading-tight max-w-4xl"
                    >
                        {{ isDescriptionPage ? "Detail Survei" : survey.title }}
                    </h1>

                    <p
                        v-if="!isDescriptionPage && survey.summary"
                        class="text-neutral-300 text-xs sm:text-sm mt-1.5 max-w-3xl leading-relaxed line-clamp-3"
                    >
                        {{ survey.summary }}
                    </p>
                </div>
            </div>
        </header>

        <!-- ═══ SKELETON LOADER ═══ -->
        <main
            v-if="status === 'loading' && !data"
            class="isf-mobile-gutter mx-auto w-full max-w-[1920px] px-4 sm:px-6 md:px-8 xl:px-12 mt-8 space-y-6 animate-pulse"
        >
            <div class="h-24 bg-neutral-100 border border-neutral-200"></div>
            <div class="h-64 bg-neutral-100 border border-neutral-200"></div>
        </main>

        <!-- ═══ ERROR STATE ═══ -->
        <div
            v-else-if="status === 'error' && !data"
            class="mx-auto max-w-3xl py-16 px-4"
        >
            <ErrorMessage
                title="Survei Tidak Ditemukan"
                message="Survei yang Anda cari tidak tersedia."
                action-label="Kembali ke Daftar Survei"
                @retry="router.push('/survei')"
            />
        </div>

        <!-- ═══ KONTEN UTAMA ═══ -->
        <main
            v-else-if="survey"
            class="isf-mobile-gutter mx-auto w-full max-w-[1920px] px-4 sm:px-6 md:px-8 xl:px-12 mt-8"
        >
            <!-- 1. JIKA SURVEI PARTISIPATIF / POLLING ANGGOTA -->
            <div
                v-if="isPollMode"
                class="w-full space-y-6"
            >
                <!-- A0. HALAMAN DESKRIPSI SURVEI (/survei/:slug saat card diklik) -->
                <section
                    v-if="isDescriptionPage"
                    data-testid="survei-description-page"
                    class="bg-white border border-neutral-300 border-t border-t-isf-red shadow-xs overflow-hidden"
                >
                    <div class="border-b border-neutral-200 px-4 py-3 sm:px-6 sm:py-4">
                        <SectionHeading title="Deskripsi Survei" size="lg" />
                    </div>

                    <div class="p-4 sm:p-6 space-y-6">
                        <div class="flex flex-col sm:flex-row items-start gap-5">
                            <div class="w-full sm:w-44 shrink-0 aspect-square border border-neutral-200 overflow-hidden bg-neutral-100">
                                <ImagePlaceholder
                                    :src="survey.thumbnail_url || `/images/survei/survei-${(survey.topic || 'politik').toLowerCase()}.jpg`"
                                    :label="survey.title || 'Thumbnail Survei'"
                                    aspect="square"
                                    bare
                                    class="w-full h-full"
                                />
                            </div>

                            <div class="flex-1 min-w-0 space-y-4">
                                <div class="space-y-2">
                                    <h2 class="font-headline text-xl sm:text-2xl font-bold text-neutral-950 leading-snug">
                                        {{ survey.title }}
                                    </h2>
                                    <p v-if="survey.summary" class="text-sm sm:text-base text-neutral-700 leading-relaxed">
                                        {{ survey.summary }}
                                    </p>
                                    <p v-if="survey.editorial_intro" class="text-sm text-neutral-600 leading-relaxed border-l-4 border-isf-red bg-[#FBF9F4] p-3.5">
                                        {{ survey.editorial_intro }}
                                    </p>
                                </div>

                                <dl class="grid grid-cols-2 sm:grid-cols-4 gap-3 border border-neutral-200 bg-neutral-50/70 p-3.5 text-xs">
                                    <div>
                                        <dt class="text-[10px] font-bold uppercase tracking-wider text-neutral-500">Kanal Topik</dt>
                                        <dd class="font-semibold text-neutral-900 mt-0.5">{{ topicLabel }}</dd>
                                    </div>
                                    <div>
                                        <dt class="text-[10px] font-bold uppercase tracking-wider text-neutral-500">Cakupan Wilayah</dt>
                                        <dd class="font-semibold text-neutral-900 mt-0.5">{{ regionLabel }}</dd>
                                    </div>
                                    <div>
                                        <dt class="text-[10px] font-bold uppercase tracking-wider text-neutral-500">Estimasi Waktu</dt>
                                        <dd class="font-semibold text-neutral-900 mt-0.5">{{ survey.estimated_minutes || 5 }} Menit</dd>
                                    </div>
                                    <div>
                                        <dt class="text-[10px] font-bold uppercase tracking-wider text-neutral-500">Jumlah Pertanyaan</dt>
                                        <dd class="font-semibold text-neutral-900 mt-0.5">{{ totalQuestions }} Pertanyaan</dd>
                                    </div>
                                </dl>

                                <div class="flex flex-wrap items-center justify-end gap-3 pt-2 border-t border-neutral-200">
                                    <RouterLink
                                        v-if="isCompleted"
                                        :to="`/survei/${survey.slug}/selesai`"
                                        class="inline-flex items-center gap-2 rounded-md bg-emerald-600 px-6 py-2.5 text-xs sm:text-sm font-bold text-white hover:bg-emerald-700 transition-colors"
                                    >
                                        <span>Lihat Status Pengisian</span>
                                        <IconArrowRight class="w-4 h-4" />
                                    </RouterLink>
                                    <RouterLink
                                        v-else-if="survey.is_closed"
                                        to="/opini-publik"
                                        class="inline-flex items-center gap-2 rounded-md bg-neutral-700 px-6 py-2.5 text-xs sm:text-sm font-bold text-white hover:bg-neutral-800 transition-colors"
                                    >
                                        <span>Survei Ditutup · Lihat Opini Publik</span>
                                        <IconArrowRight class="w-4 h-4" />
                                    </RouterLink>
                                    <div
                                        v-else-if="isLoggedIn && !canParticipateSurvey"
                                        data-testid="survei-user-restricted-cta"
                                        class="inline-flex items-center gap-2 rounded-md border border-neutral-300 bg-neutral-100 px-4 py-2 text-xs font-semibold text-neutral-700"
                                    >
                                        <IconLock class="w-4 h-4 text-isf-red shrink-0" />
                                        <span>Khusus Member ISF · Akun User tidak dapat mengisi survei</span>
                                    </div>
                                    <RouterLink
                                        v-else
                                        :to="`/survei/${survey.slug}/isi`"
                                        data-testid="survei-start-btn"
                                        class="inline-flex items-center gap-2 rounded-md bg-isf-red px-6 py-2.5 text-xs sm:text-sm font-bold text-white hover:bg-red-700 transition-colors"
                                    >
                                        <span>{{ data?.is_draft ? 'Lanjutkan Mengisi Survei' : 'Mulai Isi Survei' }}</span>
                                        <IconArrowRight class="w-4 h-4" />
                                    </RouterLink>
                                </div>
                            </div>
                        </div>
                    </div>
                </section>

                <!-- A. AUTH GUARD: JIKA BELUM LOGIN -->
                <div
                    v-else-if="!isLoggedIn"
                    class="border border-neutral-300 bg-white p-8 text-center shadow-xs space-y-4"
                >
                    <div
                        class="mx-auto flex h-14 w-14 items-center justify-center rounded-full bg-isf-red/10 text-isf-red"
                    >
                        <IconLock class="h-7 w-7" />
                    </div>
                    <h2
                        class="font-headline text-2xl font-bold text-neutral-900"
                    >
                        Silakan Masuk Terlebih Dahulu
                    </h2>
                    <p
                        class="text-sm sm:text-base text-neutral-600 max-w-md mx-auto leading-relaxed"
                    >
                        Untuk mengisi survei ini, silakan masuk ke akun Anda
                        terlebih dahulu agar jawaban tersimpan dengan aman.
                    </p>
                    <div
                        class="pt-2 flex flex-wrap items-center justify-center gap-3"
                    >
                        <a
                            :href="`/login?redirect=${encodeURIComponent(route.fullPath)}`"
                            class="inline-flex items-center gap-2 px-6 py-3 rounded-md bg-isf-red hover:bg-red-700 text-white font-bold text-sm transition-colors"
                        >
                            <span>Masuk</span>
                            <IconArrowRight class="w-4 h-4" />
                        </a>
                        <a
                            :href="`/register?redirect=${encodeURIComponent(route.fullPath)}`"
                            class="inline-flex items-center px-6 py-3 border border-neutral-300 bg-neutral-50 hover:bg-neutral-100 text-neutral-800 font-semibold text-sm transition-colors"
                        >
                            Daftar Akun
                        </a>
                    </div>
                </div>

                <!-- A2. RESTRIKSI ROLE USER (HANYA MEMBER YANG BOLEH MENGISI SURVEI) -->
                <div
                    v-else-if="!canParticipateSurvey"
                    data-testid="survei-user-restricted"
                    class="border border-neutral-300 bg-white p-8 text-center shadow-xs space-y-4"
                >
                    <div
                        class="mx-auto flex h-14 w-14 items-center justify-center rounded-full bg-isf-red/10 text-isf-red"
                    >
                        <IconLock class="h-7 w-7" />
                    </div>
                    <h2
                        class="font-headline text-2xl font-bold text-neutral-900"
                    >
                        Pengisian Survei Khusus Member ISF
                    </h2>
                    <p
                        class="text-sm sm:text-base text-neutral-600 max-w-lg mx-auto leading-relaxed"
                    >
                        Akun dengan peran <strong>User</strong> tidak memiliki akses untuk mengisi jajak pendapat / survei. Anda tetap dapat menyimpan &amp; menyukai konten serta memberi rating atau ulasan tokoh di Direktori Sosok.
                    </p>
                    <div
                        class="pt-2 flex flex-wrap items-center justify-center gap-3"
                    >
                        <RouterLink
                            to="/survei"
                            class="inline-flex items-center gap-2 px-6 py-2.5 rounded-md bg-isf-red hover:bg-red-700 text-white font-bold text-sm transition-colors"
                        >
                            <IconArrowLeft class="w-4 h-4" />
                            <span>Kembali ke Daftar Survei</span>
                        </RouterLink>
                        <RouterLink
                            to="/sosok"
                            class="inline-flex items-center px-5 py-2.5 rounded-md border border-neutral-300 bg-neutral-50 hover:bg-neutral-100 text-neutral-800 font-semibold text-sm transition-colors"
                        >
                            <span>Buka Direktori Sosok</span>
                        </RouterLink>
                    </div>
                </div>

                <!-- B. HALAMAN TERIMA KASIH (JIKA SUDAH SELESAI) -->
                <div v-else-if="isCompleted" class="space-y-6">
                    <div
                        class="border border-neutral-300 bg-white p-8 text-center shadow-xs space-y-4"
                    >
                        <div
                            class="mx-auto flex h-14 w-14 items-center justify-center rounded-full bg-emerald-100 text-emerald-600"
                        >
                            <IconCircleCheck class="h-8 w-8" />
                        </div>
                        <h2
                            class="font-headline text-2xl sm:text-3xl font-bold text-neutral-900"
                        >
                            Terima Kasih Atas Partisipasi Anda!
                        </h2>
                        <p
                            class="text-sm sm:text-base text-neutral-600 max-w-lg mx-auto leading-relaxed"
                        >
                            Jawaban Anda untuk survei
                            <strong>"{{ survey.title }}"</strong> sudah kami
                            terima dan simpan.
                        </p>
                        <div class="pt-2 flex flex-wrap items-center justify-center gap-3">
                            <RouterLink
                                to="/survei"
                                class="inline-flex items-center gap-2 px-6 py-2.5 rounded-md bg-isf-red hover:bg-red-700 text-white font-bold text-sm transition-colors"
                            >
                                <IconArrowLeft class="w-4 h-4" />
                                <span>Kembali ke Daftar Survei</span>
                            </RouterLink>
                            <RouterLink
                                v-if="!canViewResults"
                                to="/opini-publik"
                                class="inline-flex items-center gap-2 px-5 py-2.5 rounded-md border border-neutral-300 bg-white hover:bg-neutral-50 text-neutral-800 font-semibold text-sm transition-colors"
                            >
                                <span>Kunjungi Kanal Opini Publik</span>
                            </RouterLink>
                        </div>
                    </div>

                    <!-- Notice Visibilitas Opsi A: Hasil Disembunyikan Sampai Ditutup -->
                    <div
                        v-if="!canViewResults"
                        class="border border-neutral-300 bg-neutral-50 p-6 shadow-xs text-center space-y-2"
                    >
                        <h3 class="font-headline text-base sm:text-lg font-bold text-neutral-900">
                            Hasil Sementara Disembunyikan Hingga Survei Ditutup
                        </h3>
                        <p class="text-xs sm:text-sm text-neutral-600 max-w-xl mx-auto leading-relaxed">
                            Rekapitulasi hasil jajak pendapat anggota disembunyikan selama periode survei berlangsung. Setelah survei ditutup oleh admin, hasil diolah redaksi menjadi artikel dan infografis analisis di kanal <strong>Opini Publik</strong>.
                        </p>
                    </div>

                    <!-- Hasil Sementara (Hanya tampil jika result_visibility === 'visible' / mode arsip) -->
                    <div
                        v-else-if="
                            survey.chart_data?.segments?.length > 0 ||
                            survey.headline_stat_value
                        "
                        class="border border-neutral-300 bg-white p-6 shadow-xs space-y-5"
                    >
                        <div
                            class="flex items-center justify-between border-b border-neutral-200 pb-3"
                        >
                            <h3
                                class="font-headline text-lg font-bold text-neutral-900 flex items-center gap-2"
                            >
                                <IconChartBar class="w-5 h-5 text-isf-red" />
                                <span>Hasil Sementara</span>
                            </h3>
                            <span
                                v-if="stats.total_member_respondents"
                                class="text-xs text-neutral-500"
                            >
                                {{ stats.total_member_respondents }} Responden
                            </span>
                        </div>

                        <div
                            v-if="survey.headline_stat_value"
                            class="bg-neutral-50 border border-neutral-200 p-4 flex items-center gap-4"
                        >
                            <span
                                class="font-headline text-3xl sm:text-4xl font-black text-isf-red shrink-0"
                            >
                                {{ survey.headline_stat_value }}
                            </span>
                            <p class="text-sm font-medium text-neutral-800">
                                {{ survey.headline_stat_label }}
                            </p>
                        </div>

                        <SurveiChart
                            v-if="survey.chart_data?.segments?.length > 0"
                            :chart-data="survey.chart_data"
                            :survey-title="survey.title"
                            :institution="survey.institution"
                        />
                    </div>

                    <!-- Dokumen Laporan PDF (hanya jika hasil tampil) -->
                    <div
                        v-if="canViewResults && canDownloadPdf"
                        class="border border-neutral-300 bg-white p-5 sm:p-6 shadow-xs flex flex-col sm:flex-row sm:items-center justify-between gap-4"
                    >
                        <div class="flex items-center gap-3">
                            <IconFileText class="w-8 h-8 text-isf-red shrink-0" />
                            <div>
                                <h4 class="font-headline font-bold text-base text-neutral-900">
                                    Unduh Dokumen Laporan (PDF)
                                </h4>
                                <p class="text-xs text-neutral-500 mt-0.5">
                                    Laporan lengkap berisi grafik visualisasi data, statistik, dan analisis pakar ISF.
                                </p>
                            </div>
                        </div>
                        <button
                            type="button"
                            @click="handleDownloadPdf"
                            :disabled="downloadingPdf"
                            class="inline-flex items-center justify-center gap-2 px-5 py-2.5 rounded-md bg-isf-red hover:bg-red-700 disabled:opacity-60 text-white font-bold text-sm transition-colors shrink-0 cursor-pointer"
                        >
                            <IconDownload class="w-4 h-4" />
                            <span>{{ downloadingPdf ? "Menyiapkan PDF..." : "Unduh PDF" }}</span>
                        </button>
                    </div>
                </div>

                <!-- B2. JIKA SURVEI SUDAH DITUTUP & USER BELUM MENGISI -->
                <div
                    v-else-if="survey.is_closed"
                    class="border border-neutral-300 bg-white p-8 text-center shadow-xs space-y-4"
                >
                    <h2 class="font-headline text-2xl font-bold text-neutral-900">
                        Jajak Pendapat Telah Ditutup
                    </h2>
                    <p class="text-sm sm:text-base text-neutral-600 max-w-lg mx-auto leading-relaxed">
                        Periode pengisian survei <strong>"{{ survey.title }}"</strong> telah berakhir. Hasil jajak pendapat sedang diolah tim redaksi menjadi artikel/infografis di kanal <strong>Opini Publik</strong>.
                    </p>
                    <div class="pt-2 flex flex-wrap items-center justify-center gap-3">
                        <RouterLink
                            to="/survei"
                            class="inline-flex items-center gap-2 px-5 py-2.5 rounded-md border border-neutral-300 bg-white hover:bg-neutral-50 text-neutral-800 font-semibold text-sm transition-colors"
                        >
                            <IconArrowLeft class="w-4 h-4" />
                            <span>Daftar Survei</span>
                        </RouterLink>
                        <RouterLink
                            to="/opini-publik"
                            class="inline-flex items-center gap-2 px-6 py-2.5 rounded-md bg-isf-red hover:bg-red-700 text-white font-bold text-sm transition-colors"
                        >
                            <span>Lihat Kanal Opini Publik</span>
                            <IconArrowRight class="w-4 h-4" />
                        </RouterLink>
                    </div>
                </div>

                <!-- C. FORMULIR PENGISIAN SURVEI (2 LANGKAH, TERSTRUKTUR STANDAR RUBRIK ISF) -->
                <section v-else class="bg-white border border-neutral-300 border-t border-t-isf-red shadow-xs">
                    <div class="border-b border-neutral-200 px-4 py-3 sm:px-6 sm:py-4">
                        <SectionHeading
                            :title="currentStep === 1 ? 'Langkah 1: Data Diri Singkat' : 'Langkah 2: Pertanyaan Survei'"
                            size="lg"
                        >
                            <template #eyebrow>
                                <span>Jajak Pendapat Anggota ISF (Non-Representatif)</span>
                            </template>
                        </SectionHeading>
                    </div>

                    <div class="p-4 sm:p-6 space-y-6">
                        <SurveyProgressBar
                            :estimated-minutes="survey.estimated_minutes || 5"
                            :progress="progressPercentage"
                            :is-saving="isSaving"
                            :last-saved-at="lastSavedAt"
                            :current-step="currentStep"
                            :total-steps="2"
                        />

                        <!-- Pengantar / Intro Singkat -->
                        <div
                            v-if="survey.editorial_intro"
                            class="border-l-4 border-isf-red bg-[#FBF9F4] p-4 sm:p-5 border border-neutral-200"
                        >
                            <p
                                class="text-xs font-bold uppercase tracking-wider text-isf-red mb-1"
                            >
                                Pengantar
                            </p>
                            <p
                                class="text-sm sm:text-base text-neutral-800 leading-relaxed"
                            >
                                {{ survey.editorial_intro }}
                            </p>
                        </div>

                        <!-- Pesan Error Validasi -->
                        <div
                            v-if="submitError"
                            class="border border-red-300 bg-red-50 p-4 text-red-900 flex items-start gap-3"
                        >
                            <IconAlertCircle
                                class="h-5 w-5 shrink-0 text-isf-red mt-0.5"
                            />
                            <p class="text-sm font-semibold">{{ submitError }}</p>
                        </div>

                        <!-- Langkah 1 dari 2: Data Diri Singkat (Bersifat Rahasia) -->
                        <template v-if="currentStep === 1">
                            <SurveyDemographicsForm
                                v-model="demographics"
                                :errors="validationErrors"
                            />

                            <!-- Tombol Langkah 1: Simpan Draft & Keluar + Lanjut ke Pertanyaan -->
                            <div
                                class="flex flex-col sm:flex-row items-stretch sm:items-center justify-between gap-3 pt-4 border-t border-neutral-200"
                            >
                                <button
                                    type="button"
                                    @click="saveDraftAndExit"
                                    :disabled="isSaving || isSubmitting || draftSavedExiting"
                                    :class="[
                                        'inline-flex items-center justify-center gap-2 border px-5 py-3 text-sm font-semibold transition-colors disabled:opacity-70 cursor-pointer',
                                        draftSavedExiting
                                            ? 'border-emerald-600 bg-emerald-600 text-white'
                                            : 'border-neutral-300 bg-white text-neutral-800 hover:bg-neutral-50',
                                    ]"
                                >
                                    <IconCircleCheck v-if="draftSavedExiting" class="h-4 w-4 text-white" />
                                    <IconDeviceFloppy v-else class="h-4 w-4 text-neutral-500" />
                                    <span>{{
                                        draftSavedExiting
                                            ? "Draft Disimpan & Keluar"
                                            : isSaving
                                              ? "Menyimpan..."
                                              : "Simpan Draft & Keluar"
                                    }}</span>
                                </button>

                                <button
                                    type="button"
                                    @click="goToQuestionsStep"
                                    :disabled="isSaving || draftSavedExiting"
                                    class="inline-flex items-center justify-center gap-2 rounded-md bg-isf-red px-8 py-3 text-sm font-bold text-white shadow-sm hover:bg-red-700 transition-colors disabled:opacity-50 cursor-pointer"
                                >
                                    <span>Lanjut ke Pertanyaan</span>
                                    <IconArrowRight class="h-4 w-4" />
                                </button>
                            </div>
                        </template>

                        <!-- Langkah 2 dari 2: Daftar Pertanyaan -->
                        <template v-else>
                            <div v-if="questions.length > 0" class="space-y-5">
                                <template v-for="(q, idx) in questions" :key="q.id">
                                    <SurveyQuestionScale
                                        v-if="q.type === 'scale'"
                                        :question="q"
                                        :number="idx + 1"
                                        :error="validationErrors[q.id]"
                                        v-model="answers[q.id]"
                                    />
                                    <SurveyQuestionRadio
                                        v-else-if="q.type === 'radio'"
                                        :question="q"
                                        :number="idx + 1"
                                        :error="validationErrors[q.id]"
                                        v-model="answers[q.id]"
                                    />
                                    <SurveyQuestionCheckbox
                                        v-else-if="q.type === 'checkbox'"
                                        :question="q"
                                        :number="idx + 1"
                                        :error="validationErrors[q.id]"
                                        v-model="answers[q.id]"
                                    />
                                    <SurveyQuestionText
                                        v-else
                                        :question="q"
                                        :number="idx + 1"
                                        :error="validationErrors[q.id]"
                                        v-model="answers[q.id]"
                                    />
                                </template>
                            </div>

                            <!-- Tombol Langkah 2: Data Diri, Simpan Draft & Keluar, Kirim Jawaban -->
                            <div
                                class="flex flex-col sm:flex-row items-stretch sm:items-center justify-between gap-3 pt-4 border-t border-neutral-200"
                            >
                                <div class="flex flex-wrap items-center gap-2">
                                    <button
                                        type="button"
                                        @click="currentStep = 1"
                                        :disabled="isSaving || isSubmitting || draftSavedExiting"
                                        class="inline-flex items-center justify-center gap-1.5 border border-neutral-300 bg-white px-4 py-3 text-sm font-semibold text-neutral-700 hover:bg-neutral-50 transition-colors disabled:opacity-50 cursor-pointer"
                                    >
                                        <IconArrowLeft class="h-4 w-4" />
                                        <span>Data Diri</span>
                                    </button>
                                    <button
                                        type="button"
                                        @click="saveDraftAndExit"
                                        :disabled="isSaving || isSubmitting || draftSavedExiting"
                                        :class="[
                                            'inline-flex items-center justify-center gap-2 border px-5 py-3 text-sm font-semibold transition-colors disabled:opacity-70 cursor-pointer',
                                            draftSavedExiting
                                                ? 'border-emerald-600 bg-emerald-600 text-white'
                                                : 'border-neutral-300 bg-white text-neutral-800 hover:bg-neutral-50',
                                        ]"
                                    >
                                        <IconCircleCheck v-if="draftSavedExiting" class="h-4 w-4 text-white" />
                                        <IconDeviceFloppy v-else class="h-4 w-4 text-neutral-500" />
                                        <span>{{
                                            draftSavedExiting
                                                ? "Draft Disimpan & Keluar"
                                                : isSaving
                                                  ? "Menyimpan..."
                                                  : "Simpan Draft & Keluar"
                                        }}</span>
                                    </button>
                                </div>

                                <button
                                    type="button"
                                    @click="handleSubmit"
                                    :disabled="isSubmitting || isSaving || draftSavedExiting"
                                    class="inline-flex items-center justify-center gap-2 rounded-md bg-isf-red px-8 py-3 text-sm font-bold text-white shadow-sm hover:bg-red-700 transition-colors disabled:opacity-50 cursor-pointer"
                                >
                                    <IconSend class="h-4 w-4" />
                                    <span>{{
                                        isSubmitting ? "Mengirim..." : "Kirim Jawaban"
                                    }}</span>
                                </button>
                            </div>
                        </template>
                    </div>
                </section>
            </div>

            <!-- 2. FALLBACK LAPORAN RISET (Jika bukan kuisioner partisipatif) -->
            <div v-else class="space-y-8 sm:space-y-12">
                <section
                    class="bg-white border border-neutral-300 border-t border-t-isf-red shadow-xs overflow-hidden"
                >
                    <div class="border-b border-neutral-200">
                        <SectionHeading
                            title="Temuan Utama Survei"
                            size="lg"
                            :class="sectionPad"
                        />
                    </div>
                    <div
                        :class="[
                            sectionPad,
                            'py-6 flex flex-col md:flex-row md:items-center justify-between gap-6',
                        ]"
                    >
                        <div>
                            <h2
                                class="font-headline text-2xl font-bold text-neutral-950"
                            >
                                {{ survey.headline_stat_label }}
                            </h2>
                            <p
                                v-if="survey.headline_stat_comparison"
                                class="text-sm text-emerald-700 mt-1 flex items-center gap-1"
                            >
                                <IconCheck class="w-4 h-4" />
                                {{ survey.headline_stat_comparison }}
                            </p>
                        </div>
                        <div
                            class="bg-neutral-950 text-white p-6 text-center shrink-0 min-w-[180px]"
                        >
                            <div
                                class="font-headline font-black text-5xl text-isf-red"
                            >
                                {{ survey.headline_stat_value }}
                            </div>
                            <span class="text-xs text-neutral-400"
                                >MoE {{ survey.margin_of_error }}</span
                            >
                        </div>
                    </div>
                </section>

                <section
                    class="bg-white border border-neutral-300 shadow-xs overflow-hidden"
                >
                    <div class="border-b border-neutral-200">
                        <SectionHeading
                            title="Visualisasi Data Interaktif"
                            size="lg"
                            :class="sectionPad"
                        />
                    </div>
                    <div :class="[sectionPad, 'py-6']">
                        <SurveiChart
                            :chart-data="survey.chart_data"
                            :survey-title="survey.title"
                            :institution="survey.institution"
                        />
                    </div>
                </section>

                <section
                    class="bg-isf-navy text-white border border-neutral-800 shadow-sm overflow-hidden"
                >
                    <div class="border-b border-neutral-800 px-6 py-4">
                        <h2
                            class="font-ui text-base font-bold text-white uppercase"
                        >
                            Spesifikasi &amp; Metodologi Survei
                        </h2>
                    </div>
                    <div :class="[sectionPad, 'py-6']">
                        <TimelineMetodologi :survey="survey" :is-dark="true" />
                    </div>
                </section>

                <section
                    v-if="survey.expert_analysis"
                    class="bg-isf-navy text-white border border-neutral-800 shadow-sm overflow-hidden"
                >
                    <div class="border-b border-neutral-800 px-6 py-4">
                        <h2
                            class="font-ui text-base font-bold text-white uppercase"
                        >
                            Analisis Pakar &amp; Implikasi Strategis Kebijakan
                        </h2>
                    </div>
                    <div
                        :class="[
                            sectionPad,
                            'py-6 font-serif italic text-neutral-200 text-lg leading-relaxed',
                        ]"
                    >
                        "{{ survey.expert_analysis }}"
                    </div>
                </section>

                <section
                    v-if="canDownloadPdf"
                    class="bg-white border border-neutral-300 p-6 flex flex-col sm:flex-row sm:items-center justify-between gap-4"
                >
                    <div class="flex items-center gap-3">
                        <IconFileText class="w-8 h-8 text-isf-red shrink-0" />
                        <div>
                            <h4 class="font-headline font-bold text-base text-neutral-900">
                                Unduh Dokumen Laporan (PDF)
                            </h4>
                            <p class="text-xs text-neutral-500 mt-0.5">
                                Laporan lengkap berisi grafik visualisasi data, statistik, dan analisis pakar ISF.
                            </p>
                        </div>
                    </div>
                    <button
                        type="button"
                        @click="handleDownloadPdf"
                        :disabled="downloadingPdf"
                        class="inline-flex items-center justify-center gap-2 px-5 py-2.5 rounded-md bg-isf-red hover:bg-red-700 disabled:opacity-60 text-white font-bold text-sm transition-colors shrink-0 cursor-pointer"
                    >
                        <IconDownload class="w-4 h-4" />
                        <span>{{ downloadingPdf ? "Menyiapkan PDF..." : "Unduh PDF" }}</span>
                    </button>
                </section>

                <section
                    v-if="relatedSurveys && relatedSurveys.length > 0"
                    class="bg-white border border-neutral-300 shadow-xs overflow-hidden"
                >
                    <div class="border-b border-neutral-200">
                        <SectionHeading
                            title="Survei Terkait Lainnya"
                            size="lg"
                            :class="sectionPad"
                        />
                    </div>
                    <div
                        :class="[
                            sectionPad,
                            'py-6 grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6',
                        ]"
                    >
                        <SurveiCard
                            v-for="rel in relatedSurveys"
                            :key="rel.id"
                            :survey="rel"
                            theme="light"
                        />
                    </div>
                </section>
            </div>
        </main>
    </div>
</template>
