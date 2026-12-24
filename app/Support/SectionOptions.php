<?php

namespace App\Support;

use App\Models\Section;
use Illuminate\Support\Collection;

class SectionOptions
{
    /** Active sections of active classes, ordered by class and then section name. */
    public static function active(): Collection
    {
        return Section::with('schoolClass')
            ->where('is_active', true)
            ->whereHas('schoolClass', fn ($query) => $query->where('is_active', true))
            ->get()
            ->sortBy(fn (Section $section) => sprintf(
                '%03d-%s-%s',
                $section->schoolClass->sort_order,
                $section->schoolClass->name,
                $section->name
            ))
            ->values();
    }
}