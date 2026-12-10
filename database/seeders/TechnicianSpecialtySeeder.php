<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\User;
use App\Models\Category;

class TechnicianSpecialtySeeder extends Seeder
{
    public function run(): void
    {
        $technicians = User::technicians()->get();
        $categories = Category::active()->get();

        foreach ($technicians as $technician) {
            $ids = $categories
                ->random(min(3, $categories->count()))
                ->pluck('id')
                ->toArray();

            $technician->specialties()
                ->syncWithoutDetaching($ids);
        }
    }
}