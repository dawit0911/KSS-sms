<?php

namespace App\Policies;

use App\Models\Student;
use App\Models\User;

class StudentPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->isActive() && $actor->hasPermission('students.view');
    }

    public function view(User $actor, Student $student): bool
    {
        return $this->viewAny($actor)
            && Student::visibleTo($actor)->whereKey($student->id)->exists();
    }

    public function create(User $actor): bool
    {
        return $actor->isActive() && $actor->hasPermission('students.create');
    }

    public function update(User $actor, Student $student): bool
    {
        return $actor->isActive()
            && $actor->hasPermission('students.update')
            && $actor->canViewAllStudents();
    }
}