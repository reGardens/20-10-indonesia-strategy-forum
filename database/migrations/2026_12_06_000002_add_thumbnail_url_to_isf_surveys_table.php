<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('isf_surveys')) {
            return;
        }

        if (! Schema::hasColumn('isf_surveys', 'thumbnail_url')) {
            Schema::table('isf_surveys', function (Blueprint $table) {
                $table->string('thumbnail_url', 500)->nullable()->after('institution');
            });
        }

        $topicThumbnails = [
            'politik' => '/images/survei/survei-politik.jpg',
            'ekonomi' => '/images/survei/survei-ekonomi.jpg',
            'hukum' => '/images/survei/survei-hukum.jpg',
            'sosial' => '/images/survei/survei-sosial.jpg',
        ];

        $surveys = DB::table('isf_surveys')
            ->where(function ($query) {
                $query->whereNull('thumbnail_url')
                    ->orWhere('thumbnail_url', '');
            })
            ->get(['id', 'topic']);

        foreach ($surveys as $survey) {
            $topic = strtolower((string) ($survey->topic ?? 'politik'));
            DB::table('isf_surveys')
                ->where('id', $survey->id)
                ->update([
                    'thumbnail_url' => $topicThumbnails[$topic] ?? '/images/survei/survei-politik.jpg',
                ]);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('isf_surveys') && Schema::hasColumn('isf_surveys', 'thumbnail_url')) {
            Schema::table('isf_surveys', function (Blueprint $table) {
                $table->dropColumn('thumbnail_url');
            });
        }
    }
};
