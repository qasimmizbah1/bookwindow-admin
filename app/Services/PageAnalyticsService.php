<?php

namespace App\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class PageAnalyticsService
{
    public const PAGE_TYPE_OPTIONS = [
        'home' => 'Home Page',
        'category' => 'Category Page',
        'product' => 'Product Page',
        'publication' => 'Publication Page',
        'search' => 'Search / Catalog',
        'blog' => 'Blog / Current Affairs',
        'checkout' => 'Cart / Checkout',
        'other' => 'Other Pages',
    ];

    /** Record one anonymous page view into a daily counter; no visitor IP or identity is stored. */
    public function record(string $path, ?string $referrer, ?string $utmSource, ?string $region, ?string $clientIp = null, ?string $userAgent = null): void
    {
        if ($this->isBot($userAgent)) {
            return;
        }

        $path = $this->normalizePath($path);
        if ($path === null) {
            return;
        }

        $source = $this->classifySource($utmSource, $referrer);
        $region = $this->resolveRegion($region, $clientIp);
        $date = now(config('app.timezone', 'Asia/Kolkata'))->toDateString();

        $dimensions = [
            'view_date' => $date,
            'page_path' => $path,
            'source' => $source,
            'region' => $region,
        ];

        DB::table('page_analytics_daily')->insertOrIgnore($dimensions + ['views' => 0]);
        DB::table('page_analytics_daily')->where($dimensions)->increment('views');
    }

    /** @return array<string, mixed> */
    public function report(?string $fromDate, ?string $toDate, string $source = 'all', string $region = 'all', string $pageType = 'all', int $pageLimit = 20, int $regionLimit = 20): array
    {
        $base = DB::table('page_analytics_daily');
        if ($fromDate) {
            $base->where('view_date', '>=', $fromDate);
        }
        if ($toDate) {
            $base->where('view_date', '<=', $toDate);
        }
        if ($source !== 'all') {
            $base->where('source', $source);
        }
        if ($region !== 'all') {
            $base->where('region', $region);
        }
        if ($pageType !== 'all') {
            $this->applyPageTypeFilter($base, $pageType);
        }

        $totalViews = (int) (clone $base)->sum('views');

        // Aggregate all distinct page paths once for accurate Page Type breakdown + Top 20 Pages.
        $allPathRows = (clone $base)
            ->select('page_path')
            ->selectRaw('SUM(views) as views')
            ->groupBy('page_path')
            ->orderByDesc('views')
            ->orderBy('page_path')
            ->get();

        $pageTypeBuckets = [];
        foreach ($allPathRows as $row) {
            $type = $this->classifyPageType((string) $row->page_path);
            $key = $type['key'];
            if (!isset($pageTypeBuckets[$key])) {
                $pageTypeBuckets[$key] = [
                    'key' => $key,
                    'label' => $type['label'],
                    'views' => 0,
                ];
            }
            $pageTypeBuckets[$key]['views'] += (int) $row->views;
        }

        usort($pageTypeBuckets, fn (array $a, array $b): int => $b['views'] <=> $a['views']);
        $pageTypes = array_map(fn (array $row): array => [
            'key' => $row['key'],
            'label' => $row['label'],
            'views' => $row['views'],
            'share' => $totalViews > 0 ? round(($row['views'] / $totalViews) * 100, 1) : 0.0,
        ], $pageTypeBuckets);

        $pages = $allPathRows
            ->take($pageLimit)
            ->map(function ($row) use ($totalViews): array {
                $path = (string) $row->page_path;
                $views = (int) $row->views;
                $type = $this->classifyPageType($path);

                return [
                    'pagePath' => $path,
                    'pageUrl' => $this->buildFullUrl($path),
                    'pageTitle' => $this->formatPageTitle($path),
                    'pageType' => $type['label'],
                    'pageTypeKey' => $type['key'],
                    'views' => $views,
                    'share' => $totalViews > 0 ? round(($views / $totalViews) * 100, 1) : 0.0,
                ];
            })
            ->values()
            ->all();

        $sources = (clone $base)
            ->select('source')
            ->selectRaw('SUM(views) as views')
            ->groupBy('source')
            ->orderByDesc('views')
            ->get()
            ->map(function ($row) use ($totalViews): array {
                $views = (int) $row->views;

                return [
                    'sourceKey' => $row->source,
                    'sessionSource' => $this->sourceLabel((string) $row->source),
                    'views' => $views,
                    'share' => $totalViews > 0 ? round(($views / $totalViews) * 100, 1) : 0.0,
                ];
            })
            ->all();

        $regionsBase = clone $base;
        $this->applyDetailedRegionFilter($regionsBase);

        $resolvedRegionViews = (int) (clone $regionsBase)->sum('views');

        $regionRows = (clone $regionsBase)
            ->select('region')
            ->selectRaw('SUM(views) as views')
            ->groupBy('region')
            ->orderByDesc('views')
            ->orderBy('region')
            ->limit(max(1, $regionLimit))
            ->get();

        $regions = $regionRows
            ->map(function ($row) use ($resolvedRegionViews): array {
                $views = (int) $row->views;

                return [
                    'region' => $row->region,
                    'views' => $views,
                    'share' => $resolvedRegionViews > 0 ? round(($views / $resolvedRegionViews) * 100, 1) : 0.0,
                ];
            })
            ->all();

        $regionOptionsQuery = DB::table('page_analytics_daily');
        if ($fromDate) {
            $regionOptionsQuery->where('view_date', '>=', $fromDate);
        }
        if ($toDate) {
            $regionOptionsQuery->where('view_date', '<=', $toDate);
        }
        if ($source !== 'all') {
            $regionOptionsQuery->where('source', $source);
        }
        $this->applyDetailedRegionFilter($regionOptionsQuery);
        $regionOptions = $regionOptionsQuery->select('region')->distinct()->orderBy('region')->get()
            ->map(fn ($row): array => ['region' => $row->region])->all();

        return [
            'configured' => true,
            'pages' => $pages,
            'page_types' => $pageTypes,
            'sources' => $sources,
            'regions' => $regions,
            'region_options' => $regionOptions,
            'totals' => [
                'page_views' => $totalViews,
                'top_page_type' => $pageTypes[0] ?? null,
                'top_source' => $sources[0] ?? null,
            ],
            'updated_at' => now()->toIso8601String(),
            'stale' => false,
        ];
    }

