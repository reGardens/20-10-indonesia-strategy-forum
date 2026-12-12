<?php

namespace App\Models\Isf;

use App\Models\Concerns\CleansUpLocalMedia;
use App\Models\Concerns\HasPublishStatus;
use Illuminate\Database\Eloquent\Model;

/**
 * Banner — carousel slides on the public Beranda page.
 */
class Banner extends Model
{
    use CleansUpLocalMedia, HasPublishStatus;

    /** @var string[] */
    public static array $mediaUrlFields = ['image_url', 'desktop_image_url'];

    protected $table = 'isf_banners';

    protected $fillable = [
        'kicker',
        'title',
        'deck',
        'to',
        'image_url',
        'desktop_image_url',
        'image_label',
        'order',
        'status',
    ];

    protected $attributes = [
        'kicker' => 'Sorotan',
        'status' => 'draf',
        'order' => 0,
    ];

    protected function casts(): array
    {
        return [
            'order' => 'integer',
        ];
    }
}
