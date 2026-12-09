<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ticket_assignments', function (Blueprint $table) {
            $table->id();

            $table->foreignId('ticket_id')
                ->constrained('tickets')
                ->restrictOnDelete();

            $table->foreignId('technician_id')
                ->constrained('users')
                ->restrictOnDelete();

            $table->foreignId('assigned_by')
                ->constrained('users')
                ->restrictOnDelete();

            $table->dateTime('assigned_at');
            $table->dateTime('ended_at')->nullable();

            $table->text('notes')->nullable();

            $table->unsignedBigInteger('active_ticket_id')
                ->storedAs(
                    'CASE WHEN ended_at IS NULL THEN ticket_id ELSE NULL END'
                );

            $table->unique('active_ticket_id');

            $table->timestamps();

            $table->index(['technician_id', 'ended_at']);
            $table->index(['ticket_id', 'ended_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ticket_assignments');
    }
};