<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class Product extends Model
{
    use HasFactory;

    protected $fillable = [
        'production_id',
        'name',
        'slug',
        'sub_title',
        'sku',
        'category_id',
        'sub_category_id',
        'child_category_id',
        'description',
        'meta_tag_title',
        'meta_tag_description',
        'meta_tag_keywords',
        'image',
        'image_alt',
        'gallery',
        'model',
        'author',
        'year',
        'mrp',
        'number_of_pages',
        'book_language',
        'weight',
        'isbn',
        'isbn10',
        'isbn13',
        'quantity',
        'price',
        'is_visible',
        'type',
        'updated_by',
        'published_at',
        'vendor_id'  // ✅ Vendor ID field exists
    ];

    protected $casts = [
        'gallery' => 'array',
        'category_id' => 'array',
        'is_visible' => 'boolean',  
        'published_at' => 'datetime', 
    ];

    protected $appends = ['is_new'];

    protected static function boot()
    {
        parent::boot();
        // Your existing boot logic
    }

    // Vendor Relationship - Already exists ✅
    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    //  User (Admin) who updated the product
    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    //  Production (Publication) Relationship
    public function production(): BelongsTo
    {
        return $this->belongsTo(Production::class);
    }

    //  Category Relationship (Single category)
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    // Categories Relationship (Multiple categories)
    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(Category::class)->withTimestamps();
    }

    // Order Items Relationship
    public function orderItems()
    {
        return $this->hasMany(OrderItem::class);
    }

    // Scope: Get products by vendor
    public function scopeForVendor($query, $vendorId)
    {
        return $query->where('vendor_id', $vendorId);
    }

    //Scope: Get admin products (no vendor)
    public function scopeAdminProducts($query)
    {
        return $query->whereNull('vendor_id');
    }

    //Scope: Get vendor products
    public function scopeVendorProducts($query)
    {
        return $query->whereNotNull('vendor_id');
    }

    //Scope: Get active products
    public function scopeActive($query)
    {
        return $query->where('is_visible', 1);
    }

    /**
     * Scope a query to only include products visible to website customers:
     * 1. Product itself must be active (is_visible = 1)
     * 2. If vendor product: vendor must be approved AND vendor user must be active
     */
    public function scopeVisibleToCustomers($query)
    {
        $activeVendorIds = Cache::remember('active_vendor_ids', 600, function () {
            return Vendor::where('approval_status', 'approved')
                ->whereHas('user', fn ($q) => $q->where('is_active', 1))
                ->pluck('id')
                ->toArray();
        });

        return $query->where('is_visible', 1)
            ->where(function ($q) use ($activeVendorIds) {
                $q->whereNull('vendor_id');
                if (!empty($activeVendorIds)) {
                    $q->orWhereIn('vendor_id', $activeVendorIds);
                }
            });
    }

    //Helper: Check if product has vendor
    public function hasVendor(): bool
    {
        return !is_null($this->vendor_id);
    }

    //Helper: Get vendor name or "Admin Product"
    public function getVendorNameAttribute(): string
    {
        if ($this->vendor) {
            return $this->vendor->vendor_name;
        }
        return 'Admin Product 🏪';
    }

    //Helper: Check if product is active
    public function isActive(): bool
    {
        return $this->is_visible == 1;
    }

    public static function shortDescription(?string $html, int $limit = 250): string
    {
        if (empty($html)) {
            return '';
        }

        $plain = trim((string) preg_replace('/\s+/', ' ', strip_tags($html)));

        return Str::limit($plain, $limit);
    }

    // Helper: True if product was created within the last 30 days
    public function getIsNewAttribute(): bool
    {
        return $this->created_at ? $this->created_at->gte(now()->subDays(30)) : false;
    }

    // Boot Method - Auto set updated_by
    protected static function booted(): void
    {
        static::updating(function ($product) {
            if (auth()->check()) {
                $product->updated_by = auth()->id();
            }
        });

        static::creating(function ($product) {
            if (auth()->check()) {
                $product->updated_by = auth()->id();
            }
        });

        static::saved(function (self $product) {
            static::scheduleCatalogCacheFlush($product);
        });

        static::deleted(function (self $product) {
            static::scheduleCatalogCacheFlush($product);
        });
    }

    /**
     * Normalize category IDs from array or JSON string.
     *
     * @param  mixed  $raw
     * @return int[]
     */
    private static function normalizeIdList(mixed $raw): array
    {
        if (is_string($raw)) {
            $raw = json_decode($raw, true);
        }

        if (!is_array($raw)) {
            return [];
        }

        return array_values(array_unique(array_filter(array_map('intval', $raw), fn (int $id): bool => $id > 0)));
    }

    /**
     * Clear cached product, category, publication, and home payloads after commit.
     */
    private static function scheduleCatalogCacheFlush(self $product): void
    {
        $slugs = array_values(array_unique(array_filter([
            $product->slug,
            $product->getOriginal('slug'),
        ])));

        $categoryIds = array_values(array_unique(array_merge(
            static::normalizeIdList($product->category_id),
            static::normalizeIdList($product->getOriginal('category_id'))
        )));

        $productionIds = array_values(array_unique(array_filter([
            (int) $product->production_id,
            (int) $product->getOriginal('production_id'),
        ])));

        DB::afterCommit(function () use ($slugs, $categoryIds, $productionIds): void {
            Cache::forget('api_home_page_data');
            Cache::forget('api_products_index');
            Cache::forget('api_category_slug_' . md5('new-in'));

            foreach ($slugs as $slug) {
                Cache::forget('api_product_show_' . md5((string) $slug));
            }

            if (!empty($categoryIds)) {
                $categorySlugs = Category::whereIn('id', $categoryIds)->pluck('slug');
                foreach ($categorySlugs as $catSlug) {
                    if ($catSlug) {
                        Cache::forget('api_category_slug_' . md5((string) $catSlug));
                    }
                }
            }

            if (!empty($productionIds)) {
                $publicationSlugs = Production::whereIn('id', $productionIds)->pluck('slug');
                foreach ($publicationSlugs as $pubSlug) {
                    if ($pubSlug) {
                        Cache::forget('api_publication_slug_' . md5((string) $pubSlug));
                    }
                }
            }
        });
    }
}