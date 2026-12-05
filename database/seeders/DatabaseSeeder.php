<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            AdminUserSeeder::class,
            CatalogSeeder::class,
            FeatureSeeder::class,
            ProductFeatureSeeder::class,
            ArticleSeeder::class,
            HomeContentSeeder::class,
            MenuSeeder::class,
            BotKnowledgeSeeder::class,
            TelegramRecipientSeeder::class,
        ]);

        // Fake bot activity for previewing admin pages — never outside local.
        if (app()->isLocal()) {
            $this->call(DemoBotActivitySeeder::class);
        }
    }
}
