<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Testimonial extends Model
{
    protected $fillable = [
        'source',
        'external_id',
        'name',
        'location',
        'avatar_url',
        'rating',
        'review',
        'review_time',
        'is_active',
        'sort_order',
    ];

    protected $casts = [
        'rating' => 'integer',
        'is_active' => 'boolean',
        'sort_order' => 'integer',
        'review_time' => 'datetime',
    ];

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeMinRating(Builder $query, int $minRating): Builder
    {
        return $query->where('rating', '>=', max(1, min(5, $minRating)));
    }
}
