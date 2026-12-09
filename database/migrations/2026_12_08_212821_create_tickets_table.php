<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tickets', function (Blueprint $table) {
            $table->id();

            $table->string('reference', 50)->unique();

            $table->foreignId('user_id')
                ->constrained('users')
                ->restrictOnDelete();

            $table->foreignId('category_id')
                ->constrained('categories')
                ->restrictOnDelete();

            $table->foreignId('priority_id')
                ->constrained('priorities')
                ->restrictOnDelete();

            $table->foreignId('status_id')
                ->constrained('statuses')
                ->restrictOnDelete();

            $table->foreignId('department_id')
                ->nullable()
                ->constrained('departments')
                ->nullOnDelete();

            $table->foreignId('resolved_by')
                ->nullable()
                ->constrained('users')
                ->restrictOnDelete();

            $table->string('title');
            $table->text('description');
            $table->text('resolution')->nullable();

            $table->dateTime('first_response_due_at')->nullable();
            $table->dateTime('first_response_at')->nullable();

            $table->dateTime('due_at')->nullable();
            $table->dateTime('resolved_at')->nullable();
            $table->dateTime('closed_at')->nullable();

            $table->timestamps();
            $table->softDeletes();

            // Index pour les recherches et statistiques
            $table->index(['status_id', 'priority_id']);
            $table->index(['user_id', 'status_id']);
            $table->index('created_at');
            $table->index('due_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tickets');
    }
};