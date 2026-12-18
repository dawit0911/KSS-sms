<?php

namespace App\Models\Concerns;

trait TracksRowVersion
{
    public static function bootTracksRowVersion(): void
    {
        static::creating(function ($model) {
            $model->row_version ??= 1;
        });

        static::updating(function ($model) {
            if ($model->isDirty() && ! $model->isDirty('row_version')) {
                $model->row_version = ((int) $model->getOriginal('row_version')) + 1;
            }
        });
    }
}