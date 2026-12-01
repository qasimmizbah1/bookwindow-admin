<?php

namespace App\Services;

use App\Models\Setting;
use App\Models\Testimonial;
use Carbon\Carbon;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class GoogleReviewsService
{
    private const PLACES_BASE_URL = 'https://places.googleapis.com/v1/places/';

    /**
     * Fetch latest reviews from Google Places API (New) and sync to testimonials table.
     *
     * @return array{fetched: int, created: int, updated: int, skipped: int, place_name: ?string}
     */
    public function sync(?int $minRatingOverride = null): array
    {
        $apiKey = trim((string) Setting::get('google_reviews_api_key', ''));
        $placeId = trim((string) Setting::get('google_reviews_place_id', ''));

        if ($apiKey === '' || $placeId === '') {
            throw new RuntimeException('Please configure both Google Places API Key and Place ID in Google API Settings first.');
        }

        $minRating = $minRatingOverride ?? (int) Setting::get('google_reviews_min_rating', 4);
        $minRating = max(1, min(5, $minRating));
        $autoPublish = filter_var(Setting::get('google_reviews_auto_publish', '1'), FILTER_VALIDATE_BOOLEAN);

        $response = Http::timeout(20)
            ->withHeaders([
                'X-Goog-Api-Key' => $apiKey,
                'X-Goog-FieldMask' => 'displayName,rating,userRatingCount,reviews',
                'Accept' => 'application/json',
            ])
            ->get(self::PLACES_BASE_URL . urlencode($placeId));

        if ($response->failed()) {
            $errorMsg = $response->json('error.message') ?? $response->body();
            throw new RuntimeException('Google Places API error: ' . $errorMsg);
        }

        $payload = $response->json();
        $reviews = $payload['reviews'] ?? [];
        $placeName = $payload['displayName']['text'] ?? null;

        $fetched = count($reviews);
        $created = 0;
        $updated = 0;
        $skipped = 0;

        foreach ($reviews as $item) {
            $rating = (int) ($item['rating'] ?? 0);
            if ($rating < $minRating) {
                $skipped++;
                continue;
            }

            $authorName = trim((string) ($item['authorAttribution']['displayName'] ?? 'Google Customer'));
            $reviewText = trim((string) ($item['text']['text'] ?? $item['originalText']['text'] ?? ''));

            if ($reviewText === '') {
                $skipped++;
                continue;
            }

            $publishTime = !empty($item['publishTime'])
                ? Carbon::parse($item['publishTime'])
                : now();

            $externalId = !empty($item['name'])
                ? 'gp_' . sha1((string) $item['name'])
                : 'gp_' . sha1($authorName . '|' . $publishTime->toIso8601String());

            $avatarUrl = $item['authorAttribution']['photoUri'] ?? null;

            $existing = Testimonial::where('external_id', $externalId)->first();

            if ($existing) {
                $existing->update([
                    'name' => $authorName,
                    'avatar_url' => $avatarUrl,
                    'rating' => $rating,
                    'review' => $reviewText,
                    'review_time' => $publishTime,
                    'location' => 'Google Review',
                ]);
                $updated++;
            } else {
                Testimonial::create([
                    'source' => 'google',
                    'external_id' => $externalId,
                    'name' => $authorName,
                    'location' => 'Google Review',
                    'avatar_url' => $avatarUrl,
                    'rating' => $rating,
                    'review' => $reviewText,
                    'review_time' => $publishTime,
                    'is_active' => $autoPublish,
                    'sort_order' => 0,
                ]);
                $created++;
            }
        }

        Setting::set('google_reviews_last_synced_at', now()->toDateTimeString(), 'google_reviews');

        return [
            'fetched' => $fetched,
            'created' => $created,
            'updated' => $updated,
            'skipped' => $skipped,
            'place_name' => $placeName,
        ];
    }
}
