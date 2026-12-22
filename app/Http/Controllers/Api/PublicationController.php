<?php 
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Production;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class PublicationController extends Controller
{
    public function index()
    {
        $production = Cache::remember('api_publications_index', 600, function () {
            return Production::where('is_visible', 1)
                ->select('name', 'slug', 'description', 'publication_img')
                ->get();
        });

        if (!$production) {
            return response()->json([
                'status' => false,
                'message' => 'Publication not found'
            ], 404);
        }

        return response()->json([
            'data' => [
                'production' => $production,
            ]
        ]);
    }


public function productsBySlug($slug)
{
    try {
        $cacheKey = 'api_publication_slug_' . md5((string) $slug);
        $payload = Cache::get($cacheKey);

        if ($payload === null) {
            // Get production by slug
            $production = DB::table('productions')
                ->select('id', 'name', 'slug', 'meta_tag_title', 'meta_tag_description', 'meta_tag_keywords', 'publication_img' )
                ->where('is_visible', 1)
                ->where('slug', $slug)
                ->first();

            if (!$production) {
                return response()->json([
                    'status' => false,
                    'message' => 'Publication not found'
                ], 404);
            }

            // Get products of this production
            $products = \App\Models\Product::visibleToCustomers()
                ->where('production_id', $production->id)
                ->select(
                    'id',
                    'name',
                    'slug',
                    'sku',
                    'model',
                    'image',
                    'image_alt',
                    'description',
                    'mrp',
                    'price',
                    'quantity',
                    'category_id',
                    'created_at'
                )
                ->get()
                ->each(function ($product) {
                    $product->description = \App\Models\Product::shortDescription($product->description);
                });

            $categoryIds = $products->flatMap(function ($product) {
                // category_id is stored as JSON
                $ids = is_array($product->category_id)
                    ? $product->category_id
                    : json_decode($product->category_id, true);

                return $ids ?: [];
            })->unique()->values()->toArray();

            // Get unique Sub Category IDs
            $categories = DB::table('categories')
                ->select('id', 'name')
                ->whereIn('id', $categoryIds)
                ->get();

            $payload = [
                'products'   => $products,
                'category'   => $categories,
                'seo'  => [
                    'meta_title' => $production->meta_tag_title,
                    'meta_description' => $production->meta_tag_description,
                    'meta_keywords' => $production->meta_tag_keywords,
                    'image' => $production->publication_img,
                ]
            ];

            Cache::put($cacheKey, $payload, 180);
        }

        return response()->json($payload);

    } catch (\Exception $e) {

        logger()->error('Products By Slug Error', [
            'message' => $e->getMessage(),
            'trace'   => $e->getTraceAsString()
        ]);

        return response()->json([
            'status' => false,
            'error'  => $e->getMessage()
        ], 500);
    }
}


}

?>