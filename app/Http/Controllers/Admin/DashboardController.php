<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ChangeRequestStatus;
use App\Enums\KillSwitchKey;
use App\Enums\Permission;
use App\Enums\PostStatus;
use App\Enums\ProjectStatus;
use App\Enums\SocialPostStatus;
use App\Enums\TicketStatus;
use App\Enums\WatchedProjectStatus;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\ChangeRequest;
use App\Models\ContactMessage;
use App\Models\Lead;
use App\Models\Post;
use App\Models\Project;
use App\Models\SocialPost;
use App\Models\SupportTicket;
use App\Models\User;
use App\Models\WatchedProject;
use App\Services\KillSwitches;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/**
 * Admin overview. Every widget is loaded only for staff allowed to open the screen it links to (the same policy or
 * permission as the sidebar item); everyone else does not get that card. Each KPI is one aggregate query.
 */
class DashboardController extends Controller
{
    private const CHART_DAYS = 14;

    public function __invoke(Request $request, KillSwitches $killSwitches): View
    {
        $user = $request->user();
        $canReview = $user->can('viewAny', ChangeRequest::class);
        $pending = fn () => ChangeRequest::query()->whereIn('status', [ChangeRequestStatus::Pending, ChangeRequestStatus::UnderReview]);
        $pendingCount = $canReview ? $pending()->count() : 0;

        return view('admin.dashboard', [
            'pendingApprovals' => $canReview ? $pending()->latest('id')->limit(5)->get() : collect(),
            'pendingCount' => $pendingCount,
            'recentActivity' => $user->can(Permission::AuditView->value) ? AuditLog::query()->latest('id')->limit(6)->get() : collect(),
            'activeKillSwitches' => collect(KillSwitchKey::cases())->filter(fn (KillSwitchKey $key): bool => $killSwitches->isActive($key))->values(),
            'kpis' => $this->kpis($user, $canReview, $pendingCount),
            'leadChart' => $user->can('viewAny', Lead::class) ? $this->leadChart() : null,
            'quickActions' => $this->quickActions($user),
        ]);
    }

    /**
     * @return list<array{key: string, label: string, value: int, hint: string, icon: string, tone: string, route: string}>
     */
    private function kpis(User $user, bool $canReview, int $pendingCount): array
    {
        $weekAgo = now()->subDays(7);
        $cards = [];

        if ($user->can('viewAny', Lead::class)) {
            $cards[] = [
                'key' => 'leads', 'label' => __('Open leads'), 'value' => Lead::query()->open()->count(), 'icon' => 'target', 'tone' => 'brand', 'route' => 'admin.leads.index',
                'hint' => __(':count new this week', ['count' => Lead::query()->where('created_at', '>=', $weekAgo)->count()]),
            ];
        }

        if ($canReview) {
            $cards[] = ['key' => 'approvals', 'label' => __('Pending approvals'), 'value' => $pendingCount, 'hint' => __('Waiting for review'), 'icon' => 'clipboard-check', 'tone' => 'warning', 'route' => 'admin.approvals.index'];
        }

        if ($user->can('viewAny', SupportTicket::class)) {
            $cards[] = ['key' => 'tickets', 'label' => __('Open tickets'), 'value' => SupportTicket::query()->whereIn('status', TicketStatus::open())->count(), 'hint' => __('Not resolved yet'), 'icon' => 'life-buoy', 'tone' => 'danger', 'route' => 'admin.tickets.index'];
        }

        if ($user->can(Permission::LeadsView->value)) {
            $cards[] = ['key' => 'contact', 'label' => __('Contact messages'), 'value' => ContactMessage::query()->where('created_at', '>=', $weekAgo)->count(), 'hint' => __('Last 7 days'), 'icon' => 'inbox', 'tone' => 'info', 'route' => 'admin.contact-messages.index'];
        }

        if ($user->can('viewAny', Project::class)) {
            $cards[] = ['key' => 'projects', 'label' => __('Active projects'), 'value' => Project::query()->whereIn('status', ProjectStatus::active())->count(), 'hint' => __('In delivery'), 'icon' => 'folder-kanban', 'tone' => 'accent', 'route' => 'admin.projects.index'];
        }

        if ($user->can('viewAny', Post::class)) {
            $cards[] = ['key' => 'posts', 'label' => __('Published posts'), 'value' => Post::query()->where('status', PostStatus::Published)->count(), 'hint' => __('On the blog'), 'icon' => 'newspaper', 'tone' => 'success', 'route' => 'admin.posts.index'];
        }

        if ($user->can(Permission::SocialManage->value)) {
            $cards[] = ['key' => 'social', 'label' => __('Scheduled posts'), 'value' => SocialPost::query()->where('status', SocialPostStatus::Scheduled)->count(), 'hint' => __('Social media'), 'icon' => 'calendar-clock', 'tone' => 'brand', 'route' => 'admin.social.posts.index'];
        }

        if ($user->can(Permission::ProjectWatchView->value)) {
            $cards[] = ['key' => 'project_watch', 'label' => __('New opportunities'), 'value' => WatchedProject::query()->where('status', WatchedProjectStatus::New)->count(), 'hint' => __('Mostaql watch'), 'icon' => 'radar', 'tone' => 'accent', 'route' => 'admin.project-watch.index'];
        }

        return $cards;
    }

    /**
     * New leads per day over the last 14 days, oldest first, from one grouped query.
     *
     * @return array{days: list<array{date: Carbon, count: int}>, total: int, max: int}
     */
    private function leadChart(): array
    {
        $start = now()->startOfDay()->subDays(self::CHART_DAYS - 1);

        $perDay = Lead::query()
            ->where('created_at', '>=', $start)
            ->selectRaw('DATE(created_at) as day, COUNT(*) as total')
            ->groupBy('day')
            ->pluck('total', 'day')
            ->map(fn (mixed $total): int => (int) $total);

        $days = collect(range(0, self::CHART_DAYS - 1))
            ->map(function (int $offset) use ($start, $perDay): array {
                $date = $start->copy()->addDays($offset);

                return ['date' => $date, 'count' => $perDay->get($date->toDateString(), 0)];
            })
            ->all();

        return ['days' => $days, 'total' => (int) $perDay->sum(), 'max' => max(1, (int) $perDay->max())];
    }

    /**
     * @return list<array{label: string, icon: string, route: string}>
     */
    private function quickActions(User $user): array
    {
        return collect([
            ['label' => __('Add a lead'), 'icon' => 'target', 'route' => 'admin.leads.create', 'allowed' => $user->can('create', Lead::class)],
            ['label' => __('Write a post'), 'icon' => 'newspaper', 'route' => 'admin.posts.create', 'allowed' => $user->can('create', Post::class)],
            ['label' => __('Compose a social post'), 'icon' => 'share-2', 'route' => 'admin.social.posts.create', 'allowed' => $user->can(Permission::SocialManage->value)],
            ['label' => __('Upload media'), 'icon' => 'image', 'route' => 'admin.media.index', 'allowed' => $user->can(Permission::MediaManage->value)],
            ['label' => __('Open AI Studio'), 'icon' => 'sparkles', 'route' => 'admin.ai-studio.index', 'allowed' => $user->can(Permission::AiUse->value)],
            ['label' => __('Run an SEO audit'), 'icon' => 'search', 'route' => 'admin.seo.audit', 'allowed' => $user->can(Permission::SeoManage->value)],
        ])
            ->filter(fn (array $action): bool => $action['allowed'])
            ->map(fn (array $action): array => ['label' => $action['label'], 'icon' => $action['icon'], 'route' => $action['route']])
            ->values()
            ->all();
    }
}
