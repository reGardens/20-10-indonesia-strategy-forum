<?php

namespace App\Models\Isf;

use App\Models\Concerns\HasPublishStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Category — taxonomical category for ISF content (Artikel, Infografik, Isu, dll.)
 */
class Category extends Model
{
    use HasPublishStatus;

    protected $table = 'isf_categories';

    protected $fillable = [
        'parent_id',
        'name',
        'slug',
        'rubrik_key',
        'description',
        'color',
        'order',
        'status',
        // false = disembunyikan dari menu header & side menu landing page (halaman/konten tetap ada).
        'show_in_menu',
    ];

    protected $attributes = [
        'status' => 'terbit',
        'order' => 0,
        // show_in_menu sengaja tidak diberi default di sini: default true ada di kolom DB. Default model
        // akan ikut di-insert oleh migration seed lama yang berjalan sebelum kolom ini dibuat (DB baru/CI).
    ];

    protected function casts(): array
    {
        return [
            'parent_id' => 'integer',
            'order' => 'integer',
            'show_in_menu' => 'boolean',
        ];
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('order', 'asc')->orderBy('id', 'asc');
    }

    public function scopeRoots(Builder $query): Builder
    {
        return $query->whereNull('parent_id');
    }

    public function scopeSubcategories(Builder $query): Builder
    {
        return $query->whereNotNull('parent_id');
    }
}
