<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Messaging\WhatsAppWebhook;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Titik masuk webhook dari penyedia. Tanpa login; keabsahan hanya dari tanda tangan HMAC. */
class WhatsAppWebhookController extends Controller
{
    /** Verifikasi langganan (gaya Meta): mengembalikan `hub.challenge` bila token cocok. */
    public function verify(Request $request): Response
    {
        $token = (string) config('bengkelpro.whatsapp.verify_token');
        abort_unless($token !== '' && $request->query('hub_mode') === 'subscribe' && hash_equals($token, (string) $request->query('hub_verify_token')), 403);

        return response((string) $request->query('hub_challenge'), 200, ['Content-Type' => 'text/plain']);
    }

    public function receive(Request $request, WhatsAppWebhook $webhook): JsonResponse
    {
        $body = $request->getContent();
        abort_unless(WhatsAppWebhook::validSignature($body, $request->header('X-Hub-Signature-256'), (string) config('bengkelpro.whatsapp.app_secret')), 401, 'Tanda tangan tidak sah.');
        $payload = json_decode($body, true);
        abort_unless(is_array($payload), 422, 'Muatan tidak valid.');

        return response()->json(['processed' => $webhook->handle($payload)]);
    }
}
