<?php

use App\Models\MenuItem;
use App\Models\Page;

test('the pricing page shows starting prices in egp and usd in english and arabic', function (string $locale, string $dir, string $heading) {
    $this->get("/{$locale}/pricing")
        ->assertSuccessful()
        ->assertSee('dir="'.$dir.'"', false)
        ->assertSee($heading)
        ->assertSee('EGP 25,000')
        ->assertSee('$700')
        ->assertSee(route('quote', ['locale' => $locale, 'service' => 'ecommerce-development']), false);
})->with([
    'english' => ['en', 'ltr', 'Clear prices before you start'],
    'arabic' => ['ar', 'rtl', 'أسعار واضحة قبل أن تبدأ'],
]);

test('the pricing page is listed in the sitemap and can be added to menus', function () {
    expect(MenuItem::ROUTES)->toHaveKey('pricing');

    $this->get('/sitemaps/static-en.xml')->assertSuccessful()->assertSee('<loc>'.route('pricing', ['locale' => 'en']).'</loc>', false);
});

test('the quote form links the published privacy policy from its consent box', function () {
    Page::factory()->withTranslation('en', ['title' => 'Privacy Policy', 'slug' => 'privacy-policy'])
        ->withTranslation('ar', ['title' => 'سياسة الخصوصية', 'slug' => 'سياسة-الخصوصية'])
        ->create(['template' => 'legal']);

    $this->get('/en/quote')->assertSee('href="'.route('pages.show', ['locale' => 'en', 'slug' => 'privacy-policy']).'"', false);
    $this->get('/ar/quote')->assertSee('href="'.route('pages.show', ['locale' => 'ar', 'slug' => 'سياسة-الخصوصية']).'"', false);
});
