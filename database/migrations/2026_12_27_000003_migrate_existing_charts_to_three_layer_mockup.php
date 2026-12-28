<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Migrasikan data existing isf_charts ke format standar 3-Lapis + Hierarchical Rating
     * sesuai mockup_isf_insight_program_mbg_multi_sosok (menghapus sisa format grouped/items).
     */
    public function up(): void
    {
        if (! Schema::hasTable('isf_charts')) {
            return;
        }

        // 1. Jika baris APBN 2026 (ID 1) sempat terisi preset grouped (items), kembalikan ke baris flat APBN 3-Lapis
        $apbn = DB::table('isf_charts')->where('id', 1)->first();
        if ($apbn) {
            $decoded = json_decode((string) $apbn->data, true);
            $hasGrouped = is_array($decoded) && collect($decoded)->contains(fn ($r) => is_array($r) && isset($r['items']));
            if ($hasGrouped || str_contains((string) $apbn->title, 'APBN 2026')) {
                $apbnFlat = [
                    [
                        'label' => 'Pendidikan & Riset Strategis',
                        'role_label' => 'Kualitas SDM Nasional',
                        'row_verdict' => 'Sangat Baik',
                        'row_note' => 'Alokasi mandat konstitusional terjaga dengan porsi kenaikan riset terapan.',
                        'value' => 724.3,
                    ],
                    [
                        'label' => 'Perlindungan Sosial & Pangan',
                        'role_label' => 'Jaring Pengaman Ekonomi',
                        'row_verdict' => 'Baik',
                        'row_note' => 'Program perlindungan sosial dipadukan dengan penguatan ketahanan pangan.',
                        'value' => 504.7,
                    ],
                    [
                        'label' => 'Infrastruktur & Konektivitas',
                        'role_label' => 'Proyek Strategis Nasional',
                        'row_verdict' => 'Baik',
                        'row_note' => 'Difokuskan pada penyelesaian proyek lanjutan bernilai ekonomi tinggi.',
                        'value' => 400.3,
                    ],
                    [
                        'label' => 'Kesehatan Masyarakat',
                        'role_label' => 'Layanan Dasar & Preventif',
                        'row_verdict' => 'Biasa Saja',
                        'row_note' => 'Peningkatan fasilitas rujukan membutuhkan eksekusi anggaran daerah yang serempak.',
                        'value' => 197.8,
                    ],
                ];

                DB::table('isf_charts')->where('id', 1)->update([
                    'aspek_evaluasi' => $apbn->aspek_evaluasi ?: 'Program Strategis',
                    'unit' => $apbn->unit ?: 'triliun',
                    'is_share_mode' => false,
                    'data' => json_encode($apbnFlat, JSON_UNESCAPED_UNICODE),
                    'overall_verdict' => $apbn->overall_verdict ?: 'Baik',
                    'verdict_mode' => 'auto',
                    'verdict_basis' => $apbn->verdict_basis ?: 'Rata-rata efektivitas distribusi belanja prioritas kementerian/lembaga pada APBN 2026.',
                    'author_name' => $apbn->author_name ?: 'Tim Riset Fiskal ISF',
                    'author_role' => $apbn->author_role ?: 'Analis Kebijakan Anggaran',
                    'updated_at' => now(),
                ]);
            }
        }

        // 2. Perkaya baris existing lain (mis. ID 2..5 & sisa row mana pun) agar seluruhnya memenuhi 3-Lapis
        $enrichments = [
            2 => [
                'aspek_evaluasi' => 'Capaian',
                'overall_verdict' => 'Biasa Saja',
                'verdict_basis' => 'Tren akselerasi porsi EBT mendekati target 2026 masih memerlukan dorongan investasi jaringan transmisi.',
                'author_name' => 'Tim Riset Energi ISF',
                'author_role' => 'Analis Kebijakan Transisi Energi',
                'row_verdicts' => ['Biasa Saja', 'Biasa Saja', 'Baik', 'Baik', 'Sangat Baik', 'Sangat Baik'],
                'row_roles' => ['Realisasi Dasar', 'Fase Transisi Awal', 'Penambahan Kapasitas', 'Progres Tahunan', 'Target Jangka Pendek', 'Komitmen JETP'],
            ],
            3 => [
                'aspek_evaluasi' => 'Pelayanan Publik',
                'overall_verdict' => 'Baik',
                'verdict_basis' => 'Fokus pelaku usaha terpusat pada kejelasan batasan pidana korporasi serta kepatuhan direksi.',
                'author_name' => 'Tim Hukum & Regulasi ISF',
                'author_role' => 'Analis Hukum Korporasi',
                'row_verdicts' => ['Sangat Baik', 'Baik', 'Baik', 'Biasa Saja', 'Biasa Saja'],
                'row_roles' => ['Prioritas Utama Korporasi', 'Tata Kelola Pengurus', 'Penyesuaian SOP', 'Aspek Sektoral', 'Topik Pendukung'],
            ],
            4 => [
                'aspek_evaluasi' => 'Kinerja',
                'overall_verdict' => 'Baik',
                'verdict_basis' => 'Sektor keuangan mencatat kesiapan pembaruan kepatuhan tertinggi dibandingkan sektor ritel.',
                'author_name' => 'Tim Data & Riset ISF',
                'author_role' => 'Analis Kepatuhan Industri',
                'row_verdicts' => ['Sangat Baik', 'Baik', 'Biasa Saja', 'Buruk'],
                'row_roles' => ['Sektor Terregulasi Ketat', 'Industri Padat Modal', 'Basis Produksi Nasional', 'Distribusi & Konsumen'],
            ],
            5 => [
                'aspek_evaluasi' => 'Kinerja',
                'overall_verdict' => 'Biasa Saja',
                'verdict_basis' => 'Persepsi kepastian berusaha cukup terjaga di sektor keuangan namun masih bervariasi di sektor digital dan ritel.',
                'author_name' => 'Tim Data ISF',
                'author_role' => 'Analis Survei Kebijakan',
                'row_verdicts' => ['Baik', 'Baik', 'Biasa Saja', 'Biasa Saja', 'Buruk'],
                'row_roles' => ['Stabilitas Regulasi Tinggi', 'Kebijakan Hilirisasi', 'Harmonisasi Izin', 'Regulasi Ekosistem Digital', 'Aturan Dagang Eceran'],
            ],
        ];

        $allCharts = DB::table('isf_charts')->orderBy('id')->get();
        foreach ($allCharts as $chart) {
            if ((int) $chart->id === 1) {
                continue;
            }

            $rows = json_decode((string) $chart->data, true);
            if (! is_array($rows)) {
                continue;
            }

            $changed = false;
            $flatRows = [];
            foreach ($rows as $idx => $row) {
                if (! is_array($row)) {
                    continue;
                }
                // Jika masih ada sisa format grouped, konversi aman ke baris flat
                if (isset($row['items']) && is_array($row['items'])) {
                    $firstVal = isset($row['items'][0]['value']) ? (float) $row['items'][0]['value'] : 0.0;
                    $row = [
                        'label' => $row['label'] ?? ('Kategori ' . ($idx + 1)),
                        'value' => $firstVal,
                    ];
                    $changed = true;
                }

                $preset = $enrichments[(int) $chart->id] ?? null;
                if ($preset) {
                    if (empty($row['role_label']) && isset($preset['row_roles'][$idx])) {
                        $row['role_label'] = $preset['row_roles'][$idx];
                        $changed = true;
                    }
                    if (empty($row['row_verdict']) && isset($preset['row_verdicts'][$idx])) {
                        $row['row_verdict'] = $preset['row_verdicts'][$idx];
                        $changed = true;
                    }
                }
                $flatRows[] = $row;
            }

            $preset = $enrichments[(int) $chart->id] ?? null;
            $updates = [];
            if ($changed) {
                $updates['data'] = json_encode($flatRows, JSON_UNESCAPED_UNICODE);
            }
            if ($preset) {
                if (empty($chart->aspek_evaluasi)) {
                    $updates['aspek_evaluasi'] = $preset['aspek_evaluasi'];
                }
                if (empty($chart->overall_verdict)) {
                    $updates['overall_verdict'] = $preset['overall_verdict'];
                }
                if (empty($chart->verdict_basis)) {
                    $updates['verdict_basis'] = $preset['verdict_basis'];
                }
                if (empty($chart->author_name)) {
                    $updates['author_name'] = $preset['author_name'];
                }
                if (empty($chart->author_role)) {
                    $updates['author_role'] = $preset['author_role'];
                }
            }
            if (empty($chart->verdict_mode)) {
                $updates['verdict_mode'] = 'auto';
            }

            if (! empty($updates)) {
                $updates['updated_at'] = now();
                DB::table('isf_charts')->where('id', $chart->id)->update($updates);
            }
        }
    }

    public function down(): void
    {
        // Data enrichment tidak perlu dihapus saat rollback
    }
};
