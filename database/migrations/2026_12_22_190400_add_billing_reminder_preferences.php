<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('billing_reminders_enabled')->default(false);
            $table->string('billing_reminder_timezone', 64)->default('America/Sao_Paulo');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['billing_reminders_enabled', 'billing_reminder_timezone']);
        });
    }
};
