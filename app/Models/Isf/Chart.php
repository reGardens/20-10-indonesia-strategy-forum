<?php

namespace App\Models\Isf;

use App\Models\Concerns\CleansUpLocalMedia;
use App\Models\Concerns\HasPublishStatus;
use Illuminate\Database\Eloquent\Model;

/**
 * Data Grafik — bar chart dataset (SimpleBarChart.vue).
 */
class Chart extends Model
{
    use CleansUpLocalMedia, HasPublishStatus;

    /** @var string[] */
    public static array $mediaUrlFields = ['author_avatar'];

    protected $table = 'isf_charts';

    protected $fillable = [
        'title',
        'description',
        'author_name',
        'author_role',
        'author_avatar',
        'read_more_url',
        'unit',
        'data',
        'source_title',
        'source_url',
        'is_beranda',
        'sector',
        'order',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'data' => 'array',
            'is_beranda' => 'boolean',
        ];
    }

    /**
     * The published Beranda chart (latest updated flagged one).
     */
    public static function currentBeranda(): ?self
    {
        return static::query()->terbit()->where('is_beranda', true)
            ->orderByDesc('updated_at')->orderByDesc('id')->first();
    }
}
