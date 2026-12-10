<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use App\Models\KnowledgeArticle;
use App\Models\Category;
use App\Models\User;

class KnowledgeArticleSeeder extends Seeder
{
    public function run(): void
    {
        $author = User::where(
            'email',
            'admin@supportdesk.test'
        )->firstOrFail();

        $articles = [
            [
                'Comment réinitialiser mon mot de passe ?',
                'Compte utilisateur',
                'Cliquez sur Mot de passe oublié et suivez les instructions reçues par email.',
            ],
            [
                'Mon ordinateur ne démarre pas',
                'Matériel informatique',
                'Vérifiez le câble électrique et la prise de courant avant de contacter le support.',
            ],
            [
                'Comment résoudre un problème Wi-Fi ?',
                'Réseau et Internet',
                'Vérifiez que le Wi-Fi est activé et reconnectez-vous au réseau autorisé.',
            ],
            [
                'Mon imprimante ne fonctionne pas',
                'Imprimante',
                'Vérifiez les câbles, le papier et les paramètres de votre imprimante.',
            ],
            [
                'Comment installer un logiciel ?',
                'Logiciel',
                'Contactez le support pour vérifier que le logiciel est autorisé.',
            ],
            [
                'Comment protéger mon compte ?',
                'Sécurité informatique',
                'Utilisez un mot de passe unique et activez la double authentification si disponible.',
            ],
            [
                'Comment créer un ticket ?',
                'Autre',
                'Connectez-vous à SupportDesk puis cliquez sur Nouveau ticket.',
            ],
            [
                'Comment suivre ma réclamation ?',
                'Autre',
                'Accédez à Mes tickets pour consulter le statut de votre demande.',
            ],
            [
                'Comment évaluer mon technicien ?',
                'Autre',
                'Après la clôture du ticket, attribuez une note pour chaque critère.',
            ],
            [
                'Comment joindre un fichier ?',
                'Autre',
                'Utilisez le bouton Ajouter une pièce jointe dans votre ticket.',
            ],
        ];

        foreach ($articles as $article) {

            $category = Category::where(
                'name',
                $article[1]
            )->firstOrFail();

            KnowledgeArticle::firstOrCreate(
                ['slug' => Str::slug($article[0])],
                [
                    'title' => $article[0],
                    'category_id' => $category->id,
                    'user_id' => $author->id,
                    'content' => $article[2],
                    'is_published' => true,
                    'published_at' => now(),
                    'views' => fake()->numberBetween(0, 200),
                ]
            );
        }
    }
}