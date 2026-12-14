<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Category;

class CategorySeeder extends Seeder
{
    public function run(): void
    {
        $categories = [
            ['Matériel informatique', 'monitor', '#2563EB',
                'Problèmes liés aux équipements informatiques.'],

            ['Logiciel', 'app-window', '#9333EA',
                'Installation et problèmes des logiciels.'],

            ['Réseau et Internet', 'wifi', '#0891B2',
                'Problèmes de connexion et de réseau.'],

            ['Imprimante', 'printer', '#F97316',
                'Problèmes liés aux imprimantes.'],

            ['Sécurité informatique', 'shield-check', '#DC2626',
                'Incidents liés à la sécurité informatique.'],

            ['Compte utilisateur', 'user-round', '#16A34A',
                'Problèmes de connexion et de comptes.'],

            ['Autre', 'circle-help', '#64748B',
                'Autres demandes de support.'],
        ];

        foreach ($categories as $category) {
            Category::withTrashed()->updateOrCreate(
                ['name' => $category[0]],
                [
                    'icon' => $category[1],
                    'color' => $category[2],
                    'description' => $category[3],
                    'is_active' => true,
                ]
            );
        }
    }
}
