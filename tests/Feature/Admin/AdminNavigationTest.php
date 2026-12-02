<?php

use App\Enums\Role;
use App\Models\User;

/**
 * @return array{xpath: DOMXPath, html: string}
 */
function adminNavigation(User $user, string $url): array
{
    $html = test()->actingAs($user)->get($url)->assertOk()->getContent();

    return ['xpath' => htmlXPath($html), 'html' => $html];
}

test('the sidebar renders every admin section, each with an icon, in collapsible groups for a super admin', function () {
    $admin = User::factory()->role(Role::SuperAdmin)->withConfirmedTwoFactor()->create();
    ['xpath' => $xpath] = adminNavigation($admin, route('admin.dashboard'));

    $links = $xpath->query('//nav[@aria-label="Admin navigation"]//a[@data-nav-link]');
    $groups = collect(iterator_to_array($xpath->query('//*[@data-nav-group]')))->map(fn (DOMElement $group): string => $group->getAttribute('data-nav-group'))->all();

    expect($links->length)->toBe(36)
        ->and($xpath->query('//nav[@aria-label="Admin navigation"]//a[@data-nav-link][not(.//svg)]')->length)->toBe(0, 'every nav item has an icon')
        ->and($groups)->toBe(['sales', 'website', 'content', 'growth', 'automation', 'system']);

    foreach (['admin.leads.index', 'admin.pages.index', 'admin.posts.index', 'admin.seo.audit', 'admin.mcp.index', 'admin.audit-logs.index', 'admin.users.index'] as $route) {
        expect($xpath->query('//a[@data-nav-link][@href="'.route($route).'"]')->length)->toBe(1, $route);
    }

    // Each group header is a disclosure button controlling its own list, with an icon.
    foreach ($xpath->query('//*[@data-nav-group]') as $group) {
        $button = $xpath->query('.//button[@data-nav-group-toggle]', $group)->item(0);
        expect($button?->getAttribute('aria-controls'))->toBe('nav-group-'.$group->getAttribute('data-nav-group'))
            ->and($button?->hasAttribute('aria-expanded'))->toBeTrue()
            ->and($xpath->query('.//svg', $button)->length)->toBeGreaterThan(0)
            ->and($xpath->query('//*[@id="'.$button->getAttribute('aria-controls').'"]')->length)->toBe(1);
    }
});

test('the group holding the current page is expanded server-side and its link is marked current', function () {
    $admin = User::factory()->role(Role::SuperAdmin)->withConfirmedTwoFactor()->create();
    ['xpath' => $xpath] = adminNavigation($admin, route('admin.leads.index'));

    $expanded = collect(iterator_to_array($xpath->query('//*[@data-nav-group][@data-open="true"]')))->map(fn (DOMElement $group): string => $group->getAttribute('data-nav-group'))->all();

    expect($expanded)->toBe(['sales'])
        ->and($xpath->query('//*[@data-nav-group="sales"]//button[@aria-expanded="true"]')->length)->toBe(1)
        ->and($xpath->query('//*[@data-nav-group="website"]//button[@aria-expanded="false"]')->length)->toBe(1)
        ->and($xpath->query('//nav[@aria-label="Admin navigation"]//a[@aria-current="page"]')->length)->toBe(1)
        ->and($xpath->query('//nav[@aria-label="Admin navigation"]//a[@aria-current="page"]')->item(0)?->getAttribute('href'))->toBe(route('admin.leads.index'));

    ['xpath' => $overview] = adminNavigation($admin, route('admin.dashboard'));
    expect($overview->query('//*[@data-nav-group][@data-open="true"]')->length)->toBe(0)
        ->and($overview->query('//nav[@aria-label="Admin navigation"]//a[@aria-current="page"]')->item(0)?->getAttribute('href'))->toBe(route('admin.dashboard'));
});

test('the sidebar only lists the sections a role may open and drops empty groups', function () {
    $content = User::factory()->role(Role::ContentManager)->withConfirmedTwoFactor()->create();
    ['xpath' => $xpath] = adminNavigation($content, route('admin.dashboard'));

    $hrefs = collect(iterator_to_array($xpath->query('//a[@data-nav-link]')))->map(fn (DOMElement $link): string => $link->getAttribute('href'));
    $groups = collect(iterator_to_array($xpath->query('//*[@data-nav-group]')))->map(fn (DOMElement $group): string => $group->getAttribute('data-nav-group'))->all();

    expect($hrefs)->toContain(route('admin.posts.index'), route('admin.media.index'), route('admin.ai-studio.index'))
        ->not->toContain(route('admin.leads.index'), route('admin.users.index'), route('admin.settings.index'), route('admin.mcp.index'))
        ->and($groups)->not->toContain('sales', 'system');
});

test('the shell has labelled controls for the drawer, the icon rail, the theme and the account menu in both languages', function (string $locale) {
    $admin = User::factory()->role(Role::SuperAdmin)->withConfirmedTwoFactor()->create(['locale' => $locale]);
    $html = $this->actingAs($admin)->withSession(['locale' => $locale])->get(route('admin.dashboard'))->assertOk()->getContent();
    $xpath = htmlXPath($html);

    expect($xpath->query('//button[@data-sidebar-open][@aria-label][@aria-controls="admin-sidebar"][@aria-expanded="false"]')->length)->toBe(1)
        ->and($xpath->query('//button[@data-sidebar-close][@aria-label]')->length)->toBe(1)
        ->and($xpath->query('//button[@data-sidebar-collapse][@aria-pressed]')->length)->toBe(1)
        ->and($xpath->query('//button[@data-theme-toggle][@aria-label][@aria-pressed]')->length)->toBe(1)
        ->and($xpath->query('//aside[@id="admin-sidebar"][@aria-label]')->length)->toBe(1)
        // Icon-only buttons always carry an accessible name.
        ->and($xpath->query('//header//button[not(normalize-space(.)) and not(@aria-label)]')->length)->toBe(0);
})->with(['en', 'ar']);
