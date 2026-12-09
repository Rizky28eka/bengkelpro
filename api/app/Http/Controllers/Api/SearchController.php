<?php

namespace App\Http\Controllers\Api;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\CatalogItem;
use App\Models\Customer;
use App\Models\Vehicle;
use App\Models\WorkOrder;
use App\Support\Permissions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Pencarian global. Setiap kelompok hanya muncul bila perannya berhak, dan "milik sendiri" dibatasi. */
class SearchController extends Controller
{
    /**
     * @response array{data: array<int, array{kind: 'customer'|'vehicle'|'order'|'catalog', id: int, title: string, subtitle: string, url: string}>}
     */
    public function index(Request $request): JsonResponse
    {
        $term = trim((string) $request->query('q', ''));
        if (mb_strlen($term) < 2) {
            return response()->json(['data' => []]); // terlalu pendek: tanpa kueri
        }
        $like = '%'.addcslashes($term, '%_\\').'%';
        $u = $request->user();
        $out = [];

        if (Permissions::allows($u, 'customer.view')) {
            $q = Customer::query()->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('phone', 'like', $like));
            if (Permissions::mustScopeToOwn($u, 'customer.view')) {
                $q->where('user_id', $u->id);
            }
            foreach ($q->orderBy('name')->limit(5)->get() as $c) {
                $out[] = ['kind' => 'customer', 'id' => $c->id, 'title' => $c->name, 'subtitle' => 'Pelanggan', 'url' => '/pelanggan'];
            }
        }
        if (Permissions::allows($u, 'vehicle.view')) {
            $q = Vehicle::query()->with('customer:id,name')->where('plate', 'like', '%'.strtoupper(addcslashes($term, '%_\\')).'%');
            if (Permissions::mustScopeToOwn($u, 'vehicle.view')) {
                $q->whereHas('customer', fn ($c) => $c->where('user_id', $u->id));
            }
            foreach ($q->orderBy('plate')->limit(5)->get() as $v) {
                $out[] = ['kind' => 'vehicle', 'id' => $v->id, 'title' => $v->plate, 'subtitle' => trim("{$v->brand} {$v->model}"), 'url' => "/kendaraan/{$v->id}"];
            }
        }
        if (Permissions::allows($u, 'workorder.view')) {
            $q = WorkOrder::query()->with('vehicle:id,plate')->where(fn ($w) => $w->where('number', 'like', $like)
                ->orWhereHas('vehicle', fn ($v) => $v->where('plate', 'like', '%'.strtoupper(addcslashes($term, '%_\\')).'%')));
            if (Permissions::mustScopeToOwn($u, 'workorder.view')) {
                $u->role === Role::Mechanic
                    ? $q->where('mechanic_id', $u->id)
                    : $q->whereHas('customer', fn ($c) => $c->where('user_id', $u->id));
            }
            foreach ($q->orderByDesc('id')->limit(5)->get() as $o) {
                $out[] = ['kind' => 'order', 'id' => $o->id, 'title' => $o->number, 'subtitle' => "Order {$o->vehicle->plate}", 'url' => "/order/{$o->id}"];
            }
        }
        if (Permissions::allows($u, 'catalog.view')) {
            foreach (CatalogItem::query()->where('name', 'like', $like)->orderBy('name')->limit(5)->get() as $i) {
                $out[] = ['kind' => 'catalog', 'id' => $i->id, 'title' => $i->name, 'subtitle' => $i->isPart() ? 'Suku cadang' : 'Jasa', 'url' => '/katalog'];
            }
        }

        return response()->json(['data' => $out]);
    }
}
