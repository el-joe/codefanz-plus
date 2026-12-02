{{-- Admin overview (Figma "Admin — Dashboard v2"). Every widget is gated in Admin\DashboardController; the view renders what it receives. --}}
@php
    $user = auth()->user();
    $hour = now()->hour;
    $greeting = match (true) {
        $hour < 12 => __('Good morning, :name', ['name' => $user->name]),
        $hour < 18 => __('Good afternoon, :name', ['name' => $user->name]),
        default => __('Good evening, :name', ['name' => $user->name]),
    };
    $tones = [
        'brand' => 'bg-brand-subtle text-fg-brand',
        'warning' => 'bg-warning-subtle text-fg-warning',
        'danger' => 'bg-danger-subtle text-fg-danger',
        'info' => 'bg-info-subtle text-fg-info',
        'accent' => 'bg-accent-subtle text-fg-accent',
        'success' => 'bg-success-subtle text-fg-success',
    ];
    $locale = app()->getLocale();
    $banner = (\App\Models\Language::active()[$locale]['direction'] ?? 'ltr') === 'rtl' ? 'welcome-banner-rtl' : 'welcome-banner';
    $canReview = $user->can('viewAny', \App\Models\ChangeRequest::class);
    $canAudit = $user->can(\App\Enums\Permission::AuditView->value);
@endphp

