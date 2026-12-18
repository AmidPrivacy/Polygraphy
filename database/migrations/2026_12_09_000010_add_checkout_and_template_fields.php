<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * orders.layout_json: the design as ordered, so later edits don't change what prints.
     * designs.template_source_id: an approved, cleaned template copy points at the
     * customer's design it was made from.
     */
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->longText('layout_json')->nullable()->after('product_variant_id');
        });

        Schema::table('designs', function (Blueprint $table) {
            $table->foreignId('template_source_id')->nullable()->after('template_approved_at')
                ->constrained('designs')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('designs', function (Blueprint $table) {
            $table->dropConstrainedForeignId('template_source_id');
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn('layout_json');
        });
    }
};
