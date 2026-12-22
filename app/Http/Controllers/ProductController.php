<?php

namespace App\Http\Controllers;

use App\Models\PortfolioProjectTranslation;
use Illuminate\Http\RedirectResponse;

/**
 * Products were merged into the portfolio: an old product URL permanently redirects to its case study, and is not
 * found when there is none.
 */
class ProductController extends Controller
{
    public function index(): RedirectResponse
    {
        return redirect()->route('portfolio.index', status: 301);
    }

    public function show(string $slug): RedirectResponse
    {
        $hasCaseStudy = PortfolioProjectTranslation::query()->where('locale', app()->getLocale())->where('slug', $slug)->exists();

        // A product with no case study was removed: it answers 404 rather than pointing anywhere.
        abort_unless($hasCaseStudy, 404);

        return redirect()->route('portfolio.show', ['slug' => $slug], 301);
    }
}
