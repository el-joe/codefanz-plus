<?php

namespace App\Services\Automation;

use App\Models\Lead;
use App\Models\Payment;
use App\Models\SupportTicket;
use App\Models\WatchedProject;

/**
 * Event payloads sent to n8n. Personal data (names, emails, phone numbers, ticket subjects) is only included for
 * workflows that explicitly allow it; every payload carries references and an admin link instead.
 */
class AutomationPayloads
{
    /**
     * @return array<string, mixed>
     */
    public function lead(Lead $lead, bool $personalData): array
    {
        return array_filter([
            'reference' => $lead->reference,
            'source' => $lead->source->value,
            'status' => $lead->status->value,
            'priority' => $lead->priority->value,
            'preferred_locale' => $lead->preferred_locale,
            'country' => $lead->country,
            'budget_range' => $lead->budget_range?->value,
            'created_at' => $lead->created_at?->toIso8601String(),
            'admin_url' => route('admin.leads.show', $lead),
            ...($personalData ? [
                'name' => $lead->name,
                'email' => $lead->email,
                'phone' => $lead->phone,
                'company' => $lead->company,
            ] : []),
        ], fn ($value): bool => $value !== null);
    }

    /**
     * @return array<string, mixed>
     */
    public function payment(Payment $payment): array
    {
        return [
            'reference' => $payment->reference,
            'gateway' => $payment->gateway,
            'amount_minor' => $payment->amount_minor,
            'currency' => $payment->currency,
            'status' => $payment->status->value,
            'paid_at' => $payment->paid_at?->toIso8601String(),
            'admin_url' => route('admin.payments.show', $payment),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function ticket(SupportTicket $ticket, bool $personalData): array
    {
        $ticket->loadMissing('customer');

        return array_filter([
            'reference' => $ticket->reference,
            'customer' => $ticket->customer?->reference,
            'category' => $ticket->category->value,
            'priority' => $ticket->priority->value,
            'status' => $ticket->status->value,
            'subject' => $personalData ? $ticket->subject : null,
            'admin_url' => route('admin.tickets.show', $ticket),
        ], fn ($value): bool => $value !== null);
    }

    /**
     * A watched Mostaql project (event "project_watch.new_project"). Listing data is public on Mostaql; the client is
     * only the display name Mostaql shows. Documented in docs/SETUP_RADAR_AND_SOCIAL.md (Mostaql watch → n8n).
     *
     * @return array<string, mixed>
     */
    public function watchedProject(WatchedProject $project, bool $notify): array
    {
        return [
            'id' => $project->id,
            'source' => $project->source,
            'external_id' => $project->external_id,
            'url' => $project->url,
            'title' => $project->title,
            'brief' => $project->brief,
            'description' => $project->description !== null ? mb_substr($project->description, 0, 8000) : null,
            'client_name' => $project->client_name,
            'category' => $project->category,
            'published_at' => $project->published_at?->toIso8601String(),
            'bids_count' => $project->bids_count,
            'budget' => [
                'min' => $project->budget_min,
                'max' => $project->budget_max,
                'currency' => $project->currency,
                'label' => $project->budgetLabel(),
            ],
            'duration' => $project->duration,
            'skills' => $project->skillList(),
            'status' => $project->status->value,
            'keywords' => [
                'score' => $project->keyword_score,
                'matched' => array_values((array) ($project->keyword_matches['matched'] ?? [])),
                'excluded_by' => array_values((array) ($project->keyword_matches['excluded_by'] ?? [])),
                'below_budget' => (bool) ($project->keyword_matches['below_budget'] ?? false),
                'matches' => (bool) ($project->keyword_matches['matches'] ?? false),
            ],
            'ai' => $project->ai_analyzed_at === null ? null : [
                'score' => $project->ai_score,
                'verdict' => $project->ai_verdict?->value,
                'summary_ar' => $project->ai_summary,
                'reasons' => array_values((array) $project->ai_reasons),
                'risks' => array_values((array) $project->ai_risks),
                'suggested_bid' => $project->ai_suggested_bid,
                'estimated_days' => $project->ai_estimated_days,
                'model' => $project->ai_model,
                'analyzed_at' => $project->ai_analyzed_at->toIso8601String(),
            ],
            'ai_error' => $project->ai_error,
            'proposal' => $project->proposal === null ? null : ['locale' => $project->proposal_locale, 'text' => $project->proposal],
            'notify' => $notify,
            'admin_url' => route('admin.project-watch.projects.show', $project),
        ];
    }
}
