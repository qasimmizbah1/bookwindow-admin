<?php

namespace Tests\Unit;

use App\Exports\PageAnalyticsReportExport;
use App\Services\PageAnalyticsService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Maatwebsite\Excel\Excel as ExcelWriter;
use Maatwebsite\Excel\Facades\Excel;
use Tests\TestCase;

class PageAnalyticsServiceTest extends TestCase
{
    private PageAnalyticsService $service;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.timezone' => 'Asia/Kolkata']);
        config(['app.frontend_url' => 'https://bookwindow.in']);
        config(['excel.exports.csv.use_bom' => true]);

        Schema::dropIfExists('page_analytics_daily');
        Schema::create('page_analytics_daily', function (Blueprint $table) {
            $table->id();
            $table->date('view_date');
            $table->string('page_path', 512);
            $table->string('source', 32)->default('direct');
            $table->string('region', 120)->default('Unknown');
            $table->unsignedBigInteger('views')->default(0);
            $table->unique(['view_date', 'page_path', 'source', 'region'], 'page_analytics_daily_unique');
        });

        Cache::flush();
        $this->service = new PageAnalyticsService();
    }

    public function test_classifies_sources_and_ignores_internal_referrers(): void
    {
        $this->assertSame('direct', $this->service->classifySource('', ''));
        $this->assertSame('direct', $this->service->classifySource(null, 'https://bookwindow.in/'));
        $this->assertSame('chatgpt', $this->service->classifySource(null, 'https://chatgpt.com/c/123'));
        $this->assertSame('gemini', $this->service->classifySource(null, 'https://gemini.google.com/app'));
        $this->assertSame('google', $this->service->classifySource(null, 'https://www.google.co.in/search?q=books'));
        $this->assertSame('perplexity', $this->service->classifySource('perplexity.ai', null));
        $this->assertSame('claude', $this->service->classifySource(null, 'https://claude.ai/'));
        $this->assertSame('instagram', $this->service->classifySource(null, 'https://l.instagram.com/'));
        $this->assertSame('facebook', $this->service->classifySource('fb', null));
        $this->assertSame('youtube', $this->service->classifySource(null, 'https://youtu.be/abc'));
        $this->assertSame('whatsapp', $this->service->classifySource('whatsapp', null));
    }

    public function test_filters_bots_and_resolves_cached_geoip_location(): void
    {
        $this->assertTrue($this->service->isBot('Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)'));
        $this->assertFalse($this->service->isBot('Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/130.0'));

        // Bot hits are ignored
        $this->service->record('/', null, null, null, '8.8.8.8', 'Googlebot/2.1');
        $this->assertSame(0, $this->service->report(null, null)['totals']['page_views']);

        // Public IP resolves Country - State - City via GeoIP and caches result;
        // bare 2-letter CDN country codes (like IN) are also enriched via GeoIP.
        Http::fake([
            'https://ipwho.is/103.21.58.1' => Http::response([
                'success' => true,
                'country' => 'India',
                'region' => 'Rajasthan',
                'city' => 'Jaipur',
            ], 200),
            'https://ipwho.is/103.21.58.2' => Http::response([
                'success' => true,
                'country' => 'India',
                'region' => 'Maharashtra',
                'city' => 'Mumbai',
            ], 200),
            'https://ipwho.is/103.21.58.3' => Http::response(['success' => false], 500),
        ]);

        $this->service->record('/', 'https://chatgpt.com/', null, null, '103.21.58.1', 'Mozilla/5.0 Chrome/130');
        $this->service->record('/', 'https://chatgpt.com/', null, null, '103.21.58.1', 'Mozilla/5.0 Chrome/130');
        $this->service->record('/product/upsc-polity?ref=1', 'https://chatgpt.com/', null, 'IN', '103.21.58.2', 'Mozilla/5.0 Chrome/130');
        $this->service->record('/category/ssc-books', null, 'instagram', 'IN', '103.21.58.3', 'Mozilla/5.0 Chrome/130');
        $this->service->record('/cart', null, null, null, '127.0.0.1', 'Mozilla/5.0 Chrome/130');

        Http::assertSentCount(3);

        $fullReport = $this->service->report(null, null);
        $this->assertSame(5, $fullReport['totals']['page_views']);
        $this->assertSame('Home Page', $fullReport['pages'][0]['pageTitle']);
        $this->assertSame('https://bookwindow.in/', $fullReport['pages'][0]['pageUrl']);
        $this->assertCount(2, $fullReport['regions']);
        $this->assertSame('India - Rajasthan - Jaipur', $fullReport['regions'][0]['region']);
        $this->assertSame(66.7, $fullReport['regions'][0]['share']);
        $this->assertSame('India - Maharashtra - Mumbai', $fullReport['regions'][1]['region']);
        $this->assertSame(33.3, $fullReport['regions'][1]['share']);
        $this->assertCount(2, $fullReport['region_options']);

        // Page type filtering works
        $productOnly = $this->service->report(null, null, 'all', 'all', 'product');
        $this->assertSame(1, $productOnly['totals']['page_views']);
        $this->assertSame('Product: Upsc Polity', $productOnly['pages'][0]['pageTitle']);
        $this->assertSame('Product Page', $productOnly['page_types'][0]['label']);

        // Section-specific CSV exports include UTF-8 BOM and isolated table data
        $pagesCsv = Excel::raw(new PageAnalyticsReportExport($fullReport, 'All Time', 'pages'), ExcelWriter::CSV);
        $this->assertSame('efbbbf', bin2hex(substr($pagesCsv, 0, 3)));
        $this->assertStringContainsString('Home Page', $pagesCsv);
        $this->assertStringNotContainsString('India - Rajasthan - Jaipur', $pagesCsv);

        $regionsCsv = Excel::raw(new PageAnalyticsReportExport($fullReport, 'All Time', 'regions'), ExcelWriter::CSV);
        $this->assertStringContainsString('Country / State / City', $regionsCsv);
        $this->assertStringContainsString('India - Rajasthan - Jaipur', $regionsCsv);
        $this->assertStringContainsString('India - Maharashtra - Mumbai', $regionsCsv);
    }
}
