@php
    $field = 'w-full rounded-md border border-line-strong bg-surface px-2.5 py-1.5 text-sm text-fg focus:border-line-focus focus:outline-none focus:ring-4 focus:ring-brand/20';
    $modelOptions = $models->mapWithKeys(fn ($model) => [$model->id => $model->provider->label().' · '.$model->displayName()])->all();
@endphp

<x-layouts.admin :title="__('AI providers & models')" :crumb="__('AI & Automation')">
    <x-ui.alert tone="info" :title="__('Automatic failover')">
        {{ __('Every AI call tries the feature’s preferred model first, then each enabled model below in order. A model that hits a rate limit, quota or outage cools down (Retry-After, else 1, 2, 4… minutes up to an hour) and the next one answers. Kill switches, the monthly budget and usage limits still apply first.') }}
    </x-ui.alert>

    @if ($errors->any())
        <x-ui.alert tone="danger" :title="__('Please fix the highlighted fields')">{{ $errors->first() }}</x-ui.alert>
    @endif

    {{-- Providers --}}
    <section aria-labelledby="providers-heading" class="flex flex-col gap-4">
        <h2 id="providers-heading" class="text-lg font-semibold text-fg">{{ __('Providers') }}</h2>
        <div class="grid grid-cols-1 gap-4 xl:grid-cols-2">
            @foreach ($providers as $provider)
                @php($name = $provider['name'])
                @php($config = $provider['config'])
                <x-ui.card data-provider-card="{{ $name->value }}">
                    <div class="mb-4 flex flex-wrap items-center gap-3">
                        <h3 class="flex-1 text-base font-semibold text-fg" dir="ltr">{{ $name->label() }}</h3>
                        @if (! $config->enabled)
                            <x-ui.badge>{{ __('Disabled') }}</x-ui.badge>
                        @elseif ($config->isConfigured())
                            <x-ui.badge tone="success">{{ __('Ready') }}</x-ui.badge>
                        @else
                            <x-ui.badge tone="warning">{{ __('Needs an API key') }}</x-ui.badge>
                        @endif
                        <span class="text-xs text-fg-tertiary">{{ trans_choice(':count model|:count models', $provider['models'], ['count' => $provider['models']]) }}</span>
                    </div>

                    <form method="POST" action="{{ route('admin.ai-providers.providers.update', $name->value) }}" class="flex flex-col gap-4">
                        @csrf
                        @method('PUT')
                        <label class="flex items-center gap-2 text-sm font-semibold text-fg">
                            <input type="checkbox" name="is_enabled" value="1" @checked($config->enabled) class="size-4 accent-brand">
                            {{ __('Use this provider') }}
                        </label>
                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                            <div class="sm:col-span-2">
                                <x-ui.input :id="'base-url-'.$name->value" name="base_url" :label="__('Base URL')" :value="$provider['stored']['base_url']" :placeholder="$config->baseUrl" dir="ltr" />
                            </div>
                            <x-ui.input :id="'timeout-'.$name->value" name="timeout" type="number" min="1" max="600" :label="__('Timeout (seconds)')" :value="$provider['stored']['timeout']" :placeholder="$config->timeoutSeconds" dir="ltr" />
                        </div>
                        <div class="flex flex-col gap-2">
                            <x-ui.input :id="'api-key-'.$name->value" name="api_key" type="password" autocomplete="new-password" dir="ltr"
                                        :label="$name->requiresApiKey() ? __('API key') : __('API key (optional)')"
                                        :helper="$provider['maskedKey'] ? __('Saved as :value. Leave blank to keep it.', ['value' => $provider['maskedKey']]) : __('Encrypted at rest and never shown again after saving.')" />
                            @if ($provider['maskedKey'])
                                <label class="flex items-center gap-2 text-sm text-fg-secondary">
                                    <input type="checkbox" name="clear_api_key" value="1" class="size-4 accent-brand">
                                    {{ __('Remove the saved value') }}
                                </label>
                            @endif
                        </div>
                        <div><x-ui.button size="sm">{{ __('Save provider') }}</x-ui.button></div>
                    </form>

                    <div class="mt-4 flex flex-wrap items-center gap-2 border-t border-line-subtle pt-4">
                        <form method="POST" action="{{ route('admin.ai-providers.providers.test', $name->value) }}">
                            @csrf
                            <x-ui.button size="sm" variant="secondary">{{ __('Test connection') }}</x-ui.button>
                        </form>
                        <form method="POST" action="{{ route('admin.ai-providers.providers.sync', $name->value) }}">
                            @csrf
                            <x-ui.button size="sm" variant="secondary">{{ __('Sync models') }}</x-ui.button>
                        </form>
                        @if (($test['provider'] ?? null) === $name->value)
                            <p class="text-sm {{ $test['ok'] ? 'text-fg-success' : 'text-fg-danger' }}" data-provider-test role="status">
                                @if ($test['ok'])
                                    {{ __('Connected in :ms ms · :count chat models', ['ms' => $test['latency_ms'], 'count' => $test['models']]) }}
                                @else
                                    {{ __('Failed after :ms ms: :error', ['ms' => $test['latency_ms'], 'error' => $test['error']]) }}
                                @endif
                            </p>
                        @endif
                    </div>
                </x-ui.card>
            @endforeach
        </div>
    </section>

    {{-- Models (failover chain) --}}
    <x-ui.card padding="p-0" class="overflow-x-auto">
        <div class="px-5 pt-5 pb-3">
            <h2 class="text-lg font-semibold text-fg">{{ __('Models & failover order') }}</h2>
            <p class="mt-1 text-sm text-fg-secondary">{{ __('Tried top to bottom. Models without strict JSON-schema support get JSON mode with the schema in the prompt, and their answers are repaired before they are rejected.') }}</p>
        </div>
        <table class="w-full text-sm" data-ai-models>
            <thead class="bg-subtle text-xs text-fg-tertiary">
                <tr>
                    <th scope="col" class="px-3 py-3 text-start font-semibold">{{ __('Order') }}</th>
                    <th scope="col" class="px-3 py-3 text-start font-semibold">{{ __('Model') }}</th>
                    <th scope="col" class="px-3 py-3 text-start font-semibold">{{ __('Status') }}</th>
                    <th scope="col" class="px-3 py-3 text-start font-semibold">{{ __('Enabled') }}</th>
                    <th scope="col" class="px-3 py-3 text-start font-semibold">{{ __('JSON schema') }}</th>
                    <th scope="col" class="px-3 py-3 text-start font-semibold">{{ __('Priority') }}</th>
                    <th scope="col" class="px-3 py-3 text-start font-semibold">{{ __('Requests / min') }}</th>
                    <th scope="col" class="px-3 py-3 text-start font-semibold">{{ __('Requests / day') }}</th>
                    <th scope="col" class="px-3 py-3 text-start font-semibold">{{ __('Max output tokens') }}</th>
                    <th scope="col" class="px-3 py-3 text-end font-semibold"><span class="sr-only">{{ __('Actions') }}</span></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($models as $model)
                    @php($formId = 'ai-model-'.$model->id)
                    <tr class="border-t border-line-subtle align-top" data-ai-model="{{ $model->provider->value }}:{{ $model->model }}">
                        <td class="px-3 py-3">
                            <div class="flex gap-1">
                                @foreach (['up' => __('Move up'), 'down' => __('Move down')] as $direction => $label)
                                    <form method="POST" action="{{ route('admin.ai-providers.models.move', $model) }}">
                                        @csrf
                                        <input type="hidden" name="direction" value="{{ $direction }}">
                                        <button type="submit" class="rounded-md border border-line-strong px-2 py-1 text-xs text-fg hover:bg-subtle disabled:opacity-40"
                                                aria-label="{{ $label }}: {{ $model->displayName() }}" @disabled(($direction === 'up' && $loop->parent->first) || ($direction === 'down' && $loop->parent->last))>{{ $direction === 'up' ? '↑' : '↓' }}</button>
                                    </form>
                                @endforeach
                            </div>
                        </td>
                        <td class="px-3 py-3">
                            <p class="font-semibold text-fg" dir="auto">{{ $model->displayName() }}</p>
                            <p class="text-xs text-fg-tertiary" dir="ltr">{{ $model->provider->label() }} · {{ $model->model }}</p>
                            @if ($model->last_error)
                                <p class="mt-1 text-xs text-fg-danger" dir="ltr">{{ $model->last_error }}</p>
                            @endif
                            @if ($model->last_success_at)
                                <p class="text-xs text-fg-tertiary">{{ __('Last success :time', ['time' => $model->last_success_at->diffForHumans()]) }}</p>
                            @endif
                        </td>
                        <td class="px-3 py-3">
                            @if (! $model->is_enabled)
                                <x-ui.badge>{{ __('Disabled') }}</x-ui.badge>
                            @elseif ($model->isCoolingDown())
                                <x-ui.badge tone="warning" data-cooldown>{{ __('Cooling down until :time', ['time' => $model->cooldown_until->translatedFormat('H:i')]) }}</x-ui.badge>
                                <form method="POST" action="{{ route('admin.ai-providers.models.reset-cooldown', $model) }}" class="mt-2">
                                    @csrf
                                    <button type="submit" class="text-xs font-semibold text-fg-brand hover:underline">{{ __('Reset cooldown') }}</button>
                                </form>
                            @else
                                <x-ui.badge tone="success">{{ __('Available') }}</x-ui.badge>
                            @endif
                        </td>
                        <td class="px-3 py-3">
                            <input type="checkbox" name="is_enabled" value="1" form="{{ $formId }}" @checked($model->is_enabled) class="size-4 accent-brand" aria-label="{{ __('Enabled') }}: {{ $model->displayName() }}">
                        </td>
                        <td class="px-3 py-3">
                            <input type="checkbox" name="supports_json_schema" value="1" form="{{ $formId }}" @checked($model->supports_json_schema) class="size-4 accent-brand" aria-label="{{ __('JSON schema') }}: {{ $model->displayName() }}">
                        </td>
                        <td class="px-3 py-3"><input type="number" name="priority" min="0" max="100000" value="{{ $model->priority }}" form="{{ $formId }}" class="{{ $field }} w-20" dir="ltr" aria-label="{{ __('Priority') }}: {{ $model->displayName() }}"></td>
                        <td class="px-3 py-3"><input type="number" name="rpm_limit" min="1" value="{{ $model->rpm_limit }}" form="{{ $formId }}" placeholder="{{ __('No cap') }}" class="{{ $field }} w-24" dir="ltr" aria-label="{{ __('Requests / min') }}: {{ $model->displayName() }}"></td>
                        <td class="px-3 py-3"><input type="number" name="daily_limit" min="1" value="{{ $model->daily_limit }}" form="{{ $formId }}" placeholder="{{ __('No cap') }}" class="{{ $field }} w-24" dir="ltr" aria-label="{{ __('Requests / day') }}: {{ $model->displayName() }}"></td>
                        <td class="px-3 py-3"><input type="number" name="max_output_tokens" min="1" value="{{ $model->max_output_tokens }}" form="{{ $formId }}" placeholder="{{ __('Default') }}" class="{{ $field }} w-24" dir="ltr" aria-label="{{ __('Max output tokens') }}: {{ $model->displayName() }}"></td>
                        <td class="px-3 py-3 text-end">
                            <div class="flex justify-end gap-2">
                                <form id="{{ $formId }}" method="POST" action="{{ route('admin.ai-providers.models.update', $model) }}">
                                    @csrf
                                    @method('PUT')
                                    <input type="hidden" name="label" value="{{ $model->label }}">
                                    <input type="hidden" name="context_window" value="{{ $model->context_window }}">
                                    <x-ui.button size="sm" variant="secondary">{{ __('Save') }}</x-ui.button>
                                </form>
                                <form method="POST" action="{{ route('admin.ai-providers.models.destroy', $model) }}" data-confirm="{{ __('Remove this model from the failover chain?') }}" data-confirm-label="{{ __('Remove') }}">
                                    @csrf
                                    @method('DELETE')
                                    <x-ui.button size="sm" variant="ghost">{{ __('Remove') }}</x-ui.button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="10" class="px-5 py-6 text-center text-fg-secondary">{{ __('No models yet. Add one below or sync a provider; until then the default provider from Settings → Integrations is used on its own.') }}</td></tr>
                @endforelse
            </tbody>
        </table>

        <form method="POST" action="{{ route('admin.ai-providers.models.store') }}" class="flex flex-wrap items-end gap-3 border-t border-line-subtle px-5 py-4" data-add-model>
            @csrf
            <div class="w-40"><x-ui.select id="new-model-provider" name="provider" :label="__('Provider')" :options="\App\Enums\AiProviderName::options()" /></div>
            <div class="w-56"><x-ui.input id="new-model-id" name="model" :label="__('Model ID')" dir="ltr" required /></div>
            <div class="w-56"><x-ui.input id="new-model-label" name="label" :label="__('Label (optional)')" /></div>
            <label class="flex items-center gap-2 pb-3 text-sm text-fg">
                <input type="checkbox" name="supports_json_schema" value="1" class="size-4 accent-brand">
                {{ __('Strict JSON schema') }}
            </label>
            <input type="hidden" name="is_enabled" value="1">
            <div class="pb-0.5"><x-ui.button size="sm">{{ __('Add model') }}</x-ui.button></div>
        </form>
    </x-ui.card>

    {{-- Smart usage --}}
    <form method="POST" action="{{ route('admin.ai-providers.routing.update') }}" class="flex flex-col gap-4" data-ai-routing>
        @csrf
        @method('PUT')
        <x-ui.card padding="p-0" class="overflow-x-auto">
            <div class="px-5 pt-5 pb-3">
                <h2 class="text-lg font-semibold text-fg">{{ __('Smart usage per feature') }}</h2>
                <p class="mt-1 text-sm text-fg-secondary">{{ __('Blank temperature and output limit keep each feature’s own defaults. A preferred model is tried first while it is available.') }}</p>
            </div>
            <table class="w-full text-sm">
                <thead class="bg-subtle text-xs text-fg-tertiary">
                    <tr>
                        <th scope="col" class="px-4 py-3 text-start font-semibold">{{ __('Feature') }}</th>
                        <th scope="col" class="px-4 py-3 text-start font-semibold">{{ __('On') }}</th>
                        <th scope="col" class="px-4 py-3 text-start font-semibold">{{ __('Preferred model') }}</th>
                        <th scope="col" class="px-4 py-3 text-start font-semibold">{{ __('Temperature') }}</th>
                        <th scope="col" class="px-4 py-3 text-start font-semibold">{{ __('Max output tokens') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($features as $row)
                        @php($key = $row['feature']->value)
                        @php($settings = $row['settings'])
                        <tr class="border-t border-line-subtle" data-feature="{{ $key }}">
                            <td class="px-4 py-3 font-semibold text-fg">{{ $row['feature']->label() }}</td>
                            <td class="px-4 py-3">
                                <input type="hidden" name="features[{{ $key }}][enabled]" value="0">
                                <input type="checkbox" name="features[{{ $key }}][enabled]" value="1" @checked($settings['enabled']) class="size-4 accent-brand" aria-label="{{ __('On') }}: {{ $row['feature']->label() }}">
                            </td>
                            <td class="px-4 py-3">
                                <select name="features[{{ $key }}][preferred_model_id]" class="{{ $field }} min-w-48" aria-label="{{ __('Preferred model') }}: {{ $row['feature']->label() }}">
                                    <option value="">{{ __('Follow the failover order') }}</option>
                                    @foreach ($modelOptions as $id => $label)
                                        <option value="{{ $id }}" @selected($settings['preferred_model_id'] === $id)>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </td>
                            <td class="px-4 py-3"><input type="number" name="features[{{ $key }}][temperature]" min="0" max="2" step="0.1" value="{{ $settings['temperature'] }}" placeholder="{{ __('Default') }}" class="{{ $field }} w-24" dir="ltr" aria-label="{{ __('Temperature') }}: {{ $row['feature']->label() }}"></td>
                            <td class="px-4 py-3"><input type="number" name="features[{{ $key }}][max_tokens]" min="1" max="200000" value="{{ $settings['max_tokens'] }}" placeholder="{{ __('Default') }}" class="{{ $field }} w-28" dir="ltr" aria-label="{{ __('Max output tokens') }}: {{ $row['feature']->label() }}"></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </x-ui.card>

        <x-ui.card :title="__('Global smart usage')">
            <div class="grid grid-cols-1 gap-5 md:grid-cols-2">
                <x-ui.input id="cache-minutes" name="cache_minutes" type="number" min="0" max="10080" :label="__('Cache identical requests (minutes)')" :value="$global['cache_minutes']" dir="ltr"
                            :helper="__('0 turns the cache off. Only requests with a temperature of 0.3 or lower are cached.')" />
                <label class="flex items-start gap-2 pt-7 text-sm text-fg">
                    <input type="checkbox" name="json_repair" value="1" @checked($global['json_repair']) class="mt-0.5 size-4 accent-brand">
                    <span>{{ __('Repair JSON answers (strip Markdown fences, extract the first JSON object) before rejecting them') }}</span>
                </label>
            </div>
        </x-ui.card>

        <div><x-ui.button>{{ __('Save smart usage') }}</x-ui.button></div>
    </form>
</x-layouts.admin>
