
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('examinations', function (Blueprint $table) {
            $table->id();

            $table->foreignId('academic_year_id')
                ->constrained('academic_years')
                ->restrictOnDelete();

            $table->foreignId('academic_term_id')
                ->constrained('academic_terms')
                ->restrictOnDelete();

            $table->foreignId('school_class_id')
                ->constrained('school_classes')
                ->restrictOnDelete();

            $table->foreignId('subject_id')
                ->constrained('subjects')
                ->restrictOnDelete();

            $table->string('name');
            $table->string('exam_type'); // Quiz, Midterm, Final
            $table->date('exam_date')->nullable();

            $table->decimal('total_marks', 8, 2);
            $table->decimal('passing_marks', 8, 2)->nullable();

            $table->string('status')->default('draft');
            // draft, published, completed

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('examinations');
    }
};
