<?php

namespace App\Models\Isf;

use App\Models\Concerns\HasPublishStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class SosokPolicy extends Model
{
    use HasFactory, HasPublishStatus;

    protected $table = 'isf_sosok_policies';

    protected $fillable = [
        'nama',
        'slug',
        'deskripsi',
        'urutan',
        'status',
    ];

    protected $casts = [
        'urutan' => 'integer',
    ];

    public function tokohs(): BelongsToMany
    {
        return $this->belongsToMany(Tokoh::class, 'isf_tokoh_policy', 'policy_id', 'tokoh_id')
            ->withTimestamps();
    }
}
