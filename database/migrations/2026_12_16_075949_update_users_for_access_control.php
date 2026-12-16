<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // The app generates the UUID; the table is empty so NOT NULL is safe.
            $table->uuid('uuid')->unique()->after('id');

            // School-issued login name.
            $table->string('username')->unique()->after('uuid');

            $table->string('status')->default('active')->after('password');
            // active, suspended

            $table->boolean('must_change_password')->default(false)->after('status');
            $table->timestamp('last_login_at')->nullable()->after('must_change_password');
        });

        Schema::table('users', function (Blueprint $table) {
            // Roles now live in role_user.
            $table->dropForeign(['role_id']);
            $table->dropColumn('role_id');

            // Students and parents may not have an email address.
            $table->string('email')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('role_id')
                ->nullable()
                ->after('id')
                ->constrained('roles')
                ->nullOnDelete();
        });

        // Restore one role per user from the pivot table.
        DB::statement(
            'UPDATE users SET role_id = (
                SELECT role_id FROM role_user
                WHERE role_user.user_id = users.id
                ORDER BY role_user.id LIMIT 1
            )'
        );

        Schema::table('users', function (Blueprint $table) {
            // This fails if any user has no email; fix those rows first.
            $table->string('email')->nullable(false)->change();

            $table->dropColumn([
                'uuid',
                'username',
                'status',
                'must_change_password',
                'last_login_at',
            ]);
        });
    }
};