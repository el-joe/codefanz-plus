<?php

namespace App\Enums;

/**
 * Read-only reports an inbound "read_reports" endpoint serves to n8n (GET /webhooks/n8n/{key}/reports/{report}).
 */
enum AutomationReport: string
{
    case ProjectWatchDigest = 'project-watch-digest';
    case PlatformHealth = 'platform-health';
    case AiUsage = 'ai-usage';
    case StaleLeads = 'stale-leads';

    public function label(): string
    {
        return match ($this) {
            self::ProjectWatchDigest => __('Mostaql projects digest'),
            self::PlatformHealth => __('Platform and watcher health'),
            self::AiUsage => __('AI usage and limits'),
            self::StaleLeads => __('Leads waiting for a follow-up'),
        };
    }
}
