<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Indexes for the hot paths: dashboard aggregates, debt lists and the foreign keys
 * PostgreSQL does not index on its own (every nullOnDelete scans them otherwise).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->index(['user_id', 'type', 'occurred_on']);
            $table->index('category_id');
        });

        Schema::table('debts', function (Blueprint $table) {
            $table->index(['user_id', 'kind', 'direction', 'closed_at']);
        });

        Schema::table('debt_payments', function (Blueprint $table) {
            $table->index('transaction_id');
            $table->index('split_from_id');
        });

        Schema::table('recurring_occurrences', function (Blueprint $table) {
            $table->index('transaction_id');
        });

        Schema::table('recurring_payments', function (Blueprint $table) {
            $table->index('category_id');
        });
    }

    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->dropIndex(['user_id', 'type', 'occurred_on']);
            $table->dropIndex(['category_id']);
        });

        Schema::table('debts', function (Blueprint $table) {
            $table->dropIndex(['user_id', 'kind', 'direction', 'closed_at']);
        });

        Schema::table('debt_payments', function (Blueprint $table) {
            $table->dropIndex(['transaction_id']);
            $table->dropIndex(['split_from_id']);
        });

        Schema::table('recurring_occurrences', function (Blueprint $table) {
            $table->dropIndex(['transaction_id']);
        });

        Schema::table('recurring_payments', function (Blueprint $table) {
            $table->dropIndex(['category_id']);
        });
    }
};
