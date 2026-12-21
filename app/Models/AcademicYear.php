<?php

namespace App\Models;

use App\Models\Concerns\HasUuid;
use App\Models\Concerns\TracksRowVersion;
use App\Support\EthiopianDate;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AcademicYear extends Model
{
    use HasUuid, TracksRowVersion;

    protected $guarded = ['id', 'uuid', 'row_version'];

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
            'is_current' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function terms(): HasMany
    {
        return $this->hasMany(AcademicTerm::class);
    }

    /** Example: "2019 E.C." (the Ethiopian year in which the school year starts). */
    public function ethiopianLabel(): string
    {
        return EthiopianDate::fromGregorian($this->start_date)['year'].' E.C.';
    }
}