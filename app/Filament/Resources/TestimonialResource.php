<?php

namespace App\Filament\Resources;

use App\Filament\Resources\TestimonialResource\Pages;
use App\Models\Testimonial;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class TestimonialResource extends Resource
{
    protected static ?string $model = Testimonial::class;

    protected static ?string $navigationIcon = 'heroicon-o-star';
    protected static ?string $navigationGroup = 'Pages';
    protected static ?string $navigationLabel = 'Testimonials';
    protected static ?string $modelLabel = 'Testimonial';
    protected static ?string $pluralModelLabel = 'Testimonials & Google Reviews';
    protected static ?int $navigationSort = 5;

    public static function canViewAny(): bool
    {
        $user = auth()->user();

        return $user ? ($user->isAdmin() || $user->hasPermission('cms_pages')) : false;
    }

    public static function getNavigationBadge(): ?string
    {
        return (string) static::getModel()::where('is_active', true)->count();
    }

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('Testimonial Details')
                    ->schema([
                        Forms\Components\TextInput::make('name')
                            ->label('Customer Name')
                            ->required()
                            ->maxLength(150),

                        Forms\Components\TextInput::make('location')
                            ->label('Location / Label')
                            ->placeholder('e.g. Jaipur, Rajasthan or Google Review')
                            ->maxLength(150),

                        Forms\Components\Select::make('rating')
                            ->label('Star Rating')
                            ->options([
                                5 => '5 Stars (★★★★★)',
                                4 => '4 Stars (★★★★☆)',
                                3 => '3 Stars (★★★☆☆)',
                                2 => '2 Stars (★★☆☆☆)',
                                1 => '1 Star (★☆☆☆☆)',
                            ])
                            ->default(5)
                            ->required(),

                        Forms\Components\Select::make('source')
                            ->label('Source')
                            ->options([
                                'manual' => 'Manual',
                                'google' => 'Google Review',
                            ])
                            ->default('manual')
                            ->disabledOn('edit')
                            ->required(),

                        Forms\Components\Textarea::make('review')
                            ->label('Review Text')
                            ->required()
                            ->rows(4)
                            ->columnSpanFull(),

                        Forms\Components\DateTimePicker::make('review_time')
                            ->label('Review Date')
                            ->default(now()),

                        Forms\Components\TextInput::make('sort_order')
                            ->label('Sort Order')
                            ->numeric()
                            ->default(0)
                            ->helperText('Lower numbers appear first when review dates are equal.'),

                        Forms\Components\Toggle::make('is_active')
                            ->label('Show on Website')
                            ->default(true)
                            ->inline(false),
                    ])
                    ->columns(2),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->label('Customer')
                    ->searchable()
                    ->sortable()
                    ->description(fn (Testimonial $record): string => $record->location ?? ''),

                Tables\Columns\TextColumn::make('rating')
                    ->label('Rating')
                    ->formatStateUsing(fn (int $state): string => str_repeat('★', $state) . str_repeat('☆', max(0, 5 - $state)))
                    ->badge()
                    ->color(fn (int $state): string => match (true) {
                        $state >= 5 => 'success',
                        $state >= 4 => 'warning',
                        default => 'danger',
                    })
                    ->sortable(),

                Tables\Columns\TextColumn::make('review')
                    ->label('Review')
                    ->limit(80)
                    ->wrap()
                    ->searchable(),

                Tables\Columns\TextColumn::make('source')
                    ->label('Source')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => $state === 'google' ? 'Google' : 'Manual')
                    ->color(fn (string $state): string => $state === 'google' ? 'info' : 'gray')
                    ->sortable(),

                Tables\Columns\ToggleColumn::make('is_active')
                    ->label('Active')
                    ->sortable(),

                Tables\Columns\TextColumn::make('review_time')
                    ->label('Review Date')
                    ->date('d M Y')
                    ->sortable(),
            ])
            ->defaultSort('review_time', 'desc')
            ->filters([
                Tables\Filters\SelectFilter::make('source')
                    ->options([
                        'google' => 'Google Reviews',
                        'manual' => 'Manual',
                    ]),

                Tables\Filters\SelectFilter::make('min_rating')
                    ->label('Rating Filter')
                    ->options([
                        '5' => 'Only 5 Star',
                        '4' => '4 Star & Above',
                        '3' => '3 Star & Above',
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        if (empty($data['value'])) {
                            return $query;
                        }

                        return $query->where('rating', '>=', (int) $data['value']);
                    }),

                Tables\Filters\TernaryFilter::make('is_active')
                    ->label('Active Status'),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make(),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListTestimonials::route('/'),
            'create' => Pages\CreateTestimonial::route('/create'),
            'edit' => Pages\EditTestimonial::route('/{record}/edit'),
        ];
    }
}
