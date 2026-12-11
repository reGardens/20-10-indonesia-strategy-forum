<?php

namespace App\Models\Isf;

use App\Models\Concerns\CleansUpLocalMedia;
use App\Models\Concerns\HasPublishStatus;
use Illuminate\Database\Eloquent\Model;

/**
 * Infografik — Beranda "Infografik Terbaru".
 */
class Infographic extends Model
{
    use CleansUpLocalMedia, HasPublishStatus;

    /** @var string[] */
    public static array $mediaUrlFields = ['image_url'];

    protected $table = 'isf_infographics';

    protected $fillable = [
        'slug',
        'title',
        'category',
        'published_at',
        'image_alt',
        'image_url',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'published_at' => 'date:Y-m-d',
        ];
    }

    /**
     * Public URL of the infographic detail page (/infografik/{slug}); falls back to the list page.
     */
    public function publicUrl(): string
    {
        return $this->slug ? '/infografik/' . $this->slug : '/infografik';
    }
}
