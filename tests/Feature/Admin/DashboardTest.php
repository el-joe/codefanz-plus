<?php

use App\Enums\PostStatus;
use App\Enums\Role;
use App\Models\ChangeRequest;
use App\Models\ContactMessage;
use App\Models\Lead;
use App\Models\Post;
use App\Models\SupportTicket;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * @return list<string>
 */
function dashboardKpiKeys(string $html): array
{
    return collect(iterator_to_array(htmlXPath($html)->query('//li[@data-kpi]')))
        ->map(fn (DOMElement $card): string => $card->getAttribute('data-kpi'))
        ->all();
}

function dashboardQueryCount(User $user): int
{
    DB::flushQueryLog();
    DB::enableQueryLog();
    test()->actingAs($user)->get(route('admin.dashboard'))->assertOk();
    $count = count(DB::getQueryLog());
    DB::disableQueryLog();

    return $count;
}

test('the overview renders the welcome banner, every KPI card, the lead chart and quick actions for a super admin', function () {
    Lead::factory()->count(3)->create();
    Post::factory()->create(['status' => PostStatus::Published]);
    $admin = User::factory()->role(Role::SuperAdmin)->withConfirmedTwoFactor()->create(['name' => 'Ada Admin']);

    $response = $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk();
    $xpath = htmlXPath($response->getContent());

    $response->assertSee('Ada Admin')
        ->assertSee('images/admin/dashboard/welcome-banner-960.avif', false)
        ->assertSee(__('Quick actions'))
        ->assertSee(__('Run an SEO audit'));

    expect(dashboardKpiKeys($response->getContent()))->toBe(['leads', 'approvals', 'tickets', 'contact', 'projects', 'posts', 'social', 'project_watch'])
        ->and(trim($xpath->query('//li[@data-kpi="leads"]//span[contains(@class, "text-2xl")]')->item(0)?->textContent))->toBe('3')
        ->and(trim($xpath->query('//li[@data-kpi="posts"]//span[contains(@class, "text-2xl")]')->item(0)?->textContent))->toBe('1')
        ->and($xpath->query('//li[@data-kpi][not(.//svg)]')->length)->toBe(0)
        // One row per day in the visually hidden table behind the bar chart.
        ->and($xpath->query('//*[@data-lead-chart]//table//tr')->length)->toBe(14);
});

test('the overview renders in Arabic with the mirrored banner art', function () {
    $admin = User::factory()->role(Role::SuperAdmin)->withConfirmedTwoFactor()->create(['locale' => 'ar']);

    $this->actingAs($admin)->withSession(['locale' => 'ar'])->get(route('admin.dashboard'))
        ->assertOk()
        ->assertSee('dir="rtl"', false)
        ->assertSee('welcome-banner-rtl-960.avif', false)
        ->assertSee('إجراءات سريعة');
});

test('KPI cards, the chart and the quick actions are hidden from staff without the matching permission', function () {
    Lead::factory()->create();
    SupportTicket::factory()->create();
    $agent = User::factory()->role(Role::SupportAgent)->withConfirmedTwoFactor()->create();

    $response = $this->actingAs($agent)->get(route('admin.dashboard'))->assertOk();

    expect(dashboardKpiKeys($response->getContent()))->toBe(['tickets', 'projects']);
    $response->assertDontSee('data-lead-chart', false)
        ->assertDontSee(__('Approval queue'))
        ->assertDontSee(__('Recent activity'))
        ->assertDontSee(__('Quick actions'))
        ->assertDontSee(route('admin.leads.create'));
});

test('a sales manager sees lead and Mostaql watch figures but no content, social or approval cards', function () {
    $sales = User::factory()->role(Role::SalesManager)->withConfirmedTwoFactor()->create();

    $response = $this->actingAs($sales)->get(route('admin.dashboard'))->assertOk();

    expect(dashboardKpiKeys($response->getContent()))->toContain('leads', 'contact', 'project_watch')
        ->not->toContain('posts', 'social', 'approvals');
    $response->assertSee('data-lead-chart', false)->assertSee(route('admin.leads.create'), false);
});

test('the overview runs a bounded number of queries that does not grow with the data', function () {
    $admin = User::factory()->role(Role::SuperAdmin)->withConfirmedTwoFactor()->create();
    Lead::factory()->create();
    ChangeRequest::factory()->create();
    ContactMessage::factory()->create();

    dashboardQueryCount($admin); // warm the settings and kill-switch caches
    $few = dashboardQueryCount($admin);

    Lead::factory()->count(15)->create(['created_at' => now()->subDays(3)]);
    ChangeRequest::factory()->count(8)->create();
    ContactMessage::factory()->count(6)->create();
    SupportTicket::factory()->count(5)->create();

    $many = dashboardQueryCount($admin);

    expect($many)->toBe($few)->toBeLessThanOrEqual(40);
});

test('the overview shows the ComfyUI empty states when there is nothing to review or chart', function () {
    $admin = User::factory()->role(Role::SuperAdmin)->withConfirmedTwoFactor()->create();

    $this->actingAs($admin)->get(route('admin.dashboard'))
        ->assertOk()
        ->assertSee(__('Nothing to review'))
        ->assertSee('images/admin/dashboard/empty-approvals.avif', false)
        ->assertSee(__('No new leads in the last 14 days'))
        ->assertSee('images/admin/dashboard/empty-chart.avif', false);
});
