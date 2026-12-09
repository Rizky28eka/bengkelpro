<?php

namespace App\Http\Controllers\Api;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\User;
use App\Services\Audit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class UserController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('user.manage');
        $users = User::where('organization_id', $request->user()->organization_id)->orderBy('name')->get();

        return response()->json(['data' => $users->map(fn (User $u) => $this->present($u))]);
    }

    /** Daftar montir aktif untuk penugasan order; hanya nama, tanpa email. */
    public function mechanics(Request $request): JsonResponse
    {
        Gate::authorize('workorder.assign');
        $mechanics = User::where('organization_id', $request->user()->organization_id)
            ->where('role', Role::Mechanic)->whereNull('revoked_at')->orderBy('name')->get();

        return response()->json(['data' => $mechanics->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name])]);
    }

    /**
     * Akun pelanggan yang belum tertaut ke data pelanggan.
     *
     * @response array{data: array<int, array{id: int, name: string, email: string}>}
     */
    public function customerAccounts(Request $request): JsonResponse
    {
        Gate::authorize('customer.manage');
        $organization = $request->user()->organization_id;
        $accounts = User::where('organization_id', $organization)->where('role', Role::Customer)->whereNull('revoked_at')
            ->whereNotIn('id', Customer::whereNotNull('user_id')->select('user_id'))->orderBy('name')->get();

        return response()->json(['data' => $accounts->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name, 'email' => $u->email])]);
    }

    /** Peran lebih tinggi hanya diberikan oleh Pemilik; pengguna baru tidak memilih perannya sendiri. */
    public function store(Request $request): JsonResponse
    {
        Gate::authorize('user.manage');
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190', 'unique:users,email'],
            'password' => ['required', Password::min(10)->letters()->numbers()],
            'role' => ['required', Rule::enum(Role::class)],
        ]);

        $user = new User(['name' => $data['name'], 'email' => $data['email'], 'password' => $data['password']]);
        $user->organization_id = $request->user()->organization_id;
        $user->role = Role::from($data['role']);
        $user->save();
        Audit::record('user.created', $user, null, ['role' => $user->role->value, 'email' => $user->email]);

        return response()->json(['data' => $this->present($user)], 201);
    }

    public function updateRole(Request $request, int $user): JsonResponse
    {
        Gate::authorize('user.manage');
        $target = $this->find($request, $user);
        $data = $request->validate(['role' => ['required', Rule::enum(Role::class)]]);
        abort_if($target->is($request->user()), 422, 'Tidak bisa mengubah peran sendiri.');

        $before = $target->role->value;
        $target->role = Role::from($data['role']);
        $target->save();
        Audit::record('user.role_changed', $target, ['role' => $before], ['role' => $target->role->value]);

        return response()->json(['data' => $this->present($target)]);
    }

    public function revoke(Request $request, int $user): JsonResponse
    {
        Gate::authorize('user.manage');
        $target = $this->find($request, $user);
        abort_if($target->is($request->user()), 422, 'Tidak bisa mencabut akses sendiri.');

        $target->forceFill(['revoked_at' => now()])->save();
        $target->tokens()->delete();
        Audit::record('user.access_revoked', $target, ['revoked' => false], ['revoked' => true]);

        return response()->json(['data' => $this->present($target)]);
    }

    private function find(Request $request, int $id): User
    {
        return User::where('organization_id', $request->user()->organization_id)->findOrFail($id);
    }

    /** @return array<string, mixed> */
    private function present(User $u): array
    {
        return ['id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'role' => $u->role->value, 'revoked' => $u->isRevoked()];
    }
}
