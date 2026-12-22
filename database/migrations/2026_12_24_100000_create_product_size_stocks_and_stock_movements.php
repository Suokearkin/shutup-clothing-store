<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_size_stocks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('size', 20);
            $table->unsignedInteger('stock')->default(0);
            $table->timestamps();

            $table->unique(['product_id', 'size']);
        });

        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('size', 20)->nullable();
            $table->integer('change');
            $table->integer('stock_after');
            $table->string('reason', 20); // checkout, cancel, admin
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();

            $table->index(['product_id', 'created_at']);
        });

        // Existing products had one stock number for all sizes. Split it across
        // the sizes so the total is unchanged; the admin can then adjust each size.
        DB::table('products')->orderBy('id')->each(function ($product) {
            $sizes = json_decode($product->sizes ?? '[]', true) ?: [];
            $sizes = array_values(array_unique(array_filter(array_map('strval', $sizes), fn ($s) => $s !== '')));
            if ($sizes === []) {
                return;
            }

            $base = intdiv(max(0, (int) $product->stock), count($sizes));
            $extra = max(0, (int) $product->stock) % count($sizes);

            foreach ($sizes as $i => $size) {
                DB::table('product_size_stocks')->insert([
                    'product_id' => $product->id,
                    'size' => $size,
                    'stock' => $base + ($i < $extra ? 1 : 0),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_movements');
        Schema::dropIfExists('product_size_stocks');
    }
};
