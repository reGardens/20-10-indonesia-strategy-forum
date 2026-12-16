<?php

namespace App\Models\Isf;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * MemberInteraction — Menyimpan data Save (Simpan) & Like (Suka)
 * oleh role member pada Artikel, Sosok, dan Survei.
 */
class MemberInteraction extends Model
{
    protected $table = 'isf_member_interactions';

    public const ITEM_ARTIKEL = 'artikel';

    public const ITEM_SOSOK = 'sosok';

    public const ITEM_SURVEI = 'survei';

    public const ITEM_TYPES = [
        self::ITEM_ARTIKEL,
        self::ITEM_SOSOK,
        self::ITEM_SURVEI,
    ];

    public const ACTION_SAVE = 'save';

    public const ACTION_LIKE = 'like';

    public const ACTION_TYPES = [
        self::ACTION_SAVE,
        self::ACTION_LIKE,
    ];

    protected $fillable = [
        'user_id',
        'item_type',
        'item_id',
        'action_type',
    ];

    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'item_id' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
