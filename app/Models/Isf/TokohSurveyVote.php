<?php

namespace App\Models\Isf;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TokohSurveyVote extends Model
{
    protected $table = 'isf_tokoh_survey_votes';

    protected $fillable = [
        'tokoh_survey_id',
        'user_id',
        'period_label',
        'scores',
    ];

    protected function casts(): array
    {
        return [
            'scores' => 'array',
        ];
    }

    public function tokohSurvey(): BelongsTo
    {
        return $this->belongsTo(TokohSurvey::class, 'tokoh_survey_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
