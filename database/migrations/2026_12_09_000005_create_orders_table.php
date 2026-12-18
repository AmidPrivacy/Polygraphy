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
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('order_number', 40)->unique();
            $table->string('session_token', 128);
            $table->foreignId('design_id')->constrained()->restrictOnDelete();
            $table->foreignId('product_variant_id')->constrained()->restrictOnDelete();

            $table->string('customer_name', 180);
            $table->string('customer_phone', 50);
            $table->string('customer_email', 180)->nullable();
            $table->text('delivery_address');
            $table->text('delivery_note')->nullable();

            $table->decimal('base_price_azn', 10, 2);
            $table->decimal('discount_amount_azn', 10, 2)->default(0.00);
            $table->decimal('total_price_azn', 10, 2);

            $table->enum('payment_method', ['card_to_card', 'terminal', 'cash']);
            $table->enum('payment_status', ['unpaid', 'pending_verification', 'paid'])->default('unpaid');
            $table->text('payment_note')->nullable();
            $table->timestamp('paid_at')->nullable();

            $table->enum('status', ['pending_confirmation', 'confirmed', 'printing', 'ready', 'shipped', 'cancelled'])
                ->default('pending_confirmation');
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('printed_at')->nullable();
            $table->timestamp('shipped_at')->nullable();

            $table->string('print_file_path', 500)->nullable();
            $table->timestamps();

            $table->index(['status', 'payment_status']);
            $table->index(['payment_method', 'payment_status']);
            $table->index('created_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};
