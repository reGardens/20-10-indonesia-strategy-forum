<?php

namespace App\Models\Isf;

use App\Models\Concerns\HasPublishStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Tag — Label topik untuk pengelompokan dan pencarian artikel ISF.
 */
class Tag extends Model
{
    use HasPublishStatus;

    protected $table = 'isf_tags';

    protected $fillable = [
        'name',
        'slug',
        'description',
        'order',
        'status',
    ];

    protected $attributes = [
        'status' => 'terbit',
        'order' => 0,
    ];

    protected function casts(): array
    {
        return [
            'order' => 'integer',
        ];
    }

    public function articles(): BelongsToMany
    {
        return $this->belongsToMany(Article::class, 'isf_article_tag', 'tag_id', 'article_id')
            ->withTimestamps();
    }
}
