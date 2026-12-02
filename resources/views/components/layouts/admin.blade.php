@props(['title', 'crumb' => null])

@php
    $user = auth()->user();
    /*
     * Sidebar groups (Figma "Admin — Dashboard v2"). Items, permission checks, counts and routes are unchanged; the grouping
     * and icons are presentation only. A group without a visible item is not rendered; the group holding the current page
     * is expanded server-side.
     */
    $navGroups = [
        ['key' => 'main', 'label' => null, 'icon' => null, 'items' => [
            ['label' => __('Overview'), 'icon' => 'layout-dashboard', 'route' => 'admin.dashboard', 'can' => 'admin.access'],
            ['label' => __('Notes'), 'icon' => 'sticky-note', 'route' => 'admin.notes.index', 'can' => 'admin.access'],
            ['label' => __('Approvals'), 'icon' => 'clipboard-check', 'route' => 'admin.approvals.index', 'can' => 'viewAny', 'model' => \App\Models\ChangeRequest::class, 'count' => $pendingApprovalsCount ?? null],
        ]],
        ['key' => 'sales', 'label' => __('Sales & CRM'), 'icon' => 'handshake', 'items' => [
            ['label' => __('Leads'), 'icon' => 'target', 'route' => 'admin.leads.index', 'can' => 'viewAny', 'model' => \App\Models\Lead::class, 'also' => 'admin.leads.*'],
            ['label' => __('Customers'), 'icon' => 'building', 'route' => 'admin.customers.index', 'can' => 'viewAny', 'model' => \App\Models\Customer::class],
            ['label' => __('Projects'), 'icon' => 'folder-kanban', 'route' => 'admin.projects.index', 'can' => 'viewAny', 'model' => \App\Models\Project::class],
            ['label' => __('Payments'), 'icon' => 'credit-card', 'route' => 'admin.payments.index', 'can' => 'viewAny', 'model' => \App\Models\Payment::class, 'also' => ['admin.payment-links.*', 'admin.invoices.*']],
            ['label' => __('Support tickets'), 'icon' => 'life-buoy', 'route' => 'admin.tickets.index', 'can' => 'viewAny', 'model' => \App\Models\SupportTicket::class],
            ['label' => __('Contact inbox'), 'icon' => 'inbox', 'route' => 'admin.contact-messages.index', 'can' => 'leads.view'],
        ]],
        ['key' => 'website', 'label' => __('Website'), 'icon' => 'globe', 'items' => [
            ['label' => __('Pages'), 'icon' => 'file-text', 'route' => 'admin.pages.index', 'can' => 'viewAny', 'model' => \App\Models\Page::class],
            ['label' => __('Page sections'), 'icon' => 'panels-top-left', 'route' => 'admin.home-sections.index', 'can' => 'viewAny', 'model' => \App\Models\PageSection::class],
            ['label' => __('Navigation & menus'), 'icon' => 'menu', 'route' => 'admin.menus.index', 'can' => 'viewAny', 'model' => \App\Models\MenuItem::class],
            ['label' => __('Services'), 'icon' => 'layers', 'route' => 'admin.services.index', 'can' => 'viewAny', 'model' => \App\Models\Service::class],
            ['label' => __('Technologies'), 'icon' => 'code', 'route' => 'admin.technologies.index', 'can' => 'viewAny', 'model' => \App\Models\Technology::class, 'also' => 'admin.technology-categories.*'],
            ['label' => __('Industries'), 'icon' => 'factory', 'route' => 'admin.industries.index', 'can' => 'viewAny', 'model' => \App\Models\Industry::class],
            ['label' => __('Portfolio'), 'icon' => 'briefcase', 'route' => 'admin.portfolio.index', 'can' => 'viewAny', 'model' => \App\Models\PortfolioProject::class, 'also' => 'admin.portfolio-categories.*'],
            ['label' => __('Software products'), 'icon' => 'package', 'route' => 'admin.products.index', 'can' => 'viewAny', 'model' => \App\Models\Product::class],
        ]],
        ['key' => 'content', 'label' => __('Content & media'), 'icon' => 'pen-square', 'items' => [
            ['label' => __('Blog'), 'icon' => 'newspaper', 'route' => 'admin.posts.index', 'can' => 'viewAny', 'model' => \App\Models\Post::class, 'also' => ['admin.post-categories.*', 'admin.tags.*']],
            ['label' => __('Testimonials'), 'icon' => 'quote', 'route' => 'admin.testimonials.index', 'can' => 'viewAny', 'model' => \App\Models\Testimonial::class],
            ['label' => __('FAQ'), 'icon' => 'help-circle', 'route' => 'admin.faqs.index', 'can' => 'viewAny', 'model' => \App\Models\Faq::class, 'also' => 'admin.faq-categories.*'],
            ['label' => __('Statistics'), 'icon' => 'bar-chart', 'route' => 'admin.statistics.index', 'can' => 'viewAny', 'model' => \App\Models\Statistic::class],
            ['label' => __('Careers'), 'icon' => 'user-search', 'route' => 'admin.careers.index', 'can' => 'viewAny', 'model' => \App\Models\Career::class],
            ['label' => __('Media'), 'icon' => 'image', 'route' => 'admin.media.index', 'can' => 'media.manage'],
        ]],
        ['key' => 'growth', 'label' => __('Growth'), 'icon' => 'trending-up', 'items' => [
            ['label' => __('SEO'), 'icon' => 'search', 'route' => 'admin.seo.audit', 'can' => 'seo.manage', 'also' => ['admin.seo.*', 'admin.redirects.*']],
            ['label' => __('Analytics'), 'icon' => 'line-chart', 'route' => 'admin.analytics.index', 'can' => 'seo.manage'],
            ['label' => __('Social'), 'icon' => 'share-2', 'route' => 'admin.social.posts.index', 'can' => 'social.manage', 'also' => 'admin.social.*'],
            ['label' => __('Mostaql watch'), 'icon' => 'radar', 'route' => 'admin.project-watch.index', 'can' => 'project_watch.view', 'also' => 'admin.project-watch.*'],
        ]],
        ['key' => 'automation', 'label' => __('AI & automation'), 'icon' => 'bot', 'items' => [
            ['label' => __('AI Studio'), 'icon' => 'sparkles', 'route' => 'admin.ai-studio.index', 'can' => 'ai.use', 'also' => ['admin.ai-studio.*', 'admin.prompts.*', 'admin.brand-voice.*']],
            ['label' => __('AI governance'), 'icon' => 'shield-check', 'route' => 'admin.ai-governance', 'can' => 'automation.manage'],
            ['label' => __('AI providers & models'), 'icon' => 'server', 'route' => 'admin.ai-providers.index', 'can' => 'settings.manage'],
            ['label' => __('MCP'), 'icon' => 'plug', 'route' => 'admin.mcp.index', 'can' => 'mcp.manage', 'also' => 'admin.mcp.*'],
            ['label' => __('n8n integrations'), 'icon' => 'workflow', 'route' => 'admin.automation.index', 'can' => 'automation.manage', 'also' => 'admin.automation.*'],
            ['label' => __('Emergency controls'), 'icon' => 'siren', 'route' => 'admin.emergency.index', 'can' => 'automation.manage'],
            ['label' => __('AI usage'), 'icon' => 'gauge', 'route' => 'admin.ai-usage', 'can' => 'settings.manage'],
        ]],
        ['key' => 'system', 'label' => __('System'), 'icon' => 'settings', 'items' => [
            ['label' => __('Users & roles'), 'icon' => 'users', 'route' => 'admin.users.index', 'can' => 'viewAny', 'model' => \App\Models\User::class, 'also' => 'admin.roles.*'],
            ['label' => __('Settings'), 'icon' => 'settings', 'route' => 'admin.settings.index', 'can' => 'settings.manage', 'also' => 'admin.settings.*'],
            ['label' => __('Audit logs'), 'icon' => 'scroll-text', 'route' => 'admin.audit-logs.index', 'can' => 'audit.view'],
        ]],
    ];

    $navGroups = collect($navGroups)
        ->map(function (array $group) use ($user): array {
            $group['items'] = collect($group['items'])
                ->filter(fn (array $item): bool => isset($item['model']) ? $user->can($item['can'], $item['model']) : $user->can($item['can']))
                ->map(fn (array $item): array => $item + ['active' => request()->routeIs($item['route'].'*') || request()->routeIs(str_replace('.index', '.*', $item['route'])) || (isset($item['also']) && request()->routeIs($item['also']))])
                ->values()
                ->all();
            $group['open'] = collect($group['items'])->contains('active', true);

            return $group;
        })
        ->filter(fn (array $group): bool => $group['items'] !== [])
        ->values();

    $unreadNotificationCount = $user->unreadNotifications()->count();
    $recentNotifications = $user->notifications()->limit(8)->get();
    $roleNames = $user->getRoleNames()->map(fn ($role) => __(\Illuminate\Support\Str::headline($role)))->implode(', ');
    $iconButton = 'relative inline-flex size-10 shrink-0 items-center justify-center rounded-lg border border-line text-icon-primary hover:bg-subtle focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-line-focus';
