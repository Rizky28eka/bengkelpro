<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Hanya baca. Tidak ada rute ubah/hapus untuk log audit. */
class AuditLogController extends Controller
{
    /** Filter opsional: `action` (diawali), `subject_type`. Nilai sebelum dan sesudah dikembalikan apa adanya. */
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('audit.view');
        $q = AuditLog::with('user:id,name')->orderByDesc('id');
        if ($action = $request->string('action')->trim()->value()) {
            $q->where('action', 'like', addcslashes($action, '%_\\').'%');
        }
        if ($type = $request->string('subject_type')->trim()->value()) {
            $q->where('subject_type', $type);
        }

        return response()->json($q->paginate(50));
    }
}
