<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

class CacheFlushService
{
    /**
     * Flush Laravel application cache and trigger Next.js frontend revalidation.
     *
     * @return array{success: bool, title: string, message: string}
     */
    public function flushAll(): array
    {
        Cache::flush();

        $frontendUrl = rtrim((string) config('app.frontend_url', 'https://bookwindow.in'), '/');
        $headers = ['Accept' => 'application/json'];
        if ($secret = env('REVALIDATE_SECRET')) {
            $headers['x-revalidate-secret'] = $secret;
        }

        try {
            $response = Http::timeout(10)
                ->withHeaders($headers)
                ->post("{$frontendUrl}/api/revalidate-home");

            if ($response->successful()) {
                return [
                    'success' => true,
                    'title' => 'Cache Flushed',
                    'message' => "Backend & frontend cache cleared ({$frontendUrl}).",
                ];
            }

            return [
                'success' => false,
                'title' => 'Backend Cleared, Frontend Failed',
                'message' => "Frontend returned HTTP {$response->status()}: " . ($response->json('message') ?? $response->body()),
            ];
        } catch (Throwable $e) {
            return [
                'success' => false,
                'title' => 'Backend Cleared, Frontend Unreachable',
                'message' => $e->getMessage(),
            ];
        }
    }
}
