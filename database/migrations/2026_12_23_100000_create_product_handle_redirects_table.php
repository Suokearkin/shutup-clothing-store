<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_handle_redirects', function (Blueprint $table) {
            $table->id();
            // Deleting a product removes its old addresses with it.
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('handle')->unique();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_handle_redirects');
    }
};
