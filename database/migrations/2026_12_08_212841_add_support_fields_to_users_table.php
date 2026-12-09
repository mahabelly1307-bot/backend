<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {

            $table->foreignId('role_id')
                ->nullable()
                ->after('id')
                ->constrained('roles')
                ->restrictOnDelete();

            $table->foreignId('department_id')
                ->nullable()
                ->after('role_id')
                ->constrained('departments')
                ->nullOnDelete();

            $table->string('phone', 30)->nullable();
            $table->string('avatar')->nullable();
            $table->boolean('is_active')->default(true);

            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {

            $table->dropConstrainedForeignId('role_id');
            $table->dropConstrainedForeignId('department_id');

            $table->dropColumn([
                'phone',
                'avatar',
                'is_active'
            ]);

            $table->dropSoftDeletes();
        });
    }
};