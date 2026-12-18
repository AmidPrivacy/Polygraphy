<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('ai_generation_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('design_id')->nullable()->constrained()->nullOnDelete();
            $table->string('session_token', 128);
            $table->unsignedTinyInteger('attempt_number');
            $table->boolean('has_existing_layout')->default(false);
            $table->unsignedSmallInteger('asset_codes_count')->default(0);
            $table->unsignedInteger('prompt_chars')->default(0);
            $table->unsignedInteger('input_tokens')->default(0);
            $table->unsignedInteger('output_tokens')->default(0);
            $table->decimal('estimated_cost_usd', 10, 6)->default(0);
            $table->boolean('used_fallback')->default(false);
            $table->unsignedInteger('latency_ms')->default(0);
            $table->string('error_message', 500)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index('created_at');
            $table->index('used_fallback');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ai_generation_logs');
    }
};
