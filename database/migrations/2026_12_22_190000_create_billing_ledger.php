<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->date('first_due_date')->nullable();
            $table->unsignedTinyInteger('anchor_day')->nullable();
            $table->unsignedInteger('installment_count')->nullable();
            $table->date('ledger_resume_on')->nullable();
        });

        // Prefer the actual current due date; never reconstruct old charges from
        // the legacy history (the previous scheduler populated it automatically).
        DB::table('subscriptions')->whereNotNull('next_billing_date')
            ->update(['first_due_date' => DB::raw('next_billing_date')]);
        DB::table('subscriptions')->whereNotNull('last_billing')->select('id', 'last_billing')->chunkById(500, function ($rows) {
            foreach ($rows as $row) {
                DB::table('subscriptions')->where('id', $row->id)->update(['anchor_day' => (int) substr($row->last_billing, 8, 2)]);
            }
        });

        Schema::create('billing_occurrences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('subscription_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('installment_index');
            $table->date('due_date');
            $table->unsignedBigInteger('amount_cents');
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('voided_at')->nullable();
            $table->unsignedBigInteger('paid_amount_cents')->nullable();
            $table->timestamps();
            $table->unique(['subscription_id', 'installment_index']);
            $table->index(['due_date', 'paid_at']);
        });

        Schema::table('billing_history', function (Blueprint $table) {
            $table->foreignId('billing_occurrence_id')->nullable()->unique()->constrained('billing_occurrences')->nullOnDelete();
        });

        Schema::create('subscription_price_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('subscription_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('amount_cents');
            $table->unsignedInteger('effective_index');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        // A non-empty ledger must be exported/backed up explicitly before any
        // destructive rollback. Prefer restoring a complete database snapshot.
        if (DB::table('billing_occurrences')->exists() || DB::table('subscription_price_history')->exists()) {
            throw new RuntimeException('Billing ledger is not empty; restore an audited backup instead of dropping financial records.');
        }
        Schema::dropIfExists('subscription_price_history');
        Schema::table('billing_history', function (Blueprint $table) {
            $table->dropConstrainedForeignId('billing_occurrence_id');
        });
        Schema::dropIfExists('billing_occurrences');
        Schema::table('subscriptions', fn (Blueprint $table) => $table->dropColumn([
            'first_due_date', 'anchor_day', 'installment_count', 'ledger_resume_on',
        ]));
    }
};
