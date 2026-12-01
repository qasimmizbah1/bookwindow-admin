<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('testimonials', function (Blueprint $table) {
            $table->id();
            $table->string('source', 32)->default('manual')->index(); // 'google' | 'manual'
            $table->string('external_id')->nullable()->unique();
            $table->string('name');
            $table->string('location')->nullable();
            $table->string('avatar_url', 512)->nullable();
            $table->unsignedTinyInteger('rating')->default(5)->index();
            $table->text('review');
            $table->timestamp('review_time')->nullable()->index();
            $table->boolean('is_active')->default(true)->index();
            $table->integer('sort_order')->default(0);
            $table->timestamps();
        });

        // Seed existing static storefront testimonials so they are manageable in Admin
        $now = now();
        DB::table('testimonials')->insert([
            [
                'source' => 'manual',
                'external_id' => null,
                'name' => 'Rahul Sharma',
                'location' => 'Jaipur, Rajasthan',
                'avatar_url' => null,
                'rating' => 5,
                'review' => 'Ordered my competitive exam books from BookWindow.in and received them within 2 days. Packaging was neat and all editions were 100% genuine.',
                'review_time' => $now,
                'is_active' => true,
                'sort_order' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'source' => 'manual',
                'external_id' => null,
                'name' => 'Priya Meena',
                'location' => 'Udaipur, Rajasthan',
                'avatar_url' => null,
                'rating' => 5,
                'review' => 'Very smooth ordering experience with Cash on Delivery. The WhatsApp tracking updates made it easy to follow my parcel until delivery.',
                'review_time' => $now,
                'is_active' => true,
                'sort_order' => 2,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'source' => 'manual',
                'external_id' => null,
                'name' => 'Ankit Verma',
                'location' => 'Delhi',
                'avatar_url' => null,
                'rating' => 5,
                'review' => 'Found latest syllabus books that were out of stock in local shops. Dispatch was quick and customer support answered my query promptly.',
                'review_time' => $now,
                'is_active' => true,
                'sort_order' => 3,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'source' => 'manual',
                'external_id' => null,
                'name' => 'Neha Choudhary',
                'location' => 'Jodhpur, Rajasthan',
                'avatar_url' => null,
                'rating' => 4,
                'review' => 'Reliable platform for students. Prices are reasonable, delivery charges are transparent, and the books arrived in brand-new condition.',
                'review_time' => $now,
                'is_active' => true,
                'sort_order' => 4,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('testimonials');
    }
};
