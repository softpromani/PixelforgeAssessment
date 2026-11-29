<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('generations', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('pixelforge_id')->nullable()->unique();
            $table->string('idempotency_key')->unique();

            $table->text('prompt');
            $table->string('size', 20);
            $table->string('quality', 20);
            $table->json('reference_images');

            $table->string('status', 20)->index();
            $table->unsignedTinyInteger('submission_attempts')->default(0);

            $table->json('rates_snapshot');

            $table->unsignedBigInteger('estimated_provider_cost_nanodollars');
            $table->unsignedBigInteger('estimated_user_cost_nanodollars');
            $table->unsignedBigInteger('min_user_cost_nanodollars');
            $table->unsignedBigInteger('max_user_cost_nanodollars');
            $table->unsignedBigInteger('reserved_user_cost_nanodollars')->default(0);

            $table->unsignedInteger('input_text_tokens')->nullable();
            $table->unsignedInteger('input_image_tokens')->nullable();
            $table->unsignedInteger('output_tokens')->nullable();
            $table->unsignedInteger('reasoning_tokens')->nullable();
            $table->unsignedInteger('total_tokens')->nullable();

            $table->unsignedBigInteger('actual_provider_cost_nanodollars')->nullable();
            $table->unsignedBigInteger('actual_user_cost_nanodollars')->nullable();
            $table->bigInteger('profit_nanodollars')->nullable();

            $table->text('image_url')->nullable();
            $table->timestamp('image_url_expires_at')->nullable();
            $table->string('error_code')->nullable();
            $table->text('error_message')->nullable();

            $table->timestamp('provider_created_at')->nullable();
            $table->timestamp('provider_started_at')->nullable();
            $table->timestamp('provider_completed_at')->nullable()->index();
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
            $table->index(['status', 'provider_completed_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('generations');
    }
};
