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
        if (Schema::hasColumn('productions', 'publication_img')) {
            Schema::table('productions', function (Blueprint $table) {
                $table->text('publication_img')->nullable()->change();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasColumn('productions', 'publication_img')) {
            Schema::table('productions', function (Blueprint $table) {
                $table->text('publication_img')->nullable(false)->change();
            });
        }
    }
};
