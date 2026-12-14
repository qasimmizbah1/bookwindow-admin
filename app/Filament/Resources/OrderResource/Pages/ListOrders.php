<?php

namespace App\Filament\Resources\OrderResource\Pages;

use App\Filament\Resources\OrderResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;

class ListOrders extends ListRecords
{
    protected static string $resource = OrderResource::class;

    /**
     * Search in a predictable order so a phone number containing the order
     * number cannot outrank the order itself.
     */
    protected function applyGlobalSearchToTableQuery(Builder $query): Builder
    {
        $search = $this->getTableSearch();

        if (blank($search)) {
            return $query;
        }

        $digits = preg_replace('/\D/', '', $search);
        $phoneDigits = $digits;

        if (str_starts_with($phoneDigits, '91') && strlen($phoneDigits) > 10) {
            $phoneDigits = substr($phoneDigits, 2);
        }

        if (strlen($phoneDigits) > 10) {
            $phoneDigits = substr($phoneDigits, -10);
        }

        $like = "%{$search}%";
        $phoneLike = "%{$phoneDigits}%";

        $query->where(function (Builder $matches) use ($search, $like, $phoneDigits, $phoneLike) {
            $matches->where('order_number', 'like', $like)
                ->orWhere('id', 'like', $like)
                ->orWhere('customer_phone', 'like', $like);

            if (filled($phoneDigits)) {
                $matches->orWhere('customer_phone', 'like', $phoneLike);
            }

            $matches->orWhere('email', 'like', $like)
                ->orWhere('first_name', 'like', $like)
                ->orWhere('last_name', 'like', $like)
                ->orWhereRaw("CONCAT(COALESCE(first_name, ''), ' ', COALESCE(last_name, '')) LIKE ?", [$like]);
        });

        $phonePriority = filled($phoneDigits) ? ' WHEN customer_phone LIKE ? THEN 3' : '';
        $priorityBindings = [$search, $like, $search];

        if (filled($phoneDigits)) {
            $priorityBindings[] = $phoneLike;
        }

        $priorityBindings[] = $like;

        $query->orderByRaw(
            "CASE WHEN order_number = ? THEN 0 WHEN order_number LIKE ? THEN 1 WHEN id = ? THEN 2{$phonePriority} WHEN email LIKE ? THEN 4 ELSE 5 END",
            $priorityBindings,
        );

        return $query;
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make()->label('New Order'),
        ];
    }
}
