<?php

namespace App\Models\Isf;

use App\Models\Concerns\CleansUpLocalMedia;
use App\Models\Concerns\HasPublishStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * Model Surat Pembaca — Kontribusi opini & aspirasi publik dengan alur moderasi redaksi.
 */
class Letter extends Model
{
    use CleansUpLocalMedia, HasPublishStatus;

    /** @var string[] */
    public static array $mediaUrlFields = ['image_url', 'author_avatar'];

    /** @var string[] */
    public static array $mediaEmbeddedFields = ['body'];

    protected $table = 'isf_letters';

    protected $fillable = [
        'user_id',
        'sender_name',
        'sender_email',
        'sender_city',
        'title',
        'slug',
        'category',
        'subcategory',
        'summary',
        'author_role',
        'author_avatar',
        'reading_minutes',
        'image_url',
        'image_alt',
        'link_url',
        'fact_blocks',
        'body',
        'moderation_status',
        'moderated_at',
        'moderated_by',
        'moderation_notes',
        'published_at',
        'order',
        'status',
        'is_hidden',
    ];

    protected $appends = [
        'author_name',
    ];

    public function getAuthorNameAttribute(): ?string
    {
        return $this->sender_name ?: $this->user?->name;
    }

    protected function casts(): array
    {
        return [
            'moderated_at' => 'datetime',
            'published_at' => 'datetime',
            'order' => 'integer',
            'reading_minutes' => 'integer',
            'fact_blocks' => 'array',
            'is_hidden' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function moderator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'moderated_by');
    }

    public function scopeDisetujui(Builder $query): Builder
    {
        return $query->where('moderation_status', 'disetujui');
    }

    public function scopePending(Builder $query): Builder
    {
        return $query->where('moderation_status', 'pending');
    }

    public function scopeDitolak(Builder $query): Builder
    {
        return $query->where('moderation_status', 'ditolak');
    }

    public function scopeVisiblePublic(Builder $query): Builder
    {
        return $query->where(function (Builder $q) {
            $q->where($this->qualifyColumn('is_hidden'), false)
                ->orWhereNull($this->qualifyColumn('is_hidden'));
        });
    }

    protected static function booted(): void
    {
        static::saving(function (self $model) {
            if (empty($model->slug)) {
                $model->slug = Str::slug($model->title);
            }
        });
    }
}

