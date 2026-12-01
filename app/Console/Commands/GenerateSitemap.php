<?php

namespace App\Console\Commands;

use App\Services\Isf\IsfSeoService;
use Illuminate\Console\Command;

class GenerateSitemap extends Command
{
    protected $signature = 'sitemap:generate';

    protected $description = 'Generate sitemap.xml for the public ISF pages';

    public function handle(IsfSeoService $seo): int
    {
        $seo->buildSitemap()->writeToFile(public_path('sitemap.xml'));

        $this->info('Sitemap generated with the published ISF URLs.');

        return self::SUCCESS;
    }
}
