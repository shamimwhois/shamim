<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Comment;
use App\Models\LlmProvider;
use App\Models\PaymentGateway;
use App\Models\Post;
use App\Models\Product;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     *
     * In production, ONLY PaymentGatewaySeeder, PortfolioSeeder, and
     * LlmProviderSeeder run (creating real gateway & default LLM profiles in a
     * strictly disabled zero-simulation state with empty credentials). Demo
     * accounts, sample articles, and sample products are seeded only in local
     * and testing environments.
     */
    public function run(): void
    {
        $this->call([
            PaymentGatewaySeeder::class,
            PortfolioSeeder::class,
            LlmProviderSeeder::class,
        ]);

        if (app()->isProduction()) {
            $this->command->info(sprintf(
                'Production seed complete: %d real payment gateway profiles, %d default LLM profiles, and dynamic portfolio profile registered.',
                PaymentGateway::query()->count(),
                LlmProvider::query()->count(),
            ));

            return;
        }

        $this->call([
            UserSeeder::class,
            CategorySeeder::class,
            TagSeeder::class,
            PostSeeder::class,
            CommentSeeder::class,
            CommerceSeeder::class,
            CustomerReviewSeeder::class,
        ]);

        $this->command->info(sprintf(
            'Seeded %d users, %d categories, %d tags, %d posts, %d comments, %d products, %d gateways.',
            User::query()->count(),
            Category::query()->count(),
            Tag::query()->count(),
            Post::query()->count(),
            Comment::query()->count(),
            Product::query()->count(),
            PaymentGateway::query()->count(),
        ));
    }
}
