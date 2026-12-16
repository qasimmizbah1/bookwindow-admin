<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class PageAnalyticsService
{
    /** Record one anonymous page view into a daily counter; no visitor IP or identity is stored. */
    public function record(string $path, ?string $referrer, ?string $utmSource, ?string $region): void
    {
        $path = $this->normalizePath($path);
        if ($path === null) {
            return;
        }

        $source = $this->classifySource($utmSource, $referrer);
        $region = $this->normalizeRegion($region);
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
    public function report(?string $fromDate, ?string $toDate, string $source = 'all', string $region = 'all'): array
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

        $totalViews = (int) (clone $base)->sum('views');
        $pages = (clone $base)
            ->select('page_path')
            ->selectRaw('SUM(views) as views')
            ->groupBy('page_path')
            ->orderByDesc('views')
            ->limit(20)
            ->get()
            ->map(fn ($row): array => [
                'pagePath' => $row->page_path,
                'pageTitle' => $row->page_path,
                'views' => (int) $row->views,
                'share' => $totalViews > 0 ? round(((int) $row->views / $totalViews) * 100, 1) : 0,
            ])->all();

        $sources = (clone $base)
            ->select('source')
            ->selectRaw('SUM(views) as views')
            ->groupBy('source')
            ->orderByDesc('views')
            ->get()
            ->map(fn ($row): array => ['sessionSource' => $this->sourceLabel($row->source), 'views' => (int) $row->views])
            ->all();

        $regions = (clone $base)
            ->select('region')
            ->selectRaw('SUM(views) as views')
            ->groupBy('region')
            ->orderByDesc('views')
            ->limit(100)
            ->get()
            ->map(fn ($row): array => ['region' => $row->region, 'views' => (int) $row->views])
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
        $regionOptions = $regionOptionsQuery->select('region')->distinct()->orderBy('region')->get()
            ->map(fn ($row): array => ['region' => $row->region])->all();

        return [
            'configured' => true,
            'pages' => $pages,
            'sources' => $sources,
            'regions' => $regions,
            'region_options' => $regionOptions,
            'totals' => ['page_views' => $totalViews],
            'updated_at' => now()->toIso8601String(),
            'stale' => false,
        ];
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

    private function classifySource(?string $utmSource, ?string $referrer): string
    {
        $source = strtolower(trim((string) $utmSource));
        if ($source === '' && $referrer) {
            $source = strtolower((string) parse_url($referrer, PHP_URL_HOST));
            $source = preg_replace('/^www\./', '', $source) ?? $source;
            if (in_array($source, ['bookwindow.in', 'www.bookwindow.in', 'admin.bookwindow.in'], true)) {
                $source = '';
            }
        }

        return match (true) {
            $source === '' => 'direct',
            str_contains($source, 'google') => 'google',
            str_contains($source, 'chatgpt'), str_contains($source, 'openai') => 'chatgpt',
            str_contains($source, 'instagram') => 'instagram',
            str_contains($source, 'facebook'), str_contains($source, 'fb') => 'facebook',
            default => 'other',
        };
    }

    private function normalizeRegion(?string $region): string
    {
        $region = trim((string) $region);
        if ($region === '' || strlen($region) > 120 || preg_match('/[\x00-\x1F]/', $region)) {
            return 'Unknown';
        }

        return $region;
    }

    private function sourceLabel(string $source): string
    {
        return match ($source) {
            'google' => 'Google',
            'chatgpt' => 'ChatGPT / AI',
            'instagram' => 'Instagram',
            'facebook' => 'Facebook',
            'direct' => 'Direct',
            default => 'Other / Unknown',
        };
    }
}
