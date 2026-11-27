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
        Schema::create('generations', function (Blueprint $table) {
            $table->id();
            $table->string('pixelforge_id')->nullable()->unique()->index();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->text('prompt');
            $table->string('size', 20)->default('1024x1024');
            $table->string('quality', 20)->default('medium');
            $table->json('reference_images')->nullable();
            $table->string('idempotency_key', 255)->unique();
            $table->string('status', 30)->default('queued')->index(); // queued, processing, succeeded, failed
            $table->text('image_url')->nullable();
            $table->timestamp('image_url_expires_at')->nullable();
            
            // Financials - 6 decimals for fractional cent precision
            $table->decimal('estimated_cost_provider', 10, 6)->default(0);
            $table->decimal('estimated_cost_user', 10, 6)->default(0);
            $table->decimal('actual_cost_provider', 10, 6)->nullable();
            $table->decimal('actual_cost_user', 10, 6)->nullable();
            
            // Token breakdown
            $table->json('token_usage')->nullable();
            $table->json('rates_applied')->nullable();
            
            $table->text('error_message')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('generations');
    }
};
