<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('handle')->unique();
            $table->decimal('price', 10, 2);
            $table->boolean('available')->default(true);
            $table->json('sizes')->nullable();
            $table->json('images')->nullable();
            // MySQL doesn't allow a default on TEXT; the app always stores a string (see Admin\ProductController).
            $table->text('description')->nullable();
            $table->string('collection')->nullable();
            $table->integer('sort_order')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