    /**
     * Classify a normalized path into Home, Category, Product, Publication, Search, Blog, Checkout, or Other.
     *
     * @return array{key: string, label: string}
     */
    public function classifyPageType(string $path): array
    {
        $path = '/' . trim($path, '/');
        if ($path === '/') {
            return ['key' => 'home', 'label' => self::PAGE_TYPE_OPTIONS['home']];
        }

        $key = match (true) {
            str_starts_with($path, '/category/') || $path === '/category' => 'category',
            str_starts_with($path, '/product/') || $path === '/product' => 'product',
            str_starts_with($path, '/publication/') || $path === '/publications' => 'publication',
            $path === '/search' || $path === '/all-products' => 'search',
            str_starts_with($path, '/blogs') || str_starts_with($path, '/current-affairs') => 'blog',
            in_array($path, ['/cart', '/view-orders', '/checkout'], true) || str_starts_with($path, '/cart/') => 'checkout',
            default => 'other',
        };

        return [
            'key' => $key,
            'label' => self::PAGE_TYPE_OPTIONS[$key],
        ];
    }

    public function formatPageTitle(string $path): string
    {
        $trimmed = trim($path, '/');
        if ($trimmed === '') {
            return 'Home Page';
        }

        $segments = explode('/', $trimmed);
        $first = strtolower($segments[0] ?? '');
        $slug = urldecode($segments[1] ?? '');

        return match (true) {
            $first === 'category' && $slug !== '' => 'Category: ' . Str::headline($slug),
            $first === 'product' && $slug !== '' => 'Product: ' . Str::headline($slug),
            $first === 'publication' && $slug !== '' => 'Publication: ' . Str::headline($slug),
            $first === 'blogs' && $slug !== '' => 'Blog: ' . Str::headline($slug),
            $first === 'current-affairs' && $slug !== '' => 'Current Affairs: ' . Str::headline($slug),
            $first === 'search' => 'Search Results',
            $first === 'all-products' => 'All Products',
            $first === 'publications' => 'All Publications',
            $first === 'cart' => 'Cart',
            $first === 'view-orders' => 'Order Summary',
            $first === 'checkout' => 'Checkout',
            default => Str::headline(str_replace('/', ' - ', $trimmed)),
        };
    }

