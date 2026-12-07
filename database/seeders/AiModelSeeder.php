<?php

namespace Database\Seeders;

use App\Enums\AiProviderName;
use App\Models\AiModel;
use Illuminate\Database\Seeder;

/**
 * The default failover chain: the local Ollama model first, then FreeLLMAPI's `auto` router, then the paid
 * providers. Idempotent: existing rows keep every admin change (order, switches, caps).
 */
class AiModelSeeder extends Seeder
{
    public function run(): void
    {
        $models = [
            ['provider' => AiProviderName::Ollama, 'model' => 'qwen3.5:2b', 'label' => 'Qwen 3.5 2B (local)', 'priority' => 10, 'supports_json_schema' => true, 'max_output_tokens' => 1500],
            ['provider' => AiProviderName::FreeLlmApi, 'model' => 'auto', 'label' => 'FreeLLMAPI auto router', 'priority' => 20, 'supports_json_schema' => false],
            ['provider' => AiProviderName::OpenAi, 'model' => 'gpt-4.1-mini', 'label' => 'GPT-4.1 mini', 'priority' => 30, 'supports_json_schema' => true],
            ['provider' => AiProviderName::Anthropic, 'model' => 'claude-haiku-5-5', 'label' => 'Claude Haiku 5.5', 'priority' => 40, 'supports_json_schema' => true],
        ];

        foreach ($models as $model) {
            AiModel::query()->firstOrCreate(
                ['provider' => $model['provider'], 'model' => $model['model']],
                $model + ['is_enabled' => true],
            );
        }
    }
}
