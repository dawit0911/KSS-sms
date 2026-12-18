<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('examinations')->exists()) {
            throw new RuntimeException('examinations has data; migrate it manually first.');
        }

        Schema::table('examinations', function (Blueprint $table) {
            $table->dropConstrainedForeignId('academic_year_id');
            $table->dropConstrainedForeignId('school_class_id');
            $table->dropConstrainedForeignId('subject_id');
        });

        Schema::table('examinations', function (Blueprint $table) {
            $table->foreignId('class_subject_id')
                ->after('uuid')
                ->constrained('class_subjects')
                ->restrictOnDelete();

            // Share of the term result, set before publishing.
            $table->decimal('weight', 5, 2)->nullable()->after('passing_marks');

            // draft, open, closed, published
            $table->timestamp('published_at')->nullable()->after('status');
            $table->foreignId('published_by')
                ->nullable()
                ->after('published_at')
                ->constrained('users')
                ->nullOnDelete();

            $table->foreignId('created_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->foreignId('updated_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->unique(
                ['class_subject_id', 'academic_term_id', 'name'],
                'unique_exam_per_class_subject_term'
            );
        });
    }

    public function down(): void
    {
        if (DB::table('examinations')->exists()) {
            throw new RuntimeException('examinations has data; cannot roll back safely.');
        }

        Schema::table('examinations', function (Blueprint $table) {
            $table->dropUnique('unique_exam_per_class_subject_term');
            $table->dropConstrainedForeignId('updated_by');
            $table->dropConstrainedForeignId('created_by');
            $table->dropConstrainedForeignId('published_by');
            $table->dropColumn(['published_at', 'weight']);
            $table->dropConstrainedForeignId('class_subject_id');
        });

        Schema::table('examinations', function (Blueprint $table) {
            $table->foreignId('academic_year_id')->constrained('academic_years')->restrictOnDelete();
            $table->foreignId('school_class_id')->constrained('school_classes')->restrictOnDelete();
            $table->foreignId('subject_id')->constrained('subjects')->restrictOnDelete();
        });
    }
};