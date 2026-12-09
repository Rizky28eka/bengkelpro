<?php

namespace App\Providers;

use App\Contracts\CustomerMessenger;
use App\Models\User;
use App\Services\Mail\SandboxTransport;
use App\Services\Messaging\DisabledMessenger;
use App\Services\Messaging\LogMessenger;
use App\Services\Messaging\SandboxMessenger;
use App\Support\EnvValidator;
use App\Support\Permissions;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(CustomerMessenger::class, fn () => match (config('bengkelpro.messenger')) {
            'log' => new LogMessenger,
            'sandbox' => new SandboxMessenger,
            default => new DisabledMessenger,
        });

        if ($this->app->runningInConsole() && EnvValidator::isBootstrapCommand($_SERVER['argv'][1] ?? null)) {
            return;
        }

        EnvValidator::assert(EnvValidator::fromConfig());
    }

    public function boot(): void
    {
        Mail::extend('sandbox', fn () => new SandboxTransport);
        // tautan di email mengarah ke halaman web atur ulang kata sandi
        ResetPassword::createUrlUsing(fn (User $user, string $token) => url('/atur-ulang-sandi/'.$token).'?email='.urlencode($user->email));

        foreach (Permissions::abilities() as $ability) {
            Gate::define($ability, fn (User $user, mixed $resource = null) => Permissions::allows($user, $ability, $resource));
        }
    }
}
