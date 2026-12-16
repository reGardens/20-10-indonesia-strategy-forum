<?php

namespace App\Models\Isf;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ActivityLog extends Model
{
    protected $table = 'isf_activity_logs';

    protected $fillable = [
        'user_id',
        'user_name',
        'user_role',
        'type',
        'type_label',
        'action',
        'action_label',
        'subject_type',
        'subject_id',
        'target_label',
        'category',
        'detail',
        'status',
        'url',
        'meta',
    ];

    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'subject_id' => 'integer',
            'meta' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
