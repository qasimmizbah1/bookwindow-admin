<?php 
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Category;
use Illuminate\Support\Facades\Cache;

class CategoryController extends Controller
{
    public function index()
    {
        $categories = Cache::remember('api_categories_tree', 600, function () {
            return Category::with('child')
                ->whereNull('parent_id')
                ->get();
        });

        return response()->json($categories);
    }
}



?>