<?php

namespace Database\Factories;

use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Product>
 */
class ProductFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $title = fake()->unique()->words(3, true);

        return [
            'title' => $title,
            'handle' => Str::slug($title) . '-' . fake()->unique()->numberBetween(1, 999999),
            'price' => fake()->randomFloat(2, 20, 200),
            'available' => true,
            'stock' => 50,
            'sizes' => ['S', 'M', 'L'],
            'images' => ['https://example.com/image.jpg'],
            'description' => fake()->sentence(),
            'collection' => null,
            'sort_order' => 0,
        ];
    }
}
