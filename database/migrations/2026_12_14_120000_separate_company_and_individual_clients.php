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
            $table->foreignId('company_id')->nullable()->unique()->constrained()->restrictOnDelete();
        });
        Schema::table('tickets', function (Blueprint $table) {
            $table->foreignId('company_id')->nullable()->constrained()->restrictOnDelete();
            $table->index('company_id');
        });
        Schema::table('departments', function (Blueprint $table) {
            $table->softDeletes();
        });

        DB::transaction(function () {
            $clientRole = DB::table('roles')->where('slug', 'client')->first();
            DB::table('roles')->where('slug', 'client')->update(['name' => 'Client individuel']);
            $companyRole = DB::table('roles')->insertGetId([
                'slug' => 'company_client',
                'name' => 'Responsable entreprise',
                'description' => 'Suit les réclamations et gère les services de son entreprise.',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            if ($clientRole) {
                $owners = DB::table('users')->join('departments', 'departments.id', '=', 'users.department_id')
                    ->where('users.role_id', $clientRole->id)->whereNull('users.deleted_at')
                    ->where('departments.company_id', '!=', 1)
                    ->groupBy('departments.company_id')->havingRaw('COUNT(*) = 1')
                    ->selectRaw('departments.company_id, MIN(users.id) AS user_id')->get();

                foreach ($owners as $owner) {
                    DB::table('users')->where('id', $owner->user_id)
                        ->update(['company_id' => $owner->company_id, 'role_id' => $companyRole]);
                }
            }

            DB::table('tickets')->whereIn('department_id', DB::table('departments')->select('id')->where('company_id', '!=', 1))
                ->update(['company_id' => DB::table('departments')->select('company_id')->whereColumn('departments.id', 'tickets.department_id')]);
        });
    }

    public function down(): void
    {
        $role = DB::table('roles')->where('slug', 'client')->value('id');
        $companyRole = DB::table('roles')->where('slug', 'company_client')->value('id');
        if ($role !== null) {
            DB::table('users')->where('role_id', $companyRole)->update(['role_id' => $role]);
            DB::table('roles')->where('id', $role)->update(['name' => 'Client']);
        }
        DB::table('roles')->where('id', $companyRole)->delete();

        Schema::table('departments', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });
        Schema::table('tickets', function (Blueprint $table) {
            $table->dropForeign(['company_id']);
        });
        Schema::table('tickets', function (Blueprint $table) {
            $table->dropIndex(['company_id']);
            $table->dropColumn('company_id');
        });
        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign(['company_id']);
        });
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['company_id']);
            $table->dropColumn('company_id');
        });
    }
};
