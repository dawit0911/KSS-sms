<?php

namespace App\Models;

use App\Models\Concerns\HasUuid;
use App\Models\Concerns\TracksRowVersion;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class AttendanceRecord extends Model
{
    use HasUuid, SoftDeletes, TracksRowVersion;

    public const STATUSES = ['present', 'absent', 'late', 'excused'];

    protected $guarded = ['id', 'uuid', 'row_version'];

    protected function casts(): array
    {
        return ['attendance_date' => 'date'];
    }

    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(StudentEnrollment::class, 'student_enrollment_id')->withTrashed();
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(AttendanceRevision::class);
    }
}