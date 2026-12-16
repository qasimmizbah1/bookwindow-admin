<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;

class PageAnalyticsReportExport implements FromArray, WithHeadings
{
    private const VALID_SECTIONS = ['all', 'page_types', 'pages', 'sources', 'regions'];

    /**
     * @param  array<string, mixed>  $report
     */
    public function __construct(
        protected array $report,
        protected string $periodLabel = 'All Time',
        protected string $section = 'all',
    ) {
        if (! in_array($this->section, self::VALID_SECTIONS, true)) {
            $this->section = 'all';
        }
    }

    public function headings(): array
    {
        return match ($this->section) {
            'page_types' => ['Page Type', 'Views', 'Share (%)', 'Period'],
            'pages' => ['#', 'Page Title', 'Full URL', 'Page Path', 'Page Type', 'Views', 'Share (%)', 'Period'],
            'sources' => ['Traffic Source / Origin', 'Views', 'Share (%)', 'Period'],
            'regions' => ['Country / State / City', 'Views', 'Share (%)', 'Period'],
            default => [
                'Section',
                'Title / Label',
                'Full URL / Path',
                'Page Type',
                'Views',
                'Share (%)',
                'Period',
            ],
        };
    }

    public function array(): array
    {
        return match ($this->section) {
            'page_types' => $this->buildSimpleRows(
                $this->report['page_types'] ?? [],
                fn (array $row): string => (string) ($row['label'] ?? '')
            ),
            'pages' => $this->buildPageRows(),
            'sources' => $this->buildSimpleRows(
                $this->report['sources'] ?? [],
                fn (array $row): string => (string) ($row['sessionSource'] ?? '')
            ),
            'regions' => $this->buildSimpleRows(
                $this->report['regions'] ?? [],
                fn (array $row): string => (string) (($row['region'] ?? '') ?: 'Unknown')
            ),
            default => $this->buildCombinedRows(),
        };
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @param  callable(array<string, mixed>): string  $labelResolver
     * @return array<int, array<int, string|int>>
     */
    private function buildSimpleRows(array $items, callable $labelResolver): array
    {
        $rows = [];
        foreach ($items as $item) {
            $rows[] = [
                $labelResolver($item),
                (int) ($item['views'] ?? 0),
                number_format((float) ($item['share'] ?? 0), 1, '.', ''),
                $this->periodLabel,
            ];
        }

        return $rows;
    }

    /**
     * @return array<int, array<int, string|int>>
     */
    private function buildPageRows(): array
    {
        $rows = [];
        foreach (array_values($this->report['pages'] ?? []) as $index => $page) {
            $rows[] = [
                $index + 1,
                (string) ($page['pageTitle'] ?: ($page['pagePath'] ?? '')),
                (string) ($page['pageUrl'] ?? ($page['pagePath'] ?? '')),
                (string) ($page['pagePath'] ?? ''),
                (string) ($page['pageType'] ?? 'Other'),
                (int) ($page['views'] ?? 0),
                number_format((float) ($page['share'] ?? 0), 1, '.', ''),
                $this->periodLabel,
            ];
        }

        return $rows;
    }

    /**
     * @return array<int, array<int, string|int>>
     */
    private function buildCombinedRows(): array
    {
        $rows = [];

        foreach ($this->report['page_types'] ?? [] as $pt) {
            $rows[] = [
                'Page Type Summary',
                $pt['label'] ?? '',
                '',
                $pt['label'] ?? '',
                (int) ($pt['views'] ?? 0),
                number_format((float) ($pt['share'] ?? 0), 1, '.', ''),
                $this->periodLabel,
            ];
        }

        foreach ($this->report['pages'] ?? [] as $page) {
            $rows[] = [
                'Top Pages',
                $page['pageTitle'] ?? ($page['pagePath'] ?? ''),
                $page['pageUrl'] ?? ($page['pagePath'] ?? ''),
                $page['pageType'] ?? '',
                (int) ($page['views'] ?? 0),
                number_format((float) ($page['share'] ?? 0), 1, '.', ''),
                $this->periodLabel,
            ];
        }

        foreach ($this->report['sources'] ?? [] as $source) {
            $rows[] = [
                'Traffic Sources',
                $source['sessionSource'] ?? '',
                '',
                '',
                (int) ($source['views'] ?? 0),
                number_format((float) ($source['share'] ?? 0), 1, '.', ''),
                $this->periodLabel,
            ];
        }

        foreach ($this->report['regions'] ?? [] as $region) {
            $rows[] = [
                'Locations',
                $region['region'] ?? 'Unknown',
                '',
                '',
                (int) ($region['views'] ?? 0),
                number_format((float) ($region['share'] ?? 0), 1, '.', ''),
                $this->periodLabel,
            ];
        }

        return $rows;
    }
}
