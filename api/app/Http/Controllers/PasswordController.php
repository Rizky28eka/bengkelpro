<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Lupa, atur ulang, dan ubah kata sandi untuk halaman web (sesi). */
class PasswordController extends Controller
{
    public function forgot(): Response
    {
        return Inertia::render('ForgotPassword');
    }

    /** Jawaban selalu sama, ada atau tidaknya akun, agar tidak membocorkan keberadaan akun. */
    public function sendLink(Request $request): RedirectResponse
    {
        $request->validate(['email' => ['required', 'email']]);
        Password::sendResetLink($request->only('email'));

        return back()->with('status', 'Bila email terdaftar, tautan pengaturan ulang telah dikirim.');
    }

    public function resetForm(Request $request, string $token): Response
    {
        return Inertia::render('ResetPassword', ['token' => $token, 'email' => (string) $request->query('email', '')]);
    }

    public function reset(Request $request): RedirectResponse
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

        return redirect('/masuk')->with('status', 'Kata sandi diatur ulang. Silakan masuk.');
    }

    public function account(): Response
    {
        return Inertia::render('Account');
    }

    public function change(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', 'different:current_password', PasswordRule::min(10)->letters()->numbers()],
        ]);
        $user = $request->user();
        $user->update(['password' => $data['password']]);
        $user->tokens()->delete(); // sesi ponsel lama harus masuk ulang
        Auth::guard('web')->login($user); // sesi ini tetap masuk

        return back()->with('status', 'Kata sandi diubah.');
    }
}
