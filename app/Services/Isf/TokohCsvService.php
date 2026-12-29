<?php

namespace App\Services\Isf;

use App\Models\Isf\SosokIssue;
use App\Models\Isf\Tokoh;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class TokohCsvService
{
    /**
     * 12 kolom baku CSV Master (`sosok_master.csv`) sesuai Brief Teknis Direktori SOSOK ISF.
     *
     * @var string[]
     */
    public const CSV_HEADERS = [
        'slug',
        'nama_lengkap_gelar',
        'primary_category',
        'secondary_tag',
        'jabatan_formal',
        'status_publikasi',
        'sosok_pekan_ini',
        'tampilkan_widget_politik',
        'isu_sektor',
        'profil_singkat',
        'biografi_singkat',
        'catatan_validasi',
    ];

    /**
     * Pemetaan Label Resmi Kategori Sosok (case-sensitive) -> slug.
     *
     * @var array<string, string>
     */
    public const OFFICIAL_CATEGORIES = [
        'Eksekutif & Birokrat' => 'eksekutif-birokrat',
        'Legislatif & Politisi' => 'legislatif-politisi',
        'Hukum & Yudikatif' => 'hukum-yudikatif',
        'Akademisi & Pakar' => 'akademisi-pakar',
        'Ekonom & Pelaku Usaha' => 'ekonom-pelaku-usaha',
        'Aktivis & Masyarakat Sipil' => 'aktivis-masyarakat-sipil',
        'Tokoh Masyarakat & Agama' => 'tokoh-masyarakat-agama',
    ];

    /**
     * Lebar kolom default (karakter) agar seluruh header 12 kolom terbaca utuh di Excel.
     *
     * @var int[]
     */
    public const XLSX_COL_WIDTHS = [28, 36, 26, 26, 36, 18, 18, 28, 34, 48, 56, 40];

    /**
     * Susun matriks baris [header, ...data] untuk export CSV/XLSX.
     *
     * @return array<int, string[]>
     */
    private function buildExportRows(Builder $query, bool $templateOnly = false): array
    {
        $cleanCell = static fn (?string $val): string => trim((string) preg_replace('/[\r\n]+/', ' ', (string) $val));

        $matrix = [self::CSV_HEADERS];

        if ($templateOnly) {
            $matrix[] = [
                'sri-mulyani-indrawati',
                'Dr. Sri Mulyani Indrawati, S.E., M.Sc., Ph.D.',
                'Eksekutif & Birokrat',
                'Ekonom & Pelaku Usaha',
                'Tokoh Fiskal & Kebijakan Ekonomi (perlu verifikasi jabatan aktif)',
                'Draf',
                'Tidak',
                'Tidak',
                'Ekonomi|Kebijakan Publik|Politik',
                'Ekonom dan teknokrat kebijakan fiskal dengan rekam jejak panjang di pengelolaan APBN dan lembaga keuangan internasional.',
                'Draf awal untuk bulk import; lengkapi linimasa jabatan, pendidikan, dan rujukan resmi di CMS.',
                'Cek jabatan mutakhir dan SK transisi sebelum publikasi.',
            ];

            return $matrix;
        }

        $categoryLabelBySlug = array_flip(self::OFFICIAL_CATEGORIES);
        $issueLabelBySlug = $this->issueLabelMap();

        foreach ($query->get() as $tokoh) {
            $cats = $tokoh->resolvedRoleCategories();
            $primarySlug = $cats[0] ?? 'legislatif-politisi';
            $secondarySlug = $cats[1] ?? null;

            $primaryLabel = $categoryLabelBySlug[$primarySlug]
                ?? Tokoh::ROLE_CATEGORIES[$primarySlug]
                ?? 'Legislatif & Politisi';
            $secondaryLabel = $secondarySlug
                ? ($categoryLabelBySlug[$secondarySlug] ?? Tokoh::ROLE_CATEGORIES[$secondarySlug] ?? '-')
                : '-';

            $issueSlugs = is_array($tokoh->issues) ? $tokoh->issues : [];
            $issueLabels = [];
            foreach ($issueSlugs as $iSlug) {
                $cleanSlug = strtolower(trim((string) $iSlug));
                if ($cleanSlug === '') {
                    continue;
                }
                $mapped = $issueLabelBySlug[$cleanSlug] ?? null;
                if ($mapped && ! in_array($mapped, $issueLabels, true)) {
                    $issueLabels[] = $mapped;
                }
                if (count($issueLabels) >= 3) {
                    break;
                }
            }

            $matrix[] = [
                $cleanCell((string) $tokoh->slug),
                $cleanCell((string) $tokoh->name),
                $primaryLabel,
                $secondaryLabel,
                $cleanCell((string) $tokoh->position),
                $tokoh->status === 'terbit' ? 'Terbit' : 'Draf',
                $tokoh->is_featured ? 'Ya' : 'Tidak',
                $tokoh->show_in_politik ? 'Ya' : 'Tidak',
                implode('|', $issueLabels),
                $cleanCell($tokoh->summary_analysis),
                $cleanCell($tokoh->bio),
                $cleanCell($tokoh->catatan_validasi),
            ];
        }

        return $matrix;
    }

    /**
     * Export daftar Tokoh (atau template kosong) ke format CSV UTF-8 12 kolom.
     */
    public function exportCsv(Builder $query, bool $templateOnly = false): string
    {
        $handle = fopen('php://temp', 'r+');
        if ($handle === false) {
            throw new \RuntimeException('Gagal membuat buffer CSV.');
        }

        // Direktif sep=, agar Microsoft Excel di locale mana pun memisahkan 12 kolom secara rapi
        fwrite($handle, "sep=,\r\n");

        foreach ($this->buildExportRows($query, $templateOnly) as $row) {
            fputcsv($handle, $row, ',');
        }

        rewind($handle);
        $csv = stream_get_contents($handle);
        fclose($handle);

        return $csv === false ? '' : $csv;
    }

    /**
     * Export daftar Tokoh atau template ke file Excel (.xlsx) native dengan lebar kolom terformat.
     */
    public function exportXlsx(Builder $query, bool $templateOnly = false): string
    {
        $rows = $this->buildExportRows($query, $templateOnly);
        $sheetName = $templateOnly ? 'template_sosok_master' : 'sosok_master';

        return self::buildXlsxBinary($rows, self::XLSX_COL_WIDTHS, $sheetName, $templateOnly);
    }

    /**
     * Susun file Excel (.xlsx) native dengan lebar kolom terformat agar header terbaca utuh di Excel.
     *
     * @param  array<int, array<int, string|int|float|null>>  $rows
     * @param  array<int, int>  $colWidths
     */
    public static function buildXlsxBinary(array $rows, array $colWidths, string $sheetName = 'data', bool $styleSecondRowAsExample = false): string
    {
        $tmpFile = tempnam(sys_get_temp_dir(), 'isf_xlsx_');
        if ($tmpFile === false) {
            throw new \RuntimeException('Gagal membuat file sementara XLSX.');
        }

        $zip = new \ZipArchive();
        if ($zip->open($tmpFile, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            @unlink($tmpFile);
            throw new \RuntimeException('Gagal menginisialisasi arsip XLSX.');
        }

        $esc = static fn (string $v): string => htmlspecialchars($v, ENT_XML1 | ENT_QUOTES, 'UTF-8');

        $colsXml = '<cols>';
        foreach ($colWidths as $idx => $width) {
            $colNum = $idx + 1;
            $colsXml .= "<col min=\"{$colNum}\" max=\"{$colNum}\" width=\"{$width}\" customWidth=\"1\"/>";
        }
        $colsXml .= '</cols>';

        $sheetRowsXml = '';
        foreach ($rows as $rIdx => $row) {
            $excelRow = $rIdx + 1;
            $style = $rIdx === 0 ? ' s="1"' : ($styleSecondRowAsExample && $rIdx === 1 ? ' s="2"' : '');
            $ht = $rIdx === 0 ? ' ht="26" customHeight="1"' : ' ht="20" customHeight="1"';
            $sheetRowsXml .= "<row r=\"{$excelRow}\"{$ht}>";
            foreach ($row as $cIdx => $cellValue) {
                $colLetter = self::columnIndexToLetter((int) $cIdx);
                $ref = "{$colLetter}{$excelRow}";
                $val = $esc((string) ($cellValue ?? ''));
                $sheetRowsXml .= "<c r=\"{$ref}\"{$style} t=\"inlineStr\"><is><t xml:space=\"preserve\">{$val}</t></is></c>";
            }
            $sheetRowsXml .= '</row>';
        }

        $sheetXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
            . '<sheetFormatPr defaultRowHeight="20"/>'
            . $colsXml
            . '<sheetData>' . $sheetRowsXml . '</sheetData>'
            . '</worksheet>';

        $stylesXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<fonts count="3">'
            . '<font><sz val="10"/><name val="Arial"/></font>'
            . '<font><b/><sz val="10"/><color rgb="FFFFFFFF"/><name val="Arial"/></font>'
            . '<font><i/><sz val="10"/><color rgb="FF6B7280"/><name val="Arial"/></font>'
            . '</fonts>'
            . '<fills count="4">'
            . '<fill><patternFill patternType="none"/></fill>'
            . '<fill><patternFill patternType="gray125"/></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FF1F2937"/></patternFill></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FFF3F4F6"/></patternFill></fill>'
            . '</fills>'
            . '<borders count="2">'
            . '<border><left/><right/><top/><bottom/><diagonal/></border>'
            . '<border><left style="thin"><color rgb="FFD1D5DB"/></left><right style="thin"><color rgb="FFD1D5DB"/></right><top style="thin"><color rgb="FFD1D5DB"/></top><bottom style="thin"><color rgb="FFD1D5DB"/></bottom></border>'
            . '</borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="3">'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            . '<xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment vertical="center"/></xf>'
            . '<xf numFmtId="0" fontId="2" fillId="3" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment vertical="center"/></xf>'
            . '</cellXfs>'
            . '</styleSheet>';

        $workbookXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets><sheet name="' . $esc(substr($sheetName, 0, 31)) . '" sheetId="1" r:id="rId1"/></sheets>'
            . '</workbook>';

        $workbookRelsXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            . '</Relationships>';

        $rootRelsXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>';

        $contentTypesXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . '</Types>';

        $zip->addFromString('[Content_Types].xml', $contentTypesXml);
        $zip->addFromString('_rels/.rels', $rootRelsXml);
        $zip->addFromString('xl/workbook.xml', $workbookXml);
        $zip->addFromString('xl/_rels/workbook.xml.rels', $workbookRelsXml);
        $zip->addFromString('xl/styles.xml', $stylesXml);
        $zip->addFromString('xl/worksheets/sheet1.xml', $sheetXml);
        $zip->close();

        $binary = (string) file_get_contents($tmpFile);
        @unlink($tmpFile);

        return $binary;
    }

    /**
     * Dry-Run file unggahan baik format CSV (.csv) maupun Excel (.xlsx).
     *
     * @return array<string, mixed>
     */
    public function previewImportFile(string $filePath, string $extension = ''): array
    {
        $ext = strtolower(trim($extension));
        $head = (string) @file_get_contents($filePath, false, null, 0, 4);
        $isZipXlsx = $ext === 'xlsx' || str_starts_with($head, "PK\x03\x04");

        if ($isZipXlsx) {
            try {
                $sheetName = '';
                $matrix = $this->extractRowsFromXlsx($filePath, $sheetName);
            } catch (\Throwable $e) {
                return [
                    'valid' => false,
                    'fatal_error' => 'Gagal membaca file Excel (.xlsx): '.$e->getMessage(),
                    'summary' => $this->emptySummary(),
                    'rows' => [],
                ];
            }

            $strippedTemplateSample = false;
            if ($sheetName === 'template_sosok_master') {
                $beforeCount = count($matrix);
                $matrix = $this->stripTemplateExampleRow($matrix);
                $strippedTemplateSample = count($matrix) < $beforeCount && count($matrix) <= 1;
            }

            $result = $this->previewMatrix($matrix);
            if ($strippedTemplateSample && ($result['summary']['total'] ?? 0) === 0) {
                $result['fatal_error'] = 'File template belum berisi data tokoh baru (baris contoh otomatis diabaikan).';
            }

            return $result;
        }

        $content = (string) @file_get_contents($filePath);

        return $this->previewImport($content);
    }

    /**
     * Dry-Run validasi array objek baris hasil edit / hapus dari popup preview frontend.
     *
     * @param  array<int, array<string, mixed>>  $items
     * @return array<string, mixed>
     */
    public function previewRowsArray(array $items): array
    {
        $matrix = [self::CSV_HEADERS];
        $lineNumbers = [];
        foreach ($items as $idx => $item) {
            $row = [];
            foreach (self::CSV_HEADERS as $col) {
                $row[] = (string) ($item[$col] ?? '');
            }
            $matrix[] = $row;
            $lineNumbers[$idx + 1] = isset($item['row_number']) && is_numeric($item['row_number'])
                ? (int) $item['row_number']
                : ($idx + 2);
        }

        return $this->previewMatrix($matrix, $lineNumbers);
    }

    /**
     * Eksekusi Bulk Import langsung dari array baris preview yang sudah diedit / difilter di frontend.
     *
     * @param  array<int, array<string, mixed>>  $items
     * @return array<string, mixed>
     */
    public function executeRowsArray(array $items): array
    {
        return $this->commitPreview($this->previewRowsArray($items));
    }

    /**
     * Eksekusi Bulk Import baik format CSV (.csv) maupun Excel (.xlsx).
     *
     * @return array<string, mixed>
     */
    public function executeImportFile(string $filePath, string $extension = ''): array
    {
        $preview = $this->previewImportFile($filePath, $extension);

        return $this->commitPreview($preview);
    }

    /**
     * Mode Dry-Run / Preview: parse CSV UTF-8, validasi seluruh aturan Brief tanpa menulis ke DB.
     *
     * @return array<string, mixed>
     */
    public function previewImport(string $csvContent): array
    {
        if (! mb_check_encoding($csvContent, 'UTF-8')) {
            return [
                'valid' => false,
                'fatal_error' => 'File CSV wajib menggunakan pengkodean UTF-8.',
                'summary' => $this->emptySummary(),
                'rows' => [],
            ];
        }

        // Hapus UTF-8 BOM opsional
        if (str_starts_with($csvContent, "\xEF\xBB\xBF")) {
            $csvContent = substr($csvContent, 3);
        }

        // Hapus direktif Excel sep=, atau sep=; pada baris pertama bila berasal dari Export CSV
        $csvContent = preg_replace('/^sep\s*=\s*[,;]\s*\r?\n/i', '', $csvContent) ?? $csvContent;

        $handle = fopen('php://temp', 'r+');
        if ($handle === false) {
            throw new \RuntimeException('Gagal membaca konten CSV.');
        }
        fwrite($handle, $csvContent);
        rewind($handle);

        $matrix = [];
        while (($rawRow = fgetcsv($handle, 0, ',')) !== false) {
            $matrix[] = $rawRow;
        }
        fclose($handle);

        return $this->previewMatrix($matrix);
    }

    /**
     * Validasi matriks baris [headerRow, ...dataRows] dari parser CSV maupun XLSX.
     *
     * @param  array<int, array<int, string|null>>  $matrix
     * @param  array<int, int>  $lineNumbers
     * @return array<string, mixed>
     */
    private function previewMatrix(array $matrix, array $lineNumbers = []): array
    {
        if (empty($matrix) || empty($matrix[0])) {
            return [
                'valid' => false,
                'fatal_error' => 'File kosong atau tidak memiliki baris header.',
                'summary' => $this->emptySummary(),
                'rows' => [],
            ];
        }

        $header = $matrix[0];
        $normalizedHeader = array_map(static fn ($col) => trim((string) $col), $header);
        $missingHeaders = array_values(array_diff(self::CSV_HEADERS, $normalizedHeader));
        if (! empty($missingHeaders)) {
            return [
                'valid' => false,
                'fatal_error' => 'Kolom header file tidak sesuai skema 12 kolom baku. Kolom kurang: '.implode(', ', $missingHeaders),
                'summary' => $this->emptySummary(),
                'rows' => [],
            ];
        }

        $headerIndex = array_flip($normalizedHeader);
        $existingSlugs = Tokoh::query()->pluck('id', 'slug')->all();
        $activePolitikIds = Tokoh::query()->where('show_in_politik', true)->pluck('id')->all();
        $issueSlugResolver = $this->buildIssueSlugResolver();

        $parsedRows = [];
        $seenCsvSlugs = [];
        $totalMatrixRows = count($matrix);

        for ($idx = 1; $idx < $totalMatrixRows; $idx++) {
            $lineNumber = $lineNumbers[$idx] ?? ($idx + 1);
            $rawRow = $matrix[$idx];
            if ($rawRow === [null] || empty(array_filter($rawRow, static fn ($v) => trim((string) $v) !== ''))) {
                continue;
            }

            $get = static function (string $col) use ($rawRow, $headerIndex): string {
                $colIdx = $headerIndex[$col] ?? null;

                return $colIdx === null ? '' : trim((string) ($rawRow[$colIdx] ?? ''));
            };

            $errors = [];
            $warnings = [];

            $rawSlug = $get('slug');
            $nama = $get('nama_lengkap_gelar');
            $primaryCategory = $get('primary_category');
            $secondaryTag = $get('secondary_tag');
            $jabatanFormal = $get('jabatan_formal');
            $statusPublikasi = $get('status_publikasi');
            $sosokPekanIni = $get('sosok_pekan_ini');
            $widgetPolitik = $get('tampilkan_widget_politik');
            $isuSektorRaw = $get('isu_sektor');
            $profilSingkat = $get('profil_singkat');
            $biografiSingkat = $get('biografi_singkat');
            $catatanValidasi = $get('catatan_validasi');

            // 1. Validasi Nama & Slug
            if ($nama === '') {
                $errors[] = 'nama_lengkap_gelar wajib diisi.';
            } elseif (mb_strlen($nama) > 255) {
                $errors[] = 'nama_lengkap_gelar maksimal 255 karakter.';
            }

            $finalSlug = $rawSlug;
            if ($finalSlug === '') {
                if ($nama !== '') {
                    $resolvedSlug = Tokoh::uniqueSlugFromName($nama);
                    $finalSlug = $resolvedSlug['slug'];
                    if ($resolvedSlug['collided']) {
                        $warnings[] = "Slug kosong; dibuat otomatis '{$finalSlug}' karena slug dasar '{$resolvedSlug['base_slug']}' sudah terpakai.";
                    } else {
                        $warnings[] = "Slug kosong; dinormalisasi otomatis menjadi '{$finalSlug}'.";
                    }
                } else {
                    $errors[] = 'slug wajib diisi.';
                }
            } else {
                $cleanSlug = Tokoh::normalizePersonSlug($finalSlug);
                if ($cleanSlug === '') {
                    $errors[] = 'slug tidak valid (hanya huruf kecil, angka, dan tanda hubung).';
                } else {
                    if ($cleanSlug !== $finalSlug) {
                        $warnings[] = "Slug '{$finalSlug}' dinormalisasi menjadi '{$cleanSlug}'.";
                    }
                    $finalSlug = $cleanSlug;
                }
                if (mb_strlen($finalSlug) > 150) {
                    $errors[] = 'slug maksimal 150 karakter.';
                }
                if (in_array($finalSlug, Tokoh::RESERVED_CATEGORIES, true)) {
                    $errors[] = "slug '{$finalSlug}' merupakan kata tercadang kategori.";
                }
            }

            if ($finalSlug !== '' && isset($seenCsvSlugs[$finalSlug])) {
                $warnings[] = "Slug '{$finalSlug}' duplikat dengan baris CSV #{$seenCsvSlugs[$finalSlug]}; data terakhir akan menimpa baris sebelumnya.";
            }
            if ($finalSlug !== '') {
                $seenCsvSlugs[$finalSlug] = $lineNumber;
            }

            // 2. Validasi primary_category (case-sensitive exact match 7 taksonomi resmi)
            $primarySlug = self::OFFICIAL_CATEGORIES[$primaryCategory] ?? null;
            if ($primaryCategory === '') {
                $errors[] = 'primary_category wajib diisi.';
            } elseif ($primarySlug === null) {
                $errors[] = "primary_category '{$primaryCategory}' tidak identik (case-sensitive) dengan 7 taksonomi resmi ISF.";
            }

            // 3. Validasi secondary_tag (opsional, '-' atau 1 taksonomi resmi yang berbeda dari primary)
            $secondarySlug = null;
            if ($secondaryTag !== '' && $secondaryTag !== '-') {
                if (str_contains($secondaryTag, '|') || str_contains($secondaryTag, ',')) {
                    $errors[] = 'secondary_tag hanya boleh berisi maksimal 1 kategori atau "-".';
                } elseif (! isset(self::OFFICIAL_CATEGORIES[$secondaryTag])) {
                    $errors[] = "secondary_tag '{$secondaryTag}' bukan salah satu dari 7 taksonomi resmi ISF (atau '-').";
                } elseif ($secondaryTag === $primaryCategory) {
                    $errors[] = 'secondary_tag tidak boleh sama dengan primary_category.';
                } else {
                    $secondarySlug = self::OFFICIAL_CATEGORIES[$secondaryTag];
                }
            }

            // 4. Validasi jabatan_formal
            if ($jabatanFormal === '') {
                $errors[] = 'jabatan_formal wajib diisi.';
            } elseif (mb_strlen($jabatanFormal) > 255) {
                $errors[] = 'jabatan_formal maksimal 255 karakter.';
            }

            // 5. Validasi status_publikasi (default: Draf bila kosong)
            $statusValue = 'draf';
            if ($statusPublikasi === '') {
                $statusValue = 'draf';
            } elseif ($statusPublikasi === 'Draf' || $statusPublikasi === 'draf') {
                $statusValue = 'draf';
            } elseif ($statusPublikasi === 'Terbit' || $statusPublikasi === 'terbit') {
                $statusValue = 'terbit';
            } else {
                $errors[] = "status_publikasi '{$statusPublikasi}' harus bernilai 'Draf' atau 'Terbit'.";
            }

            // 6. Validasi sosok_pekan_ini (Ya/Tidak, default Tidak)
            $isFeatured = false;
            if ($sosokPekanIni !== '' && ! in_array($sosokPekanIni, ['Ya', 'Tidak'], true)) {
                $errors[] = "sosok_pekan_ini '{$sosokPekanIni}' harus bernilai 'Ya' atau 'Tidak'.";
            } else {
                $isFeatured = $sosokPekanIni === 'Ya';
            }

            // 7. Validasi tampilkan_widget_politik (Ya/Tidak, default Tidak)
            $showInPolitik = false;
            if ($widgetPolitik !== '' && ! in_array($widgetPolitik, ['Ya', 'Tidak'], true)) {
                $errors[] = "tampilkan_widget_politik '{$widgetPolitik}' harus bernilai 'Ya' atau 'Tidak'.";
            } else {
                $showInPolitik = $widgetPolitik === 'Ya';
            }

            // 8. Validasi isu_sektor (min 1, maks 3, separator '|', case-sensitive 9 opsi resmi)
            $issueSlugs = [];
            if ($isuSektorRaw === '') {
                $errors[] = 'isu_sektor wajib diisi (minimal 1, maksimal 3 dipisahkan "|").';
            } else {
                $parts = array_values(array_filter(array_map('trim', explode('|', $isuSektorRaw)), static fn ($v) => $v !== ''));
                if (count($parts) === 0) {
                    $errors[] = 'isu_sektor minimal berisi 1 taksonomi isu resmi ISF.';
                } elseif (count($parts) > 3) {
                    $errors[] = 'isu_sektor maksimal hanya boleh berisi 3 item.';
                } else {
                    foreach ($parts as $issueLabel) {
                        if (! array_key_exists($issueLabel, Tokoh::OFFICIAL_ISSUE_TAXONOMY)) {
                            $errors[] = "isu_sektor '{$issueLabel}' tidak sesuai dengan 9 taksonomi isu resmi ISF.";
                            continue;
                        }
                        $resolvedIssueSlug = $issueSlugResolver($issueLabel);
                        if (! in_array($resolvedIssueSlug, $issueSlugs, true)) {
                            $issueSlugs[] = $resolvedIssueSlug;
                        }
                    }
                }
            }

            // 9. Validasi profil_singkat
            if ($profilSingkat === '') {
                $errors[] = 'profil_singkat wajib diisi.';
            } elseif (mb_strlen($profilSingkat) > 200) {
                $warnings[] = 'profil_singkat melebihi 200 karakter (' . mb_strlen($profilSingkat) . ' karakter).';
            }

            $existingId = $finalSlug !== '' ? ($existingSlugs[$finalSlug] ?? null) : null;
            $action = empty($errors) ? ($existingId ? 'update' : 'create') : 'error';

            if ($showInPolitik && $action === 'create' && count($activePolitikIds) >= 4) {
                $warnings[] = 'Widget Politik sudah terisi 4 tokoh; mengaktifkan ini akan menggantikan slot terlama.';
            }

            $roleCategories = array_values(array_filter([$primarySlug, $secondarySlug]));

            $parsedRows[] = [
                'row_number' => $lineNumber,
                'action' => $action,
                'existing_id' => $existingId,
                'slug' => $finalSlug,
                'nama_lengkap_gelar' => $nama,
                'primary_category' => $primaryCategory,
                'secondary_tag' => $secondaryTag !== '' ? $secondaryTag : '-',
                'jabatan_formal' => $jabatanFormal,
                'status_publikasi' => $statusValue === 'terbit' ? 'Terbit' : 'Draf',
                'sosok_pekan_ini' => $isFeatured ? 'Ya' : 'Tidak',
                'tampilkan_widget_politik' => $showInPolitik ? 'Ya' : 'Tidak',
                'isu_sektor' => $isuSektorRaw,
                'profil_singkat' => $profilSingkat,
                'biografi_singkat' => $biografiSingkat,
                'catatan_validasi' => $catatanValidasi,
                'errors' => $errors,
                'warnings' => $warnings,
                'payload' => [
                    'slug' => $finalSlug,
                    'name' => $nama,
                    'role_category' => $primarySlug ?: 'legislatif-politisi',
                    'role_categories' => $roleCategories ?: ['legislatif-politisi'],
                    'position' => $jabatanFormal,
                    'status' => $statusValue,
                    'is_featured' => $isFeatured,
                    'show_in_politik' => $showInPolitik,
                    'issues' => $issueSlugs,
                    'summary_analysis' => mb_substr($profilSingkat, 0, 500),
                    'bio' => $biografiSingkat !== '' ? $biografiSingkat : null,
                    'catatan_validasi' => $catatanValidasi !== '' ? $catatanValidasi : null,
                ],
            ];
        }

        $totalRows = count($parsedRows);
        $createCount = count(array_filter($parsedRows, static fn ($r) => $r['action'] === 'create'));
        $updateCount = count(array_filter($parsedRows, static fn ($r) => $r['action'] === 'update'));
        $errorCount = count(array_filter($parsedRows, static fn ($r) => $r['action'] === 'error'));
        $warningCount = count(array_filter($parsedRows, static fn ($r) => ! empty($r['warnings'])));

        return [
            'valid' => $totalRows > 0 && $errorCount === 0,
            'fatal_error' => $totalRows === 0 ? 'File tidak memiliki baris data.' : null,
            'summary' => [
                'total' => $totalRows,
                'create' => $createCount,
                'update' => $updateCount,
                'errors' => $errorCount,
                'warnings' => $warningCount,
            ],
            'rows' => array_map(static function (array $r) {
                unset($r['payload']);

                return $r;
            }, $parsedRows),
            '_internal_rows' => $parsedRows,
        ];
    }

    /**
     * Eksekusi Bulk Import CSV (Upsert by slug) dalam transaksi database.
     *
     * @return array<string, mixed>
     */
    public function executeImport(string $csvContent): array
    {
        return $this->commitPreview($this->previewImport($csvContent));
    }

    /**
     * @param  array<string, mixed>  $preview
     * @return array<string, mixed>
     */
    private function commitPreview(array $preview): array
    {
        if (! $preview['valid']) {
            return $preview;
        }

        $rowsToProcess = $preview['_internal_rows'] ?? [];
        $created = 0;
        $updated = 0;

        DB::transaction(function () use ($rowsToProcess, &$created, &$updated) {
            foreach ($rowsToProcess as $row) {
                $payload = $row['payload'];
                $slug = $payload['slug'];

                if (! empty($payload['is_featured'])) {
                    $featuredOther = Tokoh::query()
                        ->where('slug', '!=', $slug)
                        ->where('is_featured', true);
                    if ($featuredOther->count() >= 2) {
                        $oldestFeatured = $featuredOther->orderBy('updated_at', 'asc')->orderBy('id', 'asc')->first();
                        if ($oldestFeatured) {
                            $oldestFeatured->update([
                                'is_featured' => false,
                                'is_influential_weekly' => false,
                            ]);
                        }
                    }
                }

                if (! empty($payload['show_in_politik'])) {
                    $activeOther = Tokoh::query()
                        ->where('slug', '!=', $slug)
                        ->where('show_in_politik', true);
                    if ($activeOther->count() >= 4) {
                        $oldest = $activeOther->orderBy('updated_at', 'asc')->orderBy('id', 'asc')->first();
                        if ($oldest) {
                            $oldest->update(['show_in_politik' => false]);
                        }
                    }
                }

                $existing = Tokoh::query()->where('slug', $slug)->first();

                if ($existing) {
                    // Upsert by slug: perbarui metadata CSV tanpa menimpa foto, linimasa, pendidikan, atau policy matrix eksisting.
                    $updateData = [
                        'name' => $payload['name'],
                        'role_category' => $payload['role_category'],
                        'role_categories' => $payload['role_categories'],
                        'position' => $payload['position'],
                        'status' => $payload['status'],
                        'issues' => $payload['issues'],
                        'summary_analysis' => $payload['summary_analysis'],
                    ];

                    if ($payload['bio'] !== null) {
                        $updateData['bio'] = $payload['bio'];
                    }
                    if ($payload['catatan_validasi'] !== null) {
                        $updateData['catatan_validasi'] = $payload['catatan_validasi'];
                    }
                    if ($payload['is_featured']) {
                        $updateData['is_featured'] = true;
                        $updateData['is_influential_weekly'] = true;
                    }
                    if ($payload['show_in_politik']) {
                        $updateData['show_in_politik'] = true;
                    }

                    $existing->update($updateData);
                    $existing->syncIssuesPivot($payload['issues']);
                    $updated++;
                } else {
                    $tokoh = Tokoh::create([
                        'slug' => $slug,
                        'name' => $payload['name'],
                        'role_category' => $payload['role_category'],
                        'role_categories' => $payload['role_categories'],
                        'position' => $payload['position'],
                        'status' => $payload['status'],
                        'issues' => $payload['issues'],
                        'summary_analysis' => $payload['summary_analysis'],
                        'bio' => $payload['bio'],
                        'catatan_validasi' => $payload['catatan_validasi'],
                        'photo_url' => null,
                        'photo_alt' => null,
                        'is_featured' => (bool) $payload['is_featured'],
                        'is_influential_weekly' => (bool) $payload['is_featured'],
                        'show_in_politik' => (bool) $payload['show_in_politik'],
                        'influence_score' => 75,
                        'skor_value' => 75,
                        'skor_period' => 'Pekan Ini',
                        'skor_explanation' => '-',
                        'stats' => [],
                        'matrix_columns' => [],
                        'matrix_rows' => [],
                        'related_articles' => [],
                        'calendar_year' => (int) date('Y'),
                        'calendar_month' => (int) date('n'),
                        'calendar_events' => [],
                    ]);
                    $tokoh->syncIssuesPivot($payload['issues']);
                    $created++;
                }
            }
        });

        IsfCacheService::clearBeranda();
        IsfCacheService::clearAll();
        Cache::flush();

        unset($preview['_internal_rows']);
        $preview['executed'] = true;
        $preview['created'] = $created;
        $preview['updated'] = $updated;

        return $preview;
    }

    /**
     * Peta slug DB (`isf_sosok_issues.slug` & kandidat slug) -> label baku Brief.
     *
     * @return array<string, string>
     */
    private function issueLabelMap(): array
    {
        $map = [];
        foreach (Tokoh::OFFICIAL_ISSUE_TAXONOMY as $label => $candidates) {
            foreach ($candidates as $cand) {
                $map[strtolower($cand)] = $label;
            }
        }

        // Petakan juga record aktual di database berdasarkan kemiripan nama/slug
        foreach (SosokIssue::query()->get(['slug', 'nama']) as $row) {
            $slug = strtolower(trim((string) $row->slug));
            if ($slug === '' || isset($map[$slug])) {
                continue;
            }
            $nama = trim((string) $row->nama);
            foreach (Tokoh::OFFICIAL_ISSUE_TAXONOMY as $label => $candidates) {
                if (strcasecmp($nama, $label) === 0 || str_contains(strtolower($nama), strtolower(explode(' ', $label)[0]))) {
                    $map[$slug] = $label;
                    break;
                }
            }
        }

        return $map;
    }

    /**
     * Resolver label taksonomi resmi -> slug master di `isf_sosok_issues` jika ada.
     */
    private function buildIssueSlugResolver(): \Closure
    {
        $dbSlugs = SosokIssue::query()->pluck('slug')->map(fn ($s) => strtolower(trim((string) $s)))->all();

        return static function (string $label) use ($dbSlugs): string {
            $candidates = Tokoh::OFFICIAL_ISSUE_TAXONOMY[$label] ?? [];
            foreach ($candidates as $cand) {
                if (in_array($cand, $dbSlugs, true)) {
                    return $cand;
                }
            }

            return $candidates[0] ?? strtolower(str_replace(' ', '-', $label));
        };
    }

    /**
     * Hapus baris contoh template (Sri Mulyani) ketika file diunggah dari sheet `template_sosok_master`
     * agar contoh di template tidak ikut tersimpan ke database.
     *
     * @param  array<int, array<int, string|null>>  $matrix
     * @return array<int, array<int, string|null>>
     */
    private function stripTemplateExampleRow(array $matrix): array
    {
        if (count($matrix) < 2 || empty($matrix[0])) {
            return $matrix;
        }

        $normalizedHeader = array_map(static fn ($col) => trim((string) $col), $matrix[0]);
        $headerIndex = array_flip($normalizedHeader);
        $slugIdx = $headerIndex['slug'] ?? null;
        $bioIdx = $headerIndex['biografi_singkat'] ?? null;
        if ($slugIdx === null || $bioIdx === null) {
            return $matrix;
        }

        $sampleSlug = trim((string) ($matrix[1][$slugIdx] ?? ''));
        $sampleBio = trim((string) ($matrix[1][$bioIdx] ?? ''));

        if (
            $sampleSlug === 'sri-mulyani-indrawati'
            && $sampleBio === 'Draf awal untuk bulk import; lengkapi linimasa jabatan, pendidikan, dan rujukan resmi di CMS.'
        ) {
            array_splice($matrix, 1, 1);
        }

        return $matrix;
    }

    /**
     * Baca seluruh baris sheet pertama file Excel (.xlsx) menggunakan ZipArchive + SimpleXML.
     *
     * @return array<int, array<int, string>>
     */
    private function extractRowsFromXlsx(string $filePath, string &$sheetName = ''): array
    {
        $zip = new \ZipArchive();
        if ($zip->open($filePath) !== true) {
            throw new \RuntimeException('File Excel (.xlsx) rusak atau tidak dapat dibuka.');
        }

        $workbookXmlStr = $zip->getFromName('xl/workbook.xml');
        if ($workbookXmlStr !== false) {
            $wb = @simplexml_load_string($workbookXmlStr);
            if ($wb !== false && isset($wb->sheets->sheet[0]['name'])) {
                $sheetName = trim((string) $wb->sheets->sheet[0]['name']);
            }
        }

        $sharedStrings = [];
        $sharedXmlStr = $zip->getFromName('xl/sharedStrings.xml');
        if ($sharedXmlStr !== false) {
            $sst = @simplexml_load_string($sharedXmlStr);
            if ($sst !== false) {
                foreach ($sst->si as $si) {
                    $sharedStrings[] = $this->extractXmlTextNodes($si);
                }
            }
        }

        $sheetPath = 'xl/worksheets/sheet1.xml';
        if ($zip->locateName($sheetPath) === false) {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = $zip->getNameIndex($i);
                if (is_string($name) && preg_match('#^xl/worksheets/sheet\d+\.xml$#i', $name)) {
                    $sheetPath = $name;
                    break;
                }
            }
        }

        $sheetXmlStr = $zip->getFromName($sheetPath);
        $zip->close();

        if ($sheetXmlStr === false) {
            throw new \RuntimeException('Sheet utama tidak ditemukan di dalam file .xlsx.');
        }

        $sheet = @simplexml_load_string($sheetXmlStr);
        if ($sheet === false || ! isset($sheet->sheetData)) {
            throw new \RuntimeException('Struktur XML worksheet tidak valid.');
        }

        $rows = [];
        foreach ($sheet->sheetData->row as $rowNode) {
            $rowCells = [];
            $maxCol = -1;
            $fallbackIdx = 0;

            foreach ($rowNode->c as $c) {
                $ref = (string) ($c['r'] ?? '');
                $letters = preg_replace('/[^A-Z]/i', '', $ref);
                $colIdx = $letters !== '' ? $this->letterToColIndex($letters) : $fallbackIdx;
                $fallbackIdx = $colIdx + 1;
                if ($colIdx > $maxCol) {
                    $maxCol = $colIdx;
                }

                $type = (string) ($c['t'] ?? '');
                if ($type === 's') {
                    $idx = (int) (string) ($c->v ?? -1);
                    $val = $sharedStrings[$idx] ?? '';
                } elseif ($type === 'inlineStr') {
                    $val = isset($c->is) ? $this->extractXmlTextNodes($c->is) : '';
                } elseif ($type === 'b') {
                    $val = ((string) ($c->v ?? '0')) === '1' ? 'TRUE' : 'FALSE';
                } else {
                    $val = (string) ($c->v ?? '');
                }

                $rowCells[$colIdx] = $val;
            }

            if ($maxCol >= 0) {
                $dense = [];
                for ($i = 0; $i <= $maxCol; $i++) {
                    $dense[] = $rowCells[$i] ?? '';
                }
                $rows[] = $dense;
            }
        }

        return $rows;
    }

    private function extractXmlTextNodes(\SimpleXMLElement $node): string
    {
        if (isset($node->t)) {
            return (string) $node->t;
        }
        $buf = '';
        foreach ($node->r as $run) {
            $buf .= (string) ($run->t ?? '');
        }
        if ($buf !== '') {
            return $buf;
        }
        $nodes = $node->xpath('.//*[local-name()="t"]');
        if (is_array($nodes)) {
            foreach ($nodes as $t) {
                $buf .= (string) $t;
            }
        }

        return $buf;
    }

    private function colIndexToLetter(int $index): string
    {
        return self::columnIndexToLetter($index);
    }

    private static function columnIndexToLetter(int $index): string
    {
        $letter = '';
        $num = $index + 1;
        while ($num > 0) {
            $mod = ($num - 1) % 26;
            $letter = chr(65 + $mod) . $letter;
            $num = intdiv($num - 1, 26);
        }

        return $letter;
    }

    private function letterToColIndex(string $letters): int
    {
        $letters = strtoupper($letters);
        $index = 0;
        $len = strlen($letters);
        for ($i = 0; $i < $len; $i++) {
            $index = $index * 26 + (ord($letters[$i]) - 64);
        }

        return max(0, $index - 1);
    }

    private function emptySummary(): array
    {
        return [
            'total' => 0,
            'create' => 0,
            'update' => 0,
            'errors' => 0,
            'warnings' => 0,
        ];
    }
}
