<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Support\ServiceCatalogue;
use App\Support\VirtualNumberCoverage;

class HomeController extends Controller
{
    public function index()
    {
        $rowsByBrand = collect(ServiceCatalogue::brands())
            ->mapWithKeys(fn ($brand, $slug) => [$slug => ServiceCatalogue::catalogueRows($slug)]);

        $descriptions = [
            'instagram' => 'Followers, likes, views, story views and comments for creators, brands and businesses.',
            'tiktok' => 'Video views, likes, shares, comments and followers to reach more people quickly.',
            'facebook' => 'Page likes, followers, post reactions, video views and comments for better reach.',
            'youtube' => 'Views, watch time, subscribers and likes to grow your channel and search ranking.',
            'telegram' => 'Channel and group members, post views and reactions for growing communities.',
            'whatsapp' => 'Channel and group growth services with clear options and tracked delivery.',
            'x-twitter' => 'Followers, likes, views, reposts and replies for X accounts and content.',
        ];

        $brandStats = collect(ServiceCatalogue::brands())
            ->map(function ($brand, $slug) use ($descriptions) {
                $summaries = collect(array_filter(
                    ServiceCatalogue::summaries($slug),
                    fn ($summary) => (bool) ($summary['available'] ?? false)
                ));

                if ($summaries->isEmpty()) {
                    return null;
                }

                $groups = ServiceCatalogue::groups($slug);

                return [
                    'slug' => $slug,
                    'name' => ServiceCatalogue::brands()[$slug]['label'],
                    'logo' => ServiceCatalogue::brands()[$slug]['logo'] ?? $slug,
                    'description' => $descriptions[$slug] ?? '',
                    'products_count' => $summaries->sum('count'),
                    'service_examples' => $summaries->keys()
                        ->map(fn ($group) => $groups[$group]['label'] ?? str_replace('_', ' ', (string) $group))
                        ->take(4)
                        ->implode(', '),
                ];
            })
            ->filter()
            ->values();

        $featuredProducts = $rowsByBrand
            ->filter(fn ($rows) => $rows->isNotEmpty())
            ->map(fn ($rows) => $rows
                ->sortByDesc(fn ($row) => $row['product']->created_at)
                ->first()['product'])
            ->merge(
                $rowsByBrand
                    ->collapse()
                    ->sortByDesc(fn ($row) => $row['product']->created_at)
                    ->pluck('product')
            )
            ->unique(fn ($product) => $product->id)
            ->take(8)
            ->values();

        $stats = [
            'smm' => $brandStats->sum('products_count'),
            'platforms' => $brandStats->count(),
            'verification' => Product::active()->where('type', 'virtual_number')->count(),
            'countries' => Product::active()->where('type', 'virtual_number')->get(['meta'])
                ->map(fn (Product $product) => $product->meta['country_name'] ?? $product->meta['country'] ?? null)
                ->filter()->unique()->count(),
            'apps' => Product::active()->where('type', 'virtual_number')->get(['meta'])
                ->map(fn (Product $product) => $product->meta['app'] ?? null)
                ->filter()->unique()->count(),
        ];

        $verificationApps = \Illuminate\Support\Facades\Cache::remember('home.verification-apps', 600, fn () => collect(\App\Support\VerificationCatalogue::catalog()['apps'] ?? [])
            ->map(fn ($app) => ['slug' => $app['slug'], 'label' => $app['label'], 'logo' => $app['logo'], 'color' => $app['color'], 'countries' => $app['country_count']])
            ->sortByDesc('countries')->take(12)->values()->all());

        $approvedReviews = \App\Models\Review::approved();

        return view('pages.home', [
            'verificationApps' => $verificationApps,
            'reviews' => (clone $approvedReviews)->orderBy('is_sample')->latest()->limit(6)->get(),
            'reviewSummary' => ['count' => (clone $approvedReviews)->genuine()->count(), 'average' => round((float) (clone $approvedReviews)->genuine()->avg('rating'), 1)],
            'allBrands' => \App\Support\ServiceCatalogue::brands(),
            'featuredProducts' => $featuredProducts,
            'virtualCountries' => VirtualNumberCoverage::featured(),
            'brandStats' => $brandStats,
            'stats' => $stats,
            'smmEnabled' => \App\Support\Features::smmEnabled(),
        ]);
    }
}
