<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Tables the desktop app will sync. */
    private array $syncTables = [
        'academic_years', 'academic_terms', 'school_classes', 'sections',
        'subjects', 'class_subjects', 'teacher_assignments',
        'students', 'student_enrollments', 'parents', 'parent_student',
        'teachers', 'attendance_records', 'examinations',
    ];

    /** People tables that record who created or changed a row. */
    private array $auditTables = [
        'students', 'student_enrollments', 'parents', 'teachers',
    ];

    public function up(): void
    {
        foreach ($this->syncTables as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->uuid('uuid')->nullable()->after('id');
                $table->unsignedInteger('row_version')->default(1);
            });

            // Fill any existing rows, then make the UUID required and unique.
            DB::statement("UPDATE `{$name}` SET `uuid` = UUID() WHERE `uuid` IS NULL");

            Schema::table($name, function (Blueprint $table) {
                $table->uuid('uuid')->nullable(false)->change();
                $table->unique('uuid');
                $table->index('updated_at');
            });
        }

        foreach ($this->auditTables as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->foreignId('created_by')
                    ->nullable()
                    ->constrained('users')
                    ->nullOnDelete();

                $table->foreignId('updated_by')
                    ->nullable()
                    ->constrained('users')
                    ->nullOnDelete();
            });
        }

        Schema::table('students', function (Blueprint $table) {
            $table->index(['last_name', 'first_name'], 'students_name_index');
            $table->index('status', 'students_status_index');
        });
    }

    public function down(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->dropIndex('students_name_index');
            $table->dropIndex('students_status_index');
        });

        foreach ($this->auditTables as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropConstrainedForeignId('created_by');
                $table->dropConstrainedForeignId('updated_by');
            });
        }

        foreach ($this->syncTables as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropIndex(['updated_at']);
                $table->dropUnique(['uuid']);
                $table->dropColumn(['uuid', 'row_version']);
            });
        }
    }
};