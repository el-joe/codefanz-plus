{{-- Request a Quote (Figma "14 · Request a Quote"): two steps in the browser, one form without JavaScript. --}}
@php
    use App\Http\Requests\QuoteRequest;

    $languages = \App\Models\Language::active();
    $sent = session('quote_sent');
    $sentReference = session('quote_reference');
    $attachmentRules = config('codefanz.leads.attachments');
    $acceptedExtensions = collect($attachmentRules['extensions'])->map(fn ($extension) => '.'.$extension)->implode(',');
    $maxMb = round($attachmentRules['max_kb'] / 1024, 1);
    $initialStep = 1;
    foreach (QuoteRequest::STEPS as $number => $fields) {
        if (collect($fields)->contains(fn ($field) => $errors->has($field) || $errors->has($field.'.*'))) {
            $initialStep = $number;
            break;
        }
    }
    $steps = [1 => __('Your project'), 2 => __('How can we reach you?')];
    $privacyUrl = \App\Models\Page::privacyPolicyUrl();
    $pricingUrl = \Illuminate\Support\Facades\Route::has('pricing') ? route('pricing') : null;
    $whatsapp = app(\App\Services\Settings::class)->get('contact', 'whatsapp');
    $oldServices = array_map('intval', (array) old('services', $selectedServices));
    $oldPlatforms = (array) old('platforms', []);
    $oldTechnologies = array_map('intval', (array) old('technologies', []));
    // Field skin (dark surface, radius 12, focus halo, error border) comes from the public form styles in app.css (§4.9).
    $textareaClass = fn (string $field) => 'w-full px-3 py-2.5 type-body-md';
    $checkboxCard = 'flex cursor-pointer items-center gap-2.5 rounded-cine-control border border-cine-hairline-strong bg-cine-surface px-3 py-2.5 type-body-sm text-fg transition-colors hover:border-white/24 has-checked:border-cine-indigo-300/60 has-checked:bg-cine-indigo/15 has-focus-visible:outline-2 has-focus-visible:outline-offset-2 has-focus-visible:outline-cine-indigo-300';
    $checkboxInline = 'flex cursor-pointer items-center gap-2.5 type-body-md text-fg';
    $stepCard = 'flex flex-col gap-5 rounded-cine-card border border-cine-hairline bg-cine-night p-5 shadow-cine-card sm:p-8';
    $stepTitle = 'flex items-center gap-3 type-h5 text-fg sm:type-h4';
    $stepNumber = 'flex size-8 shrink-0 items-center justify-center rounded-cine-control tile-v2 type-label-md text-cine-indigo-300';
    $fieldLabel = 'type-label-md text-fg';
@endphp

