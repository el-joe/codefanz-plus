Core Web Vitals are Google's three user-experience metrics: how fast the main content appears, how quickly the page responds to input, and how much the layout jumps around. A server-rendered Laravel site starts with an advantage, because the HTML arrives ready to paint. It is also easy to throw that advantage away with a slow query, an unsized hero image or a heavy chat widget.

This guide explains what each metric measures and the concrete changes, on the server and in the browser, that move them on a typical Laravel and Blade site.

## The three metrics

| Metric | What it measures | "Good" threshold |
| --- | --- | --- |
| LCP (Largest Contentful Paint) | When the largest visible element, often the hero image or headline, finishes rendering | 2.5 seconds or less |
| INP (Interaction to Next Paint) | How long the page takes to visually respond to clicks, taps and key presses | 200 milliseconds or less |
| CLS (Cumulative Layout Shift) | How much visible content moves unexpectedly while the page is in use | 0.1 or less |

These are the thresholds Google publishes on [web.dev](https://web.dev/articles/vitals), assessed at the 75th percentile of real page loads. INP replaced First Input Delay as the responsiveness metric, so older articles that talk about FID are out of date.

## Field data vs lab data

Before changing anything, know which numbers you are looking at.

- **Field data** comes from real users on real devices and networks. The Chrome User Experience Report, PageSpeed Insights and the Core Web Vitals report in Search Console show it. This is what Google uses.
- **Lab data** comes from a single simulated load, for example Lighthouse in Chrome DevTools. It is reproducible and great for debugging, but it cannot measure INP properly because nobody is clicking.

Use field data to decide what to fix and lab data to understand why. If many of your visitors use mid-range Android phones on mobile networks, test with throttling that reflects that rather than on a fast laptop.

## Server-side: fast HTML first

LCP cannot happen before the HTML arrives, so time to first byte is the foundation.

### Cache what doesn't change per request

Navigation menus, footer links and settings rarely change. Cache them, and store plain arrays rather than Eloquent models so the cached value stays small and serialisation stays predictable:

```php
use App\Models\Category;
use Illuminate\Support\Facades\Cache;

$categories = Cache::remember(
    'nav.categories.'.app()->getLocale(),
    now()->addHour(),
    fn (): array => Category::query()
        ->orderBy('position')
        ->get(['id', 'slug', 'name'])
        ->toArray(),
);
```

On every deploy, run `php artisan optimize` to cache configuration, routes, events and views, so the framework does less work on each request.

### Kill N+1 queries

A blog index that loads each post's author and tags one by one can run dozens of queries for a single page. Make lazy loading an error outside production, then eager load what the view needs:

```php
use Illuminate\Database\Eloquent\Model;

// AppServiceProvider::boot()
Model::preventLazyLoading(! app()->isProduction());

// Controller
$posts = Post::query()
    ->with(['author', 'tags'])
    ->latest('published_at')
    ->paginate(12);
```

Add the right database indexes for the columns you filter and sort on, and consider full-page caching at the edge for pages that are identical for every visitor.

## Images: the usual LCP element

On most marketing and e-commerce pages, the LCP element is an image. Four changes matter most:

1. **Modern formats.** Serve AVIF or WebP with a JPEG fallback through `<picture>`.
2. **Explicit dimensions.** `width` and `height` let the browser reserve space, which prevents layout shift.
3. **Priority for the hero.** `fetchpriority="high"` tells the browser to fetch the LCP image early. Never lazy-load it.
4. **Lazy-load below the fold.** `loading="lazy"` on images further down the page saves bandwidth for what matters.

```html
<picture>
    <source srcset="{{ asset('images/hero.avif') }}" type="image/avif">
    <source srcset="{{ asset('images/hero.webp') }}" type="image/webp">
    <img src="{{ asset('images/hero.jpg') }}"
         alt="{{ __('home.hero_alt') }}"
         width="1600" height="900"
         fetchpriority="high">
</picture>

<img src="{{ $product->thumbnail_url }}" alt="{{ $product->name }}"
     width="400" height="400" loading="lazy">
```

Also generate responsive sizes with `srcset` and `sizes`, so a phone does not download a desktop-width image.

## Fonts without layout shift

Web fonts affect both LCP (text can't render until the font is ready) and CLS (text reflows when the font swaps). Arabic fonts are often large because they carry many glyphs and contextual forms.

- **Preload** the one or two font files used above the fold, with `crossorigin`.
- **Use `font-display: swap`** so text appears immediately in a fallback font.
- **Subset** fonts and split them with `unicode-range`, so an English page doesn't download Arabic glyphs and the other way round.
- **Match fallback metrics** with `size-adjust` and related descriptors to reduce the shift when the web font arrives.

```css
@font-face {
    font-family: 'Brand Arabic';
    src: url('/fonts/brand-arabic.woff2') format('woff2');
    font-display: swap;
    unicode-range: U+0600-06FF, U+0750-077F, U+FB50-FDFF, U+FE70-FEFF;
}
```

<aside data-callout="tip">

**Tip:** Limit yourself to two weights per script. Every extra weight is another file to download before text looks right.

</aside>

## JavaScript, Vite and INP

INP suffers when the main thread is busy. Server-rendered pages usually need little JavaScript, so keep it that way.

- Let Vite bundle and minify your assets through the `@vite` directive, which adds hashed file names for long-term caching.
- Split code that only some pages need with dynamic `import()`, for example a gallery or chart library, so Vite emits it as a separate chunk loaded on demand.
- Break long event handlers into smaller pieces and avoid heavy work on every keystroke or scroll.
- Prefer CSS for animations and transitions where you can.

### Third-party scripts

Analytics, chat widgets, tag managers and embedded maps are often the heaviest code on the page, and you don't control them. Audit them regularly, load them with `defer` or after the first interaction, and replace embeds such as video players with a lightweight preview that loads the real player on click.

## Where to start

Open the Core Web Vitals report in Search Console, find the page group with the worst field data, then reproduce it in the lab. Fixing the hero image, the fonts and the heaviest query usually covers most of the ground. Performance overlaps heavily with crawlability and indexing, which we cover in [technical SEO for bilingual websites](/en/blog/technical-seo-for-bilingual-websites). Both are part of how we approach [web development](/en/services/web-development) and [cloud and DevOps](/en/services/cloud-devops); if you'd like help with your site, [contact us](/en/contact).
