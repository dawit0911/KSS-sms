<?php

namespace Database\Seeders;

use App\Models\Role;
use Illuminate\Database\Seeder;

class RoleSeeder extends Seeder
{
    public function run(): void
    {
        $roles = [
            ['name' => 'Super Admin', 'slug' => 'super-admin', 'description' => 'Manages the entire school management system.'],
            ['name' => 'School Admin', 'slug' => 'school-admin', 'description' => 'Manages school operations and settings.'],
            ['name' => 'Registrar', 'slug' => 'registrar', 'description' => 'Manages student records, enrollment, and classes.'],
            ['name' => 'Academic Head', 'slug' => 'academic-head', 'description' => 'Oversees academic activities, exams, and results.'],
            ['name' => 'Teacher', 'slug' => 'teacher', 'description' => 'Manages assigned classes, attendance, and grades.'],
            ['name' => 'Parent', 'slug' => 'parent', 'description' => "Views linked children's academic information."],
            ['name' => 'Student', 'slug' => 'student', 'description' => 'Views personal academic information and results.'],
        ];

        foreach ($roles as $data) {
            $role = Role::firstOrNew(['slug' => $data['slug']]);

            $role->name = $data['name'];
            $role->description = $data['description'];

            // Only set on first creation, so a deactivated role stays deactivated.
            if (! $role->exists) {
                $role->is_active = true;
            }

            $role->save();
        }
    }
}