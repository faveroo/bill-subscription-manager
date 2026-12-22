<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->string('source', 32)->default('manual');
        });

        Schema::create('reviewed_imports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->uuid('batch_id');
            $table->string('fingerprint', 64);
            $table->json('subscription_ids');
            $table->timestamp('created_at');
            $table->unique(['user_id', 'batch_id']);
            $table->unique(['user_id', 'fingerprint']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reviewed_imports');
        Schema::table('subscriptions', fn (Blueprint $table) => $table->dropColumn('source'));
    }
};
