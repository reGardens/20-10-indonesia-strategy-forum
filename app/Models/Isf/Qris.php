<?php

namespace App\Models\Isf;

use App\Models\Concerns\HasPublishStatus;
use Illuminate\Database\Eloquent\Model;

/**
 * Upload Image QRIS (khusus CMS saja).
 */
class Qris extends Model
{
    use HasPublishStatus;

    protected $table = 'isf_qris';

    protected $fillable = [
        'title',
        'description',
        'image_url',
        'status',
    ];
}