@endphp

<x-layouts.base :themeable="true" :title="$title" entry="resources/js/admin.js">
    <div data-admin-shell class="flex min-h-screen">
        {{-- Sidebar: sticky column from lg (collapsible to an icon rail), off-canvas drawer below lg. Always drawn with the dark token set. --}}
        <aside id="admin-sidebar" aria-label="{{ __('Sidebar') }}" data-admin-sidebar
               class="dark fixed inset-y-0 start-0 z-50 flex w-72 max-w-[85vw] -translate-x-full flex-col border-e border-line bg-surface text-fg transition-transform duration-200 ease-out motion-reduce:transition-none rtl:translate-x-full in-data-[drawer=open]:translate-x-0 rtl:in-data-[drawer=open]:translate-x-0 lg:static lg:z-30 lg:w-68 lg:max-w-none lg:translate-x-0 lg:transition-none rtl:lg:translate-x-0 lg:in-data-[collapsed=true]:w-19">
            <div class="flex h-full flex-col lg:sticky lg:top-0 lg:h-screen">
                <div class="flex items-center justify-between gap-2 px-5 pt-5 pb-4 lg:in-data-[collapsed=true]:justify-center lg:in-data-[collapsed=true]:px-0">
                    <a href="{{ route('admin.dashboard') }}" class="rounded-md focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-line-focus">
                        <span class="block lg:in-data-[collapsed=true]:hidden"><x-ui.logo /></span>
                        <span class="hidden lg:in-data-[collapsed=true]:block"><x-ui.logo :mark="true" /></span>
                    </a>
                    <button type="button" data-sidebar-close class="inline-flex size-9 items-center justify-center rounded-lg text-icon-secondary hover:bg-subtle hover:text-fg focus-visible:outline-2 focus-visible:outline-line-focus lg:hidden" aria-label="{{ __('Close menu') }}">
                        <x-ui.icon name="x" :size="20" />
                    </button>
                </div>

                <nav aria-label="{{ __('Admin navigation') }}" class="flex-1 overflow-y-auto overscroll-contain px-3 pb-4 lg:in-data-[collapsed=true]:overflow-visible lg:in-data-[collapsed=true]:px-4">
                    @foreach ($navGroups as $group)
                        @if ($group['label'] === null)
                            <ul class="flex flex-col gap-0.5" role="list">
                                @foreach ($group['items'] as $item)
                                    <li>@include('admin._nav-link', ['item' => $item, 'child' => false])</li>
                                @endforeach
                            </ul>
                            <div class="my-3 h-px bg-line-subtle" role="presentation"></div>
                        @else
                            <div data-nav-group="{{ $group['key'] }}" data-open="{{ $group['open'] ? 'true' : 'false' }}" @if ($group['open']) data-active-group @endif class="group/navgroup relative mb-0.5">
                                <button type="button" data-nav-group-toggle aria-expanded="{{ $group['open'] ? 'true' : 'false' }}" aria-controls="nav-group-{{ $group['key'] }}"
                                        class="flex w-full items-center gap-3 rounded-lg px-3 py-2 text-start text-sm font-semibold text-fg-secondary hover:bg-subtle hover:text-fg focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-line-focus group-data-[open=true]/navgroup:text-fg {{ $group['open'] ? 'lg:in-data-[collapsed=true]:bg-brand-subtle' : '' }} lg:in-data-[collapsed=true]:size-11 lg:in-data-[collapsed=true]:justify-center lg:in-data-[collapsed=true]:px-0">
                                    <x-ui.icon :name="$group['icon']" :size="20" class="shrink-0 {{ $group['open'] ? 'text-icon-brand' : 'text-icon-secondary' }}" />
                                    <span class="min-w-0 flex-1 truncate lg:in-data-[collapsed=true]:sr-only">{{ $group['label'] }}</span>
                                    <x-ui.icon name="chevron-right" :size="16" class="shrink-0 text-icon-secondary transition-transform duration-150 motion-reduce:transition-none rtl:-scale-x-100 group-data-[open=true]/navgroup:rotate-90 rtl:group-data-[open=true]/navgroup:-rotate-90 lg:in-data-[collapsed=true]:hidden" />
                                </button>
                                {{-- Expanded sidebar: an inline sub-list. Icon rail: the same list is a flyout (hover, keyboard focus or click). --}}
                                <div id="nav-group-{{ $group['key'] }}" data-nav-group-panel
                                     class="hidden group-data-[open=true]/navgroup:block lg:in-data-[collapsed=true]:absolute lg:in-data-[collapsed=true]:start-full lg:in-data-[collapsed=true]:top-0 lg:in-data-[collapsed=true]:z-50 lg:in-data-[collapsed=true]:ps-3 lg:in-data-[collapsed=true]:group-hover/navgroup:block lg:in-data-[collapsed=true]:group-focus-within/navgroup:block">
                                    <div class="lg:in-data-[collapsed=true]:w-60 lg:in-data-[collapsed=true]:rounded-xl lg:in-data-[collapsed=true]:border lg:in-data-[collapsed=true]:border-line lg:in-data-[collapsed=true]:bg-surface lg:in-data-[collapsed=true]:p-2 lg:in-data-[collapsed=true]:shadow-xl">
                                        <p class="hidden px-3 pt-1 pb-2 text-xs font-bold tracking-wide text-fg-tertiary uppercase lg:in-data-[collapsed=true]:block" aria-hidden="true">{{ $group['label'] }}</p>
                                        <ul class="mt-0.5 flex flex-col gap-0.5" role="list">
                                            @foreach ($group['items'] as $item)
                                                <li>@include('admin._nav-link', ['item' => $item, 'child' => true])</li>
                                            @endforeach
                                        </ul>
                                    </div>
                                </div>
                            </div>
                        @endif
                    @endforeach
                </nav>

                <div class="hidden border-t border-line-subtle p-3 lg:block lg:in-data-[collapsed=true]:px-4">
                    <button type="button" data-sidebar-collapse aria-pressed="false" aria-controls="admin-sidebar"
                            data-label-collapse="{{ __('Collapse sidebar') }}" data-label-expand="{{ __('Expand sidebar') }}"
                            class="flex w-full items-center gap-3 rounded-lg px-3 py-2 text-sm font-semibold text-fg-secondary hover:bg-subtle hover:text-fg focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-line-focus lg:in-data-[collapsed=true]:size-11 lg:in-data-[collapsed=true]:justify-center lg:in-data-[collapsed=true]:px-0">
                        <x-ui.icon name="panel-left" :size="20" class="shrink-0 text-icon-secondary rtl:-scale-x-100" />
                        <span data-sidebar-collapse-label class="lg:in-data-[collapsed=true]:sr-only">{{ __('Collapse sidebar') }}</span>
                    </button>
                </div>
            </div>
        </aside>
        <div data-sidebar-backdrop hidden class="fixed inset-0 z-40 bg-ink-950/55 lg:hidden"></div>
        <script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">
            (function () {
                // Before paint: the remembered icon-rail state and the groups the user opened (the active group always stays open).
                var shell = document.querySelector('[data-admin-shell]');
                if (!shell || !window.matchMedia('(min-width: 64rem)').matches) { return; }
                try {
                    var collapsed = localStorage.getItem('codefanz-admin-sidebar') === 'collapsed';
                    var stored = JSON.parse(localStorage.getItem('codefanz-admin-nav-groups') || '{}');
                    if (collapsed) { shell.dataset.collapsed = 'true'; }
                    shell.querySelectorAll('[data-nav-group]').forEach(function (group) {
                        var open = !collapsed && (group.hasAttribute('data-active-group') || stored[group.dataset.navGroup] === true);
                        group.dataset.open = open ? 'true' : 'false';
                        group.querySelector('[data-nav-group-toggle]').setAttribute('aria-expanded', open ? 'true' : 'false');
                    });
                } catch (e) {}
            })();
        </script>

        <div class="flex min-w-0 flex-1 flex-col">
            <header class="sticky top-0 z-20 flex items-center gap-2 border-b border-line bg-surface px-4 py-3 sm:gap-3 sm:px-5 lg:px-8">
                <button type="button" data-sidebar-open aria-controls="admin-sidebar" aria-expanded="false" class="{{ $iconButton }} lg:hidden" aria-label="{{ __('Open menu') }}">
                    <x-ui.icon name="menu" :size="20" />
                </button>
                <div class="min-w-0 flex-1">
                    <p class="flex items-center gap-1.5 truncate text-xs text-fg-tertiary max-sm:hidden">
                        <span>{{ __('Admin') }}</span>
                        @if ($crumb)
                            <x-ui.icon name="chevron-right" :size="12" class="shrink-0 rtl:-scale-x-100" />
                            <span class="truncate">{{ $crumb }}</span>
                        @endif
                    </p>
                    <h1 class="truncate text-lg font-semibold text-fg sm:text-xl">{{ $title }}</h1>
                </div>
                <x-language-switch globe class="max-sm:hidden" />
                <button type="button" data-theme-toggle aria-pressed="false" class="{{ $iconButton }}" aria-label="{{ __('Dark theme') }}">
                    <x-ui.icon name="moon" :size="20" class="dark:hidden" />
                    <x-ui.icon name="sun" :size="20" class="hidden dark:block" />
                </button>
                <div data-dropdown class="relative" data-notification-bell>
                    <button type="button" data-dropdown-trigger class="{{ $iconButton }}"
                            aria-label="{{ $unreadNotificationCount ? __('Notifications (:count unread)', ['count' => $unreadNotificationCount]) : __('Notifications') }}">
                        <x-ui.icon name="bell" :size="20" />
                        @if ($unreadNotificationCount)
                            <span class="absolute -end-1.5 -top-1.5 flex min-w-5 items-center justify-center rounded-full bg-danger px-1 text-[11px] font-semibold text-fg-on-brand ring-2 ring-surface" data-unread-count aria-hidden="true">{{ $unreadNotificationCount > 99 ? '99+' : $unreadNotificationCount }}</span>
                        @endif
                    </button>
                    <div data-dropdown-menu hidden class="absolute end-0 z-40 mt-2 w-80 max-w-[calc(100vw-2rem)] rounded-xl border border-line bg-surface-raised p-1.5 shadow-lg">
                        <div class="flex items-center justify-between gap-2 px-3 py-2">
                            <p class="text-sm font-semibold text-fg">{{ __('Notifications') }}</p>
                            @if ($unreadNotificationCount)
                                <form method="POST" action="{{ route('admin.notifications.read-all') }}">
                                    @csrf
                                    <button type="submit" class="text-xs font-semibold text-fg-brand hover:underline">{{ __('Mark all as read') }}</button>
                                </form>
                            @endif
                        </div>
                        @forelse ($recentNotifications as $notification)
                            <form method="POST" action="{{ route('admin.notifications.read', $notification->id) }}">
                                @csrf
                                <button type="submit" class="flex w-full items-start gap-2 rounded-md px-3 py-2 text-start text-sm hover:bg-subtle">
                                    <span class="mt-1.5 size-2 shrink-0 rounded-full {{ $notification->read_at ? 'bg-transparent' : 'bg-brand' }}" aria-hidden="true"></span>
                                    <span class="flex min-w-0 flex-col">
                                        <span class="text-fg {{ $notification->read_at ? '' : 'font-semibold' }}" dir="auto">@include('admin.notifications._text', ['notification' => $notification])</span>
                                        <span class="text-xs text-fg-tertiary">{{ $notification->created_at->diffForHumans() }}@unless ($notification->read_at) · <span class="sr-only">{{ __('Unread') }}</span>@endunless</span>
                                    </span>
                                </button>
                            </form>
                        @empty
                            <p class="px-3 py-4 text-sm text-fg-secondary">{{ __('You’re all caught up.') }}</p>
                        @endforelse
                        <a href="{{ route('admin.notifications.index') }}" class="block rounded-md px-3 py-2 text-center text-sm font-semibold text-fg-brand hover:bg-subtle">{{ __('View all notifications') }}</a>
                    </div>
                </div>
                <div data-dropdown class="relative">
                    <button type="button" data-dropdown-trigger class="flex items-center gap-2.5 rounded-full p-0.5 text-start hover:bg-subtle focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-line-focus md:pe-2.5" aria-label="{{ __('Account menu') }}">
                        <span class="flex size-9 shrink-0 items-center justify-center rounded-full bg-brand text-sm font-semibold text-fg-on-brand" aria-hidden="true">{{ $user->initials() }}</span>
                        <span class="hidden min-w-0 flex-col leading-tight md:flex" aria-hidden="true">
                            <span class="max-w-40 truncate text-sm font-semibold text-fg">{{ $user->name }}</span>
                            <span class="max-w-40 truncate text-xs text-fg-tertiary">{{ $roleNames }}</span>
                        </span>
                        <x-ui.icon name="chevron-down" :size="16" class="hidden text-icon-secondary md:block" />
                    </button>
                    <div data-dropdown-menu hidden class="absolute end-0 z-40 mt-2 w-60 rounded-xl border border-line bg-surface-raised p-1.5 shadow-lg">
                        <div class="border-b border-line-subtle px-3 pt-2 pb-3 md:hidden">
                            <p class="truncate text-sm font-semibold text-fg">{{ $user->name }}</p>
                            <p class="truncate text-xs text-fg-tertiary">{{ $roleNames }}</p>
                        </div>
                        <a href="{{ route('admin.profile') }}" class="flex items-center gap-2.5 rounded-md px-3 py-2 text-sm text-fg hover:bg-subtle"><x-ui.icon name="user-round" :size="18" class="text-icon-secondary" />{{ __('Profile') }}</a>
                        <a href="{{ route('admin.security') }}" class="flex items-center gap-2.5 rounded-md px-3 py-2 text-sm text-fg hover:bg-subtle"><x-ui.icon name="shield" :size="18" class="text-icon-secondary" />{{ __('Security') }}</a>
                        <x-language-switch globe class="border-t border-line-subtle pt-1 sm:hidden" />
                        <form method="POST" action="{{ route('logout') }}" class="border-t border-line-subtle pt-1">
                            @csrf
                            <button type="submit" class="flex w-full items-center gap-2.5 rounded-md px-3 py-2 text-start text-sm text-fg-danger hover:bg-subtle"><x-ui.icon name="log-out" :size="18" class="rtl:-scale-x-100" />{{ __('Sign out') }}</button>
                        </form>
                    </div>
                </div>
            </header>
            <main id="main" class="flex flex-col gap-6 px-4 py-6 sm:px-5 lg:px-8">
                {{ $slot }}
            </main>
        </div>
    </div>
</x-layouts.base>
