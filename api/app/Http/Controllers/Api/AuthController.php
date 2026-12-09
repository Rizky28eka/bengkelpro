<?php

namespace App\Http\Controllers\Api;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Models\User;
use App\Services\TokenIssuer;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function __construct(private TokenIssuer $tokens) {}

    /** Pendaftaran mandiri selalu menghasilkan peran paling rendah (Pelanggan); `role` dari klien diabaikan.
     */
    public function register(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190', 'unique:users,email'],
            'password' => ['required', 'confirmed', PasswordRule::min(10)->letters()->numbers()],
            'organization' => ['required', 'string', 'exists:organizations,slug'],
        ]);
        $org = Organization::where('slug', $data['organization'])->firstOrFail();

        $user = new User(['name' => $data['name'], 'email' => $data['email'], 'password' => $data['password']]);
        $user->organization_id = $org->id;
        $user->role = Role::Customer;
        $user->save();

        /**
         * @status 201
         *
         * @body array{user: array{id: int, name: string, email: string, role: string, organization_id: int|null}, access_token: string, refresh_token: string, token_type: string, expires_in: int}
         */
        return response()->json(['user' => $this->present($user)] + $this->tokens->issue($user), 201);
    }

    /**
     * @response array{user: array{id: int, name: string, email: string, role: string, organization_id: int|null}, access_token: string, refresh_token: string, token_type: string, expires_in: int}
     */
    public function login(Request $request): JsonResponse
    {
        $data = $request->validate(['email' => ['required', 'email'], 'password' => ['required', 'string']]);
        $key = Str::lower($data['email']).'|'.$request->ip();
        $max = config('bengkelpro.login_max_attempts');

        if (RateLimiter::tooManyAttempts($key, $max)) {
            $wait = RateLimiter::availableIn($key);

            return response()->json(['message' => "Terlalu banyak percobaan masuk. Coba lagi dalam $wait detik."], 429)
                ->header('Retry-After', (string) $wait);
        }

        $user = User::where('email', $data['email'])->first();
        // Hash::check dijalankan juga bila akun tidak ada agar waktu respons tidak membocorkan keberadaan akun.
        $valid = Hash::check($data['password'], $user->password ?? Hash::make('dummy-'.Str::random(8)));

        if (! $user || ! $valid || $user->isRevoked()) {
            RateLimiter::hit($key, 60);
            throw ValidationException::withMessages(['email' => 'Email atau kata sandi salah.']);
        }

        RateLimiter::clear($key);

        return response()->json(['user' => $this->present($user)] + $this->tokens->issue($user, (string) $request->input('device', 'api')));
    }

    /** Menukar token pembaruan dengan sepasang token baru; token pembaruan lama langsung tidak berlaku. */
    public function refresh(Request $request): JsonResponse
    {
        $user = $request->user();
        $request->user()->currentAccessToken()->delete();
        // token akses pasangan lama ikut dihabiskan agar tidak ada dua sesi tak terlacak
        $user->tokens()->where('name', 'like', '%:access')->delete();

        return response()->json($this->tokens->issue($user));
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->tokens()->delete();

        return response()->json(['message' => 'Anda telah keluar.']);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json(['user' => $this->present($request->user())]);
    }

    public function changePassword(Request $request): JsonResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', 'different:current_password', PasswordRule::min(10)->letters()->numbers()],
        ]);
        $user = $request->user();
        $user->update(['password' => $data['password']]);
        // sesi web memakai token sementara tanpa id: semua token ponsel dicabut
        $keep = data_get($user->currentAccessToken(), 'id');
        $user->tokens()->when($keep !== null, fn ($q) => $q->where('id', '!=', $keep))->delete();

        return response()->json(['message' => 'Kata sandi diubah.']);
    }

    /** Jawaban selalu sama, ada atau tidaknya akun, agar tidak membocorkan keberadaan akun. */
    public function forgotPassword(Request $request): JsonResponse
    {
        $request->validate(['email' => ['required', 'email']]);
        Password::sendResetLink($request->only('email'));

        return response()->json(['message' => 'Bila email terdaftar, tautan pengaturan ulang telah dikirim.']);
    }

    public function resetPassword(Request $request): JsonResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email'],
            'password' => ['required', 'confirmed', PasswordRule::min(10)->letters()->numbers()],
        ]);

        $status = Password::reset($data, function (User $user, string $password) {
            $user->forceFill(['password' => $password])->save();
            $user->tokens()->delete();
            event(new PasswordReset($user));
        });

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages(['email' => 'Tautan pengaturan ulang tidak sah atau sudah kedaluwarsa.']);
        }

        return response()->json(['message' => 'Kata sandi diatur ulang. Silakan masuk.']);
    }

    /** @return array{id: int, name: string, email: string, role: string, organization_id: int|null} */
    private function present(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role->value,
            'organization_id' => $user->organization_id,
        ];
    }
}