    public function buildFullUrl(string $path): string
    {
        $base = rtrim((string) (config('app.frontend_url') ?: (env('FRONTEND_URL') ?: 'https://bookwindow.in')), '/');

        return $path === '/' ? $base . '/' : $base . $path;
    }

    protected function applyPageTypeFilter(Builder $query, string $pageType): void
    {
        match ($pageType) {
            'home' => $query->where('page_path', '/'),
            'category' => $query->where(function (Builder $q) {
                $q->where('page_path', '/category')->orWhere('page_path', 'like', '/category/%');
            }),
            'product' => $query->where(function (Builder $q) {
                $q->where('page_path', '/product')->orWhere('page_path', 'like', '/product/%');
            }),
            'publication' => $query->where(function (Builder $q) {
                $q->where('page_path', '/publications')->orWhere('page_path', 'like', '/publication/%');
            }),
            'search' => $query->whereIn('page_path', ['/search', '/all-products']),
            'blog' => $query->where(function (Builder $q) {
                $q->where('page_path', '/blogs')
                    ->orWhere('page_path', 'like', '/blogs/%')
                    ->orWhere('page_path', '/current-affairs')
                    ->orWhere('page_path', 'like', '/current-affairs/%');
            }),
            'checkout' => $query->where(function (Builder $q) {
                $q->whereIn('page_path', ['/cart', '/view-orders', '/checkout'])
                    ->orWhere('page_path', 'like', '/cart/%');
            }),
            'other' => $query->where('page_path', '!=', '/')
                ->where('page_path', '!=', '/category')
                ->where('page_path', 'not like', '/category/%')
                ->where('page_path', '!=', '/product')
                ->where('page_path', 'not like', '/product/%')
                ->where('page_path', '!=', '/publications')
                ->where('page_path', 'not like', '/publication/%')
                ->whereNotIn('page_path', ['/search', '/all-products', '/blogs', '/current-affairs', '/cart', '/view-orders', '/checkout'])
                ->where('page_path', 'not like', '/blogs/%')
                ->where('page_path', 'not like', '/current-affairs/%')
                ->where('page_path', 'not like', '/cart/%'),
            default => null,
        };
    }

    private function normalizePath(string $path): ?string
    {
        $path = parse_url($path, PHP_URL_PATH) ?: '/';
        $path = '/' . trim(preg_replace('#/+#', '/', $path) ?? '/', '/');
        $path = $path === '//' ? '/' : $path;

        if (strlen($path) > 512 || preg_match('/[\x00-\x1F]/', $path)) {
            return null;
        }

        if (preg_match('#^/(api|_next|admin)(/|$)#i', $path)) {
            return null;
        }

        return $path;
    }

    public function isBot(?string $userAgent): bool
    {
        $ua = strtolower(trim((string) $userAgent));
        if ($ua === '') {
            return false;
        }

        $botPatterns = [
            'bot',
            'crawler',
            'spider',
            'slurp',
            'bingpreview',
            'facebookexternalhit',
            'facebot',
            'telegrambot',
            'ahrefs',
            'semrush',
            'mj12',
            'bytespider',
            'petalbot',
            'headlesschrome',
            'lighthouse',
            'curl/',
            'python-requests',
            'wget/',
        ];

        foreach ($botPatterns as $pattern) {
            if (str_contains($ua, $pattern)) {
                return true;
            }
        }

        return false;
    }

