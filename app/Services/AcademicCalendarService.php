<?php

namespace App\Services;

use App\Models\AcademicTerm;
use App\Models\AcademicYear;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AcademicCalendarService
{
    public function __construct(private AuditLogger $audit) {}

    public function createYear(array $data): AcademicYear
    {
        $start = $this->day($data['start_date']);
        $end = $this->day($data['end_date']);

        $this->ensureYearDoesNotOverlap($start, $end);

        $year = AcademicYear::create([
            'name' => $data['name'],
            'start_date' => $start,
            'end_date' => $end,
        ]);

        $this->audit->log('academic_year.created', $year, null, [
            'name' => $year->name,
            'start_date' => $start,
            'end_date' => $end,
        ]);

        return $year;
    }

    public function updateYear(AcademicYear $year, array $data): void
    {
        $start = $this->day($data['start_date']);
        $end = $this->day($data['end_date']);

        $this->ensureYearDoesNotOverlap($start, $end, $year);

        $outside = $year->terms()
            ->where(fn ($query) => $query->where('start_date', '<', $start)->orWhere('end_date', '>', $end))
            ->exists();

        if ($outside) {
            throw ValidationException::withMessages([
                'start_date' => 'Some semesters would fall outside these dates. Change the semesters first.',
            ]);
        }

        $old = [
            'name' => $year->name,
            'start_date' => $year->start_date->toDateString(),
            'end_date' => $year->end_date->toDateString(),
        ];

        $year->update(['name' => $data['name'], 'start_date' => $start, 'end_date' => $end]);

        $this->audit->log('academic_year.updated', $year, $old, [
            'name' => $data['name'],
            'start_date' => $start,
            'end_date' => $end,
        ]);
    }

    public function makeYearCurrent(AcademicYear $year): void
    {
        if (! $year->is_active) {
            throw ValidationException::withMessages(['year' => 'Activate the academic year first.']);
        }

        if ($year->is_current) {
            return;
        }

        DB::transaction(function () use ($year) {
            AcademicYear::where('is_current', true)->whereKeyNot($year->id)->get()
                ->each->update(['is_current' => false]);

            // The current semester must belong to the current year.
            AcademicTerm::where('is_current', true)->get()
                ->each->update(['is_current' => false]);

            $year->update(['is_current' => true]);

            $this->audit->log('academic_year.made_current', $year);
        });
    }

    public function toggleYear(AcademicYear $year): void
    {
        if ($year->is_active && $year->is_current) {
            throw ValidationException::withMessages([
                'year' => 'The current academic year cannot be deactivated. Make another year current first.',
            ]);
        }

        $year->update(['is_active' => ! $year->is_active]);

        $this->audit->log($year->is_active ? 'academic_year.activated' : 'academic_year.deactivated', $year);
    }

    public function createTerm(AcademicYear $year, array $data): AcademicTerm
    {
        $start = $this->day($data['start_date']);
        $end = $this->day($data['end_date']);

        $this->ensureTermFits($year, $start, $end);

        $term = AcademicTerm::create([
            'academic_year_id' => $year->id,
            'name' => $data['name'],
            'start_date' => $start,
            'end_date' => $end,
        ]);

        $this->audit->log('academic_term.created', $term, null, [
            'year' => $year->name,
            'name' => $term->name,
            'start_date' => $start,
            'end_date' => $end,
        ]);

        return $term;
    }

    public function updateTerm(AcademicTerm $term, array $data): void
    {
        $start = $this->day($data['start_date']);
        $end = $this->day($data['end_date']);

        $this->ensureTermFits($term->academicYear, $start, $end, $term);

        $old = [
            'name' => $term->name,
            'start_date' => $term->start_date->toDateString(),
            'end_date' => $term->end_date->toDateString(),
        ];

        $term->update(['name' => $data['name'], 'start_date' => $start, 'end_date' => $end]);

        $this->audit->log('academic_term.updated', $term, $old, [
            'name' => $data['name'],
            'start_date' => $start,
            'end_date' => $end,
        ]);
    }

    public function makeTermCurrent(AcademicTerm $term): void
    {
        if (! $term->is_active) {
            throw ValidationException::withMessages(['term' => 'Activate the semester first.']);
        }

        if (! $term->academicYear->is_current) {
            throw ValidationException::withMessages(['term' => 'Make its academic year current first.']);
        }

        if ($term->is_current) {
            return;
        }

        DB::transaction(function () use ($term) {
            AcademicTerm::where('is_current', true)->whereKeyNot($term->id)->get()
                ->each->update(['is_current' => false]);

            $term->update(['is_current' => true]);

            $this->audit->log('academic_term.made_current', $term);
        });
    }

    public function toggleTerm(AcademicTerm $term): void
    {
        if ($term->is_active && $term->is_current) {
            throw ValidationException::withMessages([
                'term' => 'The current semester cannot be deactivated. Make another semester current first.',
            ]);
        }

        $term->update(['is_active' => ! $term->is_active]);

        $this->audit->log($term->is_active ? 'academic_term.activated' : 'academic_term.deactivated', $term);
    }

    private function ensureYearDoesNotOverlap(string $start, string $end, ?AcademicYear $ignore = null): void
    {
        $overlaps = AcademicYear::query()
            ->when($ignore, fn ($query) => $query->whereKeyNot($ignore->id))
            ->where('start_date', '<=', $end)
            ->where('end_date', '>=', $start)
            ->exists();

        if ($overlaps) {
            throw ValidationException::withMessages([
                'start_date' => 'These dates overlap another academic year.',
            ]);
        }
    }

    private function ensureTermFits(AcademicYear $year, string $start, string $end, ?AcademicTerm $ignore = null): void
    {
        if ($start < $year->start_date->toDateString() || $end > $year->end_date->toDateString()) {
            throw ValidationException::withMessages([
                'start_date' => 'The semester must fall inside its academic year.',
            ]);
        }

        $overlaps = $year->terms()
            ->when($ignore, fn ($query) => $query->whereKeyNot($ignore->id))
            ->where('start_date', '<=', $end)
            ->where('end_date', '>=', $start)
            ->exists();

        if ($overlaps) {
            throw ValidationException::withMessages([
                'start_date' => 'These dates overlap another semester.',
            ]);
        }
    }

    private function day(string $value): string
    {
        return Carbon::parse($value)->toDateString();
    }
}