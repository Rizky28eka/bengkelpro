<?php

namespace App\Http\Controllers\Api;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\User;
use App\Services\Audit;
use App\Support\Permissions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class CustomerController extends Controller
{
    public const RULES = [
        'name' => ['required', 'string', 'max:120'],
        'phone' => ['nullable', 'string', 'regex:/^(\+62|0)8[0-9]{7,12}$/'],
        'address' => ['nullable', 'string', 'max:255'],
    ];

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('customer.view');
        $q = Customer::query()->withCount('vehicles')->orderBy('name');
        if (Permissions::mustScopeToOwn($request->user(), 'customer.view')) {
            $q->where('user_id', $request->user()->id);
        }
        if ($term = $request->string('q')->trim()->value()) {
            $q->where(fn ($w) => $w->where('name', 'like', "%$term%")->orWhere('phone', 'like', "%$term%"));
        }

        return response()->json($q->paginate(25));
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('customer.manage');

        return response()->json(['data' => Customer::create($request->validate(self::RULES))->refresh()], 201);
    }

    /**
     * @response array{data: array{id: int, organization_id: int, user_id: int|null, name: string, phone: string|null, address: string|null, created_at: string|null, updated_at: string|null, vehicles: array<int, \App\Models\Vehicle>}}
     */
    public function show(int $customer): JsonResponse
    {
        $c = Customer::with('vehicles')->findOrFail($customer);
        Gate::authorize('customer.view', $c);

        return response()->json(['data' => $c]);
    }

    public function update(Request $request, int $customer): JsonResponse
    {
        $c = Customer::findOrFail($customer);
        Gate::authorize('customer.manage', $c);
        $c->update($request->validate(self::RULES));

        return response()->json(['data' => $c]);
    }

    /** Menautkan akun Pelanggan (pendaftar mandiri) ke data pelanggan agar ia bisa melihat riwayat kendaraannya. */
    public function linkUser(Request $request, int $customer): JsonResponse
    {
        $c = Customer::findOrFail($customer);
        Gate::authorize('customer.manage', $c);
        $data = $request->validate(['user_id' => ['required', 'integer']]);
        $user = User::where('organization_id', $request->user()->organization_id)->find($data['user_id']);
        if ($user === null || $user->role !== Role::Customer) {
            throw ValidationException::withMessages(['user_id' => 'Akun pelanggan tidak ditemukan.']);
        }
        if (Customer::where('user_id', $user->id)->where('id', '!=', $c->id)->exists()) {
            throw ValidationException::withMessages(['user_id' => 'Akun ini sudah tertaut ke pelanggan lain.']);
        }
        $before = $c->user_id;
        $c->update(['user_id' => $user->id]);
        Audit::record('customer.user_linked', $c, ['user_id' => $before], ['user_id' => $user->id]);

        return response()->json(['data' => $c]);
    }
}
