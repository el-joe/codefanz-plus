<?php

namespace App\Actions\ProjectWatch;

use App\Actions\Ai\GenerateContent;
use App\Enums\AiGenerationStatus;
use App\Enums\GuardrailFlagType;
use App\Enums\PromptPurpose;
use App\Enums\WatchedProjectStatus;
use App\Models\PromptTemplate;
use App\Models\User;
use App\Models\WatchedProject;
use App\Services\Ai\ContentGuardrails;
use App\Services\AuditLogger;
use App\Services\ProjectWatch\ProjectWatchSettings;
use App\Services\ProjectWatch\ProposalGuidance;
use Illuminate\Validation\ValidationException;

/**
 * (Re)drafts the proposal with the "Freelance proposal" prompt template and the brand voice (GenerateContent →
 * AiGateway, metered under the Mostaql watch AI feature). The result replaces the project's draft for a person to
 * edit and copy; nothing is ever submitted to Mostaql. Guardrails flag prices (unless one was entered) and
 * experience or portfolio claims that are not in the facts the author supplied.
 */
class GenerateWatchedProjectProposal
{
    /**
     * Wording that claims past work; allowed only when the same words appear in the author's facts.
     */
    private const EXPERIENCE_PHRASES = [
        'portfolio', 'we have built', "we've built", 'we built', 'we have delivered', "we've delivered", 'years of experience',
        'similar project', 'our clients', 'case study', 'track record',
        'معرض أعمال', 'سابقة أعمال', 'سنوات من الخبرة', 'سنوات خبرة', 'عملاؤنا', 'قمنا ببناء', 'مشروع مماثل', 'مشاريع مماثلة',
    ];

    public function __construct(private GenerateContent $generate, private ContentGuardrails $guardrails, private ProjectWatchSettings $settings, private ProposalGuidance $guidance, private AuditLogger $audit) {}

    public function handle(WatchedProject $project, User $user, string $locale, ?string $facts = null, ?string $price = null, ?int $modelId = null): WatchedProject
    {
        $template = PromptTemplate::query()
            ->where('purpose', PromptPurpose::ProjectWatchProposal)
            ->where('is_active', true)
            ->where(fn ($query) => $query->whereNull('locale')->orWhere('locale', $locale))
            ->orderByRaw('locale is null')
            ->orderBy('id')
            ->first();

        if ($template === null) {
            throw ValidationException::withMessages(['ai' => __('There is no active freelance proposal template in the prompt library.')]);
        }

        $facts = trim((string) $facts) ?: $this->settings->aiInstructions();
        $price = trim((string) $price);

        $generation = $this->generate->handle($template, $user, [
            'project_title' => $project->title,
            'project_description' => mb_substr($project->bodyText(), 0, 8000) ?: $project->title,
            'skills' => implode(', ', $project->skillList()),
            'our_facts' => $facts,
            'price' => $price,
        ], [$locale], guidance: $this->guidance->for($project), modelId: $modelId);

        $body = trim((string) ($generation->output[$locale]['body'] ?? ''));
        // The owner's instructions count as facts; past proposals do not, so claims copied from them are flagged.
        $flags = $this->flags($body, (array) $generation->guardrail_flags, $facts."\n".$this->settings->proposalContext(), $price, $locale);

        $generation->forceFill(['status' => AiGenerationStatus::Saved])->save();

        $project->forceFill([
            'proposal' => $body,
            'proposal_locale' => $locale,
            'proposal_flags' => $flags,
            'proposal_updated_at' => now(),
            'status' => in_array($project->status, [WatchedProjectStatus::New, WatchedProjectStatus::Seen], true) ? WatchedProjectStatus::Shortlisted : $project->status,
        ])->save();

        $this->audit->record(operation: 'project_watch.proposal_drafted', auditable: $project, user: $user, after: ['locale' => $locale, 'flags' => count($flags), 'template' => $template->key]);

        return $project;
    }

    /**
     * @param  list<array{type: string, locale: string, field: string, excerpt: string}>  $generated
     * @return list<array{type: string, locale: string, field: string, excerpt: string}>
     */
    public function flags(string $body, array $generated, string $facts, string $price, string $locale): array
    {
        $priceNumbers = $this->guardrails->numbers($price);

        // An entered price may appear in the draft; any other amount stays flagged.
        $flags = array_values(array_filter($generated, function (array $flag) use ($price, $priceNumbers): bool {
            if ($price === '' || ! in_array($flag['type'], [GuardrailFlagType::Price->value, GuardrailFlagType::UnverifiedNumber->value], true)) {
                return true;
            }

            $numbers = $this->guardrails->numbers($flag['excerpt']);

            return $numbers === [] || array_diff($numbers, $priceNumbers) !== [];
        }));

        foreach (self::EXPERIENCE_PHRASES as $phrase) {
            if (mb_stripos($body, $phrase) !== false && mb_stripos($facts, $phrase) === false) {
                $flags[] = ['type' => GuardrailFlagType::ExperienceClaim->value, 'locale' => $locale, 'field' => 'body', 'excerpt' => $phrase];
            }
        }

        return array_values(array_unique($flags, SORT_REGULAR));
    }
}
