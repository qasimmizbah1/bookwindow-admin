<?php

namespace App\Filament\Resources\TestimonialResource\Pages;

use App\Filament\Resources\TestimonialResource;
use App\Models\Setting;
use App\Services\GoogleReviewsService;
use Filament\Actions;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\HtmlString;
use Throwable;

class ListTestimonials extends ListRecords
{
    protected static string $resource = TestimonialResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('googleSettings')
                ->label('Google API Settings')
                ->icon('heroicon-o-cog-6-tooth')
                ->color('gray')
                ->modalHeading('Google Reviews API Settings')
                ->modalDescription(new HtmlString(
                    'Requires <strong>Google Places API (New)</strong> enabled in Google Cloud Console. '
                    . 'Find your Place ID using <a href="https://developers.google.com/maps/documentation/javascript/examples/places-placeid-finder" target="_blank" class="underline text-primary-600">Google Place ID Finder</a>.'
                ))
                ->modalWidth('2xl')
                ->fillForm(fn (): array => [
                    'google_reviews_api_key' => Setting::get('google_reviews_api_key', ''),
                    'google_reviews_place_id' => Setting::get('google_reviews_place_id', ''),
                    'google_reviews_min_rating' => (string) Setting::get('google_reviews_min_rating', '4'),
                    'google_reviews_auto_publish' => filter_var(Setting::get('google_reviews_auto_publish', '1'), FILTER_VALIDATE_BOOLEAN),
                    'google_reviews_max_display' => (int) Setting::get('google_reviews_max_display', 8),
                    'google_reviews_section_title' => Setting::get('google_reviews_section_title', 'What Our Customers Say'),
                    'google_reviews_section_subtitle' => Setting::get('google_reviews_section_subtitle', 'Feedback from learners and readers across India who shop with BookWindow.in.'),
                ])
                ->form([
                    Forms\Components\Placeholder::make('last_synced')
                        ->label('Last Synced')
                        ->content(fn (): string => Setting::get('google_reviews_last_synced_at') ?: 'Never synced yet'),

                    Forms\Components\Section::make('Google Places API Credentials')
                        ->schema([
                            Forms\Components\TextInput::make('google_reviews_api_key')
                                ->label('Google Places API Key')
                                ->password()
                                ->revealable()
                                ->placeholder('AIzaSy...')
                                ->helperText('Enable "Places API (New)" in Google Cloud Console and paste your API key here.'),

                            Forms\Components\TextInput::make('google_reviews_place_id')
                                ->label('Google Place ID')
                                ->placeholder('ChIJ...')
                                ->helperText('Must start with ChIJ... (from Google Place ID Finder, not the #lrd hex URL).'),
                        ])
                        ->columns(2),

                    Forms\Components\Section::make('Sync & Display Rules')
                        ->schema([
                            Forms\Components\Select::make('google_reviews_min_rating')
                                ->label('Minimum Rating Filter')
                                ->options([
                                    '5' => 'Only 5 Star (★★★★★)',
                                    '4' => '4 Star & Above (★★★★☆+)',
                                    '3' => '3 Star & Above (★★★☆☆+)',
                                    '1' => 'All Ratings (1★ – 5★)',
                                ])
                                ->required()
                                ->helperText('Applies both when syncing Google reviews and when displaying testimonials on the storefront.'),

                            Forms\Components\TextInput::make('google_reviews_max_display')
                                ->label('Max Reviews on Homepage Carousel')
                                ->numeric()
                                ->minValue(1)
                                ->maxValue(50)
                                ->default(8)
                                ->required(),

                            Forms\Components\Toggle::make('google_reviews_auto_publish')
                                ->label('Auto-Publish Synced Reviews')
                                ->helperText('If disabled, synced Google reviews will be saved as inactive for manual approval.')
                                ->inline(false),
                        ])
                        ->columns(2),

                    Forms\Components\Section::make('Homepage Section Heading')
                        ->schema([
                            Forms\Components\TextInput::make('google_reviews_section_title')
                                ->label('Section Title')
                                ->maxLength(150)
                                ->required(),

                            Forms\Components\Textarea::make('google_reviews_section_subtitle')
                                ->label('Section Subtitle')
                                ->rows(2)
                                ->maxLength(300),
                        ]),
                ])
                ->action(function (array $data): void {
                    Setting::set('google_reviews_api_key', trim((string) ($data['google_reviews_api_key'] ?? '')), 'google_reviews');
                    Setting::set('google_reviews_place_id', trim((string) ($data['google_reviews_place_id'] ?? '')), 'google_reviews');
                    Setting::set('google_reviews_min_rating', (string) ($data['google_reviews_min_rating'] ?? '4'), 'google_reviews');
                    Setting::set('google_reviews_auto_publish', !empty($data['google_reviews_auto_publish']) ? '1' : '0', 'google_reviews');
                    Setting::set('google_reviews_max_display', (string) ($data['google_reviews_max_display'] ?? 8), 'google_reviews');
                    Setting::set('google_reviews_section_title', trim((string) ($data['google_reviews_section_title'] ?? 'What Our Customers Say')), 'google_reviews');
                    Setting::set('google_reviews_section_subtitle', trim((string) ($data['google_reviews_section_subtitle'] ?? '')), 'google_reviews');

                    Notification::make()
                        ->title('Google Reviews settings saved')
                        ->success()
                        ->send();
                }),

            Actions\Action::make('syncGoogleReviews')
                ->label('Sync Latest Reviews')
                ->icon('heroicon-o-arrow-path')
                ->color('success')
                ->requiresConfirmation()
                ->modalHeading('Sync Latest Google Reviews')
                ->modalDescription('This will fetch the latest reviews from Google Places API using your configured Place ID and Minimum Rating Filter.')
                ->action(function (): void {
                    try {
                        $result = app(GoogleReviewsService::class)->sync();

                        Notification::make()
                            ->title('Google Reviews Synced')
                            ->body("Fetched: {$result['fetched']} | New: {$result['created']} | Updated: {$result['updated']} | Skipped (rating/empty): {$result['skipped']}")
                            ->success()
                            ->send();
                    } catch (Throwable $e) {
                        Notification::make()
                            ->title('Sync Failed')
                            ->body($e->getMessage())
                            ->danger()
                            ->send();
                    }
                }),

            Actions\CreateAction::make()
                ->label('Add Testimonial'),
        ];
    }
}
