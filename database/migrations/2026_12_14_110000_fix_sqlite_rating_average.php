<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->replaceSqliteScore('4.0');
    }

    public function down(): void
    {
        $this->replaceSqliteScore('4');
    }

    private function replaceSqliteScore(string $divisor): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            return;
        }

        // SQLite can add a virtual generated column to a populated table.
        DB::transaction(function () use ($divisor) {
            Schema::table('ratings', function (Blueprint $table) {
                $table->renameColumn('score', 'previous_score');
            });

            Schema::table('ratings', function (Blueprint $table) use ($divisor) {
                $table->decimal('score', 3, 2)->virtualAs(
                    "(quality_score + speed_score + communication_score + professionalism_score) / {$divisor}"
                );
            });

            Schema::dropColumns('ratings', 'previous_score');
        });
    }
};
