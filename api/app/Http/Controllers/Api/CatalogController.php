<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CatalogItem;
use App\Models\OrderItem;
use App\Services\Audit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CatalogController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('catalog.view');
        $q = CatalogItem::query()->orderBy('type')->orderBy('name');
        if ($request->filled('type')) {
            $q->where('type', $request->string('type')->value());
        }
        if ($term = $request->string('q')->trim()->value()) {
            $q->where(fn ($w) => $w->where('name', 'like', "%$term%")->orWhere('sku', 'like', "%$term%"));
        }
        if ($request->boolean('low_stock')) {
            $q->where('type', OrderItem::PART)->whereColumn('stock', '<=', 'reorder_point');
        }

        return response()->json($q->paginate(50));
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('catalog.manage');
        Gate::authorize('catalog.price'); // item baru menetapkan harga
        $data = $request->validate([
            'type' => ['required', Rule::in([OrderItem::SERVICE, OrderItem::PART])],
            'name' => ['required', 'string', 'max:120'],
            'sku' => ['nullable', 'string', 'max:40', Rule::unique('catalog_items')->where('organization_id', $request->user()->organization_id)],
            'price' => ['required', 'integer', 'min:0', 'max:1000000000'],
            'stock' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'reorder_point' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'warranty_days' => ['nullable', 'integer', 'min:1', 'max:3650'],
            'warranty_km' => ['nullable', 'integer', 'min:1', 'max:1000000'],
        ]);
        if ($data['type'] === OrderItem::SERVICE) {
            $data['stock'] = 0;
        }
        $item = CatalogItem::create($data);
        Audit::record('catalog.created', $item, null, $item->only(['name', 'price', 'stock']));

        return response()->json(['data' => $item->refresh()], 201);
    }

    public function update(Request $request, int $catalogItem): JsonResponse
    {
        $item = CatalogItem::findOrFail($catalogItem);
        Gate::authorize('catalog.manage', $item);
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:120'],
            'sku' => ['nullable', 'string', 'max:40', Rule::unique('catalog_items')->where('organization_id', $request->user()->organization_id)->ignore($item->id)],
            'price' => ['sometimes', 'integer', 'min:0', 'max:1000000000'],
            'reorder_point' => ['sometimes', 'integer', 'min:0', 'max:1000000'],
            'active' => ['sometimes', 'boolean'],
            'warranty_days' => ['nullable', 'integer', 'min:1', 'max:3650'],
            'warranty_km' => ['nullable', 'integer', 'min:1', 'max:1000000'],
        ]);
        if (array_key_exists('price', $data) && (int) $data['price'] !== $item->price) {
            Gate::authorize('catalog.price', $item); // perubahan harga: sensitif
            Audit::record('catalog.price_changed', $item, ['price' => $item->price], ['price' => (int) $data['price']]);
        }
        $item->update($data);

        return response()->json(['data' => $item]);
    }

    /** Penyesuaian stok (pembelian masuk, opname). Stok tidak bisa negatif. */
    public function adjustStock(Request $request, int $catalogItem): JsonResponse
    {
        Gate::authorize('stock.manage');
        $data = $request->validate([
            'delta' => ['required', 'integer', 'not_in:0', 'min:-1000000', 'max:1000000'],
            'reason' => ['required', 'string', 'max:200'],
        ]);

        $item = DB::transaction(function () use ($catalogItem, $data) {
            $item = CatalogItem::lockForUpdate()->findOrFail($catalogItem);
            if (! $item->isPart()) {
                throw ValidationException::withMessages(['delta' => 'Jasa tidak punya stok.']);
            }
            if ($item->stock + $data['delta'] < 0) {
                throw ValidationException::withMessages(['delta' => "Stok tidak bisa negatif (tersisa {$item->stock})."]);
            }
            $before = $item->stock;
            $item->update(['stock' => $before + $data['delta']]);
            Audit::record('stock.adjusted', $item, ['stock' => $before], ['stock' => $item->stock, 'reason' => $data['reason']]);

            return $item;
        });

        return response()->json(['data' => $item]);
    }
}
