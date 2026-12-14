<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuditLogController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = AuditLog::with('user:id,name,email');

        if ($action = $request->string('action')->toString()) {
            $query->where('action', $action);
        }
        if ($type = $request->string('auditable_type')->toString()) {
            $query->where('auditable_type', $type);
        }
        if ($userId = $request->integer('user_id')) {
            $query->where('user_id', $userId);
        }
        if ($from = $request->string('from')->toString()) {
            $query->whereDate('created_at', '>=', $from);
        }
        if ($to = $request->string('to')->toString()) {
            $query->whereDate('created_at', '<=', $to);
        }

        $perPage = min(max($request->integer('per_page', 25), 1), 100);

        return response()->json($query->orderByDesc('created_at')->paginate($perPage));
    }

    public function summary(): JsonResponse
    {
        return response()->json([
            'total' => AuditLog::count(),
            'today' => AuditLog::whereDate('created_at', today())->count(),
            'by_action' => AuditLog::selectRaw('action, count(*) as count')->groupBy('action')->pluck('count', 'action'),
            'by_entity' => AuditLog::selectRaw('auditable_type, count(*) as count')->groupBy('auditable_type')->pluck('count', 'auditable_type'),
        ]);
    }
}
