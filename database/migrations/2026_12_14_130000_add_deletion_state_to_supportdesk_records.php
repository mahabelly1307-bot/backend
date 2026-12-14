<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const ARCHIVED_TABLES = ['users', 'tickets', 'comments', 'departments'];

    private const NEW_ARCHIVE_TABLES = ['attachments', 'knowledge_articles', 'notifications', 'push_subscriptions'];

    public function up(): void
    {
        foreach (self::NEW_ARCHIVE_TABLES as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->softDeletes();
            });
        }

        foreach ([...self::ARCHIVED_TABLES, ...self::NEW_ARCHIVE_TABLES] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->unsignedTinyInteger('etatSup')->virtualAs('CASE WHEN deleted_at IS NULL THEN 0 ELSE 1 END');
            });
        }
    }

    public function down(): void
    {
        foreach (self::NEW_ARCHIVE_TABLES as $name) {
            if (DB::table($name)->whereNotNull('deleted_at')->exists()) {
                throw new LogicException('Le retour au schéma précédent rendrait à nouveau visibles des éléments supprimés.');
            }
        }

        foreach ([...self::ARCHIVED_TABLES, ...self::NEW_ARCHIVE_TABLES] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropColumn('etatSup');
            });
        }

        foreach (self::NEW_ARCHIVE_TABLES as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropSoftDeletes();
            });
        }
    }
};
