<?php

namespace App\Actions\ProjectWatch;

use App\Actions\Leads\CreateLead;
use App\Enums\LeadSource;
use App\Enums\WatchedProjectStatus;
use App\Models\Lead;
use App\Models\User;
use App\Models\WatchedProject;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Turns a watched Mostaql project into a CRM lead (source "project_watch") through CreateLead, so the timeline,
 * audit, LeadCreated event and team notification happen as for any other lead. No auto-reply is sent: Mostaql
 * clients are contacted on Mostaql.
 */
class ConvertWatchedProjectToLead
{
    public function __construct(private CreateLead $createLead, private AuditLogger $audit) {}

    /**
     * @param  array{name: string, email: string, company?: string|null, preferred_locale: string}  $contact
     */
    public function handle(WatchedProject $project, array $contact, User $user): Lead
    {
        if ($project->lead_id !== null) {
            throw ValidationException::withMessages(['project' => __('This project is already a lead.')]);
        }

        $amount = $project->budget_max ?? $project->budget_min;

        return DB::transaction(function () use ($project, $contact, $user, $amount): Lead {
            $lead = $this->createLead->handle([
                'name' => $contact['name'],
                'email' => $contact['email'],
                'company' => $contact['company'] ?? null,
                'preferred_locale' => $contact['preferred_locale'],
                'locale' => $contact['preferred_locale'],
                'description' => mb_substr($project->title."\n\n".$project->bodyText(), 0, 5000),
                'existing_url' => mb_substr($project->url, 0, 500),
                'estimated_value_minor' => $amount !== null ? $amount * 100 : null,
                'currency' => $amount !== null ? ($project->currency ?? 'USD') : null,
                'referrer' => mb_substr($project->url, 0, 500),
                'brief' => [
                    'watched_project_id' => $project->id,
                    'platform' => 'Mostaql',
                    'url' => $project->url,
                    'budget' => $project->budgetLabel(),
                    'skills' => $project->skillList(),
                    'keyword_score' => $project->keyword_score,
                    'ai_score' => $project->ai_score,
                    'ai_verdict' => $project->ai_verdict?->value,
                ],
            ], LeadSource::ProjectWatch, creator: $user);

            $project->forceFill([
                'lead_id' => $lead->id,
                'status' => in_array($project->status, [WatchedProjectStatus::New, WatchedProjectStatus::Seen, WatchedProjectStatus::Shortlisted], true) ? WatchedProjectStatus::Applied : $project->status,
                'status_changed_by' => $user->getKey(),
            ])->save();

            $this->audit->record(operation: 'project_watch.converted_to_lead', auditable: $project, user: $user, after: ['lead' => $lead->reference]);

            return $lead;
        });
    }
}