    public function classifySource(?string $utmSource, ?string $referrer): string
    {
        $source = strtolower(trim((string) $utmSource));
        if ($source === '' && $referrer) {
            $source = strtolower((string) parse_url($referrer, PHP_URL_HOST));
            $source = preg_replace('/^www\./', '', $source) ?? $source;
            if (in_array($source, ['bookwindow.in', 'admin.bookwindow.in', 'localhost', '127.0.0.1'], true)) {
                $source = '';
            }
        }

        return match (true) {
            $source === '' => 'direct',
            str_contains($source, 'chatgpt'), str_contains($source, 'openai') => 'chatgpt',
            str_contains($source, 'perplexity') => 'perplexity',
            str_contains($source, 'claude'), str_contains($source, 'anthropic') => 'claude',
            str_contains($source, 'gemini'), str_contains($source, 'bard.google') => 'gemini',
            str_contains($source, 'copilot.microsoft') => 'copilot',
            str_contains($source, 'google') => 'google',
            str_contains($source, 'bing'), str_contains($source, 'yahoo'), str_contains($source, 'duckduckgo') => 'bing',
            str_contains($source, 'instagram'), $source === 'ig' => 'instagram',
            str_contains($source, 'facebook'), str_contains($source, 'fb.com'), $source === 'fb' => 'facebook',
            str_contains($source, 'youtube'), str_contains($source, 'youtu.be') => 'youtube',
            str_contains($source, 'whatsapp'), str_contains($source, 'wa.me') => 'whatsapp',
            str_contains($source, 'twitter'), $source === 't.co', $source === 'x.com' => 'twitter',
            str_contains($source, 'linkedin') => 'linkedin',
            default => 'other',
        };
    }

    private function resolveRegion(?string $region, ?string $clientIp): string
    {
        $normalized = $this->normalizeRegion($region);
        $hasOnlyCountryCode = (bool) preg_match('/^[A-Z]{2}$/i', $normalized);

        if ($normalized !== 'Unknown' && !$hasOnlyCountryCode) {
            return $normalized;
        }

        $ip = trim((string) $clientIp);
        if ($ip === '' || !filter_var($ip, FILTER_VALIDATE_IP)) {
            return $normalized;
        }

        if (in_array($ip, ['127.0.0.1', '::1'], true)) {
            return $normalized !== 'Unknown' ? $normalized : 'Localhost (Dev)';
        }

        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            return $normalized !== 'Unknown' ? $normalized : 'Local Network';
        }

        $cacheKey = 'page_analytics_geoip_v2_' . md5($ip);
        $cached = Cache::get($cacheKey);
        if (is_string($cached) && $cached !== '') {
            return $cached !== 'Unknown' ? $cached : $normalized;
        }

        $resolved = $this->lookupIpLocation($ip);
        Cache::put($cacheKey, $resolved, $resolved === 'Unknown' ? now()->addHour() : now()->addDays(7));

        return $resolved !== 'Unknown' ? $resolved : $normalized;
    }

    private function lookupIpLocation(string $ip): string
    {
        try {
            $response = Http::timeout(1.5)
                ->acceptJson()
                ->get("https://ipwho.is/{$ip}");

            if ($response->successful()) {
                $json = $response->json();
                if (is_array($json) && ($json['success'] ?? false) === true) {
                    $country = trim((string) ($json['country'] ?? ''));
                    $regionName = trim((string) ($json['region'] ?? ''));
                    $city = trim((string) ($json['city'] ?? ''));
                    $parts = [];
                    foreach ([$country, $regionName, $city] as $part) {
                        if ($part !== '' && !in_array(strtolower($part), array_map('strtolower', $parts), true)) {
                            $parts[] = $part;
                        }
                    }

                    $formatted = implode(' - ', $parts);
                    if ($formatted !== '') {
                        return $this->normalizeRegion($formatted);
                    }
                }
            }
        } catch (\Throwable) {
            // Best-effort lookup; never block analytics tracking.
        }

        return 'Unknown';
    }

    private function applyDetailedRegionFilter($query): void
    {
        $query->where('region', 'like', '% - %')
            ->whereNotIn('region', ['Unknown', 'Localhost (Dev)', 'Local Network']);
    }

    private function normalizeRegion(?string $region): string
    {
        $region = trim((string) $region);
        if ($region === '' || strlen($region) > 120 || preg_match('/[\x00-\x1F]/', $region)) {
            return 'Unknown';
        }

        return $region;
    }

    public function sourceLabel(string $source): string
    {
        return match ($source) {
            'google' => 'Google',
            'bing' => 'Bing / Search',
            'chatgpt' => 'ChatGPT',
            'perplexity' => 'Perplexity AI',
            'claude' => 'Claude AI',
            'gemini' => 'Gemini AI',
            'copilot' => 'Copilot AI',
            'instagram' => 'Instagram',
            'facebook' => 'Facebook',
            'youtube' => 'YouTube',
            'whatsapp' => 'WhatsApp',
            'twitter' => 'X / Twitter',
            'linkedin' => 'LinkedIn',
            'direct' => 'Direct',
            default => 'Other / Referral',
        };
    }
}
