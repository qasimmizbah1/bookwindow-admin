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
            'utm_medium' => ['nullable', 'string', 'max:100'],
            'region' => ['nullable', 'string', 'max:120'],
        ]);

        $clientIp = $this->resolveClientIp($request);

        $analytics->record(
            $data['path'],
            $data['referrer'] ?? null,
            $data['utm_source'] ?? null,
            $data['region'] ?? null,
            $clientIp,
            $request->userAgent(),
        );

        return response()->json(['ok' => true], 202);
    }

    private function resolveClientIp(Request $request): ?string
    {
        $candidates = [
            $request->header('x-client-ip'),
            $request->header('cf-connecting-ip'),
            $request->header('x-real-ip'),
            $request->header('x-forwarded-for') ? explode(',', (string) $request->header('x-forwarded-for'))[0] : null,
            $request->ip(),
        ];

        foreach ($candidates as $candidate) {
            $ip = trim((string) $candidate);
            if ($ip !== '' && filter_var($ip, FILTER_VALIDATE_IP)) {
                return $ip;
            }
        }

        return null;
    }
}
