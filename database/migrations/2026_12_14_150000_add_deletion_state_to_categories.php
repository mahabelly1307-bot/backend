<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            $table->softDeletes();
        });
        Schema::table('categories', function (Blueprint $table) {
            $table->unsignedTinyInteger('etatSup')->virtualAs('CASE WHEN deleted_at IS NULL THEN 0 ELSE 1 END');
        });
    }

    public function down(): void
    {
        if (DB::table('categories')->whereNotNull('deleted_at')->exists()) {
            throw new LogicException('Le retour au schéma précédent rendrait à nouveau visibles des catégories supprimées.');
        }

        Schema::table('categories', function (Blueprint $table) {
            $table->dropColumn('etatSup');
        });
        Schema::table('categories', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });
    }
};
