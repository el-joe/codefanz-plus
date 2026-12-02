<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Failover bookkeeping: every attempt is logged, `attempt` numbers them within one gateway call (1 = the first
     * model tried, so per-user request caps count calls, not attempts) and `ai_model_id` feeds per-model caps.
     */
    public function up(): void
    {
        Schema::table('ai_usage_logs', function (Blueprint $table) {
            $table->foreignId('ai_model_id')->nullable()->after('model')->constrained('ai_models')->nullOnDelete();
            $table->unsignedTinyInteger('attempt')->default(1)->after('ai_model_id');

            $table->index(['ai_model_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::table('ai_usage_logs', function (Blueprint $table) {
            $table->dropForeign(['ai_model_id']);
            $table->dropIndex(['ai_model_id', 'created_at']);
            $table->dropColumn(['ai_model_id', 'attempt']);
        });
    }
};