<x-layouts.public
    :title="__('Request a quote for your software project')"
    :description="__('Tell us about your project in two short steps. We reply within one business day with next steps.')"
    :alternates="$languages->keys()->mapWithKeys(fn ($code) => [$code => route('quote', ['locale' => $code])])->all()">
    <x-site.page-hero :eyebrow="__('Start your project')" :title="__('Tell us what you want to build')"
                      :lead="__('Takes about 2 minutes. You’ll receive a free preliminary estimate — no payment or commitment required.')"
                      :crumbs="[__('Request a Quote') => null]" size="sm">
        <div class="flex flex-wrap gap-x-6 gap-y-2">
            @if (is_string($whatsapp) && $whatsapp !== '')
                <a href="{{ \App\Services\ContactChannels::whatsappUrl($whatsapp) }}?text={{ rawurlencode(__('Hello CodeFanz, I would like to discuss a project.')) }}" target="_blank" rel="noopener" data-contact-click="whatsapp"
                   class="inline-flex w-fit items-center gap-2 rounded-sm type-label-md text-fg-brand hover:underline">
                    {{ __('Prefer WhatsApp? Message us') }}
                    <x-ui.arrow :size="16" />
                </a>
            @endif
            <a href="{{ route('assistant') }}" class="inline-flex w-fit items-center gap-2 rounded-sm type-label-md text-fg-brand hover:underline">
                {{ __('Or just tap your answers in the project planner') }}
                <x-ui.arrow :size="16" />
            </a>
        </div>
    </x-site.page-hero>

    <x-site.section tone="canvas" inner="grid items-start gap-8 lg:grid-cols-[minmax(0,43.25rem)_minmax(0,1fr)] lg:gap-10 xl:grid-cols-[minmax(0,43.25rem)_20rem] xl:justify-between">
        <div class="min-w-0">
            @if ($sent)
                <x-ui.alert tone="success" :title="__('Thank you — your request is on its way.')" data-quote-sent>
                    @if ($sentReference)
                        <p>{{ __('Your reference number is :reference.', ['reference' => $sentReference]) }}</p>
                    @endif
                    <p>{{ __('We sent a confirmation to your email and will reply within one business day.') }}</p>
                </x-ui.alert>
            @else
                @if ($errors->any())
                    <x-ui.alert tone="danger" :title="__('Please fix the highlighted fields')" class="mb-6">
                        {{ $errors->first('form') ?: __('Some fields need attention.') }}
                    </x-ui.alert>
                @endif

                <form method="POST" action="{{ route('quote.store') }}" enctype="multipart/form-data" novalidate
                      class="flex flex-col gap-6" data-stepper data-initial-step="{{ $initialStep }}">
                    @csrf
                    <input type="hidden" name="{{ QuoteRequest::TIMESTAMP }}" value="{{ $formToken }}">
                    <input type="hidden" name="reference" value="{{ old('reference', $reference) }}">
                    @foreach ($tracking as $field => $value)
                        <input type="hidden" name="{{ $field }}" value="{{ old($field, $value) }}">
                    @endforeach
                    {{-- Honeypot: hidden from people and assistive technology; bots tend to fill it. --}}
                    <div class="hidden" aria-hidden="true">
                        <label for="quote-website">{{ __('Leave this field empty') }}</label>
                        <input type="text" id="quote-website" name="{{ QuoteRequest::HONEYPOT }}" tabindex="-1" autocomplete="off">
                    </div>

                    {{-- Progress (shown by the stepper script only). --}}
                    <ol class="hidden flex-wrap gap-2" data-stepper-progress aria-label="{{ __('Progress') }}">
                        @foreach ($steps as $number => $label)
                            <li class="group/step flex items-center gap-2 rounded-full border border-cine-hairline-strong bg-cine-surface/70 py-1 ps-1 pe-3 type-label-md text-cine-text-muted backdrop-blur-[12px] data-[state=current]:border-cine-indigo-300/60 data-[state=current]:bg-cine-indigo/20 data-[state=current]:text-fg data-[state=done]:text-fg"
                                data-stepper-indicator="{{ $number }}">
                                <span class="flex size-6 items-center justify-center rounded-full bg-white/8 type-label-sm text-cine-text-soft group-data-[state=current]/step:bg-brand group-data-[state=current]/step:text-fg-on-brand group-data-[state=done]/step:bg-accent group-data-[state=done]/step:text-ink-900">{{ $number }}</span>
                                <span class="max-sm:sr-only">{{ $label }}</span>
                            </li>
                        @endforeach
                    </ol>
                    <p class="sr-only" aria-live="polite" data-stepper-status></p>

                    {{-- Step 1: the project. Only the services and a short description are required. --}}
                    <fieldset class="{{ $stepCard }}" data-step="1">
                        <legend class="contents">
                            <span class="{{ $stepTitle }}">
                                <span class="{{ $stepNumber }}" aria-hidden="true">1</span>
                                {{ $steps[1] }}
                            </span>
                        </legend>

                        @if ($services->isNotEmpty())
                            <fieldset class="flex flex-col gap-2" data-required-group data-required-message="{{ __('Choose at least one option.') }}">
                                <legend class="mb-2 {{ $fieldLabel }}">{{ __('What do you need?') }} *</legend>
                                <div class="grid grid-cols-1 gap-2 sm:grid-cols-2">
                                    @foreach ($services as $service)
                                        <label class="{{ $checkboxCard }}">
                                            <input type="checkbox" name="services[]" value="{{ $service->id }}" @checked(in_array($service->id, $oldServices, true))>
                                            <span dir="auto">{{ $service->translation()?->title }}</span>
                                        </label>
                                    @endforeach
                                </div>
                                @error('services')<p class="text-sm text-fg-danger">{{ $message }}</p>@enderror
                                @error('services.*')<p class="text-sm text-fg-danger">{{ $message }}</p>@enderror
                            </fieldset>
                        @endif

                        <div class="flex flex-col gap-1.5">
                            <label for="description" class="{{ $fieldLabel }}">{{ __('Tell us about your idea') }} *</label>
                            <textarea id="description" name="description" rows="4" maxlength="2000" required minlength="20"
                                      aria-describedby="description-help" @error('description') aria-invalid="true" @enderror
                                      data-char-count="2000" placeholder="{{ __('e.g. An online store for our clothing brand with card and cash-on-delivery payments, in Arabic and English.') }}" class="{{ $textareaClass('description') }}">{{ old('description', $reference !== '' ? $reference.":\n\n" : '') }}</textarea>
                            <div class="flex items-start justify-between gap-4">
                                @error('description')
                                    <p id="description-help" class="text-sm text-fg-danger">{{ $message }}</p>
                                @else
                                    <p id="description-help" class="type-body-xs text-fg-secondary">{{ __('A few sentences are enough. Please don’t share passwords or payment details.') }}</p>
                                @enderror
                                <span class="shrink-0 type-body-xs text-fg-tertiary tabular-nums" dir="ltr" data-char-count-output data-char-count-quiet aria-hidden="true"></span>
                            </div>
                        </div>

                        @foreach ([
                            'budget_range' => [__('Estimated budget'), \App\Enums\BudgetRange::options()],
                            'timeline' => [__('When do you need it?'), \App\Enums\ProjectTimeline::options()],
                        ] as $field => [$legend, $options])
                            <fieldset class="flex flex-col gap-2">
                                <legend class="mb-2 {{ $fieldLabel }}">{{ $legend }} <span class="text-fg-tertiary">({{ __('Optional') }})</span></legend>
                                <div class="flex flex-wrap gap-2">
                                    @foreach ($options as $value => $label)
                                        <label class="{{ $checkboxCard }}">
                                            <input type="radio" name="{{ $field }}" value="{{ $value }}" @checked(old($field) === $value)>
                                            {{ $label }}
                                        </label>
                                    @endforeach
                                </div>
                                @error($field)<p class="text-sm text-fg-danger">{{ $message }}</p>@enderror
                            </fieldset>
                        @endforeach
                        @if ($pricingUrl)
                            <p class="type-body-sm text-fg-secondary">{{ __('Not sure about the budget?') }} <a href="{{ $pricingUrl }}" class="type-label-sm text-fg-brand hover:underline">{{ __('See our typical prices') }}</a></p>
                        @endif

                        @php($moreOpen = $errors->hasAny(['platforms', 'features', 'goals', 'existing_url', 'deadline', 'attachments', 'attachments.*', 'technologies.*']) || old('features') || old('goals') || $oldPlatforms || $oldTechnologies)
                        <details class="group rounded-cine-control border border-cine-hairline-strong bg-cine-surface/60 open:border-cine-indigo-300/50" @if ($moreOpen) open @endif>
                            <summary class="flex min-h-12 cursor-pointer list-none items-center gap-3 rounded-cine-control px-4 py-3 type-label-md text-fg [&::-webkit-details-marker]:hidden">
                                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" aria-hidden="true" class="shrink-0 text-icon-brand"><path d="M12 5v14M5 12h14"/></svg>
                                <span class="flex-1">{{ __('Add more details') }} <span class="type-body-sm text-fg-tertiary">({{ __('optional: platforms, features, files…') }})</span></span>
                                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" class="shrink-0 text-icon-secondary transition-transform group-open:rotate-180"><path d="m6 9 6 6 6-6"/></svg>
                            </summary>
                            <div class="flex flex-col gap-5 px-4 pt-1 pb-5">
                                <fieldset class="flex flex-col gap-2">
                                    <legend class="mb-2 {{ $fieldLabel }}">{{ __('Required platforms') }}</legend>
                                    <div class="flex flex-wrap gap-x-6 gap-y-2">
                                        @foreach (\App\Enums\ProjectPlatform::options() as $value => $label)
                                            <label class="{{ $checkboxInline }}">
                                                <input type="checkbox" name="platforms[]" value="{{ $value }}" @checked(in_array($value, $oldPlatforms, true))>
                                                {{ $label }}
                                            </label>
                                        @endforeach
                                    </div>
                                    @error('platforms')<p class="text-sm text-fg-danger">{{ $message }}</p>@enderror
                                </fieldset>

                                @foreach ([
                                    'features' => [__('Main features'), __('e.g. booking, payments, admin dashboard, reports…')],
                                    'goals' => [__('Business goals'), __('What should this project achieve? e.g. fewer phone bookings, new revenue…')],
                                ] as $field => [$label, $placeholder])
                                    <div class="flex flex-col gap-1.5">
                                        <label for="{{ $field }}" class="{{ $fieldLabel }}">{{ $label }}</label>
                                        <textarea id="{{ $field }}" name="{{ $field }}" rows="3" maxlength="2000" @error($field) aria-invalid="true" aria-describedby="{{ $field }}-error" @enderror
                                                  placeholder="{{ $placeholder }}" class="{{ $textareaClass($field) }}">{{ old($field) }}</textarea>
                                        @error($field)<p id="{{ $field }}-error" class="text-sm text-fg-danger">{{ $message }}</p>@enderror
                                    </div>
                                @endforeach

                                @if ($technologies->isNotEmpty())
                                    <fieldset class="flex flex-col gap-2">
                                        <legend class="mb-2 {{ $fieldLabel }}">{{ __('Preferred technologies') }}</legend>
                                        <div class="flex flex-wrap gap-2">
                                            @foreach ($technologies as $technology)
                                                <label class="{{ $checkboxCard }}">
                                                    <input type="checkbox" name="technologies[]" value="{{ $technology->id }}" @checked(in_array($technology->id, $oldTechnologies, true))>
                                                    <span dir="auto">{{ $technology->translation()?->name }}</span>
                                                </label>
                                            @endforeach
                                        </div>
                                        @error('technologies.*')<p class="text-sm text-fg-danger">{{ $message }}</p>@enderror
                                    </fieldset>
                                @endif

                                <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
                                    <x-ui.input name="existing_url" size="lg" icon="globe" type="url" autocomplete="url" :label="__('Existing website')" maxlength="500" dir="ltr" placeholder="https://" />
                                    <x-ui.input name="deadline" size="lg" icon="calendar" type="date" :label="__('Expected deadline')" :min="now()->addDay()->toDateString()" />
                                </div>

                                <div class="flex flex-col gap-1.5">
                                    <span class="{{ $fieldLabel }}" id="attachments-label">{{ __('Attachments') }}</span>
                                    <div class="relative flex flex-col items-center gap-2 px-4 py-6 text-center transition-colors" data-dropzone>
                                        <span class="flex size-11 items-center justify-center rounded-cine-control tile-v2 text-icon-brand" aria-hidden="true">
                                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M12 15V4m-4 4 4-4 4 4"/><path d="M4 15v3a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-3"/></svg>
                                        </span>
                                        <p class="type-body-sm text-fg-secondary" aria-hidden="true"><span class="type-label-md text-fg-brand">{{ __('Click to upload') }}</span> {{ __('or drag and drop') }}</p>
                                        <input type="file" id="attachments" name="attachments[]" multiple accept="{{ $acceptedExtensions }}" aria-labelledby="attachments-label" aria-describedby="attachments-help"
                                               data-max-files="{{ $attachmentRules['max_files'] }}" data-max-files-message="{{ __('You can attach up to :count files.', ['count' => $attachmentRules['max_files']]) }}" data-file-list="attachments-list"
                                               class="absolute inset-0 size-full cursor-pointer opacity-0">
                                        @if ($errors->has('attachments') || $errors->has('attachments.*'))
                                            <p id="attachments-help" class="type-body-xs text-fg-danger">{{ $errors->first('attachments') ?: collect($errors->get('attachments.*'))->flatten()->first() }}</p>
                                        @else
                                            <p id="attachments-help" class="type-body-xs text-fg-tertiary">{{ __('PDF, Word, Excel, PowerPoint, PNG, JPG or ZIP — up to :size MB each, max :count files.', ['size' => $maxMb, 'count' => $attachmentRules['max_files']]) }}</p>
                                        @endif
                                        <ul id="attachments-list" hidden class="relative z-10 flex flex-wrap justify-center gap-2 type-label-sm text-fg [&>li]:rounded-full [&>li]:border [&>li]:border-cine-hairline-strong [&>li]:bg-cine-surface-2 [&>li]:px-3 [&>li]:py-1" aria-live="polite"></ul>
                                    </div>
                                </div>
                            </div>
                        </details>
                    </fieldset>

                    {{-- Step 2: how to reach you. --}}
                    <fieldset class="{{ $stepCard }}" data-step="2">
                        <legend class="contents">
                            <span class="{{ $stepTitle }}">
                                <span class="{{ $stepNumber }}" aria-hidden="true">2</span>
                                {{ $steps[2] }}
                            </span>
                        </legend>
                        <input type="hidden" name="preferred_locale" value="{{ old('preferred_locale', app()->getLocale()) }}">
                        <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
                            <x-ui.input name="name" size="lg" icon="user" :label="__('Full name').' *'" required maxlength="120" autocomplete="name" :placeholder="__('Your name')" />
                            <x-ui.input name="email" size="lg" icon="mail" type="email" :label="__('Email').' *'" required maxlength="255" autocomplete="email" dir="ltr" placeholder="you@company.com" />
                            <x-ui.input name="phone" size="lg" icon="phone" type="tel" :label="__('WhatsApp or phone')" maxlength="30" autocomplete="tel" dir="ltr" placeholder="+20 …" pattern="\+?[0-9 ()\-]{6,30}" :helper="__('Optional, but the fastest way to reach you')" />
                            <x-ui.input name="company" size="lg" :label="__('Company name')" maxlength="160" autocomplete="organization" :placeholder="__('Optional')" />
                        </div>

                        <fieldset class="flex flex-col gap-2">
                            <legend class="mb-2 {{ $fieldLabel }}">{{ __('How should we reply?') }}</legend>
                            <div class="flex flex-wrap gap-2">
                                @foreach (\App\Enums\ContactMethod::options() as $value => $label)
                                    <label class="{{ $checkboxCard }}">
                                        <input type="radio" name="preferred_contact" value="{{ $value }}" required @checked(old('preferred_contact', 'email') === $value)>
                                        {{ $label }}
                                    </label>
                                @endforeach
                            </div>
                            @error('preferred_contact')<p class="text-sm text-fg-danger">{{ $message }}</p>@enderror
                        </fieldset>

                        <div class="flex flex-col gap-1.5">
                            <label class="flex items-start gap-3 type-body-md text-fg">
                                <input type="checkbox" name="consent" value="1" required @checked(old('consent')) @error('consent') aria-invalid="true" aria-describedby="consent-error" @enderror class="mt-0.5">
                                <span>
                                    @if ($privacyUrl)
                                        {{ __('I agree to the') }} <a href="{{ $privacyUrl }}" target="_blank" class="text-fg-brand underline">{{ __('Privacy Policy') }}</a> {{ __('and consent to CodeFanz storing my request.') }}
                                    @else
                                        {{ __('I agree to the Privacy Policy and consent to CodeFanz storing my request.') }}
                                    @endif
                                </span>
                            </label>
                            @error('consent')
                                <p id="consent-error" class="text-sm text-fg-danger">{{ $message }}</p>
                            @enderror
                        </div>
                    </fieldset>

                    <div class="flex flex-wrap items-center gap-3 sm:gap-4">
                        <x-ui.button type="button" variant="secondary" size="lg" hidden data-stepper-back>
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" class="shrink-0 rtl:-scale-x-100"><path d="M19 12H5m6 6-6-6 6-6"/></svg>
                            {{ __('Back') }}
                        </x-ui.button>
                        <x-ui.button type="button" size="lg" hidden data-stepper-next arrow>{{ __('Continue') }}</x-ui.button>
                        <x-ui.button size="lg" data-stepper-submit arrow>{{ __('Submit request') }}</x-ui.button>
                        <p class="type-body-xs text-fg-tertiary">{{ __('You’ll get a reference number by email. Protected by rate limiting and spam checks — no CAPTCHA puzzles.') }}</p>
                    </div>
                </form>
            @endif
        </div>

        <aside aria-labelledby="quote-next-title" class="relative isolate h-fit overflow-hidden rounded-cine-card glass-cine p-6 text-fg shadow-cine-card lg:sticky lg:top-24">
            <div class="pointer-events-none absolute -end-24 -top-24 -z-10 size-64 rounded-full bg-[radial-gradient(closest-side,rgb(26_213_200/0.16),transparent)]" aria-hidden="true"></div>
            <h2 id="quote-next-title" class="type-h5 text-fg">{{ __('What happens next') }}</h2>
            <ol class="mt-5 flex flex-col gap-4 type-body-sm text-fg">
                @foreach ([
                    __('We review your request within one business day'),
                    __('A short discovery call to clarify scope'),
                    __('You receive a preliminary estimate & milestones'),
                    __('Kick-off once you approve the proposal'),
                ] as $index => $stepText)
                    <li class="flex items-start gap-3">
                        <span class="flex size-6 shrink-0 items-center justify-center rounded-full border border-cine-teal/50 type-label-sm text-cine-teal" aria-hidden="true" dir="ltr">{{ str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT) }}</span>
                        <span>{{ $stepText }}</span>
                    </li>
                @endforeach
            </ol>
            <p class="mt-5 type-body-xs text-fg-secondary">{{ __('All estimates are preliminary until the scope is confirmed in writing.') }}</p>
        </aside>
    </x-site.section>
</x-layouts.public>
