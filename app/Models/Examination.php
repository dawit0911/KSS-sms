<?php

namespace App\Models;

use App\Models\Concerns\HasUuid;
use App\Models\Concerns\TracksRowVersion;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Examination extends Model
{
    use HasUuid, TracksRowVersion;

    public const STATUSES = ['draft', 'open', 'closed', 'published'];

    protected $guarded = ['id', 'uuid', 'row_version', 'created_by', 'updated_by'];

    protected function casts(): array
    {
        return [
            'exam_date' => 'date',
            'total_marks' => 'decimal:2',
            'passing_marks' => 'decimal:2',
            'weight' => 'decimal:2',
            'published_at' => 'datetime',
        ];
    }

    public function classSubject(): BelongsTo
    {
        return $this->belongsTo(ClassSubject::class);
    }

    public function academicTerm(): BelongsTo
    {
        return $this->belongsTo(AcademicTerm::class);
    }

    public function publishedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'published_by');
    }
}