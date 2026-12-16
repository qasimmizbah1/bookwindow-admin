<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('page_analytics_daily', function (Blueprint $table) {
            $table->id();
            $table->date('view_date');
            $table->string('page_path', 512);
            $table->string('source', 32)->default('direct');
            $table->string('region', 120)->default('Unknown');
            $table->unsignedBigInteger('views')->default(0);
            $table->unique(['view_date', 'page_path', 'source', 'region'], 'page_analytics_daily_unique');
            $table->index(['view_date', 'source', 'region'], 'page_analytics_daily_filters');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('page_analytics_daily');
    }
};
