
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendance_records', function (Blueprint $table) {
            $table->id();

            $table->foreignId('student_enrollment_id')
                ->constrained('student_enrollments')
                ->restrictOnDelete();

            $table->foreignId('recorded_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->date('attendance_date');

            $table->string('status');
            // present, absent, late, excused

            $table->time('arrival_time')->nullable();
            $table->text('remarks')->nullable();

            $table->timestamps();

            $table->unique(
                ['student_enrollment_id', 'attendance_date'],
                'unique_student_daily_attendance'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_records');
    }
};
