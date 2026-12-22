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
            $table->unsignedBigInteger('manual_revision')->default(0);
            $table->timestamp('import_reversed_at')->nullable();
        });
        Schema::table('reviewed_imports', function (Blueprint $table) {
            $table->json('snapshot_hashes')->nullable();
            $table->timestamp('reversed_at')->nullable();
        });
    }

    public function down(): void
    {
        if (DB::table('reviewed_imports')->whereNotNull('reversed_at')->orWhereNotNull('snapshot_hashes')->exists()) {
            throw new RuntimeException('Import proof and reversal receipts must be preserved; restore a verified backup.');
        }
        Schema::table('reviewed_imports', fn (Blueprint $table) => $table->dropColumn(['snapshot_hashes', 'reversed_at']));
        Schema::table('subscriptions', fn (Blueprint $table) => $table->dropColumn(['manual_revision', 'import_reversed_at']));
    }
};
