<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The AI model registry AiGateway fails over across (Admin → AI providers & models): one row per provider model,
     * tried in priority order, with optional per-model request caps and the health state (cooldown, failures).
     */
    public function up(): void
    {
        Schema::create('ai_models', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 20);
            $table->string('model', 100);
            $table->string('label', 100)->nullable();
            $table->boolean('is_enabled')->default(true);
            $table->unsignedInteger('priority')->default(100);
            $table->boolean('supports_json_schema')->default(true);
            $table->unsignedInteger('context_window')->nullable();
            $table->unsignedInteger('max_output_tokens')->nullable();
            $table->unsignedInteger('rpm_limit')->nullable();
            $table->unsignedInteger('daily_limit')->nullable();
            $table->timestamp('cooldown_until')->nullable();
            $table->unsignedInteger('consecutive_failures')->default(0);
            $table->string('last_error', 255)->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('last_success_at')->nullable();
            $table->timestamps();

            $table->unique(['provider', 'model']);
            $table->index(['is_enabled', 'priority']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_models');
    }
};
