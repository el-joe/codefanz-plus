@php
    $lastCycle = $health['last_cycle'];
    $since = fn (?string $time): string => $time ? \Illuminate\Support\Carbon::parse($time)->diffForHumans() : __('never');
    $envExample = "LARAVEL_INGEST_URL=".$ingestUrl."\nLARAVEL_HEARTBEAT_URL=".$heartbeatUrl."\nLARAVEL_SECRET=".(session('watcher_secret') ?? '<'.__('secret').'>')."\nPOLL_INTERVAL=".$interval;
@endphp

<x-layouts.admin :title="__('Mostaql watch settings')" :crumb="__('Mostaql watch')">
    @include('admin.project-watch._nav')

    @if ($errors->any())
        <x-ui.alert tone="danger" :title="__('Please fix the highlighted fields')">{{ __('Some fields need attention.') }}</x-ui.alert>
    @endif

    @if (session('watcher_secret'))
        <x-ui.alert tone="warning" :title="__('Copy the new secret now')" data-new-secret>
            <p>{{ __('Put it in tools/mostaql-watcher/.env as LARAVEL_SECRET and restart the watcher. It will not be shown again.') }}</p>
            <div class="mt-2 flex flex-wrap items-center gap-2">
                <code class="rounded bg-subtle px-2 py-1 font-mono text-xs break-all" dir="ltr">{{ session('watcher_secret') }}</code>
                <button type="button" data-copy="{{ session('watcher_secret') }}" data-copied-label="{{ __('Copied') }}" class="rounded-md border border-line px-2 py-1 text-xs font-semibold text-fg hover:bg-subtle">{{ __('Copy') }}</button>
            </div>
        </x-ui.alert>
    @endif

    <div class="grid grid-cols-1 gap-6 xl:grid-cols-[minmax(0,1fr)_400px]">
        <form method="POST" action="{{ route('admin.project-watch.settings.update') }}" class="flex flex-col gap-6">
            @csrf
            @method('PUT')

            <x-ui.card :title="__('Email notifications')">
                <div class="flex flex-col gap-4">
                    @include('admin._textarea', ['name' => 'recipients', 'id' => 'recipients', 'label' => __('Notification emails'), 'value' => implode(', ', $settings['recipients']), 'rows' => 2, 'max' => 2000, 'help' => __('Comma separated. Empty: the contact email from Settings → Contact is used.')])
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <x-ui.select name="notify_mode" :label="__('Email me about')" :options="$modes" :value="$settings['notify_mode']" />
                        <x-ui.select name="email_locale" :label="__('Email language')" :options="['ar' => __('Arabic'), 'en' => __('English')]" :value="$settings['email_locale']" />
                    </div>
                    <label class="flex items-start gap-3">
                        <input type="hidden" name="batch_emails" value="0">
                        <input type="checkbox" name="batch_emails" value="1" @checked($settings['batch_emails']) class="mt-0.5 size-4 accent-brand">
                        <span class="flex flex-col">
                            <span class="text-sm font-semibold text-fg">{{ __('Combine projects found in the same check into one email') }}</span>
                            <span class="text-xs text-fg-tertiary">{{ __('Off: one email per project.') }}</span>
                        </span>
                    </label>
                    <p class="text-xs text-fg-tertiary">{{ __('In “AI” mode a project the AI could not analyse is emailed when it matches your keywords.') }}</p>
                </div>
            </x-ui.card>

            <x-ui.card :title="__('Push notifications (Firebase)')" data-firebase-settings>
                <div class="flex flex-col gap-4">
                    <p class="text-sm text-fg-secondary">{{ __('Sends the same projects as the emails to your phone and computer, even when the admin panel is closed. Tapping a notification opens the project page here.') }}</p>
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <x-ui.input name="firebase[api_key]" id="firebase_api_key" :label="__('API key')" :value="old('firebase.api_key', $firebase['api_key'])" maxlength="200" dir="ltr" />
                        <x-ui.input name="firebase[project_id]" id="firebase_project_id" :label="__('Project ID')" :value="old('firebase.project_id', $firebase['project_id'])" maxlength="100" dir="ltr" />
                        <x-ui.input name="firebase[sender_id]" id="firebase_sender_id" :label="__('Messaging sender ID')" :value="old('firebase.sender_id', $firebase['sender_id'])" maxlength="50" dir="ltr" />
                        <x-ui.input name="firebase[app_id]" id="firebase_app_id" :label="__('App ID')" :value="old('firebase.app_id', $firebase['app_id'])" maxlength="200" dir="ltr" />
                    </div>
                    <x-ui.input name="firebase[vapid_key]" id="firebase_vapid_key" :label="__('Web push certificate (VAPID key)')" :value="old('firebase.vapid_key', $firebase['vapid_key'])" maxlength="200" dir="ltr" :helper="__('Firebase console → Project settings → Cloud Messaging → Web Push certificates → Key pair.')" />
                    <div class="flex flex-wrap items-center gap-2 text-sm" data-firebase-service-account>
                        <span class="font-semibold text-fg">{{ __('Service account JSON') }}:</span>
                        @if ($firebaseServiceAccount)
                            <x-ui.badge tone="success">{{ __('Saved') }}</x-ui.badge>
                            <span class="font-mono text-xs text-fg-secondary break-all" dir="ltr">{{ $firebaseServiceAccount }}</span>
                        @else
                            <x-ui.badge tone="warning">{{ __('Not saved yet') }}</x-ui.badge>
                        @endif
                    </div>
                    @include('admin._textarea', ['name' => 'firebase[service_account_json]', 'id' => 'firebase_service_account_json', 'label' => $firebaseServiceAccount ? __('Replace the service account JSON') : __('Service account JSON'), 'value' => '', 'rows' => 4, 'max' => 10000, 'mono' => true, 'help' => $firebaseServiceAccount ? __('The saved key is kept and never shown again, so this box stays empty after saving. Paste a new key file only to replace it.') : __('Firebase console → Project settings → Service accounts → Generate new private key. Paste the whole file. Stored encrypted.')])
                </div>
            </x-ui.card>

            <x-ui.card :title="__('Keywords & budget')">
                <div class="flex flex-col gap-4">
                    @include('admin._textarea', ['name' => 'keywords', 'id' => 'keywords', 'label' => __('Include keywords'), 'value' => $keywordsText, 'rows' => 8, 'max' => 5000, 'mono' => true, 'help' => __('One per line (or comma separated) as “keyword: weight”, weight 1–100 (default 10). The keyword score is the sum of matched weights, capped at 100. Arabic and English both work.')])
                    @include('admin._textarea', ['name' => 'excludes', 'id' => 'excludes', 'label' => __('Exclude keywords'), 'value' => implode(', ', $settings['excludes']), 'rows' => 2, 'max' => 2000, 'help' => __('A project mentioning any of these scores 0 and never counts as a match.')])
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <x-ui.input name="match_score" type="number" min="1" max="100" :label="__('Keyword score that counts as a match')" :value="$settings['match_score']" required />
                        <x-ui.input name="min_budget" type="number" min="0" :label="__('Minimum budget (USD)')" :value="$settings['min_budget']" :helper="__('Empty: no minimum. Projects without a budget are not filtered out.')" />
                    </div>
                </div>
            </x-ui.card>

            <x-ui.card :title="__('AI analysis')">
                <div class="flex flex-col gap-4">
                    <label class="flex items-start gap-3">
                        <input type="hidden" name="ai_enabled" value="0">
                        <input type="checkbox" name="ai_enabled" value="1" @checked($settings['ai_enabled']) class="mt-0.5 size-4 accent-brand">
                        <span class="flex flex-col">
                            <span class="text-sm font-semibold text-fg">{{ __('Analyse new projects with AI') }}</span>
                            <span class="text-xs text-fg-tertiary">{{ __('Fit score, apply / maybe / skip verdict, Arabic summary, suggested bid and an Arabic proposal draft. Uses the AI providers & models failover chain and the AI budget.') }}</span>
                        </span>
                    </label>
                    <x-ui.input name="ai_threshold" type="number" min="0" max="100" :label="__('AI threshold')" :value="$settings['ai_threshold']" required :helper="__('Minimum keyword score before the AI is asked (0 = every project that is not excluded).')" />
                    @include('admin._textarea', ['name' => 'ai_instructions', 'id' => 'ai_instructions', 'label' => __('About your skills (for the AI)'), 'value' => $settings['ai_instructions'], 'rows' => 4, 'max' => 2000, 'help' => __('What you do, prefer and avoid. Also used as the facts for proposal drafts.')])
                    @can('settings.manage')
                        <a href="{{ route('admin.ai-providers.index') }}" class="text-sm font-semibold text-fg-brand hover:underline">{{ __('Choose the model, temperature and limits for “Mostaql watch” in AI providers & models') }}</a>
                    @endcan
                </div>
            </x-ui.card>

            <x-ui.card :title="__('Proposal writing')">
                <div class="flex flex-col gap-4">
                    @include('admin._textarea', ['name' => 'proposal_context', 'id' => 'proposal_context', 'label' => __('Proposal instructions'), 'value' => $settings['proposal_context'], 'rows' => 16, 'max' => \App\Services\ProjectWatch\ProjectWatchSettings::PROPOSAL_CONTEXT_MAX, 'help' => __('How the AI should write your proposals: tone, structure, what to mention or avoid, and true facts about your work.')])
                    <div class="flex flex-col gap-1">
                        <p class="text-sm font-semibold text-fg">{{ __('Past proposals and templates') }}</p>
                        <p class="text-xs text-fg-tertiary">{{ __('Paste proposals you sent on Mostaql or templates you use. The AI learns your style from the two closest to each project and does not copy their details. Clear the text to remove one.') }}</p>
                    </div>
                    @for ($slot = 0; $slot < $exampleSlots; $slot++)
                        @php($example = $settings['proposal_examples'][$slot] ?? ['title' => '', 'body' => ''])
                        <details class="rounded-md border border-line" @if ($errors->has("proposal_examples.$slot.title") || $errors->has("proposal_examples.$slot.body")) open @endif>
                            <summary class="cursor-pointer px-3 py-2 text-sm font-semibold text-fg">
                                {{ __('Proposal :number', ['number' => $slot + 1]) }}
                                <span class="font-normal text-fg-tertiary">— {{ $example['body'] === '' ? __('Empty') : ($example['title'] ?: \Illuminate\Support\Str::limit($example['body'], 60)) }}</span>
                            </summary>
                            <div class="flex flex-col gap-3 border-t border-line p-3">
                                <x-ui.input name="proposal_examples[{{ $slot }}][title]" id="proposal_example_{{ $slot }}_title" :label="__('Name')" :value="old('proposal_examples.'.$slot.'.title', $example['title'])" maxlength="120" :helper="__('For example: Laravel store, accepted.')" />
                                @include('admin._textarea', ['name' => "proposal_examples[$slot][body]", 'id' => "proposal_example_{$slot}_body", 'label' => __('Proposal text'), 'value' => $example['body'], 'rows' => 8, 'max' => 3000])
                            </div>
                        </details>
                    @endfor
                </div>
            </x-ui.card>

            <div class="flex flex-wrap gap-3"><x-ui.button>{{ __('Save settings') }}</x-ui.button></div>
        </form>

        <div class="flex flex-col gap-6">
            <x-ui.card :title="__('Watcher health')" data-watcher-health>
                <div class="flex items-center justify-between gap-3">
                    <p class="text-sm text-fg">{{ __('Status') }}</p>
                    <x-ui.badge :tone="$alive ? 'success' : 'warning'">{{ $alive ? __('Online') : __('Offline') }}</x-ui.badge>
                </div>
                <dl class="mt-3 flex flex-col gap-1.5 text-sm">
                    <div class="flex justify-between gap-3"><dt class="text-fg-tertiary">{{ __('Last heartbeat') }}</dt><dd class="text-fg">{{ $since($health['last_heartbeat_at']) }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-fg-tertiary">{{ __('Last new project') }}</dt><dd class="text-fg">{{ $since($health['last_ingest_at']) }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-fg-tertiary">{{ __('Projects today') }}</dt><dd class="text-fg">{{ $projectsToday }}</dd></div>
                    @if ($health['mode'])
                        <div class="flex justify-between gap-3"><dt class="text-fg-tertiary">{{ __('Mode') }}</dt><dd class="text-fg" dir="ltr">{{ $health['mode'] }}@if ($health['interval']) · {{ $health['interval'] }}s @endif @if ($health['version']) · v{{ $health['version'] }} @endif</dd></div>
                    @endif
                    @if ($lastCycle !== [])
                        <div class="flex justify-between gap-3"><dt class="text-fg-tertiary">{{ __('Last check') }}</dt><dd class="text-fg">{{ __(':found listed · :new new · :pending waiting', ['found' => $lastCycle['found'] ?? 0, 'new' => $lastCycle['new'] ?? 0, 'pending' => $lastCycle['pending'] ?? 0]) }}</dd></div>
                    @endif
                </dl>
                @if ($health['last_error'])
                    <p class="mt-3 rounded-md bg-warning-subtle px-3 py-2 text-xs text-fg-warning" dir="ltr">{{ $health['last_error'] }}</p>
                    <p class="mt-1 text-xs text-fg-tertiary">{{ __('Reported :time', ['time' => $since($health['last_error_at'])]) }}</p>
                @endif
            </x-ui.card>

            <x-ui.card :title="__('Watcher connection')">
                <div class="flex flex-col gap-3 text-sm">
                    <div>
                        <p class="text-xs text-fg-tertiary">{{ __('Ingest URL') }}</p>
                        <div class="flex items-center gap-2"><code class="font-mono text-xs break-all" dir="ltr">{{ $ingestUrl }}</code>
                            <button type="button" data-copy="{{ $ingestUrl }}" data-copied-label="{{ __('Copied') }}" class="rounded-md border border-line px-2 py-0.5 text-xs font-semibold text-fg hover:bg-subtle">{{ __('Copy') }}</button></div>
                    </div>
                    <div>
                        <p class="text-xs text-fg-tertiary">{{ __('Heartbeat URL') }}</p>
                        <code class="font-mono text-xs break-all" dir="ltr">{{ $heartbeatUrl }}</code>
                    </div>
                    <div>
                        <p class="text-xs text-fg-tertiary">{{ __('Signing secret') }}</p>
                        <p class="font-mono text-xs" dir="ltr">{{ $maskedSecret ?? __('Not created yet') }}</p>
                    </div>
                    <form method="POST" action="{{ route('admin.project-watch.settings.secret') }}" @if ($hasSecret) data-confirm="{{ __('The running watcher stops being accepted until you put the new secret in its .env. Continue?') }}" @endif>
                        @csrf
                        <x-ui.button variant="secondary" size="sm">{{ $hasSecret ? __('Rotate secret') : __('Create secret') }}</x-ui.button>
                    </form>
                    <div>
                        <p class="text-xs text-fg-tertiary">{{ __('Suggested poll interval') }}</p>
                        <p class="text-fg">{{ __(':seconds seconds (daemon); the scheduler fallback runs every 5 minutes.', ['seconds' => $interval]) }}</p>
                    </div>
                    <div>
                        <div class="mb-1 flex items-center justify-between gap-2">
                            <p class="text-xs text-fg-tertiary">{{ __('tools/mostaql-watcher/.env') }}</p>
                            <button type="button" data-copy="{{ $envExample }}" data-copied-label="{{ __('Copied') }}" class="rounded-md border border-line px-2 py-0.5 text-xs font-semibold text-fg hover:bg-subtle">{{ __('Copy') }}</button>
                        </div>
                        <pre class="overflow-x-auto rounded-md bg-subtle p-3 font-mono text-xs" dir="ltr">{{ $envExample }}</pre>
                    </div>
                    <p class="text-xs text-fg-tertiary">{{ __('Install and run the watcher as described in tools/mostaql-watcher/README.md.') }}</p>
                </div>
            </x-ui.card>

            <x-ui.card :title="__('Push on this device')" data-push-devices>
                <div class="flex flex-col gap-3 text-sm">
                    <div class="flex items-center justify-between gap-3">
                        <p class="text-fg">{{ __('Firebase') }}</p>
                        <x-ui.badge :tone="$firebaseReady ? 'success' : 'warning'">{{ $firebaseReady ? __('Configured') : __('Not configured') }}</x-ui.badge>
                    </div>
                    @if ($firebaseMissing !== [])
                        <p class="text-xs text-fg-warning">{{ __('Still missing: :fields', ['fields' => implode('، ', $firebaseMissing)]) }}</p>
                    @endif
                    <p class="text-fg-secondary">{{ trans_choice(':count device receives pushes.|:count devices receive pushes.', count($pushDevices)) }}</p>
                    @if ($firebaseWebConfig)
                        <x-ui.button type="button" size="sm" class="self-start" data-push-enable data-config="{{ json_encode($firebaseWebConfig) }}" data-endpoint="{{ route('admin.project-watch.settings.push-devices.store') }}"
                            data-denied="{{ __('Notifications are blocked for this site. Click the lock icon next to the address bar, set Notifications to Allow, reload the page and press the button again.') }}"
                            data-dismissed="{{ __('The browser prompt was closed. Press the button again and choose “Allow”.') }}"
                            data-insecure="{{ __('Browsers allow notifications only over https. Open the admin panel with https:// and try again.') }}"
                            data-working="{{ __('Turning on push for this device…') }}"
                            data-enabled="{{ __('Push notifications are on for this device.') }}"
                            data-unsupported="{{ __('This browser cannot receive push notifications. On iPhone, add this site to the Home Screen first and open it from there.') }}"
                            data-failed="{{ __('Could not turn on push for this device.') }}">{{ __('Enable on this device') }}</x-ui.button>
                        <p class="text-xs text-fg-tertiary" data-push-status aria-live="polite">{{ __('Your browser will ask to allow notifications: choose “Allow”.') }}</p>
                    @else
                        <p class="text-xs text-fg-tertiary">{{ __('Save the Firebase keys first.') }}</p>
                    @endif
                    <div class="flex flex-wrap gap-2">
                        <form method="POST" action="{{ route('admin.project-watch.settings.test-push') }}">
                            @csrf
                            <x-ui.button variant="secondary" size="sm" :disabled="! $firebaseReady || $pushDevices === []">{{ __('Send test push') }}</x-ui.button>
                        </form>
                        @if ($pushDevices !== [])
                            <form method="POST" action="{{ route('admin.project-watch.settings.push-devices.destroy') }}" data-confirm="{{ __('Stop pushes on every device?') }}">
                                @csrf
                                @method('DELETE')
                                <x-ui.button variant="secondary" size="sm">{{ __('Remove all devices') }}</x-ui.button>
                            </form>
                        @endif
                    </div>
                </div>
            </x-ui.card>

            <x-ui.card :title="__('Test email')">
                <p class="text-sm text-fg-secondary">{{ __('Sends the latest project (or a sample) to: :recipients', ['recipients' => implode(', ', $effectiveRecipients) ?: __('nobody yet')]) }}</p>
                @if ($mailer === 'log' || $mailer === 'array')
                    <p class="mt-2 text-xs text-fg-warning">{{ __('The mailer is “:mailer”: emails are written to the log, not delivered. Configure SMTP (MAIL_* in .env) for real mail.', ['mailer' => $mailer]) }}</p>
                @endif
                <form method="POST" action="{{ route('admin.project-watch.settings.test-email') }}" class="mt-3">
                    @csrf
                    <x-ui.button variant="secondary" size="sm" :disabled="$effectiveRecipients === []">{{ __('Send test email') }}</x-ui.button>
                </form>
            </x-ui.card>
        </div>
    </div>
</x-layouts.admin>
