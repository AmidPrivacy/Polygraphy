<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Admin metrics filter every table by created_at. orders and
 * ai_generation_logs already have that index; designs did not.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('designs', function (Blueprint $table) {
            $table->index(['created_at', 'template_source_id']);
        });
    }

    public function down(): void
    {
        Schema::table('designs', function (Blueprint $table) {
            $table->dropIndex(['created_at', 'template_source_id']);
        });
    }
};
