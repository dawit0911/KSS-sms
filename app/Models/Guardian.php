<?php

namespace App\Models;

use App\Models\Concerns\HasFullName;
use App\Models\Concerns\HasUuid;
use App\Models\Concerns\TracksRowVersion;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Guardian extends Model
{
    use HasFullName, HasUuid, SoftDeletes, TracksRowVersion;

    // The table is called "parents"; "Parent" is a reserved word in PHP.
    protected $table = 'parents';

    protected $guarded = ['id', 'uuid', 'row_version', 'created_by', 'updated_by'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function students(): BelongsToMany
    {
        return $this->belongsToMany(Student::class, 'parent_student', 'parent_id', 'student_id')
            ->using(ParentStudent::class)
            ->withPivot(ParentStudent::PIVOT_COLUMNS)
            ->withTimestamps();
    }

    /** Only verified links give access to a child's information. */
    public function verifiedStudents(): BelongsToMany
    {
        return $this->students()->wherePivot('status', 'verified');
    }
}