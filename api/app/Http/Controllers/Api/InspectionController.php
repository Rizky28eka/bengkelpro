<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Inspection;
use App\Models\InspectionItem;
use App\Models\WorkOrder;
use App\Services\Audit;
use App\Services\Storage\ObjectStore;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class InspectionController extends Controller
{
    public function __construct(private ObjectStore $store) {}

    /**
     * Inspeksi order ini, atau null bila belum dibuat.
     *
     * @response array{data: array{id: int, work_order_id: int, signed: bool, signed_at: string|null, signature_name: string|null, signature_url: string|null, items: array<int, array{id: int, category: string, condition: 'baik'|'perhatian'|'rusak', notes: string|null, photo_url: string|null}>}|null}
     */
    public function show(int $workOrder): JsonResponse
    {
        $order = WorkOrder::findOrFail($workOrder);
        Gate::authorize('inspection.view', $order);
        $inspection = Inspection::with('items')->where('work_order_id', $order->id)->first();

        return response()->json(['data' => $inspection === null ? null : $this->present($inspection)]);
    }

    /**
     * Simpan daftar periksa. Item dengan `id` diperbarui, tanpa `id` dibuat, yang tidak dikirim dihapus.
     * Setelah ditandatangani daftar terkunci (409).
     *
     * @response array{data: array{id: int, work_order_id: int, signed: bool, signed_at: string|null, signature_name: string|null, signature_url: string|null, items: array<int, array{id: int, category: string, condition: 'baik'|'perhatian'|'rusak', notes: string|null, photo_url: string|null}>}}
     */
    public function save(Request $request, int $workOrder): JsonResponse
    {
        $order = WorkOrder::findOrFail($workOrder);
        Gate::authorize('inspection.manage', $order);
        $data = $request->validate([
            'items' => ['required', 'array', 'min:1', 'max:40'],
            'items.*.id' => ['nullable', 'integer'],
            'items.*.category' => ['required', 'string', 'max:60'],
            'items.*.condition' => ['required', Rule::in(Inspection::CONDITIONS)],
            'items.*.notes' => ['nullable', 'string', 'max:300'],
        ]);

        $inspection = DB::transaction(function () use ($order, $data, $request) {
            $inspection = Inspection::lockForUpdate()->firstOrCreate(
                ['work_order_id' => $order->id],
                ['inspector_id' => $request->user()->id],
            );
            $this->assertOpen($inspection);

            $keep = [];
            foreach ($data['items'] as $row) {
                $values = ['category' => $row['category'], 'condition' => $row['condition'], 'notes' => $row['notes'] ?? null];
                if (! empty($row['id'])) {
                    $item = $inspection->items()->findOrFail($row['id']);
                    $item->update($values);
                } else {
                    $item = $inspection->items()->create($values);
                }
                $keep[] = $item->id;
            }
            foreach ($inspection->items()->whereNotIn('id', $keep)->get() as $gone) {
                $this->store->delete($gone->photo_key);
                $gone->delete();
            }
            Audit::record('inspection.saved', $inspection, null, ['items' => count($keep)]);

            return $inspection->load('items');
        });

        return response()->json(['data' => $this->present($inspection)]);
    }

    /**
     * Unggah foto satu item (jpg, png, webp; maks 5 MB). Foto lama diganti.
     *
     * @response array{data: array{id: int, category: string, condition: 'baik'|'perhatian'|'rusak', notes: string|null, photo_url: string|null}}
     */
    public function photo(Request $request, int $workOrder, int $item): JsonResponse
    {
        $order = WorkOrder::findOrFail($workOrder);
        Gate::authorize('inspection.manage', $order);
        $request->validate(['photo' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:5120']]);

        $row = DB::transaction(function () use ($order, $item, $request) {
            $inspection = Inspection::lockForUpdate()->where('work_order_id', $order->id)->firstOrFail();
            $this->assertOpen($inspection);
            $row = $inspection->items()->findOrFail($item);
            $this->store->delete($row->photo_key);
            $row->photo_key = $this->store->putUpload($request->file('photo'), "inspections/{$order->organization_id}");
            $row->save();

            return $row;
        });

        return response()->json(['data' => $this->presentItem($row)]);
    }

    /**
     * Tanda tangan pelanggan (PNG data URL, maks 200 KB) mengunci daftar periksa.
     *
     * @response array{data: array{id: int, work_order_id: int, signed: bool, signed_at: string|null, signature_name: string|null, signature_url: string|null, items: array<int, array{id: int, category: string, condition: 'baik'|'perhatian'|'rusak', notes: string|null, photo_url: string|null}>}}
     */
    public function sign(Request $request, int $workOrder): JsonResponse
    {
        $order = WorkOrder::findOrFail($workOrder);
        Gate::authorize('inspection.manage', $order);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'signature' => ['required', 'string', 'max:300000'],
        ]);
        $png = $this->decodePng($data['signature']);

        $inspection = DB::transaction(function () use ($order, $data, $png) {
            $inspection = Inspection::lockForUpdate()->where('work_order_id', $order->id)->firstOrFail();
            $this->assertOpen($inspection);
            if (! $inspection->items()->exists()) {
                throw ValidationException::withMessages(['items' => 'Isi daftar periksa sebelum menandatangani.']);
            }
            $inspection->signature_key = $this->store->putBytes($png, "signatures/{$order->organization_id}", 'png');
            $inspection->signature_name = $data['name'];
            $inspection->signed_at = now();
            $inspection->save();
            Audit::record('inspection.signed', $inspection, null, ['signature_name' => $data['name']]);

            return $inspection->load('items');
        });

        return response()->json(['data' => $this->present($inspection)]);
    }

    private function assertOpen(Inspection $inspection): void
    {
        if ($inspection->isLocked()) {
            abort(409, 'Inspeksi sudah ditandatangani dan tidak bisa diubah.');
        }
    }

    private function decodePng(string $dataUrl): string
    {
        if (! preg_match('#^data:image/png;base64,([A-Za-z0-9+/=]+)$#', $dataUrl, $m)) {
            throw ValidationException::withMessages(['signature' => 'Tanda tangan harus berupa gambar PNG.']);
        }
        $bytes = base64_decode($m[1], true);
        if ($bytes === false || strlen($bytes) > 200_000 || ! str_starts_with($bytes, "\x89PNG\r\n\x1a\n")) {
            throw ValidationException::withMessages(['signature' => 'Tanda tangan tidak valid atau terlalu besar.']);
        }

        return $bytes;
    }

    /** @return array<string, mixed> */
    private function present(Inspection $i): array
    {
        return [
            'id' => $i->id,
            'work_order_id' => $i->work_order_id,
            'signed' => $i->isLocked(),
            'signed_at' => $i->signed_at?->toIso8601String(),
            'signature_name' => $i->signature_name,
            'signature_url' => $this->store->url($i->signature_key),
            'items' => $i->items->map(fn (InspectionItem $r) => $this->presentItem($r))->all(),
        ];
    }

    /** @return array<string, mixed> */
    private function presentItem(InspectionItem $r): array
    {
        return [
            'id' => $r->id, 'category' => $r->category, 'condition' => $r->condition,
            'notes' => $r->notes, 'photo_url' => $this->store->url($r->photo_key),
        ];
    }
}
