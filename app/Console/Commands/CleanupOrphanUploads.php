<?php

namespace App\Console\Commands;

use App\Services\Isf\LocalMediaStorageService;
use Illuminate\Console\Command;

class CleanupOrphanUploads extends Command
{
    protected $signature = 'isf:cleanup-orphan-uploads
                            {--dry-run : Tampilkan daftar file yatim tanpa menghapusnya}
                            {--min-age-minutes=60 : Lewati file yang baru diupload dalam N menit terakhir}';

    protected $description = 'Bersihkan file gambar/media di storage/app/public/uploads yang tidak lagi direferensikan oleh database.';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $minAgeMinutes = max(0, (int) $this->option('min-age-minutes'));

        $result = LocalMediaStorageService::cleanupOrphanUploads($dryRun, $minAgeMinutes);

        $freedKb = number_format($result['freed_bytes'] / 1024, 2);
        $orphanCount = count($result['orphans']);

        if ($dryRun) {
            $this->info("[Dry Run] Memindai {$result['scanned']} file. Ditemukan {$orphanCount} file yatim (~{$freedKb} KB), {$result['skipped_recent']} file baru dilewati.");
            foreach ($result['orphans'] as $orphan) {
                $this->line(' - ' . $orphan['path'] . ' (' . number_format($orphan['size'] / 1024, 2) . ' KB)');
            }

            return self::SUCCESS;
        }

        $this->info("Selesai memindai {$result['scanned']} file. Menghapus {$result['deleted_count']} file yatim (~{$freedKb} KB dibebaskan), {$result['skipped_recent']} file baru dilewati.");

        return self::SUCCESS;
    }
}