<x-layouts.admin :title="__('Overview')">
    {{-- Welcome banner: decorative ComfyUI art (calm side at the reading start; a mirrored file for RTL) under a scrim that keeps the copy AA. --}}
    <section aria-labelledby="welcome-title" data-welcome-banner class="relative isolate overflow-hidden rounded-2xl bg-ink-950 text-ink-0 ring-1 ring-ink-0/8 ring-inset">
        <picture class="absolute inset-0 -z-10" aria-hidden="true">
            <source type="image/avif" srcset="{{ asset('images/admin/dashboard/'.$banner.'-960.avif') }} 960w, {{ asset('images/admin/dashboard/'.$banner.'-1600.avif') }} 1600w" sizes="(min-width: 1024px) 75vw, 100vw">
            <img src="{{ asset('images/admin/dashboard/'.$banner.'-960.webp') }}" srcset="{{ asset('images/admin/dashboard/'.$banner.'-960.webp') }} 960w, {{ asset('images/admin/dashboard/'.$banner.'-1600.webp') }} 1600w" sizes="(min-width: 1024px) 75vw, 100vw"
                 alt="" width="1600" height="450" fetchpriority="high" decoding="async" class="size-full object-cover">
        </picture>
        <div class="absolute inset-0 -z-10 bg-linear-to-r from-ink-950/95 via-ink-950/70 to-ink-950/10 rtl:bg-linear-to-l" aria-hidden="true"></div>
        <div class="flex flex-col gap-2 px-5 py-6 sm:px-8 sm:py-8 lg:max-w-2xl">
            <p class="text-xs font-semibold tracking-wide text-ink-0/80 uppercase">{{ now()->locale($locale)->translatedFormat('l, j F') }}</p>
            <h2 id="welcome-title" class="text-2xl font-bold sm:text-3xl">{{ $greeting }}</h2>
            <p class="max-w-xl text-sm text-ink-0/85">
                @if ($canReview)
                    {{ trans_choice(':count change request is waiting for review.|:count change requests are waiting for review.', $pendingCount) }}
                @endif
                {{ __('Here is today at a glance.') }}
            </p>
            @if ($canReview || $quickActions !== [])
                <div class="mt-3 flex flex-wrap gap-3">
                    @if ($canReview)
                        <x-ui.button :href="route('admin.approvals.index')" :arrow="true">{{ __('Review approvals') }}</x-ui.button>
                    @endif
                    @if ($quickActions !== [])
                        <a href="{{ route($quickActions[0]['route']) }}" class="inline-flex items-center gap-2 rounded-md border border-ink-0/30 bg-ink-0/10 px-4 py-2.5 type-label-md text-ink-0 hover:bg-ink-0/20 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ink-0">
                            <x-ui.icon name="plus" :size="18" />{{ $quickActions[0]['label'] }}
                        </a>
                    @endif
                </div>
            @endif
        </div>
    </section>

    @if ($activeKillSwitches->isNotEmpty())
        <x-ui.alert tone="danger" :title="__('Emergency controls are active')">
            {{ $activeKillSwitches->map(fn ($key) => __(\Illuminate\Support\Str::headline($key->value)))->implode(' · ') }}
        </x-ui.alert>
    @endif

    @if ($kpis !== [])
        <section aria-labelledby="kpi-title">
            <h2 id="kpi-title" class="sr-only">{{ __('Key figures') }}</h2>
            <ul class="grid grid-cols-2 gap-3 sm:gap-4 xl:grid-cols-4" role="list">
                @foreach ($kpis as $kpi)
                    <li data-kpi="{{ $kpi['key'] }}">
                        <a href="{{ route($kpi['route']) }}" class="group flex h-full flex-col gap-1 rounded-2xl border border-line bg-surface p-4 transition-colors hover:border-line-brand focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-line-focus motion-reduce:transition-none sm:p-5">
                            <span class="mb-2 flex items-center justify-between">
                                <span class="flex size-10 items-center justify-center rounded-xl {{ $tones[$kpi['tone']] }}" aria-hidden="true"><x-ui.icon :name="$kpi['icon']" :size="20" /></span>
                                <x-ui.icon name="arrow-right" :size="16" class="text-icon-secondary rtl:-scale-x-100" />
                            </span>
                            <span class="text-2xl font-bold text-fg tabular-nums sm:text-3xl">{{ \Illuminate\Support\Number::format($kpi['value']) }}</span>
                            <span class="text-sm font-semibold text-fg">{{ $kpi['label'] }}</span>
                            <span class="text-xs text-fg-tertiary">{{ $kpi['hint'] }}</span>
                        </a>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    @if ($leadChart || $quickActions !== [])
        <div class="grid grid-cols-1 gap-6 xl:grid-cols-3">
            @if ($leadChart)
                <x-ui.card :title="__('New leads')" class="{{ $quickActions === [] ? 'xl:col-span-3' : 'xl:col-span-2' }}" data-lead-chart>
                    <x-slot:action><a href="{{ route('admin.leads.index') }}" class="text-sm font-semibold text-fg-brand hover:underline">{{ __('All leads') }}</a></x-slot:action>
                    <p class="mb-4 flex items-baseline gap-2"><span class="text-2xl font-bold text-fg tabular-nums">{{ $leadChart['total'] }}</span><span class="text-sm text-fg-tertiary">{{ __('Last 14 days') }}</span></p>
                    @if ($leadChart['total'] > 0)
                        {{-- Time runs left to right in both directions (docs/DESIGN_SYSTEM.md); the visually hidden table carries the numbers. --}}
                        <div dir="ltr" class="flex h-36 items-end gap-1.5 sm:gap-2.5" aria-hidden="true">
                            @foreach ($leadChart['days'] as $day)
                                <span class="flex h-full flex-1 flex-col justify-end" title="{{ $day['date']->locale($locale)->translatedFormat('j M') }}: {{ $day['count'] }}">
                                    <span class="block min-h-1 rounded-t-md {{ $loop->last ? 'bg-brand' : 'bg-brand-300/45' }}" style="height: {{ round($day['count'] / $leadChart['max'] * 100) }}%"></span>
                                </span>
                            @endforeach
                        </div>
                        <div dir="ltr" class="mt-2 flex justify-between text-xs text-fg-tertiary" aria-hidden="true">
                            <span>{{ $leadChart['days'][0]['date']->locale($locale)->translatedFormat('j M') }}</span>
                            <span>{{ __('Today') }}</span>
                        </div>
                        <table class="sr-only">
                            <caption>{{ __('New leads per day, last 14 days') }}</caption>
                            <tbody>
                                @foreach ($leadChart['days'] as $day)
                                    <tr><th scope="row">{{ $day['date']->locale($locale)->translatedFormat('j F') }}</th><td>{{ $day['count'] }}</td></tr>
                                @endforeach
                            </tbody>
                        </table>
                    @else
                        <x-ui.empty-state image="chart" :title="__('No new leads in the last 14 days')" :description="__('Enquiries from the website, the assistant and manual entries are charted here.')" class="py-6" />
                    @endif
                </x-ui.card>
            @endif

            @if ($quickActions !== [])
                <x-ui.card :title="__('Quick actions')" class="{{ $leadChart ? '' : 'xl:col-span-3' }}">
                    <ul class="flex flex-col gap-1" role="list">
                        @foreach ($quickActions as $action)
                            <li>
                                <a href="{{ route($action['route']) }}" class="flex items-center gap-3 rounded-lg px-2 py-2 text-sm font-semibold text-fg hover:bg-subtle focus-visible:outline-2 focus-visible:outline-line-focus">
                                    <span class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-brand-subtle text-fg-brand" aria-hidden="true"><x-ui.icon :name="$action['icon']" :size="18" /></span>
                                    <span class="flex-1">{{ $action['label'] }}</span>
                                    <x-ui.icon name="chevron-right" :size="16" class="text-icon-secondary rtl:-scale-x-100" />
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </x-ui.card>
            @endif
        </div>
    @endif

    @if ($canReview || $canAudit)
        <div class="grid grid-cols-1 gap-6 xl:grid-cols-2">
            @if ($canReview)
                <x-ui.card :title="__('Approval queue')">
                    <x-slot:action><a href="{{ route('admin.approvals.index') }}" class="text-sm font-semibold text-fg-brand hover:underline">{{ __('Review queue') }}</a></x-slot:action>
                    @forelse ($pendingApprovals as $changeRequest)
                        <a href="{{ route('admin.approvals.show', $changeRequest) }}" class="flex items-center gap-3 border-b border-line-subtle py-3 last:border-0">
                            <span class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-warning-subtle text-fg-warning" aria-hidden="true"><x-ui.icon name="clipboard-check" :size="18" /></span>
                            <span class="min-w-0 flex-1">
                                <span class="block truncate text-sm font-semibold text-fg">{{ $changeRequest->summary }}</span>
                                <span class="block font-mono text-xs text-fg-tertiary">{{ $changeRequest->reference }} · {{ $changeRequest->actor_label }}</span>
                            </span>
                            <x-ui.badge :tone="$changeRequest->origin === \App\Enums\ChangeOrigin::Mcp ? 'info' : 'accent'" :dot="false">{{ strtoupper($changeRequest->origin->value) }}</x-ui.badge>
                        </a>
                    @empty
                        <x-ui.empty-state image="approvals" :title="__('Nothing to review')" :description="__('AI and MCP proposals will appear here before anything changes on the live site.')" class="py-8" />
                    @endforelse
                </x-ui.card>
            @endif

            @if ($canAudit)
                <x-ui.card :title="__('Recent activity')">
                    <x-slot:action><a href="{{ route('admin.audit-logs.index') }}" class="text-sm font-semibold text-fg-brand hover:underline">{{ __('Audit logs') }}</a></x-slot:action>
                    @forelse ($recentActivity as $log)
                        <div class="flex items-center gap-3 border-b border-line-subtle py-3 last:border-0">
                            <span class="size-2 shrink-0 rounded-full {{ $log->result === 'success' ? 'bg-brand' : 'bg-danger' }}" aria-hidden="true"></span>
                            <span class="min-w-0 flex-1">
                                <span class="block font-mono text-xs text-fg">{{ $log->operation }}</span>
                                <span class="block text-xs text-fg-tertiary">{{ $log->actor_label ?? __('System') }} · {{ $log->created_at->diffForHumans() }}</span>
                            </span>
                            <x-ui.badge :tone="$log->result === 'success' ? 'success' : 'danger'" :dot="false">{{ __(ucfirst($log->result)) }}</x-ui.badge>
                        </div>
                    @empty
                        <x-ui.empty-state image="activity" :title="__('No activity yet')" class="py-8" />
                    @endforelse
                </x-ui.card>
            @endif
        </div>
    @endif

    @if ($kpis === [] && $quickActions === [] && ! $canReview && ! $canAudit)
        <x-ui.card>
            <x-ui.empty-state image="inbox" :title="__('Your workspace is ready')" :description="__('Use the menu to open the sections your role can manage.')" />
        </x-ui.card>
    @endif
</x-layouts.admin>
