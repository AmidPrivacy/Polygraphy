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
        Schema::create('product_variants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('title_az', 200);
            $table->string('paper_type', 120);
            $table->enum('sides', ['single', 'double'])->default('double');
            $table->unsignedInteger('quantity');
            $table->decimal('printshop_cost_azn', 10, 2);
            $table->decimal('sell_price_azn', 10, 2);
            $table->decimal('template_discount_pct', 5, 2)->default(0.00);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['product_id', 'is_active']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('product_variants');
    }
};
