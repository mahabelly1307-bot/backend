<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('companies', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150)->unique();
            $table->timestamps();
        });

        DB::table('companies')->insert([
            'id' => 1,
            'name' => 'SupportDesk (interne et historique)',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Schema::table('departments', function (Blueprint $table) {
            $table->foreignId('company_id')->default(1)->constrained()->restrictOnDelete();
        });

        Schema::table('departments', function (Blueprint $table) {
            $table->unique(['company_id', 'name']);
            $table->dropUnique(['name']);
        });
    }

    public function down(): void
    {
        if (DB::table('companies')->where('id', '!=', 1)->exists()) {
            throw new LogicException('Transférez les données des entreprises avant de revenir au schéma précédent.');
        }

        Schema::table('departments', function (Blueprint $table) {
            $table->unique('name');
            $table->dropUnique(['company_id', 'name']);
            $table->dropConstrainedForeignId('company_id');
        });

        Schema::dropIfExists('companies');
    }
};
