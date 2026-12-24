<?php

namespace App\Models;

use App\Models\Concerns\HasFullName;
use App\Models\Concerns\HasUuid;
use App\Models\Concerns\TracksRowVersion;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Student extends Model
{
    use HasFullName, HasUuid, SoftDeletes, TracksRowVersion;

    protected $guarded = ['id', 'uuid', 'row_version', 'created_by', 'updated_by'];

    protected function casts(): array
    {
        return [
            'date_of_birth' => 'date',
            'admission_date' => 'date',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(StudentEnrollment::class);
    }

    public function guardians(): BelongsToMany
    {
        return $this->belongsToMany(Guardian::class, 'parent_student', 'student_id', 'parent_id')
            ->using(ParentStudent::class)
            ->withPivot(ParentStudent::PIVOT_COLUMNS)
            ->withTimestamps();
    }

        /** Students a user may see: school-wide staff see everyone; teachers see their own sections. */
    public function scopeVisibleTo($query, User $user)
    {
        if ($user->canViewAllStudents()) {
            return $query;
        }

        $teacherId = $user->teacher?->id;
        $yearId = AcademicYear::where('is_current', true)->value('id');

        if (! $user->hasRole('teacher') || ! $teacherId || ! $yearId) {
            return $query->whereRaw('1 = 0');
        }

        $sectionIds = TeacherAssignment::where('teacher_id', $teacherId)
            ->where('is_active', true)
            ->whereHas('classSubject', fn ($q) => $q->where('academic_year_id', $yearId))
            ->pluck('section_id')
            ->merge(Section::where('homeroom_teacher_id', $teacherId)->pluck('id'))
            ->unique()
            ->all();

        return $query->whereHas('enrollments', fn ($q) => $q
            ->where('academic_year_id', $yearId)
            ->where('status', 'active')
            ->whereIn('section_id', $sectionIds));
    }
}