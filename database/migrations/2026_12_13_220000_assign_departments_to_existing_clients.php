<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $clients = DB::table('users')->whereNull('department_id')
            ->whereIn('role_id', DB::table('roles')->select('id')->where('slug', 'client'));

        if (! $clients->exists()) {
            return;
        }

        $department = DB::table('departments')->where('is_active', true)
            ->orderByRaw('CASE WHEN name = ? THEN 0 ELSE 1 END', ['Commercial'])
            ->orderBy('id')->value('id');
        if ($department === null) {
            $department = DB::table('departments')->where('name', 'Commercial')->value('id')
                ?? DB::table('departments')->insertGetId([
                    'name' => 'Commercial',
                    'description' => 'Gestion commerciale et clients.',
                    'is_active' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
        }

        $clients->update(['department_id' => $department]);
    }

    public function down(): void
    {
        // Conserve les rattachements, qui ont pu être modifiés depuis la migration.
    }
};
