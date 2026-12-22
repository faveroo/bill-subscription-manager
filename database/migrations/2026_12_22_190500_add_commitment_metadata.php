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
            $table->string('commitment_kind', 16)->default('fixed');
            $table->date('trial_ends_on')->nullable()->index();
            $table->date('renewal_review_on')->nullable()->index();
            $table->date('cancellation_deadline_on')->nullable()->index();
        });

        DB::table('subscriptions')->whereNotNull('installment_count')->update(['commitment_kind' => 'installment']);
    }

    public function down(): void
    {
        if (DB::table('subscriptions')->where(fn ($query) => $query->whereIn('commitment_kind', ['variable', 'contract'])
            ->orWhereNotNull('trial_ends_on')->orWhereNotNull('renewal_review_on')->orWhereNotNull('cancellation_deadline_on'))->exists()) {
            throw new RuntimeException('Commitment metadata exists; restore a verified backup to preserve user-entered dates.');
        }
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->dropIndex(['trial_ends_on']);
            $table->dropIndex(['renewal_review_on']);
            $table->dropIndex(['cancellation_deadline_on']);
            $table->dropColumn(['commitment_kind', 'trial_ends_on', 'renewal_review_on', 'cancellation_deadline_on']);
        });
    }
};
