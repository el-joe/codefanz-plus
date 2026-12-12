<?php

namespace App\Http\Controllers;

use App\Models\PortfolioProjectTranslation;
use Illuminate\Http\RedirectResponse;

/**
 * Products were merged into the portfolio: the old public URLs keep working and permanently redirect to it.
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

        return $hasCaseStudy
            ? redirect()->route('portfolio.show', ['slug' => $slug], 301)
            : redirect()->route('portfolio.index', status: 301);
    }
}
