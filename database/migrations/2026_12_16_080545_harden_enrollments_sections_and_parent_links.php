<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Enrollment history must not vanish if a student row is removed.
        Schema::table('student_enrollments', function (Blueprint $table) {
            $table->dropForeign(['student_id']);
        });

        Schema::table('student_enrollments', function (Blueprint $table) {
            $table->foreign('student_id')
                ->references('id')
                ->on('students')
                ->restrictOnDelete();

            $table->softDeletes();
        });

        // Each section can have a homeroom teacher who takes attendance.
        Schema::table('sections', function (Blueprint $table) {
            $table->foreignId('homeroom_teacher_id')
                ->nullable()
                ->after('capacity')
                ->constrained('teachers')
                ->restrictOnDelete();
        });

        // Parent links start unverified; only verified links grant access.
        Schema::table('parent_student', function (Blueprint $table) {
            $table->string('status')
                ->default('pending')
                ->after('can_receive_notifications');
            // pending, verified, revoked

            $table->timestamp('verified_at')->nullable()->after('status');

            $table->foreignId('verified_by')
                ->nullable()
                ->after('verified_at')
                ->constrained('users')
                ->nullOnDelete();

            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::table('parent_student', function (Blueprint $table) {
            $table->dropIndex(['status']);
            $table->dropConstrainedForeignId('verified_by');
            $table->dropColumn(['status', 'verified_at']);
        });

        Schema::table('sections', function (Blueprint $table) {
            $table->dropConstrainedForeignId('homeroom_teacher_id');
        });

        Schema::table('student_enrollments', function (Blueprint $table) {
            $table->dropSoftDeletes();
            $table->dropForeign(['student_id']);
        });

        Schema::table('student_enrollments', function (Blueprint $table) {
            $table->foreign('student_id')
                ->references('id')
                ->on('students')
                ->cascadeOnDelete();
        });
    }
};