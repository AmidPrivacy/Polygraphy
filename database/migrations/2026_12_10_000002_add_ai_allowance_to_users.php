<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * AI generations are now a per-account allowance (2 after registration)
 * instead of a per-design limit; logs record which account used them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->unsignedSmallInteger('ai_generations_used')->default(0)->after('is_admin');
            $table->unsignedSmallInteger('ai_generations_limit')->default(2)->after('ai_generations_used');
        });

        Schema::table('ai_generation_logs', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable()->after('design_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('ai_generation_logs', function (Blueprint $table) {
            $table->dropConstrainedForeignId('user_id');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['ai_generations_used', 'ai_generations_limit']);
        });
    }
};
