<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\PageAnalyticsService;
use Illuminate\Http\Request;

class PageAnalyticsController extends Controller
{
    public function track(Request $request, PageAnalyticsService $analytics)
    {
        $data = $request->validate([
            'path' => ['required', 'string', 'max:2048'],
            'referrer' => ['nullable', 'string', 'max:2048'],
            'utm_source' => ['nullable', 'string', 'max:100'],
            'region' => ['nullable', 'string', 'max:120'],
        ]);

        $analytics->record(
            $data['path'],
            $data['referrer'] ?? null,
            $data['utm_source'] ?? null,
            $data['region'] ?? null,
        );

        return response()->json(['ok' => true], 202);
    }
}
