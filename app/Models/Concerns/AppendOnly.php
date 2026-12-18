<?php

namespace App\Models\Concerns;

use LogicException;

trait AppendOnly
{
    public static function bootAppendOnly(): void
    {
        static::updating(function () {
            throw new LogicException('This record is append-only and cannot be changed.');
        });

        static::deleting(function () {
            throw new LogicException('This record is append-only and cannot be deleted.');
        });
    }
}