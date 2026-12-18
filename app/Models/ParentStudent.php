<?php

namespace App\Models;

use App\Models\Concerns\HasUuid;
use App\Models\Concerns\TracksRowVersion;
use Illuminate\Database\Eloquent\Relations\Pivot;

class ParentStudent extends Pivot
{
    use HasUuid, TracksRowVersion;

    public const PIVOT_COLUMNS = [
        'uuid', 'row_version', 'relationship', 'is_primary_contact',
        'can_receive_notifications', 'status', 'verified_at', 'verified_by',
    ];

    protected $table = 'parent_student';

    public $incrementing = true;

    protected function casts(): array
    {
        return [
            'is_primary_contact' => 'boolean',
            'can_receive_notifications' => 'boolean',
            'verified_at' => 'datetime',
        ];
    }
}