<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('role_user', function (Blueprint $table) {
            $table->id();

            $table->foreignId('user_id')
                ->constrained('users')
                ->cascadeOnDelete();

            // A role that is assigned to users cannot be deleted.
            $table->foreignId('role_id')
                ->constrained('roles')
                ->restrictOnDelete();

            $table->foreignId('assigned_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->timestamps();

            $table->unique(['user_id', 'role_id']);
        });

        // Keep any existing single-role assignments (currently none).
        DB::statement(
            'INSERT INTO role_user (user_id, role_id, created_at, updated_at)
             SELECT id, role_id, NOW(), NOW() FROM users WHERE role_id IS NOT NULL'
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('role_user');
    }
};