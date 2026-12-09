<?php

namespace App\Http\Controllers\Api;

use App\Contracts\CustomerMessenger;
use App\Exceptions\MessengerException;
use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Message;
use App\Models\SandboxEmail;
use App\Services\Messaging\WhatsAppWebhook;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class MessageController extends Controller
{
    /**
     * Riwayat komunikasi (terbaru dulu). Nomor dikembalikan tersamar.
     *
     * @response array{data: array<int, array{id: int, direction: 'out'|'in', phone_masked: string, customer: string|null, body: string, status: 'sent'|'delivered'|'read'|'failed'|'received', error: string|null, created_at: string|null}>, sandbox: bool}
     */
    public function index(): JsonResponse
    {
        Gate::authorize('message.view');
        $rows = Message::orderByDesc('id')->limit(50)->get();
        // nomor dibandingkan lewat 9 digit terakhir: "0812…" dan "62812…" adalah nomor yang sama
        $suffix = fn (?string $p) => substr(preg_replace('/\D+/', '', (string) $p) ?? '', -9);
        $names = Customer::whereNotNull('phone')->get(['name', 'phone'])->mapWithKeys(fn (Customer $c) => [$suffix($c->phone) => $c->name]);

        return response()->json([
            'data' => $rows->map(fn (Message $m) => [
                'id' => $m->id, 'direction' => $m->direction, 'phone_masked' => '••••'.substr($m->phone, -3),
                'customer' => $names[$suffix($m->phone)] ?? null, 'body' => $m->body, 'status' => $m->status,
                'error' => $m->error, 'created_at' => $m->created_at?->toIso8601String(),
            ])->all(),
            'sandbox' => config('bengkelpro.messenger') === 'sandbox',
        ]);
    }

    /**
     * Kirim pesan manual ke pelanggan lewat kanal yang aktif.
     *
     * @status 201
     *
     * @response array{data: array{sent: bool}}
     */
    public function store(Request $request, CustomerMessenger $messenger): JsonResponse
    {
        Gate::authorize('message.send');
        $data = $request->validate(['customer_id' => ['required', 'integer'], 'text' => ['required', 'string', 'max:600']]);
        $customer = Customer::findOrFail($data['customer_id']);
        if ($customer->phone === null) {
            throw ValidationException::withMessages(['customer_id' => 'Pelanggan belum punya nomor telepon.']);
        }
        try {
            $messenger->send($customer->phone, $data['text'], 'manual:'.Str::uuid(), $request->user()->organization_id);
        } catch (MessengerException $e) {
            throw ValidationException::withMessages(['text' => $e->getMessage()]);
        }

        return response()->json(['data' => ['sent' => true]], 201);
    }

    /**
     * Hanya sandbox: memajukan status pesan keluar atau menyimulasikan balasan pelanggan,
     * lewat pemroses webhook yang sama dengan penyedia nyata.
     *
     * @response array{data: array{changed: int}}
     */
    public function simulate(Request $request, int $message, WhatsAppWebhook $webhook): JsonResponse
    {
        Gate::authorize('message.send');
        abort_unless(config('bengkelpro.messenger') === 'sandbox', 404);
        $data = $request->validate(['event' => ['required', Rule::in(['delivered', 'read', 'failed', 'reply'])], 'text' => ['nullable', 'string', 'max:300']]);
        $row = Message::where('direction', 'out')->findOrFail($message);

        $value = $data['event'] === 'reply'
            ? ['messages' => [['from' => $row->phone, 'id' => 'SIM'.Str::uuid(), 'text' => ['body' => ($data['text'] ?? null) ?: 'Baik, terima kasih.']]]]
            : ['statuses' => [['id' => $row->provider_id, 'status' => $data['event'], 'errors' => $data['event'] === 'failed' ? [['title' => 'Nomor tidak terdaftar di WhatsApp (simulasi).']] : []]]];

        return response()->json(['data' => ['changed' => $webhook->handle(['entry' => [['changes' => [['value' => $value]]]]])]]);
    }

    /**
     * Kotak email sandbox (hanya pemilik): surat yang "dikirim" aplikasi, termasuk tautan atur ulang.
     *
     * @response array{data: array<int, array{id: int, to: string, subject: string, body: string, created_at: string|null}>}
     */
    public function emails(): JsonResponse
    {
        Gate::authorize('email.view');

        return response()->json(['data' => SandboxEmail::orderByDesc('id')->limit(30)->get()->map(fn (SandboxEmail $e) => [
            'id' => $e->id, 'to' => $e->to, 'subject' => $e->subject, 'body' => $e->body, 'created_at' => $e->created_at?->toIso8601String(),
        ])->all()]);
    }
}
