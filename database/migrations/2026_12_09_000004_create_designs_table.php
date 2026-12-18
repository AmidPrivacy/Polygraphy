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
        Schema::create('designs', function (Blueprint $table) {
            $table->id();
            $table->string('session_token', 128)->index();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->string('title', 200)->default('Adsız dizayn');
            $table->longText('layout_json');
            $table->unsignedTinyInteger('ai_generations_used')->default(0);
            $table->unsignedTinyInteger('ai_generations_limit')->default(5);
            $table->unsignedInteger('local_saves_count')->default(0);
            $table->boolean('share_as_template')->default(false);
            $table->boolean('template_approved')->default(false);
            $table->timestamp('template_approved_at')->nullable();
            $table->timestamps();

            $table->index(['share_as_template', 'template_approved']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('designs');
    }
};
