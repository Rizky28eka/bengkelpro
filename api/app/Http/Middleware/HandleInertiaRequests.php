<?php

namespace App\Http\Middleware;

use App\Enums\Role;
use App\Models\Organization;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    /** @return array<string, mixed> */
    public function share(Request $request): array
    {
        return array_merge(parent::share($request), [
            'appName' => config('app.name'),
            'flash' => ['status' => fn () => $request->session()->get('status')],
            // kode untuk dibagikan ke pelanggan; hanya pemilik yang melihatnya
            'workshopCode' => $request->user()?->role === Role::Owner ? Organization::find($request->user()->organization_id)?->slug : null,
            'demo' => (bool) config('bengkelpro.demo'),
            // true: pesan hanya dicatat, tidak benar-benar terkirim
            'simulatedMessaging' => in_array(config('bengkelpro.messenger'), ['log', 'sandbox'], true),
            // hanya kunci publik; null bila real-time tidak diaktifkan
            'realtime' => config('broadcasting.default') === 'reverb' ? [
                'key' => config('broadcasting.connections.reverb.key'),
                ...config('bengkelpro.realtime_public'),
            ] : null,
            'auth' => [
                'user' => $request->user() ? [
                    'id' => $request->user()->id,
                    'name' => $request->user()->name,
                    'role' => $request->user()->role->value,
                    'role_label' => $request->user()->role->label(),
                    'organization_id' => $request->user()->organization_id,
                ] : null,
            ],
        ]);
    }
}
