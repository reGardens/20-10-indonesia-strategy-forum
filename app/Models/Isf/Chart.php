<?php

namespace App\Models\Isf;

use App\Models\Concerns\CleansUpLocalMedia;
use App\Models\Concerns\HasPublishStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Data Grafik — ISF Insight bar chart dataset.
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
        'source_type',
        'article_id',
        'author_name',
        'author_role',
        'author_avatar',
        'read_more_url',
        'unit',
        'data',
        'source_title',
        'source_url',
        'is_beranda',
        'is_sample',
        'sector',
        'order',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'data' => 'array',
            'is_beranda' => 'boolean',
            'is_sample' => 'boolean',
            'article_id' => 'integer',
            'order' => 'integer',
        ];
    }

    public function article(): BelongsTo
    {
        return $this->belongsTo(Article::class, 'article_id');
    }

    /**
     * The primary published Beranda chart (non-sample, ordered 1-based).
     */
    public static function currentBeranda(): ?self
    {
        return static::query()->terbit()
            ->where('is_sample', false)
            ->where('is_beranda', true)
            ->orderBy('order')
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->first();
    }
}
