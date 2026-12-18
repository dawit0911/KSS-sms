<?php

namespace App\Models;

use App\Models\Concerns\HasFullName;
use App\Models\Concerns\HasUuid;
use App\Models\Concerns\TracksRowVersion;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Teacher extends Model
{
    use HasFullName, HasUuid, SoftDeletes, TracksRowVersion;

    protected $guarded = ['id', 'uuid', 'row_version', 'created_by', 'updated_by'];

    protected function casts(): array
    {
        return [
            'date_of_birth' => 'date',
            'employment_date' => 'date',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(TeacherAssignment::class);
    }

    public function homeroomSections(): HasMany
    {
        return $this->hasMany(Section::class, 'homeroom_teacher_id');
    }
}