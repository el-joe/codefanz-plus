<?php

use App\Services\Payments\FawryGateway;
use App\Services\Payments\PaymobGateway;
use App\Services\Payments\PayTabsGateway;
use App\Services\Payments\StripeGateway;

return [

    /*
    |--------------------------------------------------------------------------
    | Languages
    |--------------------------------------------------------------------------
    |
    | Fallback list used before the languages table is seeded. The database is
    | the source of truth once seeded (Admin → Settings → Languages).
    |
    */

    'languages' => [
        ['code' => 'en', 'name' => 'English', 'native_name' => 'English', 'direction' => 'ltr', 'is_default' => true],
        ['code' => 'ar', 'name' => 'Arabic', 'native_name' => 'العربية', 'direction' => 'rtl', 'is_default' => false],
    ],

    /*
    |--------------------------------------------------------------------------
    | Governance
    |--------------------------------------------------------------------------
    */

    'media' => [
        'max_upload_kb' => (int) env('MEDIA_MAX_UPLOAD_KB', 10240),
        'max_dimension' => 8000,
        'max_pixels' => 40_000_000,
        'widths' => [320, 640, 960, 1280, 1920],
        'quality' => ['avif' => 55, 'webp' => 78],
        'public_disk' => env('MEDIA_PUBLIC_DISK', 'public'),
        'private_disk' => env('MEDIA_PRIVATE_DISK', 'local'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Business settings (Admin → Settings)
    |--------------------------------------------------------------------------
    |
    | Field types: text, email, url, translatable (one value per active
    | language) and secret (encrypted at rest, never shown again, blank keeps
    | the stored value). Values live in the settings table, not here.
    |
    */

    'settings' => [
        'general' => [
            'company_name' => ['type' => 'translatable', 'label' => 'Company name', 'rules' => ['nullable', 'string', 'max:120']],
            'tagline' => ['type' => 'translatable', 'label' => 'Tagline', 'rules' => ['nullable', 'string', 'max:160']],
        ],
        'contact' => [
            'email' => ['type' => 'email', 'label' => 'Contact email', 'rules' => ['nullable', 'email', 'max:255']],
            'phone' => ['type' => 'text', 'label' => 'Phone', 'rules' => ['nullable', 'string', 'max:30', 'regex:/^\+?[0-9 ()-]{6,30}$/']],
            'whatsapp' => ['type' => 'text', 'label' => 'WhatsApp number', 'rules' => ['nullable', 'string', 'max:20', 'regex:/^\+?[0-9]{6,20}$/']],
            'address' => ['type' => 'translatable', 'label' => 'Address', 'rules' => ['nullable', 'string', 'max:255']],
            'hours' => ['type' => 'translatable', 'label' => 'Office hours', 'rules' => ['nullable', 'string', 'max:120']],
            'meeting_url' => ['type' => 'url', 'label' => 'Meeting booking link (https)', 'rules' => ['nullable', 'url:https', 'max:500']],
        ],
        'integrations' => [
            'ga4_measurement_id' => ['type' => 'text', 'label' => 'GA4 measurement ID', 'rules' => ['nullable', 'string', 'regex:/^G-[A-Z0-9]{4,20}$/']],
            'ga4_api_secret' => ['type' => 'secret', 'label' => 'GA4 Measurement Protocol API secret', 'rules' => ['nullable', 'string', 'max:255']],
            'ai_provider' => ['type' => 'select', 'label' => 'AI provider', 'options' => ['freellmapi' => 'FreeLLMAPI', 'ollama' => 'Ollama', 'openai' => 'OpenAI', 'anthropic' => 'Anthropic'], 'rules' => ['nullable', 'string', 'in:freellmapi,ollama,openai,anthropic']],
            'freellmapi_api_key' => ['type' => 'secret', 'label' => 'FreeLLMAPI API key', 'rules' => ['nullable', 'string', 'max:255']],
            'openai_api_key' => ['type' => 'secret', 'label' => 'OpenAI API key', 'rules' => ['nullable', 'string', 'max:255']],
            'openai_model' => ['type' => 'text', 'label' => 'OpenAI model', 'rules' => ['nullable', 'string', 'max:100', 'regex:/^[A-Za-z0-9._:-]+$/']],
            'anthropic_api_key' => ['type' => 'secret', 'label' => 'Anthropic API key', 'rules' => ['nullable', 'string', 'max:255']],
            'anthropic_model' => ['type' => 'text', 'label' => 'Anthropic model', 'rules' => ['nullable', 'string', 'max:100', 'regex:/^[A-Za-z0-9._:-]+$/']],
            'ga4_property_id' => ['type' => 'text', 'label' => 'GA4 property ID (numbers only, for the Analytics dashboard)', 'rules' => ['nullable', 'string', 'regex:/^\d{4,20}$/']],
            'gsc_site_url' => ['type' => 'text', 'label' => 'Search Console property (https://example.com/ or sc-domain:example.com)', 'rules' => ['nullable', 'string', 'max:255', 'regex:/^(https:\/\/[^\s]+\/|sc-domain:[a-z0-9.-]+)$/i']],
            'google_service_account_json' => ['type' => 'secret', 'label' => 'Google service account key (JSON) for GA4 Data API and Search Console', 'rules' => ['nullable', 'string', 'max:10000', 'json']],
            'ai_monthly_budget' => ['type' => 'number', 'label' => 'AI monthly budget (USD, 0 stops all AI calls)', 'rules' => ['nullable', 'numeric', 'min:0', 'max:1000000']],
        ],
        // AI usage caps (M8.1), enforced by AiGateway before every call. Blank = no cap, 0 = blocked. The monthly
        // budget in Integrations stays the hard stop for everything.
        'ai' => [
            'user_daily_requests' => ['type' => 'number', 'label' => 'AI requests per staff member per day', 'rules' => ['nullable', 'integer', 'min:0', 'max:100000']],
            'user_monthly_tokens' => ['type' => 'number', 'label' => 'AI tokens per staff member per month', 'rules' => ['nullable', 'integer', 'min:0', 'max:1000000000']],
            'content_studio_monthly_tokens' => ['type' => 'number', 'label' => 'AI Content Studio tokens per month', 'rules' => ['nullable', 'integer', 'min:0', 'max:1000000000']],
            'seo_assistant_monthly_tokens' => ['type' => 'number', 'label' => 'AI SEO suggestions tokens per month', 'rules' => ['nullable', 'integer', 'min:0', 'max:1000000000']],
            'social_monthly_tokens' => ['type' => 'number', 'label' => 'AI social copy tokens per month', 'rules' => ['nullable', 'integer', 'min:0', 'max:1000000000']],
            'project_assistant_monthly_tokens' => ['type' => 'number', 'label' => 'AI Project Assistant tokens per month', 'rules' => ['nullable', 'integer', 'min:0', 'max:1000000000']],
            'project_watch_monthly_tokens' => ['type' => 'number', 'label' => 'Mostaql watch tokens per month', 'rules' => ['nullable', 'integer', 'min:0', 'max:1000000000']],
        ],
        // Social apps (M8.2): the OAuth apps accounts connect through. Redirect URIs are listed on Social → Accounts.
        'social' => [
            'linkedin_client_id' => ['type' => 'text', 'section' => 'linkedin', 'label' => 'LinkedIn client ID', 'rules' => ['nullable', 'string', 'max:100', 'regex:/^[A-Za-z0-9_-]+$/']],
            'linkedin_client_secret' => ['type' => 'secret', 'section' => 'linkedin', 'label' => 'LinkedIn client secret', 'rules' => ['nullable', 'string', 'max:255']],
            'meta_app_id' => ['type' => 'text', 'section' => 'meta', 'label' => 'Meta app ID (Facebook Pages + Instagram)', 'rules' => ['nullable', 'string', 'max:40', 'regex:/^\\d+$/']],
            'meta_app_secret' => ['type' => 'secret', 'section' => 'meta', 'label' => 'Meta app secret', 'rules' => ['nullable', 'string', 'max:255']],
            'x_client_id' => ['type' => 'text', 'section' => 'x', 'label' => 'X OAuth 2.0 client ID', 'rules' => ['nullable', 'string', 'max:100', 'regex:/^[A-Za-z0-9_-]+$/']],
            'x_client_secret' => ['type' => 'secret', 'section' => 'x', 'label' => 'X OAuth 2.0 client secret', 'rules' => ['nullable', 'string', 'max:255']],
        ],
        // SEO (M7.2). Unset = block search engines everywhere except production.
        'seo' => [
            'block_indexing' => ['type' => 'select', 'label' => 'Search engine indexing', 'options' => ['block' => 'Block (robots.txt Disallow + noindex header)', 'allow' => 'Allow indexing'], 'rules' => ['nullable', 'string', 'in:block,allow']],
        ],
        // Payment gateway credentials (M6.2). Each gateway in codefanz.payments.gateways lists its own keys.
        'payments' => [
            // `section` groups the fields under their gateway's card; changing them needs a confirmed password.
            'stripe_mode' => ['type' => 'select', 'section' => 'stripe', 'label' => 'Stripe mode', 'options' => ['test' => 'Test (sandbox)', 'live' => 'Live'], 'rules' => ['nullable', 'string', 'in:test,live']],
            'stripe_secret_key' => ['type' => 'secret', 'section' => 'stripe', 'label' => 'Stripe secret key (sk_test_… / sk_live_…)', 'rules' => ['nullable', 'string', 'max:255', 'regex:/^(sk|rk)_(test|live)_[A-Za-z0-9]+$/']],
            'stripe_webhook_secret' => ['type' => 'secret', 'section' => 'stripe', 'label' => 'Stripe webhook signing secret (whsec_…)', 'rules' => ['nullable', 'string', 'max:255', 'regex:/^whsec_[A-Za-z0-9]+$/']],
            'paymob_mode' => ['type' => 'select', 'section' => 'paymob', 'label' => 'Paymob mode', 'options' => ['test' => 'Test (sandbox)', 'live' => 'Live'], 'rules' => ['nullable', 'string', 'in:test,live']],
            'paymob_secret_key' => ['type' => 'secret', 'section' => 'paymob', 'label' => 'Paymob secret key (egy_sk_…)', 'rules' => ['nullable', 'string', 'max:255', 'regex:/^[A-Za-z0-9_\\-]+$/']],
            'paymob_public_key' => ['type' => 'text', 'section' => 'paymob', 'label' => 'Paymob public key (egy_pk_…)', 'rules' => ['nullable', 'string', 'max:255', 'regex:/^[A-Za-z0-9_\\-]+$/']],
            'paymob_api_key' => ['type' => 'secret', 'section' => 'paymob', 'label' => 'Paymob API key', 'rules' => ['nullable', 'string', 'max:2000', 'regex:/^[A-Za-z0-9+\\/=_.\\-]+$/']],
            'paymob_hmac_secret' => ['type' => 'secret', 'section' => 'paymob', 'label' => 'Paymob HMAC secret', 'rules' => ['nullable', 'string', 'max:255', 'regex:/^[A-Za-z0-9]+$/']],
            'paymob_integration_ids' => ['type' => 'text', 'section' => 'paymob', 'label' => 'Paymob integration IDs (comma separated)', 'rules' => ['nullable', 'string', 'max:255', 'regex:/^\\d+(\\s*,\\s*\\d+)*$/']],
            'paytabs_mode' => ['type' => 'select', 'section' => 'paytabs', 'label' => 'PayTabs mode', 'options' => ['test' => 'Test (sandbox)', 'live' => 'Live'], 'rules' => ['nullable', 'string', 'in:test,live']],
            'paytabs_region' => ['type' => 'select', 'section' => 'paytabs', 'label' => 'PayTabs region', 'options' => ['EGY' => 'Egypt', 'SAU' => 'Saudi Arabia', 'ARE' => 'United Arab Emirates', 'GLOBAL' => 'Global'], 'rules' => ['nullable', 'string', 'in:EGY,SAU,ARE,GLOBAL']],
            'paytabs_profile_id' => ['type' => 'text', 'section' => 'paytabs', 'label' => 'PayTabs profile ID', 'rules' => ['nullable', 'string', 'max:20', 'regex:/^\\d+$/']],
            'paytabs_server_key' => ['type' => 'secret', 'section' => 'paytabs', 'label' => 'PayTabs server key', 'rules' => ['nullable', 'string', 'max:255', 'regex:/^[A-Za-z0-9\\-]+$/']],
            'fawry_mode' => ['type' => 'select', 'section' => 'fawry', 'label' => 'Fawry mode', 'options' => ['test' => 'Test (staging)', 'live' => 'Live'], 'rules' => ['nullable', 'string', 'in:test,live']],
            'fawry_payment_method' => ['type' => 'select', 'section' => 'fawry', 'label' => 'Fawry payment method', 'options' => ['PAYATFAWRY' => 'Reference number (pay at a Fawry outlet)', 'CARD' => 'Card on the FawryPay page'], 'rules' => ['nullable', 'string', 'in:PAYATFAWRY,CARD']],
            'fawry_merchant_code' => ['type' => 'text', 'section' => 'fawry', 'label' => 'Fawry merchant code', 'rules' => ['nullable', 'string', 'max:100', 'regex:/^[A-Za-z0-9+\\/=_\\-]+$/']],
            'fawry_secure_key' => ['type' => 'secret', 'section' => 'fawry', 'label' => 'Fawry secure key', 'rules' => ['nullable', 'string', 'max:255', 'regex:/^[A-Za-z0-9\\-]+$/']],
        ],
    ],

    /*
    | Integration status is derived from saved credentials only. A provider is
    | never shown as "Live" until a connection test exists for it.
    */

    'integrations' => [
        'google_analytics' => ['label' => 'Google Analytics 4', 'keys' => ['ga4_measurement_id', 'ga4_api_secret']],
        'google_apis' => ['label' => 'Google APIs (GA4 reports + Search Console)', 'keys' => ['google_service_account_json', 'ga4_property_id', 'gsc_site_url']],
        'freellmapi' => ['label' => 'FreeLLMAPI (AI features)', 'keys' => ['freellmapi_api_key'], 'ai_provider' => 'freellmapi'],
        'openai' => ['label' => 'OpenAI (AI features)', 'keys' => ['openai_api_key'], 'ai_provider' => 'openai'],
        'anthropic' => ['label' => 'Anthropic (AI features)', 'keys' => ['anthropic_api_key'], 'ai_provider' => 'anthropic'],
    ],

    /*
    |--------------------------------------------------------------------------
    | AI provider layer
    |--------------------------------------------------------------------------
    |
    | The provider, models, keys and monthly budget live in Settings →
    | Integrations; these are the defaults and technical limits. Prices are
    | US dollars per million tokens and only feed the estimated cost in
    | ai_usage_logs (check them against the provider's price list). Unknown
    | models use the "default" row so the budget still applies.
    |
    */

    'ai' => [
        // Used while the model list (Admin → AI providers & models) is empty; once it has rows, AiGateway fails over
        // across them in priority order.
        'default_provider' => env('AI_PROVIDER', 'freellmapi'),
        'default_models' => [
            'freellmapi' => env('FREELLMAPI_MODEL', 'auto'),
            'ollama' => env('OLLAMA_MODEL', 'qwen3.5:2b'),
            'openai' => env('OPENAI_MODEL', 'gpt-4.1-mini'),
            'anthropic' => env('ANTHROPIC_MODEL', 'claude-haiku-5-5'),
        ],
        'default_monthly_budget_usd' => (float) env('AI_MONTHLY_BUDGET_USD', 50),
        'timeout_seconds' => (int) env('AI_TIMEOUT_SECONDS', 30),
        'connect_timeout_seconds' => 5,
        // Retries the same model only on HTTP 5xx and connection errors (not timeouts), with exponential backoff.
        // A rate limit (429) is never retried on the same model: the gateway cools it down and fails over instead.
        'retries' => 2,
        'retry_base_ms' => 500,
        // Most models one gateway call may try before giving up (failover chain length).
        'max_attempts' => (int) env('AI_MAX_ATTEMPTS', 4),
        // Smart-usage defaults (editable on Admin → AI providers & models). Cache minutes 0 = no response cache.
        'cache_minutes' => 0,
        'cache_max_temperature' => 0.3,
        'json_repair' => true,
        // Provider defaults; base URL, timeout, the enabled switch and keys are editable per provider.
        // token_parameter: the output-limit field the API expects. free: usage is logged at zero cost.
        'freellmapi' => [
            'base_url' => env('FREELLMAPI_BASE_URL', 'http://127.0.0.1:3001/v1'),
            'timeout_seconds' => (int) env('FREELLMAPI_TIMEOUT_SECONDS', 60),
            'token_parameter' => 'max_tokens',
            'free' => true,
        ],
        'ollama' => [
            'base_url' => env('OLLAMA_BASE_URL', 'http://127.0.0.1:11434/v1'),
            'timeout_seconds' => (int) env('OLLAMA_TIMEOUT_SECONDS', 420),
            // Ollama generates one answer at a time. A web request waits this long for its turn, then this long for the
            // answer: together they must stay under the web server's timeout (nginx fastcgi_read_timeout).
            'web_wait_seconds' => (int) env('OLLAMA_WEB_WAIT_SECONDS', 8),
            'web_timeout_seconds' => (int) env('OLLAMA_WEB_TIMEOUT_SECONDS', 48),
            'token_parameter' => 'max_tokens',
            'free' => true,
        ],
        'openai' => [
            'base_url' => env('OPENAI_BASE_URL', 'https://api.openai.com/v1'),
            'token_parameter' => 'max_completion_tokens',
            'free' => false,
        ],
        'anthropic' => [
            // Same convention as the official SDKs: the host without /v1.
            'base_url' => env('ANTHROPIC_BASE_URL', 'https://api.anthropic.com'),
            'free' => false,
            'version' => '2023-06-01',
            // Sent as output_config.effort when set; leave null for models that do not support it.
            'effort' => env('ANTHROPIC_EFFORT', 'low'),
        ],
        'prices' => [
            'gpt-4.1-mini' => ['input' => 0.40, 'output' => 1.60],
            'gpt-4.1' => ['input' => 2.00, 'output' => 8.00],
            'gpt-4o-mini' => ['input' => 0.15, 'output' => 0.60],
            'claude-opus-5-5' => ['input' => 4.00, 'output' => 20.00],
            'claude-sonnet-5-5' => ['input' => 2.00, 'output' => 10.00],
            'claude-haiku-5-5' => ['input' => 0.10, 'output' => 0.50],
            'default' => ['input' => 5.00, 'output' => 25.00],
        ],
    ],

    /*
    | AI Project Assistant (public, free). Limits apply per conversation and
    | per visitor IP; conversations are pruned daily (model:prune).
    */

    'assistant' => [
        // Off: the project planner is a tap-through questionnaire with no AI. On: an AI interview that falls back to it.
        'ai' => (bool) env('ASSISTANT_AI', false),
        // Off on a server too slow to chat with a local model: when the other providers are unavailable, visitors get
        // the guided questionnaire at once.
        'use_local_model' => (bool) env('ASSISTANT_USE_LOCAL_MODEL', true),
        'max_message_length' => 1000,
        'max_turns' => 30,
        'max_output_tokens' => 4000,
        'history_messages' => 40,
        'session_hours' => 24,
        'sessions_per_ip_per_hour' => 10,
        'messages_per_session_per_minute' => 8,
        'messages_per_ip_per_minute' => 20,
        'messages_per_ip_per_day' => 300,
        'retention_days' => (int) env('ASSISTANT_RETENTION_DAYS', 30),
        'lead_retention_days' => (int) env('ASSISTANT_LEAD_RETENTION_DAYS', 365),
    ],

    /*
    | Mostaql watch: new projects from mostaql.com are collected by the Python
    | watcher in tools/mostaql-watcher (stdlib only) and POSTed, HMAC-signed,
    | to /webhooks/mostaql/projects. Matching keywords, the AI threshold, the
    | email recipients and the notification mode are edited on Admin → Mostaql
    | watch → Settings; these are only the defaults and the scheduler fallback.
    */

    'project_watch' => [
        'source_url' => 'https://mostaql.com/projects?category=development&sort=latest',
        'default_skills' => 'Laravel, PHP, Vue, Flutter, n8n automation, AI integrations',
        // keyword => weight; the keyword score is the sum of matched weights, capped at 100.
        'default_keywords' => [
            'laravel' => 35, 'php' => 25, 'vue' => 25, 'vue.js' => 25, 'flutter' => 30, 'n8n' => 35,
            'api' => 10, 'ai' => 15, 'chatgpt' => 20, 'openai' => 20, 'automation' => 20,
            'لارافيل' => 35, 'فلاتر' => 30, 'ذكاء اصطناعي' => 20, 'أتمتة' => 20, 'متجر' => 10, 'لوحة تحكم' => 10,
        ],
        'default_excludes' => ['wordpress', 'ووردبريس', 'unity'],
        'max_projects_per_request' => 50,
        'max_body_bytes' => 1048576,
        // A heartbeat older than this shows the watcher as offline on the settings page.
        'watcher_stale_minutes' => (int) env('MOSTAQL_WATCHER_STALE_MINUTES', 10),
        'suggested_interval_seconds' => 60,
        // Scheduler fallback: `mostaql:watch` runs the watcher once every five minutes. The watcher holds a file
        // lock, so it simply exits while the systemd daemon is running.
        'schedule' => (bool) env('MOSTAQL_WATCH_SCHEDULE', true),
        'python' => env('MOSTAQL_WATCHER_PYTHON', base_path('tools/mostaql-watcher/.venv/bin/python')),
        'script' => env('MOSTAQL_WATCHER_SCRIPT', base_path('tools/mostaql-watcher/mostaql_watcher.py')),
        'timeout_seconds' => 240,
    ],

    /*
    | n8n integration (M10): signed webhooks. Inbound requests older than the
    | tolerance are refused; outbound deliveries retry with backoff (seconds).
    */

    'automation' => [
        'signature_tolerance_seconds' => 300,
        'timeout_seconds' => 10,
        'tries' => 5,
        'backoff' => [60, 300, 900, 3600],
        'max_body_bytes' => 262144,
    ],

    /*
    | Shown on error pages, which must render without the database (so it is
    | not read from Settings).
    */

    'support_email' => env('SUPPORT_EMAIL', 'hello@codefanz.com'),

    /*
    | Public contact form (anti-spam). Submissions faster than min_seconds or
    | older than max_minutes after the form was rendered are discarded.
    */

    'contact_form' => [
        'min_seconds' => 3,
        'max_minutes' => 120,
        'per_minute' => 3,
        'per_day' => 20,
    ],

    /*
    | Request a Quote attachments: stored on the private disk under random
    | names and only downloadable by staff with leads.view. Both the detected
    | MIME type and the file extension must match the allow-list.
    */

    'leads' => [
        'attachments' => [
            'max_files' => 5,
            'max_kb' => (int) env('LEAD_ATTACHMENT_MAX_KB', 10240),
            'extensions' => ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'png', 'jpg', 'jpeg', 'zip'],
            'disk' => env('MEDIA_PRIVATE_DISK', 'local'),
            'directory' => 'lead-attachments',
        ],
        'default_currency' => 'USD',
    ],

    /*
    | SEO (M7.2): audit crawler limits. The crawler only requests the site's own
    | sitemap URLs and internal links; outbound links are HEAD-checked only when
    | check_external_links is on (5 s timeout, http/https only).
    */

    'seo' => [
        'audit' => [
            'max_pages' => (int) env('SEO_AUDIT_MAX_PAGES', 500),
            'max_internal_links' => 200,
            'check_external_links' => (bool) env('SEO_AUDIT_CHECK_EXTERNAL_LINKS', false),
            'max_external_links' => 50,
            'large_image_width' => 600,
        ],
    ],

    'change_requests' => [
        'expires_after_days' => (int) env('CHANGE_REQUEST_EXPIRY_DAYS', 14),
    ],

    /*
    | MCP server (M9): tool-call log retention (model:prune), per-client rate
    | limit bounds and list page sizes for /api/v1/mcp.
    */

    'mcp' => [
        'tool_call_retention_days' => (int) env('MCP_TOOL_CALL_RETENTION_DAYS', 90),
        'max_rate_limit_per_minute' => 600,
        'default_per_page' => 20,
        'max_per_page' => 50,
    ],

    /*
    | Project delivery (M6): documents reuse the lead attachment allow-list
    | (detected MIME type and extension must both match) and the private disk.
    | Conversations are polled by the browser; support tickets marked resolved
    | close automatically after the given number of days (tickets:close-resolved).
    */

    'projects' => [
        'documents' => [
            'disk' => env('MEDIA_PRIVATE_DISK', 'local'),
            'directory' => 'project-documents',
        ],
        'message_max_length' => 5000,
        'poll_seconds' => 20,
        'default_currency' => 'USD',
    ],

    /*
    | Payments (M6.2). Gateways are resolved by key through
    | App\Services\Payments\PaymentGatewayManager: adding a provider means a new
    | driver class implementing App\Contracts\PaymentGateway plus an entry
    | here (and its credential fields in settings.payments). Credentials live
    | in Settings (encrypted); a gateway is offered on the pay page only when
    | its credentials are saved. Amounts are minor units, so only currencies
    | with two decimals are accepted for payment links.
    */

    'payments' => [
        'gateways' => [
            'stripe' => [
                'driver' => StripeGateway::class,
                'label' => 'Stripe',
                'method' => 'Credit or debit card',
                'description' => 'Visa, Mastercard · processed by Stripe',
                'credentials' => ['stripe_secret_key', 'stripe_webhook_secret'],
                'mode_key' => 'stripe_mode',
                'base_url' => env('STRIPE_BASE_URL', 'https://api.stripe.com'),
                // Pinned so response shapes do not change with the account's default API version.
                'api_version' => env('STRIPE_API_VERSION', '2024-06-20'),
                'currencies' => ['USD', 'EUR', 'GBP', 'EGP', 'SAR', 'AED'],
            ],
            'paymob' => [
                'driver' => PaymobGateway::class,
                'label' => 'Paymob',
                'method' => 'Card or mobile wallet',
                'description' => 'Visa, Mastercard, Meeza, wallets · processed by Paymob',
                'credentials' => ['paymob_secret_key', 'paymob_public_key', 'paymob_api_key', 'paymob_hmac_secret', 'paymob_integration_ids'],
                'mode_key' => 'paymob_mode',
                'base_url' => env('PAYMOB_BASE_URL', 'https://accept.paymob.com'),
                // Amounts in piasters; the Egypt account settles EGP only.
                'currencies' => ['EGP'],
            ],
            'paytabs' => [
                'driver' => PayTabsGateway::class,
                'label' => 'PayTabs',
                'method' => 'Credit or debit card',
                'description' => 'Visa, Mastercard, mada, Meeza · processed by PayTabs',
                'credentials' => ['paytabs_profile_id', 'paytabs_server_key'],
                'mode_key' => 'paytabs_mode',
                'default_region' => 'EGY',
                // Each region has its own API host; a profile settles only its region's currencies.
                'regions' => [
                    'EGY' => ['base_url' => env('PAYTABS_EGY_URL', 'https://secure-egypt.paytabs.com'), 'currencies' => ['EGP', 'USD']],
                    'SAU' => ['base_url' => env('PAYTABS_SAU_URL', 'https://secure.paytabs.sa'), 'currencies' => ['SAR', 'USD']],
                    'ARE' => ['base_url' => env('PAYTABS_ARE_URL', 'https://secure.paytabs.com'), 'currencies' => ['AED', 'USD']],
                    'GLOBAL' => ['base_url' => env('PAYTABS_GLOBAL_URL', 'https://secure-global.paytabs.com'), 'currencies' => ['USD', 'EUR', 'GBP', 'AED', 'SAR', 'EGP']],
                ],
            ],
            'fawry' => [
                'driver' => FawryGateway::class,
                'label' => 'Fawry',
                'method' => 'Fawry reference or card',
                'description' => 'Pay at any Fawry outlet or by card · processed by FawryPay',
                'credentials' => ['fawry_merchant_code', 'fawry_secure_key'],
                'mode_key' => 'fawry_mode',
                'test_base_url' => env('FAWRY_TEST_URL', 'https://atfawry.fawrystaging.com'),
                'live_base_url' => env('FAWRY_LIVE_URL', 'https://www.atfawry.com'),
                'currencies' => ['EGP'],
                'reference_expiry_hours' => 48,
            ],
        ],
        'currencies' => ['USD', 'EUR', 'GBP', 'EGP', 'SAR', 'AED'],
        'webhook_tolerance_seconds' => 300,
        'timeout_seconds' => 20,
        'connect_timeout_seconds' => 5,
        'link_default_days' => 14,
        'invoice_due_days' => 14,
        'receipt_link_hours' => 72,
    ],

    /*
    | Social media (M8.2). App credentials live in Settings → Social apps; the
    | API versions are pinned so response shapes do not change underneath us.
    | Rate limits are per platform across all accounts (posts per minute);
    | publish retries back off exponentially and only for transient errors
    | (HTTP 429 / 5xx / connection failures). Tokens are refreshed when they
    | expire within refresh_before_minutes.
    */

    'social' => [
        'providers' => [
            'linkedin' => [
                'label' => 'LinkedIn',
                'credentials' => ['linkedin_client_id', 'linkedin_client_secret'],
                'authorize_url' => 'https://www.linkedin.com/oauth/v2/authorization',
                'token_url' => 'https://www.linkedin.com/oauth/v2/accessToken',
                'api_url' => env('LINKEDIN_API_URL', 'https://api.linkedin.com'),
                'version' => env('LINKEDIN_API_VERSION', '202410'),
                // Community Management API (Pages posting + statistics); needs LinkedIn's product approval.
                'scopes' => ['r_organization_social', 'w_organization_social', 'rw_organization_admin'],
                'pkce' => false,
            ],
            'meta' => [
                'label' => 'Meta (Facebook + Instagram)',
                'credentials' => ['meta_app_id', 'meta_app_secret'],
                'authorize_url' => 'https://www.facebook.com/'.env('META_GRAPH_VERSION', 'v21.0').'/dialog/oauth',
                'graph_url' => env('META_GRAPH_URL', 'https://graph.facebook.com'),
                'version' => env('META_GRAPH_VERSION', 'v21.0'),
                'scopes' => ['pages_show_list', 'pages_read_engagement', 'pages_manage_posts', 'read_insights', 'instagram_basic', 'instagram_content_publish', 'instagram_manage_insights', 'business_management'],
                'pkce' => false,
            ],
            'x' => [
                'label' => 'X',
                'credentials' => ['x_client_id', 'x_client_secret'],
                'authorize_url' => 'https://x.com/i/oauth2/authorize',
                'api_url' => env('X_API_URL', 'https://api.x.com'),
                'scopes' => ['tweet.read', 'tweet.write', 'users.read', 'offline.access', 'media.write'],
                'pkce' => true,
            ],
        ],
        'oauth_state_minutes' => 10,
        'refresh_before_minutes' => [
            'linkedin' => 60 * 24 * 7,
            'x' => 30,
            'meta' => 0,
        ],
        'rate_limits' => [
            'linkedin_page' => 10,
            'facebook_page' => 10,
            'instagram_business' => 5,
            'x' => 5,
        ],
        'publish_tries' => 5,
        'publish_backoff' => [60, 300, 900, 3600],
        'metrics_window_days' => 90,
        'timeout_seconds' => 30,
        'connect_timeout_seconds' => 5,
    ],

    'support' => [
        'auto_close_after_days' => (int) env('SUPPORT_AUTO_CLOSE_DAYS', 7),
        'reply_max_length' => 5000,
    ],

    /*
    |--------------------------------------------------------------------------
    | Security headers and outbound requests (M11)
    |--------------------------------------------------------------------------
    |
    | The SecurityHeaders middleware sends a nonce-based Content-Security-Policy
    | on HTML responses. Extra origins (a CDN for media, for example) can be
    | added per directive. HSTS is only sent on HTTPS requests.
    |
    | Outbound URLs that come from content or admin input (SEO external link
    | check, n8n webhooks) must resolve to public addresses; set
    | ALLOW_PRIVATE_OUTBOUND=true only on a development machine that runs n8n
    | locally.
    |
    */

    'security' => [
        'csp' => [
            'enabled' => (bool) env('CSP_ENABLED', true),
            'report_only' => (bool) env('CSP_REPORT_ONLY', false),
            'img_src' => array_values(array_filter(explode(',', (string) env('CSP_IMG_SRC', '')))),
            'connect_src' => array_values(array_filter(explode(',', (string) env('CSP_CONNECT_SRC', '')))),
            'frame_src' => ['https://www.youtube-nocookie.com', 'https://player.vimeo.com'],
            // Admin pages only: the Firebase SDK that registers a device for Mostaql watch pushes.
            'firebase' => [
                'script_src' => ['https://www.gstatic.com'],
                'connect_src' => ['https://firebaseinstallations.googleapis.com', 'https://fcmregistrations.googleapis.com'],
            ],
            'analytics' => [
                'script_src' => ['https://www.googletagmanager.com'],
                'connect_src' => ['https://*.google-analytics.com', 'https://*.analytics.google.com', 'https://*.googletagmanager.com'],
                'img_src' => ['https://*.google-analytics.com', 'https://*.googletagmanager.com'],
            ],
        ],
        'hsts_max_age' => (int) env('HSTS_MAX_AGE', 31536000),
        // Password::defaults(): at least 12 characters and, when enabled, not found in a known data breach
        // (k-anonymity range query to the Have I Been Pwned API; the test suite turns it off).
        'password_min_length' => 12,
        'check_breached_passwords' => (bool) env('CHECK_BREACHED_PASSWORDS', true),
        // Password reset, password confirmation, password change and 2FA confirmation: per IP and route.
        'auth_attempts_per_minute' => 5,
        'allow_private_outbound' => (bool) env('ALLOW_PRIVATE_OUTBOUND', false),
        // Reverse proxies / CDN edges whose X-Forwarded-* headers are trusted (comma-separated IPs or CIDRs, or `*`
        // when the app is reachable only through the proxy). Empty = trust none (direct Nginx → PHP-FPM).
        'trusted_proxies' => array_values(array_filter(array_map('trim', explode(',', (string) env('TRUSTED_PROXIES', ''))))),
    ],

    /*
    |--------------------------------------------------------------------------
    | Operations (M12): health endpoint, scheduler heartbeat, production checks
    |--------------------------------------------------------------------------
    |
    | GET /health answers {"status":"ok"|"fail"} (200 / 503) to anyone; the
    | per-check details are only shown to an allow-listed IP (CIDR allowed) or
    | a caller sending `X-Health-Token`. Nothing secret is ever included.
    |
    */

    'operations' => [
        'health' => [
            'token' => env('HEALTH_TOKEN'),
            'allowed_ips' => array_values(array_filter(array_map('trim', explode(',', (string) env('HEALTH_ALLOWED_IPS', '127.0.0.1,::1'))))),
            // Oldest waiting job older than this marks the queue unhealthy (workers down or saturated).
            'max_queue_age_seconds' => (int) env('HEALTH_MAX_QUEUE_AGE', 600),
            'min_free_disk_mb' => (int) env('HEALTH_MIN_FREE_DISK_MB', 1024),
        ],
        // The scheduler writes this cache key every minute; older than max_age = cron is not running.
        'scheduler_heartbeat' => [
            'cache_key' => 'operations:scheduler-heartbeat',
            'max_age_seconds' => 300,
        ],
        // Queues the Supervisor workers listen on (deploy/production/supervisor/codefanz-workers.conf).
        'queues' => ['default', 'media', 'social'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Owner account (Database\Seeders\OwnerAccountSeeder)
    |--------------------------------------------------------------------------
    |
    | The platform owner, created by DatabaseSeeder (every deploy) only when the
    | account does not exist yet. Existing accounts are never overwritten, so a
    | password, 2FA or recovery codes changed in the panel survive deploys.
    | Credentials live in the server's .env only; blank SEED_OWNER_EMAIL skips.
    |
    */

    'owner_account' => [
        'name' => env('SEED_OWNER_NAME'),
        'email' => env('SEED_OWNER_EMAIL'),
        'password' => env('SEED_OWNER_PASSWORD'),
        // Base32 TOTP secret (optional). When set, 2FA is confirmed on creation.
        'two_factor_secret' => env('SEED_OWNER_2FA_SECRET'),
        // Single-use recovery code (optional, only meaningful with a 2FA secret).
        'recovery_code' => env('SEED_OWNER_RECOVERY_CODE'),
    ],

];
