<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            // One Checkout Session belongs to one order; unique also makes webhook lookups fast.
            $table->string('stripe_session_id')->nullable()->unique()->after('status');
            $table->timestamp('paid_at')->nullable()->after('stripe_session_id');
        });
    }

    public function down(): void
    {
        // The index goes first: SQLite can't drop a column that is still indexed.
        Schema::table('orders', function (Blueprint $table) {
            $table->dropUnique(['stripe_session_id']);
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn(['stripe_session_id', 'paid_at']);
        });
    }
};
