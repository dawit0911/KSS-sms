<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attendance_records', function (Blueprint $table) {
            $table->foreignId('updated_by')
                ->nullable()
                ->after('recorded_by')
                ->constrained('users')
                ->nullOnDelete();

            $table->string('source')->default('web')->after('remarks');
            // web, telegram, desktop

            // Deleting is a soft delete with a recorded reason.
            $table->softDeletes();
            $table->foreignId('deleted_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->string('deletion_reason')->nullable();

            $table->index('attendance_date');
            $table->index(['attendance_date', 'status']);
        });

        // Append-only history of every change to an attendance record.
        Schema::create('attendance_revisions', function (Blueprint $table) {
            $table->id();

            $table->foreignId('attendance_record_id')
                ->constrained('attendance_records')
                ->restrictOnDelete();

            $table->string('action');
            // created, corrected, deleted, restored

            $table->string('old_status')->nullable();
            $table->string('new_status')->nullable();
            $table->time('old_arrival_time')->nullable();
            $table->time('new_arrival_time')->nullable();
            $table->text('old_remarks')->nullable();
            $table->text('new_remarks')->nullable();

            $table->string('reason')->nullable();
            $table->string('source')->default('web');

            $table->foreignId('changed_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->timestamp('changed_at')->useCurrent();

            $table->index(['attendance_record_id', 'changed_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_revisions');

        Schema::table('attendance_records', function (Blueprint $table) {
            $table->dropIndex(['attendance_date', 'status']);
            $table->dropIndex(['attendance_date']);
            $table->dropConstrainedForeignId('deleted_by');
            $table->dropColumn('deletion_reason');
            $table->dropSoftDeletes();
            $table->dropColumn('source');
            $table->dropConstrainedForeignId('updated_by');
        });
    }
};