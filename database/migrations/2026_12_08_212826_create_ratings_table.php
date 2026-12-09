<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ratings', function (Blueprint $table) {
            $table->id();

            $table->foreignId('ticket_id')
                ->unique()
                ->constrained('tickets')
                ->restrictOnDelete();

            $table->foreignId('user_id')
                ->constrained('users')
                ->restrictOnDelete();

            $table->foreignId('technician_id')
                ->constrained('users')
                ->restrictOnDelete();

            // Critères d'évaluation
            $table->unsignedTinyInteger('quality_score');
            $table->unsignedTinyInteger('speed_score');
            $table->unsignedTinyInteger('communication_score');
            $table->unsignedTinyInteger('professionalism_score');

            // Moyenne automatique des quatre critères
            $table->decimal('score', 3, 2)
                ->storedAs(
                    '(quality_score + speed_score + communication_score + professionalism_score) / 4'
                );

            $table->enum('resolution_status', [
                'yes',
                'partial',
                'no'
            ])->default('yes');

            $table->text('feedback')->nullable();

            $table->timestamps();

            $table->index(['technician_id', 'created_at']);
        });

        DB::statement("
            ALTER TABLE ratings
            ADD CONSTRAINT chk_rating_scores
            CHECK (
                quality_score BETWEEN 1 AND 5
                AND speed_score BETWEEN 1 AND 5
                AND communication_score BETWEEN 1 AND 5
                AND professionalism_score BETWEEN 1 AND 5
            )
        ");
    }

    public function down(): void
    {
        Schema::dropIfExists('ratings');
    }
};