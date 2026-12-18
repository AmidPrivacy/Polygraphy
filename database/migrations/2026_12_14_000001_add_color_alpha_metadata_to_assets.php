<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('assets', function (Blueprint $table) {
            $table->decimal('aspect_ratio', 8, 4)->nullable()->after('height_px');
            $table->boolean('has_alpha')->default(false)->after('aspect_ratio');
            $table->json('dominant_colors')->nullable()->after('has_alpha');
        });
    }

    public function down(): void
    {
        Schema::table('assets', function (Blueprint $table) {
            $table->dropColumn(['aspect_ratio', 'has_alpha', 'dominant_colors']);
        });
    }
};
