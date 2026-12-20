<?php

test('URLs of the previous website redirect permanently to the pages that replaced them', function (string $old, string $new) {
    $this->get($old)->assertStatus(301)->assertRedirect($new);
})->with([
    ['/blogs', '/en/blog'],
    ['/blogs/some-old-article', '/en/blog'],
    ['/projects', '/en/portfolio'],
    ['/projects/mohaasebcom-1767026626', '/en/portfolio/mohaaseb'],
    ['/projects/another-old-project', '/en/portfolio'],
    ['/services', '/en/services'],
    ['/services/technical-support', '/en/services/maintenance-support'],
    ['/services/digital-marketing-seo', '/en/services'],
    ['/services/web-development', '/en/services/web-development'],
    ['/jobs', '/en/careers'],
    ['/faqs', '/en/faq'],
    ['/contact-us', '/en/contact'],
    ['/about-us', '/en/about'],
    ['/team', '/en/about'],
]);

test('retired case studies redirect permanently to the projects that replaced them', function (string $old, string $new) {
    $this->get($old)->assertStatus(301)->assertRedirect($new);
})->with([
    ['/en/portfolio/noon-plus', '/en/portfolio/marketx'],
    ['/ar/portfolio/'.rawurlencode('نون-بلس'), '/ar/portfolio/'.rawurlencode('ماركت-إكس')],
    ['/en/portfolio/multi-country-marketplace', '/en/portfolio/nawy-marketplace'],
    ['/ar/portfolio/'.rawurlencode('سوق-إلكتروني-متعدد-الدول'), '/ar/portfolio/'.rawurlencode('ناوي-سوق-إلكتروني-متعدد-البائعين')],
    ['/en/portfolio/removed-project', '/en/portfolio/removed-project'],
    ['/ar/portfolio/'.rawurlencode('منصة-removed-project-لإنشاء-المتاجر'), '/ar/portfolio/'.rawurlencode('منصة-removed-project')],
]);

test('localized pages are not caught by the old-site redirects', function () {
    $this->get('/en/services')->assertStatus(200);
    $this->get('/ar/blog')->assertStatus(200);
});
