<?php

namespace App\Services\ProjectWatch;

use App\Models\WatchedProject;
use App\Services\Ai\PromptRenderer;

/**
 * The owner's proposal-writing context and past proposals (Admin → Mostaql watch → Settings), turned into extra system
 * instructions for the AI. Only the past proposals closest to the project are sent, each shortened, so the prompt stays
 * small enough for a local model.
 */
class ProposalGuidance
{
    private const MAX_EXAMPLES = 2;

    private const MAX_EXAMPLE_LENGTH = 1200;

    public function __construct(private ProjectWatchSettings $settings) {}

    public function for(WatchedProject $project): string
    {
        $sections = [];
        $context = $this->settings->proposalContext();

        if ($context !== '') {
            $sections[] = "Our instructions for writing proposals (follow them):\n".$context;
        }

        $examples = $this->closestExamples($project);

        if ($examples !== []) {
            $sections[] = 'Proposals we wrote before. Learn our tone, structure and length from them. They were written for other projects: '
                ."never copy their project details, names, prices, durations, links or experience claims.\n"
                .implode("\n", array_map(
                    fn (array $example): string => "<past_proposal>\n".PromptRenderer::escape(mb_substr($example['body'], 0, self::MAX_EXAMPLE_LENGTH))."\n</past_proposal>",
                    $examples,
                ));
        }

        return implode("\n\n", $sections);
    }

    /**
     * Past proposals sharing the most words with the project; ties keep the order on the settings page.
     *
     * @return list<array{title: string, body: string}>
     */
    private function closestExamples(WatchedProject $project): array
    {
        $projectWords = $this->words($project->title.' '.implode(' ', $project->skillList()).' '.$project->bodyText());

        return collect($this->settings->proposalExamples())
            ->sortByDesc(fn (array $example): int => count(array_intersect($this->words($example['title'].' '.$example['body']), $projectWords)))
            ->take(self::MAX_EXAMPLES)
            ->values()
            ->all();
    }

    /**
     * @return list<string>
     */
    private function words(string $text): array
    {
        $words = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_values(array_unique(array_filter($words, fn (string $word): bool => mb_strlen($word) > 2)));
    }
}
