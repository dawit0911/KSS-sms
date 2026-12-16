<?php
namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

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
            ['name' => 'Parent', 'slug' => 'parent', 'description' => 'Views linked children’s academic information.'],
            ['name' => 'Student', 'slug' => 'student', 'description' => 'Views personal academic information and results.'],
        ];

        foreach ($roles as $role) {
            DB::table('roles')->updateOrInsert(
                ['slug' => $role['slug']],
                array_merge($role, [
                    'is_active' => true,
                    'updated_at' => now(),
                    'created_at' => now(),
                ])
            );
        }
    }
}
