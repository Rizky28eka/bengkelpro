<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AppNotification;
use App\Models\NotificationPreference;
use App\Services\Notifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Setiap pengguna hanya mengelola notifikasi dan preferensinya sendiri; milik orang lain ditolak 403. */
class NotificationController extends Controller
{
    /**
     * @response array{data: array<int, array{id: int, type: string, title: string, body: string|null, url: string|null, read: bool, created_at: string|null}>, unread_count: int}
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $rows = AppNotification::where('user_id', $user->id)->orderByDesc('id')->limit(30)->get();

        return response()->json([
            'data' => $rows->map(fn (AppNotification $n) => [
                'id' => $n->id, 'type' => $n->type, 'title' => $n->title, 'body' => $n->body, 'url' => $n->url,
                'read' => $n->read_at !== null, 'created_at' => $n->created_at?->toIso8601String(),
            ])->all(),
            'unread_count' => AppNotification::where('user_id', $user->id)->whereNull('read_at')->count(),
        ]);
    }

    public function read(Request $request, int $notification): JsonResponse
    {
        $n = AppNotification::findOrFail($notification);
        abort_unless($n->user_id === $request->user()->id, 403, 'Bukan notifikasi Anda.');
        $n->read_at ??= now();
        $n->save();

        return response()->json(null, 204);
    }

    public function readAll(Request $request): JsonResponse
    {
        AppNotification::where('user_id', $request->user()->id)->whereNull('read_at')->update(['read_at' => now()]);

        return response()->json(null, 204);
    }

    /**
     * @response array{data: array<int, array{type: string, label: string, in_app: bool, push: bool, email: bool}>}
     */
    public function preferences(Request $request, Notifier $notifier): JsonResponse
    {
        return response()->json(['data' => $this->presentPreferences($request, $notifier)]);
    }

    /**
     * @response array{data: array<int, array{type: string, label: string, in_app: bool, push: bool, email: bool}>}
     */
    public function updatePreferences(Request $request, Notifier $notifier): JsonResponse
    {
        $data = $request->validate([
            'preferences' => ['required', 'array', 'max:20'],
            'preferences.*.type' => ['required', 'string', 'in:'.implode(',', array_keys(Notifier::TYPES))],
            'preferences.*.in_app' => ['required', 'boolean'],
            'preferences.*.push' => ['required', 'boolean'],
            'preferences.*.email' => ['required', 'boolean'],
        ]);
        foreach ($data['preferences'] as $p) {
            NotificationPreference::updateOrCreate(
                ['user_id' => $request->user()->id, 'type' => $p['type']],
                ['in_app' => $p['in_app'], 'push' => $p['push'], 'email' => $p['email']],
            );
        }

        return response()->json(['data' => $this->presentPreferences($request, $notifier)]);
    }

    /** @return list<array{type: string, label: string, in_app: bool, push: bool, email: bool}> */
    private function presentPreferences(Request $request, Notifier $notifier): array
    {
        $rows = [];
        foreach (Notifier::TYPES as $type => $label) {
            $rows[] = ['type' => $type, 'label' => $label] + $notifier->preference($request->user(), $type);
        }

        return $rows;
    }
}
