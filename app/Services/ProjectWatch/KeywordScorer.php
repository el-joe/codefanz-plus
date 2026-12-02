<?php

namespace App\Services\ProjectWatch;

use App\Models\WatchedProject;

/**
 * Transparent keyword score (0–100) for a watched project: the sum of the weights of every include keyword found in
 * the title, text or skills (whole-word, case-insensitive, Arabic-Indic digits normalised), capped at 100. An exclude
 * keyword sets the score to 0; a known budget below the minimum keeps the score but stops the project matching.
 */
class KeywordScorer
{
    public function __construct(private ProjectWatchSettings $settings) {}

    /**
     * @return array{score: int, matched: list<string>, excluded_by: list<string>, below_budget: bool, matches: bool}
     */
    public function score(WatchedProject $project): array
    {
        $haystack = implode("\n", [$project->title, $project->bodyText(), implode(', ', $project->skillList())]);

        $matched = [];
        $score = 0;

        foreach ($this->settings->keywords() as $term => $weight) {
            if (self::containsTerm($haystack, $term)) {
                $matched[] = $term;
                $score += $weight;
            }
        }

        $excludedBy = array_values(array_filter($this->settings->excludes(), fn (string $term): bool => self::containsTerm($haystack, $term)));
        $score = $excludedBy === [] ? min(100, $score) : 0;

        $minBudget = $this->settings->minBudget();
        $budget = $project->budget_max ?? $project->budget_min;
        $belowBudget = $minBudget !== null && $budget !== null && $budget < $minBudget;

        return [
            'score' => $score,
            'matched' => $matched,
            'excluded_by' => $excludedBy,
            'below_budget' => $belowBudget,
            'matches' => $excludedBy === [] && ! $belowBudget && $score >= $this->settings->matchScore(),
        ];
    }

    /**
     * Scores and stores the result on the project.
     *
     * @return array{score: int, matched: list<string>, excluded_by: list<string>, below_budget: bool, matches: bool}
     */
    public function apply(WatchedProject $project): array
    {
        $result = $this->score($project);

        $project->forceFill([
            'keyword_score' => $result['score'],
            'keyword_matches' => ['matched' => $result['matched'], 'excluded_by' => $result['excluded_by'], 'below_budget' => $result['below_budget'], 'matches' => $result['matches']],
            'is_excluded' => $result['excluded_by'] !== [],
        ])->save();

        return $result;
    }

    /**
     * Whole-word (or whole-phrase) match, so "php" does not match "phpmyadmin" but "vue.js" still matches.
     */
    public static function containsTerm(string $haystack, string $term): bool
    {
        $term = trim(self::normalize($term));

        if ($term === '') {
            return false;
        }

        // Arabic words also match with their attached prefixes: "ذكاء اصطناعي" matches "بالذكاء الاصطناعي".
        $pattern = preg_match('/\p{Arabic}/u', $term) === 1
            ? implode('\s+', array_map(fn (string $word): string => '(?:[وفبلك]?(?:ال)?)'.preg_quote(preg_replace('/^ال/u', '', $word) ?? $word, '/'), preg_split('/\s+/u', $term) ?: []))
            : preg_quote($term, '/');

        return preg_match('/(?<![\p{L}\p{N}])'.$pattern.'(?![\p{L}\p{N}])/u', self::normalize($haystack)) === 1;
    }

    public static function normalize(string $text): string
    {
        return mb_strtolower(strtr($text, ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9', 'أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا']));
    }
}
