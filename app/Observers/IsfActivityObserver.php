<?php

namespace App\Observers;

use App\Services\Isf\ActivityLogService;
use Illuminate\Database\Eloquent\Model;

class IsfActivityObserver
{
    public function created(Model $model): void
    {
        ActivityLogService::recordModelEvent($model, 'created');
    }

    public function updated(Model $model): void
    {
        ActivityLogService::recordModelEvent($model, 'updated');
    }

    public function deleted(Model $model): void
    {
        ActivityLogService::recordModelEvent($model, 'deleted');
    }
}
