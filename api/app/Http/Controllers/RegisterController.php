<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

/** Pendaftaran web. Peran ditentukan server: pemilik mendapat bengkel baru, selain itu selalu Pelanggan. */
class RegisterController extends Controller
{
    public function create(): Response
    {
        return Inertia::render('Register');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'type' => ['required', 'in:owner,customer'],
            'workshop_name' => ['required_if:type,owner', 'nullable', 'string', 'max:120'],
            'workshop_code' => ['required_if:type,customer', 'nullable', 'string', 'exists:organizations,slug'],
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::min(10)->letters()->numbers()],
        ]);

        $user = DB::transaction(function () use ($data) {
            $owner = $data['type'] === 'owner';
            $organization = $owner
                ? Organization::create(['name' => $data['workshop_name'], 'slug' => $this->freeSlug($data['workshop_name'])])
                : Organization::where('slug', $data['workshop_code'])->firstOrFail();

            $user = new User(['name' => $data['name'], 'email' => $data['email'], 'password' => $data['password']]);
            $user->organization_id = $organization->id;
            $user->role = $owner ? Role::Owner : Role::Customer;
            $user->save();

            return $user;
        });

        Auth::login($user);
        $request->session()->regenerate();

        return redirect('/dashboard');
    }

    /** Kode bengkel dibagikan ke pelanggan, jadi harus unik dan mudah diketik. */
    private function freeSlug(string $name): string
    {
        $base = Str::limit(Str::slug($name) ?: 'bengkel', 40, '');
        $slug = $base;
        while (Organization::where('slug', $slug)->exists()) {
            $slug = $base.'-'.Str::lower(Str::random(4));
        }

        return $slug;
    }
}
